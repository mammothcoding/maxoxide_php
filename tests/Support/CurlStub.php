<?php

declare(strict_types=1);

namespace Maxoxide;

/** Shared namespaced cURL stub used by deterministic HTTP contract tests. */
final class BotRequestStub
{
    /** @var array<string, array<string, mixed>> */
    public static array $handles = [];
    /** @var array<int, array<string, mixed>> */
    public static array $responseQueue = [];

    /** Reset all recorded handles and queued responses. */
    public static function reset(): void
    {
        self::$handles = [];
        self::$responseQueue = [];
    }

    /** Queue one synthetic cURL response. */
    public static function queueResponse(array $response): void
    {
        self::$responseQueue[] = $response;
    }

    /** @return array<string, mixed> */
    public static function lastHandle(): array
    {
        $lastKey = array_key_last(self::$handles);
        if ($lastKey === null) {
            throw new \RuntimeException('No stubbed cURL handles were recorded');
        }

        return self::$handles[$lastKey];
    }
}

/** @internal Test replacement for ext-cURL initialization. */
function curl_init($url = null)
{
    if (BotRequestStub::$responseQueue === []) {
        return \curl_init($url);
    }

    $handleId = 'stub-' . (string) (count(BotRequestStub::$handles) + 1);
    $response = array_shift(BotRequestStub::$responseQueue);
    if (!is_array($response)) {
        throw new \RuntimeException('No queued stub response for cURL request');
    }

    BotRequestStub::$handles[$handleId] = [
        'url' => $url,
        'options' => [],
        'response' => $response,
    ];

    return $handleId;
}

/** @internal Test replacement for setting one cURL option. */
function curl_setopt($handle, $option, $value): bool
{
    if (is_string($handle) && isset(BotRequestStub::$handles[$handle])) {
        BotRequestStub::$handles[$handle]['options'][$option] = $value;

        return true;
    }

    return \curl_setopt($handle, $option, $value);
}

/** @internal Test replacement for cURL execution. */
function curl_exec($handle)
{
    if (is_string($handle) && isset(BotRequestStub::$handles[$handle])) {
        $record = BotRequestStub::$handles[$handle];
        $response = $record['response'];
        $headerCallback = $record['options'][CURLOPT_HEADERFUNCTION] ?? null;
        if (is_callable($headerCallback)) {
            $status = (int) ($response['status'] ?? 0);
            $headerCallback($handle, "HTTP/1.1 {$status} Stub\r\n");
            foreach ((array) ($response['headers'] ?? []) as $name => $value) {
                $headerCallback($handle, (string) $name . ': ' . (string) $value . "\r\n");
            }
            $headerCallback($handle, "\r\n");
        }

        $progress = $record['options'][defined('CURLOPT_XFERINFOFUNCTION') ? CURLOPT_XFERINFOFUNCTION : CURLOPT_PROGRESSFUNCTION] ?? null;
        if (is_callable($progress)) {
            $events = $response['progress'] ?? [[1.0, 1.0, 1.0, 1.0]];
            foreach ($events as $event) {
                $values = array_values((array) $event);
                $result = $progress(
                    $handle,
                    (float) ($values[0] ?? 0.0),
                    (float) ($values[1] ?? 0.0),
                    (float) ($values[2] ?? 0.0),
                    (float) ($values[3] ?? 0.0)
                );
                if ((int) $result !== 0) {
                    BotRequestStub::$handles[$handle]['response']['raw'] = false;
                    BotRequestStub::$handles[$handle]['response']['errno'] = defined('CURLE_ABORTED_BY_CALLBACK')
                        ? CURLE_ABORTED_BY_CALLBACK
                        : 42;
                    BotRequestStub::$handles[$handle]['response']['error'] = 'Callback aborted';

                    return false;
                }
            }
        }

        return $response['raw'];
    }

    return \curl_exec($handle);
}

/** @internal Test replacement for cURL response information. */
function curl_getinfo($handle, $option = 0)
{
    if (is_string($handle) && isset(BotRequestStub::$handles[$handle]) && $option === CURLINFO_HTTP_CODE) {
        return BotRequestStub::$handles[$handle]['response']['status'];
    }

    return \curl_getinfo($handle, $option);
}

/** @internal Test replacement for the cURL error number. */
function curl_errno($handle): int
{
    if (is_string($handle) && isset(BotRequestStub::$handles[$handle])) {
        return (int) (BotRequestStub::$handles[$handle]['response']['errno'] ?? 0);
    }

    return \curl_errno($handle);
}

/** @internal Test replacement for the cURL error message. */
function curl_error($handle): string
{
    if (is_string($handle) && isset(BotRequestStub::$handles[$handle])) {
        return (string) (BotRequestStub::$handles[$handle]['response']['error'] ?? '');
    }

    return \curl_error($handle);
}

/** @internal Test replacement for closing a cURL handle. */
function curl_close($handle): void
{
    if (is_string($handle) && isset(BotRequestStub::$handles[$handle])) {
        return;
    }

    \curl_close($handle);
}
