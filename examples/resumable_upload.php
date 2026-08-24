<?php

/**
 * Uploads one file with chunk controls, progress, and file-based cancellation.
 *
 * Touch MAX_UPLOAD_CANCEL_FILE from another process to request cancellation.
 *
 * Run:
 *   MAX_BOT_TOKEN=your_token MAX_UPLOAD_PATH=./video.mp4 php examples/resumable_upload.php
 */

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Maxoxide\Bot;
use Maxoxide\UploadOptions;
use Maxoxide\UploadProgress;
use Maxoxide\UploadType;

$path = getenv('MAX_UPLOAD_PATH');
if ($path === false || $path === '') {
    fwrite(STDERR, "MAX_UPLOAD_PATH is required.\n");
    exit(1);
}
$cancelFile = getenv('MAX_UPLOAD_CANCEL_FILE');
$filename = basename($path) ?: 'upload.bin';
$mime = getenv('MAX_UPLOAD_MIME');
$mime = $mime !== false && $mime !== '' ? $mime : 'application/octet-stream';

$options = (new UploadOptions())
    ->withTimeout(120)
    ->withChunkSize(2 * 1024 * 1024)
    ->withMaxChunkAttempts(3)
    ->withInitialRetryDelay(250)
    ->withCancellation(static function () use ($cancelFile): bool {
        return $cancelFile !== false && $cancelFile !== '' && is_file($cancelFile);
    })
    ->withProgress(static function (UploadProgress $progress): void {
        printf("Uploaded %d/%d bytes (%.1f%%)\n", $progress->uploaded, $progress->total, $progress->percent);
    });

$token = Bot::fromEnv()->uploadFileWithOptions(
    UploadType::FILE,
    $path,
    $filename,
    $mime,
    $options
);

echo 'Upload completed; attachment token length: ' . strlen($token) . PHP_EOL;
