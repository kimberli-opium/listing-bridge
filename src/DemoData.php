<?php

declare(strict_types=1);

namespace ListingBridge;

use ListingBridge\Database\Database;
use ListingBridge\Listing\ManagingApi;
use ListingBridge\Sync\SyncQueue;

/** Invented products whose listing IDs match the fake eBay server. */
final readonly class DemoData
{
    /** SKU, title, stock, price in cents and eBay listing ID. The last one is not on eBay yet. */
    private const array PRODUCTS = [
        ['NW-SW-24P', 'Northwind 24-port gigabit switch', 12, 14900, '110000000001'],
        ['NW-SW-48P', 'Northwind 48-port gigabit switch', 5, 32900, '110000000002'],
        ['NW-AP-AX', 'Northwind ceiling access point', 30, 8950, '110000000003'],
        ['BX-RT-10', 'Bluebox 10-port router', 8, 21000, '110000000004'],
        ['BX-FW-20', 'Bluebox desktop firewall (listing has ended on eBay)', 3, 45500, '110000000005'],
        ['BX-PSU-2', 'Bluebox spare power supply (cannot be switched)', 40, 3999, '110000000006'],
        ['NW-SFP-10G', 'Northwind 10G fibre transceiver', 100, 1850, null],
    ];

    public function __construct(private Database $database, private SyncQueue $queue)
    {
    }

    /** @return bool false when there is data already, which is left alone */
    public function seed(): bool
    {
        return $this->database->transaction(function (): bool {
            if ($this->database->fetchOne('SELECT id FROM product LIMIT 1') !== null) {
                return false;
            }

            foreach (self::PRODUCTS as [$sku, $title, $quantity, $priceCents, $ebayListingId]) {
                $productId = $this->database->insert(
                    "INSERT INTO product
                        (sku, title, description, ebay_category_id, condition_id, quantity, price_cents, currency)
                     VALUES (?, ?, ?, '51268', '1000', ?, ?, 'USD')",
                    $sku,
                    $title,
                    "$title. Demo product.",
                    $quantity,
                    $priceCents,
                );

                if ($ebayListingId !== null) {
                    $this->queue->add($this->database->insert(
                        'INSERT INTO listing (product_id, ebay_listing_id, managing_api) VALUES (?, ?, ?)',
                        $productId,
                        $ebayListingId,
                        ManagingApi::Trading->value,
                    ));
                }
            }

            return true;
        });
    }
}
