<?php

declare(strict_types=1);

namespace ListingBridge\Tests\Support;

use FakeEbay\FakeEbay;
use ListingBridge\Ebay\Http\CurlHttpClient;
use ListingBridge\Ebay\Http\HttpClient;
use ListingBridge\Ebay\TemporaryFailure;

/** Calls the fake eBay directly, without a network. */
final class InMemoryHttpClient implements HttpClient
{
    /** @var (\Closure(): void)|null runs once, while eBay is being called */
    public ?\Closure $duringNextCall = null;

    /** @var list<string> */
    public array $bodies = [];

    public function __construct(private readonly FakeEbay $ebay)
    {
    }

    public function post(string $url, array $headers, string $body): string
    {
        $this->bodies[] = $body;

        $answer = str_ends_with($url, '/graphql')
            ? $this->ebay->graphql(substr($headers['Authorization'], strlen('Bearer ')), $body)
            : $this->ebay->trading($headers['X-EBAY-API-IAF-TOKEN'], $body);

        $callback = $this->duringNextCall;
        $this->duringNextCall = null;
        if ($callback !== null) {
            $callback();
        }

        if ($answer['lost']) {
            throw new TemporaryFailure('Could not reach eBay: timeout');
        }
        CurlHttpClient::assertSuccessful($answer['status']);

        return $answer['body'];
    }
}
