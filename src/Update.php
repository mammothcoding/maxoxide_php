<?php

declare(strict_types=1);

namespace Maxoxide;

use TypeError;

/**
 * A single update event received from the Max platform via long polling or webhook.
 *
 * Unknown future updates are preserved with their raw JSON instead of failing
 * typed parsing. Existing code can keep reading `$update->type`.
 */
class Update
{
    public string $type;
    public ?int $timestamp;
    public ?string $wireType = null;
    /** @var array<string, mixed>|null */
    public ?array $raw = null;

    // message_created / message_edited / comment_created / comment_edited
    public ?Message $message = null;

    // message_removed / comment_removed
    public ?string $messageId = null;
    public ?int $chatId = null;
    public ?int $userId = null;
    public ?string $postId = null;

    // bot_admin_permissions_changed
    public ?int $botId = null;
    public ?bool $isAdmin = null;
    /** @var string[]|null */
    public ?array $permissions = null;

    // message_callback
    public ?Callback $callback = null;
    public ?string $userLocale = null;

    // message_construction_request / message_constructed
    public ?string $sessionId = null;
    public ?string $data = null;
    /** @var mixed */
    public $input = null;
    public ?ConstructedMessage $constructedMessage = null;

    /** Пользователь события. В актуальном `bot_added` MAX его не передаёт. */
    public ?User $user = null;
    public ?string $payload = null;
    public ?bool $isChannel = null;
    public ?int $inviterId = null;
    public ?int $adminId = null;
    public ?string $title = null;
    public ?int $mutedUntil = null;

    // message_chat_created
    public ?Chat $chat = null;
    public ?string $startPayload = null;

    private function __construct(string $type, ?int $timestamp, ?string $wireType = null)
    {
        $this->type = $type;
        $this->timestamp = $timestamp;
        $this->wireType = $wireType;
    }

