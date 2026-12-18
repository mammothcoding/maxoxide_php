<?php

declare(strict_types=1);

namespace Maxoxide;

use JsonException;
use Throwable;

/** @internal Security policy for advanced user-supplied cURL options. */
class CurlOptionPolicy
{
    /**
     * Validate an advanced cURL option map.
     *
     * @param array<int, mixed> $options
     */
    public static function validate(array $options): void
    {
        $allowed = self::allowedOptions();
        foreach ($options as $option => $value) {
            if (!is_int($option)) {
                throw new ConfigurationException('cURL option keys must be CURLOPT_* integer constants');
            }
            if (!isset($allowed[$option])) {
                $name = self::optionName($option);
                $hint = self::forbiddenHint($option);
                $suffix = $hint !== null ? "; use {$hint} instead" : '';
                throw new ConfigurationException("cURL option {$name} is not allowed{$suffix}");
            }

            self::validateValue($allowed[$option][0], $allowed[$option][1], $value);
        }
    }

    /** Apply validated options to a cURL handle. */
    public static function apply($handle, array $options): void
    {
        self::validate($options);
        foreach ($options as $option => $value) {
            if (!curl_setopt($handle, $option, $value)) {
                $name = self::optionName($option);
                throw new ConfigurationException("cURL rejected advanced option {$name}");
            }
        }
    }

    /** @return array<int, array{0:string,1:string}> */
    private static function allowedOptions(): array
    {
        $options = [];
        self::addOption($options, 'CURLOPT_TCP_KEEPALIVE', 'bool_int');
        self::addOption($options, 'CURLOPT_TCP_KEEPIDLE', 'non_negative_int');
        self::addOption($options, 'CURLOPT_TCP_KEEPINTVL', 'non_negative_int');
        self::addOption($options, 'CURLOPT_HTTP_VERSION', 'int');
        self::addOption($options, 'CURLOPT_IPRESOLVE', 'int');
        self::addOption($options, 'CURLOPT_INTERFACE', 'string');
        self::addOption($options, 'CURLOPT_DNS_CACHE_TIMEOUT', 'non_negative_int');
        self::addOption($options, 'CURLOPT_LOW_SPEED_LIMIT', 'non_negative_int');
        self::addOption($options, 'CURLOPT_LOW_SPEED_TIME', 'non_negative_int');
        self::addOption($options, 'CURLOPT_ENCODING', 'string');
        self::addOption($options, 'CURLOPT_BUFFERSIZE', 'positive_int');
        self::addOption($options, 'CURLOPT_USERAGENT', 'string');
        self::addOption($options, 'CURLOPT_SSLCERT', 'string');
        self::addOption($options, 'CURLOPT_SSLCERTTYPE', 'string');
        self::addOption($options, 'CURLOPT_SSLKEY', 'string');
        self::addOption($options, 'CURLOPT_SSLKEYTYPE', 'string');
        self::addOption($options, 'CURLOPT_KEYPASSWD', 'string');

        return $options;
    }

    /** Add one option when the current ext-cURL exposes it. */
    private static function addOption(array &$options, string $constantName, string $type): void
    {
        if (defined($constantName)) {
            $options[(int) constant($constantName)] = [$constantName, $type];
        }
    }

    /** Validate one cURL option value. */
    private static function validateValue(string $name, string $type, $value): void
    {
        $valid = false;
        if ($type === 'string') {
            $valid = is_string($value) && preg_match('/[\x00\r\n]/', $value) !== 1;
        } elseif ($type === 'int') {
            $valid = is_int($value);
        } elseif ($type === 'non_negative_int') {
            $valid = is_int($value) && $value >= 0;
        } elseif ($type === 'positive_int') {
            $valid = is_int($value) && $value > 0;
        } elseif ($type === 'bool_int') {
            $valid = is_bool($value) || (is_int($value) && ($value === 0 || $value === 1));
        }

        if (!$valid) {
            throw new ConfigurationException("Invalid value type or range for {$name}");
        }
    }

    /** Return a readable name for a known or numeric cURL option. */
    private static function optionName(int $option): string
    {
        foreach (self::allowedOptions() + self::forbiddenOptions() as $number => $metadata) {
            if ($number === $option) {
                return $metadata[0];
            }
        }

        return "#{$option}";
    }

