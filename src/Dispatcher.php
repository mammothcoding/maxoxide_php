<?php

declare(strict_types=1);

namespace Maxoxide;

use Closure;
use Throwable;

/**
 * Context passed to every typed update handler.
 */
class Context
{
    public Bot $bot;
    public Update $update;
    /** @var array<string, object> */
    private array $state;

    /** @param array<string, object> $state */
    public function __construct(Bot $bot, Update $update, array $state = [])
    {
        $this->bot = $bot;
        $this->update = $update;
        $this->state = $state;
    }

    /** Return application state registered for an exact concrete class. */
    public function state(string $className): ?object
    {
        return $this->state[$className] ?? null;
    }

    /** Return trimmed text following the first command token. */
    public function commandArguments(): ?string
    {
        $message = Filter::messageFrom($this->update);
        $text = $message !== null ? $message->text() : null;
        $arguments = null;
        if ($text !== null) {
            $parts = preg_split('/\s+/u', trim($text), 2);
            if (is_array($parts) && isset($parts[1]) && $parts[1] !== '') {
                $arguments = trim($parts[1]);
                if ($arguments === '') {
                    $arguments = null;
                }
            }
        }

        return $arguments;
    }
}

/** Context passed to handlers registered with Dispatcher::onStart(). */
class StartContext
{
    public Bot $bot;

    public function __construct(Bot $bot)
    {
        $this->bot = $bot;
    }
}

/** Context passed to periodic task handlers. */
class ScheduledTaskContext
{
    public Bot $bot;

    public function __construct(Bot $bot)
    {
        $this->bot = $bot;
    }
}

/** Context passed to raw update handlers. */
class RawUpdateContext
{
    public Bot $bot;
    /** @var array<string, mixed> */
    public array $raw;

    /** @param array<string, mixed> $raw */
    public function __construct(Bot $bot, array $raw)
    {
        $this->bot = $bot;
        $this->raw = $raw;
    }
}

/** Remaining middleware chain passed to a dispatcher middleware callback. */
class Next
{
    /** @var Closure[] */
    private array $middlewares;
    private Closure $handler;
    private int $index;

    /** @internal Create one cursor into a middleware chain. */
    public function __construct(array $middlewares, Closure $handler, int $index = 0)
    {
        $this->middlewares = $middlewares;
        $this->handler = $handler;
        $this->index = $index;
    }

    /** Continue through the next middleware and eventually invoke the handler. */
    public function run(Context $context): void
    {
        if (isset($this->middlewares[$this->index])) {
            $middleware = $this->middlewares[$this->index];
            $next = new self($this->middlewares, $this->handler, $this->index + 1);
            $middleware($context, $next);
        } else {
            ($this->handler)($context);
        }
    }
}

/** Shared handle that requests a graceful stop of synchronous polling. */
class DispatcherShutdown
{
    private bool $shutdown = false;

    /** Request dispatcher shutdown. */
    public function shutdown(): void
    {
        $this->shutdown = true;
    }

    /** Return whether shutdown has already been requested. */
    public function isShutdown(): bool
    {
        return $this->shutdown;
    }
}

/**
 * Composable update filter used by Dispatcher::onUpdate().
 */
class Filter
{
    /** @var Closure */
    private $matcher;

    private function __construct(callable $matcher)
    {
        $this->matcher = Closure::fromCallable($matcher);
    }

    /** Match any typed update. */
    public static function any(): self
    {
        return new self(static fn(Update $u): bool => true);
    }

    /** Match new message updates. */
    public static function message(): self
    {
        return new self(static fn(Update $u): bool => $u->type === 'message_created');
    }

    /** Match edited message updates. */
    public static function editedMessage(): self
    {
        return new self(static fn(Update $u): bool => $u->type === 'message_edited');
    }

    /** Match callback button updates. */
    public static function callback(): self
    {
        return new self(static fn(Update $u): bool => $u->type === 'message_callback');
    }

    /** Match Mini App message-construction requests. */
    public static function messageConstructionRequest(): self
    {
        return new self(static fn(Update $u): bool => $u->type === 'message_construction_request');
    }

    /** Match completed interactive message-construction updates. */
    public static function messageConstructed(): self
    {
        return new self(static fn(Update $u): bool => $u->type === 'message_constructed');
    }

