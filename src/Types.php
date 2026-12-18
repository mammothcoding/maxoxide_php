<?php

declare(strict_types=1);

namespace Maxoxide;

// ---------------------------------------------------------------------------
// String value sets
// ---------------------------------------------------------------------------

/** Chat type wire values. Unknown future values are preserved as strings. */
class ChatType
{
    public const DIALOG = 'dialog';
    public const CHAT = 'chat';
    public const CHANNEL = 'channel';
}

/** Chat status wire values. Unknown future values are preserved as strings. */
class ChatStatus
{
    public const ACTIVE = 'active';
    public const REMOVED = 'removed';
    public const LEFT = 'left';
    public const CLOSED = 'closed';
    public const SUSPENDED = 'suspended';
}

/** Message text format values. Omit format for plain text. */
class MessageFormat
{
    public const MARKDOWN = 'markdown';
    public const HTML = 'html';
}

/** Link type values for outgoing message links. */
class LinkType
{
    public const FORWARD = 'forward';
    public const REPLY = 'reply';
}

/** Attachment kind values used by parsed messages and dispatcher filters. */
class AttachmentKind
{
    public const IMAGE = 'image';
    public const VIDEO = 'video';
    public const AUDIO = 'audio';
    public const FILE = 'file';
    public const STICKER = 'sticker';
    public const INLINE_KEYBOARD = 'inline_keyboard';
    public const LOCATION = 'location';
    public const CONTACT = 'contact';
    public const SHARE = 'share';
    public const DATA = 'data';
    public const UNKNOWN = 'unknown';
}

/** Известные типы видео MAX. Новые значения сохраняются как строки. */
class VideoType
{
    public const REGULAR = 'video';
    public const VIDEO_MESSAGE = 'video_message';
}

/** Chat administrator permission values. Unknown future values are preserved as strings. */
class ChatAdminPermission
{
    public const READ_ALL_MESSAGES = 'read_all_messages';
    public const ADD_REMOVE_MEMBERS = 'add_remove_members';
    public const ADD_ADMINS = 'add_admins';
    public const CHANGE_CHAT_INFO = 'change_chat_info';
    public const PIN_MESSAGE = 'pin_message';
    public const WRITE = 'write';
    public const CAN_CALL = 'can_call';
    public const EDIT_LINK = 'edit_link';
    public const POST_EDIT_DELETE_MESSAGE = 'post_edit_delete_message';
    public const EDIT_MESSAGE = 'edit_message';
    public const DELETE_MESSAGE = 'delete_message';
    public const EDIT = 'edit';
    public const DELETE = 'delete';
    public const VIEW_STATS = 'view_stats';
}

/** Sender action values for POST /chats/{chatId}/actions. */
class SenderAction
{
    public const TYPING_ON = 'typing_on';
    public const SENDING_IMAGE = 'sending_photo';
    public const SENDING_VIDEO = 'sending_video';
    public const SENDING_AUDIO = 'sending_audio';
    public const SENDING_FILE = 'sending_file';
    public const MARK_SEEN = 'mark_seen';
}

// ---------------------------------------------------------------------------
// User / Bot info
// ---------------------------------------------------------------------------

/**
 * Represents a Max user or bot.
 *
 * Do not confuse `userId` with `chatId`: one user can appear in different
 * dialogs/groups, each with its own `chatId`.
 */
class User
{
    /** Global MAX user identifier. */
    public int $userId;
    public string $firstName;
    public ?string $lastName = null;
    /** Legacy alias kept for PHP callers that still read `$user->name`. */
    public string $name;
    public ?string $username = null;
    public ?bool $isBot = null;
    public ?int $lastActivityTime = null;
    public ?string $description = null;
    public ?string $avatarUrl = null;
    public ?string $fullAvatarUrl = null;
    /** @var BotCommand[]|null */
    public ?array $commands = null;

    /**
     * @param string|null $lastName Optional MAX profile last name.
     */
    public function __construct(int $userId, string $firstName, ?string $lastName = null)
    {
        $this->userId = $userId;
        $this->firstName = $firstName;
        $this->lastName = $lastName;
        $this->name = $this->displayName();
    }

    /** Parse a MAX user object, accepting both current first_name and legacy name fields. */
    public static function fromArray(array $d): self
    {
        if (!array_key_exists('user_id', $d) || (!array_key_exists('first_name', $d) && !array_key_exists('name', $d))) {
            throw new InvalidResponseException('User is missing user_id or first_name');
        }
        $firstName = isset($d['first_name']) ? (string) $d['first_name'] : (string) $d['name'];
        $u = new self(
            (int) $d['user_id'],
            $firstName,
            isset($d['last_name']) ? (string) $d['last_name'] : null
        );
        $u->name = isset($d['name']) ? (string) $d['name'] : $u->displayName();
        $u->username = isset($d['username']) ? (string) $d['username'] : null;
        $u->isBot = isset($d['is_bot']) ? (bool) $d['is_bot'] : null;
        $u->lastActivityTime = isset($d['last_activity_time']) ? (int) $d['last_activity_time'] : null;
        $u->description = isset($d['description']) ? (string) $d['description'] : null;
        $u->avatarUrl = isset($d['avatar_url']) ? (string) $d['avatar_url'] : null;
        $u->fullAvatarUrl = isset($d['full_avatar_url']) ? (string) $d['full_avatar_url'] : null;
        $u->commands = isset($d['commands']) && is_array($d['commands'])
            ? array_map(static fn(array $c) => BotCommand::fromArray($c), $d['commands'])
            : null;

        return $u;
    }

    /** Return a printable display name from first and last name. */
    public function displayName(): string
    {
        $displayName = $this->firstName;
        if ($this->lastName !== null && $this->lastName !== '') {
            $displayName .= ' ' . $this->lastName;
        }

        return $displayName;
    }
}

/** Information about the current bot returned by GET /me. */
class BotInfo
{
    public int $userId;
    public string $firstName;
    public ?string $lastName = null;
    public ?string $username = null;
    public bool $isBot;
    public ?int $lastActivityTime = null;
    public ?string $description = null;
    public ?string $avatarUrl = null;
    public ?string $fullAvatarUrl = null;
    /** @var BotCommand[]|null */
    public ?array $commands = null;

    /** Create required bot identity fields. */
    public function __construct(int $userId, string $firstName, bool $isBot)
    {
        $this->userId = $userId;
        $this->firstName = $firstName;
        $this->isBot = $isBot;
    }

    /** Parse current-bot information, accepting the legacy name field. */
    public static function fromArray(array $data): self
    {
        if (!array_key_exists('user_id', $data) || !array_key_exists('is_bot', $data)) {
            throw new InvalidResponseException('Bot info is missing user_id or is_bot');
        }
        $firstName = isset($data['first_name'])
            ? (string) $data['first_name']
            : (isset($data['name']) ? (string) $data['name'] : '');
        if ($firstName === '') {
            throw new InvalidResponseException('Bot info is missing first_name');
        }

        $bot = new self((int) $data['user_id'], $firstName, (bool) $data['is_bot']);
        $bot->lastName = isset($data['last_name']) ? (string) $data['last_name'] : null;
        $bot->username = isset($data['username']) ? (string) $data['username'] : null;
        $bot->lastActivityTime = isset($data['last_activity_time']) ? (int) $data['last_activity_time'] : null;
        $bot->description = isset($data['description']) ? (string) $data['description'] : null;
        $bot->avatarUrl = isset($data['avatar_url']) ? (string) $data['avatar_url'] : null;
        $bot->fullAvatarUrl = isset($data['full_avatar_url']) ? (string) $data['full_avatar_url'] : null;
        $bot->commands = isset($data['commands']) && is_array($data['commands'])
            ? array_map(static fn(array $command): BotCommand => BotCommand::fromArray($command), $data['commands'])
            : null;

        return $bot;
    }

    /** Return a user-facing display name. */
    public function displayName(): string
    {
        $displayName = $this->firstName;
        if ($this->lastName !== null && $this->lastName !== '') {
            $displayName .= ' ' . $this->lastName;
        }

        return $displayName;
    }
}

// ---------------------------------------------------------------------------
// Chat
// ---------------------------------------------------------------------------

/** Small image object used by chat icons and media metadata. */
class Image
{
    public string $url;

    public function __construct(string $url)
    {
        $this->url = $url;
    }

    /** Parse an image object from a MAX response. */
    public static function fromArray(array $d): self
    {
        if (!array_key_exists('url', $d)) {
            throw new InvalidResponseException('Image is missing url');
        }

        return new self((string) $d['url']);
    }
}

/** Small thumbnail object used by received media metadata. */
class VideoThumbnail
{
    public ?string $url = null;

    /** Parse a video thumbnail object from a MAX response. */
    public static function fromArray(array $d): self
    {
        $t = new self();
        $t->url = isset($d['url']) ? (string) $d['url'] : null;

        return $t;
    }
}

/**
 * Represents a Max chat (dialog, group, or channel).
 *
 * `chatId` identifies the concrete dialog/group, not the user.
 */
class Chat
{
    public int $chatId;
    public string $type;
    public ?string $status = null;
    public ?string $title = null;
    public ?Image $icon = null;
    /** Legacy convenience alias for `$chat->icon?->url`. */
    public ?string $iconUrl = null;
    public ?int $lastEventTime = null;
    public ?int $participantsCount = null;
    public ?int $ownerId = null;
    /** @var array<string,int>|null map of user_id to join timestamp. */
    public ?array $participants = null;
    public ?bool $isPublic = null;
    public ?string $link = null;
    public ?string $description = null;
    public ?User $dialogWithUser = null;
    public ?int $messagesCount = null;
    public ?string $chatMessageId = null;
    public ?Message $pinnedMessage = null;

    public function __construct(int $chatId, string $type)
    {
        $this->chatId = $chatId;
        $this->type = $type;
    }

