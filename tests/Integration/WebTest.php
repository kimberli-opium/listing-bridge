<?php

declare(strict_types=1);

namespace ListingBridge\Tests\Integration;

use ListingBridge\Tests\Support\IntegrationTestCase;
use ListingBridge\Web\Application;
use ListingBridge\Web\Request;
use ListingBridge\Web\Response;
use PHPUnit\Framework\Attributes\TestWith;

final class WebTest extends IntegrationTestCase
{
    private const string TOKEN = 'token-from-the-session';

    public function testThePageEscapesWhatItShows(): void
    {
        $this->container->database->execute(
            "UPDATE product SET title = '<script>alert(1)</script>' WHERE sku = 'NW-SW-24P'",
        );

        $response = $this->handle(new Request('GET', '/'));

        self::assertSame(200, $response->status);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $response->body);
        self::assertStringNotContainsString('<script>alert', $response->body);
    }

    public function testSavesStock(): void
    {
        $response = $this->handle(self::saveStock('NW-SW-24P', '{"quantity": 7}'));

        self::assertSame(200, $response->status);
        $this->sync();
        self::assertSame(7, $this->quantityOnEbay('110000000001'));
    }

    #[TestWith([''])]
    #[TestWith(['wrong'])]
    public function testRefusesAChangeWithoutAValidToken(string $token): void
    {
        $response = $this->handle(self::saveStock('NW-SW-24P', '{"quantity": 7}', $token));

        self::assertSame(403, $response->status);
        self::assertSame(1, $this->listing('NW-SW-24P')->int('revision'));
    }

    #[TestWith(['{"quantity": -1}'])]
    #[TestWith(['{"quantity": "7"}'])]
    #[TestWith(['{"quantity": null}'])]
    #[TestWith(['not json'])]
    public function testExplainsInvalidStock(string $body): void
    {
        $response = $this->handle(self::saveStock('NW-SW-24P', $body));

        self::assertSame(422, $response->status);
        self::assertStringContainsString('Stock must be', $response->body);
    }

    public function testAnswersNotFound(): void
    {
        self::assertSame(404, $this->handle(new Request('GET', '/nothing'))->status);
        self::assertSame(404, $this->handle(self::saveStock('NO-SUCH-SKU', '{"quantity": 7}'))->status);
    }

    public function testOnlyAParkedListingCanBeTriedAgain(): void
    {
        $this->sync();
        $retry = fn(string $sku): Response => $this->handle(
            new Request('POST', "/api/listings/{$this->listing($sku)->int('id')}/retry", self::TOKEN),
        );

        self::assertSame(422, $retry('NW-SW-24P')->status);
        self::assertSame(200, $retry('BX-FW-20')->status);
    }

    private function handle(Request $request): Response
    {
        return new Application($this->container, self::TOKEN, dirname(__DIR__, 2) . '/templates')->handle($request);
    }

    private static function saveStock(string $sku, string $body, string $token = self::TOKEN): Request
    {
        return new Request('POST', "/api/products/$sku/stock", $token, $body);
    }
}
