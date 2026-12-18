# Changelog

All notable changes to this project will be documented in this file.

## [5.0.0] - 2026-12-18

### EN

This release brings the PHP SDK in line with Rust `maxoxide` 5.0.0 and the current MAX API. PHP 7.4 remains supported without third-party runtime dependencies.

#### Changed

- `bot_added` is typed even when MAX omits `user`; callers must handle `$update->user === null`. Legacy events with `user` still work.
- A top-level `success: false` now throws `ApiException` for Bot API and upload responses, including HTTP `2xx`.
- `addMembers()` remains available. MAX restricts access; handle API errors and check per-user failures on successful responses.
- Upload helpers reject empty or oversized content, filenames longer than 255 Unicode characters, and multipart part headers over 512 bytes. Temporary network or server failures from `POST /uploads` are eligible for retry.

#### Added

- Typed comment and bot administrator permission events with matching `Dispatcher` handlers. The five comments CRUD methods follow the active API.
- `GetMessagesOptions` for `before`/`after` pagination; existing `from`/`to` signatures remain available.
- `AnswerCallbackOptions` for the `disable_link_preview` query parameter on callback answers. The legacy `notification` field is deprecated but still serialized.
- Typed photo, video and audio payloads and top-level video/audio metadata, with legacy parsing and canonical serialization through `Attachment::toArray()`.
- Bot API `X-Max-Client-*` identification headers with customization and opt-out; signed uploads do not receive these headers.

### RU

Релиз синхронизирует PHP SDK с Rust `maxoxide` 5.0.0 и актуальным MAX API. Поддержка PHP 7.4 и отсутствие сторонних зависимостей времени выполнения сохранены.

#### Изменено

- `bot_added` распознаётся и без поля `user`; обработчики должны учитывать `$update->user === null`. События прежнего формата с `user` по-прежнему поддерживаются.
- Ответы Bot API и сервера загрузки с верхнеуровневым `success: false` вызывают `ApiException`, даже если HTTP-статус входит в диапазон `2xx`.
- `addMembers()` доступен, но MAX ограничивает доступ к методу. Обрабатывайте ошибки API и проверяйте отказы для отдельных пользователей даже в успешном ответе.
- Методы загрузки отклоняют пустое и слишком большое содержимое, имена длиннее 255 Unicode-символов и заголовки multipart-части больше 512 байт. `POST /uploads` можно повторить после временного сбоя сети или сервера.

#### Добавлено

- Типизированные события комментариев и изменения прав администратора бота с обработчиками `Dispatcher`. Пять методов CRUD комментариев используют действующий API.
- `GetMessagesOptions` для пагинации `before`/`after`; сигнатуры с `from`/`to` сохранены.
- `AnswerCallbackOptions` для параметра `disable_link_preview` при ответе на нажатие кнопки. Поле `notification` устарело, но по-прежнему сериализуется.
- Типизированные данные фото, видео и аудио, верхнеуровневые метаданные видео и аудио, чтение прежнего формата и сериализация в актуальный через `Attachment::toArray()`.
- Заголовки идентификации `X-Max-Client-*` с настройкой и отключением. На подписанные адреса загрузки они не передаются.

## [3.0.0] - 2026-08-24

### EN

#### Release summary

This major release aligns the synchronous PHP SDK with Rust `maxoxide` 3.0.0. It adds a production client builder, structured transport errors, bounded uploads and webhooks, the expanded update/API model, Mini App validation, and an independent experimental Digital ID client while retaining PHP 7.4 support and zero third-party runtime dependencies.

#### Breaking changes

- Replaced the single API-shaped failure contract with an exception hierarchy rooted at `MaxException`: `ApiException`, `TransportException`, `SerializationException`, `ConfigurationException`, `ValidationException`, `InvalidResponseException`, `CancelledException`, and `MiniAppValidationException`. Use `ApiException::getStatus()` and `getMaxCode()` instead of the removed `getApiCode()`.
- `getMe()` now returns strict `BotInfo`.
- Removed obsolete `editMyInfo()`, `EditMyInfoBody`, `getChats()`, `ChatList`, `ButtonIntent`, and the outgoing button `intent` field.
- `setMyCommands()` now follows `PATCH /me/commands`, enforces the 32-command limit, and returns `BotCommands`.
- Dispatcher command matching is token-exact instead of prefix-based. `/start` no longer matches `/starter`.
- `Dispatcher::dispatch()` and `dispatchRaw()` now propagate handler failures. Long polling routes them through `onError()`; webhook delivery returns HTTP 500.
- Response parsing is stricter for required fields. Malformed known updates fall back to an unknown update instead of creating partial typed objects.

#### Added

- Added `Bot::builder()` with base URL, request/connect/upload timeouts, explicit proxy/no-proxy, allowlisted cURL options, additional CA files, local rate limits, and retry policy.
- Added safe relative `Bot::execute()` requests and structured API errors with bounded raw diagnostics and numeric `Retry-After` support.
- Added deterministic system + embedded Russian + optional custom CA assembly without runtime network access.
- Added comments CRUD, HTML and long-text helpers, construction updates, bot-stopped payload, message constructor/stat fields, optional command descriptions, and outgoing sticker/contact/location/share attachments.
- Added `UploadOptions` and `UploadProgress`. File multipart uses `CURLFile`; token-backed files use resumable `Content-Range` chunks with active-chunk retry, progress, timeout, and callable cancellation. Byte uploads remain memory-backed.
- Added dispatcher middleware through `Next`, class-keyed object state, `Context::commandArguments()`, construction-event handlers, and `DispatcherShutdown`.
- Added a bounded 1 MiB `WebhookReceiver` with constant-time digest comparison, object-only JSON, and explicit `200/400/401/405/413/500` outcomes.
- Added `MiniAppValidator`, typed launch data, duplicate-key rejection, freshness checks, and contact signature validation.
- Added the experimental independent `DigitalIdClient` for partner-defined age-verification payloads with separate credentials and network settings.
- Added paired English/Russian guides and a dedicated real-API validation guide. The live harness accepts protected environment credentials, cleans up its generated upload file, and exits non-zero after failed checks.

