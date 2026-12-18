# MAX API

## English

This table summarizes MAX API support in maxoxide-php 5.0. Statuses are based on the public MAX API documentation and the public contracts of the official Go and TypeScript SDKs. Experimental and partner-only areas are identified explicitly.

| Area | Support | Notes |
|---|---|---|
| `GET /me` | Stable typed | Returns `BotInfo` |
| `PATCH /me/commands` | Stable typed | Replaces up to 32 commands |
| `GET /chats` | Removed | MAX no longer supports it; persist IDs from updates |
| Chat by ID/link, edit, delete, actions | Typed | Link variants are safely path-encoded |
| Pin and membership/admin methods | Typed | Unknown permissions remain strings; MAX restricts `addMembers()`, so check access and per-user failures |
| Send/edit/delete/get messages | Typed | Chat/user addressing, validation, reply/forward, `before`/`after` pagination; legacy `from`/`to` signatures retained |
| `clipboard` button | Typed, client-dependent | Documented in MAX/OpenAPI; some clients do not display it |
| Callback answers | Typed | Replacement `message` and query flag `disable_link_preview`; legacy `notification` is deprecated |
| Subscriptions and long polling | Typed | Webhook recommended for production |
| Plain-PHP webhook receiver | Stable helper | Secret validation, bounded body, explicit status policy |
| `bot_added` update | Typed | Current events without `user` and previous events with `user` |
| Upload URL | Typed | File/byte helpers check decimal limits: image 50 MB, video 250 MB, audio 256 MB, file 4 GB |
| Multipart file upload | File-backed | Uses `CURLFile`; the file is not first buffered into a PHP string |
| Resumable upload | Typed helper | `Content-Range`, current-chunk retry, progress, cancellation |
| Comments CRUD (5 methods) | Stable typed | Read, create, edit, and delete comments on channel posts |
| Comment updates | Typed | Created, edited, and removed events |
| Bot administrator permission update | Typed, webhook only | Includes bot/user IDs, channel/admin flags, and permissions |
| Constructed-message updates | Typed SDK extension | Confirmed by the official TypeScript SDK |
| `bot_stopped.payload` | Typed SDK extension | Confirmed by the official TypeScript SDK |
| Incoming/outgoing attachments | Typed with unknown preservation | Photos, top-level video/audio metadata, file, sticker, contact, location, share, keyboard |
| Client identification | Enabled with opt-out | `X-Max-Client-*` only on Bot API requests |
| Mini App init data | Stable validator | HMAC, duplicates, freshness, typed user/chat |
| Mini App contact | Stable validator | Signature/phone normalization; caller controls freshness |
| Digital ID | Experimental partner integration | Not verified against the live service; validate the private onboarding contract before production |
| Unknown Bot endpoint | Raw escape hatch | Relative paths only through `Bot::execute()` |

### Compatibility policy

- Unknown update types retain their raw JSON through `Update::raw()`.
- A malformed known update falls back to an unknown update instead of losing delivery or creating a partial object.
- Extensible wire values remain strings, and unknown attachment/markup payloads retain raw data where possible.
- Legacy video/audio metadata inside `payload` is accepted; `Attachment::toArray()` emits the current top-level shape.
- Typed request methods validate documented limits before I/O.
- No compatibility wrapper remains for APIs deliberately removed in v3.

### Comments

The SDK provides typed models for these MAX routes:

- `GET /messages/{messageId}/comments`
- `POST /messages/{messageId}/comments`
- `PUT /messages/{messageId}/comments?comment_id=...`
- `DELETE /messages/{messageId}/comments?comment_id=...`
- `GET /messages/{messageId}/comments/{commentId}`

The bot needs channel access and the required administrator permissions. Use `onCommentCreated()`, `onCommentEdited()`, and `onCommentRemoved()` to consume the corresponding events.

## Русский

В таблице приведена поддержка MAX API в maxoxide-php 5.0. Статусы основаны на публичной документации MAX API и открытых контрактах официальных SDK для Go и TypeScript. Экспериментальные и доступные только партнёрам области обозначены явно.

