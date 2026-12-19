# WhatsApp Inbox Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Read and reply to the shop's WhatsApp messages inside ScoopySheet (web and mobile), and turn chats into leads and customers.

**Architecture:** Meta calls a signed public webhook; messages land in two tables. One `InboxController` returns JSON to both the web page (session auth) and the mobile app (`mobile.auth`). Both poll; media download and push run on the existing database queue.

**Tech Stack:** Laravel 12, Inertia + Vue, Expo SDK 54 / React Native, WhatsApp Cloud API, Expo push.

**Spec:** `docs/superpowers/specs/2026-12-19-whatsapp-inbox-design.md`

## Global Constraints

- Official WhatsApp Cloud API only. No new Composer or npm dependencies; use `Http` and packages already installed.
- Free-form replies only within 24 hours of the customer's last message; after that, approved templates only.
- A message is never lost or duplicated. A reply never looks sent when it was not.
- Secrets live encrypted in `integrations` key `whatsapp_cloud`: `access_token`, `phone_number_id`, `business_account_id`, `app_secret`, `verify_token`. Never logged, never sent to a browser unmasked.
- Permission `inbox.use` guards the inbox; `settings.manage` guards connection settings.
- Menu entries show only when `Integration::isEnabled('whatsapp_cloud')` and the user has `inbox.use`.
- Tests: PHPUnit with `RefreshDatabase`, sqlite, `Http::fake()`. No test calls Meta or Expo.
- Before the first commit: the working tree on `fix/pathao-webhook` has unrelated uncommitted changes. Ask the owner how to branch; never include those files.
- After code changes run `graphify update .`.

## Review Focus

1. Meta delivers the same message twice, or out of order: one row, unread counted once, 24h window from the message's own time (Task 3).
2. A status arrives late (`delivered` after `read`): status never moves backwards (Task 3).
3. A customer sends a sticker, location, reaction or contact card: a visible placeholder, never a crash (Task 3).
4. A customer sends an HTML or SVG file: downloads as an attachment, never renders on our domain (Task 4).
5. Meta is unreachable or the token expired while replying: message saved as Failed with the reason, retry works (Task 4).

---

### Task 1: Tables, models, permission

**Files:**
- Create: `database/migrations/2026_12_19_000001_create_inbox_tables.php`, `app/Models/InboxConversation.php`, `app/Models/InboxMessage.php`
- Modify: `app/Support/Permissions.php`, `app/Providers/AppServiceProvider.php` (Gate list)
- Test: `tests/Feature/Inbox/InboxModelTest.php`

**Interfaces — Produces:**
- `inbox_conversations`: `channel` string, `external_id` string, `name` nullable, `phone` nullable, `customer_id` nullable (nullOnDelete), `lead_status` nullable, `lead_note` text nullable, `last_message_at`, `last_inbound_at` nullable, `unread_count` unsigned default 0. Unique `(channel, external_id)`.
- `inbox_messages`: `conversation_id` (cascade), `external_id` nullable unique, `direction` (`in`|`out`), `type` (`text`|`image`|`audio`|`video`|`document`|`template`|`unsupported`), `body` text nullable, `media_id`, `media_path`, `media_mime`, `media_name` nullable, `status` (`received`|`sending`|`sent`|`delivered`|`read`|`failed`), `error` nullable, `sent_by` nullable user, `sent_at`.
- `InboxConversation::LEAD_STATUSES = ['new','interested','won','lost']`; `messages(): HasMany`; `customer(): BelongsTo`; `windowOpen(): bool`.
- Permission `inbox.use`, group `inbox`, label `Read and reply to customer messages`.

- [ ] **Step 1: Failing tests**

```php
public function test_reply_window_is_24_hours_from_last_inbound(): void
{
    $c = new InboxConversation(['last_inbound_at' => now()->subHours(23)]);
    $this->assertTrue($c->windowOpen());
    $c->last_inbound_at = now()->subHours(25);
    $this->assertFalse($c->windowOpen());
    $c->last_inbound_at = null;
    $this->assertFalse($c->windowOpen());
}

public function test_inbox_permission_is_in_the_catalogue(): void
{
    $this->assertContains('inbox.use', Permissions::names());
    $this->assertTrue($this->superAdmin()->can('inbox.use'));
    $this->assertFalse(User::factory()->create()->can('inbox.use'));
}
```

- [ ] **Step 2:** `php artisan test tests/Feature/Inbox` — FAIL (class not found).
- [ ] **Step 3:** Migration (call `Permissions::sync()` at the end of `up()`), models with datetime casts, permission and `Gate::define`.
- [ ] **Step 4:** `php artisan test tests/Feature/Inbox tests/Feature/Access` — PASS.
- [ ] **Step 5:** Commit `feat(inbox): tables, models and inbox.use permission`.

### Task 2: Connection settings and API client

