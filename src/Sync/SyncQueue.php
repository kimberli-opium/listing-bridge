<?php

declare(strict_types=1);

namespace ListingBridge\Sync;

use ListingBridge\Catalog\Money;
use ListingBridge\Database\Database;
use ListingBridge\Listing\ListingEvent;
use ListingBridge\Listing\ListingHistory;
use ListingBridge\Listing\ManagingApi;
use ListingBridge\Support\Clock;
use ListingBridge\Support\Data;
use ListingBridge\Support\UserError;

/**
 * The jobs waiting to be sent to eBay: one per listing, always for its latest state.
 *
 * A worker claims jobs in a short transaction and calls eBay after it has ended.
 * The claim expires, so the jobs of a crashed worker are picked up again. A worker
 * whose claim has been taken over can no longer write a result.
 *
 * Lock order is always product, listing, sync_job. Keep to it to avoid deadlocks.
 */
final readonly class SyncQueue
{
    private const string CLAIM_DURATION = '+5 minutes';
    private const int MAX_ERROR_LENGTH = 500;

    public function __construct(
        private Database $database,
        private Clock $clock,
        private RetryPolicy $retryPolicy,
        private ListingHistory $history,
    ) {
    }

    public function add(int $listingId): void
    {
        $this->database->execute(
            "INSERT INTO sync_job (listing_id, status, next_attempt_at) VALUES (?, 'due', ?)",
            $listingId,
            $this->clock->now(),
        );
    }

    /** Call inside the transaction that changes the product. */
    public function productChanged(int $productId): void
    {
        $listing = $this->database->fetchOne('SELECT id FROM listing WHERE product_id = ? FOR UPDATE', $productId);
        if ($listing === null) {
            return;
        }

        $this->database->execute('UPDATE listing SET revision = revision + 1 WHERE id = ?', $listing->int('id'));
        // A job that is already due keeps its waiting time, so that frequent
        // stock changes cannot keep calling eBay while it is down.
        $this->database->execute(
            "UPDATE sync_job SET status = 'due', attempts = 0, next_attempt_at = ?
             WHERE listing_id = ? AND status <> 'due'",
            $this->clock->now(),
            $listing->int('id'),
        );
    }

    /** @return list<SyncJob> jobs for listings that exist on eBay */
    public function claimUpdates(ManagingApi $api, int $limit): array
    {
        return $this->claim('l.ebay_listing_id IS NOT NULL', $api, $limit);
    }

    /** @return SyncJob|null a job for a listing that still has to be created */
    public function claimCreation(): ?SyncJob
    {
        return $this->claim('l.ebay_listing_id IS NULL', ManagingApi::Listing, 1)[0] ?? null;
    }

    /** Call inside a transaction that has locked the listing. */
    public function isBeingSynced(int $listingId): bool
    {
        return $this->database->fetchOne(
            'SELECT listing_id FROM sync_job WHERE listing_id = ? AND claimed_until > ? FOR UPDATE',
            $listingId,
            $this->clock->now(),
        ) !== null;
    }

    public function markSynced(SyncJob $job): void
    {
        $this->finish($job, function (int $currentRevision) use ($job): void {
            $this->database->execute(
                'UPDATE listing SET synced_revision = ? WHERE id = ?',
                $job->revision,
                $job->listingId,
            );
            // If stock changed while eBay was being called, there is still something to send.
            $this->update($job, $currentRevision === $job->revision ? 'done' : 'due', 0, $this->clock->now(), null);
        });
    }

    /**
     * Stores the new listing's ID and keeps the job due.
     *
     * After a timeout, a retry may return a listing that was created with older
     * numbers. Following up with a normal update makes sure eBay has the latest.
     */
    public function markCreated(SyncJob $job, string $ebayListingId): void
    {
        $this->finish($job, function () use ($job, $ebayListingId): void {
            $this->database->execute(
                'UPDATE listing SET ebay_listing_id = ? WHERE id = ?',
                $ebayListingId,
                $job->listingId,
            );
            $this->update($job, 'due', 0, $this->clock->now(), null);
            $this->history->record($job->listingId, ListingEvent::Created, "eBay listing $ebayListingId");
        });
    }

    /** Tries again later, or parks the job when it has failed too often. */
    public function markFailed(SyncJob $job, string $error): void
    {
        $failedAttempts = $job->failedAttempts + 1;
        $delay = $this->retryPolicy->delayAfter($failedAttempts);

        if ($delay === null) {
            $this->park($job, $error);

            return;
        }

        $this->finish($job, function () use ($job, $failedAttempts, $delay, $error): void {
            $this->update($job, 'due', $failedAttempts, $this->clock->now()->modify("+$delay seconds"), $error);
        });
    }

    /** Stops retrying until a person, or a new stock change, sets the job going again. */
    public function park(SyncJob $job, string $error): void
    {
        $this->finish($job, function () use ($job, $error): void {
            $this->update($job, 'parked', $job->failedAttempts + 1, $this->clock->now(), $error);
            $this->history->record($job->listingId, ListingEvent::Parked, $error);
        });
    }

    /** Gives a job back untouched, without counting a failed attempt. */
    public function release(SyncJob $job): void
    {
        $this->database->execute(
            'UPDATE sync_job SET claim_token = NULL, claimed_until = NULL WHERE listing_id = ? AND claim_token = ?',
            $job->listingId,
            $job->claimToken,
        );
    }

    public function retryParked(int $listingId): void
    {
        $this->database->transaction(function () use ($listingId): void {
            $changed = $this->database->execute(
                "UPDATE sync_job SET status = 'due', attempts = 0, next_attempt_at = ?
                 WHERE listing_id = ? AND status = 'parked'",
                $this->clock->now(),
                $listingId,
            );
            if ($changed === 0) {
                throw new UserError('This listing is not parked.');
            }
            $this->history->record($listingId, ListingEvent::RetryRequested);
        });
    }

    /**
     * @param 'l.ebay_listing_id IS NOT NULL'|'l.ebay_listing_id IS NULL' $condition
     * @return list<SyncJob>
     */
    private function claim(string $condition, ManagingApi $api, int $limit): array
    {
        return $this->database->transaction(function () use ($condition, $api, $limit): array {
            $now = $this->clock->now();
            $token = bin2hex(random_bytes(16));

            // SKIP LOCKED lets workers run side by side without waiting for each other.
            $rows = $this->database->fetchAll(
                "SELECT j.listing_id, j.attempts, l.revision, l.ebay_listing_id, l.idempotency_key,
                        p.sku, p.title, p.description, p.ebay_category_id, p.condition_id,
                        p.quantity, p.price_cents, p.currency
                 FROM sync_job j
                 JOIN listing l ON l.id = j.listing_id
                 JOIN product p ON p.id = l.product_id
                 WHERE j.status = 'due'
                   AND j.next_attempt_at <= ?
                   AND (j.claimed_until IS NULL OR j.claimed_until <= ?)
                   AND l.managing_api = ?
                   AND $condition
                 ORDER BY j.next_attempt_at, j.listing_id
                 LIMIT ?
                 FOR UPDATE SKIP LOCKED",
                $now,
                $now,
                $api->value,
                $limit,
            );

            $jobs = [];
            foreach ($rows as $row) {
                $this->database->execute(
                    'UPDATE sync_job SET claim_token = ?, claimed_until = ? WHERE listing_id = ?',
                    $token,
                    $now->modify(self::CLAIM_DURATION),
                    $row->int('listing_id'),
                );
                $jobs[] = self::toJob($row, $token);
            }

            return $jobs;
        });
    }

    /**
     * Writes a result, but only while this worker still holds the claim.
     *
     * @param callable(int $currentRevision): void $write
     */
    private function finish(SyncJob $job, callable $write): void
    {
        $this->database->transaction(function () use ($job, $write): void {
            $listing = $this->database->fetchOne(
                'SELECT revision FROM listing WHERE id = ? FOR UPDATE',
                $job->listingId,
            );
            $claim = $this->database->fetchOne(
                'SELECT listing_id FROM sync_job WHERE listing_id = ? AND claim_token = ? FOR UPDATE',
                $job->listingId,
                $job->claimToken,
            );

            if ($listing !== null && $claim !== null) {
                $write($listing->int('revision'));
            }
        });
    }

    /** @param 'due'|'done'|'parked' $status */
    private function update(
        SyncJob $job,
        string $status,
        int $attempts,
        \DateTimeImmutable $nextAttemptAt,
        ?string $error,
    ): void {
        $this->database->execute(
            'UPDATE sync_job
             SET status = ?, attempts = ?, next_attempt_at = ?, last_error = ?, claim_token = NULL, claimed_until = NULL
             WHERE listing_id = ?',
            $status,
            $attempts,
            $nextAttemptAt,
            $error === null ? null : mb_substr($error, 0, self::MAX_ERROR_LENGTH),
            $job->listingId,
        );
    }

    private static function toJob(Data $row, string $claimToken): SyncJob
    {
        return new SyncJob(
            listingId: $row->int('listing_id'),
            claimToken: $claimToken,
            revision: $row->int('revision'),
            failedAttempts: $row->int('attempts'),
            ebayListingId: $row->nullableString('ebay_listing_id'),
            idempotencyKey: $row->nullableString('idempotency_key'),
            sku: $row->string('sku'),
            title: $row->string('title'),
            description: $row->string('description'),
            categoryId: $row->string('ebay_category_id'),
            conditionId: $row->string('condition_id'),
            quantity: $row->int('quantity'),
            price: new Money($row->int('price_cents'), $row->string('currency')),
        );
    }
}
