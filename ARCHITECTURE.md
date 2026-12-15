# Architecture

`api-pixel` is a Laravel 13 REST API (PHP 8.4, MySQL 8.4, Sanctum token auth, database queue) running in Docker.

This document describes the current structure and the **planned order-attribution feature**: for every order, find out which Meta ad brought the customer in, then send a purchase event to the Meta Conversions API (the pixel).

Orders come from **three sources**:

| | **Messenger** | **WhatsApp** | **Phone call** |
|---|---|---|---|
| How we learn about the order | Automatic: webhook, Page sends the confirm phrase | Automatic: webhook, business sends the confirm phrase | **Manual**: staff fill in a form (`POST /api/phone-orders`) |
| How we know the ad | Automatic: ad referral in the webhook | Automatic: ad referral in the webhook | **Manual**: staff type the campaign ID (and the ad ID if known) |
| Who the customer is | PSID (Page-scoped ID) | `wa_id` + `ctwa_clid` | Phone number and name typed by staff |
| Pixel event | `MessengerPurchase` | `WhatsAppPurchase` | `PhoneCallPurchase` |
| `action_source` | `business_messaging` | `business_messaging` | `phone_call` |
| Details | [Section 2](#2-chat-order-attribution--pixel-events-messenger--whatsapp-planned) | [Section 2](#2-chat-order-attribution--pixel-events-messenger--whatsapp-planned) | [Section 3](#3-phone-call-orders--pixel-events-manual-entry-planned) |

All three end in the **same place**: one order record with `pixel_status = pending`, then the same
`SendPurchaseEvent` job posts it to the Conversions API.

```mermaid
flowchart LR
    M[Messenger webhook] --> Auto[Detect 'order confirmed'<br/>+ find the ad automatically]
    W[WhatsApp webhook] --> Auto
    P[Staff form<br/>phone order + campaign ID] --> Manual[Validate<br/>+ look up campaign / ad name]
    Auto --> Rec[(Order record<br/>pixel_status = pending)]
    Manual --> Rec
    Rec --> Send[[SendPurchaseEvent]]
    Send --> CAPI[Meta Conversions API]
```

---

## 1. Current system

```mermaid
flowchart LR
    Client([API client]) -->|HTTP + JSON| Routes[routes/api.php]
    Routes --> Auth{Protected route?<br/>auth:sanctum}
    Auth -->|bad / missing token| E401[401 Unauthorized]
    Auth -->|public or valid token| Ctrl[Controller<br/>AuthController / PixelController]
    Ctrl --> Req{FormRequest<br/>valid?}
    Req -->|no| E422[422 validation errors]
    Req -->|yes| Model[Eloquent model<br/>User / Pixel]
    Model <--> DB[(MySQL)]
    Model --> Res[API Resource<br/>shapes JSON]
    Res -->|200 / 201| Client
```

| Layer | Location | Notes |
|---|---|---|
| Routes | `routes/api.php` | `/api/auth/*`, `/api/pixels` (Sanctum protected) |
| Controllers | `app/Http/Controllers/Api` | `AuthController`, `PixelController` |
| Validation | `app/Http/Requests` | Form Request classes |
| Output | `app/Http/Resources` | API Resources |
| Models | `app/Models` | `User`, `Pixel` (belongs to user) |
| Auth | Laravel Sanctum | Bearer tokens |
| Queue / cache | `database` driver | Used for background jobs |

---

## 2. Chat order attribution → pixel events: Messenger + WhatsApp (planned)

### Goal

1. Connect a **Facebook Page** (Messenger) and/or a **WhatsApp Business number** (WhatsApp Cloud API) to the API,
   and link each one to one of the user's **Pixels**.
2. Watch every message in their conversations through Meta webhooks.
3. When the business sends **`আপনার অর্ডারটা কনফার্ম করা হলো`** ("your order is confirmed") to a customer,
   find out **which Meta ad** (ad ID + ad name) that customer came from and **who the customer is**.
4. Once the ad data and customer data are collected, **send a pixel event** to the Meta **Conversions API**:
   `MessengerPurchase` for Messenger, `WhatsAppPurchase` for WhatsApp. Nothing is returned to an API client.
   The result is the event in Events Manager / Ads Manager, credited to the right ad.

Both channels share the same pipeline (attribution, enrichment, pixel sending). Only the **webhook parsing**
and the **`user_data` of the pixel event** differ per channel.

### How Meta tells us the ad and the confirmation, per channel

| | **Messenger** | **WhatsApp** |
|---|---|---|
| Ad type | Click-to-Messenger ad | Click-to-WhatsApp ad |
| Webhook object | `page` | `whatsapp_business_account` |
| Webhook fields | `messages`, `message_echoes`, `messaging_referrals` | `messages`, `smb_message_echoes` |
| Customer ID | PSID (`sender.id` / echo `recipient.id`) | `wa_id` (customer phone number) |
| Ad referral | `referral { source: "ADS", ad_id, ads_context_data.ad_title }` on the first message / `messaging_referrals` | `messages[].referral { source_type: "ad", source_id (= ad_id), headline, body, source_url, ctwa_clid }` on the first message |
| Click ID for the pixel | — (PSID + Page ID are enough) | **`ctwa_clid`** (required for WhatsApp CAPI events) |
| Confirmation text | Message **echo** (`is_echo: true`), customer = `recipient.id` | **`smb_message_echoes`** (message sent from the WhatsApp Business **App**, coexistence), customer = `to` |
| Customer name | Graph API `GET /{psid}?fields=name,first_name,last_name` | In the webhook itself: `contacts[].profile.name`, no Graph call needed |
| Ad name | Graph API `GET /{ad_id}?fields=name,adset{name},campaign{name}` (`ads_read`) | same |

Both channels send the referral **only when the conversation starts or restarts from the ad**, not on every message.
So we **store it when it arrives** and look it up later, when the order is confirmed.

> **WhatsApp: where the confirmation comes from.** WhatsApp only sends us the *text* of messages the business sends
> when the number runs in **coexistence** (WhatsApp Business App + Cloud API), via the `smb_message_echoes` field.
> Messages sent through the Cloud API by some other tool reach us only as `statuses` (sent/delivered/read) **without the text**.
> If the business sends confirmations from another tool, that tool must send them through
> `POST /api/whatsapp-accounts/{id}/messages` (our API sends the message *and* runs the detection), see *API endpoints*.

### Big picture

```mermaid
flowchart LR
    subgraph Meta["Meta"]
        AdM[Click-to-Messenger ad] --> ChatM[Messenger conversation<br/>customer ↔ Page]
        AdW[Click-to-WhatsApp ad] --> ChatW[WhatsApp conversation<br/>customer ↔ business number]
        Graph[Graph API]
        CAPI[Conversions API<br/>POST /pixel_id/events]
        EM[Events Manager /<br/>Ads Manager]
    end

    subgraph App["api-pixel"]
        WHM[MessengerWebhookController]
        WHW[WhatsAppWebhookController]
        Sig[VerifyMetaSignature]
        JobM[[ProcessMessengerEvent]]
        JobW[[ProcessWhatsAppEvent]]
        Rec[ReferralRecorder]
        Det[ConfirmationDetector]
        Attr[AdAttributionService]
        Send[[SendPurchaseEvent]]
    end

    DB[(MySQL)]

    ChatM -->|step 1: webhook| WHM
    ChatW -->|step 1: webhook| WHW
    WHM --- Sig
    WHW --- Sig
    WHM -->|step 2: queue + 200 OK| JobM
    WHW -->|step 2: queue + 200 OK| JobW
    JobM --> Rec
    JobW --> Rec
    JobM --> Det
    JobW --> Det
    Rec -->|step 3: customer → ad_id| DB
    Det -->|phrase matched| Attr
    Attr <-->|step 4: ad name / Messenger customer name| Graph
    Attr -->|step 5: order_confirmation| DB
    Attr -->|step 6: dispatch| Send
    Send -->|step 7: MessengerPurchase / WhatsAppPurchase| CAPI
    Send -->|step 8: save send status| DB
    CAPI --> EM
```

### Sequence: Messenger

```mermaid
sequenceDiagram
    autonumber
    actor C as Customer
    participant M as Messenger / Meta
    participant API as api-pixel webhook
    participant Q as Queue worker
    participant G as Graph API
    participant DB as MySQL
    participant CAPI as Conversions API

    rect rgba(66, 133, 244, 0.10)
    Note over C,DB: Phase A — customer arrives from an ad
    C->>M: Clicks Click-to-Messenger ad, chat opens
    M->>API: POST /api/webhooks/messenger<br/>referral { source: ADS, ad_id }, sender = psid
    API->>API: Check X-Hub-Signature-256
    API-->>M: 200 OK (immediately)
    API->>Q: Queue ProcessMessengerEvent
    Q->>DB: Save referral (psid → ad_id, ad_title)
    end

    Note over C,M: Conversation continues (minutes or days)…

    rect rgba(52, 168, 83, 0.10)
    Note over C,DB: Phase B — Page confirms the order, ad + user data collected
    M->>API: POST webhook — message echo from the Page<br/>"আপনার অর্ডারটা কনফার্ম করা হলো", recipient = psid
    API-->>M: 200 OK
    API->>Q: Queue ProcessMessengerEvent
    Q->>Q: Normalize text, match phrase
    Q->>DB: Latest ADS referral for psid within window
    DB-->>Q: ad_id (or none → organic)
    Q->>G: GET /{ad_id}?fields=name,adset,campaign (if not cached)
    Q->>G: GET /{psid}?fields=name,first_name,last_name (if not cached)
    Q->>DB: Save order_confirmation (channel = messenger, pixel_status = pending)
    end

    rect rgba(251, 188, 5, 0.12)
    Note over Q,CAPI: Phase C — send the pixel event
    Q->>Q: Queue SendPurchaseEvent
    Q->>CAPI: POST /{pixel_id}/events<br/>MessengerPurchase, messaging_channel = messenger
    CAPI-->>Q: { events_received: 1, fbtrace_id }
    Q->>DB: pixel_status = sent
    end
```

### Sequence: WhatsApp

```mermaid
sequenceDiagram
    autonumber
    actor C as Customer
    participant W as WhatsApp / Meta
    participant API as api-pixel webhook
    participant Q as Queue worker
    participant G as Graph API
    participant DB as MySQL
    participant CAPI as Conversions API

    rect rgba(66, 133, 244, 0.10)
    Note over C,DB: Phase A — customer arrives from an ad
    C->>W: Clicks Click-to-WhatsApp ad, sends first message
    W->>API: POST /api/webhooks/whatsapp<br/>messages[].referral { source_type: ad, source_id, ctwa_clid }<br/>contacts[].profile.name, from = wa_id
    API->>API: Check X-Hub-Signature-256
    API-->>W: 200 OK (immediately)
    API->>Q: Queue ProcessWhatsAppEvent
    Q->>DB: Upsert contact (wa_id, name)<br/>save referral (wa_id → ad_id, ctwa_clid)
    end

    Note over C,W: Conversation continues (minutes or days)…

    rect rgba(52, 168, 83, 0.10)
    Note over C,DB: Phase B — business confirms the order, ad + user data collected
    W->>API: POST webhook — smb_message_echoes<br/>"আপনার অর্ডারটা কনফার্ম করা হলো", to = wa_id
    API-->>W: 200 OK
    API->>Q: Queue ProcessWhatsAppEvent
    Q->>Q: Normalize text, match phrase
    Q->>DB: Latest ad referral for wa_id within window
    DB-->>Q: ad_id + ctwa_clid (or none → organic)
    Q->>G: GET /{ad_id}?fields=name,adset,campaign (if not cached)
    Q->>DB: Save order_confirmation (channel = whatsapp, pixel_status = pending)
    end

    rect rgba(251, 188, 5, 0.12)
    Note over Q,CAPI: Phase C — send the pixel event
    Q->>Q: Queue SendPurchaseEvent
    Q->>CAPI: POST /{pixel_id}/events<br/>WhatsAppPurchase, messaging_channel = whatsapp, ctwa_clid
    CAPI-->>Q: { events_received: 1, fbtrace_id }
    Q->>DB: pixel_status = sent
    end
```

### What the queue jobs do with one event

```mermaid
flowchart TD
    Start([POST /api/webhooks/messenger<br/>or /api/webhooks/whatsapp]) --> Sig{Signature valid?}
    Sig -->|no| Reject[403 — drop]
    Sig -->|yes| Ack[Queue channel job, return 200]
    Ack --> Each[For each message / echo in the payload]

    Each --> Ref{Has an ad referral?<br/>Messenger: source = ADS<br/>WhatsApp: source_type = ad}
    Ref -->|yes| SaveRef[Upsert contact<br/>save referral customer → ad_id<br/>+ ctwa_clid for WhatsApp]
    Ref -->|no| Echo
    SaveRef --> Echo{Sent by the business?<br/>Messenger: is_echo<br/>WhatsApp: smb_message_echoes}

    Echo -->|no| Skip([Done — nothing else to do])
    Echo -->|yes| Match{Normalized text contains<br/>the confirm phrase?}
    Match -->|no| Skip
    Match -->|yes| Dup{channel + message id<br/>already saved?}
    Dup -->|yes| Skip
    Dup -->|no| Find{Latest ad referral for customer<br/>inside the attribution window?}

    Find -->|yes| Paid[ad_id = referral ad_id<br/>fetch / cache ad name]
    Find -->|no| Organic[ad_id = null<br/>organic order]
    Paid --> Name[Customer name<br/>Messenger: Graph API<br/>WhatsApp: from webhook]
    Organic --> Name
    Name --> Save[(Save order_confirmation<br/>pixel_status = pending)]
    Save --> Pixel{Account linked to an<br/>active Facebook pixel?}
    Pixel -->|no| NoPixel([pixel_status = skipped])
    Pixel -->|yes| SendJob[[SendPurchaseEvent]]
    SendJob --> Post[POST /pixel_id/events]
    Post --> OK{2xx?}
    OK -->|yes| Sent([pixel_status = sent])
    OK -->|no, retryable| Retry[Retry with backoff<br/>3 tries]
    Retry --> Post
    OK -->|no, final| Failed([pixel_status = failed<br/>save error])
```

Step by step:

1. **Connect**:
   - *Messenger*: the user saves a Facebook Page (page ID + Page access token) and picks a **Pixel** for it.
     The Meta App subscribes the Page to `messages`, `message_echoes`, `messaging_referrals`.
   - *WhatsApp*: the user saves a WhatsApp Business Account (WABA ID, phone number ID, access token) and picks a **Pixel**.
     The Meta App is subscribed to the WABA (`POST /{waba_id}/subscribed_apps`) with the fields `messages`, `smb_message_echoes`.
2. **Verify**: Meta calls `GET /api/webhooks/{messenger|whatsapp}` with `hub.verify_token`; we return `hub.challenge`.
3. **Receive**: every event hits `POST /api/webhooks/{messenger|whatsapp}`. We check `X-Hub-Signature-256`
   (HMAC-SHA256 with the App Secret), push the payload to the queue and return `200` right away
   (Meta retries and eventually disables slow webhooks). The account is found by Page ID / phone number ID in the payload.
4. **Store referrals**: an ad referral saves `customer → ad_id` (+ ad title/headline, + `ctwa_clid` for WhatsApp).
   For WhatsApp, the contact's name from `contacts[].profile.name` is saved at the same time.
5. **Detect confirmation**: for each message sent by the business, normalize the text (Unicode NFC, trim,
   collapse spaces) and check that it contains `আপনার অর্ডারটা কনফার্ম করা হলো`. The phrase is configurable and shared by both channels.
6. **Attribute**: take the customer's **latest ad referral before the confirmation** (last-touch,
   inside a configurable window, e.g. 28 days). No referral → `ad_id = null` (organic).
