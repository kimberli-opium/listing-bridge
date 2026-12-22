<?php

declare(strict_types=1);

namespace ListingBridge\Listing;

use ListingBridge\Catalog\Money;
use ListingBridge\Database\Database;
use ListingBridge\Ebay\InventoryUpdate;
use ListingBridge\Ebay\ListingPublisher;
use ListingBridge\Ebay\PermanentFailure;
use ListingBridge\Support\Data;
use ListingBridge\Support\NotFound;
use ListingBridge\Support\UserError;
use ListingBridge\Sync\SyncQueue;

/** Changes which eBay API manages a listing. The eBay listing itself stays the same. */
final readonly class SwitchListing
{
    public function __construct(
        private Database $database,
        private ListingPublisher $publisher,
        private SyncQueue $queue,
        private ListingHistory $history,
    ) {
    }

    /** Moves a listing to the Listing API, but only after eBay has accepted a dry run. */
    public function toListingApi(string $sku): void
    {
        $listing = $this->find($sku);
        $this->assertManagedBy(ManagingApi::Trading, $listing, $sku);

        try {
            $this->publisher->validateUpdate(new InventoryUpdate(
                $listing->string('ebay_listing_id'),
                $listing->int('quantity'),
                new Money($listing->int('price_cents'), $listing->string('currency')),
            ));
        } catch (PermanentFailure $failure) {
            $this->history->record($listing->int('id'), ListingEvent::DryRunFailed, $failure->getMessage());

            throw new UserError("$sku was not switched. eBay rejected the dry run: {$failure->getMessage()}");
        }

        $this->change($sku, ManagingApi::Trading, ManagingApi::Listing, ListingEvent::Switched);
    }

    public function backToTradingApi(string $sku): void
    {
        $this->change($sku, ManagingApi::Listing, ManagingApi::Trading, ListingEvent::SwitchedBack);
    }

    private function change(string $sku, ManagingApi $from, ManagingApi $to, ListingEvent $event): void
    {
        $this->database->transaction(function () use ($sku, $from, $to, $event): void {
            // Checked again under a lock: the dry run took time, and things may have changed.
            $listing = $this->find($sku, 'FOR UPDATE');
            $this->assertManagedBy($from, $listing, $sku);
            $listingId = $listing->int('id');

            if ($this->queue->isBeingSynced($listingId)) {
                throw new UserError("$sku is being synced right now. Try again in a moment.");
            }

            $this->database->execute('UPDATE listing SET managing_api = ? WHERE id = ?', $to->value, $listingId);
            $this->history->record($listingId, $event);
        });
    }

    /** @param ''|'FOR UPDATE' $lock */
    private function find(string $sku, string $lock = ''): Data
    {
        return $this->database->fetchOne(
            "SELECT l.id, l.ebay_listing_id, l.managing_api, p.quantity, p.price_cents, p.currency
             FROM product p JOIN listing l ON l.product_id = p.id
             WHERE p.sku = ? $lock",
            $sku,
        ) ?? throw new NotFound("There is no listing for SKU $sku.");
    }

    private function assertManagedBy(ManagingApi $expected, Data $listing, string $sku): void
    {
        if (!$listing->has('ebay_listing_id')) {
            throw new UserError("$sku has not been created on eBay yet.");
        }

        $actual = ManagingApi::from($listing->string('managing_api'));
        if ($actual !== $expected) {
            throw new UserError("$sku is already managed by the {$actual->name} API.");
        }
    }
}
