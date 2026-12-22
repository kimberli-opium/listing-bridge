<?php

declare(strict_types=1);

namespace ListingBridge;

use ListingBridge\Catalog\ChangeStock;
use ListingBridge\Database\Database;
use ListingBridge\Database\MigrationRunner;
use ListingBridge\Ebay\Http\CurlHttpClient;
use ListingBridge\Ebay\Http\HttpClient;
use ListingBridge\Ebay\ListingApiClient;
use ListingBridge\Ebay\TradingApiClient;
use ListingBridge\Listing\CreateListing;
use ListingBridge\Listing\ListingHistory;
use ListingBridge\Listing\ListingOverview;
use ListingBridge\Listing\SwitchListing;
use ListingBridge\Support\Clock;
use ListingBridge\Support\SystemClock;
use ListingBridge\Sync\RetryPolicy;
use ListingBridge\Sync\SyncListings;
use ListingBridge\Sync\SyncQueue;

/** The one place where objects are created and connected. The tests swap the last two arguments. */
final readonly class Container
{
    public Database $database;
    public SyncQueue $queue;
    private ListingHistory $history;
    private ListingApiClient $listingApi;
    private TradingApiClient $tradingApi;

    public function __construct(Config $config, ?HttpClient $http = null, Clock $clock = new SystemClock())
    {
        $http ??= new CurlHttpClient($config->httpTimeoutSeconds);

        $this->database = Database::connect(
            $config->dbHost,
            $config->dbPort,
            $config->dbUser,
            $config->dbPassword,
            $config->dbName,
        );
        $this->history = new ListingHistory($this->database, $clock);
        $this->queue = new SyncQueue($this->database, $clock, new RetryPolicy(), $this->history);
        $this->tradingApi = new TradingApiClient($http, $config->tradingApiUrl, $config->ebayToken);
        $this->listingApi = new ListingApiClient(
            $http,
            $config->listingApiUrl,
            $config->ebayToken,
            $config->marketplace,
            $config->itemCountry,
        );
    }

    public function migrations(): MigrationRunner
    {
        return new MigrationRunner($this->database, dirname(__DIR__) . '/migrations');
    }

    public function demoData(): DemoData
    {
        return new DemoData($this->database, $this->queue);
    }

    public function syncListings(): SyncListings
    {
        return new SyncListings($this->queue, $this->tradingApi, $this->listingApi, $this->listingApi);
    }

    public function changeStock(): ChangeStock
    {
        return new ChangeStock($this->database, $this->queue);
    }

    public function createListing(): CreateListing
    {
        return new CreateListing($this->database, $this->queue);
    }

    public function switchListing(): SwitchListing
    {
        return new SwitchListing($this->database, $this->listingApi, $this->queue, $this->history);
    }

    public function overview(): ListingOverview
    {
        return new ListingOverview($this->database);
    }
}
