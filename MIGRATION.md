# Переход на maxoxide-php 5.0 / Migrating to maxoxide-php 5.0

## С 3.x на 5.0

```bash
composer require mammothcoding/maxoxide:^5.0
```

Минимальная версия PHP по-прежнему 7.4; нужны `ext-curl` и `ext-json`.

- **`bot_added`.** Текущие события MAX не содержат `user`. В `onBotAdded()` проверяйте `$update->user !== null` перед обращением к идентификатору пользователя. Для реестра чатов используйте `$update->chatId()`: он работает как для актуального, так и для прежнего формата.
- **Ошибки API.** Если приложение проверяло `!$result->success`, теперь перехватывайте `ApiException`. Верхнеуровневое `success: false` вызывает исключение и при HTTP `2xx`. `getStatus()` возвращает фактический HTTP-статус, `getMaxCode()` — необязательный код MAX. При вызове `addMembers()` дополнительно проверяйте `failedUserIds` и `failedUserDetails` даже в успешном `SimpleResult`.
- **Сообщения.** `getMessagesWithOptions()` и `getMessagesByIdsWithOptions()` принимают `GetMessagesOptions` с границами `before`/`after` в миллисекундах. Сигнатуры с `from`/`to` сохранены. Если задан `count`, он должен быть от 1 до 100 для всех четырёх методов.
- **Нажатия кнопок.** Замените `AnswerCallbackBody::$notification` на `$message`. Старое поле отправляется для совместимости. `AnswerCallbackOptions::disableLinkPreview(true)` задаёт параметр запроса для `answerCallbackWithOptions()`.
- **Вложения.** Данные изображения доступны в `$attachment->photo`, вложенные данные видео и аудио — в `$attachment->media`. Читайте `videoType`, `thumbnail`, `width`, `height`, `duration` или `transcription` на объекте `Attachment`. Старая вложенная форма принимается, а `Attachment::toArray()` возвращает актуальную форму MAX.
- **Загрузки и идентификация клиента.** Неподходящий размер, пустое содержимое или недопустимое имя вызывают `ValidationException` до передачи данных. `BotBuilder::clientTelemetry()` меняет `X-Max-Client-*`, `disableClientTelemetry()` отключает эти заголовки.

## From 3.x to 5.0

Install `mammothcoding/maxoxide:^5.0`. PHP 7.4 or newer, `ext-curl`, and `ext-json` are still required.

- **`bot_added`.** Current MAX events omit `user`. Check `$update->user !== null` before dereferencing it. `chatId()` works with both formats.
- **API failures.** Catch `ApiException` instead of checking `!$result->success`: top-level `success: false` now throws even with HTTP `2xx`. `getStatus()` returns the actual HTTP status. For `addMembers()`, still inspect `failedUserIds` and `failedUserDetails` on success.
- **Messages.** Use `GetMessagesOptions` with `getMessagesWithOptions()` or `getMessagesByIdsWithOptions()` for `before`/`after` Unix timestamps in milliseconds. Existing `from`/`to` methods are retained. The optional `count` is validated as 1–100 in all four methods.
- **Callbacks.** Prefer `AnswerCallbackBody::$message` to deprecated `$notification`. To set the query flag, use `answerCallbackWithOptions()` and `AnswerCallbackOptions::disableLinkPreview(true)`.
- **Attachments.** Read typed image data from `$attachment->photo` and video/audio payloads from `$attachment->media`. Video metadata and audio transcription are on `Attachment`. Legacy payloads remain readable; `Attachment::toArray()` emits the current MAX shape.
- **Uploads and client identification.** Empty, oversized, or invalid upload input can now throw `ValidationException` before the transfer. Customize or opt out of `X-Max-Client-*` with `BotBuilder::clientTelemetry()` or `disableClientTelemetry()`.

## From 2.x to 3.0 (English)

Version 3.0 intentionally removes obsolete compatibility APIs, validates configuration before I/O, and introduces specialized exceptions. PHP 7.4 remains the minimum version; `ext-curl` and `ext-json` are required.

### Structured exceptions

Before, API, transport, and response failures commonly used one `MaxException` shape:

