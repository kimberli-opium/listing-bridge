<?php

declare(strict_types=1);

namespace ListingBridge\Ebay;

use ListingBridge\Ebay\Http\HttpClient;

/**
 * eBay's old XML API, which stops working for listings on 30 June 2027.
 *
 * @see https://developer.ebay.com/devzone/xml/docs/reference/ebay/ReviseInventoryStatus.html
 */
final readonly class TradingApiClient implements InventoryUpdater
{
    private const string XML_NAMESPACE = 'urn:ebay:apis:eBLBaseComponents';
    private const string API_VERSION = '1489';
    private const string SITE_ID_US = '0';

    /** Call limit reached. eBay does not mark this one as a system error. */
    private const array RATE_LIMIT_ERRORS = ['518'];

    /** Invalid or expired tokens. */
    private const array TOKEN_ERRORS = ['931', '932', '21916984', '21917053'];

    public function __construct(
        private HttpClient $http,
        private string $url,
        #[\SensitiveParameter]
        private string $token,
    ) {
    }

    public function update(array $updates): UpdateResults
    {
        $results = new UpdateResults();

        try {
            $this->send($updates);
            foreach ($updates as $update) {
                $results->accept($update->ebayListingId);
            }
        } catch (PermanentFailure $failure) {
            if (count($updates) === 1) {
                $results->reject($updates[0]->ebayListingId, $failure->getMessage());
            } else {
                $this->updateOneByOne($updates, $results);
            }
        }

        return $results;
    }

    /**
     * eBay does not document which listings in a failed call were updated. Sending
     * them again one at a time gives each its own answer, and repeats are harmless.
     *
     * @param list<InventoryUpdate> $updates
     */
    private function updateOneByOne(array $updates, UpdateResults $results): void
    {
        foreach ($updates as $update) {
            try {
                $this->send([$update]);
                $results->accept($update->ebayListingId);
            } catch (PermanentFailure $failure) {
                $results->reject($update->ebayListingId, $failure->getMessage());
            } catch (TemporaryFailure) {
                return; // The remaining listings have no result, and will be tried again.
            }
        }
    }

    /**
     * @param list<InventoryUpdate> $updates
     * @throws EbayFailure
     */
    private function send(array $updates): void
    {
        $response = $this->http->post($this->url, [
            'Content-Type' => 'text/xml; charset=utf-8',
            'X-EBAY-API-CALL-NAME' => 'ReviseInventoryStatus',
            'X-EBAY-API-COMPATIBILITY-LEVEL' => self::API_VERSION,
            'X-EBAY-API-SITEID' => self::SITE_ID_US,
            'X-EBAY-API-IAF-TOKEN' => $this->token,
        ], self::buildRequest($updates));

        self::assertSuccessful($response);
    }

    /** @param list<InventoryUpdate> $updates */
    private static function buildRequest(array $updates): string
    {
        $xml = new \XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'utf-8');
        $xml->startElementNs(null, 'ReviseInventoryStatusRequest', self::XML_NAMESPACE);

        foreach ($updates as $update) {
            $xml->startElement('InventoryStatus');
            $xml->writeElement('ItemID', $update->ebayListingId);
            $xml->writeElement('Quantity', (string) $update->quantity);
            $xml->startElement('StartPrice');
            $xml->writeAttribute('currencyID', $update->price->currency);
            $xml->text($update->price->toDecimal());
            $xml->endElement();
            $xml->endElement();
        }

        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    /** @throws EbayFailure */
    private static function assertSuccessful(string $response): void
    {
        $xml = @simplexml_load_string($response, options: LIBXML_NONET);
        if ($xml === false) {
            throw new TemporaryFailure('eBay sent an unreadable answer.');
        }

        if (in_array((string) $xml->Ack, ['Success', 'Warning'], true)) {
            return;
        }

        $messages = [];
        foreach ($xml->Errors as $error) {
            if ((string) $error->SeverityCode === 'Warning') {
                continue;
            }

            $code = (string) $error->ErrorCode;
            $message = "{$error->LongMessage} (error $code)";

            if (in_array($code, self::TOKEN_ERRORS, true)) {
                throw new ConfigurationFailure($message);
            }
            if (in_array($code, self::RATE_LIMIT_ERRORS, true) || (string) $error->ErrorClassification === 'SystemError') {
                throw new TemporaryFailure($message);
            }

            $messages[] = $message;
        }

        throw $messages === []
            ? new TemporaryFailure('eBay reported a failure without a reason.')
            : new PermanentFailure(implode(' ', $messages));
    }
}
