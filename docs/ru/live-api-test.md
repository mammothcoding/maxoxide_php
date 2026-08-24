# Проверка реального API

`examples/live_api_test.php` является интерактивным расширенным примером для пользователей maxoxide-php, которые хотят проверить библиотеку на реальном MAX Bot API со своими credentials. Он выполняет настоящую авторизацию, проверяет transport, доставку updates, сообщения, uploads, subscriptions и optional chat administration.

Скрипт делает реальные API calls. Используйте отдельного тестового бота, контролируемых пользователей и чаты, а также одноразовый контент. Не запускайте destructive scenarios на production-боте или в важном чате.

## Получение подходящей версии исходников

Запускайте пример из checkout maxoxide-php той же версии, которую использует ваше приложение:

```bash
git clone https://github.com/mammothcoding/maxoxide_php.git
cd maxoxide_php
git checkout "v<version>"
composer install
php examples/live_api_test.php
```

Замените `<version>` на установленную версию, например `v3.0.0`. Не выполняйте `git checkout` только при намеренной проверке unreleased-кода из default branch.

Нужен PHP 7.4 или новее с `ext-curl` и `ext-json`. Скрипт также умеет использовать repository `bootstrap.php`, если Composer autoload недоступен, но рекомендуется установить зависимости подходящей версии.

## Credentials

Bot API token обязателен. Webhook secret опционален и может понадобиться для webhook-режима или восстановления subscriptions, временно отключённых перед long polling:

- `MAX_BOT_TOKEN`: token отдельного тестового бота;
- `MAX_WEBHOOK_SECRET`: secret проверяемой или временно отключённой subscription.

Скрипт читает эти переменные при наличии и спрашивает отсутствующие значения. Secret, введённый через prompt, виден, поэтому предпочитайте protected environment, а interactive fallback запускайте в приватном терминале без screen sharing. Credentials не принимаются через command-line arguments.

Используйте только token отдельного тестового бота. MAX не возвращает webhook secrets из `getSubscriptions()`: если существующая subscription использует secret, укажите то же значение до разрешения временно отключить её, иначе идентичное восстановление не гарантируется.

## Конфигурация

При запуске выберите русский или английский язык и transport для updates:

- `long_polling`: проверяет typed, raw и filtered polling. Активные webhook subscriptions блокируют long polling, поэтому скрипт может предложить временно удалить их и затем восстановить сохранённые subscriptions.
- `webhook`: запускает минимальный локальный HTTP receiver. Публичный HTTPS URL должен перенаправлять запросы на указанный listen address через контролируемый reverse proxy или tunnel. Этот receiver предназначен для ручной проверки, а не production.

Остальные prompts опциональны, пока выбранный сценарий не требует значение:

- URL бота для показа во время активации личного чата;
- публичная ссылка канала для `getChatByLink()`;
- публичный webhook URL, shared secret и local listen address;
- пути к локальным file, image, video и audio;
- задержка между API requests, по умолчанию 400 мс;
- polling timeout, по умолчанию 5 секунд.

Когда начнётся этап личного чата, отправьте новое сообщение `/live`. В long-polling режиме более раннее сообщение игнорируется при очистке backlog.

## Проверяемые сценарии

Скрипт проверяет или предлагает интерактивно проверить:

- авторизацию бота и `BotInfo`;
- доставку update через long polling или webhook;
- поиск канала по публичной ссылке;
- text, Markdown, structured messages и link-preview options с адресацией по chat/user;
- keyboards, callbacks, message/contact/location/link/open-app/clipboard/chat buttons;
- получение, изменение и удаление messages, входящие attachments, markup и lifecycle updates;
- upload URLs, file/byte uploads и optional image/video/audio send helpers;
- webhook subscriptions и optional временную замену command menu;
- optional group metadata, members, administrators, sender actions, pinning, rollback title, membership changes, leave и delete.

Optional scenarios без данных или подтверждения получают `SKIP`. Итоговая сводка перечисляет все `PASS`, `FAIL` и `SKIP`; при наличии хотя бы одного `FAIL` процесс завершается с ненулевым exit status.

## Побочные эффекты и cleanup

Скрипт спрашивает подтверждение optional и destructive operations, но подтверждённые действия реальны:

- test messages и uploaded attachments создаются и могут остаться в чатах;
- webhook subscriptions могут удаляться и создаваться заново;
- в webhook transport subscription, зарегистрированная скриптом, остаётся активной, пока вы не удалите её после прогона;
- command menu бота может временно заменяться;
- title группы может меняться с последующим rollback;
- administrator или membership state может меняться;
- `block=true` может запретить удалённому участнику вернуться по ссылке;
- `deleteChat()` и `leaveChat()` необратимы со стороны SDK;
- chat button может создать настоящий чат, требующий ручного cleanup.

Восстановление commands, сохранённых webhooks и title выполняется best-effort. Созданный default upload file удаляется при завершении процесса. Прерывание, потеря сети, недостаточные права или API error могут оставить remote state изменённым. После каждого прогона проверьте bot commands, webhook subscriptions, созданные чаты, group membership и test messages.

## Ограничения

- MAX сейчас помечает comments API как временно недоступный, поэтому скрипт не зависит от этих методов.
- Экспериментальная интеграция Digital ID не входит в этот скрипт и требует отдельные credentials и onboarding schemas.
- Успешный прогон подтверждает выбранные сценарии для конкретных bot, account, client и момента времени. Он не доказывает production capacity, availability или корректность application-specific handlers.
- Console output содержит diagnostic identifiers и может содержать personal data из ручных проверок attachments/contact. Проверяйте его перед публикацией.
