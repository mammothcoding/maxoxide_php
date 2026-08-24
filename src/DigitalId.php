<?php

declare(strict_types=1);

namespace Maxoxide;

use JsonException;

/** Experimental independent client for MAX Digital ID age verification. */
class DigitalIdClient
{
    public const AGE_VERIFICATION_ENDPOINT = 'https://ext-api2.max.ru/v2/business/pos/age-verification';

    private string $token;
    private string $endpoint = self::AGE_VERIFICATION_ENDPOINT;
    private int $timeoutSec = 30;
    private int $connectTimeoutSec = 10;
    private ?ProxyConfig $proxy = null;
    private bool $proxyDisabled = false;
    /** @var array<int, mixed> */
    private array $curlOptions = [];
    private ?string $additionalCaFile = null;
    private ?CurlExecutor $http = null;

    /** Create a verified-TLS client with a separate Digital ID partner token. */
    public function __construct(string $token)
    {
        if ($token === '' || preg_match('/[\x00-\x1F\x7F]/', $token) === 1) {
            throw new ConfigurationException('Digital ID token is empty or cannot be used as an HTTP header');
        }
        $this->token = $token;
    }

    /** Override the production endpoint for a private stand or loopback mock. */
    public function endpoint(string $endpoint): self
    {
        self::validateEndpoint($endpoint);
        $this->endpoint = $endpoint;

        return $this;
    }

    /** Override the complete Digital ID request timeout. */
    public function timeout(int $seconds): self
    {
        if ($seconds < 1) {
            throw new ConfigurationException('Digital ID timeout must be greater than zero');
        }
        $this->timeoutSec = $seconds;

        return $this;
    }

    /** Override the Digital ID TCP connection timeout. */
    public function connectTimeout(int $seconds): self
    {
        if ($seconds < 1) {
            throw new ConfigurationException('Digital ID connect timeout must be greater than zero');
        }
        $this->connectTimeoutSec = $seconds;
        $this->http = null;

        return $this;
    }

    /** Route only Digital ID calls through an explicit proxy. */
    public function proxy(ProxyConfig $proxy): self
    {
        $this->proxy = $proxy;
        $this->proxyDisabled = false;
        $this->http = null;

        return $this;
    }

    /** Disable system proxies for Digital ID calls. */
    public function noProxy(): self
    {
        $this->proxy = null;
        $this->proxyDisabled = true;
        $this->http = null;

        return $this;
    }

    /** Add allowlisted advanced cURL options used only by this client. */
    public function curlOptions(array $options): self
    {
        CurlOptionPolicy::validate($options);
        $this->curlOptions = array_replace($this->curlOptions, $options);
        $this->http = null;

        return $this;
    }

    /** Merge an additional PEM bundle into this client's trust roots. */
    public function additionalCaFile(string $path): self
    {
        if (!is_readable($path)) {
            throw new ConfigurationException("Additional CA file is not readable: {$path}");
        }
        $this->additionalCaFile = $path;
        $this->http = null;

        return $this;
    }

    /** Return the configured age-verification endpoint. */
    public function getEndpoint(): string
    {
        return $this->endpoint;
    }

    /** Submit a caller-owned partner request and return decoded JSON. */
    public function verifyAge($request)
    {
        try {
            $body = json_encode(
                $request,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            );
        } catch (JsonException $error) {
            throw new SerializationException('Failed to serialize the Digital ID request', 0, $error);
        }

        $response = $this->executor()->send(
            'POST',
            $this->endpoint,
            [
                'Authorization: ' . $this->token,
                'Accept: application/json',
                'Content-Type: application/json',
            ],
            $body,
            $this->timeoutSec
        );
        if ($response->status < 200 || $response->status >= 300) {
            throw CurlExecutor::apiException($response);
        }

        try {
            return json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new InvalidResponseException('Digital ID returned invalid JSON', $response->status, $error);
        }
    }

    /** Submit and return arbitrary JSON for controlled schema discovery. */
    public function verifyAgeRaw($request)
    {
        return $this->verifyAge($request);
    }

    /** Build and cache a transport that cannot inherit Bot client credentials. */
    private function executor(): CurlExecutor
    {
        if ($this->http === null) {
            $configuration = new BotConfiguration($this->token);
            $configuration->requestTimeoutSec = $this->timeoutSec;
            $configuration->connectTimeoutSec = $this->connectTimeoutSec;
            $configuration->proxy = $this->proxy;
            $configuration->proxyDisabled = $this->proxyDisabled;
            $configuration->curlOptions = $this->curlOptions;
            $configuration->additionalCaFile = $this->additionalCaFile;
            $configuration->rateLimits = RateLimitConfig::disabled();
            $configuration->retryPolicy = RetryPolicy::disabled();
            $configuration->validate();
            $this->http = new CurlExecutor($configuration);
        }

        return $this->http;
    }

    /** Validate endpoint transport and reject credential-bearing URLs. */
    private static function validateEndpoint(string $endpoint): void
    {
        $parts = parse_url($endpoint);
        $scheme = is_array($parts) && isset($parts['scheme']) ? strtolower((string) $parts['scheme']) : '';
        $host = is_array($parts) && isset($parts['host']) ? strtolower(trim((string) $parts['host'], '[]')) : '';
        $loopback = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
        if (!is_array($parts) || $host === '' || ($scheme !== 'https' && !($scheme === 'http' && $loopback))) {
            throw new ConfigurationException('Digital ID endpoint must use HTTPS unless it targets localhost');
        }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            throw new ConfigurationException('Digital ID endpoint must not contain credentials or a fragment');
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $endpoint) === 1) {
            throw new ConfigurationException('Digital ID endpoint contains control characters');
        }
    }
}
