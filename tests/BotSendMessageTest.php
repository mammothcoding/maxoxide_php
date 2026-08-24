<?php

declare(strict_types=1);

namespace Maxoxide\Tests {

    use Maxoxide\Bot;
    use Maxoxide\BotRequestStub;
    use Maxoxide\ChatAdmin;
    use Maxoxide\ChatAdminPermission;
    use Maxoxide\ApiException;
    use Maxoxide\NewAttachment;
    use Maxoxide\NewMessageBody;
    use Maxoxide\RemoveMemberOptions;
    use Maxoxide\SendMessageOptions;
    use Maxoxide\SenderAction;
    use PHPUnit\Framework\TestCase;

    final class BotSendMessageTest extends TestCase
    {
        protected function setUp(): void
        {
            BotRequestStub::reset();
        }

        public function testSendTextToChatPostsMessageBodyWithChatIdQuery(): void
        {
            BotRequestStub::queueResponse([
                'raw' => $this->json([
                    'sender' => ['user_id' => 1, 'name' => 'Max Bot'],
                    'recipient' => ['chat_id' => 249197540, 'chat_type' => 'dialog'],
                    'timestamp' => 1700000000,
                    'body' => ['mid' => 'mid_1', 'seq' => 1, 'text' => 'hello from test'],
                ]),
                'status' => 200,
            ]);

            $bot = new Bot('secret-token', 15);
            $message = $bot->sendTextToChat(249197540, 'hello from test');

            $this->assertSame(249197540, $message->chatId());
            $this->assertSame('hello from test', $message->text());

            $request = BotRequestStub::lastHandle();
            $this->assertSame('https://platform-api2.max.ru/messages?chat_id=249197540', $request['url']);
            $this->assertSame('POST', $request['options'][CURLOPT_CUSTOMREQUEST]);
            $this->assertSame(15, $request['options'][CURLOPT_TIMEOUT]);
            $this->assertJsonStringEqualsJsonString(
                $this->json(['text' => 'hello from test']),
                (string) $request['options'][CURLOPT_POSTFIELDS]
            );
            $this->assertContains('Authorization: secret-token', $request['options'][CURLOPT_HTTPHEADER]);
            $this->assertContains('Accept: application/json', $request['options'][CURLOPT_HTTPHEADER]);
            $this->assertContains('Content-Type: application/json', $request['options'][CURLOPT_HTTPHEADER]);
        }

        public function testSendMessageToUserParsesWrappedMessagePayload(): void
        {
            BotRequestStub::queueResponse([
                'raw' => $this->json([
                    'message' => [
                        'sender' => ['user_id' => 1, 'name' => 'Max Bot'],
                        'recipient' => ['chat_id' => 249197540, 'chat_type' => 'dialog', 'user_id' => 5465382],
                        'timestamp' => 1700000000,
                        'body' => [
                            'mid' => 'mid_2',
                            'seq' => 2,
                            'text' => 'payload test',
                            'attachments' => [
                                ['type' => 'file', 'payload' => ['token' => 'upload-token']],
                            ],
                        ],
                    ],
                ]),
                'status' => 200,
            ]);

            $bot = new Bot('secret-token');
            $body = NewMessageBody::text('payload test')
                ->withAttachment(NewAttachment::file('upload-token'));

            $message = $bot->sendMessageToUser(5465382, $body);

            $this->assertSame(249197540, $message->chatId());
            $this->assertSame(5465382, $message->recipient->userId);
            $this->assertSame('payload test', $message->text());

            $request = BotRequestStub::lastHandle();
            $this->assertSame('https://platform-api2.max.ru/messages?user_id=5465382', $request['url']);
            $this->assertJsonStringEqualsJsonString(
                $this->json([
                    'text' => 'payload test',
                    'attachments' => [
                        ['type' => 'file', 'payload' => ['token' => 'upload-token']],
                    ],
                ]),
                (string) $request['options'][CURLOPT_POSTFIELDS]
            );
        }