#### Security

- TLS peer and host verification can no longer be overridden through custom cURL options.
- Bot credentials are never sent to signed upload URLs or Digital ID endpoints.
- Upload filenames, MIME values, endpoint URLs, Bot API paths, proxy settings, webhook secrets, and Mini App signatures are validated before use.

### RU

#### Кратко о релизе

Этот major release синхронизирует synchronous PHP SDK с Rust `maxoxide` 3.0.0. Добавлены production builder клиента, структурированные transport errors, bounded uploads/webhooks, расширенная API/update модель, проверка Mini Apps и независимый экспериментальный Digital ID client. Сохраняются PHP 7.4 и отсутствие сторонних runtime-зависимостей.

#### Ломающие изменения

- Один API-shaped тип ошибки заменён иерархией от `MaxException`: `ApiException`, `TransportException`, `SerializationException`, `ConfigurationException`, `ValidationException`, `InvalidResponseException`, `CancelledException`, `MiniAppValidationException`. Вместо удалённого `getApiCode()` используйте `ApiException::getStatus()` и `getMaxCode()`.
- `getMe()` теперь возвращает строгий `BotInfo`.
- Удалены устаревшие `editMyInfo()`, `EditMyInfoBody`, `getChats()`, `ChatList`, `ButtonIntent` и поле `intent` исходящих кнопок.
- `setMyCommands()` следует контракту `PATCH /me/commands`, проверяет лимит 32 команд и возвращает `BotCommands`.
- Команды Dispatcher сравниваются по точному token, а не prefix. `/start` больше не соответствует `/starter`.
- `Dispatcher::dispatch()` и `dispatchRaw()` пробрасывают handler failures. Long polling передаёт их в `onError()`, webhook отвечает HTTP 500.
- Обязательные response fields разбираются строже. Некорректный известный update становится unknown update, а не частично заполненным typed object.

#### Добавлено

- Добавлен `Bot::builder()` с base URL, request/connect/upload timeouts, explicit proxy/no-proxy, allowlisted cURL options, additional CA, local rate limits и retry policy.
- Добавлен безопасный `Bot::execute()` для relative paths и structured API errors с bounded raw diagnostics и numeric `Retry-After`.
- Добавлена детерминированная сборка system + embedded Russian + optional custom CA без runtime network access.
- Добавлены comments CRUD, HTML/long-text helpers, construction updates, payload `bot_stopped`, constructor/stat message fields, optional command descriptions и исходящие sticker/contact/location/share attachments.
- Добавлены `UploadOptions` и `UploadProgress`. File multipart использует `CURLFile`; при token файл отправляется resumable `Content-Range` chunks с retry только активного chunk, progress, timeout и callable cancellation. Bytes остаются memory-backed.
- Добавлены dispatcher middleware через `Next`, object state по имени класса, `Context::commandArguments()`, handlers construction events и `DispatcherShutdown`.
- Добавлен bounded 1 MiB `WebhookReceiver` с constant-time сравнением digest, object-only JSON и явными статусами `200/400/401/405/413/500`.
- Добавлены `MiniAppValidator`, typed launch data, duplicate-key rejection, freshness checks и проверка contact signature.
- Добавлен экспериментальный независимый `DigitalIdClient` для partner-defined age-verification payloads с отдельными credentials и network settings.
- Добавлены парные English/Russian guides и отдельное руководство по проверке реального API. Live harness принимает credentials из защищённого environment, удаляет созданный upload file и завершается с ненулевым кодом после неуспешных проверок.

#### Безопасность

- TLS peer/host verification больше нельзя переопределить через custom cURL options.
- Bot credentials никогда не отправляются на signed upload URLs и Digital ID endpoints.
- Upload filenames, MIME, endpoint URLs, Bot API paths, proxy settings, webhook secrets и Mini App signatures валидируются до использования.

## [2.3.0] - 2026-07-13

### EN

#### Release summary

This compatible release aligns `maxoxide-php` with Rust `maxoxide` 2.3.0 by adding typed chat ID extraction and removing the live harness dependency on the deprecated `GET /chats` endpoint.

#### Added

- Added `Update::chatId()` to extract a chat ID from typed updates when one is present. This helps applications maintain their own chat registry after MAX deprecated `GET /chats`.

#### Changed

- `examples/live_api_test.php` no longer calls `Bot::getChats()` at startup. The optional group phase now uses the `/group_live` update or manual `chatId` entry.
- Replaced PHP 8 nullsafe operators in the live harness with explicit null checks so the example remains compatible with the package's PHP 7.4 requirement.
- README and README.ru now explain that every supported PHP `Bot` construction path already applies Russian TLS settings to its cURL handles; no Rust-style custom-client helper is needed because PHP does not accept an external HTTP client.
- Moved current MAX live-behavior notes from a standalone limitations section into the relevant API method descriptions and inline-keyboard documentation.