    /** Return the dedicated builder method for a forbidden option. */
    private static function forbiddenHint(int $option): ?string
    {
        $options = self::forbiddenOptions();

        return isset($options[$option]) ? $options[$option][1] : null;
    }

    /** @return array<int, array{0:string,1:string|null}> */
    private static function forbiddenOptions(): array
    {
        $options = [];
        $groups = [
            'BotBuilder::baseUrl()' => ['CURLOPT_URL', 'CURLOPT_PORT'],
            'BotBuilder::requestTimeout() or uploadTimeout()' => ['CURLOPT_TIMEOUT', 'CURLOPT_TIMEOUT_MS'],
            'BotBuilder::connectTimeout()' => ['CURLOPT_CONNECTTIMEOUT', 'CURLOPT_CONNECTTIMEOUT_MS'],
            'BotBuilder::proxy() or noProxy()' => [
                'CURLOPT_PROXY', 'CURLOPT_PROXYPORT', 'CURLOPT_PROXYTYPE', 'CURLOPT_PROXYAUTH',
                'CURLOPT_PROXYUSERPWD', 'CURLOPT_PROXYUSERNAME', 'CURLOPT_PROXYPASSWORD', 'CURLOPT_NOPROXY',
            ],
            'BotBuilder::additionalCaFile()' => ['CURLOPT_CAINFO', 'CURLOPT_CAPATH'],
            null => [
                'CURLOPT_SSL_VERIFYPEER', 'CURLOPT_SSL_VERIFYHOST', 'CURLOPT_HTTPHEADER',
                'CURLOPT_HEADERFUNCTION', 'CURLOPT_WRITEFUNCTION', 'CURLOPT_READFUNCTION',
                'CURLOPT_PROGRESSFUNCTION', 'CURLOPT_XFERINFOFUNCTION', 'CURLOPT_POSTFIELDS',
                'CURLOPT_CUSTOMREQUEST', 'CURLOPT_POST', 'CURLOPT_HTTPGET', 'CURLOPT_NOBODY',
                'CURLOPT_UPLOAD', 'CURLOPT_INFILE', 'CURLOPT_FOLLOWLOCATION', 'CURLOPT_MAXREDIRS',
                'CURLOPT_UNRESTRICTED_AUTH', 'CURLOPT_RESOLVE', 'CURLOPT_CONNECT_TO',
                'CURLOPT_VERBOSE', 'CURLOPT_DEBUGFUNCTION',
            ],
        ];

        foreach ($groups as $hint => $names) {
            foreach ($names as $name) {
                if (defined($name)) {
                    $resolvedHint = is_string($hint) && $hint !== '' ? $hint : null;
                    $options[(int) constant($name)] = [$name, $resolvedHint];
                }
            }
        }

        return $options;
    }
}

/** @internal Builds deterministic CA bundles without network access. */
class CaBundle
{
    /** @var array<string, string> */
    private static array $paths = [];
    private static bool $cleanupRegistered = false;

    /** Merge system, embedded Russian, and optional additional CA certificates. */
    public static function prepare(?string $additionalCaFile): string
    {
        $parts = [];
        $systemPath = self::systemCaBundlePath();
        if ($systemPath !== null) {
            $parts[] = self::readPemFile($systemPath, 'System CA bundle');
        }

        $parts[] = self::readPemFile(__DIR__ . '/certs/russian_trusted_root_ca.pem', 'Embedded Russian CA bundle');
        if ($additionalCaFile !== null) {
            $parts[] = self::readPemFile($additionalCaFile, 'Additional CA bundle');
        }

        $bundle = implode("\n", array_map(static fn(string $part): string => rtrim($part), $parts)) . "\n";
        $hash = hash('sha256', $bundle);
        if (isset(self::$paths[$hash]) && is_readable(self::$paths[$hash])) {
            return self::$paths[$hash];
        }

        $path = self::writePrivate($bundle);
        self::$paths[$hash] = $path;
        if (!self::$cleanupRegistered) {
            register_shutdown_function(static function (): void {
                foreach (self::$paths as $temporaryPath) {
                    @unlink($temporaryPath);
                }
            });
            self::$cleanupRegistered = true;
        }

        return $path;
    }

