# Подключить webhook к существующему приложению

Создайте один `Dispatcher`, прочитайте raw request средствами framework и вызовите `WebhookReceiver::process()`:

```php
use Maxoxide\WebhookReceiver;

$status = WebhookReceiver::process(
    $dispatcher,
    $requestMethod,
    $requestSecret,
    $rawBody,
    $expectedSecret,
    256 * 1024
);

// Верните пустой response со статусом $status средствами framework.
```

Передавайте неизменённый body и значение `X-Max-Bot-Api-Secret`. Application middleware не должно читать с удалением, заменять или логировать их до валидации. Status 500 означает ошибку handler и может вызвать повторную доставку update со стороны MAX.
