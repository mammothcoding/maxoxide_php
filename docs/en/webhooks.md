# Webhooks

MAX recommends webhook delivery for production and requires a publicly reachable HTTPS endpoint with a trusted certificate on port 443. TLS is normally terminated by your web server, reverse proxy, or load balancer; `WebhookReceiver` processes the PHP request behind it.

## Receiver

```php
<?php

require 'vendor/autoload.php';

use Maxoxide\Bot;
use Maxoxide\Dispatcher;
use Maxoxide\WebhookReceiver;

$secret = getenv('WEBHOOK_SECRET');
if ($secret === false || $secret === '') {
    throw new RuntimeException('WEBHOOK_SECRET is required');
}

$dispatcher = new Dispatcher(Bot::fromEnv());
// Register handlers on $dispatcher.

WebhookReceiver::handle($dispatcher, $secret);
```

The receiver applies this sequence:

1. require `POST`;
2. reject a body larger than 1 MiB by default;
3. compare fixed-size SHA-256 digests of `X-Max-Bot-Api-Secret` with `hash_equals()`;
4. require valid JSON whose top level is an object;
5. run raw handlers and then the first matching typed handler;
6. emit a short, non-sensitive HTTP response.

Use the third `handle()` argument to lower the body limit. Concurrency and request timeouts belong to the PHP runtime and web server; the receiver does not create workers or interrupt a slow handler.

## Subscription

Register the same URL and secret through the Bot API:

```php
use Maxoxide\SubscribeBody;

$subscription = new SubscribeBody('https://bot.example/webhook');
$subscription->secret = $secret;
$bot->subscribe($subscription);
```

Do not run long polling and webhook delivery simultaneously for one bot. Store the secret in a protected environment or secret manager and rotate the subscription and deployment configuration together.

MAX delivers `bot_admin_permissions_changed` only by webhook. Register `Dispatcher::onBotAdminPermissionsChanged()` and include `bot_admin_permissions_changed` in `SubscribeBody::$updateTypes` if the subscription filters events.

## Status policy

| Outcome | Status | Meaning |
|---|---:|---|
| Accepted | 200 | Handler completed or no typed handler matched |
| Bad request | 400 | Invalid JSON or non-object payload |
| Unauthorized | 401 | Missing or wrong shared secret |
| Wrong method | 405 | Request is not POST |
| Too large | 413 | Body exceeded the configured limit |
| Handler failure | 500 | Raw, middleware, or typed handler threw |

A 5xx response may cause redelivery. Make application side effects idempotent using a stable update, message, callback, or domain identity where available.

## Existing applications

`WebhookReceiver::process()` accepts an already-buffered method, secret header, and body and returns a status code. This lets a framework controller keep routing and response creation under application control:

```php
$status = WebhookReceiver::process(
    $dispatcher,
    $requestMethod,
    $requestSecret,
    $requestBody,
    $expectedSecret,
    256 * 1024
);
```

Preserve the raw request body and `X-Max-Bot-Api-Secret`. Do not let authentication middleware remove or rewrite them before validation.

## Deployment checklist

- Public HTTPS port 443 with a trusted, non-self-signed certificate.
- Reverse-proxy and PHP body limits no lower than the receiver limit.
- Preserve but never log `X-Max-Bot-Api-Secret`.
- Keep proxy, PHP, and upstream timeouts below MAX's delivery deadline.
- Health endpoints must not execute bot handlers.
- Bound web-server workers and downstream database/queue pools consistently.
- Return no detailed handler error to the public caller.
- Monitor 401, 413, 5xx, latency, and worker saturation separately.

See [`examples/webhook_bot.php`](../../examples/webhook_bot.php) for a complete plain-PHP endpoint.