7. **Enrich**: fetch the ad name from the Graph API (both channels) and, for Messenger, the customer name. Cache both.
8. **Record**: save the `order_confirmation` with its `channel` and `pixel_status = pending`. This row keeps the event
   idempotent (unique `channel` + `message_id`) and is the log of what was sent.
9. **Send pixel event**: dispatch `SendPurchaseEvent`, which posts `MessengerPurchase` or `WhatsAppPurchase`
   to the Conversions API of the account's pixel. Same `event_id` (= message ID) on every retry, so Meta
   de-duplicates. Result → `pixel_status` = `sent` / `failed` / `skipped`.

### The pixel events

`POST https://graph.facebook.com/{META_GRAPH_VERSION}/{pixel_id}/events` with the pixel's `capi_access_token`.

**Messenger**

```json
{
  "data": [
    {
      "event_name": "MessengerPurchase",
      "event_time": 1765620900,
      "event_id": "m_AbC123...",
      "action_source": "business_messaging",
      "messaging_channel": "messenger",
      "user_data": {
        "page_id": "102030405060708",
        "page_scoped_user_id": "6543210987654321",
        "fn": "<sha256 of 'rahim'>",
        "ln": "<sha256 of 'uddin'>"
      },
      "custom_data": {
        "currency": "BDT",
        "value": 0,
        "ad_id": "120211234567890123",
        "ad_name": "Winter Sale – Carousel",
        "adset_name": "Dhaka 18-35",
        "campaign_name": "Dec Sales",
        "attribution": "paid"
      }
    }
  ]
}
```