    /** Parse a chat object from a MAX response. */
    public static function fromArray(array $d): self
    {
        if (!array_key_exists('chat_id', $d) || !array_key_exists('type', $d)) {
            throw new InvalidResponseException('Chat is missing chat_id or type');
        }

        $c = new self((int) $d['chat_id'], (string) $d['type']);
        $c->status = isset($d['status']) ? (string) $d['status'] : null;
        $c->title = isset($d['title']) ? (string) $d['title'] : null;
        $c->icon = isset($d['icon']) && is_array($d['icon']) ? Image::fromArray($d['icon']) : null;
        $c->iconUrl = $c->icon !== null ? $c->icon->url : null;
        $c->lastEventTime = isset($d['last_event_time']) ? (int) $d['last_event_time'] : null;
        $c->participantsCount = isset($d['participants_count']) ? (int) $d['participants_count'] : null;
        $c->ownerId = isset($d['owner_id']) ? (int) $d['owner_id'] : null;
        if (isset($d['participants']) && is_array($d['participants'])) {
            $c->participants = [];
            foreach ($d['participants'] as $userId => $joinedAt) {
                $c->participants[(string) $userId] = (int) $joinedAt;
            }
        }
        $c->isPublic = isset($d['is_public']) ? (bool) $d['is_public'] : null;
        $c->link = isset($d['link']) ? (string) $d['link'] : null;
        $c->description = isset($d['description']) ? (string) $d['description'] : null;
        $c->dialogWithUser = isset($d['dialog_with_user']) && is_array($d['dialog_with_user'])
            ? User::fromArray($d['dialog_with_user'])
            : null;
        $c->messagesCount = isset($d['messages_count']) ? (int) $d['messages_count'] : null;
        $c->chatMessageId = isset($d['chat_message_id']) ? (string) $d['chat_message_id'] : null;
        $c->pinnedMessage = isset($d['pinned_message']) && is_array($d['pinned_message'])
            ? Message::fromArray($d['pinned_message'])
            : null;

        return $c;
    }
}

/** Body for PATCH /chats/{chatId}. */
class EditChatBody
{
    public ?PhotoAttachmentPayload $icon = null;
    public ?string $title = null;
    public ?string $description = null;
    public ?string $pin = null;
    public ?bool $notify = null;

    /** Serialize this body for the MAX API. */
    public function toArray(): array
    {
        return array_filter([
            'icon' => $this->icon !== null ? $this->icon->toArray() : null,
            'title' => $this->title,
            'description' => $this->description,
            'pin' => $this->pin,
            'notify' => $this->notify,
        ], static fn($v) => $v !== null);
    }
}

// ---------------------------------------------------------------------------
// Chat members and admins
// ---------------------------------------------------------------------------

/** Chat member info from GET /chats/{id}/members. */
class ChatMember
{
    public int $userId;
    public string $firstName;
    public ?string $lastName = null;
    /** Legacy alias kept for PHP callers that still read `$member->name`. */
    public string $name;
    public ?string $username = null;
    public ?string $avatarUrl = null;
    public ?string $fullAvatarUrl = null;
    public ?string $description = null;
    public ?bool $isOwner = null;
    public ?bool $isAdmin = null;
    public ?int $joinTime = null;
    /** @var string[]|null */
    public ?array $permissions = null;
    public ?int $lastActivityTime = null;
    public ?int $lastAccessTime = null;
    public ?bool $isBot = null;
    public ?string $alias = null;

    public function __construct(int $userId, string $firstName, ?string $lastName = null)
    {
        $this->userId = $userId;
        $this->firstName = $firstName;
        $this->lastName = $lastName;
        $this->name = $this->displayName();
    }

    /** Parse a chat member, accepting current first_name and legacy name fields. */
    public static function fromArray(array $d): self
    {
        if (!array_key_exists('user_id', $d) || (!array_key_exists('first_name', $d) && !array_key_exists('name', $d))) {
            throw new InvalidResponseException('Chat member is missing user_id or first_name');
        }
        $firstName = isset($d['first_name']) ? (string) $d['first_name'] : (string) $d['name'];
        $m = new self(
            (int) $d['user_id'],
            $firstName,
            isset($d['last_name']) ? (string) $d['last_name'] : null
        );
        $m->name = isset($d['name']) ? (string) $d['name'] : $m->displayName();
        $m->username = isset($d['username']) ? (string) $d['username'] : null;
        $m->avatarUrl = isset($d['avatar_url']) ? (string) $d['avatar_url'] : null;
        $m->fullAvatarUrl = isset($d['full_avatar_url']) ? (string) $d['full_avatar_url'] : null;
        $m->description = isset($d['description']) ? (string) $d['description'] : null;
        $m->isOwner = isset($d['is_owner']) ? (bool) $d['is_owner'] : null;
        $m->isAdmin = isset($d['is_admin']) ? (bool) $d['is_admin'] : null;
        $m->joinTime = isset($d['join_time']) ? (int) $d['join_time'] : null;
        $m->permissions = isset($d['permissions']) ? array_values((array) $d['permissions']) : null;
        $m->lastActivityTime = isset($d['last_activity_time']) ? (int) $d['last_activity_time'] : null;
        $m->lastAccessTime = isset($d['last_access_time']) ? (int) $d['last_access_time'] : null;
        $m->isBot = isset($d['is_bot']) ? (bool) $d['is_bot'] : null;
        $m->alias = isset($d['alias']) ? (string) $d['alias'] : null;

        return $m;
    }

    /** Return a printable display name from first and last name. */
    public function displayName(): string
    {
        $displayName = $this->firstName;
        if ($this->lastName !== null && $this->lastName !== '') {
            $displayName .= ' ' . $this->lastName;
        }

        return $displayName;
    }
}

/** Response from GET /chats/{id}/members. */
class ChatMembersList
{
    /** @var ChatMember[] */
    public array $members;
    public ?int $marker;

    /** @param ChatMember[] $members */
    public function __construct(array $members, ?int $marker = null)
    {
        $this->members = $members;
        $this->marker = $marker;
    }

    /** Parse a chat members list response. */
    public static function fromArray(array $d): self
    {
        if (!isset($d['members']) || !is_array($d['members'])) {
            throw new InvalidResponseException('Chat member list is missing members');
        }

        return new self(
            array_map(static fn(array $m): ChatMember => ChatMember::fromArray($m), $d['members']),
            isset($d['marker']) ? (int) $d['marker'] : null
        );
    }
}

/** Administrator rights entry for POST /chats/{chatId}/members/admins. */
class ChatAdmin
{
    public int $userId;
    /** @var string[] */
    public array $permissions;
    public ?string $alias;

    /** @param string[] $permissions */
    public function __construct(int $userId, array $permissions, ?string $alias = null)
    {
        $this->userId = $userId;
        $this->permissions = array_values($permissions);
        $this->alias = $alias;
    }

    /** Serialize this admin entry for the MAX API. */
    public function toArray(): array
    {
        $d = [
            'user_id' => $this->userId,
            'permissions' => $this->permissions,
        ];
        if ($this->alias !== null) {
            $d['alias'] = $this->alias;
        }

        return $d;
    }
}

// ---------------------------------------------------------------------------
// Message
// ---------------------------------------------------------------------------

/**
 * Target chat metadata attached to a received message.
 *
 * In private dialogs `chatId` is the dialog ID; `userId` is the peer's global ID.
 */
class Recipient
{
    public int $chatId;
    public string $chatType;
    public ?int $userId;
    public ?string $postId = null;

    public function __construct(int $chatId, string $chatType, ?int $userId = null)
    {
        $this->chatId = $chatId;
        $this->chatType = $chatType;
        $this->userId = $userId;
    }

    /** Parse recipient metadata from a MAX message. */
    public static function fromArray(array $d): self
    {
        if (!array_key_exists('chat_id', $d) || !array_key_exists('chat_type', $d)) {
            throw new InvalidResponseException('Recipient is missing chat_id or chat_type');
        }

        $recipient = new self(
            (int) $d['chat_id'],
            (string) $d['chat_type'],
            isset($d['user_id']) ? (int) $d['user_id'] : null
        );
        $recipient->postId = isset($d['post_id']) ? (string) $d['post_id'] : null;

        return $recipient;
    }
}

/**
 * An attachment inside a received message.
 *
 * MAX may send either `{"type": "...", "payload": {...}}` or a flat object
 * with typed fields directly on the attachment; both forms are accepted.
 */
class Attachment
{
    private const VIDEO_METADATA = ['thumbnail', 'width', 'height', 'duration', 'video_type'];
    private const AUDIO_METADATA = ['transcription'];

    public string $type;
    private bool $unknown = false;
    /** @var array<string, mixed>|null Поля вложения в прежнем объединённом представлении. */
    public ?array $payload = null;
    public ?PhotoAttachmentPayload $photo = null;
    public ?MediaAttachmentPayload $media = null;

    public ?string $url = null;
    public ?string $token = null;
    public ?int $photoId = null;
    public ?VideoThumbnail $thumbnail = null;
    public ?string $videoType = null;
    public ?int $duration = null;
    public ?string $transcription = null;
    public ?string $filename = null;
    public ?int $fileSize = null;
    public ?string $stickerCode = null;
    public ?int $width = null;
    public ?int $height = null;
    /** @var array<int, Button[]> */
    public array $buttons = [];
    public ?float $latitude = null;
    public ?float $longitude = null;
    public ?string $contactName = null;
    public ?int $contactId = null;
    public ?string $vcfInfo = null;
    public ?string $vcfPhone = null;
    public ?string $hash = null;
    public ?User $maxInfo = null;
    public ?string $title = null;
    public ?string $description = null;
    public ?string $imageUrl = null;
    public ?string $data = null;
    /** @var array<string, mixed> */
    public array $raw = [];

    public function __construct(string $type)
    {
        $this->type = $type;
    }