```php
try {
    $bot->getMe();
} catch (Maxoxide\MaxException $error) {
    $status = $error->getApiCode();
}
```

After, all failures still extend `MaxException`, but code can handle their real category:

```php
use Maxoxide\ApiException;
use Maxoxide\TransportException;

try {
    $bot->getMe();
} catch (ApiException $error) {
    $status = $error->getStatus();
    $maxCode = $error->getMaxCode();
} catch (TransportException $error) {
    $curlCode = $error->getCurlCode();
}
```

The hierarchy also includes `SerializationException`, `ConfigurationException`, `ValidationException`, `InvalidResponseException`, `CancelledException`, and `MiniAppValidationException`. Replace `getApiCode()` with `ApiException::getStatus()`; MAX machine codes such as `attachment.not.ready` are strings returned by `getMaxCode()`.

### Client construction

`new Bot($token)` and `Bot::fromEnv()` keep their familiar form but now validate empty or unsafe tokens and prepare the managed TLS transport immediately. Invalid configuration throws `ConfigurationException` before an API request.

Use `Bot::builder()` for base URL, request/connect/upload timeouts, proxy or no-proxy mode, additional CA files, allowlisted cURL options, local rate limits, and retry policy.

### Bot info and commands

- `getMe()` now returns strict `BotInfo`.
- `BotCommand::$description` is optional; use `new BotCommand($name, $description)` or `BotCommand::named($name)`.
- `setMyCommands()` uses documented `PATCH /me/commands`, returns `BotCommands`, and validates the 32-command limit.
- `editMyInfo()` and `EditMyInfoBody` were removed because the current public API documents command editing, not a generic bot-profile PATCH.

### Removed chat list API

`Bot::getChats()` and `ChatList` were removed. MAX stopped supporting `GET /chats`. Persist `chatId` from `bot_added`, `bot_started`, message/lifecycle updates, and update your own registry when membership changes.

### Buttons and messages

- `ButtonIntent` and outgoing `intent` fields were removed because official clients mark them unsupported.
- `Recipient` adds optional `$postId`.
- `Message::$constructor` is now a typed optional `User`, not arbitrary JSON.
- `NewAttachment` adds outgoing sticker, contact, location, and share builders.
- Send, edit, callback, and comment methods validate text, attachment, and keyboard limits locally.
- HTML and long-text helpers are available for the corresponding behavior.

### Updates

New typed forms include `message_construction_request`, `message_constructed`, and optional `bot_stopped` payload. Unknown events and malformed known events retain raw JSON through an unknown `Update`.

### Uploads

File helpers no longer read complete files into PHP strings. Multipart uses `CURLFile`; token-backed uploads automatically use resumable `Content-Range` chunks. Configure progress, cancellation, timeout, chunk size, and attempts with `UploadOptions`.

`uploadBytes()` remains memory-backed by design.

### Dispatcher

- Command filters use exact first-token matching instead of arbitrary prefix matching.
- `dispatch()` and `dispatchRaw()` propagate handler exceptions.
- Long polling passes handler, task, and polling failures to `onError()`.
- Middleware continues through `Next::run()`.
- Object state is registered with `withState()` and read with `Context::state()`.
- `Context::commandArguments()` returns text after the command token.
- `shutdownHandle()` supports cooperative polling shutdown.

The PHP dispatcher remains synchronous and sequential. Rust-specific concurrency and drain-timeout settings are not part of this SDK.

### Webhooks and new modules

- `WebhookReceiver` now validates a bounded body, compares secret digests in constant time, requires an object JSON payload, and maps failures to explicit HTTP statuses.
- `MiniAppValidator` adds strict init-data and `requestContact()` verification.
- `DigitalIdClient` is an experimental partner client with separate credentials and network settings.
- Comments were introduced as an experimental typed API in 3.0 and are treated as active in 5.0.

## С 2.x на 3.0

Версия 3.0 намеренно удаляет устаревшие compatibility APIs, проверяет конфигурацию до I/O и вводит специализированные exceptions. Минимальной версией остаётся PHP 7.4; обязательны `ext-curl` и `ext-json`.

### Структурированные exceptions

Раньше API, transport и response failures обычно имели одну форму `MaxException`:

