# Messenger module: design

**Status:** the module skeleton exists in `../../Modules/Messenger`; the feature is planned, not built. **Scope:** Messenger only. For the whole system, including WhatsApp and phone orders,
see [ARCHITECTURE.md](../ARCHITECTURE.md). Where the two differ on Messenger, this file is newer
(see [Changes from ARCHITECTURE.md](#12-changes-from-architecturemd)).

## 1. Goal

When the Page sends a customer **`আপনার অর্ডারটা কনফার্ম করা হলো`** ("your order is confirmed"):

1. Find the Meta ad that brought the customer in.
2. Save the order.
3. Send one `Purchase` event to the Meta Conversions API.

Not included: sending messages, a chat inbox, order amounts, and importing past chats.

## 2. Overview

```mermaid
flowchart LR
    Ad[Click-to-Messenger ad] --> Chat[Messenger chat<br/>customer and Page]
    Chat -->|webhook| WH[MessengerWebhookController]
    WH -->|queue, then 200| Job[[ProcessMessengerEvent]]
    Job -->|ad referral| DB[(MySQL)]
    Job -->|confirm phrase found| DB
    Job --> Send[[SendPurchaseEvent]]
    Send <-->|ad name, customer name| Graph[Graph API]
    Send -->|Purchase| CAPI[Conversions API]
    Send -->|status| DB
```

The ad and the confirmation arrive at different times, often days apart. The ad referral only comes when a chat starts or
restarts from an ad, so we save it on arrival and look it up when the order is confirmed.

## 3. Flow

```mermaid
sequenceDiagram
    autonumber
    actor C as Customer
    participant M as Meta
    participant A as api-pixel
    participant Q as Queue worker
    participant DB as MySQL

    Note over C,DB: A. Customer arrives from an ad
    C->>M: Clicks the ad and sends a message
    M->>A: POST webhook with referral (ad_id)
    A->>A: Check signature
    A->>Q: Queue the entry
    A-->>M: 200
    Q->>DB: Save contact and referral

    Note over C,DB: B. Page confirms the order
    M->>A: POST webhook with message echo
    A->>Q: Queue the entry
    A-->>M: 200
    Q->>Q: Match the confirm phrase
    Q->>DB: Find the latest referral in the window
    Q->>DB: Save order_confirmation (pending)

    Note over C,DB: C. Send the event
    Q->>M: Look up ad name and customer name (optional)
    Q->>M: POST Purchase to the dataset
    M-->>Q: events_received, fbtrace_id
    Q->>DB: Mark as sent
```

## 4. Webhook

### Verification: `GET /api/messenger/webhook`

If `hub.mode` is `subscribe` and `hub.verify_token` matches `MESSENGER_WEBHOOK_VERIFY_TOKEN`, return `hub.challenge` as plain
text. Otherwise return `403`. PHP changes the dots to underscores, so read `hub_mode`, `hub_verify_token` and `hub_challenge`.

### Receiving: `POST /api/messenger/webhook`

| Step | Rule |
|---|---|
| 1. Signature | HMAC-SHA256 of the **raw request body** with the App Secret. Compare with `X-Hub-Signature-256` (after `sha256=`) using `hash_equals`. Mismatch: `403` |
| 2. Object | `object` must be `page`. Otherwise: `404` |
| 3. Queue | One `ProcessMessengerEvent` job per item in `entry[]` |
| 4. Reply | `200` once the jobs are stored. Meta expects it within 5 seconds. If queueing fails, return `500` so Meta retries |

Never re-encode the JSON before checking the signature: Bangla text may be escaped differently, which changes the hash.

Meta unsubscribes the app from the Page if deliveries keep failing for an hour. After that, the Page must be subscribed again.

### Page fields to subscribe

| Field | Why |
|---|---|
| `messages` | First message from an ad, with `message.referral` |
| `message_echoes` | Messages sent by the Page, where the confirmation is |
| `messaging_referrals` | Customer returns to an existing chat from an ad. Also required to get `message.referral` |
| `messaging_postbacks` | Customer starts by tapping a button such as Get Started |

## 5. Reading an event

Each entry has a `messaging[]` list, and one request can hold many events. Handle each event separately.

### Who is the customer?

| Event | Page ID | Customer (PSID) |
|---|---|---|
| Normal message, referral, postback | `recipient.id` | `sender.id` |
| Echo (`message.is_echo = true`) | `sender.id` | `recipient.id` |

Find the Page by Page ID. If it isn't connected, ignore the event.

### Ad referral

Check these paths in order and use the first one found:

1. `message.referral`
2. `referral`
3. `postback.referral`

Save it only when `source` is `ADS` and `ad_id` is present. Meta's docs don't list `ad_id` for `postback.referral`, so a
postback without one is logged (without message text) and skipped.

```json
{
  "sender": { "id": "PSID" },
  "recipient": { "id": "PAGE_ID" },
  "timestamp": 1765620000000,
  "message": {
    "mid": "m_first",
    "text": "দাম কত?",
    "referral": {
      "source": "ADS",
      "type": "OPEN_THREAD",
      "ad_id": "120211234567890123",
      "ads_context_data": { "ad_title": "Winter Sale" }
    }
  }
}
```

### Order confirmation

```json
{
  "sender": { "id": "PAGE_ID" },
  "recipient": { "id": "PSID" },
  "timestamp": 1765620900000,
  "message": {
    "mid": "m_AbC123",
    "is_echo": true,
    "text": "আপনার অর্ডারটা কনফার্ম করা হলো"
  }
}
```

An echo counts as a confirmation when its text **contains** `MESSENGER_ORDER_CONFIRM_PHRASE`. Before comparing, clean both texts the
same way: Unicode NFC, collapse spaces, trim. Only echoes are checked, so a customer typing the phrase does nothing.

`timestamp` looks like milliseconds in Meta's message examples, but the docs don't state the unit and one example uses
seconds. Treat values above `100000000000` as milliseconds and the rest as seconds.

## 6. Which ad gets the order

Use the customer's latest referral that is:

- on or before the confirmation time, and
- no older than `MESSENGER_ATTRIBUTION_WINDOW_DAYS` (28).

If there is none, the order is **organic**: `ad_id` is `null`, and the event is still sent.

This is our own record of the ad. Meta does its own matching from the Page ID and PSID, so Ads Manager can show a different result.

## 7. The Purchase event

`POST https://graph.facebook.com/{MESSENGER_GRAPH_VERSION}/{dataset_id}/events`, using the pixel's `capi_access_token`.

```json
{
  "data": [
    {
      "event_name": "Purchase",
      "event_time": 1765620900,
      "event_id": "m_AbC123",
      "action_source": "business_messaging",
      "messaging_channel": "messenger",
      "user_data": {
        "page_id": "PAGE_ID",
        "page_scoped_user_id": "PSID"
      },
      "custom_data": {
        "currency": "BDT",
        "value": 0,
        "ad_id": "120211234567890123",
        "ad_name": "Winter Sale - Carousel",
        "adset_name": "Dhaka 18-35",
        "campaign_name": "Dec Sales",
        "attribution": "paid"
      }
    }
  ]
}
```

- `event_time` is in **seconds**, taken from the echo timestamp.
- `event_id` is the echo's `mid`, and stays the same on every retry.
- `value` comes from `MESSENGER_EVENT_DEFAULT_VALUE`. While it is `0`, Ads Manager can't show real revenue or ROAS.
- For organic orders, leave out the ad fields and set `attribution` to `organic`.
- Add a top-level `test_event_code` only when `MESSENGER_CAPI_TEST_EVENT_CODE` is set.

**Dataset rule:** a Page can be linked to only one dataset. The connected pixel's `pixel_id` must be that dataset.

### Status and retries

```mermaid
stateDiagram-v2
    [*] --> pending: order saved
    pending --> sent: Meta accepted it
    pending --> skipped: no usable pixel
    pending --> failed: rejected or out of tries
    sent --> [*]
    skipped --> [*]
    failed --> [*]
```

| Result | Action |
|---|---|
| Success | `sent`, save `fbtrace_id` |
| Timeout, `429`, `5xx`, Meta rate limit | Retry up to 5 times: 1 min, 5 min, 30 min, 2 h, 6 h |
| Other `4xx` (bad token, missing permission, bad data) | `failed`, save the error |
| No pixel, inactive pixel, not `facebook`, or no token | `skipped`, save the reason |
| Order older than 7 days | `failed`, because Meta rejects it |

A scheduled command re-queues orders that have been `pending` for more than 12 hours, in case a worker stopped mid-job.

The ad name and customer name are extras. If either lookup fails, send the event without it.

## 8. Data model

Table names match ARCHITECTURE.md, so WhatsApp can be added later without changing them. The migrations live in
`../../Modules/Messenger/Database/Migrations`, except the `pixels` change, which goes in `../../database/migrations` because the
pixel belongs to the main app.

```mermaid
erDiagram
    users ||--o{ pixels : owns
    users ||--o{ facebook_pages : connects
    pixels |o--o{ facebook_pages : "receives events from"
    facebook_pages ||--o{ chat_contacts : "talks to"
    chat_contacts ||--o{ chat_referrals : "came from"
    chat_contacts ||--o{ order_confirmations : ordered
    chat_referrals |o--o{ order_confirmations : credited
```

| Table | Columns | Unique |
|---|---|---|
| `pixels` (existing) | add `capi_access_token` (text, encrypted, nullable) | |
| `facebook_pages` | `user_id`, `pixel_id` (FK, nullable, null on delete), `page_id`, `name`, `access_token` (text, encrypted) | `page_id` |
| `chat_contacts` | `channel`, `account_type`, `account_id`, `external_id` (PSID), `name`, `first_name`, `last_name`, `fetched_at` | `account_type` + `account_id` + `external_id` |
| `chat_referrals` | `chat_contact_id`, `ad_id`, `ad_title`, `source`, `ref`, `received_at` | `chat_contact_id` + `ad_id` + `received_at` |
| `meta_ads` | `ad_id`, `name`, `adset_name`, `campaign_name`, `fetched_at` | `ad_id` |
| `order_confirmations` | `chat_contact_id`, `chat_referral_id` (nullable), `channel`, `message_id`, `message_text`, `ad_id` (nullable), `confirmed_at`, `pixel_status`, `pixel_sent_at`, `pixel_fbtrace_id`, `pixel_error` | `channel` + `message_id` |

Store every Meta ID as a **string**. The unique keys make repeated webhooks harmless.

## 9. API

Routes live in `../../Modules/Messenger/Routes/api.php`, which already adds the `/api/messenger` prefix.

| Method | URL | Auth | Purpose |
|---|---|---|---|
| GET | `/api/messenger/webhook` | Verify token | Webhook verification |
| POST | `/api/messenger/webhook` | Meta signature | Receive events |
| GET | `/api/messenger/pages` | Bearer | List my Pages |
| POST | `/api/messenger/pages` | Bearer | Connect a Page |
| PATCH | `/api/messenger/pages/{id}` | Bearer | Change the pixel or token |
| DELETE | `/api/messenger/pages/{id}` | Bearer | Unsubscribe and disconnect |
| POST, PATCH | `/api/pixels`, `/api/pixels/{id}` | Bearer | Existing, will also accept `capi_access_token` |

### Connecting a Page

```json
{ "page_id": "102030405060708", "access_token": "EAAB...", "pixel_id": 1 }
```

Here `pixel_id` is our own `pixels.id`, not Meta's ID. The API then:

1. Checks that the pixel belongs to the user and its platform is `facebook`.
2. Checks the Page token by reading the Page name.
3. Calls `POST /{page_id}/dataset` and checks that the returned ID matches the pixel. Meta creates a dataset if the Page has none.
4. Saves the Page.
5. Subscribes it with `POST /{page_id}/subscribed_apps` and the four fields from section 4. If this fails, the Page isn't kept.

Any failed check returns `422` with a clear reason. Another user's Page or pixel returns `404`, as `PixelController` does now.

## 10. Setup

### `Modules/Messenger/.env`

The module has its own `.env`. Create it from the example: `cp Modules/Messenger/.env.example Modules/Messenger/.env`

```dotenv
MESSENGER_APP_SECRET=
MESSENGER_WEBHOOK_VERIFY_TOKEN=
MESSENGER_GRAPH_VERSION=v27.0
MESSENGER_ADS_ACCESS_TOKEN=
MESSENGER_CAPI_TEST_EVENT_CODE=
MESSENGER_ORDER_CONFIRM_PHRASE="আপনার অর্ডারটা কনফার্ম করা হলো"
MESSENGER_ATTRIBUTION_WINDOW_DAYS=28
MESSENGER_EVENT_NAME=Purchase
MESSENGER_EVENT_CURRENCY=BDT
MESSENGER_EVENT_DEFAULT_VALUE=0
```

- `MessengerServiceProvider` loads this file, and `Config/config.php` turns it into settings such as `config('messenger.app_secret')`.
- If the main `.env` or the server sets the same name, that value wins.
- The file is ignored by Git, so create it on every machine and server.
- After a change, run `php artisan config:clear` (or `config:cache` in production) and restart the queue worker.

The Page ID, Page token, dataset ID and Conversions API token are stored per account in the database, not in `.env`.

### Meta permissions

| Needed for | Permission or feature |
|---|---|
| Webhooks and Page connection | `pages_messaging`, `pages_manage_metadata`, `pages_show_list`, `pages_read_engagement` |
| Purchase events | `page_events`, and Marketing API Access Tier (Full Access) |
| Ad names | `ads_read` |
| Customer names (optional) | Business Asset User Profile Access |

Real customers need **Advanced Access** through App Review. Before that, only people with a role on the Meta app can be used for testing.

### Running it

- The webhook URL must be public HTTPS. Use a tunnel in development.
- A queue worker must always be running: `docker compose exec app php artisan queue:work`
- The scheduler must be running for the re-queue command.

### Security and privacy

- Encrypt tokens in the database, and never return them from the API or write them to logs.
- Save message text only for confirmations. Don't log other messages.
- Queued and failed jobs contain chat text, so prune `failed_jobs` regularly.

## 11. Module structure and build plan

Namespace: `Modules\Messenger`. `../../app/Providers/ModulesServiceProvider.php` loads the module automatically.
Files marked ✓ already exist.

```text
Modules/Messenger/
├── Config/config.php                         ✓ reads the module's .env
├── Console/
│   └── RequeuePendingPurchaseEvents.php      # hourly
├── Database/
│   ├── Factories/                            # one per model
│   └── Migrations/                           # five tables from section 8
├── Enums/
│   └── PixelStatus.php                       # pending, sent, failed, skipped
├── Http/
│   ├── Controllers/
│   │   ├── MessengerWebhookController.php    # verify, receive
│   │   └── FacebookPageController.php        # list, connect, update, disconnect
│   ├── Middleware/VerifyMetaSignature.php
│   ├── Requests/                             # StoreFacebookPageRequest, UpdateFacebookPageRequest
│   └── Resources/FacebookPageResource.php    # never returns the token
├── Jobs/
│   ├── ProcessMessengerEvent.php             # saves referrals and confirmations
│   └── SendPurchaseEvent.php                 # sends the event, retries, saves the status
├── Models/                                   # FacebookPage, ChatContact, ChatReferral, MetaAd, OrderConfirmation
├── Providers/MessengerServiceProvider.php    ✓ add the command and its schedule
├── Routes/api.php                            ✓ add the routes from section 9
├── Services/
│   ├── MessengerEvent.php                    # reads one webhook event
│   ├── ConfirmationDetector.php              # matches the phrase
│   ├── ReferralRecorder.php                  # saves ad referrals
│   ├── AdAttributionService.php              # picks the ad
│   ├── NameLookup.php                        # optional ad and customer names
│   ├── PurchaseEventBuilder.php              # builds the Conversions API event
│   ├── FacebookPageConnector.php             # checks and subscribes a Page
│   └── GraphApiClient.php                    # all calls to graph.facebook.com
└── Tests/Feature/                            ✓ add the tests below
```

### Changes outside the module

| File | Change |
|---|---|
| `../../database/migrations` | Add `capi_access_token` to `pixels` |
| `../../app/Models/Pixel.php` | Fillable, hidden and encrypted `capi_access_token` |
| `app/Http/Requests/*PixelRequest.php` | Accept `capi_access_token` |
| `../../app/Http/Resources/PixelResource.php` | Return `has_capi_access_token` (true or false), never the token |
| `../../config/services.php` | Remove the `messenger` block, which the module replaces |

The module may use `App\Models\User` and `App\Models\Pixel`. The main app must not use classes from the module.
When WhatsApp is built, move the parts both need (contacts, referrals, orders, Graph client) into a shared module.

### Steps

| Step | Build | Done when |
|---|---|---|
| 1 | Migrations, models, pixel token | The token is saved encrypted and never returned |
| 2 | Webhook verification and signature check | Meta verifies the URL, and a bad signature gets `403` |
| 3 | Page connection | A real Page connects and is subscribed |
| 4 | Referrals | A click on an ad creates a `chat_referrals` row |
| 5 | Confirmation and attribution | The phrase creates one order with the right ad |
| 6 | Sending, retries, re-queue command | `Purchase` appears in Events Manager > Test events |

### Tests to write

In `../../Modules/Messenger/Tests/Feature`. Run them with `php artisan test --testsuite=Modules`.

- Signature: valid, invalid, missing, and a body with Bangla text.
- One request with several entries and events.
- Referral from each of the three paths. Non-ad referrals are ignored.
- Phrase inside a longer message, with extra spaces, and typed by the customer (ignored).
- The same echo delivered twice creates one order and one event.
- Attribution: latest ad wins, referral outside the window, referral after the confirmation, and no referral.
- Sending: success, `500` then success, bad token, no pixel, and older than 7 days.
- A failed name lookup doesn't stop the event.

## 12. Changes from ARCHITECTURE.md

| Topic | ARCHITECTURE.md | This design | Why |
|---|---|---|---|
| Settings | Main `.env`, `META_...` | `Modules/Messenger/.env`, `MESSENGER_...` | The module keeps its own settings |
| Location | `../../app` | `../../Modules/Messenger` | Keeps the feature in one place |
| Webhook URL | `/api/webhooks/messenger` | `/api/messenger/webhook` | The module's own prefix |
| Pages URL | `/api/facebook-pages` | `/api/messenger/pages` | The module's own prefix |
| Event name | `MessengerPurchase` | `Purchase` | Meta's listed messaging events include `Purchase`. Custom names aren't documented |
| Permissions | No `page_events` | Added | Meta requires it for messaging events |
| Webhook fields | Three | Added `messaging_postbacks` | Chats started from a button |
| Graph version | `v23.0` | `v27.0` | Used in Meta's current examples |
| Customer name | Sent hashed as `fn`, `ln` | Not sent | Meta's Messenger example uses only Page ID and PSID |
| Name lookups | Before saving the order | In the send job, optional | A failed lookup can't lose an order |
| Retries | 3 | 5 | Survives longer outages |

The module uses its own `MESSENGER_...` settings. The `META_...` ones in the main `.env` stay for WhatsApp and phone orders.

## 13. To confirm

**With a real Page and ad**

1. Do confirmations typed in Page Inbox and Meta Business Suite both arrive as echoes? **The whole design depends on this, so test it first.**
2. Does an ad chat started with Get Started include an `ad_id`?
3. Are live timestamps in milliseconds?

**Business decisions**

1. If staff send the phrase twice for one order, the design counts **two** orders, because each message has its own ID.
   Should repeats within a set time, such as 10 minutes, count as one?
2. Should the order amount be captured, for example from a line like `মোট: 1250` in the confirmation?

## References

- [Conversions API for Business Messaging](https://developers.facebook.com/docs/marketing-api/conversions-api/business-messaging)
- [Messenger webhooks](https://developers.facebook.com/docs/messenger-platform/webhooks)
- [messages](https://developers.facebook.com/docs/messenger-platform/reference/webhook-events/messages),
  [message_echoes](https://developers.facebook.com/docs/messenger-platform/reference/webhook-events/message-echoes),
  [messaging_referrals](https://developers.facebook.com/docs/messenger-platform/reference/webhook-events/messaging_referrals),
  [messaging_postbacks](https://developers.facebook.com/docs/messenger-platform/reference/webhook-events/messaging_postbacks)
- [User Profile API](https://developers.facebook.com/docs/messenger-platform/identity/user-profile)