    /** Read and minimally validate a PEM certificate bundle. */
    private static function readPemFile(string $path, string $label): string
    {
        $contents = file_get_contents($path);
        if (!is_string($contents) || $contents === '' || strpos($contents, '-----BEGIN CERTIFICATE-----') === false) {
            throw new ConfigurationException("{$label} is unreadable or contains no PEM certificates: {$path}");
        }

        return $contents;
    }

    /** Write a bundle to an unpredictable file owned by the current process. */
    private static function writePrivate(string $contents): string
    {
        $temporary = tempnam(sys_get_temp_dir(), 'maxoxide-ca-');
        if ($temporary === false) {
            throw new ConfigurationException('Failed to allocate a temporary CA bundle');
        }

        $written = file_put_contents($temporary, $contents, LOCK_EX);
        if ($written === false) {
            @unlink($temporary);
            throw new ConfigurationException('Failed to write the merged CA bundle');
        }
        @chmod($temporary, 0600);

        return $temporary;
    }

    /** Locate a readable system CA bundle used by common PHP distributions. */
    private static function systemCaBundlePath(): ?string
    {
        $candidates = [
            ini_get('curl.cainfo') ?: null,
            ini_get('openssl.cafile') ?: null,
        ];
        if (function_exists('openssl_get_cert_locations')) {
            $locations = openssl_get_cert_locations();
            $candidates[] = isset($locations['ini_cafile']) ? $locations['ini_cafile'] : null;
            $candidates[] = isset($locations['default_cert_file']) ? $locations['default_cert_file'] : null;
        }
        $candidates = array_merge($candidates, [
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt',
            '/etc/ssl/ca-bundle.pem',
            '/etc/pki/tls/cacert.pem',
            '/etc/pki/ca-trust/extracted/pem/tls-ca-bundle.pem',
            '/usr/local/share/certs/ca-root-nss.crt',
            '/etc/ssl/cert.pem',
        ]);

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $candidate !== '' && is_readable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}

/** @internal One raw HTTP response returned by CurlExecutor. */
class CurlResponse
{
    public int $status;
    public string $body;
    /** @var array<string, string> */
    public array $headers;

    /** @param array<string, string> $headers */
    public function __construct(int $status, string $body, array $headers)
    {
        $this->status = $status;
        $this->body = $body;
        $this->headers = $headers;
    }

    /** Проверить диапазон HTTP `2xx` независимо от тела ответа. */
    public function isHttpSuccess(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }
}

/** @internal Synchronous sliding-window rate limiters. */
class RateLimiters
{
    private RateLimitConfig $configuration;
    /** @var float[] */
    private array $globalEvents = [];
    /** @var array<string, array{events:float[],touched:float}> */
    private array $recipients = [];

    /** Create limiter state for one Bot instance. */
    public function __construct(RateLimitConfig $configuration)
    {
        $this->configuration = $configuration;
    }

    /** Acquire one global request permit. */
    public function acquireGlobal(): void
    {
        $limit = $this->configuration->getGlobalRequestsPerSecond();
        if ($limit !== null) {
            $this->acquire($this->globalEvents, $limit);
        }
    }

    /** Acquire one per-operation, per-recipient permit. */
    public function acquireRecipient(string $operation, string $key): void
    {
        $limit = $this->configuration->getMessageOperationsPerSecond();
        if ($limit === null) {
            return;
        }

        $now = microtime(true);
        if (count($this->recipients) >= 8192) {
            foreach ($this->recipients as $mapKey => $entry) {
                if ($now - $entry['touched'] >= 60.0) {
                    unset($this->recipients[$mapKey]);
                }
            }
            if (count($this->recipients) >= 8192) {
                $oldestKey = null;
                $oldestTime = PHP_FLOAT_MAX;
                foreach ($this->recipients as $mapKey => $entry) {
                    if ($entry['touched'] < $oldestTime) {
                        $oldestTime = $entry['touched'];
                        $oldestKey = $mapKey;
                    }
                }
                if ($oldestKey !== null) {
                    unset($this->recipients[$oldestKey]);
                }
            }
        }

        $mapKey = $operation . ':' . $key;
        if (!isset($this->recipients[$mapKey])) {
            $this->recipients[$mapKey] = ['events' => [], 'touched' => $now];
        }
        $this->recipients[$mapKey]['touched'] = $now;
        $this->acquire($this->recipients[$mapKey]['events'], $limit);
    }

