# Use a Bot client with a local mock

Bind the mock server to loopback, override `baseUrl()`, and disable local limiting and retries only when deterministic timing is required:

```php
use Maxoxide\Bot;
use Maxoxide\RateLimitConfig;
use Maxoxide\RetryPolicy;

$bot = Bot::builder('test-token')
    ->baseUrl('http://127.0.0.1:8080/max/')
    ->rateLimits(RateLimitConfig::disabled())
    ->retryPolicy(RetryPolicy::disabled())
    ->build();
```

Your mock can inspect the HTTP method, relative path, query, JSON body, Authorization header, and response decoding. Plain HTTP is accepted only for `localhost`, `127.0.0.1`, and `::1`; use HTTPS for every non-loopback endpoint.
