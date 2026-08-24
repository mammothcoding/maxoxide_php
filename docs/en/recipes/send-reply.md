# Reply to the correct dialog

Use the message recipient's `chatId`, not the sender's global `userId`:

```php
use Maxoxide\Context;
use Maxoxide\NewMessageBody;

$dispatcher->onMessage(static function (Context $context): void {
    $message = $context->update->message;
    if ($message !== null) {
        $context->bot->sendMessageToChat(
            $message->chatId(),
            NewMessageBody::text('Reply')->withReplyTo($message->messageId())
        );
    }
});
```

Use `sendMessageToUser()` only when the application has a global user ID but no concrete dialog ID.
