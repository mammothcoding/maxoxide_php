<?php

/**
 * Validates MAX Mini App initData on a trusted backend.
 *
 * Run:
 *   MAX_BOT_TOKEN=your_token MAX_MINIAPP_INIT_DATA='...' php examples/miniapp_validation.php
 */

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Maxoxide\MiniAppValidationException;
use Maxoxide\MiniAppValidator;

$token = getenv('MAX_BOT_TOKEN');
$initData = getenv('MAX_MINIAPP_INIT_DATA');
if ($token === false || $token === '' || $initData === false || $initData === '') {
    fwrite(STDERR, "MAX_BOT_TOKEN and MAX_MINIAPP_INIT_DATA are required.\n");
    exit(1);
}

try {
    $validated = (new MiniAppValidator($token))->validate($initData);
    $userId = $validated->user !== null ? (string) $validated->user->id : 'not supplied';
    echo "Valid MAX Mini App data; user ID: {$userId}" . PHP_EOL;
} catch (MiniAppValidationException $error) {
    fwrite(STDERR, 'Mini App validation failed: ' . $error->getReason() . PHP_EOL);
    exit(2);
}
