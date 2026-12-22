<?php

declare(strict_types=1);

namespace ListingBridge\Ebay;

use ListingBridge\Catalog\Money;
use ListingBridge\Sync\SyncJob;

/** The stock and price a listing should show. Always totals, so sending it twice is harmless. */
final readonly class InventoryUpdate
{
    public function __construct(public string $ebayListingId, public int $quantity, public Money $price)
    {
    }

    public static function fromJob(SyncJob $job): self
    {
        return new self(
            $job->ebayListingId ?? throw new \LogicException('The listing has not been created yet.'),
            $job->quantity,
            $job->price,
        );
    }
}