**Files:**
- Create: `app/Services/Inbox/WhatsAppCloud.php`
- Modify: `app/Http/Controllers/Settings/IntegrationController.php`, `routes/settings.php`, `resources/js/pages/business-settings/Integrations.vue`, `config/services.php`
- Test: `tests/Feature/Inbox/WhatsAppSettingsTest.php`

**Interfaces — Produces:**
- `config('services.whatsapp.graph_url')`, env `WHATSAPP_GRAPH_URL`, default `https://graph.facebook.com/v23.0` (check the current version in the Meta app dashboard and use that).
- `WhatsAppCloud` (reads `Integration::credentials('whatsapp_cloud')`; every non-2xx throws `WhatsAppException extends \RuntimeException` with Meta's `error.message`; connect timeout 5s, total 20s):
  - `connect(): array` — GET `/{phone_number_id}?fields=display_phone_number,verified_name`, then POST `/{business_account_id}/subscribed_apps` (without this Meta sends no webhooks).
  - `sendText(string $to, string $body): string` (returns Meta message id)
  - `sendMedia(string $to, string $type, string $path, string $mime, string $name, ?string $caption): string` — upload to `/{phone_number_id}/media`, then send by id.
  - `templates(): array` of `['name','language','body']`, APPROVED only, and only those with no `{{` variables.
  - `sendTemplate(string $to, string $name, string $language): string`
  - `downloadMedia(string $mediaId): array{contents:string,mime:string}`
- Routes `business-settings.integrations.whatsapp` (PUT) and `.whatsapp.test` (POST), inside the `can:settings.manage` group.

- [ ] **Step 1: Failing tests**

```php
// after PUT with all five fields and is_enabled=true, then GET the page:
$this->assertSame('TOKEN-abcd1234', Integration::credentials('whatsapp_cloud')['access_token']);
// Inertia prop whatsappCloud.access_token === '••••1234'; app_secret and verify_token masked too
// PUT again with '••••1234' keeps the stored token
// a user without settings.manage gets 403 on PUT and on test
// test route with Http::fake 200 -> session success containing the display number, and subscribed_apps was called
// Http::fake 401 {"error":{"message":"Invalid OAuth access token."}} -> session error with that message
```

- [ ] **Step 2:** `php artisan test tests/Feature/Inbox/WhatsAppSettingsTest.php` — FAIL.
- [ ] **Step 3:** Client and controller methods; add `access_token`, `app_secret`, `verify_token` to `$secretFields`; card "WhatsApp Cloud API" with the five fields, Enabled box, Save, Test connection, and the read-only webhook URL (`url('/api/webhooks/whatsapp')`).
- [ ] **Step 4:** Test PASS; `npm run build` succeeds.
- [ ] **Step 5:** Commit `feat(inbox): WhatsApp Cloud API settings and client`.

### Task 3: Webhook and media download

**Files:**
- Create: `app/Http/Controllers/API/WhatsAppWebhookController.php`, `app/Services/Inbox/InboundWhatsApp.php`, `app/Jobs/DownloadInboxMedia.php`
- Modify: `routes/api.php` (beside the courier webhooks, public)
- Test: `tests/Feature/Inbox/WhatsAppWebhookTest.php`

**Interfaces — Consumes:** Task 1 models, `WhatsAppCloud::downloadMedia`. **Produces:**
- `GET|POST /api/webhooks/whatsapp`; `InboundWhatsApp::handle(array $payload): void`; `DownloadInboxMedia(int $messageId)` with `$tries = 5`, `$backoff = 30`, writing `inbox/{conversation_id}/{message_id}` on the `local` disk.

- [ ] **Step 1: Failing tests** (helper signs the raw JSON: `X-Hub-Signature-256: sha256=` + `hash_hmac('sha256', $raw, 'APPSECRET')`)

```php
test_verification: GET ?hub.mode=subscribe&hub.verify_token=VT&hub.challenge=123 -> 200 body "123"; wrong token -> 403
test_bad_or_missing_signature_is_rejected: 403, InboxMessage::count() 0
test_no_saved_app_secret_rejects_everything: 403
test_text_message_is_stored_once: POST same payload twice -> 200 both, count 1, unread_count 1, name from contacts[0].profile.name
test_late_message_keeps_newest_times: post newer then older -> last_inbound_at is the newer timestamp; an old-only message leaves windowOpen() false
test_status_never_goes_backwards: read then delivered -> 'read'; failed sets error from errors[0].title
test_sticker_location_reaction_contacts: each stored with a non-empty body, 200
test_media_message_queues_download: Queue::assertPushed(DownloadInboxMedia::class)
test_download_job_stores_file: Storage::fake('local') + Http::fake -> media_path exists
test_other_phone_number_id_is_ignored: metadata.phone_number_id differs -> nothing stored, 200
```

- [ ] **Step 2:** Run the file — FAIL.
- [ ] **Step 3:** Verify with `hash_equals` against `$request->getContent()`. Use `createOrFirst` for conversation and message; bump `unread_count` and times only when `wasRecentlyCreated`. Message time is Meta's `timestamp`. Status rank `sent < delivered < read`. Sticker is stored as `image`; location as a maps link; the rest as `unsupported` with `[type]`. Let storage errors return 500 so Meta retries.
- [ ] **Step 4:** PASS.
- [ ] **Step 5:** Commit `feat(inbox): receive WhatsApp messages`.

### Task 4: Inbox JSON endpoints: read, reply, media

**Files:**
- Create: `app/Http/Controllers/InboxController.php`
- Modify: `routes/web.php` (in `auth,verified`, `can:inbox.use`, prefix `inbox/data`), `routes/api.php` (in `mobile.auth`, `can:inbox.use`, prefix `inbox`)
- Test: `tests/Feature/Inbox/InboxApiTest.php`

**Interfaces — Consumes:** `WhatsAppCloud`, models. **Produces** (same paths under both prefixes):

| Method and path | Request | Response |
|---|---|---|
| GET `conversations` | `?unread=1&lead_status=new&search=&page=` | paginated `{data:[Conversation]}`, newest first |
| GET `conversations/{c}` | `?before={id}` | `{conversation, messages:[Message]}` last 50, oldest first; sets unread 0 |
| POST `conversations/{c}/messages` | `text` (max 4096) or `file` (+`text` caption) | `{message}` 201 |
| POST `conversations/{c}/template` | `name`, `language` | `{message}` 201 |
| GET `templates` | | `{data}` |
| POST `messages/{m}/retry` | | `{message}` |
| GET `messages/{m}/media` | | file |

- `Conversation` = `{id,name,phone,unread_count,last_message_at,window_open,lead_status,lead_note,customer:{id,name}|null,preview}`. `Message` = `{id,direction,type,body,status,error,has_media,media_name,sent_at}`.
- File rules: `jpg,jpeg,png` max 5 MB sent as image; `pdf,doc,docx,xls,xlsx,txt` max 16 MB sent as document.

- [ ] **Step 1: Failing tests**

```php
test_all_routes_need_inbox_use: web and mobile -> 403 for a user without it
test_text_reply_is_sent_and_marked_sent: external_id from fake, status 'sent', sent_by set
test_reply_outside_window_is_422_and_nothing_goes_to_meta: Http::assertNothingSent()
test_template_works_outside_window
test_meta_error_saves_failed_message_with_reason: 201, status 'failed', error = Meta's message
test_connection_timeout_saves_failed_message
test_retry_only_for_failed: resends and becomes 'sent'; retry of a sent message -> 422
test_opening_a_chat_clears_unread
test_html_file_is_served_as_attachment: Content-Disposition starts 'attachment', X-Content-Type-Options 'nosniff', Content-Type 'application/octet-stream'
test_media_not_downloaded_yet_is_404
```

- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Save the message as `sending` before calling Meta, then `sent` or `failed`. Retry claims the row with an atomic `where status=failed` update so a double tap sends once; free-form retry also respects the window. Only `image/jpeg,png,webp`, `audio/*`, `video/*`, `application/pdf` are served inline.
- [ ] **Step 4:** PASS.
- [ ] **Step 5:** Commit `feat(inbox): read and reply endpoints`.

### Task 5: Lead and customer

**Files:** Modify `app/Http/Controllers/InboxController.php`, both route groups. Test: `tests/Feature/Inbox/InboxLeadTest.php`.

**Interfaces — Produces:** PUT `conversations/{c}/lead` `{lead_status: ?in LEAD_STATUSES, lead_note: ?max 2000}`; POST `conversations/{c}/customer` `{name?}` → `{conversation}`. `InboundWhatsApp` links an existing customer by `Customer::phoneKey()` when the conversation is created.

- [ ] **Step 1: Failing tests**

```php
test_lead_status_and_note_are_saved; null status removes the lead; 'hot' -> 422
test_existing_customer_is_linked_by_phone: customer '01712345678', wa_id '8801712345678' -> customer_id set
test_create_customer_reuses_existing_match: call twice -> Customer::count() 1
test_create_customer_from_new_number: phone saved as '01712345678' for wa_id '8801712345678'; other countries keep '+<wa_id>'
```

- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS.
- [ ] **Step 5:** Commit `feat(inbox): leads and customer linking`.

### Task 6: Web inbox page

**Files:**
- Create: `resources/js/pages/inbox/Index.vue`
- Modify: `routes/web.php` (`GET inbox` → `inbox/Index`, 404 when not enabled), `app/Http/Middleware/HandleInertiaRequests.php`, `resources/js/navigation/nav.ts`, `resources/js/components/NavMain.vue`, `resources/js/i18n/locales/en*` and `bn*` (`nav.items.inbox`)
- Test: `tests/Feature/Inbox/InboxPageTest.php`

**Interfaces — Produces:** shared props `flags.inbox: bool`, `inboxUnread: int` (lazy closure); nav item `{ labelKey:'nav.items.inbox', href:'/inbox', flag:'inbox' }` in the `customers` group.

- [ ] **Step 1: Failing tests:** enabled + permitted → page 200 with `flags.inbox` true; disabled → `/inbox` 404 and flag false; no permission → 403 and flag false.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Page: list with Unread and lead-status filters and search; thread with media, status ticks, Failed reason + Retry, text box and attach button, replaced by a template picker when `window_open` is false; side panel for lead and customer. Under `md` show list or thread, not both. Poll list and open thread every 5s, pause when the tab is hidden, clear the timer on unmount. Keep typed text when a request fails. Unread badge beside the menu item.
- [ ] **Step 4:** Tests PASS, `npm run build` succeeds; open `/inbox` on the local site and check send, failed, template and narrow layouts.
- [ ] **Step 5:** Commit `feat(inbox): web inbox page`.

### Task 7: Push on new message

**Files:**
- Create: `database/migrations/2026_12_19_000002_create_push_tokens_table.php`, `app/Jobs/SendInboxPush.php`
- Modify: `app/Services/Inbox/InboundWhatsApp.php`, `routes/api.php`, `app/Http/Controllers/InboxController.php`, `app/Support/MobileData.php`
- Test: `tests/Feature/Inbox/InboxPushTest.php`

**Interfaces — Produces:**
- `push_tokens`: `user_id`, `api_token_id` (both cascade, so logout removes it), `token` unique.
- POST `/api/mobile/push-token` `{token}`.
- `SendInboxPush(int $messageId)`: POST `https://exp.host/--/api/v2/push/send`, title = contact name, body = first 100 characters, `data.conversationId`.
- `MobileData::user()` gains `'inbox' => bool` (enabled and permitted).

- [ ] **Step 1: Failing tests:** new message pushes once (duplicate webhook does not); only users with `inbox.use` receive; `DeviceNotRegistered` deletes the token; logout deletes it; same device token moves to the newly logged-in user.
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS.
- [ ] **Step 5:** Commit `feat(inbox): mobile push for new messages`.

### Task 8: Mobile inbox

**Files:**
- Create: `mobile/src/screens/InboxModule.tsx`, `mobile/src/push.ts`
- Modify: `mobile/src/screens/HomeScreen.tsx` (`TabKey` + `'inbox'`, menu item shown when `user.inbox`), `mobile/src/types.ts`, `mobile/App.tsx`, `mobile/app.json` (`android.googleServicesFile`)

**Interfaces — Consumes:** Task 4, 5, 7 endpoints via `apiRequest`. **Produces:** `InboxModule({ token, openConversationId }: { token: string; openConversationId?: number })`; `registerPushToken(token: string): Promise<void>` using project id from `app.json`, silent on failure.

- [ ] **Step 1:** List and thread with the same behaviour as Task 6 (filters, lead, customer, template picker, retry, 5s polling only while visible and app active). Android back button goes thread → list.
- [ ] **Step 2:** Attach with `expo-document-picker`; images load with the `Authorization` header (never a token in the URL); other files download with `expo-file-system` and open with `expo-sharing`.
- [ ] **Step 3:** Register the push token after login; tapping a notification opens its conversation, also from a closed app.
- [ ] **Step 4:** `npx tsc --noEmit` in `mobile/` — no errors.
- [ ] **Step 5:** On a real device with a release build: receive, reply, attach, tap a notification. Push needs `google-services.json` and an FCM V1 key in EAS (owner provides). Check `git ls-files mobile/android`: if native files are tracked, add the Google services Gradle plugin there too.
- [ ] **Step 6:** Commit `feat(inbox): mobile inbox`.

### Task 9: Go-live guide

**Files:** Create `docs/whatsapp-inbox-go-live.md`.

- [ ] **Step 1:** Write in Bangla, numbered: Meta Business account; developer app with the WhatsApp product; add the new number (not registered on any WhatsApp app); system user with a permanent token (`whatsapp_business_messaging`, `whatsapp_business_management`); payment method; fill the Integrations card; set the webhook URL `https://vamiro.shop/api/webhooks/whatsapp` and verify token; subscribe to `messages`; set the app to Live (needs a privacy policy URL); Test connection; grant `inbox.use` to staff; rebuild app and queue containers so migrations run and the worker loads new jobs.
- [ ] **Step 2:** With the owner, send one real message in each direction and record the result in the file.
- [ ] **Step 3:** `php artisan test`, `npm run build`, `graphify update .`. Commit `docs: WhatsApp inbox go-live`.
