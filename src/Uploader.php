<?php

declare(strict_types=1);

namespace Maxoxide;

/** Progress reported while a file is being uploaded to MAX. */
class UploadProgress
{
    public int $uploaded;
    public int $total;
    public float $percent;

    /** Create an immutable upload progress snapshot. */
    public function __construct(int $uploaded, int $total)
    {
        $this->uploaded = min(max($uploaded, 0), max($total, 0));
        $this->total = max($total, 0);
        $this->percent = $this->total === 0
            ? 100.0
            : $this->uploaded / $this->total * 100.0;
    }
}

/** Controls timeout, chunking, retry, progress, and cancellation for a file upload. */
class UploadOptions
{
    public const DEFAULT_CHUNK_SIZE = 1024 * 1024;
    public const MAX_CHUNK_SIZE = 16 * 1024 * 1024;

    private ?int $timeoutSec = null;
    private int $chunkSize = self::DEFAULT_CHUNK_SIZE;
    private int $maxChunkAttempts = 3;
    private int $initialRetryDelayMs = 250;
    /** @var callable|null */
    private $cancellation = null;
    /** @var callable|null */
    private $progress = null;

    /** Override the configured timeout for each upload request or chunk. */
    public function withTimeout(int $seconds): self
    {
        $this->timeoutSec = $seconds;

        return $this;
    }

    /** Set the number of file bytes sent in each resumable chunk. */
    public function withChunkSize(int $bytes): self
    {
        $this->chunkSize = $bytes;

        return $this;
    }

    /** Set the maximum number of attempts for one resumable chunk. */
    public function withMaxChunkAttempts(int $attempts): self
    {
        $this->maxChunkAttempts = $attempts;

        return $this;
    }

    /** Set the initial exponential-backoff delay between chunk retries. */
    public function withInitialRetryDelay(int $milliseconds): self
    {
        $this->initialRetryDelayMs = $milliseconds;

        return $this;
    }

    /** Register a callback that returns true when the upload should stop. */
    public function withCancellation(callable $callback): self
    {
        $this->cancellation = $callback;

        return $this;
    }

    /** Register a callback invoked with an UploadProgress snapshot. */
    public function withProgress(callable $callback): self
    {
        $this->progress = $callback;

        return $this;
    }

    /** Validate all upload controls before any file data is sent. */
    public function validate(): void
    {
        if ($this->timeoutSec !== null && $this->timeoutSec < 1) {
            throw new ValidationException('timeout', 'must be greater than zero');
        }
        if ($this->chunkSize < 1 || $this->chunkSize > self::MAX_CHUNK_SIZE) {
            throw new ValidationException(
                'chunk_size',
                'must be between 1 and ' . self::MAX_CHUNK_SIZE . ' bytes'
            );
        }
        if ($this->maxChunkAttempts < 1) {
            throw new ValidationException('max_chunk_attempts', 'must be at least 1');
        }
        if ($this->initialRetryDelayMs < 0) {
            throw new ValidationException('initial_retry_delay', 'must not be negative');
        }
    }

    /** Return the explicit per-request timeout or the supplied default. */
    public function timeoutOr(int $defaultSeconds): int
    {
        return $this->timeoutSec ?? $defaultSeconds;
    }

    /** Return the configured resumable chunk size. */
    public function getChunkSize(): int
    {
        return $this->chunkSize;
    }

    /** Return the configured maximum attempts for one chunk. */
    public function getMaxChunkAttempts(): int
    {
        return $this->maxChunkAttempts;
    }

    /** Return the initial chunk retry delay in milliseconds. */
    public function getInitialRetryDelayMs(): int
    {
        return $this->initialRetryDelayMs;
    }

    /** Ask the caller-provided cancellation callback whether work should stop. */
    public function isCancelled(): bool
    {
        return $this->cancellation !== null && (bool) ($this->cancellation)();
    }

    /** Report accepted or transferred bytes to the caller, when requested. */
    public function report(int $uploaded, int $total): void
    {
        if ($this->progress !== null) {
            ($this->progress)(new UploadProgress($uploaded, $total));
        }
    }

    /** Return true when cURL needs a transfer callback for progress or cancellation. */
    public function needsTransferCallback(): bool
    {
        return $this->cancellation !== null || $this->progress !== null;
    }
}