    /** Parse a message attachment with forward-compatible unknown fallback. */
    public static function fromArray(array $d): self
    {
        $type = (string) ($d['type'] ?? AttachmentKind::UNKNOWN);
        $a = new self($type);
        $payload = self::mergedPayload($d);
        foreach (self::topLevelMediaFields($type) as $field) {
            if (array_key_exists($field, $d)) {
                $payload[$field] = $d[$field];
            }
        }
        $a->payload = $payload;

        $malformed = ($type === AttachmentKind::STICKER && !isset($payload['code']))
            || ($type === AttachmentKind::INLINE_KEYBOARD && !isset($payload['buttons']))
            || ($type === AttachmentKind::LOCATION && (!isset($payload['latitude']) || !isset($payload['longitude'])))
            || ($type === AttachmentKind::DATA && !isset($payload['data']));
        if ($malformed) {
            $a->unknown = true;
            $a->raw = $d;

            return $a;
        }

        switch ($type) {
            case AttachmentKind::IMAGE:
            case AttachmentKind::VIDEO:
            case AttachmentKind::AUDIO:
                if ($type === AttachmentKind::IMAGE) {
                    $a->photo = PhotoAttachmentPayload::fromArray($payload);
                } else {
                    $nested = isset($d['payload']) && is_array($d['payload']) ? $d['payload'] : [];
                    $nested += array_intersect_key($payload, ['url' => true, 'token' => true]);
                    $a->media = MediaAttachmentPayload::fromArray(array_diff_key(
                        $nested,
                        array_flip(self::topLevelMediaFields($type))
                    ));
                }
                $a->url = isset($payload['url']) ? (string) $payload['url'] : null;
                $a->token = isset($payload['token']) ? (string) $payload['token'] : null;
                $a->photoId = isset($payload['photo_id']) ? (int) $payload['photo_id'] : null;
                $a->thumbnail = isset($payload['thumbnail']) && is_array($payload['thumbnail'])
                    ? VideoThumbnail::fromArray($payload['thumbnail'])
                    : null;
                $a->width = isset($payload['width']) ? (int) $payload['width'] : null;
                $a->height = isset($payload['height']) ? (int) $payload['height'] : null;
                $a->duration = isset($payload['duration']) ? (int) $payload['duration'] : null;
                $a->transcription = isset($payload['transcription']) ? (string) $payload['transcription'] : null;
                if ($type === AttachmentKind::VIDEO && is_string($payload['video_type'] ?? null)) {
                    $a->videoType = $payload['video_type'];
                }
                break;
            case AttachmentKind::FILE:
                $a->url = isset($payload['url']) ? (string) $payload['url'] : null;
                $a->token = isset($payload['token']) ? (string) $payload['token'] : null;
                $a->filename = isset($payload['filename']) ? (string) $payload['filename'] : null;
                $a->fileSize = isset($payload['size']) ? (int) $payload['size'] : null;
                break;
            case AttachmentKind::STICKER:
                $a->stickerCode = (string) ($payload['code'] ?? '');
                $a->url = isset($payload['url']) ? (string) $payload['url'] : null;
                $a->width = isset($payload['width']) ? (int) $payload['width'] : null;
                $a->height = isset($payload['height']) ? (int) $payload['height'] : null;
                break;
            case AttachmentKind::INLINE_KEYBOARD:
                foreach ((array) ($payload['buttons'] ?? []) as $row) {
                    $a->buttons[] = array_map(
                        static fn(array $b) => Button::fromArray($b),
                        (array) $row
                    );
                }
                break;
            case AttachmentKind::LOCATION:
                $a->latitude = isset($payload['latitude']) ? (float) $payload['latitude'] : null;
                $a->longitude = isset($payload['longitude']) ? (float) $payload['longitude'] : null;
                break;
            case AttachmentKind::CONTACT:
                $a->contactName = isset($payload['name']) ? (string) $payload['name'] : null;
                $a->contactId = isset($payload['contact_id']) ? (int) $payload['contact_id'] : null;
                $a->vcfInfo = isset($payload['vcf_info']) ? (string) $payload['vcf_info'] : null;
                $a->vcfPhone = isset($payload['vcf_phone']) ? (string) $payload['vcf_phone'] : null;
                $a->hash = isset($payload['hash']) ? (string) $payload['hash'] : null;
                if (isset($payload['max_info']) && is_array($payload['max_info'])) {
                    $a->maxInfo = User::fromArray($payload['max_info']);
                } elseif (isset($payload['tam_info']) && is_array($payload['tam_info'])) {
                    $a->maxInfo = User::fromArray($payload['tam_info']);
                }
                break;
            case AttachmentKind::SHARE:
                $a->url = isset($payload['url']) ? (string) $payload['url'] : null;
                $a->token = isset($payload['token']) ? (string) $payload['token'] : null;
                $a->title = isset($payload['title']) ? (string) $payload['title'] : null;
                $a->description = isset($payload['description']) ? (string) $payload['description'] : null;
                $a->imageUrl = isset($payload['image_url']) ? (string) $payload['image_url'] : null;
                break;
            case AttachmentKind::DATA:
                $a->data = isset($payload['data']) ? (string) $payload['data'] : null;
                break;
            default:
                $a->raw = $d;
        }

        return $a;
    }

    /** Вернуть представление MAX с метаданными видео и аудио на верхнем уровне. */
    public function toArray(): array
    {
        if ($this->raw !== []) {
            return $this->raw;
        }

        $type = $this->type;
        $payload = $this->photo !== null ? $this->photo->toArray() : ($this->payload ?? []);
        $metadata = [];
        if ($type === AttachmentKind::VIDEO || $type === AttachmentKind::AUDIO) {
            if ($this->media !== null) {
                $payload = $this->media->toArray();
            }
            $payload = array_diff_key($payload, array_flip(self::topLevelMediaFields($type)));
            $metadata = $type === AttachmentKind::VIDEO ? [
                'thumbnail' => $this->thumbnail !== null ? ['url' => $this->thumbnail->url] : null,
                'width' => $this->width,
                'height' => $this->height,
                'duration' => $this->duration,
                'video_type' => $this->videoType,
            ] : ['transcription' => $this->transcription];
        }

        return ['type' => $type, 'payload' => $payload !== [] ? $payload : (object) []]
            + array_filter($metadata, static fn($value): bool => $value !== null);
    }

    /** Return this attachment's dispatcher kind. */
    public function kind(): string
    {
        if ($this->unknown) {
            return AttachmentKind::UNKNOWN;
        }

        $known = [
            AttachmentKind::IMAGE,
            AttachmentKind::VIDEO,
            AttachmentKind::AUDIO,
            AttachmentKind::FILE,
            AttachmentKind::STICKER,
            AttachmentKind::INLINE_KEYBOARD,
            AttachmentKind::LOCATION,
            AttachmentKind::CONTACT,
            AttachmentKind::SHARE,
            AttachmentKind::DATA,
        ];
        $kind = in_array($this->type, $known, true) ? $this->type : AttachmentKind::UNKNOWN;

        return $kind;
    }

    /** Validate a contact attachment hash against the bot token. */
    public function validateHash(string $accessToken): bool
    {
        $valid = false;
        if ($this->hash !== null && $this->hash !== '' && $this->vcfInfo !== null && $this->vcfInfo !== '' && $accessToken !== '') {
            $expected = hash_hmac('sha256', $this->vcfInfo, $accessToken);
            $valid = hash_equals(strtolower($this->hash), strtolower($expected));
        }

        return $valid;
    }

    /** Extract phone numbers from the VCF payload returned by MAX. */
    public function phonesFromVcf(): array
    {
        $phones = [];
        if ($this->vcfInfo !== null) {
            $lines = explode("\n", str_replace("\r\n", "\n", $this->vcfInfo));
            foreach ($lines as $line) {
                $parts = explode(':', $line, 2);
                $name = strtoupper($parts[0] ?? '');
                if (strpos($name, 'TEL') === 0 && isset($parts[1])) {
                    $phone = preg_replace('/[^0-9+]/', '', $parts[1]);
                    if ($phone !== null && $phone !== '') {
                        $phones[] = $phone;
                    }
                }
            }
        }

        return $phones;
    }

    /** Merge wrapped payload fields with flat attachment fields. */
    private static function mergedPayload(array $d): array
    {
        $payload = isset($d['payload']) && is_array($d['payload']) ? $d['payload'] : [];
        foreach ($d as $key => $value) {
            if ($key !== 'type' && $key !== 'payload' && !array_key_exists($key, $payload)) {
                $payload[$key] = $value;
            }
        }

        return $payload;
    }

    /** @return string[] Поля, которые MAX передаёт вне `payload`. */
    private static function topLevelMediaFields(string $type): array
    {
        return $type === AttachmentKind::VIDEO ? self::VIDEO_METADATA
            : ($type === AttachmentKind::AUDIO ? self::AUDIO_METADATA : []);
    }
}

/** Text markup element returned in received message bodies. */
class MarkupElement
{
    public string $type;
    public ?int $from = null;
    public ?int $length = null;
    public ?string $url = null;
    public ?string $userLink = null;
    public ?int $userId = null;
    /** @var array<string, mixed> */
    public array $raw = [];

    public function __construct(string $type)
    {
        $this->type = $type;
    }

    /** Parse markup with unknown/malformed fallback that preserves raw JSON. */
    public static function fromArray(array $d): self
    {
        $type = isset($d['type']) ? (string) $d['type'] : AttachmentKind::UNKNOWN;
        $from = self::optionalInt($d['from'] ?? null);
        $length = self::optionalInt($d['length'] ?? null);
        $knownSimple = [
            'strong',
            'emphasized',
            'monospaced',
            'strikethrough',
            'underline',
            'heading',
            'highlighted',
            'quote',
        ];
        $m = new self($type);
        $m->raw = $d;

        if ($from !== null && $length !== null) {
            if (in_array($type, $knownSimple, true)) {
                $m->from = $from;
                $m->length = $length;
            } elseif ($type === 'link' && isset($d['url'])) {
                $m->from = $from;
                $m->length = $length;
                $m->url = (string) $d['url'];
            } elseif ($type === 'user_mention') {
                $m->from = $from;
                $m->length = $length;
                $m->userLink = isset($d['user_link']) ? (string) $d['user_link'] : null;
                $m->userId = isset($d['user_id']) ? (int) $d['user_id'] : null;
            } else {
                $m->type = $type !== '' ? $type : AttachmentKind::UNKNOWN;
                $m->from = $from;
                $m->length = $length;
            }
        } else {
            $m->type = $type !== '' ? $type : AttachmentKind::UNKNOWN;
            $m->from = $from;
            $m->length = $length;
        }

        return $m;
    }

