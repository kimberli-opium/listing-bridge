<?php

declare(strict_types=1);

namespace ListingBridge\Ebay\Http;

use ListingBridge\Ebay\ConfigurationFailure;
use ListingBridge\Ebay\TemporaryFailure;

final readonly class CurlHttpClient implements HttpClient
{
    public function __construct(private int $timeoutSeconds)
    {
    }

    public function post(string $url, array $headers, string $body): string
    {
        if ($url === '') {
            throw new ConfigurationFailure('The eBay address is empty.');
        }

        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = "$name: $value";
        }

        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => $this->timeoutSeconds,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
        ]);
        $response = curl_exec($curl);

        if (!is_string($response)) {
            throw new TemporaryFailure('Could not reach eBay: ' . curl_error($curl));
        }

        self::assertSuccessful(curl_getinfo($curl, CURLINFO_RESPONSE_CODE));

        return $response;
    }

    /** Shared with the in-memory client used in the tests, so both treat a status the same way. */
    public static function assertSuccessful(int $status): void
    {
        match (true) {
            $status >= 200 && $status < 300 => null,
            $status === 429 || $status >= 500 => throw new TemporaryFailure("eBay answered with HTTP $status."),
            default => throw new ConfigurationFailure("eBay refused the request with HTTP $status."),
        };
    }
}
