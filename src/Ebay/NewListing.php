<?php

declare(strict_types=1);

namespace ListingBridge\Ebay;

use ListingBridge\Catalog\Money;
use ListingBridge\Sync\SyncJob;

final readonly class NewListing
{
    public function __construct(
        public string $idempotencyKey,
        public string $sku,
        public string $title,
        public string $description,
        public string $categoryId,
        public string $conditionId,
        public int $quantity,
        public Money $price,
    ) {
    }

    public static function fromJob(SyncJob $job): self
    {
        return new self(
            $job->idempotencyKey ?? throw new \LogicException('The listing has no idempotency key.'),
            $job->sku,
            $job->title,
            $job->description,
            $job->categoryId,
            $job->conditionId,
            $job->quantity,
            $job->price,
        );
    }
}