**WhatsApp**

```json
{
  "data": [
    {
      "event_name": "WhatsAppPurchase",
      "event_time": 1765620900,
      "event_id": "wamid.HBgN...",
      "action_source": "business_messaging",
      "messaging_channel": "whatsapp",
      "user_data": {
        "whatsapp_business_account_id": "104050607080901",
        "ctwa_clid": "ARAkLkA8rmlFeiCktEJQ-QTwRiyYHAFDLMNDBH0CD3qpjd0HR4irJ6LEkR7JwFF4XvnO2E4Nx0-eM-GABDLOPaOdRMv-_zfUQ2a",
        "ph": "<sha256 of '8801712345678'>",
        "fn": "<sha256 of 'rahim'>"
      },
      "custom_data": {
        "currency": "BDT",
        "value": 0,
        "ad_id": "120211234567890123",
        "ad_name": "Winter Sale – Carousel",
        "adset_name": "Dhaka 18-35",
        "campaign_name": "Dec Sales",
        "attribution": "paid"
      }
    }
  ]
}
```

| Field | Messenger | WhatsApp |
|---|---|---|
| `event_name` | `MESSENGER_PURCHASE_EVENT_NAME` (default `MessengerPurchase`) | `WHATSAPP_PURCHASE_EVENT_NAME` (default `WhatsAppPurchase`) |
| `event_time` | Echo `timestamp` (must be within the last 7 days) | Echo `timestamp` (same rule) |
| `event_id` | Echo `message.mid` | Echo message `id` (`wamid…`) |
| `action_source` / `messaging_channel` | `business_messaging` / `messenger` | `business_messaging` / `whatsapp` |
| Matching keys in `user_data` | `page_id` + `page_scoped_user_id` (PSID) | `whatsapp_business_account_id` + `ctwa_clid` |
| Extra hashed `user_data` | `fn`, `ln` (from Graph API) | `ph` (= `wa_id`, digits only), `fn`/`ln` from the profile name |
| `custom_data.ad_*`, `campaign_name` | Our last-touch attribution (`null` + `attribution: "organic"` when no referral) | same |
| `custom_data.value`, `currency` | From config defaults (no amount in the confirmation text) | same |

