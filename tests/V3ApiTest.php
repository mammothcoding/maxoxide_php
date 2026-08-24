<?php

declare(strict_types=1);

namespace Maxoxide\Tests;

use Maxoxide\Bot;
use Maxoxide\BotCommand;
use Maxoxide\BotInfo;
use Maxoxide\BotRequestStub;
use Maxoxide\ChatAdminPermission;
use Maxoxide\ContactAttachmentPayload;
use Maxoxide\GetCommentsOptions;
use Maxoxide\KeyboardPayload;
use Maxoxide\NewAttachment;
use Maxoxide\NewCommentBody;
use Maxoxide\NewMessageBody;
use Maxoxide\RateLimitConfig;
use Maxoxide\RetryPolicy;
use Maxoxide\ShareAttachmentPayload;
use Maxoxide\Update;
use Maxoxide\ValidationException;
use PHPUnit\Framework\TestCase;

final class V3ApiTest extends TestCase
{
    protected function setUp(): void
    {
        BotRequestStub::reset();
    }

    public function testBotInfoCommandsAndNewMessageFields(): void
    {
        $bot = BotInfo::fromArray([
            'user_id' => 7,
            'name' => 'Legacy Bot',
            'is_bot' => true,
            'commands' => [['name' => 'start']],
        ]);
        $message = \Maxoxide\Message::fromArray([
            'sender' => ['user_id' => 8, 'first_name' => 'Sender'],
            'recipient' => [
                'chat_id' => 9,
                'chat_type' => 'channel',
                'post_id' => 'post-id',
            ],
            'timestamp' => 1,
            'body' => ['mid' => 'mid', 'seq' => 1],
            'constructor' => ['user_id' => 10, 'first_name' => 'Constructor'],
        ]);

        $this->assertSame('Legacy Bot', $bot->firstName);
        $this->assertNull($bot->commands[0]->description);
        $this->assertSame('post-id', $message->recipient->postId);
        $this->assertSame(10, $message->constructor->userId);
        $this->assertSame('view_stats', ChatAdminPermission::VIEW_STATS);
    }

    public function testNewAttachmentVariantsUseDocumentedWireShapes(): void
    {
        $contact = new ContactAttachmentPayload();
        $contact->name = 'Alice';
        $contact->contactId = 7;
        $share = new ShareAttachmentPayload();
        $share->url = 'https://max.ru';

        $attachments = [
            NewAttachment::sticker('sticker-code'),
            NewAttachment::contact($contact),
            NewAttachment::location(55.75, 37.61),
            NewAttachment::share($share),
        ];
        $body = NewMessageBody::text('attachments')->withAttachments($attachments);
        $body->validate();
        $wire = $body->toArray()['attachments'];

        $this->assertSame('sticker-code', $wire[0]['payload']['code']);
        $this->assertSame(7, $wire[1]['payload']['contact_id']);
        $this->assertSame(55.75, $wire[2]['latitude']);
        $this->assertArrayNotHasKey('payload', $wire[2]);
        $this->assertSame('https://max.ru', $wire[3]['payload']['url']);
    }

    public function testValidationRejectsLongTextWideKeyboardAndInvalidLocation(): void
    {
        $invalidBodies = [
            NewMessageBody::text(str_repeat('я', 4001)),
            NewMessageBody::text('keyboard')->withKeyboard(new KeyboardPayload([[
                \Maxoxide\Button::link('one', 'https://example.com/1'),
                \Maxoxide\Button::callback('two', '2'),
                \Maxoxide\Button::callback('three', '3'),
                \Maxoxide\Button::callback('four', '4'),
            ]])),
            NewMessageBody::text('location')->withAttachment(NewAttachment::location(91, 0)),
        ];

        foreach ($invalidBodies as $body) {
            try {
                $body->validate();
                $this->fail('Expected ValidationException');
            } catch (ValidationException $error) {
                $this->assertNotSame('', $error->getField());
            }
        }
    }

    public function testConstructionUpdatesAndBotStoppedPayloadAreTyped(): void
    {
        $request = Update::fromArray([
            'update_type' => 'message_construction_request',
            'timestamp' => 1000,
            'user' => ['user_id' => 7, 'first_name' => 'User'],
            'user_locale' => 'ru',
            'session_id' => 'session',
            'data' => 'payload',
            'input' => ['key' => 'value'],
        ]);
        $constructed = Update::fromArray([
            'update_type' => 'message_constructed',
            'timestamp' => 1001,
            'user' => ['user_id' => 7, 'first_name' => 'User'],
            'session_id' => 'session',
            'message' => [
                'sender' => ['user_id' => 7, 'first_name' => 'User'],
                'timestamp' => 1001,
                'body' => ['mid' => 'mid', 'seq' => 1, 'text' => 'ready'],
            ],
        ]);
        $stopped = Update::fromArray([
            'update_type' => 'bot_stopped',
            'timestamp' => 1002,
            'chat_id' => 8,
            'user' => ['user_id' => 7, 'first_name' => 'User'],
            'payload' => 'reason',
        ]);

        $this->assertSame('session', $request->sessionId);
        $this->assertSame(['key' => 'value'], $request->input);
        $this->assertSame('ready', $constructed->constructedMessage->body->text);
        $this->assertSame('reason', $stopped->payload);
        $this->assertNull($constructed->chatId());
    }

