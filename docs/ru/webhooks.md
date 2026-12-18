# Webhook

MAX рекомендует webhook-доставку для production и требует публично доступный HTTPS endpoint с доверенным сертификатом на порту 443. TLS обычно завершается на web server, reverse proxy или load balancer; `WebhookReceiver` обрабатывает PHP request за ним.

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
// Зарегистрируйте handlers в $dispatcher.

WebhookReceiver::handle($dispatcher, $secret);
```

Receiver выполняет следующие действия:

1. принимает только `POST`;
2. отклоняет body больше 1 МиБ по умолчанию;
3. через `hash_equals()` сравнивает SHA-256 digests фиксированного размера для `X-Max-Bot-Api-Secret`;
4. принимает только валидный JSON object верхнего уровня;
5. запускает raw handlers, затем первый подходящий typed handler;
6. возвращает короткий ответ без чувствительных подробностей.

Третий аргумент `handle()` уменьшает лимит body. Concurrency и request timeouts настраиваются в PHP runtime и web server; receiver не создаёт workers и не прерывает медленный handler.

## Подписка

Зарегистрируйте тот же URL и secret через Bot API:

```php
use Maxoxide\SubscribeBody;

$subscription = new SubscribeBody('https://bot.example/webhook');
$subscription->secret = $secret;
$bot->subscribe($subscription);
```

Не запускайте long polling и webhook одновременно для одного бота. Храните secret в защищённом environment или secret manager и одновременно обновляйте subscription и deployment configuration при ротации.

MAX доставляет `bot_admin_permissions_changed` только через вебхук. Зарегистрируйте `Dispatcher::onBotAdminPermissionsChanged()` и включите `bot_admin_permissions_changed` в `SubscribeBody::$updateTypes`, если подписка фильтрует события.

## HTTP-статусы

| Результат | Статус | Значение |
|---|---:|---|
| Принято | 200 | Handler завершился или typed handler не найден |
| Некорректный запрос | 400 | Невалидный JSON или payload не является object |
| Нет авторизации | 401 | Shared secret отсутствует или не совпал |
| Неверный метод | 405 | Request не является POST |
| Слишком большой body | 413 | Превышен настроенный лимит |
| Ошибка handler | 500 | Raw handler, middleware или typed handler бросил exception |

Ответ 5xx может вызвать повторную доставку. Делайте side effects идемпотентными по стабильному update, message, callback или domain identity, если он доступен.

## Существующее приложение

`WebhookReceiver::process()` принимает уже прочитанные method, secret header и body и возвращает status code. Framework controller может самостоятельно управлять routing и response:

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

Передавайте исходный request body и `X-Max-Bot-Api-Secret`. Authentication middleware не должно удалять или изменять их до валидации.

## Checklist развёртывания

- Публичный HTTPS port 443 с доверенным, не self-signed сертификатом.
- Лимиты body в reverse proxy и PHP не ниже лимита receiver.
- Сохраняйте, но никогда не логируйте `X-Max-Bot-Api-Secret`.
- Таймауты proxy, PHP и upstream должны быть меньше deadline доставки MAX.
- Health endpoint не должен выполнять bot handlers.
- Согласуйте число web-server workers с пулами database/queue.
- Не возвращайте публичному caller подробности handler error.
- Отдельно наблюдайте 401, 413, 5xx, latency и worker saturation.

Полный plain-PHP endpoint: [`examples/webhook_bot.php`](../../examples/webhook_bot.php).