> **WhatsApp organic orders:** with no ad referral there is no `ctwa_clid`, so Meta cannot tie the event to an ad.
> The event is still sent (with `ph`) so it shows in Events Manager.
>
> To have Ads Manager's standard **Purchase** column count these orders, set the event name to `Purchase`,
> or create **custom conversions** on `MessengerPurchase` / `WhatsAppPurchase` in Events Manager.

### Components

```
app/
├── Http/Controllers/Api/
│   ├── MessengerWebhookController.php   # GET verify, POST receive (object = page)
│   ├── WhatsAppWebhookController.php    # GET verify, POST receive (object = whatsapp_business_account)
│   ├── FacebookPageController.php       # connect / list / remove Pages (+ pick pixel)
│   └── WhatsAppAccountController.php    # connect / list / remove WhatsApp numbers (+ pick pixel), send message
├── Http/Middleware/
│   └── VerifyMetaSignature.php          # X-Hub-Signature-256 check (both webhooks)
├── Jobs/
│   ├── ProcessMessengerEvent.php        # parses one Messenger webhook entry
│   ├── ProcessWhatsAppEvent.php         # parses one WhatsApp webhook change
│   └── SendPurchaseEvent.php            # posts the pixel event, retries, saves status
├── Services/Meta/
│   ├── GraphApiClient.php               # HTTP client for graph.facebook.com
│   ├── ConversionsApiClient.php         # POST /{pixel_id}/events
│   ├── WhatsAppCloudClient.php          # POST /{phone_number_id}/messages (send endpoint)
│   ├── ReferralRecorder.php             # saves ad referrals (both channels)
│   ├── ConfirmationDetector.php         # phrase matching (both channels)
│   ├── AdAttributionService.php         # picks the ad, enriches names, dispatches the send job
│   └── PurchaseEvents/
│       ├── PurchaseEventBuilder.php     # interface + shared custom_data / hashing
│       ├── MessengerPurchaseEvent.php   # user_data for Messenger
│       └── WhatsAppPurchaseEvent.php    # user_data for WhatsApp
└── Models/
    ├── FacebookPage.php
    ├── WhatsAppAccount.php
    ├── ChatContact.php                  # one customer on one channel account
    ├── ChatReferral.php
    ├── MetaAd.php
    ├── OrderConfirmation.php
    └── Pixel.php                        # existing — gains capi_access_token
```

