# MAX API

## English

This table summarizes MAX API support in maxoxide-php 3.0. Statuses are based on the public MAX API documentation and the public contracts of the official Go and TypeScript SDKs. Experimental and partner-only areas are identified explicitly.

| Area | Support | Notes |
|---|---|---|
| `GET /me` | Stable typed | Returns `BotInfo` |
| `PATCH /me/commands` | Stable typed | Replaces up to 32 commands |
| `GET /chats` | Removed | MAX no longer supports it; persist IDs from updates |
| Chat by ID/link, edit, delete, actions | Typed | Link variants are safely path-encoded |
| Pin and membership/admin methods | Typed | Includes `view_stats` and preserves unknown permissions as strings |
| Send/edit/delete/get messages | Typed | Chat/user addressing, validation, reply/forward |
| Callback answers | Typed | Structured notification/message body |
| Subscriptions and long polling | Typed | Webhook recommended for production |
| Plain-PHP webhook receiver | Stable helper | Secret validation, bounded body, explicit status policy |
| Upload URL | Typed | Image, video, audio, file |
| Multipart file upload | File-backed | Uses `CURLFile`; the file is not first buffered into a PHP string |
| Resumable upload | Typed helper | `Content-Range`, current-chunk retry, progress, cancellation |
| Comments CRUD (5 methods) | Experimental typed | Public docs say temporarily unavailable |
| Constructed-message updates | Typed SDK extension | Confirmed by the official TypeScript SDK |
| `bot_stopped.payload` | Typed SDK extension | Confirmed by the official TypeScript SDK |
| Incoming/outgoing attachments | Typed with unknown preservation | Image, video, audio, file, sticker, contact, location, share, keyboard |
| Mini App init data | Stable validator | HMAC, duplicates, freshness, typed user/chat |
| Mini App contact | Stable validator | Signature/phone normalization; caller controls freshness |
| Digital ID | Experimental partner integration | Not verified against the live service; validate the private onboarding contract before production |
| Unknown Bot endpoint | Raw escape hatch | Relative paths only through `Bot::execute()` |

### Compatibility policy

- Unknown update types retain their raw JSON through `Update::raw()`.
- A malformed known update falls back to an unknown update instead of losing delivery or creating a partial object.
- Extensible wire values remain strings, and unknown attachment/markup payloads retain raw data where possible.
- Typed request methods validate documented limits before I/O.
- No compatibility wrapper remains for APIs deliberately removed in v3.

### Experimental comments

MAX documents these routes but marks each as temporarily unavailable:

- `GET /messages/{messageId}/comments`
- `POST /messages/{messageId}/comments`
- `PUT /messages/{messageId}/comments?comment_id=...`
- `DELETE /messages/{messageId}/comments?comment_id=...`
- `GET /messages/{messageId}/comments/{commentId}`

maxoxide-php provides typed request and response models for these routes. Applications must handle availability errors and should not rely on live behavior until MAX removes the notice.

## Русский

В таблице приведена поддержка MAX API в maxoxide-php 3.0. Статусы основаны на публичной документации MAX API и открытых контрактах официальных SDK для Go и TypeScript. Экспериментальные и доступные только партнёрам области обозначены явно.

| Область | Поддержка | Примечания |
|---|---|---|
| `GET /me` | Стабильная типизация | Возвращает `BotInfo` |
| `PATCH /me/commands` | Стабильная типизация | Заменяет до 32 команд |
| `GET /chats` | Удалено | MAX больше не поддерживает метод; сохраняйте идентификаторы из updates |
| Получение чата по ID/ссылке, изменение, удаление, действия | Типизировано | Варианты ссылок безопасно кодируются как сегменты path |
| Закрепление сообщений, участники и администраторы | Типизировано | Включает `view_stats`, неизвестные permissions сохраняются строками |
| Отправка, изменение, удаление и получение сообщений | Типизировано | Адресация по chat/user, валидация, reply/forward |
| Ответы на callback | Типизировано | Структурированный notification/message body |
| Subscriptions и long polling | Типизировано | Для production рекомендуется webhook |
| Plain-PHP webhook receiver | Стабильный helper | Проверка secret, bounded body, явная status policy |
| Получение upload URL | Типизировано | Image, video, audio, file |
| Multipart file upload | File-backed | Использует `CURLFile`; файл сначала не буферизуется в PHP-строку |
| Resumable upload | Типизированный helper | `Content-Range`, повтор текущего chunk, progress, cancellation |
| CRUD комментариев (5 методов) | Экспериментальная типизация | Публичная документация помечает API временно недоступным |
| Constructed-message updates | Типизированное расширение SDK | Подтверждено официальным SDK для TypeScript |
| `bot_stopped.payload` | Типизированное расширение SDK | Подтверждено официальным SDK для TypeScript |
| Входящие/исходящие attachments | Типизировано с сохранением неизвестных данных | Image, video, audio, file, sticker, contact, location, share, keyboard |
| Init data Mini App | Стабильный validator | HMAC, дубликаты, freshness, typed user/chat |
| Contact Mini App | Стабильный validator | Нормализация signature/phone; freshness контролирует caller |
| Digital ID | Экспериментальная партнёрская интеграция | Не проверена на live service; перед production сверьте приватный onboarding contract |
| Неизвестный Bot endpoint | Низкоуровневый вызов | Только relative paths через `Bot::execute()` |

### Политика совместимости

- Неизвестные типы updates сохраняют raw JSON через `Update::raw()`.
- Некорректный известный update становится unknown update, чтобы не потерять доставку и не создать частичный object.
- Расширяемые wire values остаются строками; неизвестные attachment/markup payloads по возможности сохраняют raw data.
- Типизированные request methods проверяют документированные ограничения до I/O.
- Для API, намеренно удалённых в v3, не сохраняются compatibility wrappers.

### Экспериментальные комментарии

MAX документирует следующие routes, но помечает каждый из них временно недоступным:

- `GET /messages/{messageId}/comments`
- `POST /messages/{messageId}/comments`
- `PUT /messages/{messageId}/comments?comment_id=...`
- `DELETE /messages/{messageId}/comments?comment_id=...`
- `GET /messages/{messageId}/comments/{commentId}`

maxoxide-php предоставляет типизированные request/response models для этих routes. Приложение должно обрабатывать ошибки доступности и не полагаться на live behavior, пока MAX не снимет предупреждение.