    /** Parse a raw associative array into a forward-compatible Update. */
    public static function fromArray(array $d): self
    {
        $wireType = is_string($d['update_type'] ?? null) ? $d['update_type'] : null;
        $timestamp = isset($d['timestamp']) && is_int($d['timestamp']) ? $d['timestamp'] : null;
        $type = $wireType ?? 'unknown';
        $u = new self($type, $timestamp, $wireType);
        $knownTypes = [
            'message_created', 'message_edited', 'message_removed', 'message_callback',
            'comment_created', 'comment_edited', 'comment_removed', 'bot_admin_permissions_changed',
            'message_construction_request', 'message_constructed', 'bot_started', 'bot_added',
            'bot_removed', 'bot_stopped', 'dialog_cleared', 'dialog_muted', 'dialog_unmuted',
            'dialog_removed', 'user_added', 'user_removed', 'chat_title_changed', 'message_chat_created',
        ];
        if ($timestamp === null && in_array($type, $knownTypes, true)) {
            return self::unknown($wireType, null, $d);
        }

        try {
            switch ($type) {
            case 'message_created':
            case 'comment_created':
            case 'comment_edited':
                if (isset($d['message']) && is_array($d['message'])) {
                    $u->message = Message::fromArray($d['message']);
                } else {
                    $u = self::unknown($wireType, $timestamp, $d);
                }
                break;

            case 'message_edited':
                if (isset($d['message']) && is_array($d['message'])) {
                    $u->message = Message::fromArray($d['message']);
                } else {
                    $u = new self('message_edited_missing', $timestamp, $wireType);
                }
                break;

            case 'message_removed':
                if (isset($d['message_id']) && array_key_exists('chat_id', $d) && array_key_exists('user_id', $d)) {
                    $u->messageId = (string) $d['message_id'];
                    $u->chatId = (int) $d['chat_id'];
                    $u->userId = (int) $d['user_id'];
                } else {
                    $u = self::unknown($wireType, $timestamp, $d);
                }
                break;

            case 'comment_removed':
                if (
                    is_string($d['message_id'] ?? null) && is_string($d['post_id'] ?? null)
                    && is_int($d['chat_id'] ?? null) && is_int($d['user_id'] ?? null)
                ) {
                    $u->messageId = $d['message_id'];
                    $u->postId = $d['post_id'];
                    $u->chatId = $d['chat_id'];
                    $u->userId = $d['user_id'];
                } else {
                    $u = self::unknown($wireType, $timestamp, $d);
                }
                break;

            case 'message_callback':
                if (isset($d['callback']) && is_array($d['callback'])) {
                    $u->callback = Callback::fromArray($d['callback']);
                    $u->message = isset($d['message']) && is_array($d['message']) ? Message::fromArray($d['message']) : null;
                    $u->userLocale = isset($d['user_locale']) ? (string) $d['user_locale'] : null;
                } else {
                    $u = self::unknown($wireType, $timestamp, $d);
                }
                break;

            case 'message_construction_request':
                if (
                    isset($d['user'], $d['session_id'])
                    && is_array($d['user'])
                    && array_key_exists('input', $d)
                ) {
                    $u->user = User::fromArray($d['user']);
                    $u->userLocale = isset($d['user_locale']) ? (string) $d['user_locale'] : null;
                    $u->sessionId = (string) $d['session_id'];
                    $u->data = isset($d['data']) ? (string) $d['data'] : null;
                    $u->input = $d['input'];
                } else {
                    $u = self::unknown($wireType, $timestamp, $d);
                }
                break;

            case 'message_constructed':
                if (
                    isset($d['user'], $d['session_id'], $d['message'])
                    && is_array($d['user'])
                    && is_array($d['message'])
                ) {
                    try {
                        $u->user = User::fromArray($d['user']);
                        $u->sessionId = (string) $d['session_id'];
                        $u->constructedMessage = ConstructedMessage::fromArray($d['message']);
                    } catch (InvalidResponseException $error) {
                        $u = self::unknown($wireType, $timestamp, $d);
                    }
                } else {
                    $u = self::unknown($wireType, $timestamp, $d);
                }
                break;

            case 'bot_started':
                if (isset($d['user']) && is_array($d['user']) && array_key_exists('chat_id', $d)) {
                    $u->chatId = (int) $d['chat_id'];
                    $u->user = User::fromArray($d['user']);
                    $u->payload = isset($d['payload']) ? (string) $d['payload'] : null;
                    $u->userLocale = isset($d['user_locale']) ? (string) $d['user_locale'] : null;
                } else {
                    $u = self::unknown($wireType, $timestamp, $d);
                }
                break;

            case 'bot_added':
                $user = $d['user'] ?? null;
                if (
                    is_int($d['chat_id'] ?? null)
                    && (!isset($d['is_channel']) || is_bool($d['is_channel']))
                    && ($user === null || (
                        is_array($user)
                        && is_int($user['user_id'] ?? null)
                        && is_string($user['first_name'] ?? $user['name'] ?? null)
                    ))
                ) {
                    $u->chatId = $d['chat_id'];
                    $u->user = $user !== null ? User::fromArray($user) : null;
                    $u->isChannel = $d['is_channel'] ?? null;
                } else {
                    $u = self::unknown($wireType, $timestamp, $d);
                }
                break;

            case 'bot_removed':
                if (isset($d['user']) && is_array($d['user']) && array_key_exists('chat_id', $d)) {
                    $u->chatId = (int) $d['chat_id'];
                    $u->user = User::fromArray($d['user']);
                    $u->isChannel = isset($d['is_channel']) ? (bool) $d['is_channel'] : null;
                } else {
                    $u = self::unknown($wireType, $timestamp, $d);
                }
                break;

            case 'bot_admin_permissions_changed':
                if (
                    is_int($d['chat_id'] ?? null) && is_int($d['user_id'] ?? null) && is_int($d['bot_id'] ?? null)
                    && is_bool($d['is_channel'] ?? null) && is_bool($d['is_admin'] ?? null)
                ) {
                    $u->chatId = $d['chat_id'];
                    $u->userId = $d['user_id'];
                    $u->botId = $d['bot_id'];
                    $u->isChannel = $d['is_channel'];
                    $u->isAdmin = $d['is_admin'];
                    $u->permissions = self::parsePermissions($d['permissions'] ?? null);
                } else {
                    $u = self::unknown($wireType, $timestamp, $d);
                }
                break;

            case 'bot_stopped':
            case 'dialog_cleared':
            case 'dialog_unmuted':
            case 'dialog_removed':
                if (isset($d['user']) && is_array($d['user']) && array_key_exists('chat_id', $d)) {
                    $u->chatId = (int) $d['chat_id'];
                    $u->user = User::fromArray($d['user']);
                    if ($type === 'bot_stopped') {
                        $u->payload = isset($d['payload']) ? (string) $d['payload'] : null;
                    }
                    $u->userLocale = isset($d['user_locale']) ? (string) $d['user_locale'] : null;
                } else {
                    $u = self::unknown($wireType, $timestamp, $d);
                }
                break;

            case 'dialog_muted':
                if (
                    isset($d['user'])
                    && is_array($d['user'])
                    && array_key_exists('chat_id', $d)
                    && array_key_exists('muted_until', $d)
                ) {
                    $u->chatId = (int) $d['chat_id'];
                    $u->user = User::fromArray($d['user']);
                    $u->mutedUntil = isset($d['muted_until']) ? (int) $d['muted_until'] : null;
                    $u->userLocale = isset($d['user_locale']) ? (string) $d['user_locale'] : null;
                } else {
                    $u = self::unknown($wireType, $timestamp, $d);
                }
                break;

            case 'user_added':
                if (isset($d['user']) && is_array($d['user']) && array_key_exists('chat_id', $d)) {
                    $u->chatId = (int) $d['chat_id'];
                    $u->user = User::fromArray($d['user']);
                    $u->inviterId = isset($d['inviter_id']) ? (int) $d['inviter_id'] : null;
                    $u->isChannel = isset($d['is_channel']) ? (bool) $d['is_channel'] : null;
                } else {
                    $u = self::unknown($wireType, $timestamp, $d);
                }
                break;

            case 'user_removed':
                if (isset($d['user']) && is_array($d['user']) && array_key_exists('chat_id', $d)) {
                    $u->chatId = (int) $d['chat_id'];
                    $u->user = User::fromArray($d['user']);
                    $u->adminId = isset($d['admin_id']) ? (int) $d['admin_id'] : null;
                    $u->isChannel = isset($d['is_channel']) ? (bool) $d['is_channel'] : null;
                } else {
                    $u = self::unknown($wireType, $timestamp, $d);
                }
                break;

            case 'chat_title_changed':
                if (
                    isset($d['user'], $d['title'])
                    && is_array($d['user'])
                    && array_key_exists('chat_id', $d)
                ) {
                    $u->chatId = (int) $d['chat_id'];
                    $u->user = User::fromArray($d['user']);
                    $u->title = isset($d['title']) ? (string) $d['title'] : null;
                } else {
                    $u = self::unknown($wireType, $timestamp, $d);
                }
                break;

            case 'message_chat_created':
                if (isset($d['chat'], $d['message_id']) && is_array($d['chat'])) {
                    $u->chat = Chat::fromArray($d['chat']);
                    $u->messageId = isset($d['message_id']) ? (string) $d['message_id'] : null;
                    $u->startPayload = isset($d['start_payload']) ? (string) $d['start_payload'] : null;
                } else {
                    $u = self::unknown($wireType, $timestamp, $d);
                }
                break;

                default:
                    $u = self::unknown($wireType, $timestamp, $d);
            }
        } catch (InvalidResponseException | TypeError $error) {
            $u = self::unknown($wireType, $timestamp, $d);
        }

        return $u;
    }

