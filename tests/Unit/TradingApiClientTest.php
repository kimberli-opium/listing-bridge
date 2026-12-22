<?php

declare(strict_types=1);

namespace ListingBridge\Tests\Unit;

use ListingBridge\Ebay\Http\HttpClient;
use ListingBridge\Ebay\InventoryUpdater;
use ListingBridge\Ebay\TradingApiClient;

final class TradingApiClientTest extends InventoryUpdaterContract
{
    protected function createUpdater(HttpClient $http, string $token): InventoryUpdater
    {
        return new TradingApiClient($http, 'https://ebay.test/ws/api.dll', $token);
    }
}
