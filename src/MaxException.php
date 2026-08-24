<?php

declare(strict_types=1);

namespace Maxoxide;

use RuntimeException;
use Throwable;

/** Base exception for all Maxoxide failures. */
class MaxException extends RuntimeException
{
}

/** A structured error returned by the MAX Bot API. */
class ApiException extends MaxException
{
    private int $status;
    private ?string $maxCode;
    private ?string $rawResponse;
    private ?int $retryAfterSeconds;

    /**
     * Create an API exception.
     */
    public function __construct(
        int $status,
        ?string $maxCode,
        string $message,
        ?string $rawResponse = null,
        ?int $retryAfterSeconds = null,
        ?Throwable $previous = null
    ) {
        $this->status = $status;
        $this->maxCode = $maxCode;
        $this->rawResponse = $rawResponse;
        $this->retryAfterSeconds = $retryAfterSeconds;

        $suffix = $maxCode !== null && $maxCode !== '' ? " ({$maxCode})" : '';
        parent::__construct("MAX API error {$status}{$suffix}: {$message}", $status, $previous);
    }

    /** Return the HTTP response status. */
    public function getStatus(): int
    {
        return $this->status;
    }

    /** Return the machine-readable MAX error code, when provided. */
    public function getMaxCode(): ?string
    {
        return $this->maxCode;
    }

    /** Return the bounded raw response retained for diagnostics. */
    public function getRawResponse(): ?string
    {
        return $this->rawResponse;
    }

    /** Return the delay requested by a numeric Retry-After header. */
    public function getRetryAfterSeconds(): ?int
    {
        return $this->retryAfterSeconds;
    }

    /** Return true when MAX is still processing an uploaded attachment. */
    public function isAttachmentNotReady(): bool
    {
        return $this->maxCode === 'attachment.not.ready'
            || strpos($this->getMessage(), '.not.processed') !== false;
    }

    /** Return true for HTTP 429 responses. */
    public function isRateLimited(): bool
    {
        return $this->status === 429;
    }

    /** Return true for temporary server failures. */
    public function isServerError(): bool
    {
        return $this->status >= 500 && $this->status <= 599;
    }
}

/** A cURL transport failure such as a timeout or connection error. */
class TransportException extends MaxException
{
    private int $curlCode;

    /** Create a transport exception with the originating cURL error number. */
    public function __construct(string $message, int $curlCode = 0, ?Throwable $previous = null)
    {
        $this->curlCode = $curlCode;
        parent::__construct($message, $curlCode, $previous);
    }

    /** Return the originating cURL error number. */
    public function getCurlCode(): int
    {
        return $this->curlCode;
    }
}

/** JSON request serialization failed. */
class SerializationException extends MaxException
{
}

/** Client, TLS, proxy, or environment configuration is invalid. */
class ConfigurationException extends MaxException
{
}

/** A request violates a documented MAX constraint. */
class ValidationException extends MaxException
{
    private string $field;

    /** Create a field-specific validation exception. */
    public function __construct(string $field, string $message, ?Throwable $previous = null)
    {
        $this->field = $field;
        parent::__construct("Validation error in {$field}: {$message}", 0, $previous);
    }

    /** Return the field or logical request section that failed validation. */
    public function getField(): string
    {
        return $this->field;
    }
}

/** A successful response did not satisfy the documented contract. */
class InvalidResponseException extends MaxException
{
}

/** The current operation was cancelled by the caller. */
class CancelledException extends MaxException
{
}

/** Authenticated Mini App data failed signature, freshness, or field validation. */
class MiniAppValidationException extends ValidationException
{
    private string $reason;

    /** Create a categorized Mini App validation failure. */
    public function __construct(string $reason, string $field, string $message, ?Throwable $previous = null)
    {
        $this->reason = $reason;
        parent::__construct($field, $message, $previous);
    }

    /** Return a stable machine-readable rejection category. */
    public function getReason(): string
    {
        return $this->reason;
    }
}
