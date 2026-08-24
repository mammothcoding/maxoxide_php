# Digital ID (experimental)

> **Status: experimental partner integration.** The client has not been verified against the live Digital ID service. Before production use, confirm the endpoint, authorization format, request model, and response model against the current onboarding documentation issued to your organization by MAX.

MAX Digital ID is a separate partner product for eligible Russian legal entities and individual entrepreneurs. It is not authenticated with a bot token and is not part of the Bot API domain.

## Credentials and endpoint

The production age-verification endpoint is:

```text
https://ext-api2.max.ru/v2/business/pos/age-verification
```

Create `DigitalIdClient` with the separate partner token issued during onboarding:

```php
use Maxoxide\DigitalIdClient;

$client = new DigitalIdClient($digitalIdToken);
```

Do not pass `Bot::token()`, reuse a bot-secret variable, or share code that automatically inserts Bot API authorization. Store and rotate Digital ID credentials independently.

## Partner-owned schemas

The public MAX product page does not publish the POS request/response body schema. MAX supplies it in the partner integration instructions after service activation, so maxoxide-php does not invent a request class that could serialize incorrect legal or identity data.

Use caller-owned arrays or objects that follow your current onboarding schema:

```php
$response = $client->verifyAge([
    // Fields from your current private MAX partner specification.
]);
```

`verifyAgeRaw()` is an alias intended for controlled schema discovery and migrations. In production, validate your request before calling the client and map the decoded response into strict application-owned models so missing or renamed fields fail visibly.

## Network policy

The client keeps TLS verification enabled, uses the same deterministic trust bundle as Bot API calls, and defaults to a 30-second request timeout and 10-second connect timeout. Its network settings are independent:

```php
$client = (new DigitalIdClient($digitalIdToken))
    ->timeout(10)
    ->connectTimeout(5)
    ->noProxy();
```

`proxy()`, `additionalCaFile()`, and allowlisted `curlOptions()` are also available. Endpoint override requires HTTPS except for loopback hosts, which permits local mocks without allowing arbitrary plaintext production endpoints.

## Error handling

Non-success responses throw `ApiException`, with HTTP status, optional MAX machine code, human message, numeric `Retry-After` when present, and raw diagnostics bounded to 4096 Unicode characters or non-UTF-8 bytes. Invalid success JSON throws `InvalidResponseException`; cURL failures throw `TransportException`.

Do not log request bodies or raw responses. Identity verification may involve personal data even when the API returns an error.

## Production readiness

The generic transport does not establish compatibility with the private production contract. A real integration requires partner credentials, the current private schema, consent, and controlled POS data.

Before enabling a production check:

- obtain the latest integration schema directly from MAX;
- validate strict required fields and documented enums in application code;
- define timeout and fail-closed behavior with the business owner;
- avoid persisting QR/NFC payloads or raw identity responses unless legally required;
- redact credentials and personal data from web-server, proxy, APM, and exception reports;
- rotate the Digital ID token according to the partner procedure.

See [`examples/digital_id.php`](../../examples/digital_id.php) for the experimental runnable skeleton.
