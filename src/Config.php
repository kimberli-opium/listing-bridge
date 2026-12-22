<?php

declare(strict_types=1);

namespace ListingBridge;

/** Settings from environment variables. Secrets have no default, so a missing one fails at start-up. */
final readonly class Config
{
    public function __construct(
        public string $dbHost,
        public int $dbPort,
        public string $dbUser,
        #[\SensitiveParameter]
        public string $dbPassword,
        public string $dbName,
        public string $tradingApiUrl,
        public string $listingApiUrl,
        #[\SensitiveParameter]
        public string $ebayToken,
        public string $marketplace,
        public string $itemCountry,
        public int $httpTimeoutSeconds,
    ) {
    }

    public static function fromEnvironment(): self
    {
        return new self(
            dbHost: self::read('DB_HOST'),
            dbPort: (int) self::read('DB_PORT', '3306'),
            dbUser: self::read('DB_USER'),
            dbPassword: self::read('DB_PASSWORD'),
            dbName: self::read('DB_NAME'),
            tradingApiUrl: self::read('EBAY_TRADING_URL'),
            listingApiUrl: self::read('EBAY_LISTING_URL'),
            ebayToken: self::read('EBAY_TOKEN'),
            marketplace: self::read('EBAY_MARKETPLACE', 'EBAY_US'),
            itemCountry: self::read('EBAY_ITEM_COUNTRY', 'US'),
            httpTimeoutSeconds: (int) self::read('EBAY_TIMEOUT_SECONDS', '10'),
        );
    }

    private static function read(string $name, ?string $default = null): string
    {
        $value = getenv($name);

        if ($value === false || $value === '') {
            return $default ?? throw new \RuntimeException("Environment variable $name is not set.");
        }

        return $value;
    }
}
