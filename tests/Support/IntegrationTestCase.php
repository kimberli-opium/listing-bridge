<?php

declare(strict_types=1);

namespace ListingBridge\Tests\Support;

use FakeEbay\FakeEbay;
use ListingBridge\Config;
use ListingBridge\Container;
use ListingBridge\Support\Data;
use PHPUnit\Framework\TestCase;

/** Runs against a real MariaDB, with the demo products and an in-memory eBay. */
abstract class IntegrationTestCase extends TestCase
{
    private const array TABLES = ['listing_event', 'sync_job', 'listing', 'product'];

    protected FakeEbay $ebay;
    protected InMemoryHttpClient $http;
    protected FrozenClock $clock;
    protected Container $container;

    protected function setUp(): void
    {
        $config = Config::fromEnvironment();
        if (!str_ends_with($config->dbName, '_test')) {
            self::fail('These tests empty the database. Its name must end in "_test".');
        }

        $this->ebay = FakeEbay::withDemoListings();
        $this->http = new InMemoryHttpClient($this->ebay);
        $this->clock = new FrozenClock();
        $this->container = $this->newWorker();

        $this->container->migrations()->run();
        foreach (self::TABLES as $table) {
            $this->container->database->execute("DELETE FROM $table");
        }
        $this->container->demoData()->seed();
    }

    /** A second set of objects with its own database connection, like another process. */
    protected function newWorker(): Container
    {
        return new Container(Config::fromEnvironment(), $this->http, $this->clock);
    }

    protected function sync(): string
    {
        return (string) $this->container->syncListings()->run();
    }

    protected function setStock(string $sku, int $quantity, ?string $price = null): void
    {
        $this->container->changeStock()->set($sku, $quantity, $price);
    }

    protected function listing(string $sku): Data
    {
        $row = $this->container->database->fetchOne(
            'SELECT l.*, j.status, j.attempts, j.next_attempt_at, j.last_error
             FROM listing l
             JOIN product p ON p.id = l.product_id
             JOIN sync_job j ON j.listing_id = l.id
             WHERE p.sku = ?',
            $sku,
        );
        self::assertNotNull($row, "No listing for $sku");

        return $row;
    }

    /** @return list<string> */
    protected function eventsOf(string $sku): array
    {
        return array_map(
            static fn(Data $row): string => $row->string('type'),
            $this->container->database->fetchAll(
                'SELECT type FROM listing_event WHERE listing_id = ? ORDER BY id',
                $this->listing($sku)->int('id'),
            ),
        );
    }

    protected function quantityOnEbay(string $ebayListingId): int
    {
        return $this->ebay->state['listings'][$ebayListingId]['quantity'];
    }
}
