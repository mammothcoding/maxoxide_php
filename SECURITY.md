# Security

## English

### Reporting

Do not open a public issue containing bot tokens, Digital ID or proxy credentials, webhook secrets, Mini App init data, phone numbers, QR/NFC payloads, signed upload URLs, or raw personal data. Contact the repository maintainer privately through the security channel configured on GitHub. Revoke exposed credentials before waiting for a code fix.

### Credential handling

- Load Bot API, webhook, Digital ID, and proxy secrets from a secret manager or protected environment.
- Keep credential classes separate and rotate them independently.
- Never pass a bot token in a query string; maxoxide-php uses the `Authorization` header.
- Avoid calling `Bot::token()` outside trusted server-side code.
- Keep proxy credentials outside proxy URLs by using `ProxyConfig::withBasicAuth()`.
- Redact request/response bodies and signed upload URLs in web-server, reverse-proxy, and APM logs.
- Do not pass credentials as command-line arguments or commit them in example scripts.

### TLS and endpoints

- Never disable certificate verification.
- The managed client merges system trust with the packaged Russian Trusted Root CA and an optional application CA without runtime downloads.
- Bot and Digital ID custom endpoints require HTTPS except for loopback mock servers.
- Signed upload URLs use the same TLS/proxy policy but never receive the Bot API Authorization header.
- Terminate public webhooks with a trusted, non-self-signed certificate on HTTPS port 443.

### Webhooks

- Configure a high-entropy subscription secret and pass the same value to `WebhookReceiver`.
- Preserve but never log `X-Max-Bot-Api-Secret`.
- Keep body size, web-server workers, request timeout, and downstream resources bounded.
- Treat 5xx redelivery as normal and make side effects idempotent.
- Do not return detailed handler errors to the public caller.

### Mini Apps and identity

- Validate original init data only on a trusted backend.
- Bind the validated user ID to a server session and enforce your own replay policy.
- Never ship the bot token to browser code.
- Verify `requestContact()` before using a phone number and apply a separate freshness policy.
- Treat Digital ID schemas and responses as sensitive partner data; persist only the minimum legally required data.

## Русский

### Сообщение об уязвимости

Не создавайте public issue с bot token, Digital ID или proxy credentials, webhook secret, Mini App init data, phone, QR/NFC payload, signed upload URL или raw personal data. Свяжитесь с maintainer приватно через настроенный в GitHub security channel. При утечке сначала отзовите credentials, не дожидаясь исправления кода.

### Работа с credentials

- Загружайте Bot API, webhook, Digital ID и proxy secrets из secret manager или защищённого environment.
- Разделяйте классы credentials и ротируйте их независимо.
- Никогда не передавайте bot token в query string; maxoxide-php использует заголовок `Authorization`.
- Не вызывайте `Bot::token()` вне trusted server-side кода.
- Не помещайте proxy credentials в URL; используйте `ProxyConfig::withBasicAuth()`.
- Удаляйте request/response bodies и signed upload URLs из logs web server, reverse proxy и APM.
- Не передавайте credentials через command-line arguments и не коммитьте их в example scripts.

### TLS и endpoints

- Никогда не отключайте certificate verification.
- Managed client объединяет system trust со встроенным Russian Trusted Root CA и optional CA приложения без runtime downloads.
- Custom endpoints Bot/Digital ID требуют HTTPS, кроме loopback mock servers.
- Signed upload URLs используют ту же TLS/proxy policy, но никогда не получают Authorization header Bot API.
- Public webhook должен завершать TLS доверенным, не self-signed сертификатом на HTTPS port 443.

### Webhook

- Настройте случайный subscription secret с высокой энтропией и передайте то же значение в `WebhookReceiver`.
- Сохраняйте, но никогда не логируйте `X-Max-Bot-Api-Secret`.
- Ограничивайте body size, web-server workers, request timeout и downstream resources.
- Считайте 5xx redelivery нормой и делайте side effects идемпотентными.
- Не возвращайте подробности handler error публичному caller.

### Mini Apps и identity

- Проверяйте исходную init data только на trusted backend.
- Привязывайте validated user ID к server session и применяйте собственную replay policy.
- Никогда не передавайте bot token в browser code.
- Проверяйте `requestContact()` до использования phone и применяйте отдельную freshness policy.
- Считайте Digital ID schemas/responses чувствительными partner data и храните только юридически необходимый минимум.