    /** Return this markup element kind. */
    public function kind(): string
    {
        return $this->type;
    }

    /** Serialize this markup element back to the MAX wire shape. */
    public function toArray(): array
    {
        $d = $this->raw !== [] ? $this->raw : ['type' => $this->type];
        if ($this->from !== null) {
            $d['from'] = $this->from;
        }
        if ($this->length !== null) {
            $d['length'] = $this->length;
        }
        if ($this->url !== null) {
            $d['url'] = $this->url;
        }
        if ($this->userLink !== null) {
            $d['user_link'] = $this->userLink;
        }
        if ($this->userId !== null) {
            $d['user_id'] = $this->userId;
        }

        return $d;
    }

    /** Convert a numeric JSON field to int when possible. */
    private static function optionalInt($value): ?int
    {
        $intValue = null;
        if (is_int($value)) {
            $intValue = $value;
        } elseif (is_float($value) || (is_string($value) && is_numeric($value))) {
            $intValue = (int) $value;
        }

        return $intValue;
    }
}

/** Body of a received message. */
class MessageBody
{
    public string $mid;
    public int $seq;
    public ?string $text;
    /** @var Attachment[] */
    public array $attachments;
    /** @var MarkupElement[] */
    public array $markup;

    /**
     * @param Attachment[] $attachments
     * @param MarkupElement[] $markup
     */
    public function __construct(string $mid, int $seq, ?string $text = null, array $attachments = [], array $markup = [])
    {
        $this->mid = $mid;
        $this->seq = $seq;
        $this->text = $text;
        $this->attachments = $attachments;
        $this->markup = $markup;
    }

    /** Parse a message body, preserving malformed attachments as unknown where possible. */
    public static function fromArray(array $d): self
    {
        if (!array_key_exists('mid', $d) || !array_key_exists('seq', $d)) {
            throw new InvalidResponseException('Message body is missing mid or seq');
        }

        $atts = [];
        foreach ((array) ($d['attachments'] ?? []) as $raw) {
            if (is_array($raw)) {
                try {
                    $atts[] = Attachment::fromArray($raw);
                } catch (\Throwable $e) {
                    $unknown = new Attachment(AttachmentKind::UNKNOWN);
                    $unknown->raw = $raw;
                    $atts[] = $unknown;
                }
            }
        }
        $markup = [];
        foreach ((array) ($d['markup'] ?? []) as $rawMarkup) {
            if (is_array($rawMarkup)) {
                $markup[] = MarkupElement::fromArray($rawMarkup);
            }
        }

        return new self(
            (string) $d['mid'],
            (int) $d['seq'],
            isset($d['text']) ? (string) $d['text'] : null,
            $atts,
            $markup
        );
    }
}

/** View counters and other message statistics. */
class MessageStat
{
    public ?int $views = null;

    /** Parse message statistics from a MAX response. */
    public static function fromArray(array $d): self
    {
        $stat = new self();
        $stat->views = isset($d['views']) ? (int) $d['views'] : null;

        return $stat;
    }
}

/** Linked message metadata for reply/forward messages. */
class LinkedMessage
{
    public string $type;
    public ?User $sender = null;
    public ?int $chatId = null;
    public ?MessageBody $message = null;

    public function __construct(string $type)
    {
        $this->type = $type;
    }

    /** Parse linked message metadata. */
    public static function fromArray(array $d): self
    {
        $link = new self((string) ($d['type'] ?? ''));
        $link->sender = isset($d['sender']) && is_array($d['sender']) ? User::fromArray($d['sender']) : null;
        $link->chatId = isset($d['chat_id']) ? (int) $d['chat_id'] : null;
        $link->message = isset($d['message']) && is_array($d['message'])
            ? MessageBody::fromArray($d['message'])
            : null;

        return $link;
    }
}

/** Represents a received message. */
class Message
{
    public ?User $sender;
    public Recipient $recipient;
    public int $timestamp;
    public ?LinkedMessage $link = null;
    public MessageBody $body;
    public ?MessageStat $stat = null;
    /** Legacy convenience alias for `$message->stat?->views`. */
    public ?int $statViews = null;
    public ?string $url = null;
    public ?User $constructor = null;

    public function __construct(Recipient $recipient, int $timestamp, MessageBody $body, ?User $sender = null)
    {
        $this->recipient = $recipient;
        $this->timestamp = $timestamp;
        $this->body = $body;
        $this->sender = $sender;
    }

    /** Return the dialog/group/channel chat_id for this message. */
    public function chatId(): int
    {
        return $this->recipient->chatId;
    }

    /** Return this message's MAX message ID. */
    public function messageId(): string
    {
        return $this->body->mid;
    }

    /** Return this message's text, if present. */
    public function text(): ?string
    {
        return $this->body->text;
    }

    /** Return the sender's global MAX user ID, if present. */
    public function senderUserId(): ?int
    {
        $senderUserId = null;
        if ($this->sender !== null) {
            $senderUserId = $this->sender->userId;
        }

        return $senderUserId;
    }

    /** Return true when this message contains at least one attachment. */
    public function hasAttachments(): bool
    {
        return $this->body->attachments !== [];
    }

    /** Parse a message object from a MAX response. */
    public static function fromArray(array $d): self
    {
        if (
            !array_key_exists('timestamp', $d)
            || !isset($d['recipient'], $d['body'])
            || !is_array($d['recipient'])
            || !is_array($d['body'])
        ) {
            throw new InvalidResponseException('Message is missing timestamp, recipient, or body');
        }

        $msg = new self(
            Recipient::fromArray($d['recipient']),
            (int) $d['timestamp'],
            MessageBody::fromArray($d['body']),
            isset($d['sender']) && is_array($d['sender']) ? User::fromArray($d['sender']) : null
        );
        $msg->link = isset($d['link']) && is_array($d['link']) ? LinkedMessage::fromArray($d['link']) : null;
        $msg->stat = isset($d['stat']) && is_array($d['stat']) ? MessageStat::fromArray($d['stat']) : null;
        $msg->statViews = $msg->stat !== null ? $msg->stat->views : null;
        $msg->url = isset($d['url']) ? (string) $d['url'] : null;
        $msg->constructor = isset($d['constructor']) && is_array($d['constructor'])
            ? User::fromArray($d['constructor'])
            : null;

        return $msg;
    }
}

/** Message payload emitted after an interactive construction flow. */
class ConstructedMessage
{
    public ?User $sender;
    public int $timestamp;
    public ?LinkedMessage $link = null;
    public MessageBody $body;

    /** Create a constructed message. */
    public function __construct(int $timestamp, MessageBody $body, ?User $sender = null)
    {
        $this->timestamp = $timestamp;
        $this->body = $body;
        $this->sender = $sender;
    }

    /** Parse a constructed message response. */
    public static function fromArray(array $data): self
    {
        if (!isset($data['body']) || !is_array($data['body']) || !array_key_exists('timestamp', $data)) {
            throw new InvalidResponseException('Constructed message is missing timestamp or body');
        }

        $message = new self(
            (int) $data['timestamp'],
            MessageBody::fromArray($data['body']),
            isset($data['sender']) && is_array($data['sender']) ? User::fromArray($data['sender']) : null
        );
        $message->link = isset($data['link']) && is_array($data['link'])
            ? LinkedMessage::fromArray($data['link'])
            : null;

        return $message;
    }
}

/** Response from GET /messages. */
class MessageList
{
    /** @var Message[] */
    public array $messages;

    /** @param Message[] $messages */
    public function __construct(array $messages)
    {
        $this->messages = $messages;
    }

    /** Parse a message list response. */
    public static function fromArray(array $d): self
    {
        if (!isset($d['messages']) || !is_array($d['messages'])) {
            throw new InvalidResponseException('Message list is missing messages');
        }

        return new self(
            array_map(static fn(array $m): Message => Message::fromArray($m), $d['messages'])
        );
    }
}

/** Параметры пагинации `GET /messages`; метки времени Unix задаются в миллисекундах. */
class GetMessagesOptions
{
    public ?int $count;
    public ?int $before;
    public ?int $after;

    /** Задать размер страницы и необязательные границы по времени. */
    public function __construct(?int $count = null, ?int $before = null, ?int $after = null)
    {
        $this->count = $count;
        $this->before = $before;
        $this->after = $after;
    }

    /** Проверить параметры и включить в запрос только указанные значения. */
    public function toQueryArray(): array
    {
        if ($this->count !== null && ($this->count < 1 || $this->count > 100)) {
            throw new ValidationException('count', 'must be between 1 and 100');
        }
        if ($this->before !== null && $this->before < 0) {
            throw new ValidationException('before', 'must not be negative');
        }
        if ($this->after !== null && $this->after < 0) {
            throw new ValidationException('after', 'must not be negative');
        }

        return array_filter([
            'count' => $this->count,
            'before' => $this->before,
            'after' => $this->after,
        ], static fn(?int $value): bool => $value !== null);
    }
}

/** Text and markup carried by a channel-post comment. */
class CommentMessageBody
{
    public string $mid;
    public int $seq;
    public ?string $text;
    /** @var MarkupElement[] */
    public array $markup;

    /** @param MarkupElement[] $markup */
    public function __construct(string $mid, int $seq, ?string $text = null, array $markup = [])
    {
        $this->mid = $mid;
        $this->seq = $seq;
        $this->text = $text;
        $this->markup = $markup;
    }

    /** Parse a comment body with lossy markup fallback. */
    public static function fromArray(array $data): self
    {
        if (!array_key_exists('mid', $data) || !array_key_exists('seq', $data)) {
            throw new InvalidResponseException('Comment body is missing mid or seq');
        }

        $markup = [];
        foreach ((array) ($data['markup'] ?? []) as $rawMarkup) {
            if (is_array($rawMarkup)) {
                $markup[] = MarkupElement::fromArray($rawMarkup);
            }
        }

        return new self(
            (string) $data['mid'],
            (int) $data['seq'],
            isset($data['text']) ? (string) $data['text'] : null,
            $markup
        );
    }
}

