<?php

declare(strict_types=1);

namespace ListingBridge\Catalog;

use ListingBridge\Support\UserError;

/** An amount in whole cents, so prices never pass through floating point. */
final readonly class Money
{
    public function __construct(public int $cents, public string $currency)
    {
        if ($cents < 1) {
            throw new UserError('A price must be greater than zero.');
        }
    }

    public static function fromDecimal(string $amount, string $currency): self
    {
        if (preg_match('/^(\d{1,7})(?:\.(\d{1,2}))?\z/', $amount, $parts) !== 1) {
            throw new UserError(sprintf('"%s" is not a valid price. Use a format like 149.99.', $amount));
        }

        return new self((int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0'), $currency);
    }

    public function toDecimal(): string
    {
        return sprintf('%d.%02d', intdiv($this->cents, 100), $this->cents % 100);
    }

    public function equals(self $other): bool
    {
        return $this->cents === $other->cents && $this->currency === $other->currency;
    }
}
