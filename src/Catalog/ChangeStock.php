<?php

declare(strict_types=1);

namespace ListingBridge\Catalog;

use ListingBridge\Database\Database;
use ListingBridge\Support\NotFound;
use ListingBridge\Support\UserError;
use ListingBridge\Sync\SyncQueue;

/** Sets a product's stock, and optionally its price, and makes its listing due for a sync. */
final readonly class ChangeStock
{
    private const int MAX_QUANTITY = 100_000;

    public function __construct(private Database $database, private SyncQueue $queue)
    {
    }

    /** @param int $quantity the new total, not the difference */
    public function set(string $sku, int $quantity, ?string $price = null): void
    {
        if ($quantity < 0 || $quantity > self::MAX_QUANTITY) {
            throw new UserError(sprintf('Stock must be between 0 and %d.', self::MAX_QUANTITY));
        }

        $this->database->transaction(function () use ($sku, $quantity, $price): void {
            $product = $this->database->fetchOne(
                'SELECT id, quantity, price_cents, currency FROM product WHERE sku = ? FOR UPDATE',
                $sku,
            ) ?? throw new NotFound("There is no product with SKU $sku.");

            $oldPrice = new Money($product->int('price_cents'), $product->string('currency'));
            $newPrice = $price === null ? $oldPrice : Money::fromDecimal($price, $oldPrice->currency);

            if ($quantity === $product->int('quantity') && $newPrice->equals($oldPrice)) {
                return;
            }

            $this->database->execute(
                'UPDATE product SET quantity = ?, price_cents = ? WHERE id = ?',
                $quantity,
                $newPrice->cents,
                $product->int('id'),
            );
            $this->queue->productChanged($product->int('id'));
        });
    }
}
