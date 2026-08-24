# Live API validation

`examples/live_api_test.php` is an interactive advanced example for maxoxide-php users who want to validate the library against the real MAX Bot API with their own credentials. It exercises actual authorization, transport, update delivery, messages, uploads, subscriptions, and optional chat administration.

This script performs real API calls. Use a dedicated test bot, controlled users and chats, and disposable content. Do not run destructive scenarios against a production bot or an important chat.

## Get the matching source

Run the example from a maxoxide-php source checkout matching the version used by your application:

```bash
git clone https://github.com/mammothcoding/maxoxide_php.git
cd maxoxide_php
git checkout "v<version>"
composer install
php examples/live_api_test.php
```

Replace `<version>` with your installed version, for example `v3.0.0`. Omit `git checkout` only when intentionally validating unreleased code from the default branch.

PHP 7.4 or newer with `ext-curl` and `ext-json` is required. The script can also use the repository `bootstrap.php` when Composer autoload is unavailable, but installing the matching package dependencies is recommended.

## Credentials

The Bot API token is required. A webhook secret is optional and may be needed to test webhook mode or to restore subscriptions temporarily disabled for long polling:

- `MAX_BOT_TOKEN`: token of the dedicated test bot;
- `MAX_WEBHOOK_SECRET`: secret used by the tested or temporarily disabled subscription.

The script reads these variables when present and prompts for missing values. Prompted secret input is visible, so prefer a protected environment and run interactive fallback in a private terminal without screen sharing. Credentials are not accepted as command-line arguments.

Use only a dedicated test-bot token. MAX does not return webhook secrets from `getSubscriptions()`: if an existing subscription uses a secret, provide the same value before allowing the script to disable it, or an identical restoration cannot be guaranteed.

## Configuration

At startup, select English or Russian and choose an update transport:

- `long_polling`: checks typed, raw, and filtered polling. Active webhook subscriptions prevent long polling, so the script can ask to remove them temporarily and restore the captured subscriptions afterward.
- `webhook`: starts a minimal local HTTP receiver. A public HTTPS URL must route to the prompted listen address through your controlled reverse proxy or tunnel. The receiver is for this manual validation script, not a production server.

Remaining prompts are optional unless a selected scenario requires them:

- bot URL shown during private-chat activation;
- public channel link for `getChatByLink()`;
- public webhook URL, shared secret, and local listen address;
- local file, image, video, and audio paths;
- delay between API requests, 400 ms by default;
- polling timeout, 5 seconds by default.

When the private-chat phase starts, send a new `/live` message. In long-polling mode, an earlier message is ignored when the update backlog is drained.

## Covered scenarios

The script checks or offers interactive checks for:

- bot authorization and `BotInfo`;
- long-polling or webhook update delivery;
- channel lookup by public link;
- chat- and user-addressed text, Markdown, structured messages, and link-preview options;
- keyboards, callbacks, message/contact/location/link/open-app/clipboard/chat buttons;
- message retrieval, editing, deletion, incoming attachments, markup, and lifecycle updates;
- upload URLs, file/byte uploads, and optional image/video/audio send helpers;
- webhook subscriptions and optional temporary command-menu replacement;
- optional group metadata, members, administrators, sender actions, pinning, title rollback, membership changes, leaving, and deletion.

Optional scenarios without input or confirmation are reported as `SKIP`. The final summary lists every `PASS`, `FAIL`, and `SKIP`; one or more failures produce a non-zero process exit status.

## Side effects and cleanup

The script asks before optional or destructive operations, but confirmed actions are real:

- test messages and uploaded attachments are created and may remain in chats;
- webhook subscriptions may be removed and recreated;
- in webhook transport mode, a subscription registered by the script remains configured unless you remove it afterward;
- the bot command menu may be replaced temporarily;
- a group title may be changed and rolled back;
- administrator or membership state may be changed;
- `block=true` may prevent a removed member from rejoining through a link;
- `deleteChat()` and `leaveChat()` are destructive and cannot be rolled back by the SDK;
- a chat button may create a real chat that requires manual cleanup.

Command, captured webhook, and title restoration is best-effort. The generated default upload file is removed at process shutdown. Interruption, lost connectivity, insufficient permissions, or an API failure can leave remote state changed. Review bot commands, webhook subscriptions, created chats, group membership, and test messages after every run.

## Limitations

- MAX currently marks comments API methods temporarily unavailable, so the script does not depend on them.
- The experimental Digital ID partner integration is outside this script and requires separate credentials and onboarding schemas.
- A successful run validates selected scenarios for that bot, account, client, and point in time. It does not prove production capacity, availability, or application-specific handler correctness.
- Console output contains diagnostic identifiers and may contain personal data from manual attachment/contact checks. Review it before sharing.
