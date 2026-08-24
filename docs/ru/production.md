# Production

## Выбор транспорта

Используйте HTTPS webhook в production. MAX описывает long polling как неподходящий для production из-за ограничений частоты и срока хранения updates. Оставьте long polling для локальной разработки, выделенных тестовых ботов и recovery diagnostics.

Webhook handlers могут получать повторную доставку и дубликаты. До выполнения side effects проверяйте стабильный message ID, callback ID, session ID или domain idempotency key.

## Ёмкость

PHP dispatcher синхронный и обрабатывает по одному update. `WebhookReceiver` обрабатывает один PHP request и полагается на PHP-FPM, web server или framework в вопросах worker limits и request deadlines.

Согласуйте между собой:

- ёмкость web server и PHP-FPM workers;
- пулы database, queue и third-party connections;
- webhook request/body limits;
- `RateLimitConfig` для исходящих запросов MAX;
- длительность handler относительно deadline webhook-доставки MAX.

Переносите медленную или нестабильную domain work в идемпотентную очередь приложения. Webhook handler должен проверить request, один раз сохранить/enqueue работу и быстро ответить.

## Повторные запросы и идемпотентность

- GET, PUT, PATCH и DELETE повторяют transport, 5xx и 429 failures по `RetryPolicy`.
- POST повторяется только для HTTP 429 и attachment-not-ready при отправке сообщения.
- Числовой `Retry-After` имеет приоритет, но ограничивается настроенным maximum delay.
- Resumable upload повторяет только активный chunk.
- Webhook 5xx может вызвать redelivery, поэтому application side effects должны быть идемпотентными.

Не включайте широкие reverse-proxy retries для POST без idempotency contract.

## TLS и credentials

- Не отключайте TLS peer/host verification.
- Храните Bot API, webhook, proxy и Digital ID credentials отдельно.
- Никогда не передавайте bot token в query string или browser code.
- Разрешайте custom plaintext endpoints только для loopback mocks.
- Не логируйте signed upload URL, raw Mini App data, phone или Digital ID payloads.

## Наблюдаемость

Рекомендуемые метрики:

- webhook requests по status и outcome;
- handler duration и PHP worker saturation;
- Bot API requests по method, path template, status и retry attempt;
- длительность ожидания rate limiter;
- upload bytes, duration, chunk retries, cancellation и failures;
- количество unknown updates;
- handler failures по стабильной категории, а не full payload.

Не используйте token, secret, upload URL, phone, init data, QR/NFC payload или raw identity response как metric label. Высококардинальные message, chat и user IDs также не должны быть labels.

Перед развёртыванием прочитайте [Security](../../SECURITY.md) и [матрицу поддержки API](../../API_SUPPORT.md).
