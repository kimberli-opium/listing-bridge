<?php

declare(strict_types=1);

namespace ListingBridge\Ebay;

/** eBay's answer for each listing in a call. One listing can fail while the others succeed. */
final class UpdateResults
{
    /** @var array<array-key, true> */
    private array $accepted = [];

    /** @var array<array-key, string> */
    private array $rejected = [];

    public function accept(string $ebayListingId): void
    {
        $this->accepted[$ebayListingId] = true;
    }

    public function reject(string $ebayListingId, string $reason): void
    {
        $this->rejected[$ebayListingId] = $reason;
    }

    public function isAccepted(string $ebayListingId): bool
    {
        return isset($this->accepted[$ebayListingId]);
    }

    /** @return string|null the reason, or null when the listing was not rejected */
    public function rejectionOf(string $ebayListingId): ?string
    {
        return $this->rejected[$ebayListingId] ?? null;
    }
}
