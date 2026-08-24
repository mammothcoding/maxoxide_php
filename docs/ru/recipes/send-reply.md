# Ответить в правильный диалог

Используйте `chatId` получателя сообщения, а не глобальный `userId` отправителя:

```php
use Maxoxide\Context;
use Maxoxide\NewMessageBody;

$dispatcher->onMessage(static function (Context $context): void {
    $message = $context->update->message;
    if ($message !== null) {
        $context->bot->sendMessageToChat(
            $message->chatId(),
            NewMessageBody::text('Ответ')->withReplyTo($message->messageId())
        );
    }
});
```

Используйте `sendMessageToUser()` только когда приложение знает глобальный user ID, но не знает ID конкретного диалога.
