<?php

declare(strict_types=1);

namespace Maxoxide;

/**
 * The main entry point for the Max Bot API.
 *
 * Uses PHP's built-in cURL extension — no third-party HTTP client needed.
 *
 * Usage:
 *   $bot = new Bot('your_token');
 *   $bot = Bot::fromEnv();          // reads MAX_BOT_TOKEN env var
 */
class Bot
{
    public const DEFAULT_BASE_URL = 'https://platform-api2.max.ru';
    public const VERSION = '5.0.0';
    private const MAX_UPLOAD_FILENAME_CHARS = 255;
    private const MAX_MULTIPART_PART_HEADER_BYTES = 512;
    private const UPLOAD_SIZE_LIMITS = [
        UploadType::IMAGE => 50_000_000,
        UploadType::VIDEO => 250_000_000,
        UploadType::AUDIO => 256_000_000,
        UploadType::FILE => 4_000_000_000,
    ];

    private string $token;
    private int $timeoutSec;
    private BotConfiguration $configuration;
    private CurlExecutor $http;

    /** Create a Bot with secure defaults and an optional API timeout. */
    public function __construct(string $token, int $timeoutSec = 30)
    {
        $configuration = new BotConfiguration($token);
        $configuration->requestTimeoutSec = $timeoutSec;
        $configuration->validate();
        $this->initialize($configuration);
    }

    /** Start configuring a Bot with secure production defaults. */
    public static function builder(string $token): BotBuilder
    {
        return new BotBuilder($token);
    }

    /** @internal Build a Bot from a validated normalized configuration. */
    public static function fromConfiguration(BotConfiguration $configuration): self
    {
        $bot = new self($configuration->token, $configuration->requestTimeoutSec);
        $bot->initialize($configuration);

        return $bot;
    }

    /** Create a Bot reading the token from the MAX_BOT_TOKEN environment variable. */
    public static function fromEnv(): self
    {
        $token = getenv('MAX_BOT_TOKEN');
        if ($token === false || $token === '') {
            throw new ConfigurationException('MAX_BOT_TOKEN environment variable is not set');
        }
        return new self($token);
    }

    /** Return the configured bot token. */
    public function token(): string
    {
        return $this->token;
    }

    /** Return the normalized Bot API base URL. */
    public function baseUrl(): string
    {
        return $this->configuration->baseUrl;
    }