#### Deprecated

- Deprecated `Bot::getChats(...)`. MAX stopped supporting `GET /chats` in June 2026 and announced shutdown for August 2026. Store `chatId` values from updates such as `bot_added`, `bot_started`, and message events in your own storage, remove them on `bot_removed`, and use chat-ID-based methods.

### RU

#### Кратко о релизе

Совместимый релиз синхронизирует `maxoxide-php` с Rust `maxoxide` 2.3.0: добавляет typed-извлечение chat ID и убирает зависимость live harness от deprecated endpoint `GET /chats`.

#### Добавлено

- Добавлен `Update::chatId()` для извлечения chat ID из typed updates, если update его содержит. Это помогает приложениям вести собственный реестр чатов после deprecation `GET /chats`.

#### Изменено

- `examples/live_api_test.php` больше не вызывает `Bot::getChats()` на старте. Опциональный групповой этап использует update от `/group_live` или ручной ввод `chatId`.
- PHP 8 nullsafe-операторы в live harness заменены явными null-проверками, чтобы пример соответствовал заявленному требованию PHP 7.4.
- README и README.ru теперь поясняют, что все поддерживаемые способы создания PHP `Bot` уже применяют Russian TLS settings к своим cURL handles; Rust-подобный helper для custom client не нужен, потому что PHP-клиент не принимает внешний HTTP client.
- Актуальные выводы о live-поведении MAX перенесены из отдельного раздела ограничений в описания соответствующих API-методов и документацию inline-клавиатуры.

#### Deprecated

- Deprecated `Bot::getChats(...)`. MAX перестал поддерживать `GET /chats` с июня 2026 года и объявил отключение в августе 2026. Сохраняйте `chatId` из updates вроде `bot_added`, `bot_started` и message events в собственной БД, удаляйте их на `bot_removed` и используйте методы по chat ID.

## [2.2.0] - 2026-07-05

### EN

#### Release summary

This compatible release follows Rust `maxoxide` 2.2.0 and the current official MAX SDKs/schema by switching the default API host to `platform-api2.max.ru`, adding channel lookup by public link, and preparing TLS trust for the current MAX API certificate chain.

#### Added

- Added `Bot::getChatByLink($chatLink)` for `GET /chats/{chatLink}`. The official API documents this endpoint for channels by public link / username, for example `@channel`; live availability depends on MAX Bot API access to that channel.
- Added `Chat::$participants` and `Chat::$messagesCount` fields from the current `Chat` schema.
- Added `ChatAdminPermission::EDIT` and `ChatAdminPermission::DELETE` values for the current admin permission enum.
- Added optional `getChatByLink` coverage to `examples/live_api_test.php`.
- Added automatic `Russian Trusted Root CA` handling for the default cURL client: maxoxide-php tries to download the fresh PEM from the official `gu-st.ru` URL and falls back to an embedded copy while keeping TLS verification enabled.

#### Changed

- Switched the hardcoded API host from deprecated `https://platform-api.max.ru` to current `https://platform-api2.max.ru`.
- `Bot::getChatByLink()` accepts full `max.ru` URLs, plain channel names, and `@channel` names; full URLs are safely encoded as a single path segment and channel-name fallbacks are tried on `404`.
- `examples/live_api_test.php` uses the default bot timeout so it exercises automatic TLS trust setup, asks for an optional public channel link, and treats `404 Chat not found by link` as an optional precondition skip.

### RU

#### Кратко о релизе

Совместимый релиз, который следует Rust `maxoxide` 2.2.0 и актуальным официальным SDK/схеме MAX: переключает default API host на `platform-api2.max.ru`, добавляет поиск канала по публичной ссылке и готовит TLS trust для текущей цепочки сертификатов MAX API.

#### Добавлено

- Добавлен `Bot::getChatByLink($chatLink)` для `GET /chats/{chatLink}`. Официальный API документирует этот endpoint для каналов по публичной ссылке / username, например `@channel`; live-доступность зависит от доступа MAX Bot API к этому каналу.
- Добавлены поля `Chat::$participants` и `Chat::$messagesCount` из актуальной схемы `Chat`.
- Добавлены значения `ChatAdminPermission::EDIT` и `ChatAdminPermission::DELETE` для актуального enum прав администратора.
- Добавлена опциональная проверка `getChatByLink` в `examples/live_api_test.php`.
- Добавлена автоматическая поддержка `Russian Trusted Root CA` для default cURL-клиента: maxoxide-php пытается скачать свежий PEM с официального URL `gu-st.ru` и fallback-ом использует встроенную копию, не отключая TLS verification.

#### Изменено

- Hardcoded API host переключён с deprecated `https://platform-api.max.ru` на актуальный `https://platform-api2.max.ru`.
- `Bot::getChatByLink()` принимает full `max.ru` URL, имя канала без префикса и `@channel`; full URL безопасно кодируется как один path segment, а варианты имени канала пробуются при `404`.
- `examples/live_api_test.php` использует default timeout клиента, чтобы проверять автоматическую настройку TLS trust, спрашивает optional публичную ссылку канала и помечает `404 Chat not found by link` как пропущенное optional-предусловие.


## [2.1.0] - 2026-05-20

### EN