    /**
     * Разобрать необязательный список прав, сохраняя неизвестные значения MAX.
     *
     * @param mixed $permissions
     * @return string[]|null
     */
    private static function parsePermissions($permissions): ?array
    {
        if ($permissions !== null) {
            if (!is_array($permissions) || array_values($permissions) !== $permissions) {
                throw new InvalidResponseException('Permissions must be a list of strings');
            }
            foreach ($permissions as $permission) {
                if (!is_string($permission)) {
                    throw new InvalidResponseException('Permissions must be a list of strings');
                }
            }
        }

        return $permissions;
    }

    /** Build an unknown update preserving raw JSON for inspection. */
    private static function unknown(?string $wireType, ?int $timestamp, array $raw): self
    {
        $u = new self($wireType ?? 'unknown', $timestamp, $wireType);
        $u->raw = $raw;

        return $u;
    }

    /** Return the timestamp when one was present. */
    public function timestamp(): ?int
    {
        return $this->timestamp;
    }

    /** Return the timestamp or 0 for unknown updates without one. */
    public function timestampOrDefault(): int
    {
        return $this->timestamp ?? 0;
    }

    /** Return the chat ID carried by this typed update, when available. */
    public function chatId(): ?int
    {
        $chatId = null;

        switch ($this->type) {
            case 'message_created':
            case 'message_edited':
            case 'message_callback':
            case 'comment_created':
            case 'comment_edited':
                if ($this->message !== null) {
                    $chatId = $this->message->chatId();
                }
                break;

            case 'message_removed':
            case 'comment_removed':
            case 'bot_started':
            case 'bot_added':
            case 'bot_removed':
            case 'bot_admin_permissions_changed':
            case 'bot_stopped':
            case 'dialog_cleared':
            case 'dialog_muted':
            case 'dialog_unmuted':
            case 'dialog_removed':
            case 'user_added':
            case 'user_removed':
            case 'chat_title_changed':
                $chatId = $this->chatId;
                break;

            case 'message_chat_created':
                if ($this->chat !== null) {
                    $chatId = $this->chat->chatId;
                }
                break;
        }

        return $chatId;
    }