```php
try {
    $bot->getMe();
} catch (Maxoxide\MaxException $error) {
    $status = $error->getApiCode();
}
```

Теперь все ошибки по-прежнему наследуют `MaxException`, но приложение может обрабатывать их реальную категорию:

```php
use Maxoxide\ApiException;
use Maxoxide\TransportException;

try {
    $bot->getMe();
} catch (ApiException $error) {
    $status = $error->getStatus();
    $maxCode = $error->getMaxCode();
} catch (TransportException $error) {
    $curlCode = $error->getCurlCode();
}
```

Иерархия также включает `SerializationException`, `ConfigurationException`, `ValidationException`, `InvalidResponseException`, `CancelledException` и `MiniAppValidationException`. Замените `getApiCode()` на `ApiException::getStatus()`; machine codes MAX вроде `attachment.not.ready` являются строками из `getMaxCode()`.

### Создание клиента

`new Bot($token)` и `Bot::fromEnv()` сохраняют знакомую форму, но теперь сразу проверяют пустой/небезопасный token и готовят управляемый TLS transport. Ошибочная конфигурация бросает `ConfigurationException` до API request.

Для base URL, request/connect/upload timeouts, proxy/no-proxy, additional CA, allowlisted cURL options, local rate limits и retry policy используйте `Bot::builder()`.

### Информация о боте и команды

- `getMe()` теперь возвращает строгий `BotInfo`.
- `BotCommand::$description` стал optional; используйте `new BotCommand($name, $description)` или `BotCommand::named($name)`.
- `setMyCommands()` вызывает документированный `PATCH /me/commands`, возвращает `BotCommands` и проверяет лимит 32 команд.
- `editMyInfo()` и `EditMyInfoBody` удалены: актуальный публичный API документирует изменение команд, а не общий PATCH профиля бота.

### Удалённый список чатов

`Bot::getChats()` и `ChatList` удалены. MAX прекратил поддержку `GET /chats`. Сохраняйте `chatId` из `bot_added`, `bot_started`, message/lifecycle updates и обновляйте собственный registry при изменении membership.

### Кнопки и сообщения

- `ButtonIntent` и исходящее поле `intent` удалены, потому что официальные клиенты считают их неподдерживаемыми.
- В `Recipient` добавлен optional `$postId`.
- `Message::$constructor` теперь является typed optional `User`, а не произвольным JSON.
- `NewAttachment` получил исходящие builders для sticker, contact, location и share.
- Send, edit, callback и comment methods локально проверяют ограничения text, attachments и keyboard.
- Добавлены helpers для HTML и длинного текста.

### Updates

Добавлены typed forms для `message_construction_request`, `message_constructed` и optional payload у `bot_stopped`. Неизвестные events и некорректные известные events сохраняют raw JSON через unknown `Update`.

### Uploads

File helpers больше не читают файл целиком в PHP-строку. Multipart использует `CURLFile`; token-backed uploads автоматически переключаются на resumable `Content-Range` chunks. Progress, cancellation, timeout, chunk size и attempts задаются через `UploadOptions`.

`uploadBytes()` по определению остаётся memory-backed.

### Dispatcher

- Command filters сравнивают точный первый token, а не произвольный prefix.
- `dispatch()` и `dispatchRaw()` пробрасывают handler exceptions.
- Long polling передаёт handler, task и polling failures в `onError()`.
- Middleware продолжает цепочку через `Next::run()`.
- Object state регистрируется через `withState()` и читается через `Context::state()`.
- `Context::commandArguments()` возвращает текст после command token.
- `shutdownHandle()` поддерживает cooperative shutdown polling.

PHP dispatcher остаётся синхронным и последовательным. Rust-specific concurrency и drain-timeout settings в этот SDK не входят.

### Webhook и новые модули

- `WebhookReceiver` теперь проверяет bounded body, сравнивает secret digests в constant time, требует object JSON payload и отображает failures в явные HTTP statuses.
- `MiniAppValidator` добавляет строгую проверку init data и `requestContact()`.
- `DigitalIdClient` является экспериментальным partner client с отдельными credentials и network settings.
- В 3.0 добавлен экспериментальный типизированный API комментариев; в 5.0 он считается действующим.
