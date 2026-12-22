<?php

declare(strict_types=1);

namespace FakeEbay;

/**
 * A small stand-in for eBay. It speaks just enough of the Trading API and the
 * Listing API for this project, and can be told to misbehave.
 *
 * It does not run GraphQL queries; it answers by operation name.
 *
 * @phpstan-type Listing array{quantity: int, price: string, origin: 'trading'|'listing'|'inventory', ended: bool}
 * @phpstan-type State array{
 *     listings: array<array-key, Listing>, keys: array<string, string>,
 *     fault: ?string, faultsLeft: int, calls: array<string, int>
 * }
 */
final class FakeEbay
{
    public const string TOKEN = 'demo-token';

    /** The request is refused before anything happens. */
    public const string FAULT_OUTAGE = 'outage';
    /** Everything is carried out, but the answer never arrives. */
    public const string FAULT_LOST_ANSWER = 'lost-answer';
    public const string FAULT_RATE_LIMIT = 'rate-limit';
    public const string FAULT_EXPIRED_TOKEN = 'expired-token';

    public const array FAULTS = [
        self::FAULT_OUTAGE,
        self::FAULT_LOST_ANSWER,
        self::FAULT_RATE_LIMIT,
        self::FAULT_EXPIRED_TOKEN,
    ];

    /** @param State $state */
    public function __construct(public array $state)
    {
    }

    /** Matches the listings created by `bin/console seed`. */
    public static function withDemoListings(): self
    {
        $trading = ['quantity' => 0, 'price' => '0.00', 'origin' => 'trading', 'ended' => false];

        return new self([
            'listings' => [
                '110000000001' => $trading,
                '110000000002' => $trading,
                '110000000003' => $trading,
                '110000000004' => $trading,
                '110000000005' => ['ended' => true] + $trading,
                '110000000006' => ['origin' => 'inventory'] + $trading,
            ],
            'keys' => [],
            'fault' => null,
            'faultsLeft' => 0,
            'calls' => [],
        ]);
    }

    public function failNext(string $fault, int $times = 1): void
    {
        if (!in_array($fault, self::FAULTS, true)) {
            throw new \InvalidArgumentException("Unknown fault: $fault");
        }

        $this->state['fault'] = $fault;
        $this->state['faultsLeft'] = $times;
    }

    /** @return array{status: int, body: string, lost: bool} */
    public function trading(string $token, string $body): array
    {
        $fault = $this->takeFault();
        $this->count('ReviseInventoryStatus');

        if ($fault === self::FAULT_OUTAGE) {
            return self::answer('', 503);
        }
        if ($fault === self::FAULT_EXPIRED_TOKEN || $token !== self::TOKEN) {
            return self::answer(self::tradingAnswer('Failure', ['21917053', 'The token has expired.', 'RequestError']));
        }
        if ($fault === self::FAULT_RATE_LIMIT) {
            return self::answer(self::tradingAnswer('Failure', ['518', 'Call usage limit has been reached.', 'RequestError']));
        }

        $request = simplexml_load_string($body);
        if ($request === false || count($request->InventoryStatus) < 1 || count($request->InventoryStatus) > 4) {
            return self::answer(self::tradingAnswer('Failure', ['5', 'The request is not valid.', 'RequestError']));
        }

        // The first bad listing fails the call, after earlier ones have been updated.
        foreach ($request->InventoryStatus as $item) {
            $id = (string) $item->ItemID;
            if (!$this->isActive($id)) {
                return self::answer(
                    self::tradingAnswer('Failure', ['291', 'You are not allowed to revise ended listings.', 'RequestError']),
                    lost: $fault === self::FAULT_LOST_ANSWER,
                );
            }
            $this->change($id, (int) $item->Quantity, (string) $item->StartPrice);
        }

        return self::answer(self::tradingAnswer('Success'), lost: $fault === self::FAULT_LOST_ANSWER);
    }

