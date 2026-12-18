<?php

/**
 * Builds a Bot with explicit production network policy without making a request.
 *
 * Run:
 *   MAX_BOT_TOKEN=your_token php examples/client_configuration.php
 */

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Maxoxide\Bot;
use Maxoxide\ProxyConfig;
use Maxoxide\RateLimitConfig;
use Maxoxide\RetryPolicy;

$token = getenv('MAX_BOT_TOKEN');
if ($token === false || $token === '') {
    fwrite(STDERR, "MAX_BOT_TOKEN is required.\n");
    exit(1);
}

$builder = Bot::builder($token)
    ->requestTimeout(30)
    ->connectTimeout(10)
    ->uploadTimeout(1800)
    ->rateLimits(new RateLimitConfig(30, 2))
    ->retryPolicy(new RetryPolicy(3, 1000, 30000))
    ->curlOptions([
        CURLOPT_TCP_KEEPALIVE => 1,
        CURLOPT_USERAGENT => 'maxoxide-php-example/' . Bot::VERSION,
    ]);

$proxyUrl = getenv('MAX_PROXY_URL');
if ($proxyUrl !== false && $proxyUrl !== '') {
    $proxy = ProxyConfig::fromUrl($proxyUrl);
    $proxyUser = getenv('MAX_PROXY_USER');
    $proxyPassword = getenv('MAX_PROXY_PASSWORD');
    if ($proxyUser !== false && $proxyUser !== '') {
        $proxy = $proxy->withBasicAuth($proxyUser, $proxyPassword !== false ? $proxyPassword : '');
    }
    $builder->proxy($proxy);
}

$additionalCa = getenv('MAX_ADDITIONAL_CA_FILE');
if ($additionalCa !== false && $additionalCa !== '') {
    $builder->additionalCaFile($additionalCa);
}

$bot = $builder->build();
echo 'Configured MAX Bot API endpoint: ' . $bot->baseUrl() . PHP_EOL;
