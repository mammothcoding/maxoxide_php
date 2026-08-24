# Использовать Bot client с локальным mock

Привяжите mock server к loopback, переопределите `baseUrl()` и отключите локальные limits/retries только когда нужна детерминированная длительность:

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

Mock может проверять HTTP method, relative path, query, JSON body, Authorization header и decoding ответа. Plain HTTP разрешён только для `localhost`, `127.0.0.1` и `::1`; для любого non-loopback endpoint используйте HTTPS.
