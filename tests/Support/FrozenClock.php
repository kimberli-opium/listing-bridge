<?php

declare(strict_types=1);

namespace ListingBridge\Tests\Support;

use ListingBridge\Support\Clock;

final class FrozenClock implements Clock
{
    private \DateTimeImmutable $now;

    public function __construct()
    {
        $this->now = new \DateTimeImmutable('2027-01-04 09:00:00', new \DateTimeZone('UTC'));
    }

    public function now(): \DateTimeImmutable
    {
        return $this->now;
    }

    public function advance(int $seconds): void
    {
        $this->now = $this->now->modify("+$seconds seconds");
    }
}
