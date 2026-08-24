<?php

declare(strict_types=1);

namespace Maxoxide\Tests;

use Maxoxide\Bot;
use Maxoxide\BotRequestStub;
use Maxoxide\Context;
use Maxoxide\Dispatcher;
use Maxoxide\Filter;
use Maxoxide\Next;
use Maxoxide\RawUpdateContext;
use Maxoxide\RetryPolicy;
use Maxoxide\Update;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DispatcherTestState
{
    public string $value;

    /** Create test application state. */
    public function __construct(string $value)
    {
        $this->value = $value;
    }
}

final class DispatcherTest extends TestCase
{
    protected function setUp(): void
    {
        BotRequestStub::reset();
    }

    public function testCommandUsesExactFirstTokenAndExposesArguments(): void
    {
        $arguments = [];
        $dispatcher = new Dispatcher($this->createMock(Bot::class));
        $dispatcher->onCommand('/start', static function (Context $context) use (&$arguments): void {
            $arguments[] = $context->commandArguments();
        });

        foreach (['/start', '/start one two', '/start@my_bot payload', '/starter', '/start_all'] as $text) {
            $dispatcher->dispatch($this->messageUpdate($text));
        }

        $this->assertSame([null, 'one two', 'payload'], $arguments);
        $this->assertTrue(Filter::command('/start@my_bot')->matches($this->messageUpdate('/start@my_bot')));
        $this->assertFalse(Filter::command('/start@my_bot')->matches($this->messageUpdate('/start@other')));
    }

    public function testMiddlewareWrapsHandlerAndContextExposesObjectState(): void
    {
        $order = [];
        $state = new DispatcherTestState('ready');
        $dispatcher = (new Dispatcher($this->createMock(Bot::class)))->withState($state);
        $dispatcher->middleware(static function (Context $context, Next $next) use (&$order): void {
            $order[] = 'first-before';
            $next->run($context);
            $order[] = 'first-after';
        });
        $dispatcher->middleware(static function (Context $context, Next $next) use (&$order): void {
            $order[] = 'second-before';
            $next->run($context);
            $order[] = 'second-after';
        });
        $dispatcher->onMessage(static function (Context $context) use (&$order, $state): void {
            $order[] = 'handler';
            self::assertSame($state, $context->state(DispatcherTestState::class));
            self::assertNull($context->state(RuntimeException::class));
        });

        $dispatcher->dispatch($this->messageUpdate('hello'));

        $this->assertSame(
            ['first-before', 'second-before', 'handler', 'second-after', 'first-after'],
            $order
        );
    }

    public function testMiddlewareCanShortCircuitHandler(): void
    {
        $handlerCalled = false;
        $dispatcher = new Dispatcher($this->createMock(Bot::class));
        $dispatcher->middleware(static function (Context $unusedContext, Next $unusedNext): void {
        });
        $dispatcher->onMessage(static function () use (&$handlerCalled): void {
            $handlerCalled = true;
        });

        $dispatcher->dispatch($this->messageUpdate('hello'));

        $this->assertFalse($handlerCalled);
    }

    public function testRawHandlersRunBeforeTypedParsing(): void
    {
        $order = [];
        $dispatcher = new Dispatcher($this->createMock(Bot::class));
        $dispatcher->onRawUpdate(static function (RawUpdateContext $context) use (&$order): void {
            $order[] = 'raw:' . $context->raw['update_type'];
        });
        $dispatcher->onMessage(static function () use (&$order): void {
            $order[] = 'typed';
        });

        $dispatcher->dispatchRaw($this->messageRaw('hello'));

        $this->assertSame(['raw:message_created', 'typed'], $order);
    }

    public function testDispatchPropagatesHandlerFailure(): void
    {
        $dispatcher = new Dispatcher($this->createMock(Bot::class));
        $dispatcher->onMessage(static function (): void {
            throw new RuntimeException('handler failed');
        });

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('handler failed');
        $dispatcher->dispatch($this->messageUpdate('hello'));
    }

    public function testRawFailureStopsTypedDispatch(): void
    {
        $typedCalled = false;
        $dispatcher = new Dispatcher($this->createMock(Bot::class));
        $dispatcher->onRawUpdate(static function (): void {
            throw new RuntimeException('raw failed');
        });
        $dispatcher->onMessage(static function () use (&$typedCalled): void {
            $typedCalled = true;
        });

        try {
            $dispatcher->dispatchRaw($this->messageRaw('hello'));
            $this->fail('Expected RuntimeException');
        } catch (RuntimeException $error) {
            $this->assertSame('raw failed', $error->getMessage());
        }
        $this->assertFalse($typedCalled);
    }

    public function testConstructionFiltersAndShutdownHandle(): void
    {
        $request = Update::fromArray([
            'update_type' => 'message_construction_request',
            'timestamp' => 1000,
            'user' => ['user_id' => 7, 'first_name' => 'User'],
            'session_id' => 'session-1',
            'input' => ['value' => 'test'],
        ]);
        $dispatcher = new Dispatcher($this->createMock(Bot::class));
        $shutdown = $dispatcher->shutdownHandle();

        $this->assertTrue(Filter::messageConstructionRequest()->matches($request));
        $this->assertFalse(Filter::messageConstructed()->matches($request));
        $this->assertFalse($shutdown->isShutdown());
        $shutdown->shutdown();
        $this->assertTrue($shutdown->isShutdown());
    }

    public function testPollingRoutesHandlerFailuresThroughOnError(): void
    {
        BotRequestStub::queueResponse([
            'raw' => $this->json([
                'user_id' => 1,
                'first_name' => 'Test Bot',
                'username' => 'test_bot',
                'is_bot' => true,
            ]),
            'status' => 200,
        ]);
        BotRequestStub::queueResponse([
            'raw' => $this->json(['updates' => [$this->messageRaw('hello')], 'marker' => 1]),
            'status' => 200,
        ]);
        $bot = Bot::builder('token')->retryPolicy(RetryPolicy::disabled())->build();
        $dispatcher = new Dispatcher($bot);
        $shutdown = $dispatcher->shutdownHandle();
        $errors = [];
        $dispatcher->onMessage(static function (): void {
            throw new RuntimeException('poll handler failed');
        });
        $dispatcher->onError(static function (\Throwable $error) use (&$errors, $shutdown): void {
            $errors[] = $error->getMessage();
            $shutdown->shutdown();
        });

        $this->expectOutputString("[maxoxide] Bot @test_bot started (long polling)\n");
        $dispatcher->startPolling(0);

        $this->assertSame(['poll handler failed'], $errors);
    }

    /** Create a typed message update for dispatcher tests. */
    private function messageUpdate(string $text): Update
    {
        return Update::fromArray($this->messageRaw($text));
    }

    /** Create one valid raw message_created payload. */
    private function messageRaw(string $text): array
    {
        return [
            'update_type' => 'message_created',
            'timestamp' => 1000,
            'message' => [
                'sender' => ['user_id' => 7, 'first_name' => 'User'],
                'recipient' => ['chat_id' => 8, 'chat_type' => 'dialog'],
                'timestamp' => 1000,
                'body' => ['mid' => 'mid', 'seq' => 1, 'text' => $text],
            ],
        ];
    }

    /** Encode a deterministic synthetic response body. */
    private function json(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $this->assertNotFalse($json);

        return $json;
    }
}
