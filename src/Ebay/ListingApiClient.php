<?php

declare(strict_types=1);

namespace ListingBridge\Ebay;

use ListingBridge\Ebay\Http\HttpClient;
use ListingBridge\Support\Data;

/**
 * eBay's new GraphQL API. It answers with HTTP 200 even when something went wrong,
 * so the outcome always has to be read from the body.
 *
 * @see https://www.edp.ebay.com/develop/api/sell/listing
 */
final readonly class ListingApiClient implements InventoryUpdater, ListingPublisher
{
    private const string UPDATE_INVENTORY = <<<'GRAPHQL'
        mutation UpdateInventory($input: BulkUpdateInventoryInput!) {
          bulkUpdateInventory(input: $input) {
            __typename
            ... on BulkUpdateInventorySuccess {
              successes { listingItemIdentifier { listingId } }
            }
            ... on BulkUpdateInventoryPartialFailure {
              successes { listingItemIdentifier { listingId } }
              failures { listingItemIdentifier { listingId } violations { violationCode violationDescription } }
            }
            ... on BulkUpdateInventoryFailure {
              failures { listingItemIdentifier { listingId } violations { violationCode violationDescription } }
            }
          }
        }
        GRAPHQL;

    private const string VALIDATE_UPDATE = <<<'GRAPHQL'
        mutation ValidateUpdate($input: UpdateListingInput!) {
          updateListing(input: $input) {
            __typename
            ... on UpdateListingValidationError {
              errorMessage
              violations { violationCode violationDescription }
            }
          }
        }
        GRAPHQL;

    private const string CREATE_LISTING = <<<'GRAPHQL'
        mutation CreateListing($input: CreateListingInput!) {
          createListing(input: $input) {
            __typename
            ... on CreateListingSuccess {
              listing { listingId }
            }
            ... on CreateListingValidationError {
              errorMessage
              violations { violationCode violationDescription }
            }
          }
        }
        GRAPHQL;

    public function __construct(
        private HttpClient $http,
        private string $url,
        #[\SensitiveParameter]
        private string $token,
        private string $marketplace,
        private string $itemCountry,
    ) {
    }

    public function update(array $updates): UpdateResults
    {
        $answer = $this->send('UpdateInventory', self::UPDATE_INVENTORY, 'bulkUpdateInventory', [
            'inventory' => array_map(static fn(InventoryUpdate $update): array => [
                'listingItemIdentifier' => ['listingId' => $update->ebayListingId],
                'availableQuantity' => $update->quantity,
                'fixedPrice' => $update->price->toDecimal(),
            ], $updates),
        ]);

        return self::read(static function () use ($answer): UpdateResults {
            $results = new UpdateResults();
            foreach ($answer->objects('successes') as $success) {
                $results->accept($success->object('listingItemIdentifier')->string('listingId'));
            }
            foreach ($answer->objects('failures') as $failure) {
                $results->reject(
                    $failure->object('listingItemIdentifier')->string('listingId'),
                    self::describeViolations($failure),
                );
            }

            return $results;
        });
    }

    public function validateUpdate(InventoryUpdate $update): void
    {
        $answer = $this->send('ValidateUpdate', self::VALIDATE_UPDATE, 'updateListing', [
            'listingIdentifier' => ['listingId' => $update->ebayListingId],
            'marketplace' => $this->marketplace,
            'options' => ['operationMode' => 'VALIDATE'],
            'listingItems' => ['items' => [['itemTerms' => self::itemTerms($update->quantity, $update->price->toDecimal())]]],
        ]);

        self::assertType('UpdateListingValidationSuccess', $answer);
    }

    public function create(NewListing $listing): string
    {
        $answer = $this->send('CreateListing', self::CREATE_LISTING, 'createListing', [
            'idempotencyKey' => $listing->idempotencyKey,
            'marketplace' => $this->marketplace,
            'sku' => $listing->sku,
            'product' => [
                'title' => $listing->title,
                'description' => $listing->description,
                'categories' => ['primaryCategoryId' => $listing->categoryId],
                'itemCondition' => ['conditionId' => $listing->conditionId],
            ],
            'listingItems' => ['items' => [['itemTerms' => self::itemTerms($listing->quantity, $listing->price->toDecimal())]]],
            'listingTerms' => [
                'listingFormat' => 'FIXED_PRICE',
                'lifecycleTerms' => ['listingDurationInDays' => 'GTC'], // Good 'til cancelled
                'itemLocation' => ['country' => $this->itemCountry],
            ],
        ]);

        self::assertType('CreateListingSuccess', $answer);

        return self::read(static fn(): string => $answer->object('listing')->string('listingId'));
    }

    /** @return array<string, array<string, int|string>> */
    private static function itemTerms(int $quantity, string $price): array
    {
        return [
            'availability' => ['quantityAvailable' => $quantity],
            'pricingTerms' => ['fixedPrice' => $price],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @throws TemporaryFailure|ConfigurationFailure|PermanentFailure
     */
    private function send(string $operationName, string $query, string $field, array $input): Data
    {
        $body = $this->http->post($this->url, [
            'Authorization' => "Bearer {$this->token}",
            'Content-Type' => 'application/json',
            'X-EBAY-C-MARKETPLACE-ID' => $this->marketplace,
        ], json_encode([
            'operationName' => $operationName,
            'query' => $query,
            'variables' => ['input' => $input],
        ], JSON_THROW_ON_ERROR));

        return self::read(static function () use ($body, $field): Data {
            $answer = Data::fromJson($body);
            $errors = $answer->objects('errors');

            if ($errors !== []) {
                throw self::toFailure($errors[0]);
            }

            return $answer->object('data')->object($field);
        });
    }

    private static function toFailure(Data $error): EbayFailure
    {
        $message = $error->nullableString('message') ?? 'eBay reported an error without a message.';
        $details = $error->has('extensions') ? $error->object('extensions') : new Data([]);

        if ($details->has('errorCode') && $details->string('errorCode') === 'RATE_LIMITED') {
            return new TemporaryFailure($message);
        }

        return match ($details->nullableString('category')) {
            'REQUEST' => new ConfigurationFailure($message),
            default => new TemporaryFailure($message),
        };
    }

    private static function assertType(string $expected, Data $answer): void
    {
        $type = self::read(static fn(): string => $answer->string('__typename'));

        if ($type !== $expected) {
            throw new PermanentFailure(self::read(static fn(): string => self::describeViolations($answer)));
        }
    }

    private static function describeViolations(Data $rejected): string
    {
        $descriptions = array_map(
            static fn(Data $violation): string => sprintf(
                '%s (%s)',
                $violation->string('violationDescription'),
                $violation->string('violationCode'),
            ),
            $rejected->objects('violations'),
        );

        return $descriptions === []
            ? $rejected->nullableString('errorMessage') ?? 'eBay gave no reason.'
            : implode(' ', $descriptions);
    }

    /**
     * An answer in an unexpected shape says nothing about the outcome, so it is tried again.
     *
     * @template T
     * @param callable(): T $read
     * @return T
     */
    private static function read(callable $read): mixed
    {
        try {
            return $read();
        } catch (\UnexpectedValueException $error) {
            throw new TemporaryFailure("eBay sent an unexpected answer. {$error->getMessage()}", previous: $error);
        }
    }
}