### Data model

Contacts, referrals and confirmations are **shared by both channels**. A contact belongs to either a
Facebook Page or a WhatsApp account (polymorphic `account`).

| Table | Key columns |
|---|---|
| `pixels` (existing) | + `capi_access_token` (encrypted cast, nullable) |
| `facebook_pages` | `user_id`, `pixel_id` (FK → `pixels`, nullable), `page_id` (unique), `name`, `access_token` (encrypted) |
| `whatsapp_accounts` | `user_id`, `pixel_id` (FK → `pixels`, nullable), `waba_id`, `phone_number_id` (unique), `display_phone_number`, `access_token` (encrypted) |
| `chat_contacts` | `channel` (`messenger`/`whatsapp`), `account_type` + `account_id` (morph → page / WhatsApp account), `external_id` (PSID or `wa_id`, unique per account), `name`, `first_name`, `last_name`, `phone` (WhatsApp), `fetched_at` |
| `chat_referrals` | `chat_contact_id`, `ad_id`, `ad_title`, `source`, `ref`, `ctwa_clid` (WhatsApp), `source_url`, `received_at` |
| `meta_ads` | `ad_id` (unique), `name`, `adset_name`, `campaign_name`, `fetched_at` |
| `order_confirmations` | `chat_contact_id`, `channel`, `message_id` (unique with `channel` → idempotent, = `event_id`), `message_text`, `ad_id` (nullable), `chat_referral_id` (nullable), `confirmed_at`, `pixel_status` (`pending`/`sent`/`failed`/`skipped`), `pixel_sent_at`, `pixel_fbtrace_id`, `pixel_error` |