    /** Match bot_started updates. */
    public static function botStarted(): self
    {
        return new self(static fn(Update $u): bool => $u->type === 'bot_started');
    }

    /** Сопоставить типизированное событие `bot_added`, в том числе без `user`. */
    public static function botAdded(): self
    {
        return self::typedEvent('bot_added');
    }

    /** Match bot_removed updates. */
    public static function botRemoved(): self
    {
        return new self(static fn(Update $u): bool => $u->type === 'bot_removed');
    }

    /** Сопоставить изменение прав администратора бота. */
    public static function botAdminPermissionsChanged(): self
    {
        return self::typedEvent('bot_admin_permissions_changed');
    }

    /** Match bot_stopped updates. */
    public static function botStopped(): self
    {
        return new self(static fn(Update $u): bool => $u->type === 'bot_stopped');
    }

    /** Match message_removed updates. */
    public static function messageRemoved(): self
    {
        return new self(static fn(Update $u): bool => $u->type === 'message_removed');
    }

    /** Сопоставить создание комментария. */
    public static function commentCreated(): self
    {
        return self::typedEvent('comment_created');
    }

    /** Сопоставить изменение комментария. */
    public static function commentEdited(): self
    {
        return self::typedEvent('comment_edited');
    }

    /** Сопоставить удаление комментария. */
    public static function commentRemoved(): self
    {
        return self::typedEvent('comment_removed');
    }

    /** Match message_edited updates that arrived without a message payload. */
    public static function messageEditedMissing(): self
    {
        return new self(static fn(Update $u): bool => $u->type === 'message_edited_missing');
    }

    /** Match chat_title_changed updates. */
    public static function chatTitleChanged(): self
    {
        return new self(static fn(Update $u): bool => $u->type === 'chat_title_changed');
    }

    /** Match user_added updates. */
    public static function userAdded(): self
    {
        return new self(static fn(Update $u): bool => $u->type === 'user_added');
    }

    /** Match user_removed updates. */
    public static function userRemoved(): self
    {
        return new self(static fn(Update $u): bool => $u->type === 'user_removed');
    }

    /** Match dialog_cleared updates. */
    public static function dialogCleared(): self
    {
        return new self(static fn(Update $u): bool => $u->type === 'dialog_cleared');
    }

    /** Match dialog_muted updates. */
    public static function dialogMuted(): self
    {
        return new self(static fn(Update $u): bool => $u->type === 'dialog_muted');
    }

    /** Match dialog_unmuted updates. */
    public static function dialogUnmuted(): self
    {
        return new self(static fn(Update $u): bool => $u->type === 'dialog_unmuted');
    }

    /** Match dialog_removed updates. */
    public static function dialogRemoved(): self
    {
        return new self(static fn(Update $u): bool => $u->type === 'dialog_removed');
    }

    /** Match message_chat_created updates. */
    public static function messageChatCreated(): self
    {
        return new self(static fn(Update $u): bool => $u->type === 'message_chat_created');
    }

    /** Match new messages whose first token equals a command string. */
    public static function command(string $command): self
    {
        return new self(static function (Update $u) use ($command): bool {
            $message = self::messageFromUpdate($u);
            $text = $u->type === 'message_created' && $message !== null ? $message->text() : null;

            return $text !== null && self::commandMatches($text, $command);
        });
    }

    /** Match callback updates whose payload equals the given string. */
    public static function callbackPayload(string $payload): self
    {
        return new self(static function (Update $u) use ($payload): bool {
            return $u->type === 'message_callback'
                && $u->callback !== null
                && $u->callback->payload === $payload;
        });
    }

    /** Match updates carrying a message in a given chat. */
    public static function chat(int $chatId): self
    {
        return new self(static function (Update $u) use ($chatId): bool {
            $message = self::messageFromUpdate($u);

            return $message !== null && $message->chatId() === $chatId;
        });
    }

    /** Match updates carrying a message from a given sender user ID. */
    public static function sender(int $userId): self
    {
        return new self(static function (Update $u) use ($userId): bool {
            $message = self::messageFromUpdate($u);

            return $message !== null && $message->senderUserId() === $userId;
        });
    }

