# maxoxide-php guides

These guides complement the public PHP API. Every English guide has an equivalent Russian version under [`docs/ru`](../ru/README.md).

1. [Getting started](getting-started.md): installation, IDs, first bot, updates, and errors.
2. [Client configuration](client-configuration.md): TLS, timeouts, proxy, retries, rate limits, custom endpoint, and raw requests.
3. [Messages and media](messages-and-media.md): formatting, replies, keyboards, attachments, and uploads.
4. [Dispatcher](dispatcher.md): exact commands, filters, middleware, state, scheduled work, and shutdown.
5. [Webhooks](webhooks.md): plain-PHP receiver, subscription, status policy, security, and deployment.
6. [Mini Apps](mini-apps.md): init data and `requestContact()` validation.
7. [Digital ID](digital-id.md): experimental partner integration, separate credentials, and private onboarding schemas.
8. [Live API validation](live-api-test.md): run `live_api_test.php` safely with your own test bot and credentials.
9. [Production](production.md): transport, capacity, retries, idempotency, and observability.
10. [Recipes](recipes/README.md): focused copyable patterns.

Additional reference documents:

- [API support matrix](../../API_SUPPORT.md)
- [v2 to v3 migration](../../MIGRATION.md)
- [Security policy and deployment guidance](../../SECURITY.md)
- [Changelog](../../CHANGELOG.md)

Runnable examples are under [`examples`](../../examples). Install dependencies first, then run an example with `php examples/<name>.php` and the environment variables documented in that file.
