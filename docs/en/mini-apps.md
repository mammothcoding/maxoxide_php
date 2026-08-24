# Mini Apps

Never trust `window.WebApp.initDataUnsafe` on a server. Send the original URL-encoded `window.WebApp.initData` string to a trusted backend and validate it there with the bot token.

## Launch validation

```php
use Maxoxide\MiniAppValidator;

$validator = new MiniAppValidator($botToken);
$data = $validator->validate($initData);
if ($data->user !== null) {
    echo 'Authenticated MAX user ' . $data->user->id;
}
```

The validator follows the current MAX algorithm:

1. parse URL-encoded key/value pairs and reject every duplicate decoded key;
2. remove exactly one required `hash`;
3. sort decoded values by key and join `key=value` lines with `\n`;
4. derive `secret_key = HMAC-SHA256(key="WebAppData", data=bot_token)`;
5. calculate `HMAC-SHA256(secret_key, launch_params)`;
6. decode the supplied 64-character hex hash and compare fixed-size bytes with `hash_equals()`;
7. require `auth_date`, reject excessive future clock skew, and enforce freshness;
8. decode optional `user` and `chat` JSON only after authenticity succeeds.

The default maximum age is one hour with 30 seconds of positive clock-skew tolerance:

```php
$validator = (new MiniAppValidator($botToken))
    ->maxAge(15 * 60)
    ->futureTolerance(10);
```

`validateAt()` accepts an explicit Unix timestamp for deterministic checks. Never pass a client-controlled current time in production.

## Returned fields

`MiniAppInitData` exposes `queryId`, `ip`, `authDate`, `user`, `chat`, and `startParam`. The complete authenticated decoded map remains in `$fields`, so newly added MAX parameters are not lost.

Treat IP, username, photo URL, chat membership, and optional fields as application attributes, not authorization decisions. A valid signature proves MAX issued the payload; your application must still decide what that user may do.

## `requestContact()`

MAX Bridge returns phone, `authDate`, and hash. Verify that the phone belongs to the current MAX account using the same bot token and the validated user ID:

```php
use Maxoxide\MiniAppContact;

$contact = new MiniAppContact($phone, $authDate, $hash);
if (!$validator->validateContact($contact, $validatedUserId)) {
    throw new RuntimeException('Invalid contact signature');
}
```

The signed string is `auth_date=...\nphone=...\nuser_id=...`; a leading `+` is removed from the phone as required by MAX. The signature uses HMAC-SHA256 with the bot token directly as key.

Apply a separate freshness check to contact `authDate` according to your business workflow. `validateContact()` verifies ownership/signature only.

## Security checklist

- Validate only on a trusted backend; never embed the bot token in browser code.
- Accept init data only once per login/session when replay matters.
- Enforce HTTPS and bind the validated user ID to the server session.
- Log `MiniAppValidationException::getReason()`, not raw init data, phone, hash, or token.
- Treat authenticated optional fields as untrusted for application authorization.

See [`examples/miniapp_validation.php`](../../examples/miniapp_validation.php) for a command-line verifier.
