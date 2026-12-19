# Messenger + Instagram Inbox, Delivery Form and Draft Orders Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Put Messenger and Instagram DMs in the existing central inbox through a small channel layer, and let staff send a delivery-details link that creates a draft order, with lead follow-up dates and a consent record.

**Architecture:** An interface `Channel` is introduced; the existing WhatsApp code is wrapped by an adapter with no behaviour change. One Meta driver pair (Messenger, Instagram) talks to the Graph API with a Page token. The delivery form is a channel-independent public link that creates a draft in the existing `order_notes` table.

**Tech Stack:** Laravel (PHP 8.4), Inertia + Vue 3 (web), React Native (mobile), MySQL, PHPUnit via `php artisan test`, Wayfinder generated routes.

**Spec:** `docs/superpowers/specs/2026-12-19-messenger-instagram-inbox-design.md` (approved 2026-12-19). Read it and `docs/superpowers/specs/2026-12-19-whatsapp-inbox-design.md` first.

## Global Constraints

- Official Meta Graph API only. No unofficial libraries, no scraping.
- WhatsApp behaviour, routes, data and its tests (`tests/Feature/Inbox/*`) stay green and **unchanged** unless a task says otherwise.
- Reply window is 24 hours for every channel. No Meta message tag is used. No marketing is sent in this plan.
- Nothing sends without a staff action; no bulk send, no auto-reply, no automatic follow-up message.
- Permission `inbox.use` for the inbox; connecting stays under `settings.manage`.
- Secrets are stored encrypted in `integrations` and masked like the WhatsApp card; never logged.
- Delivery form fields: **name, phone, address required**, plus thana and district (required) and an optional marketing opt-in tick. Link: random token, expires after **72 hours**, single use, rate limited.
- Draft orders reuse `order_notes` and are never confirmed automatically; no stock or finance effect until staff convert.
- One Page only (no `page_id` column). TikTok, WhatsApp QR and marketing sending are out of scope.
- Do not run migrations on production, deploy, or commit without the owner's go-ahead. Run tests only against the test database (`php artisan test`).
- After code changes run `graphify update .` (repo rule in `CLAUDE.md`).

## Review Focus

Failure modes the spec implies that no task's happy-path tests cover (each is pinned by a test in the owning task):

1. Meta delivers our own sent message back as an "echo" event: it must not become an inbound customer message or raise unread (Task A4).
2. A webhook for a Page ID that is not the configured one, or for an unsubscribed field: ignored with 200 (Task A4).
3. A customer sends a message with an attachment URL that has expired or is unreachable: the message row still exists, download job retries, nothing is lost (Task A2).
4. The delivery link opened twice, after expiry, with a tampered token, or with a missing/invalid phone: no second order, no data leak, clear error (Task B2).
5. A staff member sends the delivery form to a chat whose window has closed: refused, no Meta call (Task B2).

---

## Part A: Channel layer, Messenger, Instagram

### Task A1: Channel contract, registry, WhatsApp adapter

**Files:**
- Create: `app/Services/Inbox/Channels/Channel.php`, `WhatsAppChannel.php`, `ChannelRegistry.php`, `app/Services/Inbox/ChannelException.php`
- Modify: `app/Services/Inbox/WhatsAppException.php` (extend `ChannelException`)
- Test: `tests/Feature/Inbox/ChannelRegistryTest.php`

**Interfaces:**
- Produces:
  - `interface Channel { key(): string; windowHours(): int; supportsTemplates(): bool; sendText(InboxConversation $c, string $body): string; sendMedia(InboxConversation $c, string $type, string $path, string $mime, ?string $name, ?string $caption): string; downloadMedia(InboxMessage $m, string $toPath): string; }` — `sendText`/`sendMedia` return Meta's message id, `downloadMedia` returns the mime type; all throw `ChannelException`.
  - `class ChannelRegistry { for(string $channel): Channel; connected(): array /* list of channel keys */; isConnected(string $channel): bool; }` — throws `InvalidArgumentException` for an unknown key.
  - `class ChannelException extends RuntimeException`; `WhatsAppException extends ChannelException`.
  - `WhatsAppChannel::sendTemplate(string $to, string $name, string $language): string` (not on the interface).

