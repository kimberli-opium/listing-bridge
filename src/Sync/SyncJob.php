<?php

declare(strict_types=1);

namespace ListingBridge\Sync;

use ListingBridge\Catalog\Money;

/** One claimed job, holding the listing's state at the moment it was claimed. */
final readonly class SyncJob
{
    public function __construct(
        public int $listingId,
        public string $claimToken,
        public int $revision,
        public int $failedAttempts,
        public ?string $ebayListingId,
        public ?string $idempotencyKey,
        public string $sku,
        public string $title,
        public string $description,
        public string $categoryId,
        public string $conditionId,
        public int $quantity,
        public Money $price,
    ) {
    }
}
