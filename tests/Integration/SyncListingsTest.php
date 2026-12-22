<?php

declare(strict_types=1);

namespace ListingBridge\Tests\Integration;

use FakeEbay\FakeEbay;
use ListingBridge\Ebay\ConfigurationFailure;
use ListingBridge\Listing\ManagingApi;
use ListingBridge\Tests\Support\IntegrationTestCase;

final class SyncListingsTest extends IntegrationTestCase
{
    public function testSendsEveryListingAndParksOnlyTheRejectedOne(): void
    {
        self::assertSame('created: 0, synced: 5, failed: 1', $this->sync());

        self::assertSame(12, $this->quantityOnEbay('110000000001'));
        self::assertSame('done', $this->listing('NW-SW-24P')->string('status'));
        self::assertSame('parked', $this->listing('BX-FW-20')->string('status'));
        self::assertSame(['parked'], $this->eventsOf('BX-FW-20'));
    }

    public function testManyChangesBecomeOneUpdateWithTheLatestStock(): void
    {
        $this->sync();
        $callsBefore = $this->ebay->state['calls']['ReviseInventoryStatus'];

        foreach (range(11, 2) as $quantity) {
            $this->setStock('NW-SW-24P', $quantity);
        }

        self::assertSame('created: 0, synced: 1, failed: 0', $this->sync());
        self::assertSame($callsBefore + 1, $this->ebay->state['calls']['ReviseInventoryStatus']);
        self::assertSame(2, $this->quantityOnEbay('110000000001'));
    }

    public function testSavingTheSameStockSendsNothing(): void
    {
        $this->sync();
        $this->setStock('NW-SW-24P', 12);

        self::assertSame('created: 0, synced: 0, failed: 0', $this->sync());
    }

    public function testAChangeDuringTheCallIsNotLost(): void
    {
        $this->sync();
        $this->setStock('NW-SW-24P', 7);
        $this->http->duringNextCall = fn() => $this->newWorker()->changeStock()->set('NW-SW-24P', 6);

        // The first update sends 7. The change to 6 keeps the job due, so 6 follows.
        self::assertSame('created: 0, synced: 2, failed: 0', $this->sync());
        self::assertSame(6, $this->quantityOnEbay('110000000001'));
        self::assertSame('done', $this->listing('NW-SW-24P')->string('status'));
    }

    public function testWaitsLongerAfterEachFailureAndThenParks(): void
    {
        $this->sync();
        $this->setStock('NW-SW-24P', 7);
        $this->ebay->failNext(FakeEbay::FAULT_OUTAGE, times: 5);

        foreach ([60, 300, 900, 3600] as $delay) {
            $this->sync();
            self::assertSame('due', $this->listing('NW-SW-24P')->string('status'));

            $this->clock->advance($delay - 1);
            self::assertSame('created: 0, synced: 0, failed: 0', $this->sync(), 'It must not try too early.');
            $this->clock->advance(1);
        }
        $this->sync();

        self::assertSame('parked', $this->listing('NW-SW-24P')->string('status'));
        self::assertSame(5, $this->listing('NW-SW-24P')->int('attempts'));
    }

    public function testNewStockDoesNotShortenTheWaitDuringAnOutage(): void
    {
        $this->sync();
        $this->setStock('NW-SW-24P', 7);
        $this->ebay->failNext(FakeEbay::FAULT_OUTAGE);
        $this->sync();

        $this->setStock('NW-SW-24P', 6);
        self::assertSame('created: 0, synced: 0, failed: 0', $this->sync());

        $this->clock->advance(60);
        $this->sync();
        self::assertSame(6, $this->quantityOnEbay('110000000001'));
    }

    public function testARateLimitAnsweredWithHttp200IsTriedAgain(): void
    {
        $this->sync();
        $this->container->switchListing()->toListingApi('NW-SW-24P');
        $this->setStock('NW-SW-24P', 7);
        $this->ebay->failNext(FakeEbay::FAULT_RATE_LIMIT);

        self::assertSame('created: 0, synced: 0, failed: 1', $this->sync());
        $this->clock->advance(60);
        self::assertSame('created: 0, synced: 1, failed: 0', $this->sync());
        self::assertSame(7, $this->quantityOnEbay('110000000001'));
    }

    public function testAnExpiredTokenStopsTheRunWithoutCountingAttempts(): void
    {
        $this->ebay->failNext(FakeEbay::FAULT_EXPIRED_TOKEN);

        try {
            $this->sync();
            self::fail('The run should have stopped.');
        } catch (ConfigurationFailure) {
            self::assertSame(0, $this->listing('NW-SW-24P')->int('attempts'));
        }

        self::assertSame('created: 0, synced: 5, failed: 1', $this->sync(), 'The jobs are free again at once.');
    }

    public function testTwoWorkersNeverTakeTheSameJob(): void
    {
        $first = $this->container->queue->claimUpdates(ManagingApi::Trading, 4);
        $second = $this->newWorker()->queue->claimUpdates(ManagingApi::Trading, 4);

        self::assertCount(4, $first);
        self::assertCount(2, $second);
        self::assertSame([], array_intersect(array_column($first, 'listingId'), array_column($second, 'listingId')));
    }

    public function testJobsLockedByAnotherWorkerAreSkippedWithoutWaiting(): void
    {
        $other = $this->newWorker();

        $claimed = $other->database->transaction(function () use ($other): array {
            $other->database->fetchAll(
                'SELECT listing_id FROM sync_job WHERE listing_id = ? FOR UPDATE',
                $this->listing('NW-SW-24P')->int('id'),
            );

            return $this->container->queue->claimUpdates(ManagingApi::Trading, 10);
        });

        self::assertCount(5, $claimed);
        self::assertNotContains('NW-SW-24P', array_column($claimed, 'sku'));
    }

    public function testTheJobsOfACrashedWorkerAreTakenOver(): void
    {
        $crashed = $this->container->queue->claimUpdates(ManagingApi::Trading, 1)[0];
        $this->clock->advance(301);
        $takenOver = $this->newWorker()->queue->claimUpdates(ManagingApi::Trading, 1)[0];
        self::assertSame($crashed->listingId, $takenOver->listingId);

        // The first worker comes back to life, but its claim is no longer valid.
        $this->container->queue->markSynced($crashed);
        self::assertSame('due', $this->listing($crashed->sku)->string('status'));

        $this->container->queue->markSynced($takenOver);
        self::assertSame('done', $this->listing($crashed->sku)->string('status'));
    }

    public function testAPersonCanSetAParkedListingGoingAgain(): void
    {
        $this->sync();
        $this->container->queue->retryParked($this->listing('BX-FW-20')->int('id'));
        $this->ebay->state['listings']['110000000005']['ended'] = false;

        self::assertSame('created: 0, synced: 1, failed: 0', $this->sync());
        self::assertSame(['parked', 'retry_requested'], $this->eventsOf('BX-FW-20'));
    }
}
