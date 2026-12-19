# Central inbox, phase 2: Facebook Messenger and Instagram

Status: approved by the owner on 2026-12-19 (chat). Nothing here is built yet. Approval covers the design only: production deploys, database migrations on production and Meta submissions still need separate owner approval.

## Intent

Customers reach the shop mostly on Messenger and Instagram, then TikTok, then WhatsApp (owner, 2026-12-19). The inbox from phase 1 (`2026-12-19-whatsapp-inbox-design.md`) is WhatsApp-only. This phase puts Messenger and Instagram DMs in the same inbox so staff read and reply in one place, link the chat to a customer, and mark leads.

The page to connect is **Kawaii Cart**. The owner is an admin of that Facebook Page from a personal account; the Page is not inside the owner's own business portfolio ("Md Abdur Rahim", which holds only the Vamiro Page and @vamiroo0). Owner update (2026-12-19): **Kawaii Cart has no Instagram account yet, and the owner's Meta business is not verified.** The owner's goal is simply one place to manage everything. So Kawaii Cart starts with **Messenger only**; Instagram is added when an account is linked to it. The code does not depend on verification: the connector works with any Page the owner can generate a Page token for.

**Test path (call):** build and test against the owner's own **Vamiro** Page and **@vamiroo0** (both inside the owner's portfolio, so app roles and Development mode work without App Review), then point the same card at Kawaii Cart when Meta allows it.

## Goals

- Receive Messenger DMs (and Instagram DMs once an Instagram account is linked) (text, image, audio, video, file) from the connected Page, Kawaii Cart first and show them on web and mobile next to WhatsApp chats.
- Reply with text, image or file. Show sent / read / failed.
- Same lead status, note, unread count, push, filters and permission (`inbox.use`) as phase 1.
- Link a chat to an existing customer or create one.
- Connect the Page from Business Settings > Integrations, secrets encrypted and masked like the WhatsApp card.
- Introduce a small channel layer so TikTok (next phase) is one more driver, not a rewrite.

## Not in this phase

WhatsApp changes of any kind (QR / personal number is dropped for now), TikTok, more than one Page, Facebook post comments, Instagram comments, mentions and story replies, auto-replies, bots, bulk messages, staff assignment, submitting Meta App Review for the owner (the owner does the Meta side).

Anti-goals: a lost or duplicated message; a reply that looks sent but was not; any change in how WhatsApp behaves today.

## Constraints

- Official Meta Graph API only.
- Meta docs (read 2026-12-19, not tested by us): replies are allowed for 24 hours after the customer's last message; the Human Agent tag extends this to 7 days but is a separate permission needing App Review. Needed permissions include `pages_messaging`, `pages_show_list`, `pages_manage_metadata`, `pages_read_engagement`, `business_management`, `instagram_basic`, `instagram_manage_messages`.
- Business verification is not yet done. Whether Advanced Access (needed for real customer messages) requires it for this app is **unverified**; Meta's App Review page for the new app will say. Building and testing do not need it.
- In Development mode an app is expected to receive messages only from people with a role on the app, so real customers need Advanced Access through App Review. **Unverified for this case:** Kawaii Cart belongs to someone else, which Meta may treat as an app serving another business (stricter review, possibly business verification). The owner must confirm with the Page owner and Meta before relying on live customer messages.
- The existing Vamiro app could not add the WhatsApp use case (it already has Facebook Login); a Messenger use case may hit the same limit, so plan for a **new Meta app** and check on the Meta page, not by assumption.
- Customers are identified by a Page-scoped ID, not a phone number: no automatic customer match by phone.
- The app runs in Docker on the shop PC behind a Cloudflare tunnel. Same trade-off as phase 1: when the PC is off, messages can be missed.
- Working WhatsApp behaviour, data, routes and tests must keep passing unchanged.

## Approaches