        public function testSendMessageToChatWithOptionsAddsDisableLinkPreviewQuery(): void
        {
            BotRequestStub::queueResponse([
                'raw' => $this->json([
                    'sender' => ['user_id' => 1, 'name' => 'Max Bot'],
                    'recipient' => ['chat_id' => 42, 'chat_type' => 'dialog'],
                    'timestamp' => 1700000000,
                    'body' => ['mid' => 'mid_options', 'seq' => 1, 'text' => 'link'],
                ]),
                'status' => 200,
            ]);

            $bot = new Bot('secret-token');
            $bot->sendMessageToChatWithOptions(
                42,
                NewMessageBody::text('link'),
                SendMessageOptions::disableLinkPreview(true)
            );

            $request = BotRequestStub::lastHandle();
            $this->assertSame(
                'https://platform-api2.max.ru/messages?chat_id=42&disable_link_preview=true',
                $request['url']
            );
        }

        public function testGetMessagesByIdsUsesCommaSeparatedQuery(): void
        {
            BotRequestStub::queueResponse([
                'raw' => $this->json(['messages' => []]),
                'status' => 200,
            ]);

            $bot = new Bot('secret-token');
            $list = $bot->getMessagesByIds(['mid_1', 'mid_2'], 2);

            $this->assertSame([], $list->messages);
            $request = BotRequestStub::lastHandle();
            $this->assertSame(
                'https://platform-api2.max.ru/messages?message_ids=mid_1%2Cmid_2&count=2',
                $request['url']
            );
        }

        public function testGetChatByLinkAcceptsFullMaxUrlAndFallsBackToNameVariants(): void
        {
            BotRequestStub::queueResponse([
                'raw' => $this->json(['message' => 'Chat not found by link']),
                'status' => 404,
            ]);
            BotRequestStub::queueResponse([
                'raw' => $this->json([
                    'chat_id' => -42,
                    'type' => 'channel',
                    'status' => 'active',
                    'title' => '3DNews',
                    'link' => '@ru_3dnews',
                    'messages_count' => 123,
                ]),
                'status' => 200,
            ]);

            $bot = new Bot('secret-token');
            $chat = $bot->getChatByLink('https://max.ru/ru_3dnews/');

            $this->assertSame(-42, $chat->chatId);
            $this->assertSame('3DNews', $chat->title);
            $this->assertSame(123, $chat->messagesCount);

            $requests = array_values(BotRequestStub::$handles);
            $this->assertSame(
                'https://platform-api2.max.ru/chats/https%3A%2F%2Fmax.ru%2Fru_3dnews',
                $requests[0]['url']
            );
            $this->assertSame('https://platform-api2.max.ru/chats/ru_3dnews', $requests[1]['url']);
        }

        public function testGetChatByLinkReportsTriedVariants(): void
        {
            BotRequestStub::queueResponse([
                'raw' => $this->json(['message' => 'Chat not found by link']),
                'status' => 404,
            ]);
            BotRequestStub::queueResponse([
                'raw' => $this->json(['message' => 'Chat not found by link']),
                'status' => 404,
            ]);

            $bot = new Bot('secret-token');

            try {
                $bot->getChatByLink('@missing');
                $this->fail('Expected MaxException');
            } catch (ApiException $e) {
                $this->assertSame(404, $e->getStatus());
                $this->assertStringContainsString('Tried variants: @missing, missing', $e->getMessage());
            }
        }

        public function testSendSenderActionPostsTypedAction(): void
        {
            BotRequestStub::queueResponse([
                'raw' => $this->json(['success' => true]),
                'status' => 200,
            ]);

            $bot = new Bot('secret-token');
            $result = $bot->sendSenderAction(42, SenderAction::TYPING_ON);

            $this->assertTrue($result->success);
            $request = BotRequestStub::lastHandle();
            $this->assertSame('https://platform-api2.max.ru/chats/42/actions', $request['url']);
            $this->assertJsonStringEqualsJsonString(
                $this->json(['action' => 'typing_on']),
                (string) $request['options'][CURLOPT_POSTFIELDS]
            );
        }

        public function testAddAdminsPostsAdminBody(): void
        {
            BotRequestStub::queueResponse([
                'raw' => $this->json(['success' => true]),
                'status' => 200,
            ]);

            $bot = new Bot('secret-token');
            $bot->addAdmins(42, [new ChatAdmin(7, [ChatAdminPermission::ADD_ADMINS])]);

            $request = BotRequestStub::lastHandle();
            $this->assertSame('https://platform-api2.max.ru/chats/42/members/admins', $request['url']);
            $this->assertJsonStringEqualsJsonString(
                $this->json([
                    'admins' => [
                        ['user_id' => 7, 'permissions' => ['add_admins']],
                    ],
                ]),
                (string) $request['options'][CURLOPT_POSTFIELDS]
            );
        }