/** Parent-comment metadata attached to a reply. */
class CommentLinkedMessage
{
    public string $type;
    public ?User $sender = null;
    public ?int $chatId = null;
    public ?CommentMessageBody $message = null;

    /** Create linked-comment metadata. */
    public function __construct(string $type)
    {
        $this->type = $type;
    }

    /** Parse linked-comment metadata. */
    public static function fromArray(array $data): self
    {
        $linked = new self((string) ($data['type'] ?? ''));
        $linked->sender = isset($data['sender']) && is_array($data['sender'])
            ? User::fromArray($data['sender'])
            : null;
        $linked->chatId = isset($data['chat_id']) ? (int) $data['chat_id'] : null;
        $linked->message = isset($data['message']) && is_array($data['message'])
            ? CommentMessageBody::fromArray($data['message'])
            : null;

        return $linked;
    }
}

/** A comment attached to a channel post. */
class CommentMessage
{
    public ?User $sender;
    public Recipient $recipient;
    public int $timestamp;
    public ?CommentLinkedMessage $link = null;
    public CommentMessageBody $body;

    /** Create a channel-post comment. */
    public function __construct(Recipient $recipient, int $timestamp, CommentMessageBody $body, ?User $sender = null)
    {
        $this->recipient = $recipient;
        $this->timestamp = $timestamp;
        $this->body = $body;
        $this->sender = $sender;
    }

    /** Parse a comment returned by MAX. */
    public static function fromArray(array $data): self
    {
        if (
            !array_key_exists('timestamp', $data)
            || !isset($data['recipient'], $data['body'])
            || !is_array($data['recipient'])
            || !is_array($data['body'])
        ) {
            throw new InvalidResponseException('Comment is missing timestamp, recipient, or body');
        }

        $comment = new self(
            Recipient::fromArray($data['recipient']),
            (int) $data['timestamp'],
            CommentMessageBody::fromArray($data['body']),
            isset($data['sender']) && is_array($data['sender']) ? User::fromArray($data['sender']) : null
        );
        $comment->link = isset($data['link']) && is_array($data['link'])
            ? CommentLinkedMessage::fromArray($data['link'])
            : null;

        return $comment;
    }
}

/** Page returned by the experimental comments API. */
class CommentList
{
    /** @var CommentMessage[] */
    public array $messages;
    public ?int $marker;

    /** @param CommentMessage[] $messages */
    public function __construct(array $messages, ?int $marker = null)
    {
        $this->messages = $messages;
        $this->marker = $marker;
    }

    /** Parse a comments page. */
    public static function fromArray(array $data): self
    {
        if (!isset($data['messages']) || !is_array($data['messages'])) {
            throw new InvalidResponseException('Comment list is missing messages');
        }

        return new self(
            array_map(static fn(array $comment): CommentMessage => CommentMessage::fromArray($comment), $data['messages']),
            isset($data['marker']) ? (int) $data['marker'] : null
        );
    }
}

/** Filters accepted by GET /messages/{messageId}/comments. */
class GetCommentsOptions
{
    /** @var string[]|null */
    public ?array $commentIds = null;
    public ?int $before = null;
    public ?int $after = null;
    public ?int $count = null;

    /** Validate and serialize comment filters as query parameters. */
    public function toQueryArray(): array
    {
        if ($this->count !== null && ($this->count < 1 || $this->count > 100)) {
            throw new ValidationException('count', 'must be between 1 and 100');
        }
        if (($this->before !== null && $this->before < 0) || ($this->after !== null && $this->after < 0)) {
            throw new ValidationException('timestamp', 'must not be negative');
        }

        $query = [];
        if ($this->commentIds !== null) {
            foreach ($this->commentIds as $commentId) {
                if (!is_string($commentId) || $commentId === '') {
                    throw new ValidationException('comment_ids', 'IDs must not be empty');
                }
            }
            $query['comment_ids'] = implode(',', $this->commentIds);
        }
        if ($this->before !== null) {
            $query['before'] = $this->before;
        }
        if ($this->after !== null) {
            $query['after'] = $this->after;
        }
        if ($this->count !== null) {
            $query['count'] = $this->count;
        }

        return $query;
    }
}

/** Body used to create or edit a comment. */
class NewCommentBody
{
    public ?string $text = null;
    public ?NewMessageLink $link = null;
    public ?string $format = null;

    /** Create a plain-text comment body. */
    public static function text(string $text): self
    {
        $body = new self();
        $body->text = $text;

        return $body;
    }

    /** Make this comment a reply to a parent comment. */
    public function withReplyTo(string $commentId): self
    {
        $this->link = new NewMessageLink(LinkType::REPLY, $commentId);

        return $this;
    }

    /** Set markdown or HTML formatting. */
    public function withFormat(string $format): self
    {
        $this->format = $format;

        return $this;
    }

    /** Validate documented comment constraints. */
    public function validate(): void
    {
        if ($this->text !== null && self::unicodeLength($this->text, 'text') > 4000) {
            throw new ValidationException('text', 'must not exceed 4000 characters');
        }
        if ($this->link !== null && $this->link->type !== LinkType::REPLY) {
            throw new ValidationException('link.type', 'comments only support reply links');
        }
    }

    /** Serialize this comment body for MAX. */
    public function toArray(): array
    {
        $data = [];
        if ($this->text !== null) {
            $data['text'] = $this->text;
        }
        if ($this->link !== null) {
            $data['link'] = $this->link->toArray();
        }
        if ($this->format !== null) {
            $data['format'] = $this->format;
        }

        return $data;
    }

    /** Count Unicode code points without requiring ext-mbstring. */
    private static function unicodeLength(string $value, string $field): int
    {
        $count = preg_match_all('/./us', $value, $unused);
        if ($count === false) {
            throw new ValidationException($field, 'must contain valid UTF-8');
        }

        return $count;
    }
}

// ---------------------------------------------------------------------------
// Keyboard / Buttons
// ---------------------------------------------------------------------------

/**
 * An inline keyboard button.
 *
 * Factory methods cover callback, link, message, open_app, clipboard,
 * request_contact, and request_geo_location buttons.
 */
class Button
{
    public string $type;
    public string $text;
    public ?string $payload = null;
    public ?string $url = null;
    public ?bool $quick = null;
    public ?string $webApp = null;
    public ?int $contactId = null;
    public ?string $chatTitle = null;
    public ?string $chatDescription = null;
    public ?string $startPayload = null;
    public ?int $uuid = null;

    public function __construct(string $type, string $text)
    {
        $this->type = $type;
        $this->text = $text;
    }

    /** Create a callback button. */
    public static function callback(string $text, string $payload): self
    {
        $b = new self('callback', $text);
        $b->payload = $payload;

        return $b;
    }

    /** Create a link button. */
    public static function link(string $text, string $url): self
    {
        $b = new self('link', $text);
        $b->url = $url;

        return $b;
    }

    /** Create a button that sends its text as a user message. */
    public static function message(string $text): self
    {
        return new self('message', $text);
    }

    /** Create an open_app button with an official MAX web_app field. */
    public static function openApp(string $text, string $webApp): self
    {
        return self::openAppFull($text, $webApp);
    }

    /** Create an open_app button with a payload. */
    public static function openAppWithPayload(string $text, string $webApp, string $payload): self
    {
        return self::openAppFull($text, $webApp, $payload);
    }

    /** Create an open_app button with all supported optional fields. */
    public static function openAppFull(
        string $text,
        string $webApp,
        ?string $payload = null,
        ?int $contactId = null
    ): self {
        $b = new self('open_app', $text);
        $b->webApp = $webApp;
        $b->payload = $payload;
        $b->contactId = $contactId;

        return $b;
    }

    /** Создать кнопку копирования текста. Некоторые приложения MAX не отображают её. */
    public static function clipboard(string $text, string $payload): self
    {
        $b = new self('clipboard', $text);
        $b->payload = $payload;

        return $b;
    }

    /** Create a button that requests the user's contact card. */
    public static function requestContact(string $text): self
    {
        return new self('request_contact', $text);
    }

    /** Create a button that requests the user's geo location. */
    public static function requestGeoLocation(string $text, ?bool $quick = null): self
    {
        $b = new self('request_geo_location', $text);
        $b->quick = $quick;

        return $b;
    }

    /** Create a chat button with a required chat title. */
    public static function chat(string $text, string $chatTitle): self
    {
        return self::chatFull($text, $chatTitle);
    }

    /** Create a chat button with all supported optional fields. */
    public static function chatFull(
        string $text,
        string $chatTitle,
        ?string $chatDescription = null,
        ?string $startPayload = null,
        ?int $uuid = null
    ): self {
        $b = new self('chat', $text);
        $b->chatTitle = $chatTitle;
        $b->chatDescription = $chatDescription;
        $b->startPayload = $startPayload;
        $b->uuid = $uuid;

        return $b;
    }

    /** Serialize this button for the MAX API. */
    public function toArray(): array
    {
        $d = ['type' => $this->type, 'text' => $this->text];
        if ($this->payload !== null) {
            $d['payload'] = $this->payload;
        }
        if ($this->url !== null) {
            $d['url'] = $this->url;
        }
        if ($this->quick !== null) {
            $d['quick'] = $this->quick;
        }
        if ($this->webApp !== null && $this->webApp !== '') {
            $d['web_app'] = $this->webApp;
        }
        if ($this->contactId !== null) {
            $d['contact_id'] = $this->contactId;
        }
        if ($this->chatTitle !== null) {
            $d['chat_title'] = $this->chatTitle;
        }
        if ($this->chatDescription !== null) {
            $d['chat_description'] = $this->chatDescription;
        }
        if ($this->startPayload !== null) {
            $d['start_payload'] = $this->startPayload;
        }
        if ($this->uuid !== null) {
            $d['uuid'] = $this->uuid;
        }

        return $d;
    }