#### Release summary

This compatible release tracks the May 2026 MAX Bot API updates and aligns `maxoxide-php` with Rust `maxoxide` 2.1.0 without changing the existing `2.0.0` message/send method signatures.

#### Added

- Added typed parsing for `bot_stopped`, `dialog_cleared`, `dialog_muted`, `dialog_unmuted`, `dialog_removed`, experimental `message_chat_created`, and `message_edited` updates without a message payload via `message_edited_missing`.
- Added `MarkupElement` parsing and `MessageBody::$markup` for strong, emphasized, monospaced, link, strikethrough, underline, user mention, heading, highlighted, quote, and unknown markup.
- Added `Button::chat()` and `Button::chatFull()` for documented MAX chat buttons.
- Added contact attachment fields `hash` and `maxInfo`, `tam_info` alias compatibility, `Attachment::phonesFromVcf()`, and `Attachment::validateHash($token)`.
- Added received `share` and `data` attachment support plus media metadata fields: thumbnail, width, height, duration, and transcription.
- Added `EditMyInfoBody`, `Bot::editMyInfo()`, `Bot::getUpdatesWithTypes()`, `Bot::getUpdatesRawWithTypes()`, `RemoveMemberOptions`, and `Bot::removeMemberWithOptions()`.
- Added dispatcher filters and handler helpers for the new typed updates.

#### Changed

- `removeMember()` now delegates to `removeMemberWithOptions()` with default options.
- Attachment deserialization now merges wrapped `payload` fields with top-level attachment fields.
- The live API harness now supports `long_polling` and `webhook` update transports, filtered polling probes, markup checks, contact hash/max_info checks, opt-in chat-button probing, optional dialog-event waits, and `removeMemberWithOptions(..., block=true)`.
- In `long_polling` mode the live harness checks active webhook subscriptions, can temporarily unsubscribe them, and restores them at the end.
- In `webhook` mode the live harness starts a minimal local HTTP receiver and uses incoming webhook POSTs for manual waits.
- Documentation now reflects May 2026 live API observations: contact hash/max_info, structured location attachments, visible group typing indicator, chat-button platform limitation, and the continuing `setMyCommands()` limitation.

#### Verification

- `for f in src/*.php tests/*.php examples/*.php bootstrap.php; do php -l "$f" || exit 1; done`
- `composer validate --strict`
- `composer dump-autoload`
- `php -r 'require "vendor/autoload.php"; var_dump(class_exists("Maxoxide\\EditMyInfoBody"), class_exists("Maxoxide\\RemoveMemberOptions"), class_exists("Maxoxide\\MarkupElement"));'`
- `vendor/bin/phpunit tests`
- `vendor/bin/phpunit --bootstrap bootstrap.php tests`

### RU

#### Кратко о релизе

Совместимый релиз, который подтягивает изменения MAX Bot API за май 2026 и синхронизирует `maxoxide-php` с Rust `maxoxide` 2.1.0 без изменения существующих сигнатур отправки сообщений из `2.0.0`.

#### Добавлено

- Добавлен typed-разбор `bot_stopped`, `dialog_cleared`, `dialog_muted`, `dialog_unmuted`, `dialog_removed`, experimental `message_chat_created` и `message_edited` без message payload через `message_edited_missing`.
- Добавлен `MarkupElement` и `MessageBody::$markup` для strong, emphasized, monospaced, link, strikethrough, underline, user mention, heading, highlighted, quote и неизвестного markup.
- Добавлены `Button::chat()` и `Button::chatFull()` для документированных MAX chat-кнопок.
- В contact attachments добавлены поля `hash` и `maxInfo`, alias `tam_info`, `Attachment::phonesFromVcf()` и `Attachment::validateHash($token)`.
- Добавлен разбор входящих вложений `share` и `data`, а также media metadata: thumbnail, width, height, duration и transcription.
- Добавлены `EditMyInfoBody`, `Bot::editMyInfo()`, `Bot::getUpdatesWithTypes()`, `Bot::getUpdatesRawWithTypes()`, `RemoveMemberOptions` и `Bot::removeMemberWithOptions()`.
- Добавлены dispatcher filters и handler helpers для новых typed updates.

#### Изменено

- `removeMember()` теперь делегирует в `removeMemberWithOptions()` с default options.
- Десериализация attachments теперь объединяет wrapped `payload` и top-level поля вложения.
- Live API harness теперь поддерживает transport `long_polling` и `webhook`, filtered polling probes, проверку markup, contact hash/max_info, opt-in chat-button probe, ожидание optional dialog events и `removeMemberWithOptions(..., block=true)`.
- В режиме `long_polling` live harness проверяет активные webhook subscriptions, может временно отписать их и восстанавливает в конце.
- В режиме `webhook` live harness запускает минимальный локальный HTTP receiver и использует входящие webhook POST для ручных ожиданий.
- Документация обновлена по live-наблюдениям мая 2026: contact hash/max_info, структурированные location attachments, видимый group typing indicator, ограничение платформы для chat-кнопок и сохраняющееся ограничение `setMyCommands()`.

#### Проверка

- `for f in src/*.php tests/*.php examples/*.php bootstrap.php; do php -l "$f" || exit 1; done`
- `composer validate --strict`
- `composer dump-autoload`
- `php -r 'require "vendor/autoload.php"; var_dump(class_exists("Maxoxide\\EditMyInfoBody"), class_exists("Maxoxide\\RemoveMemberOptions"), class_exists("Maxoxide\\MarkupElement"));'`
- `vendor/bin/phpunit tests`
- `vendor/bin/phpunit --bootstrap bootstrap.php tests`

