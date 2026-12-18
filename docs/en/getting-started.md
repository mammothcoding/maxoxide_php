# Getting started

## Requirements

- PHP 7.4 or newer with `ext-curl` and `ext-json`.
- Composer.
- A bot created in MAX for Partners and its Bot API token.
- HTTPS webhook infrastructure for production. MAX describes long polling as a development and testing transport.

Install the package:

```bash
composer require mammothcoding/maxoxide:^5.0
```

Keep the token outside source control:

```bash
export MAX_BOT_TOKEN='...'
php examples/echo_bot.php
```

`Bot::fromEnv()` reads `MAX_BOT_TOKEN`. `new Bot($token)` and `Bot::builder($token)` validate empty or unsafe tokens and invalid network settings before the first API request.

## First dispatcher

```php
<?php

require 'vendor/autoload.php';

use Maxoxide\Bot;
use Maxoxide\Context;
use Maxoxide\Dispatcher;

$dispatcher = new Dispatcher(Bot::fromEnv());
$dispatcher->onCommand('/start', static function (Context $context): void {
    $message = $context->update->message;
    if ($message !== null) {
        $context->bot->sendTextToChat($message->chatId(), 'Ready');
    }
});
$dispatcher->startPolling();
```

Command matching is token-exact. `/start`, `/start one`, and `/start@your_bot one` match `/start`; `/starter` does not. Read the remainder through `Context::commandArguments()`.

## `chatId`, `userId`, and `postId`

- `chatId` identifies a concrete private dialog, group, or channel. Use chat-targeted methods when replying to an update.
- `userId` is a stable global MAX user ID. Use user-targeted methods when no dialog ID is available.
- `Recipient::$postId` identifies a channel post when MAX includes post context, especially around comments.

Do not substitute one identifier for another. A private message commonly contains both `$message->sender->userId` and `$message->chatId()`.

## Bot information and commands

`getMe()` returns `BotInfo`:

```php
$me = $bot->getMe();
echo $me->displayName() . ' (' . $me->userId . ')' . PHP_EOL;
```

Replace the complete command menu through the documented PATCH endpoint:

```php
use Maxoxide\BotCommand;

$bot->setMyCommands([
    new BotCommand('start', 'Start the bot'),
    BotCommand::named('status'),
]);
```

MAX allows at most 32 commands. maxoxide-php validates the limit locally.

## Update compatibility

Known events are parsed into `Update`, including message-construction requests/completions and optional `bot_stopped` payload. Unknown future events retain their original JSON through `Update::raw()`. A malformed known update also falls back to an unknown update instead of being delivered as a partially populated object.

Use `getUpdatesRaw()` or `Dispatcher::onRawUpdate()` when integrating a newly introduced MAX event before a typed maxoxide-php release.

## Errors

All SDK failures extend `MaxException`:

```php
use Maxoxide\ApiException;
use Maxoxide\TransportException;

try {
    $me = $bot->getMe();
} catch (ApiException $error) {
    error_log('MAX HTTP status: ' . $error->getStatus());
    error_log('MAX code: ' . ($error->getMaxCode() ?? 'none'));
} catch (TransportException $error) {
    error_log('cURL code: ' . $error->getCurlCode());
}
```

`ApiException::getRawResponse()` retains at most 4096 Unicode characters, or 4096 bytes for non-UTF-8 data, for diagnostics. It may contain application data, so do not forward it to public logs without redaction.

## Next steps

- Configure transport behavior in [Client configuration](client-configuration.md).
- Build messages and uploads in [Messages and media](messages-and-media.md).
- Use production webhook delivery from [Webhooks](webhooks.md).
