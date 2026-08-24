<?php

declare(strict_types=1);

namespace Maxoxide\Tests;

use Maxoxide\Bot;
use Maxoxide\ConfigurationException;
use Maxoxide\Context;
use Maxoxide\Dispatcher;
use Maxoxide\RawUpdateContext;
use Maxoxide\WebhookReceiver;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class WebhookTest extends TestCase
{
    public function testAcceptsObjectAndRunsRawBeforeTypedHandler(): void
    {
        $order = [];
        $dispatcher = new Dispatcher($this->createMock(Bot::class));
        $dispatcher->onRawUpdate(static function (RawUpdateContext $context) use (&$order): void {
            $order[] = 'raw:' . $context->raw['update_type'];
        });
        $dispatcher->onMessage(static function (Context $context) use (&$order): void {
            $order[] = 'typed:' . $context->update->type;
        });

        $status = WebhookReceiver::process(
            $dispatcher,
            'POST',
            'shared-secret',
            $this->json($this->messageRaw()),
            'shared-secret'
        );

        $this->assertSame(200, $status);
        $this->assertSame(['raw:message_created', 'typed:message_created'], $order);
    }

    /** @dataProvider malformedPayloadProvider */
    public function testRejectsInvalidOrNonObjectJson(string $body): void
    {
        $status = WebhookReceiver::process(
            new Dispatcher($this->createMock(Bot::class)),
            'POST',
            null,
            $body
        );

        $this->assertSame(400, $status);
    }

    /** @return array<string, array{string}> */
    public function malformedPayloadProvider(): array
    {
        return [
            'invalid' => ['{'],
            'array' => ['[]'],
            'string' => ['"value"'],
            'null' => ['null'],
        ];
    }

    public function testRejectsWrongSecretBeforeJsonParsing(): void
    {
        $status = WebhookReceiver::process(
            new Dispatcher($this->createMock(Bot::class)),
            'POST',
            'wrong',
            'not json',
            'correct'
        );

        $this->assertSame(401, $status);
    }

    public function testRejectsMethodAndOversizedBody(): void
    {
        $dispatcher = new Dispatcher($this->createMock(Bot::class));

        $this->assertSame(405, WebhookReceiver::process($dispatcher, 'GET', null, '{}'));
        $this->assertSame(200, WebhookReceiver::process($dispatcher, 'POST', null, '{}', null, 2));
        $this->assertSame(413, WebhookReceiver::process($dispatcher, 'POST', null, '{ }', null, 2));
    }

    public function testReturnsServerErrorWhenDispatchFails(): void
    {
        $dispatcher = new Dispatcher($this->createMock(Bot::class));
        $dispatcher->onRawUpdate(static function (): void {
            throw new RuntimeException('handler failed');
        });

        $status = WebhookReceiver::process($dispatcher, 'POST', null, '{}');

        $this->assertSame(500, $status);
    }

    public function testRejectsEmptySecretAndZeroBodyLimit(): void
    {
        $dispatcher = new Dispatcher($this->createMock(Bot::class));

        try {
            WebhookReceiver::process($dispatcher, 'POST', null, '{}', '');
            $this->fail('Expected ConfigurationException for an empty secret');
        } catch (ConfigurationException $error) {
            $this->assertStringContainsString('secret', strtolower($error->getMessage()));
        }

        $this->expectException(ConfigurationException::class);
        WebhookReceiver::process($dispatcher, 'POST', null, '{}', null, 0);
    }

    /** Create one valid raw message_created payload. */
    private function messageRaw(): array
    {
        return [
            'update_type' => 'message_created',
            'timestamp' => 1000,
            'message' => [
                'sender' => ['user_id' => 7, 'first_name' => 'User'],
                'recipient' => ['chat_id' => 8, 'chat_type' => 'dialog'],
                'timestamp' => 1000,
                'body' => ['mid' => 'mid', 'seq' => 1, 'text' => 'hello'],
            ],
        ];
    }

    /** Encode one deterministic JSON body. */
    private function json(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $this->assertNotFalse($json);

        return $json;
    }
}
