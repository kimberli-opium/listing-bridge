<?php

declare(strict_types=1);

use ListingBridge\Config;
use ListingBridge\Container;
use ListingBridge\Web\Application;
use ListingBridge\Web\Request;
use ListingBridge\Web\Response;

require dirname(__DIR__) . '/vendor/autoload.php';

try {
    session_start([
        'name' => 'listing_bridge',
        'cookie_httponly' => true,
        'cookie_samesite' => 'Strict',
        'cookie_secure' => ($_SERVER['HTTPS'] ?? '') === 'on',
        'use_strict_mode' => true,
    ]);
    $csrfToken = $_SESSION['csrf_token'] ?? null;
    if (!is_string($csrfToken)) {
        $csrfToken = $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    session_write_close();

    $application = new Application(
        new Container(Config::fromEnvironment()),
        $csrfToken,
        dirname(__DIR__) . '/templates',
    );
    $application->handle(Request::fromGlobals())->send();
} catch (Throwable $error) {
    // The details go to the server log. The visitor only learns that something failed.
    error_log((string) $error);
    Response::error('Something went wrong.', 500)->send();
}