    /** Wait until one rolling-window permit is available. */
    private function acquire(array &$events, int $limit): void
    {
        while (true) {
            $now = microtime(true);
            while ($events !== [] && $now - $events[0] >= 1.0) {
                array_shift($events);
            }
            if (count($events) < $limit) {
                $events[] = $now;

                return;
            }

            $waitMicroseconds = (int) ceil(max(0.0, $events[0] + 1.0 - $now) * 1000000);
            if ($waitMicroseconds > 0) {
                usleep($waitMicroseconds);
            }
        }
    }
}

/** @internal Managed ext-cURL executor shared by Bot API and uploads. */
class CurlExecutor
{
    private BotConfiguration $configuration;
    private RateLimiters $rateLimiters;
    private string $caInfoPath;

    /** Prepare a managed executor for one normalized Bot configuration. */
    public function __construct(BotConfiguration $configuration)
    {
        $this->configuration = $configuration;
        $this->rateLimiters = new RateLimiters($configuration->rateLimits);
        $this->caInfoPath = CaBundle::prepare($configuration->additionalCaFile);
    }

    /** Return this client's recipient-specific limiter state. */
    public function getRateLimiters(): RateLimiters
    {
        return $this->rateLimiters;
    }

    /** Execute a relative Bot API request and decode its JSON response. */
    public function request(string $method, string $path, array $query = [], ?array $body = null)
    {
        $method = self::normalizeMethod($method);
        $normalizedPath = self::normalizePath($path);
        $url = $this->configuration->baseUrl . ltrim($normalizedPath, '/');
        if ($query !== []) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        $encodedBody = null;
        if ($body !== null) {
            try {
                $encodedBody = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            } catch (JsonException $error) {
                throw new SerializationException('Failed to serialize the JSON request body', 0, $error);
            }
        }

        $headers = [
            'Authorization: ' . $this->configuration->token,
            'Accept: application/json',
        ];
        foreach ($this->configuration->telemetryHeaders as $name => $value) {
            $headers[] = "{$name}: {$value}";
        }
        if ($encodedBody !== null) {
            $headers[] = 'Content-Type: application/json';
        }

        $policy = $this->configuration->retryPolicy;
        for ($attempt = 0; $attempt < $policy->getMaxAttempts(); $attempt++) {
            $this->rateLimiters->acquireGlobal();
            try {
                $response = $this->send(
                    $method,
                    $url,
                    $headers,
                    $encodedBody,
                    $this->configuration->requestTimeoutSec
                );

                return $this->parseApiResponse($response);
            } catch (TransportException | ApiException $error) {
                $hasNextAttempt = $attempt + 1 < $policy->getMaxAttempts();
                if (!$hasNextAttempt || !$this->isRetryable($method, $normalizedPath, $error)) {
                    throw $error;
                }

                $delayMs = $policy->delayMs($attempt);
                if ($error instanceof ApiException && $error->getRetryAfterSeconds() !== null) {
                    $maxDelayMs = $policy->getMaxDelayMs();
                    $maxSeconds = (int) ceil($maxDelayMs / 1000);
                    $retrySeconds = min($error->getRetryAfterSeconds(), $maxSeconds);
                    $delayMs = min($retrySeconds * 1000, $maxDelayMs);
                }
                if ($delayMs > 0) {
                    usleep($delayMs * 1000);
                }
            }
        }

        throw new TransportException('MAX API request exhausted its retry policy');
    }