## [2.0.0] - 2026-04-27

### EN

#### Release summary

This release updates `maxoxide-php` for the current public MAX REST API, adds convenience helpers for media sending, makes update parsing more forward-compatible, and expands the dispatcher into a more practical routing layer.

#### Breaking changes

- `Update::$timestamp` is now nullable because unknown future updates may omit a timestamp.
- Use `Update::timestampOrDefault()` when the previous `0` fallback behavior is desired.
- Plain text should be represented by leaving `NewMessageBody::$format` unset. `MessageFormat` now exposes only documented MAX format values: `MARKDOWN` and `HTML`.
- Code that constructs raw `Button` objects for `open_app` should migrate to `Button::openApp()`, `Button::openAppWithPayload()`, or `Button::openAppFull()`, which serialize the official MAX wire model with `web_app`, optional `payload`, and optional `contact_id`.

`User::$name` and `ChatMember::$name` remain available as legacy aliases in PHP, but new code should prefer `firstName`, `lastName`, and `displayName()`.

#### Added

- Added typed fallback support for unknown `Update` and unknown attachments, preserving raw JSON for later inspection.
- Added attachment deserialization for both wrapped `payload` objects and flat attachment objects, so `Button::requestGeoLocation()` updates can deserialize as `AttachmentKind::LOCATION` with `latitude` and `longitude`.
- Added typed string value classes:
  - `ChatType`
  - `ChatStatus`
  - `MessageFormat`
  - `ButtonIntent`
  - `LinkType`
  - `AttachmentKind`
  - `ChatAdminPermission`
  - `SenderAction`
- Added more complete MAX models for users, chats, members, admins, video metadata, image/photo payloads, upload endpoints, upload responses, and webhook subscriptions.
- Added current MAX profile fields to `User` and `ChatMember`:
  - `firstName`
  - `lastName`
  - `username`
  - `description`
  - `avatarUrl`
  - `fullAvatarUrl`
  - `commands`, where available
- Added `Button::openApp()`, `Button::openAppWithPayload()`, and `Button::openAppFull()` using the official `web_app`, `payload`, and `contact_id` fields.
- Added `Button::clipboard()`.
- Added builders and helpers for outgoing messages and attachments:
  - `NewMessageBody::empty()`
  - `NewMessageBody::textOpt()`
  - `NewMessageBody::withAttachments()`
  - `NewMessageBody::withReplyTo()`
  - `NewMessageBody::withForwardFrom()`
  - `NewMessageBody::withNotify()`
  - `NewAttachment::imageUrl()`
  - `NewAttachment::imagePhotos()`
  - `NewAttachment::imagePayload()`
- Added `SendMessageOptions` with `disable_link_preview`.
- Added message, video, member, and admin endpoints:
  - `sendMessageToChatWithOptions()`
  - `sendMessageToUserWithOptions()`
  - `getMessagesByIds()`
  - `getVideo()`
  - `getMembersByIds()`
  - `addAdmins()`
  - `removeAdmin()`
- Added typed sender action methods:
  - `sendSenderAction()`
  - `sendTypingOn()`
  - `sendSendingImage()`
  - `sendSendingVideo()`
  - `sendSendingAudio()`
  - `sendSendingFile()`
  - `markSeen()`
- Added upload-and-send helpers for both chat and user recipients:
  - `sendImageToChat()` / `sendImageToUser()`
  - `sendVideoToChat()` / `sendVideoToUser()`
  - `sendAudioToChat()` / `sendAudioToUser()`
  - `sendFileToChat()` / `sendFileToUser()`
  - byte-based variants for the same media types
- Added `Bot::getUpdatesRaw()` and `RawUpdatesResponse` for raw polling before typed parsing.
- Added `Dispatcher::onUpdate()`, composable `Filter` values, regex text filters, media/file attachment filters, `onStart()`, `task()`, `onRawUpdate()`, and raw dispatch via `dispatchRaw()`.
- Added `examples/media_bot.php` and `examples/dispatcher_filters_bot.php`.

#### Changed

- `getUploadUrl()` now returns an `UploadEndpoint` object and serializes upload types using documented lowercase wire values.
- Long polling now receives raw update JSON first, then dispatches through raw and typed handlers.
- Webhook handling now dispatches raw JSON through the same dispatcher path as long polling.
- Upload helpers now accept attachment tokens from either the upload endpoint response or multipart upload response, preserve the MAX `photos` token map for image send helpers, and retry briefly while MAX reports an uploaded attachment as not processed yet.
- `uploadFile()` and `uploadBytes()` still return a simple token string for existing callers, but image uploads can now also be represented as `ImageAttachmentPayload` when using send helpers.
- README examples now use the newer builders, dispatcher filters, typed sender actions, and media helpers.
- `examples/live_api_test.php` now covers the expanded PHP API, including raw updates, message options, media helpers, `getVideo()`, member/admin helpers, typed sender actions, `open_app`, and `clipboard`.

#### Fixed

