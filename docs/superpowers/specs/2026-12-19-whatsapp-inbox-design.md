# Central inbox, phase 1: WhatsApp

Status: draft, waiting for approval.

## Intent

One inbox inside ScoopySheet (web and mobile) for the shop's own social channels: read messages, reply, and turn chats into leads and customers. Single business only. Each channel works on its own once connected; an unconnected channel shows nothing.

Later phases, each with its own design: Messenger, Instagram, TikTok (availability for Bangladesh unconfirmed).

## Goals

- Connect the shop's WhatsApp number from Business Settings > Integrations.
- Receive customer messages (text, image, audio, video, document) and see them on web and mobile.
- Reply with text, image or document. Show sent / delivered / read / failed.
- Mark a chat as a lead (New, Interested, Won, Lost) with a note.
- Link a chat to a customer by phone, or create the customer in one tap.
- Push notification on mobile for a new message.

## Not in this phase

Bulk or broadcast messages, auto-replies, chatbot or AI replies, chat assignment between staff, creating a sale from inside the chat, other businesses or subscriptions, a plug-in layer for channels (add it when the second channel arrives).

Anti-goals: a lost or duplicated message; a reply that looks sent but was not.

## Constraints

- Official WhatsApp Cloud API only. No unofficial libraries: they get numbers banned.
- Free-form replies are allowed for 24 hours after the customer's last message. After that only a Meta-approved template can be sent.
- Template messages are billed by Meta per message.
- The app runs in Docker on the shop PC behind a Cloudflare tunnel. When the PC is off, nothing arrives; Meta retries for a limited time, then messages can be missed by the inbox.
- The inbox uses a new number, decided by the owner. The current number stays in the WhatsApp Business app, so no partner onboarding ("coexistence") or chat history migration is needed. The new number must not be registered on any WhatsApp app when it is added to the API, and must be able to receive an SMS or call for verification.

## Approaches

| Approach | Trade-off |
|---|---|
| **A. Build into ScoopySheet, call Meta directly (chosen)** | One app, customers and sales already there, no software fee. Most work, and we own the Meta setup. |
| B. Self-hosted Chatwoot | Ready inbox and mobile app, but a second app; only leads flow back. |
| C. Paid service (e.g. respond.io) | Least work, monthly fee, messages on their servers. |

The owner picked A, starting with WhatsApp.

## Design

**Connect.** A "WhatsApp Cloud API" card on the Integrations page, stored encrypted in `integrations` under `whatsapp_cloud`: access token, phone number ID, business account ID, app secret, verify token. Secrets are masked like the courier ones. A "Test connection" button. The owner types the secrets in. The existing WhatsApp settings (wa.me share links) stay as they are.

**Receive.** `GET /api/webhooks/whatsapp` answers Meta's verification. `POST` checks the `X-Hub-Signature-256` signature (reject if missing or wrong), saves the message and returns 200. Meta's message ID is unique, so retries do not duplicate. Media is downloaded by a job on the existing queue into private storage (Meta's links expire quickly). Status events update the sent message.

**Send.** Text and files go through the Graph API. A failed send stays in the chat marked Failed with Meta's reason and a Retry button. Outside the 24-hour window the text box is replaced by a list of approved templates fetched from Meta.

**Data.**
- `inbox_conversations`: channel, external contact ID, name, phone, customer_id, lead_status (empty = not a lead), lead_note, last_message_at, last_inbound_at, unread_count. Unique on channel + contact.
- `inbox_messages`: conversation_id, external ID (unique), direction, type, body, media path, status, error, sent_by (user), timestamps.

**Screens.** Web: an Inbox page with the chat list on the left, the thread on the right, a lead and customer panel, and filters for unread and lead status. Mobile: an Inbox tab with list and thread screens. Menu entries appear only when a channel is connected.

**Freshness.** The open thread and list refresh every few seconds by polling. No websocket server.

**Push.** The mobile app registers its Expo push token; a new inbound message sends a notification. Needs Firebase setup for Android builds. No browser notifications, only an unread badge on web.

**Access.** New permission `inbox.use`, assignable per role. Connecting the number stays under `settings.manage`. Media is served only to signed-in users with `inbox.use`.

**Tests.** Signature rejection, duplicate webhook, 24-hour rule, failed send, customer match by phone, permission check.

## Left to the builder

Exact layouts (follow existing pages), polling interval, file size limits (follow Meta's), pagination.

## Owner's side

A Meta Business account, a Meta developer app with WhatsApp added, a permanent system-user token, a payment method for templates, and a new SIM number for the API.
