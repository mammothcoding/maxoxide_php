# Начало работы

## Требования

- PHP 7.4 или новее с `ext-curl` и `ext-json`.
- Composer.
- Бот, созданный в MAX для партнёров, и его токен Bot API.
- HTTPS-инфраструктура для webhook в production. MAX описывает long polling как транспорт для разработки и тестирования.

Установите пакет:

```bash
composer require mammothcoding/maxoxide:^3.0
```

Не храните токен в исходном коде:

```bash
export MAX_BOT_TOKEN='...'
php examples/echo_bot.php
```

`Bot::fromEnv()` читает `MAX_BOT_TOKEN`. `new Bot($token)` и `Bot::builder($token)` проверяют пустой или небезопасный токен и ошибочные сетевые настройки до первого API-запроса.

## Первый dispatcher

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
        $context->bot->sendTextToChat($message->chatId(), 'Готово');
    }
});
$dispatcher->startPolling();
```

Команды сравниваются по точному токену. `/start`, `/start one` и `/start@your_bot one` соответствуют `/start`, а `/starter` не соответствует. Остаток строки возвращает `Context::commandArguments()`.

## `chatId`, `userId` и `postId`

- `chatId` обозначает конкретный личный диалог, группу или канал. Для ответа на update используйте методы с адресацией по чату.
- `userId` является стабильным глобальным идентификатором пользователя MAX. Используйте методы с адресацией по пользователю, когда ID диалога неизвестен.
- `Recipient::$postId` обозначает публикацию в канале, когда MAX передаёт контекст публикации, в частности для комментариев.

Не подменяйте один идентификатор другим. Личное сообщение обычно содержит и `$message->sender->userId`, и `$message->chatId()`.

## Информация о боте и команды

`getMe()` возвращает `BotInfo`:

```php
$me = $bot->getMe();
echo $me->displayName() . ' (' . $me->userId . ')' . PHP_EOL;
```

Полностью замените меню команд через документированный PATCH endpoint:

```php
use Maxoxide\BotCommand;

$bot->setMyCommands([
    new BotCommand('start', 'Запустить бота'),
    BotCommand::named('status'),
]);
```

MAX разрешает не более 32 команд. maxoxide-php проверяет этот лимит локально.

## Совместимость обновлений

Известные события разбираются в `Update`, включая запросы/завершения конструирования сообщений и optional payload у `bot_stopped`. Неизвестные будущие события сохраняют исходный JSON в `Update::raw()`. Некорректное известное событие также становится неизвестным update, а не частично заполненным объектом.

Используйте `getUpdatesRaw()` или `Dispatcher::onRawUpdate()`, если MAX добавил событие раньше, чем для него появилась типизированная поддержка в maxoxide-php.

## Ошибки

Все ошибки SDK наследуют `MaxException`:

```php
use Maxoxide\ApiException;
use Maxoxide\TransportException;

try {
    $me = $bot->getMe();
} catch (ApiException $error) {
    error_log('HTTP-статус MAX: ' . $error->getStatus());
    error_log('Код MAX: ' . ($error->getMaxCode() ?? 'нет'));
} catch (TransportException $error) {
    error_log('Код cURL: ' . $error->getCurlCode());
}
```

`ApiException::getRawResponse()` сохраняет для диагностики не более 4096 Unicode-символов или 4096 байтов для non-UTF-8 data. Ответ может содержать данные приложения, поэтому не отправляйте его в публичные логи без очистки.

## Дальше

- Настройте сетевое поведение в [руководстве по клиенту](client-configuration.md).
- Соберите сообщения и загрузки по [руководству по сообщениям и медиа](messages-and-media.md).
- Настройте production-доставку по [руководству по webhook](webhooks.md).
