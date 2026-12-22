<?php

declare(strict_types=1);

namespace ListingBridge\Sync;

final readonly class RetryPolicy
{
    /** Waiting time in seconds after the first, second, third and fourth failure. */
    private const array DELAYS = [60, 300, 900, 3600];

    /** @return int|null seconds to wait, or null when it is time to give up */
    public function delayAfter(int $failedAttempts): ?int
    {
        return self::DELAYS[$failedAttempts - 1] ?? null;
    }
}
