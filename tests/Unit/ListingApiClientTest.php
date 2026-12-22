<?php

declare(strict_types=1);

namespace ListingBridge\Tests\Unit;

use ListingBridge\Ebay\Http\HttpClient;
use ListingBridge\Ebay\InventoryUpdater;
use ListingBridge\Ebay\ListingApiClient;

final class ListingApiClientTest extends InventoryUpdaterContract
{
    protected function createUpdater(HttpClient $http, string $token): InventoryUpdater
    {
        return new ListingApiClient($http, 'https://ebay.test/graphql', $token, 'EBAY_US', 'US');
    }
}
