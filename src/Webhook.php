<?php

declare(strict_types=1);

namespace Maxoxide;

use JsonException;
use stdClass;
use Throwable;

/** Framework-neutral, bounded webhook receiver for the MAX Bot API. */
class WebhookReceiver
{
    public const SECRET_HEADER = 'X-Max-Bot-Api-Secret';
    public const DEFAULT_MAX_BODY_SIZE = 1024 * 1024;

    /**
     * Read and process one request from the PHP SAPI environment.
     *
     * The body is bounded before JSON decoding, and this method emits only an
     * HTTP status with a short non-sensitive error phrase.
     */
    public static function handle(
        Dispatcher $dispatcher,
        ?string $secret = null,
        int $maxBodySize = self::DEFAULT_MAX_BODY_SIZE
    ): void {
        self::validateConfiguration($secret, $maxBodySize);
        $method = isset($_SERVER['REQUEST_METHOD']) ? (string) $_SERVER['REQUEST_METHOD'] : '';
        $providedSecret = isset($_SERVER['HTTP_X_MAX_BOT_API_SECRET'])
            ? (string) $_SERVER['HTTP_X_MAX_BOT_API_SECRET']
            : null;

        if ($method !== 'POST') {
            self::emit(405);

            return;
        }

        $contentLength = isset($_SERVER['CONTENT_LENGTH']) ? (string) $_SERVER['CONTENT_LENGTH'] : null;
        if ($contentLength !== null && preg_match('/^[0-9]+$/D', $contentLength) === 1 && (int) $contentLength > $maxBodySize) {
            self::emit(413);

            return;
        }

        $stream = fopen('php://input', 'rb');
        $body = $stream !== false ? stream_get_contents($stream, $maxBodySize + 1) : false;
        if (is_resource($stream)) {
            fclose($stream);
        }
        $status = is_string($body)
            ? self::process($dispatcher, $method, $providedSecret, $body, $secret, $maxBodySize)
            : 400;
        self::emit($status);
    }

    /** Validate and dispatch one already-buffered webhook request. */
    public static function process(
        Dispatcher $dispatcher,
        string $method,
        ?string $providedSecret,
        string $body,
        ?string $secret = null,
        int $maxBodySize = self::DEFAULT_MAX_BODY_SIZE
    ): int {
        self::validateConfiguration($secret, $maxBodySize);
        $status = 200;

        if ($method !== 'POST') {
            $status = 405;
        } elseif (strlen($body) > $maxBodySize) {
            $status = 413;
        } elseif (!self::secretMatches($secret, $providedSecret)) {
            $status = 401;
        } else {
            $raw = null;
            try {
                $decoded = json_decode($body, false, 512, JSON_THROW_ON_ERROR);
                $raw = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $error) {
                $decoded = null;
            }

            if (!$decoded instanceof stdClass || !is_array($raw)) {
                $status = 400;
            } else {
                try {
                    /** @var array<string, mixed> $raw */
                    $dispatcher->dispatchRaw($raw);
                } catch (Throwable $error) {
                    $status = 500;
                }
            }
        }

        return $status;
    }

    /** Compare fixed-size SHA-256 digests instead of plaintext secrets. */
    private static function secretMatches(?string $expectedSecret, ?string $providedSecret): bool
    {
        $matches = true;
        if ($expectedSecret !== null) {
            $expectedDigest = hash('sha256', $expectedSecret, true);
            $providedDigest = hash('sha256', $providedSecret ?? '', true);
            $matches = hash_equals($expectedDigest, $providedDigest);
        }

        return $matches;
    }

    /** Reject insecure or ineffective receiver configuration. */
    private static function validateConfiguration(?string $secret, int $maxBodySize): void
    {
        if ($secret !== null && $secret === '') {
            throw new ConfigurationException('Webhook secret must not be empty');
        }
        if ($maxBodySize < 1) {
            throw new ConfigurationException('Webhook body limit must be greater than zero');
        }
    }

    /** Emit one webhook status and a non-sensitive diagnostic phrase. */
    private static function emit(int $status): void
    {
        $messages = [
            400 => 'Bad Request',
            401 => 'Unauthorized',
            405 => 'Method Not Allowed',
            413 => 'Payload Too Large',
            500 => 'Internal Server Error',
        ];
        http_response_code($status);
        if (isset($messages[$status])) {
            echo $messages[$status];
        }
    }
}
