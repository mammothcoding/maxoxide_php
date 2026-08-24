# Сообщения и медиа

## Адресация

У каждого send helper явно указан тип получателя:

```php
$bot->sendTextToChat($chatId, 'Ответить в этом диалоге');
$bot->sendTextToUser($userId, 'Отправить по глобальному ID пользователя');
```

Для query-флага link preview используйте `SendMessageOptions::disableLinkPreview()` и вариант send-метода с options:

```php
use Maxoxide\NewMessageBody;
use Maxoxide\SendMessageOptions;

$bot->sendMessageToChatWithOptions(
    $chatId,
    NewMessageBody::text('https://max.ru'),
    SendMessageOptions::disableLinkPreview(true)
);
```

## Форматирование и ссылки на сообщения

```php
use Maxoxide\MessageFormat;
use Maxoxide\NewMessageBody;

$sent = $bot->sendMarkdownToChat($chatId, '**Markdown**');
$bot->sendHtmlToChat($chatId, '<strong>HTML</strong>');
$bot->sendMessageToChat(
    $chatId,
    NewMessageBody::text('Ответ')
        ->withFormat(MessageFormat::MARKDOWN)
        ->withReplyTo($sent->messageId())
);
```

Экранируйте недоверенные значения перед вставкой в HTML. `withForwardFrom()` создаёт пересылку. Комментарии поддерживают только reply link и отклоняют forward.

MAX ограничивает текст сообщения и комментария 4000 Unicode-символами. Request models проверяют лимит до сетевого вызова. `sendLongTextToChat()` и `sendLongFormattedTextToChat()` делят строку по границам Unicode-символов и возвращают все отправленные `Message` по порядку.

## Клавиатуры

```php
use Maxoxide\Button;
use Maxoxide\KeyboardPayload;

$keyboard = new KeyboardPayload([
    [Button::callback('Подтвердить', 'confirm')],
    [Button::link('Открыть', 'https://max.ru')],
    [Button::requestContact('Телефон')],
]);

$bot->sendMessageToChat(
    $chatId,
    NewMessageBody::text('Выберите')->withKeyboard($keyboard)
);
```

Валидация проверяет не более 30 строк, 7 кнопок в обычной строке, 3 кнопки в строках с широкими link/open-app/contact/location кнопками, обязательные непустые значения и лимит ссылки 2048 символов. Устаревшее поле `intent` не отправляется.

Factory-методы кнопок поддерживают callback, link, message, open app, clipboard, contact, geo location и создание чата.

## Исходящие вложения

`NewAttachment` поддерживает:

- image по upload token, URL или карте photo tokens MAX;
- video, audio и file по upload token;
- sticker по коду;
- карточку контакта;
- location по latitude/longitude;
- share по URL или token;
- inline keyboard.

Валидация обнаруживает отсутствующие token/URL, пустой код sticker, неверные координаты и клавиатуры. Неизвестные входящие attachment payloads по возможности сохраняют raw data.

## Загрузка файла

`uploadFile()` передаёт `CURLFile` в ext-cURL и не читает сначала весь файл в PHP-строку:

```php
use Maxoxide\UploadType;

$token = $bot->uploadFile(
    UploadType::FILE,
    '/srv/report.pdf',
    'report.pdf',
    'application/pdf'
);
```

`uploadBytes()` намеренно остаётся memory-backed, потому что строка уже находится в памяти caller.

## Возобновляемая загрузка

Если MAX возвращает token вместе с upload URL, SDK автоматически переключается на последовательные raw `Content-Range` chunks. После transport error, HTTP 429 или 5xx повторяется только неудачный chunk; принятые chunks не отправляются заново.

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
        error_log('Процент загрузки: ' . $progress->percent);
    });

$token = $bot->uploadFileWithOptions(
    UploadType::VIDEO,
    '/srv/video.mp4',
    'video.mp4',
    'video/mp4',
    $options
);
```

Размер chunk должен быть от 1 байта до 16 МиБ; default равен 1 МиБ. Отмена бросает `CancelledException` и прерывает активный cURL transfer. Progress и cancellation callbacks должны быть быстрыми, потому что выполняются синхронно внутри передачи.

## Upload-and-send helpers

Методы вроде `sendImageToChat()`, `sendVideoToUser()` и их byte-варианты выполняют upload, создают attachment и отправляют сообщение. Central retry policy повторяет отправку, если MAX отвечает `attachment.not.ready` или старым вариантом `.not.processed`.

Смотрите [`examples/media_bot.php`](../../examples/media_bot.php) и [`examples/resumable_upload.php`](../../examples/resumable_upload.php).

## Комментарии

Пять типизированных методов: `getComments()`, `getComment()`, `createComment()`, `editComment()` и `deleteComment()`. Сейчас MAX помечает их как временно недоступные. Считайте это экспериментальным контрактом, обрабатывайте API errors и не стройте на нём критичный production flow.