| Approach | Trade-off |
|---|---|
| **A. Small channel layer, WhatsApp wrapped without behaviour change, one Meta driver for Messenger and Instagram (chosen by owner direction, "one interface for all messages")** | Some refactor of `InboxController` first, but TikTok and any later channel are one driver. Risk: regression in WhatsApp, covered by keeping its tests green. |
| B. Separate controller and service per channel | Faster to start; the inbox logic (send, retry, window, status) is duplicated per channel. |
| C. Paid or self-hosted inbox (Chatwoot, respond.io) | Rejected in phase 1; same reasons. |

## Design

My calls are marked (call).

**Channel layer.** A `Channel` contract with: send text, send media, parse and verify a webhook, reply window length, capabilities (templates yes/no). A registry maps `inbox_conversations.channel` (`whatsapp`, `messenger`, `instagram`) to a driver. The WhatsApp driver is a thin adapter over the existing `WhatsAppCloud` and `InboundWhatsApp`; no behaviour change. `InboxController` calls the driver instead of `WhatsAppCloud` directly. The reply window comes from the driver (24 h for all three today). Templates endpoints stay WhatsApp-only and the UI hides them for other channels.

**Connect (call).** A "Facebook & Instagram" card on Integrations, stored encrypted in `integrations` under `meta_pages`: Page ID, Page access token, Instagram account ID (optional), app secret, verify token. The owner pastes a long-lived Page access token (same pattern as the WhatsApp card, no login flow to build). "Test connection" reads the Page name and subscribes the app to the Page's `messages` fields. Secrets masked, kept when untouched.

**Receive.** One public endpoint `GET/POST /api/webhooks/meta`. `GET` answers Meta's verification with the verify token. `POST` checks `X-Hub-Signature-256` with the app secret (reject if missing or wrong), then routes `object: page` to Messenger and `object: instagram` to Instagram. Events for a Page ID other than the configured one are ignored. Message ID is unique so retries do not duplicate. Attachment URLs expire, so a queued job downloads them into private storage like `DownloadInboxMedia`. Read receipts update the sent message and never move a status backwards.

**Send.** Text and media through the Graph send API with the Page token. Same `sending` row first, then Meta, then `sent` or `failed` with Meta's reason and a Retry button, as in phase 1. Outside the window the text box is replaced by a plain message that the 24 hours have passed (no templates). (call) The Human Agent tag is **not** used in this phase; it can be added once Meta grants it.

**Identity (call).** `external_id` holds the Page-scoped ID. The customer name is fetched once from the Graph profile when the chat is created, failing quietly to "Facebook user" / "Instagram user". `phone` stays empty. Linking to a customer is manual (search and link, or create with a typed phone); no phone auto-match for these channels. Whether `customers` needs a phone is for the builder to check against the model.

**Data (call).** No new tables. `inbox_conversations` already has `channel` with a unique (channel, external_id). Add only what is missing after the builder checks the schema (for example making `phone` nullable and a `channel` index). One Page only; no `page_id` column until a second Page exists.

**Screens.** Web and mobile: a channel icon on each chat row and in the thread header, a channel filter next to the unread and lead filters. The Inbox menu shows when any channel is connected (today it checks only `whatsapp_cloud`).

**Access.** Same `inbox.use`; connecting stays under `settings.manage`; media served only to signed-in users with `inbox.use`.

**Tests.** Signature rejection, duplicate webhook, 24-hour rule, failed send and retry, wrong Page ignored, Instagram vs Messenger routing, status never backwards, permission check, and the full existing WhatsApp inbox test suite unchanged.

## Left to the builder

