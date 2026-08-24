# Mount a webhook in an existing application

Create one `Dispatcher`, let the existing framework read the raw request, and call `WebhookReceiver::process()`:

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

// Return an empty response with $status through your framework.
```

Pass the unmodified body and the value of `X-Max-Bot-Api-Secret`. Keep application middleware from consuming, replacing, or logging them before validation. A returned 500 indicates handler failure and may cause MAX to redeliver the update.