    /** Match updates carrying a message whose text exactly equals the given string. */
    public static function textExact(string $text): self
    {
        return new self(static function (Update $u) use ($text): bool {
            $message = self::messageFromUpdate($u);

            return $message !== null && $message->text() === $text;
        });
    }

    /** Match updates carrying a message whose text contains the given string. */
    public static function textContains(string $text): self
    {
        return new self(static function (Update $u) use ($text): bool {
            $message = self::messageFromUpdate($u);
            $messageText = $message !== null ? $message->text() : null;

            return $messageText !== null && strpos($messageText, $text) !== false;
        });
    }

    /** Match updates carrying a message whose text matches a PCRE pattern. */
    public static function textRegex(string $pattern): self
    {
        $phpPattern = self::normalizeRegexPattern($pattern);
        if (@preg_match($phpPattern, '') === false) {
            throw new ValidationException('pattern', "invalid regular expression: {$pattern}");
        }

        return new self(static function (Update $u) use ($phpPattern): bool {
            $message = self::messageFromUpdate($u);
            $messageText = $message !== null ? $message->text() : null;

            return $messageText !== null && preg_match($phpPattern, $messageText) === 1;
        });
    }

    /** Match updates carrying a message with at least one attachment. */
    public static function hasAttachment(): self
    {
        return new self(static function (Update $u): bool {
            $message = self::messageFromUpdate($u);

            return $message !== null && $message->hasAttachments();
        });
    }

    /** Match updates carrying a message with an attachment of the given kind. */
    public static function hasAttachmentType(string $kind): self
    {
        return new self(static fn(Update $u): bool => self::messageHasAttachmentKind($u, $kind));
    }

    /** Match updates carrying a file attachment. */
    public static function hasFile(): self
    {
        return self::hasAttachmentType(AttachmentKind::FILE);
    }

    /** Match updates carrying an image, video, or audio attachment. */
    public static function hasMedia(): self
    {
        return new self(static function (Update $u): bool {
            return self::messageHasAttachmentKind($u, AttachmentKind::IMAGE)
                || self::messageHasAttachmentKind($u, AttachmentKind::VIDEO)
                || self::messageHasAttachmentKind($u, AttachmentKind::AUDIO);
        });
    }

    /** Match unknown future updates. */
    public static function unknownUpdate(): self
    {
        return new self(static fn(Update $u): bool => $u->raw() !== null);
    }

    /** Build a filter from a custom predicate. */
    public static function custom(callable $predicate): self
    {
        return new self($predicate);
    }

    /** Return a filter that matches when both filters match. */
    public function andFilter(Filter $other): self
    {
        return new self(function (Update $u) use ($other): bool {
            return $this->matches($u) && $other->matches($u);
        });
    }

    /** Return a filter that matches when either filter matches. */
    public function orFilter(Filter $other): self
    {
        return new self(function (Update $u) use ($other): bool {
            return $this->matches($u) || $other->matches($u);
        });
    }

    /** Return a filter that negates this filter. */
    public function negate(): self
    {
        return new self(function (Update $u): bool {
            return !$this->matches($u);
        });
    }

    /** Evaluate this filter against an update. */
    public function matches(Update $update): bool
    {
        return (bool) ($this->matcher)($update);
    }

    /** @internal Return the message carried by an update, if any. */
    public static function messageFrom(Update $update): ?Message
    {
        return self::messageFromUpdate($update);
    }

    /** Исключить некорректные события, сохранённые только как исходные данные. */
    private static function typedEvent(string $type): self
    {
        return new self(static fn(Update $u): bool => $u->type === $type && $u->raw() === null);
    }

    /** Вернуть сообщение события для составных фильтров. */
    private static function messageFromUpdate(Update $update): ?Message
    {
        return in_array($update->type, [
            'message_created', 'message_edited', 'message_callback', 'comment_created', 'comment_edited',
        ], true) ? $update->message : null;
    }

    /** Return true when an update carries an attachment of the given kind. */
    private static function messageHasAttachmentKind(Update $update, string $kind): bool
    {
        $message = self::messageFromUpdate($update);
        $matched = false;
        if ($message !== null) {
            foreach ($message->body->attachments as $attachment) {
                if ($attachment->kind() === $kind) {
                    $matched = true;
                    break;
                }
            }
        }

        return $matched;
    }