```mermaid
erDiagram
    users ||--o{ pixels : "owns"
    users ||--o{ facebook_pages : "connects"
    users ||--o{ whatsapp_accounts : "connects"
    pixels |o--o{ facebook_pages : "receives events from"
    pixels |o--o{ whatsapp_accounts : "receives events from"
    facebook_pages ||--o{ chat_contacts : "talks to (messenger)"
    whatsapp_accounts ||--o{ chat_contacts : "talks to (whatsapp)"
    chat_contacts ||--o{ chat_referrals : "came from ad"
    chat_contacts ||--o{ order_confirmations : "confirmed orders"
    chat_referrals |o--o{ order_confirmations : "credited referral"
    meta_ads |o--o{ order_confirmations : "attributed to (null = organic)"
```

### API endpoints

| Method | URL | Auth | Purpose |
|---|---|---|---|
| GET | `/api/webhooks/messenger` | verify token | Messenger webhook verification |
| POST | `/api/webhooks/messenger` | Meta signature | Receive Messenger events |
| GET | `/api/webhooks/whatsapp` | verify token | WhatsApp webhook verification |
| POST | `/api/webhooks/whatsapp` | Meta signature | Receive WhatsApp events |
| GET/POST | `/api/facebook-pages` | Bearer | List / connect Pages (body includes `pixel_id`) |
| PATCH/DELETE | `/api/facebook-pages/{id}` | Bearer | Change pixel / disconnect a Page |
| GET/POST | `/api/whatsapp-accounts` | Bearer | List / connect WhatsApp numbers (body: `waba_id`, `phone_number_id`, `access_token`, `pixel_id`) |
| PATCH/DELETE | `/api/whatsapp-accounts/{id}` | Bearer | Change pixel / disconnect a number |
| POST | `/api/whatsapp-accounts/{id}/messages` | Bearer | Send a text message through the Cloud API **and** run confirmation detection on it (for businesses not using the WhatsApp Business App) |
| PATCH | `/api/pixels/{id}` | Bearer | Existing; now also accepts `capi_access_token` (never returned) |

There is no endpoint that lists chat order confirmations (phone orders have one, see section 3). You check the outcome in Meta **Events Manager → Test events /
Overview**, or in the `order_confirmations.pixel_status` column.

### Configuration (`.env`)

```dotenv
# Shared by Messenger and WhatsApp (same Meta App)
META_APP_SECRET=            # verifies X-Hub-Signature-256
META_WEBHOOK_VERIFY_TOKEN=  # any random string, also entered in the Meta App dashboard
META_GRAPH_VERSION=v23.0
META_ADS_ACCESS_TOKEN=      # system user token with ads_read on the ad account
ORDER_CONFIRM_PHRASE="আপনার অর্ডারটা কনফার্ম করা হলো"
ATTRIBUTION_WINDOW_DAYS=28
PURCHASE_CURRENCY=BDT
PURCHASE_DEFAULT_VALUE=0
META_CAPI_TEST_EVENT_CODE=  # set while testing so events show in Events Manager → Test events

# Messenger
MESSENGER_PURCHASE_EVENT_NAME=MessengerPurchase

# WhatsApp
WHATSAPP_PURCHASE_EVENT_NAME=WhatsAppPurchase
WHATSAPP_APP_SECRET=            # only if WhatsApp uses a different Meta App; empty = META_APP_SECRET
WHATSAPP_WEBHOOK_VERIFY_TOKEN=  # only if different; empty = META_WEBHOOK_VERIFY_TOKEN
```

