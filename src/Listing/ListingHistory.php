<?php

declare(strict_types=1);

namespace ListingBridge\Listing;

use ListingBridge\Database\Database;
use ListingBridge\Support\Clock;

final readonly class ListingHistory
{
    private const int MAX_DETAIL_LENGTH = 500;

    public function __construct(private Database $database, private Clock $clock)
    {
    }

    public function record(int $listingId, ListingEvent $event, string $detail = ''): void
    {
        $this->database->execute(
            'INSERT INTO listing_event (listing_id, type, detail, created_at) VALUES (?, ?, ?, ?)',
            $listingId,
            $event->value,
            mb_substr($detail, 0, self::MAX_DETAIL_LENGTH),
            $this->clock->now(),
        );
    }
}
