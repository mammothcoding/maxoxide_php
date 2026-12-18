# Live API validation

[`examples/live_api_test.php`](../../examples/live_api_test.php) is an interactive example for checking the real MAX Bot API. It covers authorization, update delivery, messages, uploads, subscriptions, and optional channel and group scenarios.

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

Replace `<version>` with your installed version, for example `5.0.0` for `git checkout v5.0.0`. Omit `git checkout` only when validating unreleased code from the default branch.

PHP 7.4 or newer with `ext-curl` and `ext-json` is required. The script can also use the repository `bootstrap.php` when Composer autoload is unavailable, but installing the matching package dependencies is recommended.

## Credentials

The Bot API token is required. A webhook secret is optional and may be needed to test webhook mode or to restore subscriptions temporarily disabled for long polling:

- `MAX_BOT_TOKEN`: token of the dedicated test bot;
- `MAX_WEBHOOK_SECRET`: secret used by the tested or temporarily disabled subscription.

The script reads these variables when present and prompts for missing values. Prompted secret input is visible, so prefer a protected environment and run interactive fallback in a private terminal without screen sharing. Credentials are not accepted as command-line arguments.

MAX does not return webhook secrets from `getSubscriptions()`. Provide the original secret before allowing the script to temporarily disable or replace a protected subscription. If subscriptions use different secrets, do not disable them together: the script accepts only one value.

## Configuration

At startup, select English or Russian and choose an update transport:

- `long_polling`: checks typed, raw, and filtered polling. Active webhook subscriptions prevent long polling, so the script can ask to remove them temporarily and restore the captured subscriptions afterward.
- `webhook`: starts a minimal local HTTP receiver. A public HTTPS URL must route to the listen address through your controlled reverse proxy or tunnel. Use an existing subscription or allow the script to register a temporary one.

Remaining prompts are optional unless a selected scenario requires them:

- bot URL shown during private-chat activation;
- public channel link for `getChatByLink()`;
- channel post ID for the comments checks; the bot needs access and the required channel permissions;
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
- keyboards and callback answers with replacement messages; separate API round trip and client rendering/copy checks for the `clipboard` button;
- message retrieval by ID and with `before`/`after` bounds, with the expected message checked in both responses; editing and deletion;
- comment reads and, only after confirmation, creation, retrieval, editing, and deletion of a temporary comment;
- upload URLs, file/byte uploads, optional image/video/audio send helpers, and the `video_type` of a regular video upload when supplied;
- webhook subscriptions, verification of restored URL, API version, and `update_types`, and optional temporary command-menu replacement;
- optional group metadata, members, administrators, sender actions, pinning, title rollback, leaving, and deletion. When the script sees `bot_added` for the group selected via `/group_live`, it checks typed parsing and reports whether `user` was present.

Optional scenarios without input or confirmation are reported as `SKIP`. The final summary lists every `PASS`, `FAIL`, and `SKIP`; one or more failures produce a non-zero process exit status.

## Side effects and cleanup

The script asks before optional or destructive operations, but confirmed actions are real:

- test messages and uploaded attachments are created and may remain in chats;
- webhook subscriptions may be removed and recreated;
- the script attempts to remove a transport subscription it registered and restore any previous subscription at that URL;
- the bot command menu may be replaced temporarily;
- a group title may be changed and rolled back;
- administrator rights may change;
- if confirmed, a temporary comment is created, edited, and deleted;
- `deleteChat()` and `leaveChat()` are destructive and cannot be rolled back by the SDK;
- a chat button may create a real chat that requires manual cleanup.

Cleanup is best-effort. Restored subscriptions are read back and checked against the saved URL, API version, and `update_types`, ignoring the order of update types. MAX does not expose the secret for comparison. The generated default upload file is removed at process shutdown. After an interruption or API failure, check for leftover remote changes.

## Limitations

- Member addition and removal, including `block=true`, are skipped because restricted `addMembers()` access makes rollback unreliable.
- Some MAX clients do not display `clipboard` even when the API round trip preserves it. The two checks report separate outcomes.
- The experimental Digital ID partner integration is outside this script and requires separate credentials and onboarding schemas.
- A successful run validates selected scenarios for that bot, account, client, and point in time. It does not prove production capacity, availability, or application-specific handler correctness.
- Console output contains diagnostic identifiers and may contain personal data from manual attachment/contact checks. Review it before sharing.
