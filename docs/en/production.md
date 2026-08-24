# Production

## Transport choice

Use HTTPS webhook delivery in production. MAX describes long polling as unsuitable for production because of rate and retention constraints. Keep long polling for local development, dedicated test bots, and recovery diagnostics.

Webhook handlers may receive retries and duplicate delivery. Check a stable message ID, callback ID, session ID, or domain idempotency key before committing side effects.

## Capacity

The PHP dispatcher is synchronous and handles one update at a time. `WebhookReceiver` handles one PHP request and relies on PHP-FPM, the web server, or your framework for worker limits and request deadlines.

Align these limits:

- web-server and PHP-FPM worker capacity;
- database, queue, and third-party connection pools;
- webhook request and body limits;
- `RateLimitConfig` for outgoing MAX requests;
- handler duration relative to MAX's webhook response deadline.

Move slow or failure-prone domain work to an idempotent application queue. A webhook handler should validate, persist/enqueue once, and respond promptly.

## Retry and idempotency

- GET, PUT, PATCH, and DELETE retry transport, 5xx, and 429 failures according to `RetryPolicy`.
- POST retries only HTTP 429 and attachment-not-ready message sends.
- Numeric `Retry-After` takes precedence but is capped by the configured maximum delay.
- Resumable uploads retry only the active chunk.
- Webhook 5xx can cause redelivery, so application side effects must be idempotent.

Do not add broad reverse-proxy retries for POST without an idempotency contract.

## TLS and credentials

- Keep TLS peer and host verification enabled.
- Store Bot API, webhook, proxy, and Digital ID credentials separately.
- Never put a bot token in a query string or browser code.
- Permit custom plaintext endpoints only for loopback mocks.
- Do not log signed upload URLs, raw Mini App data, phone numbers, or Digital ID payloads.

## Observability

Recommended metrics:

- webhook requests by status and outcome;
- handler duration and PHP worker saturation;
- Bot API requests by method, path template, status, and retry attempt;
- rate-limiter wait duration;
- upload bytes, duration, chunk retries, cancellation, and failures;
- unknown update counts;
- handler failures by stable category, not full payload.

Never use token, secret, upload URL, phone, init data, QR/NFC payload, or raw identity response as a metric label. High-cardinality message, chat, and user IDs should not be labels either.

Review [Security](../../SECURITY.md) and the [API support matrix](../../API_SUPPORT.md) before deployment.
