<?php

declare(strict_types=1);

namespace ListingBridge\Tests\Unit;

use ListingBridge\Sync\RetryPolicy;
use PHPUnit\Framework\TestCase;

final class RetryPolicyTest extends TestCase
{
    public function testWaitsLongerEachTimeAndThenGivesUp(): void
    {
        $policy = new RetryPolicy();

        self::assertSame(
            [60, 300, 900, 3600, null],
            array_map($policy->delayAfter(...), [1, 2, 3, 4, 5]),
        );
    }
}
