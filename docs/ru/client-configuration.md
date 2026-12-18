# Настройка клиента

## Безопасные настройки по умолчанию

`new Bot($token)` и `Bot::fromEnv()` создают управляемый клиент на ext-cURL со следующими настройками:

- обычная проверка сертификатов вместе со встроенным Russian Trusted Root CA;
- таймаут Bot API 30 секунд и connect timeout 10 секунд;
- отдельный таймаут 30 минут для каждого upload request или chunk;
- скользящий глобальный лимит 30 запросов в секунду;
- скользящий лимит 2 операции с сообщениями в секунду для каждого получателя/ресурса и класса операции;
- три попытки для временных ошибок с экспоненциальной задержкой от 1 до 30 секунд;
- поддержка числового `Retry-After` для HTTP 429.

Чтобы не создавать дубликаты, клиент повторяет `POST` только после HTTP `429`, ошибки `attachment.not.ready` при отправке сообщения или сбоя соединения либо HTTP `5xx` от `POST /uploads`. Запрос подписанного адреса загрузки не создаёт пользовательский ресурс. `GET`, `PUT`, `PATCH` и `DELETE` могут повторяться после сбоя соединения или HTTP `5xx`.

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

Таймауты должны быть положительными, а retry policy должна разрешать хотя бы одну попытку. `RateLimitConfig::disabled()` предназначен для детерминированных loopback mocks или gateway с эквивалентными лимитами, а не для обхода production-лимитов MAX.

## Идентификация клиента

Запросы к Bot API передают `X-Max-Client-Name: maxoxide-php`, `X-Max-Client-Version` с версией SDK и `X-Max-Client-Runtime: php/<семейство-ОС>-<архитектура>`. Чтобы заменить значения, вызовите `clientTelemetry($name, $version, $runtime)` при настройке клиента. Допустимы непустые строки из печатных ASCII-символов. `disableClientTelemetry()` отключает эти заголовки. На подписанные URL загрузки и в запросы Digital ID они не отправляются.

## TLS

Никогда не отключайте проверку сертификатов. SDK детерминированно собирает временный CA bundle из доступного системного bundle, встроенного Russian Trusted Root CA и optional PEM приложения. Сертификаты не скачиваются во время работы.

```php
$bot = Bot::builder($token)
    ->additionalCaFile('/etc/company/ca.pem')
    ->build();
```

Дополнительный файл должен быть читаемым и содержать PEM-сертификаты. Для подписанных upload URL применяется та же TLS policy, но заголовок Authorization Bot API никогда не отправляется на эти адреса.

## Proxy

libcurl может использовать `HTTP_PROXY`, `HTTPS_PROXY`, `ALL_PROXY` и `NO_PROXY` из окружения процесса. Явно отключите proxy для этого клиента, если другая интеграция на сервере требует глобальный proxy, через который MAX недоступен:

```php
$bot = Bot::builder($token)->noProxy()->build();
```

HTTP, HTTPS или SOCKS proxy настраивается без credentials в URL:

```php
use Maxoxide\ProxyConfig;

$proxy = ProxyConfig::fromUrl('http://proxy.internal:3128')
    ->withBasicAuth($proxyUser, $proxyPassword)
    ->withNoProxyHosts(['localhost', '127.0.0.1']);

$bot = Bot::builder($token)->proxy($proxy)->build();
```

Proxy применяется к Bot API и upload-запросам этого экземпляра `Bot`. Не выводите proxy objects и URL с эксплуатационными данными.

## Дополнительные настройки cURL

`curlOptions()` принимает ограниченный allowlist, в том числе TCP keepalive, IP resolution, interface, low-speed policy, compression, user agent и client certificates:

```php
$bot = Bot::builder($token)
    ->curlOptions([
        CURLOPT_TCP_KEEPALIVE => 1,
        CURLOPT_USERAGENT => 'my-max-bot/1.0',
    ])
    ->build();
```

Нельзя переопределить URL, HTTP method, body, headers, TLS verification, proxy, callbacks, redirects и другие параметры, которыми управляет библиотека. Используйте отдельный builder-метод, если он предусмотрен.

## Свой base URL

`baseUrl()` поддерживает loopback mocks и контролируемые gateways. HTTPS обязателен, кроме `localhost`, `127.0.0.1` и `::1`. Credentials, query string и fragment запрещены.

```php
$bot = Bot::builder('test-token')
    ->baseUrl('http://127.0.0.1:8080/max/')
    ->rateLimits(RateLimitConfig::disabled())
    ->retryPolicy(RetryPolicy::disabled())
    ->build();
```

## Низкоуровневый вызов API

Предпочитайте типизированные методы. `execute()` предназначен для нового или приватного relative endpoint и продолжает применять авторизацию, rate limits, retries, проверку path и структурированные ошибки:

```php
$value = $bot->execute('GET', '/me');
```

Path должен быть относительным и не содержать query или fragment. Query-параметры передаются третьим аргументом. Подписанные upload URL намеренно обрабатываются upload-методами вне этого авторизованного pipeline.

## Секреты и диагностика

SDK не пишет HTTP debug logs. Handlers, web server, reverse proxy и APM приложения всё равно должны скрывать токены, request/response bodies, подписанные upload URL, proxy credentials, webhook secrets, Mini App data и Digital ID payloads.

Пример конфигурации через окружение: [`examples/client_configuration.php`](../../examples/client_configuration.php).