Exact schema changes, Graph API version, polling interval, file size limits (follow Meta's), UI layouts (follow phase 1).

## Owner's side

- Confirm Kawaii Cart is a Facebook Page the owner can manage with a Page access token. Create an Instagram professional account for it and link it, when the owner wants Instagram there.
- Decide whether to start business verification (likely needed before live customer messages; unverified).
- Confirm with the Page owner that connecting an app is allowed, and whether business verification is needed.
- Create the Meta app (Messenger and Instagram use cases) and request Advanced Access for `pages_messaging` and `instagram_manage_messages` through App Review.
- Provide the Page access token, app secret and a verify token; a public URL for the webhook.

## Next phase

TikTok, after the owner's TikTok Business account is checked against TikTok's "Access to Business Messaging API" page (region and approval unverified for Bangladesh).

## Additions requested by the owner (2026-12-19)

Owner's reason: staff reply by hand, but switching between platforms is the problem. One place should also hold leads, follow-ups and later more features. Everything below is **channel-independent** (Messenger now, TikTok when its access is confirmed, Instagram when an account is linked) except where stated.

### 1. Policy guardrails (built into the code, not left to staff)

- No send outside the channel's reply window unless the channel has an approved way (see marketing below). The server refuses; the UI explains.
- No bulk or automatic sending of replies. Only a staff member's action sends, one chat at a time. No bots.
- No Meta message tag is used for anything but its stated purpose; none are used in this phase.
- Rate and error handling: back off on Meta rate-limit errors, never retry a rejected message in a loop, surface Meta's reason to staff.
- Consent is recorded per chat (who opted in, when, how) and every marketing send checks it.
- Follow-up reminders are **internal** (a date and a note on the lead, a push to staff on the day), not automatic messages.

### 2. Marketing messages

What the research says (third-party blogs plus one Meta FAQ, **not verified against Meta's own policy**; dates and limits conflict between sources):
- Messenger: marketing to people outside the 24-hour window goes through Meta's **Marketing Messages API**, only to people who **opted in**, with an opt-out link on every message, a frequency limit, a per-message charge to the shop, and region limits. It replaced Recurring Notifications. Business verification may be needed.
- Instagram and TikTok: marketing messages appear **not available** (TikTok also does not allow business-first messages).

Design (call): this phase builds only what is safe without Meta's approval: an opt-in record per chat and a "can receive marketing" flag staff set only when the customer agreed (a button the customer pressed, or an opt-in tick on the delivery form below). The actual marketing send is a **later, separate step** that the owner turns on only after confirming access to the Marketing Messages API for the Page. Until then the inbox never sends marketing.

### 3. Delivery-details form (channel-independent)

Staff taps "Send delivery form" in a chat. That sends a one-time link in the chat, as a normal reply inside the window. The customer opens a public page and enters **name, phone, address, thana, district** (and an optional marketing opt-in tick).

- Phone is added by my call: the courier needs it and Messenger/Instagram chats have none. The owner listed only name, address, thana, district; please confirm.
- Public page safety: random unguessable token, expires (call: 72 hours), single use, rate limited, no login, shows no other customer data, validates every field, honeypot against bots, nothing from it is trusted on the server beyond those five fields.
- Works the same on every channel because it is just a link. Whether TikTok delivers links in business DMs is **unverified**.

### 4. Draft orders

A submitted form creates a **draft order**, never a confirmed one, linked to the chat and the customer. It shows in the chat and in the shop's order list as "Draft". Staff open it, add products, set prices, take payment details, and confirm. Nothing is created in stock or finance until staff confirm.

Findings: the app has `order_notes` (customer, name, phone, address, `product_list` free text, paid, due, total, link to an invoice), which is the closest existing draft-like record. `customer_id` and `phone` are required there, and I found no thana or district stored anywhere. Option 1 (call, recommended): reuse Order Notes as the draft and add thana, district and a chat link. Option 2: a new draft table. Option 1 changes the least. A customer is created or matched by phone when the form is submitted.

### 5. Leads and follow-up

Existing lead status and note stay. Added: a follow-up date on the lead, a "due today" filter and a staff push reminder. No outbound message is sent by it.

### Added to "Not in this phase"

Sending marketing, bulk or automatic follow-up, and any use of Meta message tags.


### Owner decisions (2026-12-19)

- Delivery form fields are **name, phone and address, all required**, plus thana and district (as originally listed) and the optional marketing opt-in tick.
- Draft orders reuse `order_notes`, with thana, district and a chat link added.
