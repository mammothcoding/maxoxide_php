# Dispatcher

`Dispatcher` is synchronous. It routes typed updates in registration order and runs the first matching typed handler. Raw handlers run before typed parsing and are useful for controlled diagnostics or newly introduced events.

## Filters

Register convenience handlers or compose `Filter` values:

```php
use Maxoxide\Context;
use Maxoxide\Filter;

$dispatcher->onCommand('/start', $startHandler);
$dispatcher->onUpdate(
    Filter::message()->andFilter(Filter::chat($chatId))->andFilter(Filter::hasMedia()),
    static function (Context $context): void {
        // Handle media from one chat.
    }
);
```

Built-ins cover messages, edits, callbacks and exact callback payloads, bot/user/dialog lifecycle events, constructed-message events, exact/contains/PCRE text, chat/sender IDs, attachment kinds, unknown updates, AND, OR, NOT, and custom predicates.

Invalid regex patterns throw `ValidationException` during registration.

## Exact commands

The parser compares only the first whitespace-delimited token. A configured `/status` accepts `/status`, `/status verbose`, and `/status@bot verbose`, but rejects `/status_all`. If the configured command contains `@`, the complete mention must match.

```php
$dispatcher->onCommand('/say', static function (Context $context): void {
    $text = $context->commandArguments() ?? 'Nothing supplied';
    // Use $text.
});
```

## Object state

State is keyed by exact concrete class name:

```php
final class AppState
{
    public string $environment = 'production';
}

$dispatcher->withState(new AppState());
$dispatcher->onMessage(static function (Context $context): void {
    $state = $context->state(AppState::class);
    if ($state instanceof AppState) {
        // Use $state.
    }
});
```

Register at most one object of each concrete class. Wrap same-class resources in distinct application classes when both are needed.

## Middleware

Middleware runs in registration order and receives a `Next` chain:

```php
use Maxoxide\Next;

$dispatcher->middleware(static function (Context $context, Next $next): void {
    $started = microtime(true);
    $next->run($context);
    error_log('handler_seconds=' . (microtime(true) - $started));
});
```

Do not call `Next::run()` when middleware intentionally rejects an update. Middleware may enforce authorization, attach tracing context, or run post-processing around the handler.

## Execution and errors

Polling, raw handlers, middleware, typed handlers, and scheduled tasks run sequentially in one PHP process. A slow handler delays later updates and tasks. Scale webhook workers or move slow work to your own queue instead of assuming internal concurrency.

`dispatch()` and `dispatchRaw()` propagate handler exceptions. This lets webhook delivery return 500 and request a platform retry. During long polling, `onError()` receives handler, task, and polling failures:

```php
$dispatcher->onError(static function (Throwable $error): void {
    error_log('Dispatcher failure: ' . $error->getMessage());
});
```

## Startup, tasks, and shutdown

`onStart()` runs before polling begins. `task($intervalSeconds, $handler)` runs periodic synchronous work between polling cycles. Long handlers and long poll requests can delay a scheduled task.

`shutdownHandle()` returns a shared `DispatcherShutdown`. Call `shutdown()` from your application's signal or shutdown integration. The loop stops after the current synchronous request or handler returns; it does not abort in-flight cURL work.

See [`examples/dispatcher_filters_bot.php`](../../examples/dispatcher_filters_bot.php) for filters, raw updates, middleware, state, startup, scheduled work, and error handling.