    /** @return array{status: int, body: string, lost: bool} */
    public function graphql(string $token, string $body): array
    {
        $fault = $this->takeFault();
        /** @var array{operationName: string, variables: array{input: array<string, mixed>}} $request */
        $request = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        $this->count($request['operationName']);

        if ($fault === self::FAULT_OUTAGE) {
            return self::answer('', 503);
        }
        if ($fault === self::FAULT_EXPIRED_TOKEN || $token !== self::TOKEN) {
            return self::graphqlError('The access token is invalid.', ['category' => 'REQUEST']);
        }
        if ($fault === self::FAULT_RATE_LIMIT) {
            return self::graphqlError('Too many requests.', ['category' => 'REQUEST', 'errorCode' => 'RATE_LIMITED']);
        }

        $input = $request['variables']['input'];
        $data = match ($request['operationName']) {
            'UpdateInventory' => ['bulkUpdateInventory' => $this->updateInventory($input)],
            'ValidateUpdate' => ['updateListing' => $this->validateUpdate($input)],
            'CreateListing' => ['createListing' => $this->createListing($input)],
            default => null,
        };

        return $data === null
            ? self::graphqlError('Unknown operation.', ['category' => 'REQUEST'])
            : self::answer(json_encode(['data' => $data], JSON_THROW_ON_ERROR), lost: $fault === self::FAULT_LOST_ANSWER);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function updateInventory(array $input): array
    {
        /** @var list<array{listingItemIdentifier: array{listingId: string}, availableQuantity: int, fixedPrice: string}> $items */
        $items = $input['inventory'];
        $successes = [];
        $failures = [];

        foreach ($items as $item) {
            $id = $item['listingItemIdentifier']['listingId'];
            $violation = $this->violation($id);
            if ($violation === null) {
                $this->change($id, $item['availableQuantity'], $item['fixedPrice']);
                $successes[] = ['listingItemIdentifier' => ['listingId' => $id]];
            } else {
                $failures[] = ['listingItemIdentifier' => ['listingId' => $id], 'violations' => [$violation]];
            }
        }

        return match (true) {
            $failures === [] => ['__typename' => 'BulkUpdateInventorySuccess', 'successes' => $successes],
            $successes === [] => ['__typename' => 'BulkUpdateInventoryFailure', 'failures' => $failures],
            default => [
                '__typename' => 'BulkUpdateInventoryPartialFailure',
                'successes' => $successes,
                'failures' => $failures,
            ],
        };
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function validateUpdate(array $input): array
    {
        /** @var array{listingIdentifier: array{listingId: string}, options: array{operationMode: string}} $input */
        $violation = $this->violation($input['listingIdentifier']['listingId']);

        return $violation === null
            ? ['__typename' => 'UpdateListingValidationSuccess']
            : [
                '__typename' => 'UpdateListingValidationError',
                'errorMessage' => 'The listing is not valid.',
                'violations' => [$violation],
            ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function createListing(array $input): array
    {
        /**
         * @var array{
         *     idempotencyKey: string,
         *     listingItems: array{items: list<array{itemTerms: array{
         *         availability: array{quantityAvailable: int}, pricingTerms: array{fixedPrice: string}
         *     }}>}
         * } $input
         */
        $key = $input['idempotencyKey'];

        // A repeated key returns the first listing, unchanged.
        if (!isset($this->state['keys'][$key])) {
            $terms = $input['listingItems']['items'][0]['itemTerms'];
            $id = (string) (220000000001 + count($this->state['keys']));
            $this->state['keys'][$key] = $id;
            $this->state['listings'][$id] = [
                'quantity' => $terms['availability']['quantityAvailable'],
                'price' => $terms['pricingTerms']['fixedPrice'],
                'origin' => 'listing',
                'ended' => false,
            ];
        }

        return ['__typename' => 'CreateListingSuccess', 'listing' => ['listingId' => $this->state['keys'][$key]]];
    }

    /** @return array{violationCode: string, violationDescription: string}|null */
    private function violation(string $id): ?array
    {
        return match (true) {
            !$this->isActive($id) => [
                'violationCode' => 'FAKE_LISTING_ENDED',
                'violationDescription' => 'The listing has ended.',
            ],
            $this->state['listings'][$id]['origin'] === 'inventory' => [
                'violationCode' => 'LSTNG_INVENTORY_LISTINGS_NOT_EDITABLE',
                'violationDescription' => 'Listings created with the Inventory API cannot be edited here.',
            ],
            default => null,
        };
    }

    private function isActive(string $id): bool
    {
        return isset($this->state['listings'][$id]) && !$this->state['listings'][$id]['ended'];
    }

    private function change(string $id, int $quantity, string $price): void
    {
        $listing = $this->state['listings'][$id];
        $this->state['listings'][$id] = ['quantity' => $quantity, 'price' => $price] + $listing;
    }

    private function count(string $operation): void
    {
        $this->state['calls'][$operation] = ($this->state['calls'][$operation] ?? 0) + 1;
    }

    private function takeFault(): ?string
    {
        if ($this->state['faultsLeft'] < 1) {
            return null;
        }
        $this->state['faultsLeft']--;

        return $this->state['fault'];
    }

    /** @param array{string, string, string}|null $error code, message and classification */
    private static function tradingAnswer(string $ack, ?array $error = null): string
    {
        $errors = $error === null ? '' : sprintf(
            '<Errors><ErrorCode>%s</ErrorCode><LongMessage>%s</LongMessage>'
            . '<SeverityCode>Error</SeverityCode><ErrorClassification>%s</ErrorClassification></Errors>',
            ...$error,
        );

        return '<?xml version="1.0" encoding="utf-8"?>'
            . '<ReviseInventoryStatusResponse xmlns="urn:ebay:apis:eBLBaseComponents">'
            . "<Ack>$ack</Ack>$errors</ReviseInventoryStatusResponse>";
    }

    /**
     * @param array<string, string> $extensions
     * @return array{status: int, body: string, lost: bool}
     */
    private static function graphqlError(string $message, array $extensions): array
    {
        return self::answer(json_encode(
            ['data' => null, 'errors' => [['message' => $message, 'extensions' => $extensions]]],
            JSON_THROW_ON_ERROR,
        ));
    }

    /** @return array{status: int, body: string, lost: bool} */
    private static function answer(string $body, int $status = 200, bool $lost = false): array
    {
        return ['status' => $status, 'body' => $body, 'lost' => $lost];
    }
}