    /**
     * Execute one raw request using managed TLS, proxy, timeout, and cURL options.
     *
     * @param string[] $headers
     * @param mixed $body
     */
    public function send(
        string $method,
        string $url,
        array $headers,
        $body,
        int $timeoutSec,
        ?callable $progress = null
    ): CurlResponse {
        $responseHeaders = [];
        $handle = curl_init($url);
        if ($handle === false) {
            throw new TransportException('Failed to initialize cURL');
        }

        $headerCallback = static function ($unusedHandle, string $line) use (&$responseHeaders): int {
            $length = strlen($line);
            $trimmed = rtrim($line, "\r\n");
            if (stripos($trimmed, 'HTTP/') === 0) {
                $responseHeaders = [];
            } elseif ($trimmed !== '' && strpos($trimmed, ':') !== false) {
                [$name, $value] = explode(':', $trimmed, 2);
                $responseHeaders[strtolower(trim($name))] = trim($value);
            }

            return $length;
        };

        try {
            $this->applyNetworkOptions($handle, $timeoutSec);
            self::setOption($handle, CURLOPT_RETURNTRANSFER, true);
            self::setOption($handle, CURLOPT_CUSTOMREQUEST, $method);
            self::setOption($handle, CURLOPT_HEADERFUNCTION, $headerCallback);
            if ($headers !== []) {
                self::setOption($handle, CURLOPT_HTTPHEADER, $headers);
            }
            if ($body !== null) {
                self::setOption($handle, CURLOPT_POSTFIELDS, $body);
            }
            if ($progress !== null) {
                self::setOption($handle, CURLOPT_NOPROGRESS, false);
                if (defined('CURLOPT_XFERINFOFUNCTION')) {
                    self::setOption($handle, CURLOPT_XFERINFOFUNCTION, $progress);
                } else {
                    self::setOption($handle, CURLOPT_PROGRESSFUNCTION, $progress);
                }
            }

            $raw = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
            $curlCode = curl_errno($handle);
            $curlError = curl_error($handle);
        } catch (Throwable $error) {
            throw new TransportException('cURL request setup or execution failed', 0, $error);
        } finally {
            curl_close($handle);
        }

        if ($raw === false) {
            $message = $curlError !== '' ? $curlError : 'unknown cURL error';
            throw new TransportException("cURL error {$curlCode}: {$message}", $curlCode);
        }
        if ($status === 0) {
            throw new TransportException('cURL completed without an HTTP response status', $curlCode);
        }

        return new CurlResponse($status, (string) $raw, $responseHeaders);
    }

    /** Apply shared TLS, proxy, connect timeout, and allowlisted options. */
    public function applyNetworkOptions($handle, int $timeoutSec): void
    {
        self::setOption($handle, CURLOPT_CONNECTTIMEOUT, $this->configuration->connectTimeoutSec);
        self::setOption($handle, CURLOPT_TIMEOUT, $timeoutSec);
        self::setOption($handle, CURLOPT_SSL_VERIFYPEER, true);
        self::setOption($handle, CURLOPT_SSL_VERIFYHOST, 2);
        self::setOption($handle, CURLOPT_CAINFO, $this->caInfoPath);
        if (defined('CURLOPT_NOSIGNAL')) {
            self::setOption($handle, CURLOPT_NOSIGNAL, true);
        }

        if ($this->configuration->proxyDisabled) {
            self::setOption($handle, CURLOPT_PROXY, '');
        } elseif ($this->configuration->proxy !== null) {
            $proxy = $this->configuration->proxy;
            self::setOption($handle, CURLOPT_PROXY, $proxy->getUrl());
            $username = $proxy->getUsername();
            if ($username !== null) {
                if (defined('CURLOPT_PROXYUSERNAME') && defined('CURLOPT_PROXYPASSWORD')) {
                    self::setOption($handle, CURLOPT_PROXYUSERNAME, $username);
                    self::setOption($handle, CURLOPT_PROXYPASSWORD, (string) $proxy->getPassword());
                } else {
                    self::setOption($handle, CURLOPT_PROXYUSERPWD, $username . ':' . (string) $proxy->getPassword());
                }
            }
            if ($proxy->getNoProxyHosts() !== []) {
                self::setOption($handle, CURLOPT_NOPROXY, implode(',', $proxy->getNoProxyHosts()));
            }
        }

        CurlOptionPolicy::apply($handle, $this->configuration->curlOptions);
    }

    /** Разобрать ответ Bot API, сохраняя различие между ошибкой API и некорректным JSON. */
    private function parseApiResponse(CurlResponse $response)
    {
        try {
            $flags = $response->isHttpSuccess() ? JSON_THROW_ON_ERROR : 0;
            $decoded = json_decode($response->body, true, 512, $flags);
        } catch (JsonException $error) {
            throw new InvalidResponseException('MAX API returned invalid JSON', $response->status, $error);
        }
        self::assertApiSuccess($response, $decoded);

        return $decoded;
    }

