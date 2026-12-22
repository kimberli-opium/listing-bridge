<?php

declare(strict_types=1);

namespace ListingBridge\Ebay;

/** What only the Listing API is used for: creating listings and validating a switch. */
interface ListingPublisher
{
    /**
     * Repeating this with the same idempotency key does not create a second listing.
     *
     * @return string the ID of the listing on eBay
     * @throws EbayFailure
     */
    public function create(NewListing $listing): string;

    /**
     * Asks eBay whether it would accept the update, without changing the listing.
     *
     * @throws EbayFailure
     */
    public function validateUpdate(InventoryUpdate $update): void;
}
