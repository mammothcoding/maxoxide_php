# Цифровой ID (экспериментально)

> **Статус: экспериментальная партнёрская интеграция.** Клиент не проверен на реальном сервисе Цифрового ID. Перед production подтвердите endpoint, формат авторизации, request model и response model по актуальной onboarding-документации, выданной вашей организации MAX.

MAX Цифровой ID является отдельным партнёрским продуктом для подходящих российских юридических лиц и индивидуальных предпринимателей. Он не использует bot token и не относится к домену Bot API.

## Credentials и endpoint

Production endpoint проверки возраста:

```text
https://ext-api2.max.ru/v2/business/pos/age-verification
```

Создайте `DigitalIdClient` с отдельным partner token, выданным при onboarding:

```php
use Maxoxide\DigitalIdClient;

$client = new DigitalIdClient($digitalIdToken);
```

Не передавайте `Bot::token()`, не используйте переменную bot secret повторно и не делите код, автоматически добавляющий авторизацию Bot API. Храните и ротируйте Digital ID credentials независимо.

## Схемы партнёра

Публичная продуктовая страница MAX не публикует POS request/response schema. MAX выдаёт её в инструкциях после активации сервиса, поэтому maxoxide-php не придумывает request class, который мог бы неверно сериализовать юридические или identity data.

Используйте caller-owned arrays или objects по актуальной onboarding schema:

```php
$response = $client->verifyAge([
    // Поля из вашей актуальной приватной спецификации MAX.
]);
```

`verifyAgeRaw()` является alias для контролируемого исследования схемы и миграций. В production валидируйте request перед вызовом клиента и преобразуйте decoded response в строгие модели приложения, чтобы отсутствующие или переименованные поля приводили к явной ошибке.

## Сетевая policy

Клиент сохраняет TLS verification, использует тот же детерминированный trust bundle, что и Bot API, и по умолчанию имеет request timeout 30 секунд и connect timeout 10 секунд. Его сетевые настройки независимы:

```php
$client = (new DigitalIdClient($digitalIdToken))
    ->timeout(10)
    ->connectTimeout(5)
    ->noProxy();
```

Также доступны `proxy()`, `additionalCaFile()` и allowlisted `curlOptions()`. Endpoint override требует HTTPS, кроме loopback hosts, что позволяет использовать локальные mocks и не разрешает произвольные plaintext production endpoints.

## Обработка ошибок

Неуспешные ответы бросают `ApiException` с HTTP status, optional MAX machine code, сообщением, числовым `Retry-After` при наличии и raw diagnostics не более 4096 Unicode-символов или non-UTF-8 байтов. Невалидный success JSON бросает `InvalidResponseException`, cURL failures бросают `TransportException`.

Не логируйте request bodies и raw responses. Проверка личности может включать personal data даже в ответе с ошибкой.

## Готовность к production

Наличие общего transport не доказывает совместимость с приватным production contract. Реальная интеграция требует partner credentials, актуальную приватную schema, consent и контролируемые POS data.

Перед включением production-проверки:

- получите последнюю integration schema напрямую у MAX;
- валидируйте строгие required fields и документированные enums в приложении;
- согласуйте timeout и fail-closed behavior с владельцем бизнес-процесса;
- не сохраняйте QR/NFC payloads и raw identity responses без юридической необходимости;
- удаляйте credentials и personal data из web-server, proxy, APM и exception reports;
- ротируйте Digital ID token по процедуре партнёра.

Экспериментальный запускаемый skeleton: [`examples/digital_id.php`](../../examples/digital_id.php).