    /**
     * Execute an arbitrary relative Bot API request.
     *
     * @return mixed Decoded JSON without automatic message unwrapping.
     */
    public function execute(string $method, string $path, array $query = [], ?array $body = null)
    {
        return $this->http->request($method, $path, $query, $body);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Bot info
    // ─────────────────────────────────────────────────────────────────────────

    /** GET /me — Returns info about the current bot. */
    public function getMe(): BotInfo
    {
        return BotInfo::fromArray($this->get('/me'));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Messages
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * POST /messages — Send a message to a chat/dialog by chat_id.
     *
     * `chatId` identifies a concrete dialog, group, or channel.
     * It is NOT the same as a user's global MAX userId.
     */
    public function sendMessageToChat(int $chatId, NewMessageBody $body): Message
    {
        return $this->sendMessage(['chat_id' => $chatId], $body);
    }

    /**
     * POST /messages — Send a message to a chat/dialog by chat_id with query options.
     */
    public function sendMessageToChatWithOptions(
        int $chatId,
        NewMessageBody $body,
        SendMessageOptions $options
    ): Message {
        return $this->sendMessage(['chat_id' => $chatId], $body, $options);
    }

    /**
     * POST /messages — Send a message to a user by global MAX userId.
     *
     * Use when you know the user's stable MAX identifier but not a specific dialog chatId.
     */
    public function sendMessageToUser(int $userId, NewMessageBody $body): Message
    {
        return $this->sendMessage(['user_id' => $userId], $body);
    }

    /**
     * POST /messages — Send a message to a user by global MAX userId with query options.
     */
    public function sendMessageToUserWithOptions(
        int $userId,
        NewMessageBody $body,
        SendMessageOptions $options
    ): Message {
        return $this->sendMessage(['user_id' => $userId], $body, $options);
    }

    /** Convenience: send a plain-text message to a chat by chatId. */
    public function sendTextToChat(int $chatId, string $text): Message
    {
        return $this->sendMessageToChat($chatId, NewMessageBody::text($text));
    }

    /** Convenience: send a plain-text message to a user by global MAX userId. */
    public function sendTextToUser(int $userId, string $text): Message
    {
        return $this->sendMessageToUser($userId, NewMessageBody::text($text));
    }

    /** Convenience: send a Markdown-formatted message to a chat by chatId. */
    public function sendMarkdownToChat(int $chatId, string $text): Message
    {
        return $this->sendMessageToChat($chatId, NewMessageBody::text($text)->withFormat('markdown'));
    }

    /** Convenience: send a Markdown-formatted message to a user by global MAX userId. */
    public function sendMarkdownToUser(int $userId, string $text): Message
    {
        return $this->sendMessageToUser($userId, NewMessageBody::text($text)->withFormat('markdown'));
    }

    /** Convenience: send an HTML-formatted message to a chat by chatId. */
    public function sendHtmlToChat(int $chatId, string $text): Message
    {
        return $this->sendMessageToChat($chatId, NewMessageBody::text($text)->withFormat(MessageFormat::HTML));
    }

    /** Convenience: send an HTML-formatted message to a user by global MAX userId. */
    public function sendHtmlToUser(int $userId, string $text): Message
    {
        return $this->sendMessageToUser($userId, NewMessageBody::text($text)->withFormat(MessageFormat::HTML));
    }

    /** Send arbitrary-length plain text as consecutive 4000-character messages. */
    public function sendLongTextToChat(int $chatId, string $text): array
    {
        return $this->sendLongFormattedTextToChat($chatId, $text, null);
    }

    /** Send arbitrary-length formatted text as consecutive 4000-character messages. */
    public function sendLongFormattedTextToChat(int $chatId, string $text, ?string $format): array
    {
        $messages = [];
        foreach (self::splitMessageText($text, 4000) as $part) {
            $body = NewMessageBody::text($part);
            if ($format !== null) {
                $body->withFormat($format);
            }
            $messages[] = $this->sendMessageToChat($chatId, $body);
        }

        return $messages;
    }

    /**
     * POST /messages — Shared sender for chat_id and user_id recipients.
     *
     * MAX returns either a direct Message payload or {"message": {...}};
     * parseMessage() normalizes both shapes.
     */
    private function sendMessage(array $recipientQuery, NewMessageBody $body, ?SendMessageOptions $options = null): Message
    {
        $body->validate();
        if (isset($recipientQuery['chat_id'])) {
            $this->acquireMessageLimit('send', 'chat:' . (string) $recipientQuery['chat_id']);
        } else {
            $this->acquireMessageLimit('send', 'user:' . (string) $recipientQuery['user_id']);
        }
        if ($options !== null) {
            $recipientQuery = array_merge($recipientQuery, $options->toQueryArray());
        }

        return $this->parseMessage(
            $this->post('/messages', $body->toArray(), $recipientQuery)
        );
    }

    /** PUT /messages — Edit an existing message. */
    public function editMessage(string $messageId, NewMessageBody $body): SimpleResult
    {
        $body->validate();
        $this->acquireMessageLimit('edit', $messageId);

        return SimpleResult::fromArray(
            $this->put('/messages', $body->toArray(), ['message_id' => $messageId])
        );
    }

    /** DELETE /messages — Delete a message. */
    public function deleteMessage(string $messageId): SimpleResult
    {
        $this->acquireMessageLimit('delete', $messageId);

        return SimpleResult::fromArray(
            $this->delete('/messages', ['message_id' => $messageId])
        );
    }

    /** GET /messages/{messageId} — Get a single message by ID. */
    public function getMessage(string $messageId): Message
    {
        self::requireNonEmptyId('message_id', $messageId);

        return $this->parseMessage($this->get('/messages/' . self::percentEncodePathSegment($messageId)));
    }

    /**
     * GET /messages — Получить сообщения чата с прежними границами `from` и `to`.
     *
     * Для пагинации `before`/`after` используйте `getMessagesWithOptions()`.
     */
    public function getMessages(int $chatId, ?int $count = null, ?int $from = null, ?int $to = null): MessageList
    {
        return $this->getMessagePage(['chat_id' => $chatId], new GetMessagesOptions($count), $from, $to);
    }

    /**
     * GET /messages — Получить сообщения по ID с прежними границами `from` и `to`.
     *
     * @param string[] $messageIds
     */
    public function getMessagesByIds(array $messageIds, ?int $count = null, ?int $from = null, ?int $to = null): MessageList
    {
        return $this->getMessagePage(['message_ids' => implode(',', $messageIds)], new GetMessagesOptions($count), $from, $to);
    }

    /** GET /messages — Получить страницу сообщений чата с границами `before`/`after`. */
    public function getMessagesWithOptions(int $chatId, ?GetMessagesOptions $options = null): MessageList
    {
        return $this->getMessagePage(['chat_id' => $chatId], $options ?? new GetMessagesOptions());
    }

    /**
     * GET /messages — Получить сообщения по ID с актуальными параметрами пагинации.
     *
     * @param string[] $messageIds
     */
    public function getMessagesByIdsWithOptions(array $messageIds, ?GetMessagesOptions $options = null): MessageList
    {
        return $this->getMessagePage(['message_ids' => implode(',', $messageIds)], $options ?? new GetMessagesOptions());
    }

    /** Собрать параметры получения сообщений по чату или списку ID. */
    private function getMessagePage(
        array $address,
        GetMessagesOptions $options,
        ?int $from = null,
        ?int $to = null
    ): MessageList {
        $query = $address + $options->toQueryArray() + array_filter(
            ['from' => $from, 'to' => $to],
            static fn(?int $value): bool => $value !== null
        );

        return MessageList::fromArray($this->get('/messages', $query));
    }

    /** GET /videos/{videoToken} — Get video metadata and playback URLs. */
    public function getVideo(string $videoToken): VideoInfo
    {
        return VideoInfo::fromArray($this->get("/videos/{$videoToken}"));
    }

    /** POST /answers — Respond to an inline button callback. */
    public function answerCallback(AnswerCallbackBody $body): SimpleResult
    {
        return $this->answerCallbackWithOptions($body, new AnswerCallbackOptions());
    }

    /** POST /answers — Ответить на нажатие кнопки с настройкой предпросмотра ссылок. */
    public function answerCallbackWithOptions(AnswerCallbackBody $body, AnswerCallbackOptions $options): SimpleResult
    {
        if ($body->message !== null) {
            $body->message->validate();
        }
        $this->acquireMessageLimit('callback', $body->callbackId);

        $query = ['callback_id' => $body->callbackId] + $options->toQueryArray();

        return SimpleResult::fromArray($this->post('/answers', $body->toArray(), $query));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Комментарии
    // ─────────────────────────────────────────────────────────────────────────

    /** GET /messages/{messageId}/comments — Боту нужны права администратора `read_all_messages` в канале. */
    public function getComments(string $messageId, ?GetCommentsOptions $options = null): CommentList
    {
        self::requireNonEmptyId('message_id', $messageId);
        $query = $options !== null ? $options->toQueryArray() : [];

        return CommentList::fromArray($this->get(
            '/messages/' . self::percentEncodePathSegment($messageId) . '/comments',
            $query
        ));
    }

    /** GET /messages/{messageId}/comments/{commentId} — Get one comment. */
    public function getComment(string $messageId, string $commentId): CommentMessage
    {
        self::requireNonEmptyId('message_id', $messageId);
        self::requireNonEmptyId('comment_id', $commentId);

        return CommentMessage::fromArray($this->get(
            '/messages/' . self::percentEncodePathSegment($messageId)
            . '/comments/' . self::percentEncodePathSegment($commentId)
        ));
    }

    /** POST /messages/{messageId}/comments — Add a comment to a channel post. */
    public function createComment(
        string $messageId,
        NewCommentBody $body,
        ?bool $disableLinkPreview = null
    ): CommentMessage {
        self::requireNonEmptyId('message_id', $messageId);
        $body->validate();
        $this->acquireMessageLimit('comment', $messageId);
        $query = [];
        if ($disableLinkPreview !== null) {
            $query['disable_link_preview'] = $disableLinkPreview ? 'true' : 'false';
        }

        return CommentMessage::fromArray($this->post(
            '/messages/' . self::percentEncodePathSegment($messageId) . '/comments',
            $body->toArray(),
            $query
        ));
    }

    /** PUT /messages/{messageId}/comments — Edit a comment. */
    public function editComment(string $messageId, string $commentId, NewCommentBody $body): SimpleResult
    {
        self::requireNonEmptyId('message_id', $messageId);
        self::requireNonEmptyId('comment_id', $commentId);
        $body->validate();
        $this->acquireMessageLimit('comment', $messageId);

        return SimpleResult::fromArray($this->put(
            '/messages/' . self::percentEncodePathSegment($messageId) . '/comments',
            $body->toArray(),
            ['comment_id' => $commentId]
        ));
    }

    /** DELETE /messages/{messageId}/comments — Delete a comment. */
    public function deleteComment(string $messageId, string $commentId): SimpleResult
    {
        self::requireNonEmptyId('message_id', $messageId);
        self::requireNonEmptyId('comment_id', $commentId);
        $this->acquireMessageLimit('comment', $messageId);

        return SimpleResult::fromArray($this->delete(
            '/messages/' . self::percentEncodePathSegment($messageId) . '/comments',
            ['comment_id' => $commentId]
        ));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Chats
    // ─────────────────────────────────────────────────────────────────────────

    /** GET /chats/{chatId} — Get info about a specific chat. */
    public function getChat(int $chatId): Chat
    {
        return Chat::fromArray($this->get("/chats/{$chatId}"));
    }

    /**
     * GET /chats/{chatLink} — Get channel info by public link or username.
     *
     * The public MAX API documents this endpoint for channels only. You may
     * pass a full `https://max.ru/...` URL, a channel public name, or a name
     * with a leading `@`.
     */
    public function getChatByLink(string $chatLink): Chat
    {
        $candidates = self::chatLinkCandidates($chatLink);
        if ($candidates === []) {
            throw new MaxException('chat_link is empty');
        }

        $lastError = null;
        foreach ($candidates as $candidate) {
            try {
                return Chat::fromArray($this->get('/chats/' . self::percentEncodePathSegment($candidate)));
            } catch (ApiException $e) {
                if ($e->getStatus() !== 404) {
                    throw $e;
                }
                $lastError = $e;
            }
        }

        $message = 'Chat not found by link';
        if ($lastError !== null) {
            $message = $lastError->getMessage();
        }
        throw new ApiException(
            404,
            null,
            $message . '. Tried variants: ' . implode(', ', $candidates),
            null,
            null,
            $lastError
        );
    }

    /** PATCH /chats/{chatId} — Edit chat title/description. */
    public function editChat(int $chatId, EditChatBody $body): Chat
    {
        return Chat::fromArray($this->patch("/chats/{$chatId}", $body->toArray()));
    }

    /** DELETE /chats/{chatId} — Delete a chat. */
    public function deleteChat(int $chatId): SimpleResult
    {
        return SimpleResult::fromArray($this->delete("/chats/{$chatId}"));
    }

    /**
     * POST /chats/{chatId}/actions — Send a bot action (e.g. "typing_on").
     *
     * Valid values: "typing_on", "sending_photo", "sending_video",
     * "sending_audio", "sending_file", "mark_seen".
     *
     * Live MAX tests confirm that the group-chat typing indicator is visible
     * for "typing_on" in current clients.
     */
    public function sendAction(int $chatId, string $action): SimpleResult
    {
        return SimpleResult::fromArray(
            $this->post("/chats/{$chatId}/actions", ['action' => $action])
        );
    }

    /** POST /chats/{chatId}/actions — Send a typed sender action value. */
    public function sendSenderAction(int $chatId, string $action): SimpleResult
    {
        return $this->sendAction($chatId, $action);
    }

    /** Convenience: request a typing indicator. */
    public function sendTypingOn(int $chatId): SimpleResult
    {
        return $this->sendSenderAction($chatId, SenderAction::TYPING_ON);
    }

    /** Convenience: request an image sending indicator. */
    public function sendSendingImage(int $chatId): SimpleResult
    {
        return $this->sendSenderAction($chatId, SenderAction::SENDING_IMAGE);
    }

    /** Convenience: request a video sending indicator. */
    public function sendSendingVideo(int $chatId): SimpleResult
    {
        return $this->sendSenderAction($chatId, SenderAction::SENDING_VIDEO);
    }

    /** Convenience: request an audio sending indicator. */
    public function sendSendingAudio(int $chatId): SimpleResult
    {
        return $this->sendSenderAction($chatId, SenderAction::SENDING_AUDIO);
    }

    /** Convenience: request a file sending indicator. */
    public function sendSendingFile(int $chatId): SimpleResult
    {
        return $this->sendSenderAction($chatId, SenderAction::SENDING_FILE);
    }

    /** Convenience: mark a group chat as seen. */
    public function markSeen(int $chatId): SimpleResult
    {
        return $this->sendSenderAction($chatId, SenderAction::MARK_SEEN);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Pinned messages
    // ─────────────────────────────────────────────────────────────────────────

    /** GET /chats/{chatId}/pin — Get the pinned message. */
    public function getPinnedMessage(int $chatId): PinnedMessage
    {
        return PinnedMessage::fromArray($this->get("/chats/{$chatId}/pin"));
    }

    /** PUT /chats/{chatId}/pin — Pin a message. */
    public function pinMessage(int $chatId, PinMessageBody $body): SimpleResult
    {
        return SimpleResult::fromArray($this->put("/chats/{$chatId}/pin", $body->toArray()));
    }

    /** DELETE /chats/{chatId}/pin — Unpin the pinned message. */
    public function unpinMessage(int $chatId): SimpleResult
    {
        return SimpleResult::fromArray($this->delete("/chats/{$chatId}/pin"));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Chat members
    // ─────────────────────────────────────────────────────────────────────────

    /** GET /chats/{chatId}/members */
    public function getMembers(int $chatId, ?int $count = null, ?int $marker = null): ChatMembersList
    {
        $q = [];
        if ($count  !== null) { $q['count']  = $count;  }
        if ($marker !== null) { $q['marker'] = $marker; }
        return ChatMembersList::fromArray($this->get("/chats/{$chatId}/members", $q));
    }

    /**
     * GET /chats/{chatId}/members — Get selected chat members by user IDs.
     *
     * @param int[] $userIds
     */
    public function getMembersByIds(int $chatId, array $userIds): ChatMembersList
    {
        return ChatMembersList::fromArray(
            $this->get("/chats/{$chatId}/members", ['user_ids' => implode(',', $userIds)])
        );
    }

    /**
     * POST /chats/{chatId}/members — Добавить участников. MAX ограничивает доступ к методу.
     *
     * Обрабатывайте `ApiException` и проверяйте `failedUserIds` и `failedUserDetails`
     * для отдельных пользователей даже в успешном ответе.
     *
     * @param int[] $userIds
     */
    public function addMembers(int $chatId, array $userIds): SimpleResult
    {
        return SimpleResult::fromArray(
            $this->post("/chats/{$chatId}/members", ['user_ids' => $userIds])
        );
    }

    /** DELETE /chats/{chatId}/members — Remove a member. */
    public function removeMember(int $chatId, int $userId): SimpleResult
    {
        return $this->removeMemberWithOptions($chatId, $userId, new RemoveMemberOptions());
    }

    /** DELETE /chats/{chatId}/members — Remove a member with query options. */
    public function removeMemberWithOptions(int $chatId, int $userId, RemoveMemberOptions $options): SimpleResult
    {
        $q = array_merge(['user_id' => $userId], $options->toQueryArray());

        return SimpleResult::fromArray($this->delete("/chats/{$chatId}/members", $q));
    }

    /** GET /chats/{chatId}/members/admins — Get admins. */
    public function getAdmins(int $chatId): ChatMembersList
    {
        return ChatMembersList::fromArray($this->get("/chats/{$chatId}/members/admins"));
    }

    /**
     * POST /chats/{chatId}/members/admins — Grant administrator rights.
     *
     * @param ChatAdmin[] $admins
     */
    public function addAdmins(int $chatId, array $admins): SimpleResult
    {
        return SimpleResult::fromArray(
            $this->post("/chats/{$chatId}/members/admins", [
                'admins' => array_map(static fn(ChatAdmin $admin) => $admin->toArray(), $admins),
            ])
        );
    }

    /** DELETE /chats/{chatId}/members/admins/{userId} — Revoke administrator rights. */
    public function removeAdmin(int $chatId, int $userId): SimpleResult
    {
        return SimpleResult::fromArray($this->delete("/chats/{$chatId}/members/admins/{$userId}"));
    }

    /** GET /chats/{chatId}/members/me — Get the bot's own membership info. */
    public function getMyMembership(int $chatId): ChatMember
    {
        return ChatMember::fromArray($this->get("/chats/{$chatId}/members/me"));
    }

    /** DELETE /chats/{chatId}/members/me — Leave a chat. */
    public function leaveChat(int $chatId): SimpleResult
    {
        return SimpleResult::fromArray($this->delete("/chats/{$chatId}/members/me"));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Subscriptions (Webhook)
    // ─────────────────────────────────────────────────────────────────────────

    /** GET /subscriptions — List current webhook subscriptions. */
    public function getSubscriptions(): SubscriptionList
    {
        return SubscriptionList::fromArray($this->get('/subscriptions'));
    }

    /** POST /subscriptions — Register a webhook URL. */
    public function subscribe(SubscribeBody $body): SimpleResult
    {
        return SimpleResult::fromArray($this->post('/subscriptions', $body->toArray()));
    }

    /** DELETE /subscriptions — Unsubscribe a webhook URL. */
    public function unsubscribe(string $url): SimpleResult
    {
        return SimpleResult::fromArray($this->delete('/subscriptions', ['url' => $url]));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Long polling
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * GET /updates — Poll for new updates once.
     *
     * @param int|null $marker  Offset from the previous call; pass null for the first call.
     * @param int|null $timeout Long-poll wait time in seconds (max 90).
     * @param int|null $limit   Maximum number of updates to return.
     */
    public function getUpdates(?int $marker = null, ?int $timeout = null, ?int $limit = null): UpdatesResponse
    {
        $q = $this->updatesQuery($marker, $timeout, $limit);
        return UpdatesResponse::fromArray($this->get('/updates', $q));
    }

    /**
     * GET /updates — Poll for selected update types once.
     *
     * @param string[] $types MAX update type names, e.g. `message_created`.
     */
    public function getUpdatesWithTypes(
        ?int $marker = null,
        ?int $timeout = null,
        ?int $limit = null,
        array $types = []
    ): UpdatesResponse {
        $q = $this->updatesQuery($marker, $timeout, $limit, $types);

        return UpdatesResponse::fromArray($this->get('/updates', $q));
    }

    /**
     * GET /updates — Poll for raw JSON updates once.
     *
     * @param int|null $marker  Offset from the previous call.
     * @param int|null $timeout Long-poll wait time in seconds.
     * @param int|null $limit   Maximum number of updates to return.
     */
    public function getUpdatesRaw(?int $marker = null, ?int $timeout = null, ?int $limit = null): RawUpdatesResponse
    {
        $q = $this->updatesQuery($marker, $timeout, $limit);
        return RawUpdatesResponse::fromArray($this->get('/updates', $q));
    }

    /**
     * GET /updates — Poll raw JSON for selected update types once.
     *
     * @param string[] $types MAX update type names, e.g. `message_callback`.
     */
    public function getUpdatesRawWithTypes(
        ?int $marker = null,
        ?int $timeout = null,
        ?int $limit = null,
        array $types = []
    ): RawUpdatesResponse {
        $q = $this->updatesQuery($marker, $timeout, $limit, $types);

        return RawUpdatesResponse::fromArray($this->get('/updates', $q));
    }

    /**
     * Build GET /updates query parameters.
     *
     * @param string[] $types
     */
    private function updatesQuery(?int $marker, ?int $timeout, ?int $limit, array $types = []): array
    {
        $q = [];
        if ($marker  !== null) { $q['marker']  = $marker;  }
        if ($timeout !== null) { $q['timeout']  = $timeout; }
        if ($limit   !== null) { $q['limit']    = $limit;   }
        if ($types !== []) {
            $typesValue = implode(',', $types);
            if ($typesValue !== '') {
                $q['types'] = $typesValue;
            }
        }

        return $q;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // File uploads
    // ─────────────────────────────────────────────────────────────────────────

    /** POST /uploads — Получить подписанный URL; временные сбои обрабатывает `RetryPolicy`. */
    public function getUploadUrl(string $type): UploadEndpoint
    {
        self::validateUploadType($type);

        return UploadEndpoint::fromArray($this->post('/uploads', [], ['type' => $type]));
    }

    /**
     * Full two-step file upload.
     *
     * Step 1: POST /uploads?type=<type>  → get upload URL (and pre-issued token for video/audio).
     * Step 2: POST <url> multipart/form-data → upload the file.
     *
     * Returns the attachment token to use in NewAttachment.
     *
     * MAX can return a token from the upload endpoint response, from the
     * multipart upload response, or for images as a `photos` token map. This
     * method accepts all forms and returns the first usable token.
     *
     * @param string $type     One of UploadType::IMAGE | VIDEO | AUDIO | FILE.
     * @param string $path     Path to a local file.
     * @param string $filename Filename sent in the multipart form.
     * @param string $mime     MIME type, e.g. "image/jpeg", "video/mp4".
     */
    public function uploadFile(string $type, string $path, string $filename, string $mime): string
    {
        return $this->uploadFileWithOptions($type, $path, $filename, $mime, new UploadOptions());
    }

    /** Upload a file with explicit progress, cancellation, timeout, and chunk controls. */
    public function uploadFileWithOptions(
        string $type,
        string $path,
        string $filename,
        string $mime,
        UploadOptions $options
    ): string {
        [$endpoint, $body] = $this->uploadFileBody($type, $path, $filename, $mime, $options);

        return $this->tokenFromUploadResponse($endpoint, $body, $type);
    }

    /**
     * Like uploadFile(), but accepts raw bytes instead of a file path.
     *
     * @param string $bytes Raw binary content.
     */
    public function uploadBytes(string $type, string $bytes, string $filename, string $mime): string
    {
        [$endpoint, $body] = $this->uploadBytesBody($type, $bytes, $filename, $mime);

        return $this->tokenFromUploadResponse($endpoint, $body, $type);
    }

    /** Upload an image from disk and send it to a chat. */
    public function sendImageToChat(
        int $chatId,
        string $path,
        string $filename,
        string $mime,
        ?string $text = null
    ): Message {
        return $this->uploadFileAndSend('chat', $chatId, UploadType::IMAGE, $path, $filename, $mime, $text);
    }

    /** Upload a video from disk and send it to a chat. */
    public function sendVideoToChat(
        int $chatId,
        string $path,
        string $filename,
        string $mime,
        ?string $text = null
    ): Message {
        return $this->uploadFileAndSend('chat', $chatId, UploadType::VIDEO, $path, $filename, $mime, $text);
    }

    /** Upload an audio file from disk and send it to a chat. */
    public function sendAudioToChat(
        int $chatId,
        string $path,
        string $filename,
        string $mime,
        ?string $text = null
    ): Message {
        return $this->uploadFileAndSend('chat', $chatId, UploadType::AUDIO, $path, $filename, $mime, $text);
    }

    /** Upload a generic file from disk and send it to a chat. */
    public function sendFileToChat(
        int $chatId,
        string $path,
        string $filename,
        string $mime,
        ?string $text = null
    ): Message {
        return $this->uploadFileAndSend('chat', $chatId, UploadType::FILE, $path, $filename, $mime, $text);
    }

    /** Upload an image from disk and send it to a user. */
    public function sendImageToUser(
        int $userId,
        string $path,
        string $filename,
        string $mime,
        ?string $text = null
    ): Message {
        return $this->uploadFileAndSend('user', $userId, UploadType::IMAGE, $path, $filename, $mime, $text);
    }

    /** Upload a video from disk and send it to a user. */
    public function sendVideoToUser(
        int $userId,
        string $path,
        string $filename,
        string $mime,
        ?string $text = null
    ): Message {
        return $this->uploadFileAndSend('user', $userId, UploadType::VIDEO, $path, $filename, $mime, $text);
    }

    /** Upload an audio file from disk and send it to a user. */
    public function sendAudioToUser(
        int $userId,
        string $path,
        string $filename,
        string $mime,
        ?string $text = null
    ): Message {
        return $this->uploadFileAndSend('user', $userId, UploadType::AUDIO, $path, $filename, $mime, $text);
    }

    /** Upload a generic file from disk and send it to a user. */
    public function sendFileToUser(
        int $userId,
        string $path,
        string $filename,
        string $mime,
        ?string $text = null
    ): Message {
        return $this->uploadFileAndSend('user', $userId, UploadType::FILE, $path, $filename, $mime, $text);
    }

    /** Upload image bytes and send them to a chat. */
    public function sendImageBytesToChat(
        int $chatId,
        string $bytes,
        string $filename,
        string $mime,
        ?string $text = null
    ): Message {
        return $this->uploadBytesAndSend('chat', $chatId, UploadType::IMAGE, $bytes, $filename, $mime, $text);
    }

    /** Upload video bytes and send them to a chat. */
    public function sendVideoBytesToChat(
        int $chatId,
        string $bytes,
        string $filename,
        string $mime,
        ?string $text = null
    ): Message {
        return $this->uploadBytesAndSend('chat', $chatId, UploadType::VIDEO, $bytes, $filename, $mime, $text);
    }

    /** Upload audio bytes and send them to a chat. */
    public function sendAudioBytesToChat(
        int $chatId,
        string $bytes,
        string $filename,
        string $mime,
        ?string $text = null
    ): Message {
        return $this->uploadBytesAndSend('chat', $chatId, UploadType::AUDIO, $bytes, $filename, $mime, $text);
    }

    /** Upload file bytes and send them to a chat. */
    public function sendFileBytesToChat(
        int $chatId,
        string $bytes,
        string $filename,
        string $mime,
        ?string $text = null
    ): Message {
        return $this->uploadBytesAndSend('chat', $chatId, UploadType::FILE, $bytes, $filename, $mime, $text);
    }

    /** Upload image bytes and send them to a user. */
    public function sendImageBytesToUser(
        int $userId,
        string $bytes,
        string $filename,
        string $mime,
        ?string $text = null
    ): Message {
        return $this->uploadBytesAndSend('user', $userId, UploadType::IMAGE, $bytes, $filename, $mime, $text);
    }

    /** Upload video bytes and send them to a user. */
    public function sendVideoBytesToUser(
        int $userId,
        string $bytes,
        string $filename,
        string $mime,
        ?string $text = null
    ): Message {
        return $this->uploadBytesAndSend('user', $userId, UploadType::VIDEO, $bytes, $filename, $mime, $text);
    }

    /** Upload audio bytes and send them to a user. */
    public function sendAudioBytesToUser(
        int $userId,
        string $bytes,
        string $filename,
        string $mime,
        ?string $text = null
    ): Message {
        return $this->uploadBytesAndSend('user', $userId, UploadType::AUDIO, $bytes, $filename, $mime, $text);
    }

    /** Upload file bytes and send them to a user. */
    public function sendFileBytesToUser(
        int $userId,
        string $bytes,
        string $filename,
        string $mime,
        ?string $text = null
    ): Message {
        return $this->uploadBytesAndSend('user', $userId, UploadType::FILE, $bytes, $filename, $mime, $text);
    }

    /**
     * Upload a local file and send the resulting attachment to a chat or user.
     */
    private function uploadFileAndSend(
        string $recipientType,
        int $recipientId,
        string $uploadType,
        string $path,
        string $filename,
        string $mime,
        ?string $text
    ): Message {
        [$endpoint, $body] = $this->uploadFileBody(
            $uploadType,
            $path,
            $filename,
            $mime,
            new UploadOptions()
        );
        $attachment = $this->attachmentFromUploadResponse($endpoint, $body, $uploadType);

        return $this->sendUploadedAttachment($recipientType, $recipientId, $attachment, $text);
    }

    /**
     * Upload raw bytes and send the resulting attachment to a chat or user.
     */
    private function uploadBytesAndSend(
        string $recipientType,
        int $recipientId,
        string $uploadType,
        string $bytes,
        string $filename,
        string $mime,
        ?string $text
    ): Message {
        [$endpoint, $body] = $this->uploadBytesBody($uploadType, $bytes, $filename, $mime);
        $attachment = $this->attachmentFromUploadResponse($endpoint, $body, $uploadType);

        return $this->sendUploadedAttachment($recipientType, $recipientId, $attachment, $text);
    }

    /**
     * Проверить локальный файл до запроса URL и отправить его потоково или по частям.
     *
     * @return array{UploadEndpoint, string}
     */
    private function uploadFileBody(
        string $type,
        string $path,
        string $filename,
        string $mime,
        UploadOptions $options
    ): array {
        $options->validate();
        self::validateUploadType($type);
        $total = self::validateUploadFile($path, $type);
        self::validateUploadFilename($filename);
        self::validateUploadMime($mime);
        $endpoint = $this->getUploadUrl($type);
        self::validateUploadUrl($endpoint->url);
        $this->throwIfUploadCancelled($options);

        if ($endpoint->token !== null) {
            $this->uploadFileByRanges($endpoint, $path, $filename, $total, $options);
            $body = '';
        } else {
            self::validateMultipartPartHeaders(self::multipartPartHeaders($filename, $mime));
            $body = $this->uploadFileMultipart($endpoint, $path, $filename, $mime, $total, $options);
        }

        return [$endpoint, $body];
    }

    /** Upload a local file as multipart/form-data without loading it into PHP memory. */
    private function uploadFileMultipart(
        UploadEndpoint $endpoint,
        string $path,
        string $filename,
        string $mime,
        int $total,
        UploadOptions $options
    ): string {
        $transfer = null;
        if ($options->needsTransferCallback()) {
            $transfer = static function (
                $unusedHandle,
                float $downloadTotal,
                float $downloaded,
                float $uploadTotal,
                float $uploaded
            ) use ($options, $total): int {
                if ($options->isCancelled()) {
                    return 1;
                }
                if ($uploadTotal > 0.0) {
                    $options->report((int) floor($uploaded / $uploadTotal * $total), $total);
                }

                return 0;
            };
        }

        try {
            $response = $this->http->send(
                'POST',
                $endpoint->url,
                [],
                ['data' => new \CURLFile($path, $mime, $filename)],
                $options->timeoutOr($this->configuration->uploadTimeoutSec),
                $transfer
            );
        } catch (TransportException $error) {
            if ($options->isCancelled()) {
                throw new CancelledException('Upload was cancelled', 0, $error);
            }
            throw $error;
        }

        $body = self::parseUploadResponse($response);
        $options->report($total, $total);

        return $body;
    }

    /** Upload a token-backed file as sequential raw Content-Range chunks. */
    private function uploadFileByRanges(
        UploadEndpoint $endpoint,
        string $path,
        string $filename,
        int $total,
        UploadOptions $options
    ): void {
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new MaxException("Failed to open file: {$path}");
        }

        $offset = 0;
        try {
            while ($offset < $total) {
                $this->throwIfUploadCancelled($options);
                $bytesToRead = min($total - $offset, $options->getChunkSize());
                $chunk = self::readUploadChunk($stream, $bytesToRead, $path);
                $end = $offset + strlen($chunk) - 1;
                $this->uploadRangeChunk($endpoint, $filename, $chunk, $offset, $end, $total, $options);
                $offset = $end + 1;
                $options->report($offset, $total);
            }
        } finally {
            fclose($stream);
        }
    }

    /** Send one resumable chunk, retrying only this chunk after temporary failures. */
    private function uploadRangeChunk(
        UploadEndpoint $endpoint,
        string $filename,
        string $chunk,
        int $offset,
        int $end,
        int $total,
        UploadOptions $options
    ): void {
        $headers = [
            "Content-Disposition: attachment; filename=\"{$filename}\"",
            "Content-Range: bytes {$offset}-{$end}/{$total}",
            'Content-Type: application/x-binary; charset=x-user-defined',
            "X-File-Name: {$filename}",
            'X-Uploading-Mode: parallel',
        ];
        $lastError = null;

        for ($attempt = 0; $attempt < $options->getMaxChunkAttempts(); $attempt++) {
            $this->throwIfUploadCancelled($options);
            $transfer = $options->needsTransferCallback()
                ? static function (
                    $unusedHandle,
                    $downloadTotal,
                    $downloaded,
                    $uploadTotal,
                    $uploaded
                ) use ($options): int {
                    return $options->isCancelled() ? 1 : 0;
                }
                : null;

            try {
                $response = $this->http->send(
                    'POST',
                    $endpoint->url,
                    $headers,
                    $chunk,
                    $options->timeoutOr($this->configuration->uploadTimeoutSec),
                    $transfer
                );
                self::parseUploadResponse($response);
                $lastError = null;
                break;
            } catch (TransportException | ApiException $error) {
                if ($options->isCancelled()) {
                    throw new CancelledException('Upload was cancelled', 0, $error);
                }

                $hasNextAttempt = $attempt + 1 < $options->getMaxChunkAttempts();
                if (!$hasNextAttempt || !self::isRetryableUploadError($error)) {
                    throw $error;
                }
                $lastError = $error;
                $delayMs = $options->getInitialRetryDelayMs() * (2 ** min($attempt, 16));
                $this->sleepOrCancelUpload($delayMs, $options);
            }
        }

        if ($lastError !== null) {
            throw $lastError;
        }
    }

    /**
     * Проверить данные до запроса URL и отправить их как `multipart/form-data`.
     *
     * @return array{UploadEndpoint, string}
     */
    private function uploadBytesBody(string $type, string $bytes, string $filename, string $mime): array
    {
        self::validateUploadType($type);
        self::validateUploadSize(strlen($bytes), $type, 'bytes');
        self::validateUploadFilename($filename);
        self::validateUploadMime($mime);
        $partHeaders = self::multipartPartHeaders($filename, $mime);
        self::validateMultipartPartHeaders($partHeaders);
        $endpoint = $this->getUploadUrl($type);
        self::validateUploadUrl($endpoint->url);

        $boundary = '----MaxoxideBoundary' . bin2hex(random_bytes(8));
        $body = "--{$boundary}\r\n{$partHeaders}{$bytes}\r\n--{$boundary}--\r\n";

        $response = $this->http->send(
            'POST',
            $endpoint->url,
            [
                "Content-Type: multipart/form-data; boundary={$boundary}",
                'Content-Length: ' . strlen($body),
            ],
            $body,
            $this->configuration->uploadTimeoutSec
        );

        return [$endpoint, self::parseUploadResponse($response)];
    }

    /** Return a successful upload body or throw its structured API error. */
    private static function parseUploadResponse(CurlResponse $response): string
    {
        // Отдельная часть возобновляемой загрузки может успешно вернуть пустое тело.
        CurlExecutor::assertApiSuccess($response, json_decode($response->body, true));

        return $response->body;
    }

    /** Return true for upload transport, rate-limit, and temporary server failures. */
    private static function isRetryableUploadError(MaxException $error): bool
    {
        return $error instanceof TransportException
            || ($error instanceof ApiException && ($error->isRateLimited() || $error->isServerError()));
    }

    /** Stop immediately when the caller's cancellation callback requests it. */
    private function throwIfUploadCancelled(UploadOptions $options): void
    {
        if ($options->isCancelled()) {
            throw new CancelledException('Upload was cancelled');
        }
    }

    /** Wait for a chunk retry while checking cancellation at short intervals. */
    private function sleepOrCancelUpload(int $delayMs, UploadOptions $options): void
    {
        $remainingUs = max($delayMs, 0) * 1000;
        while ($remainingUs > 0) {
            $this->throwIfUploadCancelled($options);
            $sleepUs = min($remainingUs, 50000);
            usleep($sleepUs);
            $remainingUs -= $sleepUs;
        }
        $this->throwIfUploadCancelled($options);
    }

    /** Read one exact file chunk or fail when the file changes during upload. */
    private static function readUploadChunk($stream, int $length, string $path): string
    {
        $chunk = '';
        while (strlen($chunk) < $length && !feof($stream)) {
            $part = fread($stream, $length - strlen($chunk));
            if ($part === false) {
                throw new MaxException("Failed to read file: {$path}");
            }
            if ($part === '') {
                break;
            }
            $chunk .= $part;
        }
        if (strlen($chunk) !== $length) {
            throw new MaxException("File changed while it was being uploaded: {$path}");
        }

        return $chunk;
    }

    /** Проверить доступность файла и получить его размер до сетевого запроса. */
    private static function validateUploadFile(string $path, string $type): int
    {
        clearstatcache(true, $path);
        if (!is_file($path)) {
            throw new ValidationException('path', 'value does not point to a file');
        }
        if (!is_readable($path)) {
            throw new ValidationException('path', 'file is not readable');
        }
        $size = filesize($path);
        if ($size === false) {
            throw new MaxException("Failed to read file metadata: {$path}");
        }
        self::validateUploadSize($size, $type, 'path');

        return $size;
    }

    /** Отклонить пустые данные и проверить десятичный лимит MAX для типа вложения. */
    private static function validateUploadSize(int $size, string $type, string $field): void
    {
        $limit = self::UPLOAD_SIZE_LIMITS[$type];
        if ($size === 0) {
            throw new ValidationException($field, 'upload content is empty');
        }
        if ($size < 0) {
            throw new ValidationException($field, 'upload size is outside the PHP integer range');
        }
        if ($size > $limit) {
            throw new ValidationException($field, "size {$size} exceeds the {$limit} byte limit for {$type} uploads");
        }
    }

    /** Проверить имя файла перед отправкой в заголовках и учесть лимит символов MAX. */
    private static function validateUploadFilename(string $filename): void
    {
        if ($filename === '') {
            throw new ValidationException('filename', 'value is empty');
        }
        if (preg_match('/[\x00-\x1F\x7F"\\\\]/', $filename) === 1) {
            throw new ValidationException(
                'filename',
                'must not contain control characters, quotes, or backslashes'
            );
        }
        $characters = preg_match_all('/./us', $filename);
        if ($characters === false) {
            throw new ValidationException('filename', 'must contain valid UTF-8');
        }
        if ($characters > self::MAX_UPLOAD_FILENAME_CHARS) {
            throw new ValidationException('filename', 'must not exceed ' . self::MAX_UPLOAD_FILENAME_CHARS . ' Unicode characters');
        }
    }

    /** Собрать заголовки `multipart`-части в том же виде, в котором их формирует `CURLFile`. */
    private static function multipartPartHeaders(string $filename, string $mime): string
    {
        return "Content-Disposition: form-data; name=\"data\"; filename=\"{$filename}\"\r\n"
            . "Content-Type: {$mime}\r\n\r\n";
    }

    /** Проверить байтовый размер заголовков части с учётом длины имени файла и MIME. */
    private static function validateMultipartPartHeaders(string $headers): void
    {
        if (strlen($headers) > self::MAX_MULTIPART_PART_HEADER_BYTES) {
            throw new ValidationException('filename', 'multipart part headers exceed '
                . self::MAX_MULTIPART_PART_HEADER_BYTES . ' bytes; shorten the filename or MIME type');
        }
    }

    /** Отклонить неподходящий MIME до формирования заголовков части. */
    private static function validateUploadMime(string $mime): void
    {
        $pattern = '~^[A-Za-z0-9][A-Za-z0-9!#$&^_.+\-]*/[A-Za-z0-9][A-Za-z0-9!#$&^_.+\-]*(?:\s*;\s*[^;\x00-\x1F\x7F]+)*$~D';
        if (preg_match('/[\x00-\x1F\x7F]/', $mime) === 1 || preg_match($pattern, $mime) !== 1) {
            throw new ValidationException('mime', 'must be a valid MIME type without control characters');
        }
    }

    /** Validate an absolute signed upload URL without exposing the Bot token. */
    private static function validateUploadUrl(string $url): void
    {
        $parts = parse_url($url);
        $scheme = is_array($parts) && isset($parts['scheme']) ? strtolower((string) $parts['scheme']) : '';
        $host = is_array($parts) && isset($parts['host']) ? strtolower(trim((string) $parts['host'], '[]')) : '';
        $localHosts = ['localhost', '127.0.0.1', '::1'];
        if (!is_array($parts) || $host === '' || ($scheme !== 'https' && !($scheme === 'http' && in_array($host, $localHosts, true)))) {
            throw new InvalidResponseException('Upload URL must use HTTPS unless it targets localhost');
        }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            throw new InvalidResponseException('Upload URL must not contain credentials or a fragment');
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
            throw new InvalidResponseException('Upload URL contains control characters');
        }
    }

    /** Reject values outside the four upload types accepted by MAX. */
    private static function validateUploadType(string $type): void
    {
        if (!isset(self::UPLOAD_SIZE_LIMITS[$type])) {
            throw new ValidationException('type', 'must be image, video, audio, or file');
        }
    }

    /** Build a NewAttachment from a multipart upload response. */
    private function attachmentFromUploadResponse(UploadEndpoint $endpoint, string $body, string $uploadType): NewAttachment
    {
        $response = $this->decodeUploadResponse($body);
        if ($uploadType === UploadType::IMAGE && $response !== null && $response->photos !== null && $response->photos !== []) {
            return NewAttachment::imagePhotos($response->photos);
        }

        $token = $this->tokenFromUploadResponse($endpoint, $body, $uploadType);
        switch ($uploadType) {
            case UploadType::IMAGE:
                $attachment = NewAttachment::image($token);
                break;
            case UploadType::VIDEO:
                $attachment = NewAttachment::video($token);
                break;
            case UploadType::AUDIO:
                $attachment = NewAttachment::audio($token);
                break;
            default:
                $attachment = NewAttachment::file($token);
        }

        return $attachment;
    }

    /** Extract the first usable token from upload endpoint and multipart responses. */
    private function tokenFromUploadResponse(UploadEndpoint $endpoint, string $body, string $uploadType): string
    {
        $response = $this->decodeUploadResponse($body);
        $bodyToken = $response !== null ? $response->token : null;
        $photoToken = $uploadType === UploadType::IMAGE && $response !== null
            ? $this->firstPhotoToken($response)
            : null;
        $token = $bodyToken ?? $photoToken ?? $endpoint->token;

        if ($token === null || $token === '') {
            $message = ($uploadType === UploadType::IMAGE || $uploadType === UploadType::FILE)
                ? 'No token in upload response body or upload endpoint response for image/file'
                : 'No token in upload endpoint response or upload response body for video/audio';
            throw new MaxException($message);
        }

        return $token;
    }

    /** Decode a multipart upload JSON body, returning null for non-object JSON. */
    private function decodeUploadResponse(string $body): ?UploadResponse
    {
        $decoded = json_decode($body, true);
        $response = is_array($decoded) ? UploadResponse::fromArray($decoded) : null;

        return $response;
    }

    /** Return the first token from an image upload photos map. */
    private function firstPhotoToken(UploadResponse $response): ?string
    {
        $token = null;
        if ($response->photos !== null) {
            foreach ($response->photos as $photo) {
                $token = $photo->token;
                break;
            }
        }

        return $token;
    }

    /** Send an already-uploaded attachment, retrying while MAX is still processing it. */
    private function sendUploadedAttachment(
        string $recipientType,
        int $recipientId,
        NewAttachment $attachment,
        ?string $text
    ): Message {
        $body = NewMessageBody::textOpt($text)->withAttachment($attachment);
        $message = $recipientType === 'chat'
            ? $this->sendMessageToChat($recipientId, $body)
            : $this->sendMessageToUser($recipientId, $body);

        return $message;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Bot commands
    // ─────────────────────────────────────────────────────────────────────────

    /** @param BotCommand[] $commands */
    public function setMyCommands(array $commands): BotCommands
    {
        if (count($commands) > 32) {
            throw new ValidationException('commands', 'must not contain more than 32 items');
        }
        foreach ($commands as $command) {
            if (!$command instanceof BotCommand) {
                throw new ValidationException('commands', 'must contain BotCommand instances');
            }
            if ($command->name === '') {
                throw new ValidationException('commands.name', 'value is empty');
            }
        }

        return BotCommands::fromArray(
            $this->patch('/me/commands', ['commands' => array_map(
                static fn(BotCommand $c) => $c->toArray(), $commands
            )])
        );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Internal HTTP helpers
    // ─────────────────────────────────────────────────────────────────────────

    /** Acquire a documented per-operation, per-resource permit. */
    private function acquireMessageLimit(string $operation, string $key): void
    {
        $this->http->getRateLimiters()->acquireRecipient($operation, $key);
    }

    /** Split text by Unicode code points without requiring ext-mbstring. */
    private static function splitMessageText(string $text, int $maxCharacters): array
    {
        if ($maxCharacters < 1) {
            throw new ValidationException('max_characters', 'must be greater than zero');
        }
        if ($text === '') {
            return [''];
        }

        $characters = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if ($characters === false) {
            throw new ValidationException('text', 'must contain valid UTF-8');
        }

        return array_map(static fn(array $chunk): string => implode('', $chunk), array_chunk($characters, $maxCharacters));
    }

    /** Reject an empty identifier before it is inserted into a URL or query. */
    private static function requireNonEmptyId(string $field, string $value): void
    {
        if ($value === '') {
            throw new ValidationException($field, 'value is empty');
        }
    }

    private function get(string $path, array $query = []): array
    {
        return $this->request('GET', $path, [], $query);
    }

    private function post(string $path, array $body = [], array $query = []): array
    {
        return $this->request('POST', $path, $body, $query);
    }

    private function put(string $path, array $body = [], array $query = []): array
    {
        return $this->request('PUT', $path, $body, $query);
    }

    private function patch(string $path, array $body = [], array $query = []): array
    {
        return $this->request('PATCH', $path, $body, $query);
    }

    private function delete(string $path, array $query = []): array
    {
        return $this->request('DELETE', $path, [], $query);
    }

    /** Percent-encode one path segment, preserving MAX usernames with leading @. */
    private static function percentEncodePathSegment(string $value): string
    {
        $encoded = '';
        $length = strlen($value);
        for ($i = 0; $i < $length; $i++) {
            $byte = ord($value[$i]);
            $isSafe = ($byte >= 65 && $byte <= 90)
                || ($byte >= 97 && $byte <= 122)
                || ($byte >= 48 && $byte <= 57)
                || in_array($value[$i], ['-', '.', '_', '~', '@'], true);
            if ($isSafe) {
                $encoded .= $value[$i];
            } else {
                $encoded .= '%' . strtoupper(str_pad(dechex($byte), 2, '0', STR_PAD_LEFT));
            }
        }

        return $encoded;
    }

    /** Extract the last non-empty path segment from max.ru links. */
    private static function maxRuLinkLastSegment(string $chatLink): ?string
    {
        $withoutFragment = explode('#', $chatLink, 2)[0];
        $withoutQuery = rtrim(explode('?', $withoutFragment, 2)[0], '/');
        $prefixes = [
            'https://max.ru/',
            'http://max.ru/',
            'https://www.max.ru/',
            'http://www.max.ru/',
            'max.ru/',
            'www.max.ru/',
        ];
        $segment = null;
        foreach ($prefixes as $prefix) {
            if (strpos($withoutQuery, $prefix) === 0) {
                $path = substr($withoutQuery, strlen($prefix));
                $parts = array_reverse(explode('/', $path));
                foreach ($parts as $part) {
                    if ($part !== '') {
                        $segment = $part;
                        break 2;
                    }
                }
            }
        }

        return $segment;
    }

    /** Append one unique chat-link candidate. */
    private static function pushChatLinkCandidate(array &$candidates, string $value): void
    {
        if ($value !== '' && !in_array($value, $candidates, true)) {
            $candidates[] = $value;
        }
    }

    /** Append direct and @-prefixed channel-name variants. */
    private static function pushChatLinkNameVariants(array &$candidates, string $value): void
    {
        $value = trim(trim($value), '/');
        if ($value === '') {
            return;
        }

        self::pushChatLinkCandidate($candidates, $value);
        if (strpos($value, '@') === 0) {
            self::pushChatLinkCandidate($candidates, substr($value, 1));
        } elseif (strpos($value, '://') === false && strpos($value, '/') === false) {
            self::pushChatLinkCandidate($candidates, '@' . $value);
        }
    }

    /** Build the ordered lookup variants for a public MAX channel link. */
    private static function chatLinkCandidates(string $chatLink): array
    {
        $trimmed = trim($chatLink);
        if ($trimmed === '') {
            return [];
        }

        $direct = rtrim(explode('?', explode('#', $trimmed, 2)[0], 2)[0], '/');
        $candidates = [];
        self::pushChatLinkCandidate($candidates, $direct);
        $username = self::maxRuLinkLastSegment($trimmed);
        if ($username !== null) {
            self::pushChatLinkNameVariants($candidates, $username);
        } else {
            self::pushChatLinkNameVariants($candidates, $direct);
        }

        return $candidates;
    }

    /** Core cURL dispatcher. All public methods route through here. */
    private function request(string $method, string $path, array $body = [], array $query = []): array
    {
        $requestBody = in_array($method, ['POST', 'PUT', 'PATCH'], true) ? $body : null;
        $data = $this->http->request($method, $path, $query, $requestBody);
        if (!is_array($data)) {
            throw new InvalidResponseException('MAX API returned a non-object JSON response');
        }

        return $data;
    }

    /** Replace runtime components with one validated configuration. */
    private function initialize(BotConfiguration $configuration): void
    {
        $this->configuration = $configuration;
        $this->token = $configuration->token;
        $this->timeoutSec = $configuration->requestTimeoutSec;
        $this->http = new CurlExecutor($configuration);
    }

    /** Parse a raw array that could be either a direct Message or a wrapped one. */
    private function parseMessage(array $data): Message
    {
        // Wrapped: {"message": {...}}
        if (isset($data['message']) && is_array($data['message'])) {
            return Message::fromArray($data['message']);
        }
        return Message::fromArray($data);
    }
}
