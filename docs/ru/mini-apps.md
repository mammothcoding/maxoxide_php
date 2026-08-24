# Mini Apps

На сервере нельзя доверять `window.WebApp.initDataUnsafe`. Передавайте исходную URL-encoded строку `window.WebApp.initData` на trusted backend и проверяйте её там с помощью bot token.

## Проверка запуска

```php
use Maxoxide\MiniAppValidator;

$validator = new MiniAppValidator($botToken);
$data = $validator->validate($initData);
if ($data->user !== null) {
    echo 'Аутентифицирован пользователь MAX ' . $data->user->id;
}
```

Validator следует актуальному алгоритму MAX:

1. разбирает URL-encoded пары и отклоняет любой дубликат decoded key;
2. извлекает единственный обязательный `hash`;
3. сортирует decoded values по key и объединяет строки `key=value` через `\n`;
4. вычисляет `secret_key = HMAC-SHA256(key="WebAppData", data=bot_token)`;
5. вычисляет `HMAC-SHA256(secret_key, launch_params)`;
6. декодирует 64-символьный hex hash и сравнивает байты фиксированного размера через `hash_equals()`;
7. требует `auth_date`, отклоняет слишком большое положительное расхождение часов и проверяет срок действия;
8. декодирует optional JSON `user` и `chat` только после успешной проверки подлинности.

Default maximum age равен одному часу, positive clock-skew tolerance равен 30 секундам:

```php
$validator = (new MiniAppValidator($botToken))
    ->maxAge(15 * 60)
    ->futureTolerance(10);
```

`validateAt()` принимает явный Unix timestamp для детерминированных проверок. В production нельзя передавать current time от клиента.

## Возвращаемые поля

`MiniAppInitData` содержит `queryId`, `ip`, `authDate`, `user`, `chat` и `startParam`. Полная authenticated decoded map остаётся в `$fields`, поэтому новые параметры MAX не теряются.

Считайте IP, username, photo URL, chat membership и optional fields атрибутами приложения, а не готовым решением об авторизации. Валидная подпись доказывает, что payload выдан MAX; права пользователя в вашей системе определяет приложение.

## `requestContact()`

MAX Bridge возвращает phone, `authDate` и hash. Проверьте, что телефон принадлежит текущему MAX account, используя тот же bot token и validated user ID:

```php
use Maxoxide\MiniAppContact;

$contact = new MiniAppContact($phone, $authDate, $hash);
if (!$validator->validateContact($contact, $validatedUserId)) {
    throw new RuntimeException('Invalid contact signature');
}
```

Подписанная строка имеет вид `auth_date=...\nphone=...\nuser_id=...`; ведущий `+` телефона удаляется по требованиям MAX. Подпись вычисляется HMAC-SHA256 непосредственно с bot token в качестве ключа.

Для contact `authDate` задайте отдельную freshness policy своего бизнес-процесса. `validateContact()` проверяет только ownership/signature.

## Checklist безопасности

- Проверяйте данные только на trusted backend; никогда не помещайте bot token в browser code.
- Если replay важен, принимайте init data только один раз за login/session.
- Требуйте HTTPS и привязывайте validated user ID к server session.
- Логируйте `MiniAppValidationException::getReason()`, а не raw init data, phone, hash или token.
- Не используйте authenticated optional fields как готовую авторизацию приложения.

Command-line verifier: [`examples/miniapp_validation.php`](../../examples/miniapp_validation.php).
