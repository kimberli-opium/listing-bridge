<?php

declare(strict_types=1);

namespace ListingBridge\Web;

final readonly class Response
{
    private const array SECURITY_HEADERS = [
        'Content-Security-Policy' => "default-src 'self'; frame-ancestors 'none'; base-uri 'none'",
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'same-origin',
        'Cache-Control' => 'no-store',
    ];

    private function __construct(public int $status, public string $contentType, public string $body)
    {
    }

    public static function html(string $body): self
    {
        return new self(200, 'text/html; charset=utf-8', $body);
    }

    /** @param array<array-key, mixed> $data */
    public static function json(array $data, int $status = 200): self
    {
        return new self($status, 'application/json', json_encode($data, JSON_THROW_ON_ERROR));
    }

    public static function error(string $message, int $status): self
    {
        return self::json(['error' => $message], $status);
    }

    public function send(): void
    {
        http_response_code($this->status);
        header("Content-Type: {$this->contentType}");
        foreach (self::SECURITY_HEADERS as $name => $value) {
            header("$name: $value");
        }

        echo $this->body;
    }
}
