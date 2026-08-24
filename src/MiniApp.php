<?php

declare(strict_types=1);

namespace Maxoxide;

use JsonException;
use stdClass;

/** A user embedded in validated Mini App launch data. */
class MiniAppUser
{
    public int $id;
    public string $firstName;
    public ?string $lastName = null;
    public ?string $username = null;
    public ?string $languageCode = null;
    public ?string $photoUrl = null;

    /** Create required authenticated user fields. */
    public function __construct(int $id, string $firstName)
    {
        $this->id = $id;
        $this->firstName = $firstName;
    }

    /** Parse a strict Mini App user JSON object. */
    public static function fromObject(stdClass $data): self
    {
        if (!property_exists($data, 'id') || !is_int($data->id)) {
            throw new MiniAppValidationException('invalid_parameter', 'user', 'id must be an integer');
        }
        if (!property_exists($data, 'first_name') || !is_string($data->first_name)) {
            throw new MiniAppValidationException('invalid_parameter', 'user', 'first_name must be a string');
        }

        $user = new self($data->id, $data->first_name);
        $user->lastName = self::optionalString($data, 'last_name');
        $user->username = self::optionalString($data, 'username');
        $user->languageCode = self::optionalString($data, 'language_code');
        $user->photoUrl = self::optionalString($data, 'photo_url');

        return $user;
    }

    /** Read a nullable string property with serde-like strictness. */
    private static function optionalString(stdClass $data, string $field): ?string
    {
        $value = null;
        if (property_exists($data, $field)) {
            $candidate = $data->{$field};
            if ($candidate !== null && !is_string($candidate)) {
                throw new MiniAppValidationException(
                    'invalid_parameter',
                    'user',
                    "{$field} must be a string or null"
                );
            }
            $value = $candidate;
        }

        return $value;
    }
}

/** A chat embedded in validated Mini App launch data. */
class MiniAppChat
{
    public int $id;
    public string $type;

    /** Create required authenticated chat fields. */
    public function __construct(int $id, string $type)
    {
        $this->id = $id;
        $this->type = $type;
    }

    /** Parse a strict Mini App chat JSON object. */
    public static function fromObject(stdClass $data): self
    {
        if (!property_exists($data, 'id') || !is_int($data->id)) {
            throw new MiniAppValidationException('invalid_parameter', 'chat', 'id must be an integer');
        }
        if (!property_exists($data, 'type') || !is_string($data->type)) {
            throw new MiniAppValidationException('invalid_parameter', 'chat', 'type must be a string');
        }

        return new self($data->id, $data->type);
    }
}

/** Parsed launch data returned only after its signature and age are valid. */
class MiniAppInitData
{
    public ?string $queryId;
    public ?string $ip;
    public int $authDate;
    public ?MiniAppUser $user;
    public ?MiniAppChat $chat;
    public ?string $startParam;
    /** @var array<string, string> */
    public array $fields;

    /** @param array<string, string> $fields */
    public function __construct(
        int $authDate,
        array $fields,
        ?MiniAppUser $user = null,
        ?MiniAppChat $chat = null
    ) {
        $this->authDate = $authDate;
        $this->fields = $fields;
        $this->user = $user;
        $this->chat = $chat;
        $this->queryId = $fields['query_id'] ?? null;
        $this->ip = $fields['ip'] ?? null;
        $this->startParam = $fields['start_param'] ?? null;
    }
}

/** Data returned by window.WebApp.requestContact(). */
class MiniAppContact
{
    public string $phone;
    public string $authDate;
    public string $hash;

    /** Create contact data supplied by the MAX Bridge. */
    public function __construct(string $phone, string $authDate, string $hash)
    {
        $this->phone = $phone;
        $this->authDate = $authDate;
        $this->hash = $hash;
    }
}

/** Server-side validator tied to one Bot token. */
class MiniAppValidator
{
    public const DEFAULT_MAX_AGE_SEC = 3600;
    public const DEFAULT_FUTURE_TOLERANCE_SEC = 30;

    private string $botToken;
    private int $maxAgeSec = self::DEFAULT_MAX_AGE_SEC;
    private int $futureToleranceSec = self::DEFAULT_FUTURE_TOLERANCE_SEC;

    /** Create a validator with the recommended one-hour freshness window. */
    public function __construct(string $botToken)
    {
        if ($botToken === '') {
            throw new MiniAppValidationException('empty_token', 'bot_token', 'must not be empty');
        }
        $this->botToken = $botToken;
    }

    /** Replace the maximum accepted initialization-data age. */
    public function maxAge(int $seconds): self
    {
        if ($seconds < 0) {
            throw new ConfigurationException('Mini App maximum age must not be negative');
        }
        $this->maxAgeSec = $seconds;

        return $this;
    }

    /** Replace the tolerated positive clock skew. */
    public function futureTolerance(int $seconds): self
    {
        if ($seconds < 0) {
            throw new ConfigurationException('Mini App future tolerance must not be negative');
        }
        $this->futureToleranceSec = $seconds;

        return $this;
    }

    /** Validate URL-encoded window.WebApp.initData using the current Unix time. */
    public function validate(string $initData): MiniAppInitData
    {
        $now = time();
        if ($now < 0) {
            throw new MiniAppValidationException('invalid_system_time', 'system_time', 'is before the Unix epoch');
        }

        return $this->validateAt($initData, $now);
    }

