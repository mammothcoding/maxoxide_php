<?php

declare(strict_types=1);

namespace Maxoxide;

/** HTTP, HTTPS, or SOCKS proxy configuration. */
class ProxyConfig
{
    private string $url;
    private ?string $username = null;
    private ?string $password = null;
    /** @var string[] */
    private array $noProxyHosts = [];

    /** Create a proxy configuration from a URL. */
    private function __construct(string $url)
    {
        self::validateUrl($url);
        $this->url = $url;
    }

    /** Create a proxy configuration from an HTTP, HTTPS, or SOCKS URL. */
    public static function fromUrl(string $url): self
    {
        return new self($url);
    }

    /** Configure proxy Basic authentication without embedding credentials in the URL. */
    public function withBasicAuth(string $username, string $password): self
    {
        if ($username === '' || self::containsControlCharacters($username) || self::containsControlCharacters($password)) {
            throw new ConfigurationException('Proxy credentials are empty or contain control characters');
        }

        $clone = clone $this;
        $clone->username = $username;
        $clone->password = $password;

        return $clone;
    }

    /**
     * Configure destinations that must bypass this proxy.
     *
     * @param string[] $hosts
     */
    public function withNoProxyHosts(array $hosts): self
    {
        $normalized = [];
        foreach ($hosts as $host) {
            if (!is_string($host) || $host === '' || strpos($host, ',') !== false || self::containsControlCharacters($host)) {
                throw new ConfigurationException('No-proxy hosts must be non-empty strings without commas or control characters');
            }
            $normalized[] = $host;
        }

        $clone = clone $this;
        $clone->noProxyHosts = array_values($normalized);

        return $clone;
    }

    /** Return the proxy URL. */
    public function getUrl(): string
    {
        return $this->url;
    }

    /** Return the proxy username, when configured. */
    public function getUsername(): ?string
    {
        return $this->username;
    }

    /** Return the proxy password, when configured. */
    public function getPassword(): ?string
    {
        return $this->password;
    }

    /** @return string[] */
    public function getNoProxyHosts(): array
    {
        return $this->noProxyHosts;
    }

    /** Validate a proxy URL without exposing credentials. */
    private static function validateUrl(string $url): void
    {
        $parts = parse_url($url);
        $scheme = is_array($parts) && isset($parts['scheme']) ? strtolower((string) $parts['scheme']) : '';
        $allowed = ['http', 'https', 'socks4', 'socks4a', 'socks5', 'socks5h'];
        $path = is_array($parts) && isset($parts['path']) ? (string) $parts['path'] : '';

        if (!is_array($parts) || !isset($parts['host']) || !in_array($scheme, $allowed, true)) {
            throw new ConfigurationException('Proxy URL must use http, https, socks4, socks4a, socks5, or socks5h');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new ConfigurationException('Proxy URL must not contain credentials; use ProxyConfig::withBasicAuth()');
        }
        if (isset($parts['query']) || isset($parts['fragment']) || ($path !== '' && $path !== '/')) {
            throw new ConfigurationException('Proxy URL must not contain a path, query, or fragment');
        }
        if (self::containsControlCharacters($url)) {
            throw new ConfigurationException('Proxy URL contains control characters');
        }
    }

    /** Return true when a value cannot safely be passed to cURL. */
    private static function containsControlCharacters(string $value): bool
    {
        return preg_match('/[\x00-\x1F\x7F]/', $value) === 1;
    }
}

/** Retry policy for temporary MAX API and transport failures. */
class RetryPolicy
{
    private int $maxAttempts;
    private int $initialDelayMs;
    private int $maxDelayMs;

    /** Create a retry policy. */
    public function __construct(int $maxAttempts = 3, int $initialDelayMs = 1000, int $maxDelayMs = 30000)
    {
        if ($maxAttempts < 1) {
            throw new ConfigurationException('Retry policy must allow at least one attempt');
        }
        if ($initialDelayMs < 0 || $maxDelayMs < 0) {
            throw new ConfigurationException('Retry delays must not be negative');
        }

        $this->maxAttempts = $maxAttempts;
        $this->initialDelayMs = $initialDelayMs;
        $this->maxDelayMs = $maxDelayMs;
    }

    /** Create a policy that disables automatic retries. */
    public static function disabled(): self
    {
        return new self(1, 0, 0);
    }