    /**
     * Проверить HTTP-статус и явный отказ MAX в ответе Bot API или сервера загрузки.
     *
     * @param mixed $decoded
     */
    public static function assertApiSuccess(CurlResponse $response, $decoded): void
    {
        $data = is_array($decoded) ? $decoded : null;
        if (!$response->isHttpSuccess() || ($data['success'] ?? null) === false) {
            throw self::apiException($response, $data);
        }
    }

    /** Собрать структурированную ошибку из HTTP-ответа. */
    public static function apiException(CurlResponse $response, ?array $decoded = null): ApiException
    {
        $decoded = $decoded ?? json_decode($response->body, true);
        $maxCode = is_array($decoded) && isset($decoded['code']) && is_string($decoded['code'])
            ? $decoded['code']
            : null;
        $message = null;
        if (is_array($decoded)) {
            if (isset($decoded['message']) && is_string($decoded['message']) && $decoded['message'] !== '') {
                $message = $decoded['message'];
            } elseif (isset($decoded['error']) && is_string($decoded['error']) && $decoded['error'] !== '') {
                $message = $decoded['error'];
            } elseif (isset($decoded['error']['message']) && is_string($decoded['error']['message'])) {
                $message = $decoded['error']['message'];
            }
        }
        if ($message === null || $message === '') {
            if ($response->isHttpSuccess()) {
                $message = 'MAX API reported success=false';
            } else {
                $trimmed = trim(self::truncateUnicode($response->body, 1024));
                $message = $trimmed !== '' ? $trimmed : "HTTP {$response->status}";
            }
        }

        $retryAfter = null;
        if (isset($response->headers['retry-after'])) {
            $value = trim($response->headers['retry-after']);
            if (preg_match('/^[0-9]+$/D', $value) === 1) {
                $retryAfter = (int) $value;
            }
        }

        return new ApiException(
            $response->status,
            $maxCode,
            $message,
            self::truncateUnicode($response->body, 4096),
            $retryAfter
        );
    }

    /** Проверить, можно ли безопасно повторить запрос при временном сбое. */
    private function isRetryable(string $method, string $path, MaxException $error): bool
    {
        $canRetry = $method !== 'POST' || $path === '/uploads';
        if ($error instanceof ApiException && $error->isAttachmentNotReady()) {
            $retry = $method === 'POST' && $path === '/messages';
        } elseif ($error instanceof ApiException) {
            $retry = $error->isRateLimited() || ($canRetry && $error->isServerError());
        } else {
            $retry = $canRetry && $error instanceof TransportException;
        }

        return $retry;
    }

    /** Validate and normalize an HTTP method token. */
    private static function normalizeMethod(string $method): string
    {
        $method = strtoupper($method);
        if ($method === '' || preg_match('/^[A-Z]+$/', $method) !== 1) {
            throw new ConfigurationException('HTTP method must contain ASCII letters only');
        }

        return $method;
    }

    /** Validate a relative Bot API path. */
    private static function normalizePath(string $path): string
    {
        if (
            $path === ''
            || strpos($path, '://') !== false
            || strpos($path, '//') === 0
            || strpos($path, '?') !== false
            || strpos($path, '#') !== false
            || preg_match('/[\x00-\x1F\x7F]/', $path) === 1
        ) {
            throw new ConfigurationException('Bot API path must be a safe relative path without a query or fragment');
        }

        foreach (explode('/', rawurldecode($path)) as $segment) {
            if ($segment === '.' || $segment === '..') {
                throw new ConfigurationException('Bot API path must not contain dot segments');
            }
        }

        return '/' . ltrim($path, '/');
    }

    /** Set one mandatory library-controlled cURL option. */
    private static function setOption($handle, int $option, $value): void
    {
        if (!curl_setopt($handle, $option, $value)) {
            throw new TransportException("cURL rejected required option #{$option}");
        }
    }

    /** Truncate valid UTF-8 by characters and arbitrary bytes safely as a fallback. */
    private static function truncateUnicode(string $value, int $limit): string
    {
        if (preg_match('/^.{0,' . $limit . '}/us', $value, $matches) === 1) {
            return $matches[0];
        }

        return substr($value, 0, $limit);
    }
}
