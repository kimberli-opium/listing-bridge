<?php

declare(strict_types=1);

namespace ListingBridge\Tests\Integration;

use ListingBridge\Listing\ManagingApi;
use ListingBridge\Support\UserError;
use ListingBridge\Tests\Support\IntegrationTestCase;

final class SwitchListingTest extends IntegrationTestCase
{
    public function testMovesOneListingAndKeepsItsEbayId(): void
    {
        $this->sync();
        $this->container->switchListing()->toListingApi('NW-SW-24P');
        $this->setStock('NW-SW-24P', 7);
        $this->sync();

        self::assertSame('listing', $this->listing('NW-SW-24P')->string('managing_api'));
        self::assertSame('110000000001', $this->listing('NW-SW-24P')->string('ebay_listing_id'));
        self::assertSame(1, $this->ebay->state['calls']['UpdateInventory']);
        self::assertSame(7, $this->quantityOnEbay('110000000001'));
        self::assertSame('trading', $this->listing('NW-SW-48P')->string('managing_api'));
    }

    public function testTheDryRunOnlyValidates(): void
    {
        $this->container->switchListing()->toListingApi('NW-SW-24P');

        self::assertStringContainsString('"operationMode":"VALIDATE"', $this->http->bodies[0]);
        self::assertSame(0, $this->quantityOnEbay('110000000001'));
    }

    public function testAFailedDryRunChangesNothing(): void
    {
        try {
            $this->container->switchListing()->toListingApi('BX-PSU-2');
            self::fail('The dry run should have failed.');
        } catch (UserError $error) {
            self::assertStringContainsString('LSTNG_INVENTORY_LISTINGS_NOT_EDITABLE', $error->getMessage());
        }

        self::assertSame('trading', $this->listing('BX-PSU-2')->string('managing_api'));
        self::assertSame(['dry_run_failed'], $this->eventsOf('BX-PSU-2'));
    }

    public function testAListingCanBeSwitchedBack(): void
    {
        $this->container->switchListing()->toListingApi('NW-SW-24P');
        $this->container->switchListing()->backToTradingApi('NW-SW-24P');
        $this->sync();

        self::assertSame('trading', $this->listing('NW-SW-24P')->string('managing_api'));
        self::assertSame(12, $this->quantityOnEbay('110000000001'));
        self::assertSame(['switched', 'switched_back'], $this->eventsOf('NW-SW-24P'));
    }

    public function testAListingIsNotSwitchedWhileItIsBeingSynced(): void
    {
        $this->container->queue->claimUpdates(ManagingApi::Trading, 1);

        try {
            $this->container->switchListing()->toListingApi('NW-SW-24P');
            self::fail('The switch should have been refused.');
        } catch (UserError $error) {
            self::assertStringContainsString('being synced', $error->getMessage());
        }

        self::assertSame('trading', $this->listing('NW-SW-24P')->string('managing_api'));
    }

    public function testAListingIsNotSwitchedTwice(): void
    {
        $this->container->switchListing()->toListingApi('NW-SW-24P');

        $this->expectException(UserError::class);
        $this->container->switchListing()->toListingApi('NW-SW-24P');
    }
}