    /** Return the total number of attempts, including the first request. */
    public function getMaxAttempts(): int
    {
        return $this->maxAttempts;
    }

    /** Return the delay before the first retry in milliseconds. */
    public function getInitialDelayMs(): int
    {
        return $this->initialDelayMs;
    }

    /** Return the maximum retry delay in milliseconds. */
    public function getMaxDelayMs(): int
    {
        return $this->maxDelayMs;
    }

    /** Calculate a bounded exponential delay for a zero-based retry index. */
    public function delayMs(int $retryIndex): int
    {
        $multiplier = 2 ** min(max($retryIndex, 0), 30);
        $delay = $this->initialDelayMs * $multiplier;

        return min($delay, $this->maxDelayMs);
    }
}

/** Documented local MAX request limits. */
class RateLimitConfig
{
    private ?int $globalRequestsPerSecond;
    private ?int $messageOperationsPerSecond;

    /** Create global and recipient-specific limits; null disables a limiter. */
    public function __construct(?int $globalRequestsPerSecond = 30, ?int $messageOperationsPerSecond = 2)
    {
        if ($globalRequestsPerSecond !== null && $globalRequestsPerSecond < 1) {
            throw new ConfigurationException('Global request limit must be positive or null');
        }
        if ($messageOperationsPerSecond !== null && $messageOperationsPerSecond < 1) {
            throw new ConfigurationException('Message operation limit must be positive or null');
        }

        $this->globalRequestsPerSecond = $globalRequestsPerSecond;
        $this->messageOperationsPerSecond = $messageOperationsPerSecond;
    }

    /** Create a configuration that disables local rate limiting. */
    public static function disabled(): self
    {
        return new self(null, null);
    }

    /** Return the global requests-per-second limit. */
    public function getGlobalRequestsPerSecond(): ?int
    {
        return $this->globalRequestsPerSecond;
    }

    /** Return the per-operation, per-recipient requests-per-second limit. */
    public function getMessageOperationsPerSecond(): ?int
    {
        return $this->messageOperationsPerSecond;
    }
}

/** @internal Normalized Bot configuration shared by runtime components. */
class BotConfiguration
{
    public string $token;
    public string $baseUrl = 'https://platform-api2.max.ru';
    public int $requestTimeoutSec = 30;
    public int $connectTimeoutSec = 10;
    public int $uploadTimeoutSec = 1800;
    public ?ProxyConfig $proxy = null;
    public bool $proxyDisabled = false;
    /** @var array<int, mixed> */
    public array $curlOptions = [];
    public ?string $additionalCaFile = null;
    public RateLimitConfig $rateLimits;
    public RetryPolicy $retryPolicy;
    /** @var array<string, string> */
    public array $telemetryHeaders;

    /** Create a configuration with secure defaults. */
    public function __construct(string $token)
    {
        $this->token = $token;
        $this->rateLimits = new RateLimitConfig();
        $this->retryPolicy = new RetryPolicy();
        $this->telemetryHeaders = [
            'X-Max-Client-Name' => 'maxoxide-php',
            'X-Max-Client-Version' => Bot::VERSION,
            'X-Max-Client-Runtime' => 'php/' . strtolower(PHP_OS_FAMILY) . '-' . php_uname('m'),
        ];
    }

    /** Validate and normalize all values before a Bot is created. */
    public function validate(): void
    {
        if (trim($this->token) === '') {
            throw new ConfigurationException('Bot token is empty');
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $this->token) === 1) {
            throw new ConfigurationException('Bot token cannot be used as an HTTP header');
        }
        if ($this->requestTimeoutSec < 1 || $this->connectTimeoutSec < 1 || $this->uploadTimeoutSec < 1) {
            throw new ConfigurationException('Request, connect, and upload timeouts must be greater than zero');
        }
        foreach ($this->telemetryHeaders as $name => $value) {
            if (trim($value) === '' || preg_match('/[^\x20-\x7E]/', $value) === 1) {
                throw new ConfigurationException("{$name} must be a non-empty printable ASCII header value");
            }
        }

