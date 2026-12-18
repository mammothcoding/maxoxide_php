# Client configuration

## Secure defaults

`new Bot($token)` and `Bot::fromEnv()` create a managed ext-cURL client with:

- normal certificate verification plus the packaged Russian Trusted Root CA;
- a 30-second Bot API timeout and 10-second connect timeout;
- a separate 30-minute timeout for each upload request or chunk;
- a rolling global limit of 30 requests per second;
- a rolling limit of 2 message operations per second for each recipient/resource and operation class;
- three attempts for retryable failures, with exponential delay from 1 to 30 seconds;
- numeric `Retry-After` support on HTTP 429.

To avoid duplicates, POST requests are retried only for HTTP `429`, an `attachment.not.ready` error when sending a message, or transport and `5xx` failures from `POST /uploads`. Requesting a signed upload URL creates no user-visible resource. GET, PUT, PATCH, and DELETE may be retried after transport or `5xx` failures.

## Builder

```php
use Maxoxide\Bot;
use Maxoxide\RateLimitConfig;
use Maxoxide\RetryPolicy;

$bot = Bot::builder($token)
    ->requestTimeout(20)
    ->connectTimeout(5)
    ->uploadTimeout(20 * 60)
    ->rateLimits(new RateLimitConfig(30, 2))
    ->retryPolicy(new RetryPolicy(4, 500, 20000))
    ->build();
```

Timeouts must be positive, and retry policy must allow at least one attempt. `RateLimitConfig::disabled()` is intended for deterministic loopback mocks or a gateway that enforces equivalent limits, not for bypassing MAX production limits.

## Client identification

Bot API requests send `X-Max-Client-Name: maxoxide-php`, `X-Max-Client-Version` with the SDK version, and `X-Max-Client-Runtime: php/<os-family>-<architecture>`. Use `clientTelemetry($name, $version, $runtime)` on the builder to override them or `disableClientTelemetry()` to omit them. Values must be non-empty printable ASCII strings. Neither signed uploads nor Digital ID requests receive these headers.

## TLS

Never disable certificate verification. The SDK builds a deterministic temporary CA bundle from the readable system bundle, the packaged Russian Trusted Root CA, and an optional caller-provided PEM. It does not download certificates at runtime.

```php
$bot = Bot::builder($token)
    ->additionalCaFile('/etc/company/ca.pem')
    ->build();
```

The additional file must be readable and contain PEM certificates. The same TLS policy is used for signed upload URLs, but the Bot API Authorization header is never sent to those URLs.

## Proxy

libcurl may use `HTTP_PROXY`, `HTTPS_PROXY`, `ALL_PROXY`, and `NO_PROXY` from the process environment. Explicitly disable proxies for this client when another integration on the same server requires a global proxy that cannot reach MAX:

```php
$bot = Bot::builder($token)->noProxy()->build();
```

Configure an explicit HTTP, HTTPS, or SOCKS proxy without embedding credentials in its URL:

```php
use Maxoxide\ProxyConfig;

$proxy = ProxyConfig::fromUrl('http://proxy.internal:3128')
    ->withBasicAuth($proxyUser, $proxyPassword)
    ->withNoProxyHosts(['localhost', '127.0.0.1']);

$bot = Bot::builder($token)->proxy($proxy)->build();
```

Proxy settings apply to Bot API and upload requests made by this `Bot`. Do not print proxy objects or URLs containing operational details.

## Advanced cURL options

`curlOptions()` accepts a restricted allowlist for settings such as TCP keepalive, IP resolution, interface, low-speed policy, compression, user agent, and client certificates:

```php
$bot = Bot::builder($token)
    ->curlOptions([
        CURLOPT_TCP_KEEPALIVE => 1,
        CURLOPT_USERAGENT => 'my-max-bot/1.0',
    ])
    ->build();
```

Library-owned URL, method, body, headers, TLS verification, proxy, callback, and redirect options cannot be overridden. Use the dedicated builder methods when one is available.

## Custom base URL

`baseUrl()` supports loopback mocks and controlled gateways. HTTPS is mandatory except for `localhost`, `127.0.0.1`, and `::1`. Credentials, query strings, and fragments are rejected.

```php
$bot = Bot::builder('test-token')
    ->baseUrl('http://127.0.0.1:8080/max/')
    ->rateLimits(RateLimitConfig::disabled())
    ->retryPolicy(RetryPolicy::disabled())
    ->build();
```

## Raw API escape hatch

Use typed methods when available. `execute()` is for a newly introduced or private relative endpoint and still applies authorization, rate limiting, retries, path validation, and structured errors:

```php
$value = $bot->execute('GET', '/me');
```

The path must be relative and must not contain a query or fragment. Pass query parameters through the third argument. Signed upload URLs are intentionally handled by upload methods instead of this authenticated pipeline.

## Secrets and diagnostics

The SDK does not emit HTTP debug logs. Your handlers, web server, reverse proxy, and APM must still redact tokens, request/response bodies, signed upload URLs, proxy credentials, webhook secrets, Mini App data, and Digital ID payloads.

See [`examples/client_configuration.php`](../../examples/client_configuration.php) for an environment-driven configuration skeleton.
