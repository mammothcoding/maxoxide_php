# Messages and media

## Addressing

Every send helper has an explicit target kind:

```php
$bot->sendTextToChat($chatId, 'Reply in this dialog');
$bot->sendTextToUser($userId, 'Send by global user ID');
```

Use `SendMessageOptions::disableLinkPreview()` with the corresponding option-aware send method:

```php
use Maxoxide\NewMessageBody;
use Maxoxide\SendMessageOptions;

$bot->sendMessageToChatWithOptions(
    $chatId,
    NewMessageBody::text('https://max.ru'),
    SendMessageOptions::disableLinkPreview(true)
);
```

## Formatting and links

```php
use Maxoxide\MessageFormat;
use Maxoxide\NewMessageBody;

$sent = $bot->sendMarkdownToChat($chatId, '**Markdown**');
$bot->sendHtmlToChat($chatId, '<strong>HTML</strong>');
$bot->sendMessageToChat(
    $chatId,
    NewMessageBody::text('Reply')
        ->withFormat(MessageFormat::MARKDOWN)
        ->withReplyTo($sent->messageId())
);
```

Escape untrusted values before inserting them into HTML. `withForwardFrom()` creates a forward link. Comments support reply links only and reject forwards.

MAX limits message and comment text to 4000 Unicode characters. Request models validate this before I/O. `sendLongTextToChat()` and `sendLongFormattedTextToChat()` split at Unicode character boundaries and return every sent `Message` in order.

## Keyboards

```php
use Maxoxide\Button;
use Maxoxide\KeyboardPayload;

$keyboard = new KeyboardPayload([
    [Button::callback('Confirm', 'confirm')],
    [Button::link('Open', 'https://max.ru')],
    [Button::requestContact('Phone')],
]);

$bot->sendMessageToChat(
    $chatId,
    NewMessageBody::text('Choose')->withKeyboard($keyboard)
);
```

Validation enforces 30 rows, 7 buttons per normal row, 3 buttons in rows containing wide link/open-app/contact/location buttons, non-empty required values, and the 2048-character link limit. The obsolete `intent` field is not emitted.

Button factories cover callback, link, message, open app, clipboard, contact, geo location, and chat creation.

## Attachment requests

`NewAttachment` supports:

- image by uploaded token, URL, or MAX photo-token map;
- video, audio, and file by uploaded token;
- sticker by code;
- contact card;
- latitude/longitude location;
- shared URL or token;
- inline keyboard.

Payload validation catches missing tokens/URLs, empty sticker codes, invalid coordinates, and invalid keyboards. Unknown incoming attachment payloads retain raw data where possible.

## File upload

`uploadFile()` passes a `CURLFile` to ext-cURL and does not first read the complete file into a PHP string:

```php
use Maxoxide\UploadType;

$token = $bot->uploadFile(
    UploadType::FILE,
    '/srv/report.pdf',
    'report.pdf',
    'application/pdf'
);
```

`uploadBytes()` is intentionally memory-backed because the caller already owns the string.

## Resumable upload

When MAX returns a token with the upload URL, file upload automatically switches to sequential raw `Content-Range` chunks. Only a failed chunk is replayed after a transport error, HTTP 429, or 5xx response; accepted chunks are not resent.

```php
use Maxoxide\UploadOptions;
use Maxoxide\UploadProgress;

$cancelled = false;
$options = (new UploadOptions())
    ->withChunkSize(2 * 1024 * 1024)
    ->withTimeout(120)
    ->withMaxChunkAttempts(3)
    ->withCancellation(static function () use (&$cancelled): bool {
        return $cancelled;
    })
    ->withProgress(static function (UploadProgress $progress): void {
        error_log('Upload percent: ' . $progress->percent);
    });

$token = $bot->uploadFileWithOptions(
    UploadType::VIDEO,
    '/srv/video.mp4',
    'video.mp4',
    'video/mp4',
    $options
);
```

Chunk size must be between 1 byte and 16 MiB; the default is 1 MiB. Cancellation throws `CancelledException` and aborts an active cURL transfer. Keep progress and cancellation callbacks fast because they execute synchronously inside the transfer.

## Upload and send helpers

Helpers such as `sendImageToChat()`, `sendVideoToUser()`, and their byte variants upload, build the attachment, and send the message. Attachment-processing responses are retried by the central policy when MAX returns `attachment.not.ready` or its older `.not.processed` form.

See [`examples/media_bot.php`](../../examples/media_bot.php) and [`examples/resumable_upload.php`](../../examples/resumable_upload.php).

## Comments

The five typed methods are `getComments()`, `getComment()`, `createComment()`, `editComment()`, and `deleteComment()`. MAX currently labels all of them temporarily unavailable. Treat them as an experimental contract, handle API failures, and do not make a critical production workflow depend on their availability.