Per-account values (Page ID + token, WABA ID + phone number ID + token, pixel CAPI token) live in the database, not in `.env`.

Run a worker for the queue: `docker compose exec app php artisan queue:work`.

### Meta App requirements

- Products: **Messenger**, **WhatsApp**, **Marketing API**, and **Conversions API** on the pixel / dataset.
- Messenger permissions: `pages_messaging`, `pages_manage_metadata`, `pages_show_list`, `pages_read_engagement`.
- WhatsApp permissions: `whatsapp_business_messaging`, `whatsapp_business_management`.
- Ads: `ads_read`. App Review / Advanced Access is needed for Pages, numbers or ad accounts you don't own.
- Webhook fields: Page → `messages`, `message_echoes`, `messaging_referrals`; WhatsApp → `messages`, `smb_message_echoes`.
- The WhatsApp number must be on the **Cloud API**. To see confirmations typed in the WhatsApp Business App,
  it must be onboarded in **coexistence** mode (Business App + Cloud API on the same number).
- The pixel (dataset) must be **connected** in Events Manager to the Facebook Page and/or the WhatsApp Business Account,
  so `business_messaging` events are accepted and matched to the ad click.
- A Conversions API access token for the pixel (Events Manager → Settings → *Generate access token*),
  saved as the pixel's `capi_access_token`.
- Webhook URLs must be public HTTPS (use a tunnel such as ngrok/cloudflared in development).

### Limitations

- **Only new data.** Ad referrals come in live through the webhooks; past orders cannot be attributed or sent.
- **7-day limit.** The Conversions API rejects events older than 7 days, so a send that keeps failing past that
  point is marked `failed` for good.
- **No order value.** The confirmation message has no amount, so `value` is a config default until order
  totals are captured (for example, from a second message pattern or an order system).
- **Last-touch only.** Our `custom_data.ad_id` credits the latest ad before the confirmation. Meta does its own
  attribution (PSID / `ctwa_clid`), which can differ.
- **WhatsApp confirmations need coexistence or our send endpoint.** Text sent from other Cloud API tools is not
  visible in webhooks.
- **WhatsApp 24-hour window** applies to free-form messages sent through `/messages`; outside it a template is needed.
- **Exact phrase.** Confirmations typed differently (typos, other wording) are missed. Add more phrases to
  the config if needed.
- **Names.** Some Messenger profiles are restricted; WhatsApp profile names are whatever the customer set.
  Missing names are left out of `user_data`.

---

## 3. Phone call orders → pixel events: manual entry (planned)

### Goal

A customer sees an ad, **calls the business by phone**, and orders during the call.
A phone call gives us **no IDs**: no webhook, no PSID, no `ctwa_clid`, no ad referral.
So **staff enter the order by hand**, including the campaign the customer came from. Then the API sends a
`PhoneCallPurchase` pixel event, exactly like the chat orders.

> **How staff know the campaign:** ask the customer ("Where did you see our ad?"), or give each campaign its own
> phone number, so the number called tells you the campaign. The campaign ID is in **Ads Manager**
> (Campaigns tab → *Campaign ID* column).

### Flow

```mermaid
flowchart LR
    C([Customer]) -->|1. calls| S([Staff])
    S -->|2. fills form: order + campaign ID| API[POST /api/phone-orders]
    API --> V{3. Valid?}
    V -->|no| E422[422 errors]
    V -->|yes| G[4. Graph API: campaign / ad name]
    G --> DB[(5. phone_orders<br/>pixel_status = pending)]
    DB --> Send[[6. SendPurchaseEvent]]
    Send -->|7. PhoneCallPurchase| CAPI[Conversions API]
    Send -->|8. sent / failed| DB
```

1. The customer calls and places the order.
2. Staff fill in the form (fields below). An app or admin panel calls `POST /api/phone-orders` with a Bearer token.
3. The API validates it. `order_ref` must be new for this user, so the same order is never sent twice.
4. If a `campaign_id` / `ad_id` is given, the API fetches its name from the Graph API (this also checks the ID exists).
   No campaign → `attribution = organic`.
5. The order is saved with `pixel_status = pending`.
6. The **same `SendPurchaseEvent` job** as the chat orders sends the event (3 retries, same `event_id`).
7. Event: `PhoneCallPurchase`, `action_source = phone_call`.
8. The result is saved: `sent` / `failed` (with the error).

### What staff fill in

