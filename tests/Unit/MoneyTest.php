<?php

declare(strict_types=1);

namespace ListingBridge\Tests\Unit;

use ListingBridge\Catalog\Money;
use ListingBridge\Support\UserError;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    #[TestWith(['149.99', 14999, '149.99'])]
    #[TestWith(['149.9', 14990, '149.90'])]
    #[TestWith(['149', 14900, '149.00'])]
    #[TestWith(['0.05', 5, '0.05'])]
    #[TestWith(['1.15', 115, '1.15'])]
    public function testReadsAndWritesDecimals(string $input, int $cents, string $output): void
    {
        $money = Money::fromDecimal($input, 'USD');

        self::assertSame($cents, $money->cents);
        self::assertSame($output, $money->toDecimal());
    }

    #[TestWith([''])]
    #[TestWith(['0'])]
    #[TestWith(['-5'])]
    #[TestWith(['1.999'])]
    #[TestWith(['1,50'])]
    #[TestWith(['1e3'])]
    #[TestWith(["5\n"])]
    public function testRefusesAnythingElse(string $input): void
    {
        $this->expectException(UserError::class);

        Money::fromDecimal($input, 'USD');
    }
}
