<?php

declare(strict_types=1);

namespace ListingBridge\Support;

interface Clock
{
    /** The current time in UTC. */
    public function now(): \DateTimeImmutable;
}
