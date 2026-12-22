<?php

declare(strict_types=1);

namespace ListingBridge\Ebay\Http;

use ListingBridge\Ebay\ConfigurationFailure;
use ListingBridge\Ebay\TemporaryFailure;

interface HttpClient
{
    /**
     * @param array<string, string> $headers
     * @return string the body of a successful response
     * @throws TemporaryFailure|ConfigurationFailure
     */
    public function post(string $url, array $headers, string $body): string;
}