    /** Return the MAX wire update type, if present. */
    public function updateType(): ?string
    {
        return $this->wireType;
    }

    /** Return raw JSON for unknown updates. */
    public function raw(): ?array
    {
        return $this->raw;
    }
}

/** An inline button callback event. */
class Callback
{
    public string $callbackId;
    public User $user;
    public ?string $payload;
    public int $timestamp;

    public function __construct(string $callbackId, User $user, int $timestamp, ?string $payload = null)
    {
        $this->callbackId = $callbackId;
        $this->user = $user;
        $this->payload = $payload;
        $this->timestamp = $timestamp;
    }

    /** Parse callback data from a MAX update. */
    public static function fromArray(array $d): self
    {
        if (
            !isset($d['callback_id'], $d['user'])
            || !is_array($d['user'])
            || !array_key_exists('timestamp', $d)
        ) {
            throw new InvalidResponseException('Callback is missing callback_id, user, or timestamp');
        }

        return new self(
            (string) $d['callback_id'],
            User::fromArray($d['user']),
            (int) $d['timestamp'],
            isset($d['payload']) ? (string) $d['payload'] : null
        );
    }
}

/** Typed container returned by GET /updates. */
class UpdatesResponse
{
    /** @var Update[] */
    public array $updates;
    public ?int $marker;

    /** @param Update[] $updates */
    public function __construct(array $updates, ?int $marker = null)
    {
        $this->updates = $updates;
        $this->marker = $marker;
    }

    /** Parse a typed updates response. */
    public static function fromArray(array $d): self
    {
        if (!isset($d['updates']) || !is_array($d['updates'])) {
            throw new InvalidResponseException('Updates response is missing updates');
        }

        return new self(
            array_map(static fn(array $u): Update => Update::fromArray($u), $d['updates']),
            isset($d['marker']) ? (int) $d['marker'] : null
        );
    }
}

/** Raw container returned by GET /updates before typed update parsing. */
class RawUpdatesResponse
{
    /** @var array<int, array<string, mixed>> */
    public array $updates;
    public ?int $marker;

    /** @param array<int, array<string, mixed>> $updates */
    public function __construct(array $updates, ?int $marker = null)
    {
        $this->updates = $updates;
        $this->marker = $marker;
    }

    /** Parse a raw updates response. */
    public static function fromArray(array $d): self
    {
        if (!isset($d['updates']) || !is_array($d['updates'])) {
            throw new InvalidResponseException('Raw updates response is missing updates');
        }

        $updates = [];
        foreach ($d['updates'] as $update) {
            if (is_array($update)) {
                $updates[] = $update;
            }
        }

        return new self($updates, isset($d['marker']) ? (int) $d['marker'] : null);
    }
}
