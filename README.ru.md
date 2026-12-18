[![Packagist](https://img.shields.io/packagist/v/mammothcoding/maxoxide.svg)](https://packagist.org/packages/mammothcoding/maxoxide)
[![PHP](https://img.shields.io/badge/PHP-7.4%2B-blue.svg)](https://www.php.net/)
[![MIT](https://img.shields.io/badge/license-MIT-blue.svg)](https://choosealicense.com/licenses/mit/)
[![Build Status](https://github.com/mammothcoding/maxoxide_php/actions/workflows/php.yml/badge.svg?event=push)](https://github.com/mammothcoding/maxoxide_php/actions/workflows/php.yml)

# maxoxide-php

Ориентированный на production синхронный PHP SDK для Bot API [мессенджера MAX](https://max.ru).

[English README](README.md) | [Русские руководства](docs/ru/README.md) | [English guides](docs/en/README.md) | [Поддержка API](API_SUPPORT.md) | [Переход на v5](MIGRATION.md)

## Установка

```bash
composer require mammothcoding/maxoxide:^5.0
```

Требуются PHP 7.4+, `ext-curl` и `ext-json`. У пакета нет сторонних runtime-зависимостей.

## Быстрый старт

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
            $message->text() ?? '(без текста)'
        );
    }
});
$dispatcher->startPolling();
```

```bash
MAX_BOT_TOKEN=... php examples/echo_bot.php
```

Для production MAX рекомендует HTTPS webhook. Long polling предназначен для разработки и тестирования.

## Возможности

- Типизированные messages, chats, members, callbacks, constructed-message events, comments, subscriptions и uploads.
- Пагинация сообщений `before`/`after` и типизированные метаданные фото, видео и аудио.
- Структурированные exceptions с HTTP status, MAX code, bounded raw diagnostics и поддержкой `Retry-After`.
- Настройка сертификатов, тайм-аутов, прокси HTTP/SOCKS, повторов запросов, локальных лимитов и базового URL; идентификацию SDK можно отключить.
- File-backed multipart и resumable `Content-Range` uploads с повтором активного chunk, progress и cancellation.
- Точный разбор команд, составные filters, middleware, state по имени класса, scheduled tasks и cooperative shutdown.
- Bounded plain-PHP webhook receiver с constant-time проверкой secret.
- Проверка HMAC/freshness Mini App и подписи `requestContact()`.
- Экспериментальный partner client Digital ID, изолированный от bot token и Bot API client.
- Сохранение неизвестных update и attachment data там, где MAX может расширять wire format.

## Руководства

| Тема | Русский | English |
|---|---|---|
| Начало работы и идентификаторы | [Руководство](docs/ru/getting-started.md) | [Guide](docs/en/getting-started.md) |
| Клиент, TLS, proxy, retry, лимиты | [Руководство](docs/ru/client-configuration.md) | [Guide](docs/en/client-configuration.md) |
| Сообщения, форматирование, attachments, uploads | [Руководство](docs/ru/messages-and-media.md) | [Guide](docs/en/messages-and-media.md) |
| Dispatcher, middleware, state, shutdown | [Руководство](docs/ru/dispatcher.md) | [Guide](docs/en/dispatcher.md) |
| Webhook | [Руководство](docs/ru/webhooks.md) | [Guide](docs/en/webhooks.md) |
| Mini Apps | [Руководство](docs/ru/mini-apps.md) | [Guide](docs/en/mini-apps.md) |
| Цифровой ID | [Руководство](docs/ru/digital-id.md) | [Guide](docs/en/digital-id.md) |
| Проверка реального API | [Руководство](docs/ru/live-api-test.md) | [Guide](docs/en/live-api-test.md) |
| Production | [Руководство](docs/ru/production.md) | [Guide](docs/en/production.md) |
| Рецепты | [Список](docs/ru/recipes/README.md) | [Index](docs/en/recipes/README.md) |

## Примеры

- Основа: `echo_bot.php`, `keyboard_bot.php`.
- Dispatcher: `dispatcher_filters_bot.php`.
- Сообщения и uploads: `media_bot.php`, `resumable_upload.php`.
- Сеть и webhook: `client_configuration.php`, `webhook_bot.php`.
- Интеграции платформы: `miniapp_validation.php`, `digital_id.php`.
- Расширенная интеграция: `live_api_test.php`.

После установки зависимостей запустите пример:

```bash
php examples/<name>.php
```

`live_api_test.php` позволяет пользователям библиотеки проверить реальное поведение Bot API со своим отдельным тестовым ботом, контролируемыми пользователями, чатами и credentials. Запускайте его из checkout исходников той же версии, что установлена в приложении, и заранее изучите реальные побочные эффекты в [руководстве по проверке API](docs/ru/live-api-test.md).

## Важные ограничения

- `chatId` обозначает конкретный диалог/группу/канал, а `userId` — глобального пользователя MAX.
- Никогда не передавайте bot token в query parameter. maxoxide-php использует заголовок `Authorization`.
- Не отключайте TLS verification. Managed client включает требуемый Russian trust root.
- MAX ограничивает доступ к `addMembers()`. Обрабатывайте ошибки доступа и отказы для отдельных пользователей.
- Digital ID является экспериментальной партнёрской интеграцией без проверки на live service. Перед production сверьте endpoint, authorization и caller-owned models с актуальной onboarding-документацией.

Перед production-развёртыванием прочитайте [SECURITY.md](SECURITY.md), [API_SUPPORT.md](API_SUPPORT.md) и [CHANGELOG.md](CHANGELOG.md).

## Лицензия

MIT