- Fixed Composer autoloading for aggregate source files such as `src/Types.php` and `src/Dispatcher.php`, so `vendor/autoload.php` now loads classes like `Maxoxide\User`, `Maxoxide\Update`, and `Maxoxide\Filter` without requiring `bootstrap.php`.
- `bootstrap.php` now uses `require_once`, so it remains compatible with Composer autoload and older direct source-tree workflows.
- Unknown or malformed attachments no longer break entire message/update parsing.
- Request-location payloads can now be parsed when MAX sends a flat attachment object.

#### MAX platform gaps documented by live testing

- `Button::requestContact()` sends successfully, but incoming contact attachments may contain empty `contact_id` and `vcf_phone`.
- `Button::requestGeoLocation()` may arrive either as a structured `location` attachment or as a client map-card/link fallback.
- `sendSenderAction($chatId, SenderAction::TYPING_ON)` returns success from the API, but the visible typing indicator is not reliably confirmed in the client.
- `setMyCommands()` remains experimental: live `POST /me/commands` requests return `404`, and the public MAX REST docs do not currently expose a documented write endpoint for command menu updates.

#### Verification

- `composer dump-autoload`
- `php -r 'require "vendor/autoload.php"; var_dump(class_exists("Maxoxide\\User"), class_exists("Maxoxide\\Update"), class_exists("Maxoxide\\Filter"));'`
- `find src tests examples -name '*.php' -exec php -l {} \;`
- `vendor/bin/phpunit tests`
- `vendor/bin/phpunit --bootstrap bootstrap.php tests`

### RU

#### Кратко о релизе

Этот релиз обновляет `maxoxide-php` под текущий публичный REST API MAX, добавляет вспомогательные методы для отправки медиа, делает разбор обновлений устойчивее к будущим типам MAX и расширяет `Dispatcher` до более практичного роутинга.

#### Ломающие изменения

- `Update::$timestamp` теперь nullable, потому что неизвестные будущие update могут не содержать timestamp.
- Для старого поведения с резервным значением `0` используйте `Update::timestampOrDefault()`.
- Обычный текст должен задаваться отсутствием `NewMessageBody::$format`. `MessageFormat` теперь содержит только документированные MAX-значения: `MARKDOWN` и `HTML`.
- Код, который вручную собирал сырые `Button`-объекты для `open_app`, стоит перевести на `Button::openApp()`, `Button::openAppWithPayload()` или `Button::openAppFull()`: они сериализуют официальную MAX wire-модель с `web_app`, опциональным `payload` и опциональным `contact_id`.

`User::$name` и `ChatMember::$name` в PHP оставлены как legacy aliases, но новый код лучше писать через `firstName`, `lastName` и `displayName()`.

#### Добавлено

- Добавлен резервный разбор неизвестных `Update` и неизвестных вложений с сохранением raw JSON.
- Добавлен разбор вложений как в форме с обёрнутым `payload`, так и в плоской форме объекта вложения, поэтому updates от `Button::requestGeoLocation()` могут десериализоваться как `AttachmentKind::LOCATION` с `latitude` и `longitude`.
- Добавлены типизированные классы строковых значений:
  - `ChatType`
  - `ChatStatus`
  - `MessageFormat`
  - `ButtonIntent`
  - `LinkType`
  - `AttachmentKind`
  - `ChatAdminPermission`
  - `SenderAction`
- Расширены модели MAX для пользователей, чатов, участников, администраторов, video metadata, image/photo payloads, upload endpoints, upload responses и webhook subscriptions.
- В `User` и `ChatMember` добавлены актуальные поля профиля MAX:
  - `firstName`
  - `lastName`
  - `username`
  - `description`
  - `avatarUrl`
  - `fullAvatarUrl`
  - `commands`, где они доступны
- Добавлены `Button::openApp()`, `Button::openAppWithPayload()` и `Button::openAppFull()` с официальными полями `web_app`, `payload`, `contact_id`.
- Добавлен `Button::clipboard()`.
- Добавлены builders и вспомогательные методы для исходящих сообщений и вложений:
  - `NewMessageBody::empty()`
  - `NewMessageBody::textOpt()`
  - `NewMessageBody::withAttachments()`
  - `NewMessageBody::withReplyTo()`
  - `NewMessageBody::withForwardFrom()`
  - `NewMessageBody::withNotify()`
  - `NewAttachment::imageUrl()`
  - `NewAttachment::imagePhotos()`
  - `NewAttachment::imagePayload()`
- Добавлен `SendMessageOptions` с `disable_link_preview`.
- Добавлены методы для сообщений, видео, участников и администраторов:
  - `sendMessageToChatWithOptions()`
  - `sendMessageToUserWithOptions()`
  - `getMessagesByIds()`
  - `getVideo()`
  - `getMembersByIds()`
  - `addAdmins()`
  - `removeAdmin()`
- Добавлены типизированные действия отправителя:
  - `sendSenderAction()`
  - `sendTypingOn()`
  - `sendSendingImage()`
  - `sendSendingVideo()`
  - `sendSendingAudio()`
  - `sendSendingFile()`
  - `markSeen()`
- Добавлены helpers загрузки и отправки для chat/user адресатов:
  - `sendImageToChat()` / `sendImageToUser()`
  - `sendVideoToChat()` / `sendVideoToUser()`
  - `sendAudioToChat()` / `sendAudioToUser()`
  - `sendFileToChat()` / `sendFileToUser()`
  - варианты для байтов тех же типов медиа
