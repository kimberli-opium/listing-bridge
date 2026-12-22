<?php

declare(strict_types=1);

namespace ListingBridge\Tests\Integration;

use FakeEbay\FakeEbay;
use ListingBridge\Support\UserError;
use ListingBridge\Tests\Support\IntegrationTestCase;

final class CreateListingTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->sync();
    }

    public function testCreatesAListingAndConfirmsItsStock(): void
    {
        $this->container->createListing()->forProduct('NW-SFP-10G');

        self::assertSame('created: 1, synced: 1, failed: 0', $this->sync());

        $listing = $this->listing('NW-SFP-10G');
        self::assertSame('done', $listing->string('status'));
        self::assertSame('listing', $listing->string('managing_api'));
        self::assertSame(100, $this->quantityOnEbay($listing->string('ebay_listing_id')));
        self::assertMatchesRegularExpression('/^[0-9A-F]{32}$/', $listing->string('idempotency_key'));
    }

    public function testALostAnswerDoesNotCreateASecondListingOrLeaveOldStock(): void
    {
        $this->container->createListing()->forProduct('NW-SFP-10G');
        $this->ebay->failNext(FakeEbay::FAULT_LOST_ANSWER);
        self::assertSame('created: 0, synced: 0, failed: 1', $this->sync());

        // eBay now has a listing with 100 in stock that we do not know about.
        $this->setStock('NW-SFP-10G', 95);
        $this->clock->advance(60);
        $this->sync();

        self::assertCount(1, $this->ebay->state['keys']);
        self::assertSame(95, $this->quantityOnEbay($this->listing('NW-SFP-10G')->string('ebay_listing_id')));
    }

    public function testAProductHasOnlyOneListing(): void
    {
        $this->expectException(UserError::class);

        $this->container->createListing()->forProduct('NW-SW-24P');
    }
}
