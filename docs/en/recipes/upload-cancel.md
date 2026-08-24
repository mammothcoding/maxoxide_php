# Cancel and observe a large upload

```php
use Maxoxide\UploadOptions;
use Maxoxide\UploadProgress;
use Maxoxide\UploadType;

$cancelFile = '/run/my-bot/cancel-upload';
$options = (new UploadOptions())
    ->withChunkSize(2 * 1024 * 1024)
    ->withCancellation(static function () use ($cancelFile): bool {
        return is_file($cancelFile);
    })
    ->withProgress(static function (UploadProgress $progress): void {
        error_log('Upload percent: ' . $progress->percent);
    });

$token = $bot->uploadFileWithOptions(
    UploadType::VIDEO,
    $path,
    'video.mp4',
    'video/mp4',
    $options
);
```

Progress and cancellation callbacks run synchronously from cURL. Keep them fast and do not perform slow network or database work inside them. Cancellation throws `CancelledException`.

See [`examples/resumable_upload.php`](../../../examples/resumable_upload.php) for an environment-driven runnable version.
