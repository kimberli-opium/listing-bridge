<?php

declare(strict_types=1);

use FakeEbay\FakeEbay;

require __DIR__ . '/FakeEbay.php';

$server = static function (string $name): string {
    $value = $_SERVER[$name] ?? '';

    return is_string($value) ? $value : '';
};

// Entry point of the fake eBay server. The state lives in one locked file.
$file = fopen('/tmp/fake-ebay.json', 'c+');
if ($file === false || !flock($file, LOCK_EX)) {
    throw new RuntimeException('Cannot open the state file.');
}
$saved = stream_get_contents($file);
if ($saved === false || $saved === '') {
    $ebay = FakeEbay::withDemoListings();
} else {
    /** @phpstan-ignore argument.type (written by this script below) */
    $ebay = new FakeEbay(json_decode($saved, true, flags: JSON_THROW_ON_ERROR));
}

$path = parse_url($server('REQUEST_URI'), PHP_URL_PATH);
$body = (string) file_get_contents('php://input');
$answer = ['status' => 200, 'body' => '', 'lost' => false];

switch ($path) {
    case '/ws/api.dll':
        $answer = $ebay->trading($server('HTTP_X_EBAY_API_IAF_TOKEN'), $body);
        break;
    case '/graphql':
        $token = preg_replace('/^Bearer /', '', $server('HTTP_AUTHORIZATION'));
        $answer = $ebay->graphql((string) $token, $body);
        break;
    case '/_fail':
        parse_str($server('QUERY_STRING'), $query);
        $ebay->failNext(is_string($query['fault'] ?? null) ? $query['fault'] : '');
        break;
    case '/_state':
        $answer['body'] = json_encode($ebay->state, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n";
        break;
    default:
        $answer['status'] = 404;
}

rewind($file);
ftruncate($file, 0);
fwrite($file, json_encode($ebay->state, JSON_THROW_ON_ERROR));
fclose($file);

if ($answer['lost']) {
    sleep(30); // Longer than the client is willing to wait.
}

http_response_code($answer['status']);
header('Content-Type: ' . ($path === '/ws/api.dll' ? 'text/xml' : 'application/json'));
echo $answer['body'];