    /** Compare the first whitespace-delimited token with one configured command. */
    private static function commandMatches(string $text, string $expected): bool
    {
        $parts = preg_split('/\s+/u', trim($text), 2);
        $token = is_array($parts) && isset($parts[0]) ? $parts[0] : '';
        if ($token === '') {
            $matches = false;
        } elseif (strpos($expected, '@') !== false) {
            $matches = $token === $expected;
        } else {
            $mention = strpos($token, '@');
            $command = $mention === false ? $token : substr($token, 0, $mention);
            $matches = $command === $expected;
        }

        return $matches;
    }

    /** Convert a raw Rust-style regex string to a PHP PCRE pattern when needed. */
    private static function normalizeRegexPattern(string $pattern): string
    {
        $delimited = false;
        $first = substr($pattern, 0, 1);
        if ($first !== '') {
            $pos = strrpos($pattern, $first);
            $delimited = in_array($first, ['/', '#', '~', '%'], true) && $pos !== false && $pos > 0;
        }
        $phpPattern = $delimited ? $pattern : '~' . str_replace('~', '\~', $pattern) . '~u';

        return $phpPattern;
    }
}

/**
 * Routes incoming Updates to registered handlers.
 *
 * Typed handlers are matched in registration order; the first match wins.
 * Raw handlers receive every raw JSON update before typed parsing.
 */
class Dispatcher
{
    private Bot $bot;
    /** @var array<int, array{filter: Filter, handler: Closure}> */
    private array $handlers = [];
    /** @var Closure[] */
    private array $middlewares = [];
    /** @var array<string, object> */
    private array $contextData = [];
    /** @var Closure[] */
    private array $startHandlers = [];
    /** @var Closure[] */
    private array $rawUpdateHandlers = [];
    /** @var array<int, array{interval: int, next_run: int, handler: Closure}> */
    private array $scheduledTasks = [];
    private ?Closure $errorHandler = null;
    private int $pollTimeout = 30;
    private int $pollLimit = 100;
    private DispatcherShutdown $shutdown;

    /** Create a synchronous dispatcher for one Bot client. */
    public function __construct(Bot $bot)
    {
        $this->bot = $bot;
        $this->shutdown = new DispatcherShutdown();
    }

    /** Set long-poll timeout in seconds. */
    public function setPollTimeout(int $seconds): self
    {
        if ($seconds < 1 || $seconds > 90) {
            throw new ConfigurationException('Polling timeout must be between 1 and 90 seconds');
        }
        $this->pollTimeout = $seconds;

        return $this;
    }

    /** Set max updates per poll request. */
    public function setPollLimit(int $limit): self
    {
        if ($limit < 1) {
            throw new ConfigurationException('Polling update limit must be greater than zero');
        }
        $this->pollLimit = $limit;

        return $this;
    }

    /** Set a custom error handler; receives the Throwable that a handler threw. */
    public function onError(callable $handler): self
    {
        $this->errorHandler = Closure::fromCallable($handler);

        return $this;
    }

    /** Register object state available through Context::state(). */
    public function withState(object $state): self
    {
        $this->contextData[get_class($state)] = $state;

        return $this;
    }

    /** Return a shared handle that can stop this dispatcher's polling loop. */
    public function shutdownHandle(): DispatcherShutdown
    {
        return $this->shutdown;
    }

    /** Register middleware that wraps every matched typed handler. */
    public function middleware(callable $middleware): self
    {
        $this->middlewares[] = Closure::fromCallable($middleware);

        return $this;
    }

    /** Register a handler that fires on any typed update. */
    public function on(callable $handler): self
    {
        return $this->onUpdate(Filter::any(), $handler);
    }

    /** Register a handler with an explicit Filter object. */
    public function onUpdate(Filter $filter, callable $handler): self
    {
        $this->handlers[] = ['filter' => $filter, 'handler' => Closure::fromCallable($handler)];

        return $this;
    }

    /** Register a handler for new messages. */
    public function onMessage(callable $handler): self
    {
        return $this->onUpdate(Filter::message(), $handler);
    }

    /** Register a handler for edited messages. */
    public function onEditedMessage(callable $handler): self
    {
        return $this->onUpdate(Filter::editedMessage(), $handler);
    }

