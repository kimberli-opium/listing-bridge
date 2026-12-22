<?php

declare(strict_types=1);

namespace ListingBridge\Tests\Unit;

use FakeEbay\FakeEbay;
use ListingBridge\Catalog\Money;
use ListingBridge\Ebay\ConfigurationFailure;
use ListingBridge\Ebay\Http\HttpClient;
use ListingBridge\Ebay\InventoryUpdate;
use ListingBridge\Ebay\InventoryUpdater;
use ListingBridge\Ebay\TemporaryFailure;
use ListingBridge\Tests\Support\InMemoryHttpClient;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** The behaviour that both eBay clients must share. Each has its own small subclass. */
abstract class InventoryUpdaterContract extends TestCase
{
    private const string FIRST = '110000000001';
    private const string SECOND = '110000000002';
    private const string ENDED = '110000000005';

    private FakeEbay $ebay;
    private InventoryUpdater $updater;

    abstract protected function createUpdater(HttpClient $http, string $token): InventoryUpdater;

    protected function setUp(): void
    {
        $this->ebay = FakeEbay::withDemoListings();
        $this->updater = $this->createUpdater(new InMemoryHttpClient($this->ebay), FakeEbay::TOKEN);
    }

    public function testUpdatesStockAndPrice(): void
    {
        $results = $this->updater->update([self::update(self::FIRST, 7), self::update(self::SECOND, 0)]);

        self::assertTrue($results->isAccepted(self::FIRST));
        self::assertTrue($results->isAccepted(self::SECOND));
        self::assertSame(7, $this->ebay->state['listings'][self::FIRST]['quantity']);
        self::assertSame('149.90', $this->ebay->state['listings'][self::FIRST]['price']);
        self::assertSame(0, $this->ebay->state['listings'][self::SECOND]['quantity']);
    }

    public function testOneRejectedListingDoesNotAffectTheOthers(): void
    {
        $results = $this->updater->update([
            self::update(self::FIRST, 7),
            self::update(self::ENDED, 8),
            self::update(self::SECOND, 9),
        ]);

        self::assertTrue($results->isAccepted(self::FIRST));
        self::assertTrue($results->isAccepted(self::SECOND));
        self::assertFalse($results->isAccepted(self::ENDED));
        self::assertStringContainsString('ended', (string) $results->rejectionOf(self::ENDED));
        self::assertNull($results->rejectionOf(self::FIRST));
        self::assertSame(9, $this->ebay->state['listings'][self::SECOND]['quantity']);
    }

    public function testReportsASingleRejectedListing(): void
    {
        $results = $this->updater->update([self::update(self::ENDED, 8)]);

        self::assertNotNull($results->rejectionOf(self::ENDED));
    }

    #[TestWith([FakeEbay::FAULT_OUTAGE])]
    #[TestWith([FakeEbay::FAULT_LOST_ANSWER])]
    #[TestWith([FakeEbay::FAULT_RATE_LIMIT])]
    public function testReportsTroubleAtEbayAsTemporary(string $fault): void
    {
        $this->ebay->failNext($fault);

        $this->expectException(TemporaryFailure::class);
        $this->updater->update([self::update(self::FIRST, 7)]);
    }

    public function testReportsAnUnreadableAnswerAsTemporary(): void
    {
        $http = $this->createStub(HttpClient::class);
        $http->method('post')->willReturn('<html>Bad gateway');

        $this->expectException(TemporaryFailure::class);
        $this->createUpdater($http, FakeEbay::TOKEN)->update([self::update(self::FIRST, 7)]);
    }

    public function testReportsABadTokenAsAConfigurationProblem(): void
    {
        $updater = $this->createUpdater(new InMemoryHttpClient($this->ebay), 'wrong-token');

        $this->expectException(ConfigurationFailure::class);
        $updater->update([self::update(self::FIRST, 7)]);
    }

    private static function update(string $ebayListingId, int $quantity): InventoryUpdate
    {
        return new InventoryUpdate($ebayListingId, $quantity, new Money(14990, 'USD'));
    }
}