        $this->baseUrl = self::normalizeBaseUrl($this->baseUrl);
        if ($this->additionalCaFile !== null && !is_readable($this->additionalCaFile)) {
            throw new ConfigurationException("Additional CA file is not readable: {$this->additionalCaFile}");
        }
        CurlOptionPolicy::validate($this->curlOptions);
    }

    /** Validate a Bot API base URL and ensure it ends with a slash. */
    private static function normalizeBaseUrl(string $baseUrl): string
    {
        $parts = parse_url($baseUrl);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            throw new ConfigurationException('Invalid Bot API base URL');
        }

        $scheme = strtolower((string) $parts['scheme']);
        $host = strtolower(trim((string) $parts['host'], '[]'));
        if ($scheme !== 'http' && $scheme !== 'https') {
            throw new ConfigurationException('Base URL must use http or https');
        }
        if ($scheme === 'http' && !in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            throw new ConfigurationException('Base URL must use HTTPS unless it targets localhost');
        }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new ConfigurationException('Base URL must not contain credentials, a query, or a fragment');
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $baseUrl) === 1) {
            throw new ConfigurationException('Base URL contains control characters');
        }

        return rtrim($baseUrl, '/') . '/';
    }
}

/** Fluent builder for a production MAX Bot API client. */
class BotBuilder
{
    private BotConfiguration $configuration;

    /** Create a builder with secure defaults. */
    public function __construct(string $token)
    {
        $this->configuration = new BotConfiguration($token);
    }

    /** Override the MAX Bot API base URL. */
    public function baseUrl(string $baseUrl): self
    {
        $this->configuration->baseUrl = $baseUrl;

        return $this;
    }

    /** Set the timeout for normal Bot API requests, in seconds. */
    public function requestTimeout(int $seconds): self
    {
        $this->configuration->requestTimeoutSec = $seconds;

        return $this;
    }

    /** Set the TCP connection timeout, in seconds. */
    public function connectTimeout(int $seconds): self
    {
        $this->configuration->connectTimeoutSec = $seconds;

        return $this;
    }

    /** Set the timeout for each upload request or resumable chunk, in seconds. */
    public function uploadTimeout(int $seconds): self
    {
        $this->configuration->uploadTimeoutSec = $seconds;

        return $this;
    }

    /** Route Bot API and upload requests through an explicit proxy. */
    public function proxy(ProxyConfig $proxy): self
    {
        $this->configuration->proxy = $proxy;
        $this->configuration->proxyDisabled = false;

        return $this;
    }

    /** Disable system proxies and any previously configured explicit proxy. */
    public function noProxy(): self
    {
        $this->configuration->proxy = null;
        $this->configuration->proxyDisabled = true;

        return $this;
    }

    /**
     * Add allowlisted advanced cURL options.
     *
     * @param array<int, mixed> $options
     */
    public function curlOptions(array $options): self
    {
        CurlOptionPolicy::validate($options);
        $this->configuration->curlOptions = array_replace($this->configuration->curlOptions, $options);

        return $this;
    }

    /** Merge an additional PEM CA bundle with system and embedded trust roots. */
    public function additionalCaFile(string $path): self
    {
        $this->configuration->additionalCaFile = $path;

        return $this;
    }

    /** Переопределить диагностические заголовки `X-Max-Client-*` для запросов Bot API. */
    public function clientTelemetry(string $name, string $version, string $runtime): self
    {
        $this->configuration->telemetryHeaders = [
            'X-Max-Client-Name' => $name,
            'X-Max-Client-Version' => $version,
            'X-Max-Client-Runtime' => $runtime,
        ];

        return $this;
    }

    /** Отключить диагностические заголовки `X-Max-Client-*`. */
    public function disableClientTelemetry(): self
    {
        $this->configuration->telemetryHeaders = [];

        return $this;
    }

    /** Configure local global and recipient-specific limits. */
    public function rateLimits(RateLimitConfig $rateLimits): self
    {
        $this->configuration->rateLimits = $rateLimits;

        return $this;
    }

    /** Configure retries for temporary failures. */
    public function retryPolicy(RetryPolicy $retryPolicy): self
    {
        $this->configuration->retryPolicy = $retryPolicy;

        return $this;
    }

    /** Validate the configuration and build a Bot client. */
    public function build(): Bot
    {
        $configuration = clone $this->configuration;
        $configuration->validate();

        return Bot::fromConfiguration($configuration);
    }
}