    /** Parse a button from a MAX response. */
    public static function fromArray(array $d): self
    {
        $b = new self((string) ($d['type'] ?? 'callback'), (string) ($d['text'] ?? ''));
        $b->payload = isset($d['payload']) ? (string) $d['payload'] : null;
        $b->url = isset($d['url']) ? (string) $d['url'] : null;
        $b->quick = isset($d['quick']) ? (bool) $d['quick'] : null;
        $b->webApp = isset($d['web_app']) ? (string) $d['web_app'] : null;
        $b->contactId = isset($d['contact_id']) ? (int) $d['contact_id'] : null;
        $b->chatTitle = isset($d['chat_title']) ? (string) $d['chat_title'] : null;
        $b->chatDescription = isset($d['chat_description']) ? (string) $d['chat_description'] : null;
        $b->startPayload = isset($d['start_payload']) ? (string) $d['start_payload'] : null;
        $b->uuid = isset($d['uuid']) ? (int) $d['uuid'] : null;

        return $b;
    }

    /** Validate fields required by the documented button kind. */
    public function validate(): void
    {
        if ($this->text === '') {
            throw new ValidationException('button.text', 'value is empty');
        }
        if ($this->type === 'callback' && ($this->payload === null || $this->payload === '')) {
            throw new ValidationException('button.payload', 'value is empty');
        }
        if ($this->type === 'link' && $this->url !== null && self::unicodeLength($this->url) > 2048) {
            throw new ValidationException('button.url', 'must not exceed 2048 characters');
        }
    }

    /** Count Unicode code points for URL validation. */
    private static function unicodeLength(string $value): int
    {
        $count = preg_match_all('/./us', $value, $unused);
        if ($count === false) {
            throw new ValidationException('button.url', 'must contain valid UTF-8');
        }

        return $count;
    }
}

/** An inline keyboard grid. Max allows up to 30 rows and 7 buttons per row. */
class KeyboardPayload
{
    /** @var array<int, Button[]> */
    public array $buttons;

    /** @param array<int, Button[]> $buttons */
    public function __construct(array $buttons = [])
    {
        $this->buttons = $buttons;
    }

    /** Serialize this keyboard for the MAX API. */
    public function toArray(): array
    {
        return [
            'buttons' => array_map(
                static fn(array $row) => array_map(static fn(Button $b) => $b->toArray(), $row),
                $this->buttons
            ),
        ];
    }

    /** Validate keyboard row, width, and button constraints. */
    public function validate(): void
    {
        if (count($this->buttons) > 30) {
            throw new ValidationException('keyboard.buttons', 'must not contain more than 30 rows');
        }

        foreach ($this->buttons as $rowIndex => $row) {
            if (count($row) > 7) {
                throw new ValidationException("keyboard.buttons[{$rowIndex}]", 'must not contain more than 7 buttons');
            }
            $hasWideButton = false;
            foreach ($row as $button) {
                if (!$button instanceof Button) {
                    throw new ValidationException("keyboard.buttons[{$rowIndex}]", 'must contain Button instances');
                }
                if (in_array($button->type, ['link', 'open_app', 'request_geo_location', 'request_contact'], true)) {
                    $hasWideButton = true;
                }
                $button->validate();
            }
            if ($hasWideButton && count($row) > 3) {
                throw new ValidationException(
                    "keyboard.buttons[{$rowIndex}]",
                    'rows with link, open_app, request_geo_location, or request_contact buttons are limited to 3 buttons'
                );
            }
        }
    }
}

// ---------------------------------------------------------------------------
// Outgoing message
// ---------------------------------------------------------------------------

/** One photo token in an image upload `photos` map. */
class PhotoToken
{
    public string $token;
    /** @var array<string, mixed> */
    public array $extra;

    /** @param array<string, mixed> $extra */
    public function __construct(string $token, array $extra = [])
    {
        $this->token = $token;
        $this->extra = $extra;
    }

    /** Parse a photo token from an upload response. */
    public static function fromArray(array $d): self
    {
        if (!array_key_exists('token', $d)) {
            throw new InvalidResponseException('Photo token entry is missing token');
        }

        $extra = $d;
        unset($extra['token']);

        return new self((string) $d['token'], $extra);
    }

    /** Serialize this photo token. */
    public function toArray(): array
    {
        return array_merge(['token' => $this->token], $this->extra);
    }
}

/** Payload for image attachments; supports URL, simple token, or MAX photos map. */
class ImageAttachmentPayload
{
    public ?string $url = null;
    public ?string $token = null;
    /** @var array<string, PhotoToken>|null */
    public ?array $photos = null;

    /** Create an image payload from a simple upload token. */
    public static function token(string $token): self
    {
        $p = new self();
        $p->token = $token;

        return $p;
    }

    /** Create an image payload from a remote image URL. */
    public static function url(string $url): self
    {
        $p = new self();
        $p->url = $url;

        return $p;
    }

    /**
     * Create an image payload from the upload response `photos` map.
     *
     * @param array<string, PhotoToken|array<string, mixed>> $photos
     */
    public static function photos(array $photos): self
    {
        $p = new self();
        $p->photos = [];
        foreach ($photos as $key => $photo) {
            $p->photos[(string) $key] = $photo instanceof PhotoToken ? $photo : PhotoToken::fromArray((array) $photo);
        }

        return $p;
    }

    /** Serialize this image payload for the MAX API. */
    public function toArray(): array
    {
        $d = [];
        if ($this->url !== null) {
            $d['url'] = $this->url;
        }
        if ($this->token !== null) {
            $d['token'] = $this->token;
        }
        if ($this->photos !== null) {
            $d['photos'] = [];
            foreach ($this->photos as $key => $photo) {
                $d['photos'][$key] = $photo->toArray();
            }
        }

        return $d;
    }
}

/** Payload for uploaded video, audio, and file attachments. */
class UploadedToken
{
    public string $token;

    public function __construct(string $token)
    {
        $this->token = $token;
    }

    /** Serialize this uploaded token payload. */
    public function toArray(): array
    {
        return ['token' => $this->token];
    }
}

/** Sticker payload accepted in an outgoing message. */
class StickerAttachmentPayload
{
    public string $code;

    /** Create a sticker payload from a MAX sticker code. */
    public function __construct(string $code)
    {
        $this->code = $code;
    }

    /** Serialize this sticker payload. */
    public function toArray(): array
    {
        return ['code' => $this->code];
    }
}

/** Contact card accepted in an outgoing message. */
class ContactAttachmentPayload
{
    public ?string $name = null;
    public ?int $contactId = null;
    public ?string $vcfInfo = null;
    public ?string $vcfPhone = null;

    /** Serialize this contact payload. */
    public function toArray(): array
    {
        $data = ['name' => $this->name];
        if ($this->contactId !== null) {
            $data['contact_id'] = $this->contactId;
        }
        if ($this->vcfInfo !== null) {
            $data['vcf_info'] = $this->vcfInfo;
        }
        if ($this->vcfPhone !== null) {
            $data['vcf_phone'] = $this->vcfPhone;
        }

        return $data;
    }
}

/** Shared URL or uploaded resource accepted in an outgoing message. */
class ShareAttachmentPayload
{
    public ?string $url = null;
    public ?string $token = null;

    /** Serialize this shared resource payload. */
    public function toArray(): array
    {
        $data = [];
        if ($this->url !== null) {
            $data['url'] = $this->url;
        }
        if ($this->token !== null) {
            $data['token'] = $this->token;
        }

        return $data;
    }
}

/** Attachment to include in an outgoing message. */
class NewAttachment
{
    public string $type;
    /** @var array<string, mixed> */
    public array $payload;
    private bool $flat;

    /** @param array<string, mixed> $payload */
    private function __construct(string $type, array $payload, bool $flat = false)
    {
        $this->type = $type;
        $this->payload = $payload;
        $this->flat = $flat;
    }

    /** Create an inline keyboard attachment. */
    public static function inlineKeyboard(KeyboardPayload $keyboard): self
    {
        return new self(AttachmentKind::INLINE_KEYBOARD, $keyboard->toArray());
    }

    /** Create an image attachment from a simple token. */
    public static function image(string $token): self
    {
        return self::imagePayload(ImageAttachmentPayload::token($token));
    }

    /** Create an image attachment from a remote URL. */
    public static function imageUrl(string $url): self
    {
        return self::imagePayload(ImageAttachmentPayload::url($url));
    }

    /**
     * Create an image attachment from MAX upload `photos`.
     *
     * @param array<string, PhotoToken|array<string, mixed>> $photos
     */
    public static function imagePhotos(array $photos): self
    {
        return self::imagePayload(ImageAttachmentPayload::photos($photos));
    }

    /** Create an image attachment from a prepared image payload. */
    public static function imagePayload(ImageAttachmentPayload $payload): self
    {
        return new self(AttachmentKind::IMAGE, $payload->toArray());
    }

    /** Create a video attachment from an upload token. */
    public static function video(string $token): self
    {
        return new self(AttachmentKind::VIDEO, (new UploadedToken($token))->toArray());
    }

    /** Create an audio attachment from an upload token. */
    public static function audio(string $token): self
    {
        return new self(AttachmentKind::AUDIO, (new UploadedToken($token))->toArray());
    }

    /** Create a file attachment from an upload token. */
    public static function file(string $token): self
    {
        return new self(AttachmentKind::FILE, (new UploadedToken($token))->toArray());
    }

    /** Create a sticker attachment from a MAX sticker code. */
    public static function sticker(string $code): self
    {
        return new self(AttachmentKind::STICKER, (new StickerAttachmentPayload($code))->toArray());
    }

    /** Create a contact card attachment. */
    public static function contact(ContactAttachmentPayload $payload): self
    {
        return new self(AttachmentKind::CONTACT, $payload->toArray());
    }

    /** Create a geographic location attachment. */
    public static function location(float $latitude, float $longitude): self
    {
        return new self(
            AttachmentKind::LOCATION,
            ['latitude' => $latitude, 'longitude' => $longitude],
            true
        );
    }

