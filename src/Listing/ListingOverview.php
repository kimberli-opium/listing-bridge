<?php

declare(strict_types=1);

namespace ListingBridge\Listing;

use ListingBridge\Catalog\Money;
use ListingBridge\Database\Database;
use ListingBridge\Support\Data;

/** The read-only view behind the status page. */
final readonly class ListingOverview
{
    public function __construct(private Database $database)
    {
    }

    /**
     * @return list<array{
     *     id: int, sku: string, title: string, quantity: int, price: string, currency: string,
     *     ebayListingId: ?string, managingApi: string, status: string, attempts: int,
     *     nextAttemptAt: ?string, lastError: ?string
     * }>
     */
    public function all(): array
    {
        $rows = $this->database->fetchAll(
            'SELECT l.id, l.ebay_listing_id, l.managing_api,
                    p.sku, p.title, p.quantity, p.price_cents, p.currency,
                    j.status, j.attempts, j.next_attempt_at, j.last_error
             FROM listing l
             JOIN product p ON p.id = l.product_id
             JOIN sync_job j ON j.listing_id = l.id
             ORDER BY p.sku',
        );

        return array_map(static function (Data $row): array {
            $status = match (true) {
                $row->string('status') === 'due' && $row->int('attempts') > 0 => 'retrying',
                default => $row->string('status'),
            };

            return [
                'id' => $row->int('id'),
                'sku' => $row->string('sku'),
                'title' => $row->string('title'),
                'quantity' => $row->int('quantity'),
                'price' => new Money($row->int('price_cents'), $row->string('currency'))->toDecimal(),
                'currency' => $row->string('currency'),
                'ebayListingId' => $row->nullableString('ebay_listing_id'),
                'managingApi' => $row->string('managing_api'),
                'status' => $status,
                'attempts' => $row->int('attempts'),
                'nextAttemptAt' => $status === 'retrying' ? $row->string('next_attempt_at') : null,
                'lastError' => $row->nullableString('last_error'),
            ];
        }, $rows);
    }
}
