<?php

declare(strict_types=1);

namespace ListingBridge\Web;

final readonly class Request
{
    public function __construct(
        public string $method,
        public string $path,
        public string $csrfToken = '',
        public string $body = '',
    ) {
    }

    public static function fromGlobals(): self
    {
        return new self(
            self::server('REQUEST_METHOD'),
            (string) parse_url(self::server('REQUEST_URI'), PHP_URL_PATH),
            self::server('HTTP_X_CSRF_TOKEN'),
            (string) file_get_contents('php://input'),
        );
    }

    private static function server(string $name): string
    {
        $value = $_SERVER[$name] ?? '';

        return is_string($value) ? $value : '';
    }
}
