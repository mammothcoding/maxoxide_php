# Dispatcher

`Dispatcher` работает синхронно. Типизированные updates проверяются в порядке регистрации, выполняется первый подходящий handler. Raw handlers запускаются до typed parsing и подходят для контролируемой диагностики или недавно добавленных событий.

## Фильтры

Используйте готовые handlers или составляйте значения `Filter`:

```php
use Maxoxide\Context;
use Maxoxide\Filter;

$dispatcher->onCommand('/start', $startHandler);
$dispatcher->onUpdate(
    Filter::message()->andFilter(Filter::chat($chatId))->andFilter(Filter::hasMedia()),
    static function (Context $context): void {
        // Обработка медиа из одного чата.
    }
);
```

Встроенные фильтры покрывают messages, edits, callbacks и точный callback payload, lifecycle бота/пользователя/диалога, constructed-message events, exact/contains/PCRE text, chat/sender IDs, attachment kinds, unknown updates, AND, OR, NOT и custom predicates.

Некорректный regex бросает `ValidationException` во время регистрации.

## Точные команды

Parser сравнивает только первый whitespace-delimited token. Настройка `/status` принимает `/status`, `/status verbose` и `/status@bot verbose`, но отклоняет `/status_all`. Если настроенная команда содержит `@`, mention должен совпасть полностью.

```php
$dispatcher->onCommand('/say', static function (Context $context): void {
    $text = $context->commandArguments() ?? 'Текст не передан';
    // Используйте $text.
});
```

## Object state

State хранится по точному имени concrete class:

```php
final class AppState
{
    public string $environment = 'production';
}

$dispatcher->withState(new AppState());
$dispatcher->onMessage(static function (Context $context): void {
    $state = $context->state(AppState::class);
    if ($state instanceof AppState) {
        // Используйте $state.
    }
});
```

Регистрируйте не более одного объекта каждого concrete class. Если нужны два ресурса одного класса, оберните их в разные классы приложения.

## Middleware

Middleware выполняется в порядке регистрации и получает цепочку `Next`:

```php
use Maxoxide\Next;

$dispatcher->middleware(static function (Context $context, Next $next): void {
    $started = microtime(true);
    $next->run($context);
    error_log('handler_seconds=' . (microtime(true) - $started));
});
```

Не вызывайте `Next::run()`, если middleware намеренно отклоняет update. Middleware может проверять авторизацию, добавлять tracing context или выполнять post-processing вокруг handler.

## Выполнение и ошибки

Polling, raw handlers, middleware, typed handlers и scheduled tasks выполняются последовательно в одном PHP-процессе. Медленный handler задерживает следующие updates и tasks. Масштабируйте webhook workers или переносите медленную работу в собственную очередь, не рассчитывая на внутреннюю concurrency.

`dispatch()` и `dispatchRaw()` пробрасывают handler exceptions. Благодаря этому webhook может ответить 500 и запросить повторную доставку. При long polling метод `onError()` получает ошибки handlers, tasks и polling:

```php
$dispatcher->onError(static function (Throwable $error): void {
    error_log('Ошибка dispatcher: ' . $error->getMessage());
});
```

## Startup, tasks и остановка

`onStart()` выполняется до начала polling. `task($intervalSeconds, $handler)` запускает периодическую синхронную работу между polling cycles. Долгие handlers и long poll requests могут задержать scheduled task.

`shutdownHandle()` возвращает общий `DispatcherShutdown`. Вызовите `shutdown()` из signal/shutdown integration приложения. Loop остановится после завершения текущего синхронного request или handler; активный cURL request не прерывается.

Фильтры, raw updates, middleware, state, startup, scheduled work и error handling показаны в [`examples/dispatcher_filters_bot.php`](../../examples/dispatcher_filters_bot.php).