    /** Create a shared URL or uploaded resource attachment. */
    public static function share(ShareAttachmentPayload $payload): self
    {
        return new self(AttachmentKind::SHARE, $payload->toArray());
    }

    /** Validate required payload fields and coordinate ranges. */
    public function validate(): void
    {
        if ($this->type === AttachmentKind::INLINE_KEYBOARD) {
            $keyboard = new KeyboardPayload($this->payload['buttons'] ?? []);
            foreach ($keyboard->buttons as $rowIndex => $row) {
                foreach ($row as $buttonIndex => $button) {
                    if (is_array($button)) {
                        $keyboard->buttons[$rowIndex][$buttonIndex] = Button::fromArray($button);
                    }
                }
            }
            $keyboard->validate();
        } elseif ($this->type === AttachmentKind::IMAGE) {
            if (!isset($this->payload['url']) && !isset($this->payload['token']) && !isset($this->payload['photos'])) {
                throw new ValidationException('attachments.image.payload', 'url, token, or photos is required');
            }
        } elseif (in_array($this->type, [AttachmentKind::VIDEO, AttachmentKind::AUDIO, AttachmentKind::FILE], true)) {
            if (!isset($this->payload['token']) || $this->payload['token'] === '') {
                throw new ValidationException('attachments.payload.token', 'value is empty');
            }
        } elseif ($this->type === AttachmentKind::STICKER) {
            if (!isset($this->payload['code']) || $this->payload['code'] === '') {
                throw new ValidationException('attachments.sticker.payload.code', 'value is empty');
            }
        } elseif ($this->type === AttachmentKind::LOCATION) {
            $latitude = (float) ($this->payload['latitude'] ?? 1000.0);
            $longitude = (float) ($this->payload['longitude'] ?? 1000.0);
            if ($latitude < -90.0 || $latitude > 90.0 || $longitude < -180.0 || $longitude > 180.0) {
                throw new ValidationException(
                    'attachments.location',
                    'coordinates are outside valid latitude/longitude ranges'
                );
            }
        } elseif ($this->type === AttachmentKind::SHARE) {
            if (!isset($this->payload['url']) && !isset($this->payload['token'])) {
                throw new ValidationException('attachments.share.payload', 'url or token is required');
            }
        }
    }

    /** Serialize this outgoing attachment for the MAX API. */
    public function toArray(): array
    {
        if ($this->flat) {
            return array_merge(['type' => $this->type], $this->payload);
        }

        return ['type' => $this->type, 'payload' => $this->payload];
    }
}

/** Link metadata for outgoing reply/forward messages. */
class NewMessageLink
{
    public string $type;
    public string $mid;

    public function __construct(string $type, string $mid)
    {
        $this->type = $type;
        $this->mid = $mid;
    }

    /** Serialize this link for the MAX API. */
    public function toArray(): array
    {
        return ['type' => $this->type, 'mid' => $this->mid];
    }
}

/** Body for POST /messages. */
class NewMessageBody
{
    public ?string $text = null;
    /** @var NewAttachment[]|null */
    public ?array $attachments = null;
    public ?NewMessageLink $link = null;
    /**
     * `null` и `true` включают стандартное уведомление. MAX принимает `false`
     * только для диалогов и групп; поведение зависит от приложения MAX.
     */
    public ?bool $notify = null;
    public ?string $format = null;

    /** Create an empty outgoing message body. */
    public static function empty(): self
    {
        return new self();
    }

    /** Create a text outgoing message body. */
    public static function text(string $text): self
    {
        $b = new self();
        $b->text = $text;

        return $b;
    }

    /** Create a text body when text is non-null, otherwise an empty body. */
    public static function textOpt(?string $text): self
    {
        $body = $text !== null ? self::text($text) : self::empty();

        return $body;
    }

    /** Set text format: `markdown` or `html`; omit format for plain text. */
    public function withFormat(string $format): self
    {
        $this->format = $format;

        return $this;
    }

    /** Attach an inline keyboard to this body. */
    public function withKeyboard(KeyboardPayload $keyboard): self
    {
        return $this->withAttachment(NewAttachment::inlineKeyboard($keyboard));
    }

    /** Attach a single outgoing attachment to this body. */
    public function withAttachment(NewAttachment $att): self
    {
        $this->attachments = $this->attachments ?? [];
        $this->attachments[] = $att;

        return $this;
    }

    /**
     * Attach multiple outgoing attachments to this body.
     *
     * @param NewAttachment[] $attachments
     */
    public function withAttachments(array $attachments): self
    {
        foreach ($attachments as $attachment) {
            $this->withAttachment($attachment);
        }

        return $this;
    }

    /** Link to another message: $type = `reply` or `forward`. */
    public function withLink(string $type, string $mid): self
    {
        $this->link = new NewMessageLink($type, $mid);

        return $this;
    }

    /** Mark this outgoing message as a reply to an existing message. */
    public function withReplyTo(string $messageId): self
    {
        return $this->withLink(LinkType::REPLY, $messageId);
    }

    /** Mark this outgoing message as forwarded from an existing message. */
    public function withForwardFrom(string $messageId): self
    {
        return $this->withLink(LinkType::FORWARD, $messageId);
    }

    /** Задать режим уведомлений без локальной проверки типа чата. */
    public function withNotify(bool $notify): self
    {
        $this->notify = $notify;

        return $this;
    }

    /** Validate documented text and attachment constraints. */
    public function validate(): void
    {
        if ($this->text !== null && self::unicodeLength($this->text) > 4000) {
            throw new ValidationException('text', 'must not exceed 4000 characters');
        }
        if ($this->attachments !== null) {
            foreach ($this->attachments as $attachment) {
                if (!$attachment instanceof NewAttachment) {
                    throw new ValidationException('attachments', 'must contain NewAttachment instances');
                }
                $attachment->validate();
            }
        }
    }

    /** Serialize this body for the MAX API. */
    public function toArray(): array
    {
        $d = [];
        if ($this->text !== null) {
            $d['text'] = $this->text;
        }
        if ($this->attachments !== null) {
            $d['attachments'] = array_map(static fn(NewAttachment $a) => $a->toArray(), $this->attachments);
        }
        if ($this->link !== null) {
            $d['link'] = $this->link->toArray();
        }
        if ($this->notify !== null) {
            $d['notify'] = $this->notify;
        }
        if ($this->format !== null) {
            $d['format'] = $this->format;
        }

        return $d;
    }

    /** Count Unicode code points without requiring ext-mbstring. */
    private static function unicodeLength(string $value): int
    {
        $count = preg_match_all('/./us', $value, $unused);
        if ($count === false) {
            throw new ValidationException('text', 'must contain valid UTF-8');
        }

        return $count;
    }
}

/** Query options for POST /messages. */
class SendMessageOptions
{
    public ?bool $disableLinkPreview = null;

    /** Create options with disable_link_preview set. */
    public static function disableLinkPreview(bool $disable): self
    {
        $options = new self();
        $options->disableLinkPreview = $disable;

        return $options;
    }

    /** Serialize this option set as query parameters. */
    public function toQueryArray(): array
    {
        $q = [];
        if ($this->disableLinkPreview !== null) {
            $q['disable_link_preview'] = $this->disableLinkPreview ? 'true' : 'false';
        }

        return $q;
    }
}

/** Query options for DELETE /chats/{chatId}/members. */
class RemoveMemberOptions
{
    public ?bool $block = null;

    /** Create options with block set. */
    public static function block(bool $block): self
    {
        $options = new self();
        $options->block = $block;

        return $options;
    }

    /** Serialize this option set as query parameters. */
    public function toQueryArray(): array
    {
        $q = [];
        if ($this->block !== null) {
            $q['block'] = $this->block ? 'true' : 'false';
        }

        return $q;
    }
}

/** Body for POST /answers. */
class AnswerCallbackBody
{
    public string $callbackId;
    public ?NewMessageBody $message = null;
    /** @deprecated Используйте `$message`. Поле по-прежнему передаётся для совместимости. */
    public ?string $notification = null;

    public function __construct(string $callbackId)
    {
        $this->callbackId = $callbackId;
    }

    /** Serialize this body for the MAX API. */
    public function toArray(): array
    {
        $d = [];
        if ($this->message !== null) {
            $d['message'] = $this->message->toArray();
        }
        if ($this->notification !== null) {
            $d['notification'] = $this->notification;
        }

        return $d;
    }
}

/** Параметры запроса `POST /answers`. */
class AnswerCallbackOptions
{
    public ?bool $disableLinkPreview = null;

    /** Задать режим предпросмотра ссылок в заменяющем сообщении. */
    public static function disableLinkPreview(bool $disable): self
    {
        $options = new self();
        $options->disableLinkPreview = $disable;

        return $options;
    }

    /** Сериализовать флаг для строки запроса MAX. */
    public function toQueryArray(): array
    {
        return $this->disableLinkPreview === null ? [] : [
            'disable_link_preview' => $this->disableLinkPreview ? 'true' : 'false',
        ];
    }
}

// ---------------------------------------------------------------------------
// Misc API responses
// ---------------------------------------------------------------------------

/** Generic simple JSON result. */
class SimpleResult
{
    public bool $success;
    public ?string $message;
    /** @var int[]|null */
    public ?array $failedUserIds = null;
    /** @var array<int, mixed>|null */
    public ?array $failedUserDetails = null;

    public function __construct(bool $success, ?string $message = null)
    {
        $this->success = $success;
        $this->message = $message;
    }

    /** Parse a simple result response. */
    public static function fromArray(array $d): self
    {
        if (!array_key_exists('success', $d)) {
            throw new InvalidResponseException('Simple result is missing success');
        }

        $r = new self((bool) $d['success'], isset($d['message']) ? (string) $d['message'] : null);
        $r->failedUserIds = isset($d['failed_user_ids']) ? array_map('intval', (array) $d['failed_user_ids']) : null;
        $r->failedUserDetails = isset($d['failed_user_details']) ? (array) $d['failed_user_details'] : null;

        return $r;
    }
}