    public function testCommandAndCommentRoutesMatchV3Contract(): void
    {
        BotRequestStub::queueResponse([
            'raw' => $this->json(['commands' => [['name' => 'start']]]),
            'status' => 200,
        ]);
        BotRequestStub::queueResponse([
            'raw' => $this->json(['messages' => [], 'marker' => 42]),
            'status' => 200,
        ]);
        BotRequestStub::queueResponse(['raw' => $this->json($this->comment()), 'status' => 200]);
        BotRequestStub::queueResponse(['raw' => $this->json($this->comment()), 'status' => 200]);
        BotRequestStub::queueResponse(['raw' => $this->json(['success' => true]), 'status' => 200]);
        BotRequestStub::queueResponse(['raw' => $this->json(['success' => true]), 'status' => 200]);

        $bot = Bot::builder('token')
            ->rateLimits(RateLimitConfig::disabled())
            ->retryPolicy(RetryPolicy::disabled())
            ->build();
        $commands = $bot->setMyCommands([BotCommand::named('start')]);
        $options = new GetCommentsOptions();
        $options->commentIds = ['comment'];
        $options->before = 2000;
        $options->after = 1000;
        $options->count = 50;
        $page = $bot->getComments('post', $options);
        $comment = $bot->getComment('post', 'comment');
        $bot->createComment('post', NewCommentBody::text('hello'), true);
        $bot->editComment('post', 'comment', NewCommentBody::text('edited'));
        $bot->deleteComment('post', 'comment');

        $this->assertSame('start', $commands->commands[0]->name);
        $this->assertSame(42, $page->marker);
        $this->assertSame('comment', $comment->body->mid);
        $requests = array_values(BotRequestStub::$handles);
        $this->assertSame('PATCH', $requests[0]['options'][CURLOPT_CUSTOMREQUEST]);
        $this->assertSame('https://platform-api2.max.ru/me/commands', $requests[0]['url']);
        $this->assertSame(
            'https://platform-api2.max.ru/messages/post/comments?comment_ids=comment&before=2000&after=1000&count=50',
            $requests[1]['url']
        );
        $this->assertSame('https://platform-api2.max.ru/messages/post/comments/comment', $requests[2]['url']);
        $this->assertSame(
            'https://platform-api2.max.ru/messages/post/comments?disable_link_preview=true',
            $requests[3]['url']
        );
        $this->assertSame('PUT', $requests[4]['options'][CURLOPT_CUSTOMREQUEST]);
        $this->assertStringEndsWith('?comment_id=comment', $requests[4]['url']);
        $this->assertSame('DELETE', $requests[5]['options'][CURLOPT_CUSTOMREQUEST]);
        $this->assertStringEndsWith('?comment_id=comment', $requests[5]['url']);
    }

    public function testLongTextIsSplitByUnicodeCharacters(): void
    {
        BotRequestStub::queueResponse(['raw' => $this->json($this->message('one')), 'status' => 200]);
        BotRequestStub::queueResponse(['raw' => $this->json($this->message('two')), 'status' => 200]);
        $bot = Bot::builder('token')
            ->rateLimits(RateLimitConfig::disabled())
            ->retryPolicy(RetryPolicy::disabled())
            ->build();

        $messages = $bot->sendLongTextToChat(42, str_repeat('я', 4001));

        $this->assertCount(2, $messages);
        $requests = array_values(BotRequestStub::$handles);
        $first = json_decode((string) $requests[0]['options'][CURLOPT_POSTFIELDS], true);
        $second = json_decode((string) $requests[1]['options'][CURLOPT_POSTFIELDS], true);
        preg_match_all('/./us', $first['text'], $firstCharacters);
        $this->assertCount(4000, $firstCharacters[0]);
        $this->assertSame('я', $second['text']);
    }

    /** @return array<string, mixed> */
    private function comment(): array
    {
        return [
            'sender' => ['user_id' => 7, 'first_name' => 'User'],
            'recipient' => ['chat_id' => 8, 'chat_type' => 'channel', 'post_id' => 'post'],
            'timestamp' => 1000,
            'body' => ['mid' => 'comment', 'seq' => 1, 'text' => 'hello'],
        ];
    }

    /** @return array<string, mixed> */
    private function message(string $mid): array
    {
        return [
            'sender' => ['user_id' => 7, 'first_name' => 'Bot'],
            'recipient' => ['chat_id' => 42, 'chat_type' => 'dialog'],
            'timestamp' => 1000,
            'body' => ['mid' => $mid, 'seq' => 1],
        ];
    }

    private function json(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertNotFalse($json);

        return $json;
    }
}