| Field | Required | Example | Notes |
|---|---|---|---|
| `pixel_id` | yes | `3` | Which of the user's pixels gets the event |
| `order_ref` | yes | `INV-1042` | Your own order number. Unique per user (stops duplicates) |
| `customer_phone` | yes | `01712345678` | Normalized to `8801712345678` before hashing |
| `customer_name` | no | `Rahim Uddin` | Split into first / last name, hashed |
| `value` | yes | `1450` | Order amount |
| `currency` | no | `BDT` | Default `PURCHASE_CURRENCY` |
| `campaign_id` | no | `120211234567000001` | From Ads Manager. Empty = organic |
| `ad_id` | no | `120211234567890123` | Only if known (more precise than the campaign) |
| `ordered_at` | no | `2026-12-15 14:30` | Default: now. Must be within the last 7 days |
| `note` | no | `Called from Facebook ad` | Internal only, not sent to Meta |

### The pixel event

```json
{
  "data": [
    {
      "event_name": "PhoneCallPurchase",
      "event_time": 1765789800,
      "event_id": "phone_order_42",
      "action_source": "phone_call",
      "user_data": {
        "ph": "<sha256 of '8801712345678'>",
        "fn": "<sha256 of 'rahim'>",
        "ln": "<sha256 of 'uddin'>",
        "country": "<sha256 of 'bd'>"
      },
      "custom_data": {
        "currency": "BDT",
        "value": 1450,
        "order_id": "INV-1042",
        "campaign_id": "120211234567000001",
        "campaign_name": "Dec Sales",
        "ad_id": null,
        "ad_name": null,
        "attribution": "paid",
        "attribution_source": "manual"
      }
    }
  ]
}
```

> **Important:** Meta does **not** use our `campaign_id` to give the ad credit. It matches a phone order to a person
> through the hashed **phone number and name** (`ph`, `fn`, `ln`). If that person saw or clicked the ad, Meta credits
> the ad itself. The `campaign_id` / `ad_id` we send in `custom_data` is for **our own reports** and for checking the
> data in Events Manager.

### Data model

One new table. Campaign and ad names are copied into the row when it is saved, so no extra cache table is needed.

| Table | Key columns |
|---|---|
| `phone_orders` | `user_id`, `pixel_id` (FK → `pixels`), `order_ref` (unique with `user_id`), `customer_phone`, `customer_name`, `value`, `currency`, `campaign_id`, `campaign_name`, `ad_id`, `ad_name`, `ordered_at`, `note`, `pixel_status` (`pending`/`sent`/`failed`), `pixel_sent_at`, `pixel_fbtrace_id`, `pixel_error` |

```mermaid
erDiagram
    users ||--o{ phone_orders : "enters"
    pixels ||--o{ phone_orders : "receives events from"
```

### New code

```
app/
├── Http/Controllers/Api/PhoneOrderController.php   # list / create / show phone orders
├── Http/Requests/StorePhoneOrderRequest.php        # the form rules above
├── Http/Resources/PhoneOrderResource.php
├── Models/PhoneOrder.php
└── Services/Meta/PurchaseEvents/
    └── PhoneCallPurchaseEvent.php                  # user_data = ph, fn, ln, country
```

Reused as-is: `SendPurchaseEvent` (it now accepts an `OrderConfirmation` **or** a `PhoneOrder`),
`ConversionsApiClient`, `GraphApiClient`.

### API endpoints

| Method | URL | Auth | Purpose |
|---|---|---|---|
| GET | `/api/phone-orders` | Bearer | List the user's phone orders with their `pixel_status` |
| POST | `/api/phone-orders` | Bearer | Enter a phone order → queue the pixel event (`201`) |
| GET | `/api/phone-orders/{id}` | Bearer | One phone order (check if it was sent) |

Orders are not editable after saving: an event already sent to Meta cannot be changed.

### Configuration (`.env`)

```dotenv
PHONE_PURCHASE_EVENT_NAME=PhoneCallPurchase
PHONE_DEFAULT_COUNTRY_CODE=880   # 01712345678 → 8801712345678
PHONE_DEFAULT_COUNTRY=bd         # sent hashed as user_data.country
```

Shared with the chat channels: `META_GRAPH_VERSION`, `META_ADS_ACCESS_TOKEN`, `PURCHASE_CURRENCY`,
`META_CAPI_TEST_EVENT_CODE`, and the pixel's `capi_access_token`.

### Limitations

- **Depends on staff.** A wrong or missing campaign ID gives wrong reports. Organic is the default when unsure.
- **Matching depends on the customer.** Meta can only credit the ad if the phone number (or name) belongs to a
  Meta account. Expect fewer matched events than for Messenger / WhatsApp.
- **7-day limit.** Orders must be entered within 7 days of the call.