- Добавлены `Bot::getUpdatesRaw()` и `RawUpdatesResponse` для raw polling до typed parsing.
- Добавлены `Dispatcher::onUpdate()`, составные `Filter`, regex-фильтры текста, фильтры media/file вложений, `onStart()`, `task()`, `onRawUpdate()` и raw dispatch через `dispatchRaw()`.
- Добавлены `examples/media_bot.php` и `examples/dispatcher_filters_bot.php`.

#### Изменено

- `getUploadUrl()` теперь возвращает объект `UploadEndpoint` и сериализует типы загрузки документированными lowercase wire-значениями.
- Long polling сначала получает raw JSON update, затем диспетчеризация проходит через raw и typed handlers.
- Webhook теперь передаёт raw JSON тем же путём диспетчера, что и long polling.
- Вспомогательные методы загрузки принимают attachment token как из ответа upload endpoint, так и из multipart upload response, сохраняют MAX `photos` token map для image send helpers и коротко ретраят отправку, пока MAX сообщает, что вложение ещё не обработано.
- `uploadFile()` и `uploadBytes()` по-прежнему возвращают простую строку token для существующего кода, но image uploads теперь могут быть представлены как `ImageAttachmentPayload` при использовании send helpers.
- Примеры README переведены на новые builders, фильтры Dispatcher, typed sender actions и media helpers.
- `examples/live_api_test.php` теперь покрывает расширенный PHP API: raw updates, message options, media helpers, `getVideo()`, member/admin helpers, typed sender actions, `open_app` и `clipboard`.

#### Исправлено

- Исправлена Composer-автозагрузка агрегированных файлов вроде `src/Types.php` и `src/Dispatcher.php`: `vendor/autoload.php` теперь подгружает классы `Maxoxide\User`, `Maxoxide\Update`, `Maxoxide\Filter` без ручного `bootstrap.php`.
- `bootstrap.php` теперь использует `require_once`, поэтому остаётся совместимым с Composer autoload и старым запуском напрямую из дерева исходников.
- Неизвестные или некорректные attachments больше не ломают разбор всего message/update.
- `request_geo_location` payloads теперь разбираются и в случае, когда MAX присылает плоский объект вложения.

#### Ограничения платформы MAX, выявленные live-тестами

- `Button::requestContact()` отправляется успешно, но входящие contact-вложения могут содержать пустые `contact_id` и `vcf_phone`.
- `Button::requestGeoLocation()` может прийти как структурированное `location`-вложение или как клиентский fallback в виде map card/link.
- `sendSenderAction($chatId, SenderAction::TYPING_ON)` получает успешный ответ API, но видимый индикатор набора текста в клиенте не подтверждён стабильно.
- `setMyCommands()` остаётся экспериментальным helper: live-запросы `POST /me/commands` возвращают `404`, а публичный REST MAX сейчас не показывает документированного write-эндпоинта для меню команд.

#### Проверка

- `composer dump-autoload`
- `php -r 'require "vendor/autoload.php"; var_dump(class_exists("Maxoxide\\User"), class_exists("Maxoxide\\Update"), class_exists("Maxoxide\\Filter"));'`
- `find src tests examples -name '*.php' -exec php -l {} \;`
- `vendor/bin/phpunit tests`
- `vendor/bin/phpunit --bootstrap bootstrap.php tests`

## [1.0.0] - 2026-03-27

### EN

#### Release summary

This release establishes the first stable `maxoxide-php` API, adds a real interactive live API test harness for MAX, and makes message delivery APIs explicit about whether they target a `chat_id` or a global `user_id`.

#### API baseline

- The stable PHP API starts with explicit recipient-specific methods:
  - `sendTextToChat($chatId, $text)`
  - `sendTextToUser($userId, $text)`
  - `sendMarkdownToChat($chatId, $text)`
  - `sendMarkdownToUser($userId, $text)`
  - `sendMessageToChat($chatId, $body)`
  - `sendMessageToUser($userId, $body)`
- Use `*_ToChat(...)` methods when you know the dialog, group, or channel `chat_id`.
- Use `*_ToUser(...)` methods when you only know the global MAX `user_id`.

#### Added

- Added the core synchronous cURL client `Bot`.
- Added the main MAX API methods for bot profile, messages, chats, members, webhooks, long polling, uploads, and experimental command menu updates.
- Added core model classes in `Types.php`: users, chats, members, messages, attachments, keyboards, callbacks, webhook subscriptions, upload types, and simple API results.
- Added `Update`, `Callback`, and `UpdatesResponse` parsing for known MAX update types.
- Added `Dispatcher` with typed handlers:
  - `on()`
  - `onMessage()`
  - `onEditedMessage()`
  - `onCallback()`
  - `onCallbackPayload()`
  - `onBotStarted()`
  - `onBotAdded()`
  - `onCommand()`
  - `onFilter()`
  - `onError()`
- Added `WebhookReceiver` without a framework dependency.
- Added examples:
  - `examples/echo_bot.php`
  - `examples/keyboard_bot.php`
  - `examples/webhook_bot.php`
  - `examples/live_api_test.php`
- Added `examples/live_api_test.php`, an interactive real-API harness with:
  - English and Russian language selection
  - runtime input for token, bot URL, webhook settings, file path, delays, and timeouts
  - manual tester-driven steps in the MAX client
  - optional group-chat phase
  - `PASS / FAIL / SKIP` summary
- Added tests for type parsing, serialization, dispatcher behavior, and message dispatch query construction.

#### Changed