- [ ] **Step 1: Write the failing tests** in `ChannelRegistryTest`: `test_whatsapp_resolves_to_adapter`, `test_unknown_channel_throws`, `test_connected_lists_only_enabled_integrations` (enable `whatsapp_cloud` → `['whatsapp']`; none enabled → `[]`), `test_whatsapp_adapter_sends_text_through_cloud_client` (Http::fake, assert the Graph request body equals today's).
- [ ] **Step 2: Run** `php artisan test tests/Feature/Inbox/ChannelRegistryTest.php` — expect FAIL (classes missing).
- [ ] **Step 3: Implement** the contract, adapter (delegates to `WhatsAppCloud`; `windowHours()` 24; `supportsTemplates()` true), registry (connected = `Integration::isEnabled('whatsapp_cloud')`, plus `meta_pages` added in A5), exception base class.
- [ ] **Step 4: Run** the new test and `php artisan test tests/Feature/Inbox` — expect all PASS (WhatsApp unchanged).
- [ ] **Step 5: Commit** (only with the owner's go-ahead) `refactor(inbox): channel contract with a WhatsApp adapter`.

### Task A2: Make the controller and media job channel-aware

**Files:**
- Modify: `app/Http/Controllers/InboxController.php`, `app/Jobs/DownloadInboxMedia.php`, `app/Models/InboxConversation.php`
- Create: `database/migrations/2026_12_20_000001_widen_inbox_media_id.php` (`inbox_messages.media_id` → `text`)
- Test: `tests/Feature/Inbox/InboxChannelTest.php`

**Interfaces:**
- Consumes: `ChannelRegistry::for()`, `Channel::*` from A1.
- Produces: `InboxConversation::windowOpen()` uses `ChannelRegistry::for($this->channel)->windowHours()`; `InboxController::deliver()` catches `ChannelException`; JSON conversation gains `channel` (string) and `supports_templates` (bool).

- [ ] **Step 1: Write failing tests**: `test_conversation_json_has_channel_and_template_support`; `test_template_endpoints_are_422_for_non_whatsapp_chat` (a chat with channel `messenger`); `test_reply_to_messenger_chat_outside_window_is_422_and_nothing_is_sent` (Http::fake assert nothing sent); `test_download_job_keeps_message_when_attachment_url_fails` (Review Focus 3: job throws, row and `media_id` remain, `media_path` null).
- [ ] **Step 2: Run** `php artisan test tests/Feature/Inbox/InboxChannelTest.php` — expect FAIL.
- [ ] **Step 3: Implement** in `InboxController`: replace `WhatsAppCloud` use in `deliver()` with `$this->channels->for($conversation->channel)` and `ChannelException`; keep the template methods WhatsApp-only (`abort_unless($conversation->channel === 'whatsapp', 422, ...)`); add `channel` and `supports_templates` to the `conversation()` array. `DownloadInboxMedia` resolves the channel from the message's conversation. Run the migration only on the test database.
- [ ] **Step 4: Run** `php artisan test tests/Feature/Inbox` — all PASS including old WhatsApp tests.
- [ ] **Step 5: Commit** `refactor(inbox): send and download through the channel registry`.

### Task A3: Meta Graph client and Messenger/Instagram channels

**Files:**
- Create: `app/Services/Inbox/MetaGraph.php`, `app/Services/Inbox/Channels/MetaChannel.php` (abstract), `MessengerChannel.php`, `InstagramChannel.php`, `app/Services/Inbox/MetaException.php`
- Modify: `config/services.php` (`meta.graph_url`, default `https://graph.facebook.com/v21.0`, confirm the current version on Meta's page)
- Test: `tests/Feature/Inbox/MetaChannelTest.php`

**Interfaces:**
- Produces:
  - `MetaGraph::send(string $recipientId, array $message): string` (POST `/{page_id}/messages` with `messaging_type=RESPONSE`, returns `message_id`); `MetaGraph::profileName(string $id): ?string`; `MetaGraph::subscribe(): array` (subscribes the app to the Page's `messages` fields); `MetaGraph::page(): array` (name, id); `MetaGraph::download(string $url, string $toPath): string` (streams, returns mime).
  - `MetaException extends ChannelException`. Credentials key `meta_pages`: `page_id`, `page_access_token`, `instagram_account_id`, `app_secret`, `verify_token`.
  - `MessengerChannel`/`InstagramChannel` implement `Channel`; `windowHours()` 24, `supportsTemplates()` false; media sent as an attachment by URL-less upload (`filedata`) per Meta's send API (builder confirms the call in Meta's docs).

- [ ] **Step 1: Write failing tests** (Http::fake): `test_messenger_text_send_posts_to_page_messages_with_response_type`, `test_instagram_text_send_uses_instagram_account_id`, `test_meta_error_becomes_meta_exception_with_meta_reason`, `test_connection_failure_is_a_readable_exception`, `test_missing_credentials_say_what_is_missing`, `test_rate_limit_error_marks_the_message_failed_with_a_readable_reason_and_is_never_retried_automatically` (a Meta rate-limit/temporary-block response saves the message as `failed`; retry stays a staff tap, there is no automatic retry loop).
- [ ] **Step 2: Run** — expect FAIL.
- [ ] **Step 3: Implement** modelled on `WhatsAppCloud::call()` (timeouts 5/20 s, every failure a `MetaException`, token never in the message).
- [ ] **Step 4: Run** `php artisan test tests/Feature/Inbox` — PASS.
- [ ] **Step 5: Commit** `feat(inbox): Meta Graph client with Messenger and Instagram channels`.

### Task A4: Meta webhook (receive)

**Files:**
- Create: `app/Http/Controllers/API/MetaWebhookController.php`, `app/Services/Inbox/InboundMeta.php`
- Modify: `routes/api.php` (add `GET/POST /webhooks/meta`)
- Test: `tests/Feature/Inbox/MetaWebhookTest.php`

**Interfaces:**
- Consumes: `MetaGraph::profileName`, `DownloadInboxMedia`, `SendInboxPush`.
- Produces: `InboundMeta::handle(array $payload): void`; routes named `webhooks.meta`. Same trust model as `WhatsAppWebhookController` (verify token on GET, `X-Hub-Signature-256` with the app secret on POST, reject if secret empty).

- [ ] **Step 1: Write failing tests**: `test_verification_with_token`; `test_bad_or_missing_signature_is_rejected`; `test_no_saved_secret_rejects_everything`; `test_messenger_text_is_stored_once_when_meta_repeats_it`; `test_instagram_event_creates_instagram_channel_chat`; `test_echo_of_our_own_message_is_not_an_inbound_message` (Review Focus 1, `is_echo`); `test_other_page_id_is_ignored_with_200` (Review Focus 2); `test_attachment_message_queues_download`; `test_read_receipt_updates_sent_message_and_never_moves_status_backwards`; `test_chat_name_comes_from_profile_and_falls_back_quietly`.
- [ ] **Step 2: Run** — expect FAIL.
- [ ] **Step 3: Implement** reusing the idempotency pattern of `InboundWhatsApp` (`createOrFirst` on external id, locked unread/last-inbound update, `max()` of times). `external_id` is the sender's Page-scoped id; `phone` stays null; `object: page` → channel `messenger`, `object: instagram` → `instagram`.
- [ ] **Step 4: Run** `php artisan test tests/Feature/Inbox` — PASS.
- [ ] **Step 5: Commit** `feat(inbox): receive Messenger and Instagram messages`.

### Task A5: Connect card and menu gating

**Files:**
- Modify: `app/Http/Controllers/Settings/IntegrationController.php` (`PROVIDERS`, props `metaPages`, `metaWebhookUrl`, `updateMetaPages`, `testMetaPages`), `routes/settings.php`, `resources/js/pages/business-settings/Integrations.vue`, `app/Http/Middleware/HandleInertiaRequests.php:42`, `routes/web.php:39`, `app/Support/MobileData.php:25`, `app/Services/Inbox/Channels/ChannelRegistry.php`
- Test: `tests/Feature/Inbox/MetaSettingsTest.php`, update `InboxPageTest.php` only by adding cases

**Interfaces:**
- Consumes: `MetaGraph::page()`, `subscribe()`.
- Produces: the inbox shows when the user has `inbox.use` and `ChannelRegistry::connected()` is non-empty; `ChannelRegistry::connected()` now also returns `messenger` (and `instagram` when `instagram_account_id` is set) when `meta_pages` is enabled.

- [ ] **Step 1: Write failing tests**: `test_secrets_are_stored_masked_and_kept_when_untouched`, `test_settings_need_settings_manage`, `test_connection_test_subscribes_and_shows_page_name`, `test_connection_test_shows_metas_error`, `test_inbox_page_shows_when_only_meta_is_connected`, `test_inbox_hidden_when_nothing_connected`.
- [ ] **Step 2: Run** — expect FAIL.
- [ ] **Step 3: Implement** following the WhatsApp card pattern exactly (`maskedCredentials`, `save`), a "Facebook & Instagram" card with the webhook URL `url('/api/webhooks/meta')` and a Test connection button.
- [ ] **Step 4: Run** `php artisan test tests/Feature/Inbox` — PASS. Run `npx vue-tsc --noEmit` and confirm no new inbox/integration errors.
- [ ] **Step 5: Commit** `feat(inbox): connect a Facebook Page and Instagram from Integrations`.

### Task A6: Channel badge, filter, and manual customer link (web and mobile)

**Files:**
- Modify: `app/Http/Controllers/InboxController.php` (`index` accepts `channel`; `customer()` accepts `phone`), `resources/js/pages/inbox/Index.vue`, `mobile/src/screens/InboxModule.tsx`, `mobile/src/types.ts`
- Test: add to `tests/Feature/Inbox/InboxChannelTest.php`

**Interfaces:**
- Produces: `GET conversations?channel=messenger|instagram|whatsapp`; `POST conversations/{c}/customer` with `{name, phone}` — for a chat with empty `phone` both are required and the phone is validated (digits, 10–15); matches an existing customer by `Customer::matchingPhone`, else creates one.

- [ ] **Step 1: Write failing tests**: `test_list_filters_by_channel`; `test_customer_for_messenger_chat_requires_phone`; `test_customer_for_messenger_chat_reuses_existing_phone_match`; `test_invalid_phone_is_422`.
- [ ] **Step 2: Run** — expect FAIL.
- [ ] **Step 3: Implement** controller changes; UI: channel icon on chat rows and thread header, a channel chip filter, template picker hidden when `supports_templates` is false, "Link customer" asks for phone when the chat has none.
- [ ] **Step 4: Run** `php artisan test tests/Feature/Inbox`, `npx vue-tsc --noEmit`, and `cd mobile && npx tsc --noEmit` — no new inbox errors.
- [ ] **Step 5: Commit** `feat(inbox): channel badges, channel filter, link customer by phone`.

---

## Part B: Delivery form, draft orders, follow-up, consent

### Task B1: Schema and models

**Files:**
- Create: `database/migrations/2026_12_20_000002_inbox_followup_consent_delivery.php`
- Modify: `app/Models/InboxConversation.php`, `app/Models/OrderNote.php`
- Create: `app/Models/DeliveryRequest.php`
- Test: `tests/Feature/Inbox/InboxSchemaTest.php`

**Interfaces:**
- Produces: `inbox_conversations`: `followup_at` (date, nullable, indexed), `marketing_opt_in_at` (timestamp, nullable), `marketing_opt_in_source` (string 40, nullable). `order_notes`: `thana` (string, nullable), `district` (string, nullable), `conversation_id` (nullable FK to `inbox_conversations`, null on delete), `is_draft` (boolean, default false); `product_list` becomes nullable-with-default `''`. `delivery_requests`: `id`, `conversation_id` FK (cascade), `token_hash` (string 64, unique), `expires_at`, `used_at` (nullable), `created_by` (nullable FK users), timestamps. `DeliveryRequest` model with casts and a `conversation()` relation.

- [ ] **Step 1: Write failing test**: `test_new_columns_exist_and_old_order_notes_are_not_drafts` (create an old-style order note, assert `is_draft` false).
- [ ] **Step 2: Run** — expect FAIL. **Step 3: Implement** the migration (reversible `down()`), models, fillables/casts. **Step 4: Run** `php artisan test tests/Feature/Inbox tests/Feature` for order-note tests — PASS. **Step 5: Commit** (go-ahead only).

### Task B2: Delivery request service, public form, send-form endpoint

**Files:**
- Create: `app/Services/Inbox/DeliveryRequestService.php`, `app/Http/Controllers/PublicDeliveryController.php`, `resources/js/pages/delivery/Form.vue`
- Modify: `routes/web.php` (public `GET/POST /d/{token}`, `throttle:10,1`, outside auth), `routes/inbox.php` (`POST conversations/{conversation}/delivery-form`), `app/Http/Controllers/InboxController.php`
- Test: `tests/Feature/Inbox/DeliveryFormTest.php`

**Interfaces:**
- Consumes: `ChannelRegistry`, `Customer::matchingPhone`, `OrderNote`, `SendInboxPush`.
- Produces:
  - `DeliveryRequestService::issue(InboxConversation $c, User $by): string` returns the full public URL (token shown once; only its sha256 is stored; expires in 72 hours).
  - `DeliveryRequestService::submit(string $token, array $data): OrderNote` — in one transaction: finds the unexpired, unused request by token hash, finds or creates the customer by phone, creates the draft (`is_draft` true, `conversation_id`, `thana`, `district`, `paid`/`due`/`total` 0, `product_list` `''`), links the conversation to the customer if it has none, sets the marketing opt-in (`source` `delivery_form`) only if ticked, marks the request used, inserts an inbound note message "Delivery details received — draft order #N" and dispatches `SendInboxPush`. Throws `DeliveryRequestException` (invalid, expired, used).
  - `POST conversations/{c}/delivery-form` sends the link as a normal reply through the channel and returns the message.

- [ ] **Step 1: Write failing tests**: `test_staff_sends_link_as_a_normal_reply`; `test_send_refused_outside_window_and_nothing_goes_to_meta` (Review Focus 5); `test_valid_submission_creates_one_draft_customer_and_note_message`; `test_second_use_of_the_same_link_is_rejected` and `test_expired_link_is_rejected` and `test_tampered_token_is_404` (Review Focus 4); `test_name_phone_address_thana_district_are_required`; `test_phone_must_be_valid_and_reuses_an_existing_customer`; `test_opt_in_only_when_ticked`; `test_form_is_throttled`; `test_public_page_shows_no_customer_data`.
- [ ] **Step 2: Run** — expect FAIL. **Step 3: Implement** (`hash_equals` on hashes, constant error text for invalid/expired/used on the public page, honeypot field `website` that must stay empty). **Step 4: Run** `php artisan test tests/Feature/Inbox` — PASS. **Step 5: Commit** (go-ahead only).

### Task B3: Draft label and thana/district in Order Notes

**Files:**
- Modify: `app/Http/Controllers/OrderNoteController.php` (validation allows empty `product_list` for drafts, saves `thana`, `district`; clears `is_draft` when staff save a non-empty `product_list`), `app/Http/Controllers/API/Mobile/OrderNoteApiController.php` (accept and return the new fields only), `resources/js/pages/order-notes/{Index,Show,Edit}.vue`
- Test: `tests/Feature/Preorder`-style new file `tests/Feature/OrderNotes/DraftOrderNoteTest.php`

**Interfaces:**
- Consumes: `OrderNote` columns from B1.
- Produces: Order Notes list shows a "Draft" badge and a link to the chat; thana and district are editable; converting a note to an invoice still works through the existing `convert` action.

- [ ] **Step 1: Write failing tests**: `test_draft_is_listed_with_draft_flag`; `test_saving_products_clears_draft`; `test_thana_and_district_are_saved_and_shown`; `test_existing_order_note_flow_is_unchanged` (create/convert a classic note).
- [ ] **Step 2: Run** — expect FAIL. **Step 3: Implement.** **Step 4: Run** `php artisan test` for order-note tests and `npx vue-tsc --noEmit` — PASS. **Step 5: Commit** (go-ahead only).

### Task B4: Follow-up date, due filter, reminder command

**Files:**
- Modify: `app/Http/Controllers/InboxController.php` (`lead()` accepts `followup_at`; `index()` accepts `followup=due`), `resources/js/pages/inbox/Index.vue`, `mobile/src/screens/InboxModule.tsx`
- Create: `app/Console/Commands/InboxFollowupReminders.php` (`inbox:followup-reminders`), scheduled daily in `routes/console.php`
- Test: `tests/Feature/Inbox/InboxFollowupTest.php`

**Interfaces:**
- Produces: JSON conversation gains `followup_at` (Y-m-d or null); the command sends one Expo push per inbox-capable device listing how many follow-ups are due today, never sends anything to a customer.

- [ ] **Step 1: Write failing tests**: `test_followup_date_is_saved_and_cleared`; `test_due_filter_returns_today_and_overdue_only`; `test_reminder_command_pushes_staff_and_never_calls_a_channel` (`Http::fake` asserts only `exp.host`); `test_no_due_followups_sends_nothing`.
- [ ] **Step 2: Run** — expect FAIL. **Step 3: Implement** (reuse `PushToken` and the batching pattern of `SendInboxPush`; builder confirms the scheduler runs in the Docker setup and reports if it does not). **Step 4: Run** tests, `vue-tsc`, mobile `tsc` — PASS. **Step 5: Commit** (go-ahead only).

### Task B5: Consent record (no sending)

**Files:**
- Modify: `app/Http/Controllers/InboxController.php` (`marketing()` action), `routes/inbox.php` (`PUT conversations/{c}/marketing`), `resources/js/pages/inbox/Index.vue`, `mobile/src/screens/InboxModule.tsx`
- Test: `tests/Feature/Inbox/InboxMarketingConsentTest.php`

**Interfaces:**
- Produces: `PUT conversations/{c}/marketing` with `{opt_in: bool}` sets or clears `marketing_opt_in_at` and sets `marketing_opt_in_source` to `staff`; the JSON conversation gains `marketing_opt_in` (bool). No code path sends marketing.

- [ ] **Step 1: Write failing tests**: `test_staff_can_record_and_clear_consent`; `test_consent_needs_inbox_use`; `test_no_endpoint_sends_marketing` (assert that route list has no send-marketing route).
- [ ] **Step 2: Run** — expect FAIL. **Step 3: Implement.** **Step 4: Run** tests and type checks — PASS. **Step 5: Commit** (go-ahead only).

### Task Z: Regression and handoff

- [ ] Run `php artisan test` (whole suite) and report the exact pass/fail counts; failures unrelated to this work are listed, not fixed.
- [ ] Run `graphify update .`.
- [ ] Write the owner a short list of what was **not** tested against real Meta: Page token send/receive, App Review, webhook delivery through the Cloudflare tunnel, and the delivery link on TikTok (not built). Production migration, deploy and Meta submission stay owner decisions.