/** Pinned message info. */
class PinnedMessage
{
    public Message $message;

    public function __construct(Message $message)
    {
        $this->message = $message;
    }

    /** Parse a pinned message response. */
    public static function fromArray(array $d): self
    {
        if (!isset($d['message']) || !is_array($d['message'])) {
            throw new InvalidResponseException('Pinned message response is missing message');
        }

        return new self(Message::fromArray($d['message']));
    }
}

/** Body for PUT /chats/{chatId}/pin. */
class PinMessageBody
{
    public string $messageId;
    public ?bool $notify = null;

    public function __construct(string $messageId, ?bool $notify = null)
    {
        $this->messageId = $messageId;
        $this->notify = $notify;
    }

    /** Serialize this body for the MAX API. */
    public function toArray(): array
    {
        $d = ['message_id' => $this->messageId];
        if ($this->notify !== null) {
            $d['notify'] = $this->notify;
        }

        return $d;
    }
}

/** Bot command entry exposed by GET /me and used by setMyCommands. */
class BotCommand
{
    public string $name;
    public ?string $description;

    /** Create a command with an optional description. */
    public function __construct(string $name, ?string $description = null)
    {
        $this->name = $name;
        $this->description = $description;
    }

    /** Create a command without a description. */
    public static function named(string $name): self
    {
        return new self($name);
    }

    /** Parse a bot command object. */
    public static function fromArray(array $d): self
    {
        if (!array_key_exists('name', $d)) {
            throw new InvalidResponseException('Bot command is missing name');
        }

        return new self(
            (string) $d['name'],
            isset($d['description']) ? (string) $d['description'] : null
        );
    }

    /** Serialize this command for the MAX API. */
    public function toArray(): array
    {
        $data = ['name' => $this->name];
        if ($this->description !== null) {
            $data['description'] = $this->description;
        }

        return $data;
    }
}

/** Response returned after replacing the current bot command list. */
class BotCommands
{
    /** @var BotCommand[] */
    public array $commands;

    /** @param BotCommand[] $commands */
    public function __construct(array $commands = [])
    {
        $this->commands = $commands;
    }

    /** Parse the configured command list. */
    public static function fromArray(array $data): self
    {
        return new self(array_map(
            static fn(array $command): BotCommand => BotCommand::fromArray($command),
            $data['commands'] ?? []
        ));
    }
}

/** Webhook subscription object. */
class Subscription
{
    public string $url;
    public int $time;
    /** @var string[]|null */
    public ?array $updateTypes = null;
    public ?string $version = null;

    public function __construct(string $url, int $time)
    {
        $this->url = $url;
        $this->time = $time;
    }

    /** Parse a webhook subscription object. */
    public static function fromArray(array $d): self
    {
        if (!array_key_exists('url', $d) || !array_key_exists('time', $d)) {
            throw new InvalidResponseException('Subscription is missing url or time');
        }

        $s = new self((string) $d['url'], (int) $d['time']);
        $s->updateTypes = isset($d['update_types']) ? array_values((array) $d['update_types']) : null;
        $s->version = isset($d['version']) ? (string) $d['version'] : null;

        return $s;
    }
}

/** Response from GET /subscriptions. */
class SubscriptionList
{
    /** @var Subscription[] */
    public array $subscriptions;

    /** @param Subscription[] $subscriptions */
    public function __construct(array $subscriptions)
    {
        $this->subscriptions = $subscriptions;
    }

    /** Parse a subscription list response. */
    public static function fromArray(array $d): self
    {
        if (!isset($d['subscriptions']) || !is_array($d['subscriptions'])) {
            throw new InvalidResponseException('Subscription list is missing subscriptions');
        }

        return new self(
            array_map(static fn(array $s): Subscription => Subscription::fromArray($s), $d['subscriptions'])
        );
    }
}

/** Body for POST /subscriptions. */
class SubscribeBody
{
    /** HTTPS URL of your endpoint. */
    public string $url;
    /** @var string[]|null Optional list of update types to receive. */
    public ?array $updateTypes = null;
    public ?string $version = null;
    /** Optional shared secret sent in the X-Max-Bot-Api-Secret header. */
    public ?string $secret = null;

    public function __construct(string $url)
    {
        $this->url = $url;
    }

    /** Serialize this body for the MAX API. */
    public function toArray(): array
    {
        $d = ['url' => $this->url];
        if ($this->updateTypes !== null) {
            $d['update_types'] = $this->updateTypes;
        }
        if ($this->version !== null) {
            $d['version'] = $this->version;
        }
        if ($this->secret !== null) {
            $d['secret'] = $this->secret;
        }

        return $d;
    }
}

/** Response from the upload endpoint's multipart upload body. */
class UploadResponse
{
    public ?string $token = null;
    /** @var array<string, PhotoToken>|null */
    public ?array $photos = null;

    /** Parse an upload response body. */
    public static function fromArray(array $d): self
    {
        $r = new self();
        $r->token = isset($d['token']) ? (string) $d['token'] : null;
        if (isset($d['photos']) && is_array($d['photos'])) {
            $r->photos = [];
            foreach ($d['photos'] as $key => $photo) {
                if (is_array($photo)) {
                    $r->photos[(string) $key] = PhotoToken::fromArray($photo);
                }
            }
        }

        return $r;
    }
}

/** Upload type for POST /uploads. */
class UploadType
{
    public const IMAGE = 'image';
    public const VIDEO = 'video';
    public const AUDIO = 'audio';
    public const FILE = 'file';
}

/** Response from POST /uploads. */
class UploadEndpoint
{
    public string $url;
    public ?string $token;

    public function __construct(string $url, ?string $token = null)
    {
        $this->url = $url;
        $this->token = $token;
    }

    /** Parse an upload endpoint response. */
    public static function fromArray(array $d): self
    {
        if (!array_key_exists('url', $d)) {
            throw new InvalidResponseException('Upload endpoint is missing url');
        }

        return new self((string) $d['url'], isset($d['token']) ? (string) $d['token'] : null);
    }
}

/** Arbitrary video URL metadata returned by GET /videos/{videoToken}. */
class VideoUrls
{
    /** @var array<string, mixed> */
    public array $values;

    /** @param array<string, mixed> $values */
    public function __construct(array $values)
    {
        $this->values = $values;
    }

    /** Parse video URLs from a MAX response. */
    public static function fromArray(array $d): self
    {
        return new self($d);
    }
}

/** Данные входящего изображения, значка чата или эскиза из `GET /videos/{videoToken}`. */
class PhotoAttachmentPayload
{
    public ?string $url = null;
    public ?string $token = null;
    public ?int $photoId = null;
    public ?int $width = null;
    public ?int $height = null;
    /** @var array<string, mixed> */
    public array $extra = [];

    /** Parse a photo attachment payload. */
    public static function fromArray(array $d): self
    {
        $p = new self();
        $p->url = isset($d['url']) ? (string) $d['url'] : null;
        $p->token = isset($d['token']) ? (string) $d['token'] : null;
        $p->photoId = isset($d['photo_id']) ? (int) $d['photo_id'] : null;
        $p->width = isset($d['width']) ? (int) $d['width'] : null;
        $p->height = isset($d['height']) ? (int) $d['height'] : null;
        $p->extra = $d;
        unset($p->extra['url'], $p->extra['token'], $p->extra['photo_id'], $p->extra['width'], $p->extra['height']);

        return $p;
    }

    /** Serialize this photo payload for the MAX API. */
    public function toArray(): array
    {
        $d = $this->extra;
        if ($this->url !== null) {
            $d['url'] = $this->url;
        }
        if ($this->token !== null) {
            $d['token'] = $this->token;
        }
        if ($this->photoId !== null) {
            $d['photo_id'] = $this->photoId;
        }
        if ($this->width !== null) {
            $d['width'] = $this->width;
        }
        if ($this->height !== null) {
            $d['height'] = $this->height;
        }

        return $d;
    }
}

/** Вложенные данные полученного видео или аудио. */
class MediaAttachmentPayload
{
    public ?string $url = null;
    public ?string $token = null;
    /** @var array<string, mixed> */
    public array $extra = [];

    /** Извлечь URL и токен, сохраняя неизвестные поля `payload`. */
    public static function fromArray(array $data): self
    {
        $payload = new self();
        $payload->url = isset($data['url']) ? (string) $data['url'] : null;
        $payload->token = isset($data['token']) ? (string) $data['token'] : null;
        $payload->extra = array_diff_key($data, ['url' => true, 'token' => true]);

        return $payload;
    }

    /** Вернуть вложенные данные без вынесенных метаданных видео и аудио. */
    public function toArray(): array
    {
        return array_filter(['url' => $this->url, 'token' => $this->token],
            static fn(?string $value): bool => $value !== null
        ) + $this->extra;
    }
}

/** Video metadata returned by GET /videos/{videoToken}. */
class VideoInfo
{
    public string $token;
    public ?VideoUrls $urls = null;
    public ?PhotoAttachmentPayload $thumbnail = null;
    public ?int $width = null;
    public ?int $height = null;
    public ?int $duration = null;

    public function __construct(string $token)
    {
        $this->token = $token;
    }

    /** Parse video metadata from a MAX response. */
    public static function fromArray(array $d): self
    {
        if (!array_key_exists('token', $d)) {
            throw new InvalidResponseException('Video metadata is missing token');
        }

        $v = new self((string) $d['token']);
        $v->urls = isset($d['urls']) && is_array($d['urls']) ? VideoUrls::fromArray($d['urls']) : null;
        $v->thumbnail = isset($d['thumbnail']) && is_array($d['thumbnail'])
            ? PhotoAttachmentPayload::fromArray($d['thumbnail'])
            : null;
        $v->width = isset($d['width']) ? (int) $d['width'] : null;
        $v->height = isset($d['height']) ? (int) $d['height'] : null;
        $v->duration = isset($d['duration']) ? (int) $d['duration'] : null;

        return $v;
    }
}