- Documentation now clearly distinguishes:
  - `user_id` as the global MAX user identifier
  - `chat_id` as the identifier of a concrete dialog, group, or channel
- README and README.ru list chat-targeted and user-targeted methods side by side.
- Examples use only explicit `*_ToChat()` and `*_ToUser()` APIs.

#### Fixed

- `answerCallback()` sends `callback_id` as a query parameter, matching the real MAX API.
- `editMessage()` returns `SimpleResult` instead of incorrectly deserializing a message body.
- Attachment parsing is tolerant enough for malformed or unknown incoming attachments to avoid breaking the whole update/message in common live scenarios.
- Action handling and live testing use the real MAX action value `typing_on`.

#### MAX platform gaps documented by live testing

- `request_contact` is documented by MAX, but live tests observed contact attachments with empty `contact_id` and `vcf_phone`.
- `request_geo_location` is documented by MAX, and the mobile client shows a sent location card, but early live polling tests did not reliably receive a matching structured update.
- `typing_on` returns a successful API response, but the client-side typing indicator was not reliably visible in live testing.
- `setMyCommands()` remains experimental: live `POST /me/commands` requests returned `404`, and the public MAX REST docs did not expose a documented write endpoint for command menu updates.

#### Verification

- `composer install`
- `vendor/bin/phpunit tests`
- The live API harness was used against a real MAX bot during the release cycle.

### RU

#### Кратко о релизе

Этот релиз задаёт первый стабильный API `maxoxide-php`, добавляет полноценный интерактивный live-тест на реальном API MAX и делает API отправки сообщений явным по типу получателя: `chat_id` или глобальный `user_id`.

#### Базовый API

- Стабильный PHP API начинается с явных методов по типу адресата:
  - `sendTextToChat($chatId, $text)`
  - `sendTextToUser($userId, $text)`
  - `sendMarkdownToChat($chatId, $text)`
  - `sendMarkdownToUser($userId, $text)`
  - `sendMessageToChat($chatId, $body)`
  - `sendMessageToUser($userId, $body)`
- Используйте методы `*_ToChat(...)`, когда известен `chat_id` диалога, группы или канала.
- Используйте методы `*_ToUser(...)`, когда известен только глобальный MAX `user_id`.

#### Добавлено

- Добавлен основной синхронный cURL-клиент `Bot`.
- Добавлены основные методы MAX API для профиля бота, сообщений, чатов, участников, вебхуков, long polling, загрузок и экспериментального меню команд.
- Добавлены основные модели в `Types.php`: пользователи, чаты, участники, сообщения, вложения, клавиатуры, callbacks, webhook subscriptions, upload types и simple API results.
- Добавлены `Update`, `Callback` и `UpdatesResponse` для разбора известных типов MAX update.
- Добавлен `Dispatcher` с typed handlers:
  - `on()`
  - `onMessage()`
  - `onEditedMessage()`
  - `onCallback()`
  - `onCallbackPayload()`
  - `onBotStarted()`
  - `onBotAdded()`
  - `onCommand()`
  - `onFilter()`
  - `onError()`
- Добавлен `WebhookReceiver` без зависимости от фреймворка.
- Добавлены примеры:
  - `examples/echo_bot.php`
  - `examples/keyboard_bot.php`
  - `examples/webhook_bot.php`
  - `examples/live_api_test.php`
- Добавлен `examples/live_api_test.php` — интерактивный harness для проверки реального API, который включает:
  - выбор языка English / Russian
  - ввод токена, URL бота, webhook-настроек, пути к файлу, задержек и таймаутов во время старта
  - ручные шаги тестера в клиенте MAX
  - необязательный этап группового чата
  - итоговую сводку `PASS / FAIL / SKIP`
- Добавлены тесты для разбора типов, сериализации, поведения dispatcher и построения query при отправке сообщений.

#### Изменено

- В документации явно зафиксировано:
  - `user_id` — глобальный идентификатор пользователя MAX
  - `chat_id` — идентификатор конкретного диалога, группы или канала
- README и README.ru перечисляют методы для chat/user адресатов рядом.
- Примеры используют только явные API `*_ToChat()` и `*_ToUser()`.

#### Исправлено

- `answerCallback()` отправляет `callback_id` query-параметром, как требует реальный MAX API.
- `editMessage()` возвращает `SimpleResult`, а не пытается неверно десериализовать тело сообщения.
- Разбор вложений достаточно устойчив к некорректным или неизвестным входящим attachments, чтобы в типичных live-сценариях не ломать весь update/message.
- Для действий бота и live-теста закреплено реальное значение MAX `typing_on`.

#### Ограничения платформы MAX, выявленные live-тестами

- `request_contact` задокументирован в MAX, но live-тесты наблюдали contact-вложения с пустыми `contact_id` и `vcf_phone`.
- `request_geo_location` задокументирован в MAX, мобильный клиент показывает отправленную карточку геопозиции, но ранние live polling-тесты не получали соответствующий структурированный update стабильно.
- `typing_on` возвращает успешный API-ответ, но видимый индикатор набора текста в клиенте live-тестами не подтверждён стабильно.
- `setMyCommands()` остаётся экспериментальным helper: live-запросы `POST /me/commands` возвращали `404`, а публичный REST MAX не показывал документированного write-эндпоинта для меню команд.

#### Проверка

- `composer install`
- `vendor/bin/phpunit tests`
- Live API harness использовался против реального MAX-бота в рамках релизного цикла.