    /** Register a handler for any inline button callback. */
    public function onCallback(callable $handler): self
    {
        return $this->onUpdate(Filter::callback(), $handler);
    }

    /** Register a handler for Mini App message-construction requests. */
    public function onMessageConstructionRequest(callable $handler): self
    {
        return $this->onUpdate(Filter::messageConstructionRequest(), $handler);
    }

    /** Register a handler for completed interactive message construction. */
    public function onMessageConstructed(callable $handler): self
    {
        return $this->onUpdate(Filter::messageConstructed(), $handler);
    }

    /** Register a handler for when the bot is first started by a user. */
    public function onBotStarted(callable $handler): self
    {
        return $this->onUpdate(Filter::botStarted(), $handler);
    }

    /** Register a handler for when the bot is added to a chat. */
    public function onBotAdded(callable $handler): self
    {
        return $this->onUpdate(Filter::botAdded(), $handler);
    }

    /** Register a handler for when the bot is removed from a chat. */
    public function onBotRemoved(callable $handler): self
    {
        return $this->onUpdate(Filter::botRemoved(), $handler);
    }

    /** Зарегистрировать обработчик изменения прав администратора бота через вебхук. */
    public function onBotAdminPermissionsChanged(callable $handler): self
    {
        return $this->onUpdate(Filter::botAdminPermissionsChanged(), $handler);
    }

    /** Register a handler for when a user stops the bot. */
    public function onBotStopped(callable $handler): self
    {
        return $this->onUpdate(Filter::botStopped(), $handler);
    }

    /** Register a handler for removed messages. */
    public function onMessageRemoved(callable $handler): self
    {
        return $this->onUpdate(Filter::messageRemoved(), $handler);
    }

    /** Зарегистрировать обработчик создания комментария. */
    public function onCommentCreated(callable $handler): self
    {
        return $this->onUpdate(Filter::commentCreated(), $handler);
    }

    /** Зарегистрировать обработчик изменения комментария. */
    public function onCommentEdited(callable $handler): self
    {
        return $this->onUpdate(Filter::commentEdited(), $handler);
    }

    /** Зарегистрировать обработчик удаления комментария. */
    public function onCommentRemoved(callable $handler): self
    {
        return $this->onUpdate(Filter::commentRemoved(), $handler);
    }

    /** Register a handler for edited-message updates without a message payload. */
    public function onMessageEditedMissing(callable $handler): self
    {
        return $this->onUpdate(Filter::messageEditedMissing(), $handler);
    }

    /** Register a handler for chat title changes. */
    public function onChatTitleChanged(callable $handler): self
    {
        return $this->onUpdate(Filter::chatTitleChanged(), $handler);
    }

    /** Register a handler for user-added updates. */
    public function onUserAdded(callable $handler): self
    {
        return $this->onUpdate(Filter::userAdded(), $handler);
    }

    /** Register a handler for user-removed updates. */
    public function onUserRemoved(callable $handler): self
    {
        return $this->onUpdate(Filter::userRemoved(), $handler);
    }

    /** Register a handler for dialog-cleared updates. */
    public function onDialogCleared(callable $handler): self
    {
        return $this->onUpdate(Filter::dialogCleared(), $handler);
    }

    /** Register a handler for dialog-muted updates. */
    public function onDialogMuted(callable $handler): self
    {
        return $this->onUpdate(Filter::dialogMuted(), $handler);
    }

    /** Register a handler for dialog-unmuted updates. */
    public function onDialogUnmuted(callable $handler): self
    {
        return $this->onUpdate(Filter::dialogUnmuted(), $handler);
    }

    /** Register a handler for dialog-removed updates. */
    public function onDialogRemoved(callable $handler): self
    {
        return $this->onUpdate(Filter::dialogRemoved(), $handler);
    }

    /** Register a handler for chats created through chat buttons. */
    public function onMessageChatCreated(callable $handler): self
    {
        return $this->onUpdate(Filter::messageChatCreated(), $handler);
    }

    /** Register a handler for a specific bot command. */
    public function onCommand(string $command, callable $handler): self
    {
        return $this->onUpdate(Filter::command($command), $handler);
    }

