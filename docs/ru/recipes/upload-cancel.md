# Отменить большую загрузку и следить за ней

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
        error_log('Процент загрузки: ' . $progress->percent);
    });

$token = $bot->uploadFileWithOptions(
    UploadType::VIDEO,
    $path,
    'video.mp4',
    'video/mp4',
    $options
);
```

Progress и cancellation callbacks вызываются синхронно из cURL. Не выполняйте в них медленные network или database operations. Отмена бросает `CancelledException`.

Запускаемый вариант с настройкой через environment: [`examples/resumable_upload.php`](../../../examples/resumable_upload.php).
