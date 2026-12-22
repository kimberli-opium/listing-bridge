<?php

declare(strict_types=1);

namespace ListingBridge\Sync;

use ListingBridge\Ebay\ConfigurationFailure;
use ListingBridge\Ebay\InventoryUpdate;
use ListingBridge\Ebay\InventoryUpdater;
use ListingBridge\Ebay\ListingPublisher;
use ListingBridge\Ebay\NewListing;
use ListingBridge\Ebay\PermanentFailure;
use ListingBridge\Ebay\TemporaryFailure;
use ListingBridge\Listing\ManagingApi;

/** Sends every due listing to eBay. Run by cron; several runs may safely overlap. */
final readonly class SyncListings
{
    public function __construct(
        private SyncQueue $queue,
        private InventoryUpdater $tradingApi,
        private InventoryUpdater $listingApi,
        private ListingPublisher $publisher,
    ) {
    }

    /** @throws ConfigurationFailure when eBay cannot be used at all; the jobs stay due */
    public function run(): SyncReport
    {
        $report = new SyncReport();

        $this->createListings($report);
        $this->updateListings(ManagingApi::Trading, $this->tradingApi, $report);
        $this->updateListings(ManagingApi::Listing, $this->listingApi, $report);

        return $report;
    }

    private function createListings(SyncReport $report): void
    {
        while (($job = $this->queue->claimCreation()) !== null) {
            try {
                $this->queue->markCreated($job, $this->publisher->create(NewListing::fromJob($job)));
                $report->created++;
            } catch (PermanentFailure $failure) {
                $this->queue->park($job, $failure->getMessage());
                $report->failed++;
            } catch (TemporaryFailure $failure) {
                $this->queue->markFailed($job, $failure->getMessage());
                $report->failed++;

                return; // eBay is in trouble. Leave the other jobs for the next run.
            } catch (ConfigurationFailure $failure) {
                $this->queue->release($job);

                throw $failure;
            }
        }
    }

    private function updateListings(ManagingApi $api, InventoryUpdater $updater, SyncReport $report): void
    {
        while (($jobs = $this->queue->claimUpdates($api, InventoryUpdater::MAX_BATCH_SIZE)) !== []) {
            try {
                $results = $updater->update(array_map(InventoryUpdate::fromJob(...), $jobs));
            } catch (TemporaryFailure $failure) {
                foreach ($jobs as $job) {
                    $this->queue->markFailed($job, $failure->getMessage());
                    $report->failed++;
                }

                return; // eBay is in trouble. Leave the other jobs for the next run.
            } catch (ConfigurationFailure $failure) {
                foreach ($jobs as $job) {
                    $this->queue->release($job);
                }

                throw $failure;
            }

            foreach ($jobs as $job) {
                $rejection = $results->rejectionOf((string) $job->ebayListingId);

                if ($results->isAccepted((string) $job->ebayListingId)) {
                    $this->queue->markSynced($job);
                    $report->synced++;
                } elseif ($rejection !== null) {
                    $this->queue->park($job, $rejection);
                    $report->failed++;
                } else {
                    $this->queue->markFailed($job, 'eBay did not report a result for this listing.');
                    $report->failed++;
                }
            }
        }
    }
}