    /** Register a handler for a specific callback button payload. */
    public function onCallbackPayload(string $payload, callable $handler): self
    {
        return $this->onUpdate(Filter::callbackPayload($payload), $handler);
    }

    /** Register a handler with a custom filter predicate. */
    public function onFilter(callable $predicate, callable $handler): self
    {
        return $this->onUpdate(Filter::custom($predicate), $handler);
    }

    /** Register a handler that runs once before polling starts. */
    public function onStart(callable $handler): self
    {
        $this->startHandlers[] = Closure::fromCallable($handler);

        return $this;
    }

    /** Register a periodic task that runs while polling is active. */
    public function task(int $intervalSeconds, callable $handler): self
    {
        if ($intervalSeconds < 1) {
            throw new ConfigurationException('Scheduled task interval must be greater than zero');
        }
        $this->scheduledTasks[] = [
            'interval' => $intervalSeconds,
            'next_run' => time() + $intervalSeconds,
            'handler' => Closure::fromCallable($handler),
        ];

        return $this;
    }

    /** Register a handler that receives raw JSON for every incoming update. */
    public function onRawUpdate(callable $handler): self
    {
        $this->rawUpdateHandlers[] = Closure::fromCallable($handler);

        return $this;
    }

    /** Dispatch a raw JSON update through raw handlers and typed handlers. */
    public function dispatchRaw(array $raw): void
    {
        foreach ($this->rawUpdateHandlers as $handler) {
            $handler(new RawUpdateContext($this->bot, $raw));
        }

        $this->dispatch(Update::fromArray($raw));
    }

    /** Dispatch a single typed update to the first matching handler. */
    public function dispatch(Update $update): void
    {
        foreach ($this->handlers as $entry) {
            if ($entry['filter']->matches($update)) {
                $context = new Context($this->bot, $update, $this->contextData);
                $next = new Next($this->middlewares, $entry['handler']);
                $next->run($context);
                break;
            }
        }
    }

    /**
     * Start the long-polling loop. Runs until shutdown is requested.
     *
     * On startup it prints the bot username to STDOUT so you know it is alive.
     */
    public function startPolling(int $retryDelaySec = 5): void
    {
        if ($retryDelaySec < 0) {
            throw new ConfigurationException('Polling retry delay must not be negative');
        }
        $me = $this->bot->getMe();
        echo '[maxoxide] Bot @' . ($me->username ?? 'unknown') . " started (long polling)\n";

        $this->runStartHandlers();
        $marker = null;

        while (!$this->shutdown->isShutdown()) {
            $this->runDueTasks();
            if ($this->shutdown->isShutdown()) {
                break;
            }

            try {
                $resp = $this->bot->getUpdatesRaw($marker, $this->pollTimeout, $this->pollLimit);
                if ($resp->marker !== null) {
                    $marker = $resp->marker;
                }
                foreach ($resp->updates as $rawUpdate) {
                    if ($this->shutdown->isShutdown()) {
                        break;
                    }
                    try {
                        $this->dispatchRaw($rawUpdate);
                    } catch (Throwable $error) {
                        $this->handleError($error);
                    }
                }
            } catch (Throwable $error) {
                $this->handleError($error);
                if (!$this->shutdown->isShutdown() && $retryDelaySec > 0) {
                    sleep($retryDelaySec);
                }
            }
        }
    }

    /** Run startup handlers before polling begins. */
    private function runStartHandlers(): void
    {
        foreach ($this->startHandlers as $handler) {
            $handler(new StartContext($this->bot));
        }
    }

    /** Run scheduled tasks whose interval has elapsed. */
    private function runDueTasks(): void
    {
        $now = time();
        foreach ($this->scheduledTasks as &$task) {
            if ($now >= $task['next_run']) {
                $task['next_run'] = $now + $task['interval'];
                try {
                    $task['handler'](new ScheduledTaskContext($this->bot));
                } catch (Throwable $error) {
                    $this->handleError($error);
                }
            }
        }
        unset($task);
    }

    /** Dispatch handler errors to a custom handler or STDERR. */
    private function handleError(Throwable $error): void
    {
        if ($this->errorHandler !== null) {
            ($this->errorHandler)($error);
        } else {
            fwrite(STDERR, "[maxoxide] Dispatcher error: {$error->getMessage()}\n");
        }
    }
}