| Область | Поддержка | Примечания |
|---|---|---|
| `GET /me` | Стабильная типизация | Возвращает `BotInfo` |
| `PATCH /me/commands` | Стабильная типизация | Заменяет до 32 команд |
| `GET /chats` | Удалено | MAX больше не поддерживает метод; сохраняйте идентификаторы из updates |
| Получение чата по ID/ссылке, изменение, удаление, действия | Типизировано | Варианты ссылок безопасно кодируются как сегменты path |
| Закрепление сообщений, участники и администраторы | Типизировано | Неизвестные разрешения сохраняются строками; MAX ограничивает `addMembers()`, проверяйте ошибки доступа и отказы для отдельных пользователей |
| Отправка, изменение, удаление и получение сообщений | Типизировано | Адресация по чату/пользователю, проверка, ответы, пересылки и пагинация `before`/`after`; сигнатуры с `from`/`to` сохранены |
| Кнопка `clipboard` | Типизировано, зависит от приложения | Описана в MAX/OpenAPI, но отображается не во всех приложениях MAX |
| Ответы на нажатие кнопки | Типизировано | Заменяющее `message` и параметр `disable_link_preview`; поле `notification` устарело |
| Subscriptions и long polling | Типизировано | Для production рекомендуется webhook |
| Plain-PHP webhook receiver | Стабильный helper | Проверка secret, bounded body, явная status policy |
| Событие `bot_added` | Типизировано | Актуальные события без `user` и прежние события с `user` |
| Получение URL загрузки | Типизировано | Методы загрузки проверяют десятичные лимиты: изображение 50 МБ, видео 250 МБ, аудио 256 МБ, файл 4 ГБ |
| Multipart file upload | File-backed | Использует `CURLFile`; файл сначала не буферизуется в PHP-строку |
| Resumable upload | Типизированный helper | `Content-Range`, повтор текущего chunk, progress, cancellation |
| CRUD комментариев (5 методов) | Стабильная типизация | Чтение, создание, изменение и удаление комментариев к постам канала |
| События комментариев | Типизировано | Создание, изменение и удаление |
| Событие прав администратора бота | Типизировано, только вебхук | ID бота и пользователя, признаки канала и администратора, список разрешений |
| Constructed-message updates | Типизированное расширение SDK | Подтверждено официальным SDK для TypeScript |
| `bot_stopped.payload` | Типизированное расширение SDK | Подтверждено официальным SDK для TypeScript |
| Входящие и исходящие вложения | Типизировано с сохранением неизвестных данных | Фото, верхнеуровневые метаданные видео и аудио, файлы, стикеры, контакты, геопозиция, ссылки и клавиатуры |
| Идентификация клиента | Можно отключить | `X-Max-Client-*` передаются только в запросах Bot API |
| Init data Mini App | Стабильный validator | HMAC, дубликаты, freshness, typed user/chat |
| Contact Mini App | Стабильный validator | Нормализация signature/phone; freshness контролирует caller |
| Digital ID | Экспериментальная партнёрская интеграция | Не проверена на live service; перед production сверьте приватный onboarding contract |
| Неизвестный Bot endpoint | Низкоуровневый вызов | Только relative paths через `Bot::execute()` |

### Политика совместимости

- Неизвестные типы updates сохраняют raw JSON через `Update::raw()`.
- Некорректный известный update становится unknown update, чтобы не потерять доставку и не создать частичный object.
- Расширяемые wire values остаются строками; неизвестные attachment/markup payloads по возможности сохраняют raw data.
- Прежние метаданные видео и аудио внутри `payload` читаются; `Attachment::toArray()` возвращает актуальную верхнеуровневую форму.
- Типизированные request methods проверяют документированные ограничения до I/O.
- Для API, намеренно удалённых в v3, не сохраняются compatibility wrappers.

### Комментарии

SDK предоставляет типизированные запросы и ответы для следующих маршрутов MAX:

- `GET /messages/{messageId}/comments`
- `POST /messages/{messageId}/comments`
- `PUT /messages/{messageId}/comments?comment_id=...`
- `DELETE /messages/{messageId}/comments?comment_id=...`
- `GET /messages/{messageId}/comments/{commentId}`

Боту нужны доступ к каналу и необходимые права администратора. Для обработки событий используйте `onCommentCreated()`, `onCommentEdited()` и `onCommentRemoved()`.