    /** Validate initialization data at an explicit Unix timestamp. */
    public function validateAt(string $initData, int $now): MiniAppInitData
    {
        if ($now < 0) {
            throw new MiniAppValidationException('invalid_system_time', 'system_time', 'is before the Unix epoch');
        }
        $fields = self::parseUniqueParameters($initData);
        if (!array_key_exists('hash', $fields)) {
            throw new MiniAppValidationException('missing_parameter', 'hash', 'required parameter is missing');
        }
        $providedHash = self::decodeHash($fields['hash']);
        unset($fields['hash']);
        ksort($fields, SORT_STRING);
        $lines = [];
        foreach ($fields as $key => $value) {
            $lines[] = "{$key}={$value}";
        }
        $launchParams = implode("\n", $lines);
        $secretKey = hash_hmac('sha256', $this->botToken, 'WebAppData', true);
        $expectedHash = hash_hmac('sha256', $launchParams, $secretKey, true);
        if (!hash_equals($expectedHash, $providedHash)) {
            throw new MiniAppValidationException('invalid_signature', 'hash', 'initialization data signature is invalid');
        }

        if (!array_key_exists('auth_date', $fields)) {
            throw new MiniAppValidationException('missing_parameter', 'auth_date', 'required parameter is missing');
        }
        $authDate = self::parseUnsignedInteger($fields['auth_date'], 'auth_date');
        if ($authDate > $now && $authDate - $now > $this->futureToleranceSec) {
            throw new MiniAppValidationException(
                'future_auth_date',
                'auth_date',
                'initialization data is dated too far in the future'
            );
        }
        if ($now > $authDate && $now - $authDate > $this->maxAgeSec) {
            throw new MiniAppValidationException('expired', 'auth_date', 'initialization data has expired');
        }

        $user = isset($fields['user']) ? self::parseUser($fields['user']) : null;
        $chat = isset($fields['chat']) ? self::parseChat($fields['chat']) : null;

        return new MiniAppInitData($authDate, $fields, $user, $chat);
    }

    /** Verify ownership/signature data returned by requestContact(). */
    public function validateContact(MiniAppContact $contact, int $userId): bool
    {
        $phone = strpos($contact->phone, '+') === 0 ? substr($contact->phone, 1) : $contact->phone;
        $data = "auth_date={$contact->authDate}\nphone={$phone}\nuser_id={$userId}";
        $valid = false;
        try {
            $providedHash = self::decodeHash($contact->hash);
            $expectedHash = hash_hmac('sha256', $data, $this->botToken, true);
            $valid = hash_equals($expectedHash, $providedHash);
        } catch (MiniAppValidationException $error) {
            $valid = false;
        }

        return $valid;
    }

    /** Parse application/x-www-form-urlencoded pairs without losing duplicate keys. */
    private static function parseUniqueParameters(string $input): array
    {
        if ($input === '') {
            throw new MiniAppValidationException('empty_data', 'init_data', 'initialization data is empty');
        }

        $fields = [];
        foreach (explode('&', $input) as $pair) {
            $parts = explode('=', $pair, 2);
            $key = urldecode($parts[0]);
            $value = urldecode($parts[1] ?? '');
            if (array_key_exists($key, $fields)) {
                throw new MiniAppValidationException(
                    'duplicate_parameter',
                    $key,
                    "parameter {$key} occurs more than once"
                );
            }
            $fields[$key] = $value;
        }

        return $fields;
    }

    /** Decode exactly 32 bytes of hexadecimal signature data. */
    private static function decodeHash(string $hash): string
    {
        if (strlen($hash) !== 64 || preg_match('/^[0-9a-fA-F]{64}$/D', $hash) !== 1) {
            throw new MiniAppValidationException(
                'invalid_parameter',
                'hash',
                'must contain 64 hexadecimal characters'
            );
        }
        $decoded = hex2bin($hash);
        if ($decoded === false) {
            throw new MiniAppValidationException('invalid_parameter', 'hash', 'contains invalid hexadecimal data');
        }

        return $decoded;
    }

    /** Parse a non-negative integer that fits the current PHP runtime. */
    private static function parseUnsignedInteger(string $value, string $field): int
    {
        $normalized = ltrim($value, '0');
        $normalized = $normalized === '' ? '0' : $normalized;
        $maximum = (string) PHP_INT_MAX;
        if (
            $value === ''
            || preg_match('/^[0-9]+$/D', $value) !== 1
            || strlen($normalized) > strlen($maximum)
            || (strlen($normalized) === strlen($maximum) && strcmp($normalized, $maximum) > 0)
        ) {
            throw new MiniAppValidationException('invalid_parameter', $field, 'must be an unsigned integer');
        }

        return (int) $normalized;
    }

    /** Decode an authenticated optional user field. */
    private static function parseUser(string $json): MiniAppUser
    {
        $data = self::parseJsonObject($json, 'user');

        return MiniAppUser::fromObject($data);
    }

    /** Decode an authenticated optional chat field. */
    private static function parseChat(string $json): MiniAppChat
    {
        $data = self::parseJsonObject($json, 'chat');

        return MiniAppChat::fromObject($data);
    }

    /** Decode one optional field as a JSON object after HMAC succeeds. */
    private static function parseJsonObject(string $json, string $field): stdClass
    {
        try {
            $decoded = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new MiniAppValidationException(
                'invalid_parameter',
                $field,
                'contains invalid JSON',
                $error
            );
        }
        if (!$decoded instanceof stdClass) {
            throw new MiniAppValidationException('invalid_parameter', $field, 'must contain a JSON object');
        }

        return $decoded;
    }
}
