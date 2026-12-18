[![Packagist](https://img.shields.io/packagist/v/mammothcoding/maxoxide.svg)](https://packagist.org/packages/mammothcoding/maxoxide)
[![PHP](https://img.shields.io/badge/PHP-7.4%2B-blue.svg)](https://www.php.net/)
[![MIT](https://img.shields.io/badge/license-MIT-blue.svg)](https://choosealicense.com/licenses/mit/)
[![Build Status](https://github.com/mammothcoding/maxoxide_php/actions/workflows/php.yml/badge.svg?event=push)](https://github.com/mammothcoding/maxoxide_php/actions/workflows/php.yml)

# maxoxide-php

Production-oriented synchronous PHP SDK for the [MAX messenger](https://max.ru) Bot API.

[Russian README](README.ru.md) | [English guides](docs/en/README.md) | [Russian guides](docs/ru/README.md) | [API support](API_SUPPORT.md) | [v5 migration](MIGRATION.md)

## Install

```bash
composer require mammothcoding/maxoxide:^5.0
```

Requires PHP 7.4+, `ext-curl`, and `ext-json`. The package has no third-party runtime dependencies.

## Quick start

```php
<?php

require 'vendor/autoload.php';

use Maxoxide\Bot;
use Maxoxide\Context;
use Maxoxide\Dispatcher;

$dispatcher = new Dispatcher(Bot::fromEnv()); // MAX_BOT_TOKEN
$dispatcher->onMessage(static function (Context $context): void {
    $message = $context->update->message;
    if ($message !== null) {
        $context->bot->sendTextToChat(
            $message->chatId(),
            $message->text() ?? '(no text)'
        );
    }
});
$dispatcher->startPolling();
```

```bash
MAX_BOT_TOKEN=... php examples/echo_bot.php
```

MAX recommends HTTPS webhooks for production. Long polling is intended for development and testing.

## Highlights

- Typed messages, chats, members, callbacks, constructed-message events, comments, subscriptions, and uploads.
- Message pagination with `before`/`after` and typed photo, video, and audio metadata.
- Structured exceptions with HTTP status, MAX code, bounded raw diagnostics, and `Retry-After` support.
- Secure builder with deterministic CA trust, timeouts, HTTP/SOCKS proxy, retries, local rate limits, safe custom endpoints, and opt-out client identification.
- File-backed multipart and resumable `Content-Range` uploads with active-chunk retry, progress, and cancellation.
- Exact command parsing, composable filters, middleware, class-keyed state, scheduled tasks, and cooperative shutdown.
- Bounded plain-PHP webhook receiver with constant-time secret verification.
- Mini App HMAC/freshness validation and `requestContact()` signature verification.
- Experimental Digital ID partner client isolated from the bot token and Bot API client.
- Unknown update and attachment data preservation where MAX can extend its wire format.

## Guides

| Topic | English | Russian |
|---|---|---|
| Getting started and IDs | [Guide](docs/en/getting-started.md) | [Руководство](docs/ru/getting-started.md) |
| Client, TLS, proxy, retry, limits | [Guide](docs/en/client-configuration.md) | [Руководство](docs/ru/client-configuration.md) |
| Messages, formatting, attachments, uploads | [Guide](docs/en/messages-and-media.md) | [Руководство](docs/ru/messages-and-media.md) |
| Dispatcher, middleware, state, shutdown | [Guide](docs/en/dispatcher.md) | [Руководство](docs/ru/dispatcher.md) |
| Webhooks | [Guide](docs/en/webhooks.md) | [Руководство](docs/ru/webhooks.md) |
| Mini Apps | [Guide](docs/en/mini-apps.md) | [Руководство](docs/ru/mini-apps.md) |
| Digital ID | [Guide](docs/en/digital-id.md) | [Руководство](docs/ru/digital-id.md) |
| Live API validation | [Guide](docs/en/live-api-test.md) | [Руководство](docs/ru/live-api-test.md) |
| Production | [Guide](docs/en/production.md) | [Руководство](docs/ru/production.md) |
| Recipes | [Index](docs/en/recipes/README.md) | [Список](docs/ru/recipes/README.md) |

## Examples

- Basics: `echo_bot.php`, `keyboard_bot.php`.
- Dispatcher: `dispatcher_filters_bot.php`.
- Messages and uploads: `media_bot.php`, `resumable_upload.php`.
- Network and webhooks: `client_configuration.php`, `webhook_bot.php`.
- Platform integrations: `miniapp_validation.php`, `digital_id.php`.
- Advanced integration: `live_api_test.php`.

Run an example after installing dependencies:

```bash
php examples/<name>.php
```

`live_api_test.php` lets library users validate real Bot API behavior with their own dedicated test bot, controlled users, chats, and credentials. Run it from a source checkout matching your installed version and review its real side effects first; see the [live API validation guide](docs/en/live-api-test.md).

## Important constraints

- Use `chatId` for a concrete dialog/group/channel and `userId` for a global MAX user.
- Never send a bot token in a query parameter. maxoxide-php uses the `Authorization` header.
- Do not disable TLS verification. The managed client includes the required Russian trust root.
- MAX restricts `addMembers()`. Handle access errors and per-user failures.
- Digital ID is an experimental partner integration without live-service verification. Validate its endpoint, authorization, and caller-owned models against current onboarding documentation before production use.

Read [SECURITY.md](SECURITY.md), [API_SUPPORT.md](API_SUPPORT.md), and [CHANGELOG.md](CHANGELOG.md) before production deployment.

## License

MIT
