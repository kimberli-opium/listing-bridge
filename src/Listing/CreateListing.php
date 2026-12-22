<?php

declare(strict_types=1);

namespace ListingBridge\Listing;

use ListingBridge\Database\Database;
use ListingBridge\Support\NotFound;
use ListingBridge\Support\UserError;
use ListingBridge\Sync\SyncQueue;

/**
 * Prepares a new listing for a product. The sync job then creates it on eBay.
 *
 * The idempotency key is stored here, before eBay is ever called, so that every
 * retry sends the same key and cannot create a second listing.
 */
final readonly class CreateListing
{
    public function __construct(private Database $database, private SyncQueue $queue)
    {
    }

    public function forProduct(string $sku): void
    {
        $this->database->transaction(function () use ($sku): void {
            $product = $this->database->fetchOne('SELECT id FROM product WHERE sku = ? FOR UPDATE', $sku)
                ?? throw new NotFound("There is no product with SKU $sku.");
            $productId = $product->int('id');

            if ($this->database->fetchOne('SELECT id FROM listing WHERE product_id = ?', $productId) !== null) {
                throw new UserError("$sku already has a listing.");
            }

            $listingId = $this->database->insert(
                'INSERT INTO listing (product_id, managing_api, idempotency_key) VALUES (?, ?, ?)',
                $productId,
                ManagingApi::Listing->value,
                strtoupper(bin2hex(random_bytes(16))),
            );
            $this->queue->add($listingId);
        });
    }
}