        public function testSendImageBytesToChatPreservesPhotoUploadPayload(): void
        {
            BotRequestStub::queueResponse([
                'raw' => $this->json(['url' => 'https://upload.example.test']),
                'status' => 200,
            ]);
            BotRequestStub::queueResponse([
                'raw' => $this->json([
                    'photos' => [
                        'photo-1' => ['token' => 'photo_token'],
                    ],
                ]),
                'status' => 200,
            ]);
            BotRequestStub::queueResponse([
                'raw' => $this->json([
                    'sender' => ['user_id' => 1, 'name' => 'Max Bot'],
                    'recipient' => ['chat_id' => 42, 'chat_type' => 'dialog'],
                    'timestamp' => 1700000000,
                    'body' => [
                        'mid' => 'mid_photo',
                        'seq' => 1,
                        'text' => 'photo',
                        'attachments' => [
                            ['type' => 'image', 'payload' => ['token' => 'photo_token']],
                        ],
                    ],
                ]),
                'status' => 200,
            ]);

            $bot = new Bot('secret-token');
            $message = $bot->sendImageBytesToChat(42, 'image-bytes', 'photo.jpg', 'image/jpeg', 'photo');

            $this->assertSame('mid_photo', $message->messageId());
            $request = BotRequestStub::lastHandle();
            $this->assertSame('https://platform-api2.max.ru/messages?chat_id=42', $request['url']);
            $this->assertJsonStringEqualsJsonString(
                $this->json([
                    'text' => 'photo',
                    'attachments' => [
                        [
                            'type' => 'image',
                            'payload' => [
                                'photos' => [
                                    'photo-1' => ['token' => 'photo_token'],
                                ],
                            ],
                        ],
                    ],
                ]),
                (string) $request['options'][CURLOPT_POSTFIELDS]
            );
        }

        public function testGetUpdatesWithTypesUsesCommaSeparatedQuery(): void
        {
            BotRequestStub::queueResponse([
                'raw' => $this->json(['updates' => [], 'marker' => 11]),
                'status' => 200,
            ]);

            $bot = new Bot('secret-token');
            $response = $bot->getUpdatesWithTypes(10, 1, 2, ['message_created', 'message_callback']);

            $this->assertSame(11, $response->marker);
            $request = BotRequestStub::lastHandle();
            $this->assertSame(
                'https://platform-api2.max.ru/updates?marker=10&timeout=1&limit=2&types=message_created%2Cmessage_callback',
                $request['url']
            );
        }

        public function testGetUpdatesRawWithTypesUsesCommaSeparatedQuery(): void
        {
            BotRequestStub::queueResponse([
                'raw' => $this->json(['updates' => [], 'marker' => 12]),
                'status' => 200,
            ]);

            $bot = new Bot('secret-token');
            $response = $bot->getUpdatesRawWithTypes(null, 1, null, ['message_callback']);

            $this->assertSame(12, $response->marker);
            $request = BotRequestStub::lastHandle();
            $this->assertSame(
                'https://platform-api2.max.ru/updates?timeout=1&types=message_callback',
                $request['url']
            );
        }

        public function testRemoveMemberWithOptionsAddsBlockQuery(): void
        {
            BotRequestStub::queueResponse([
                'raw' => $this->json(['success' => true]),
                'status' => 200,
            ]);

            $bot = new Bot('secret-token');
            $result = $bot->removeMemberWithOptions(42, 7, RemoveMemberOptions::block(true));

            $this->assertTrue($result->success);
            $request = BotRequestStub::lastHandle();
            $this->assertSame(
                'https://platform-api2.max.ru/chats/42/members?user_id=7&block=true',
                $request['url']
            );
            $this->assertSame('DELETE', $request['options'][CURLOPT_CUSTOMREQUEST]);
        }

        private function json(array $payload): string
        {
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
            $this->assertNotFalse($json);

            return $json;
        }
    }
}
