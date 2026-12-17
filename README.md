# HH Scalp — Scalp Care Combo landing page, checkout & tracking

Laravel 13 (PHP 8.3+) store with:

- A landing page in the hhscalp.com design and content.
- A Cash on Delivery checkout with three fields: name, address, phone. No messages are shown to the customer; invalid fields are outlined in red.
- Bizmation sync during the request itself (no queue, no background jobs):
  - Every order goes to `orders/store`.
  - Every incomplete or refused checkout goes to `orders/custom-ft`.
  - Both are also stored in this site's database.
- Meta Pixel + Conversions API with event-ID deduplication. Server events are sent right after the response is delivered.
- Microsoft Clarity, with the checkout form masked.
- An admin with orders, incomplete orders, CSV export, **Products**, **Categories**, and a **Settings** page for Meta, Clarity and Bizmation.
  - A product's name, Product ID (SKU) and category are what Meta receives (content_name, content_ids, content_category). Its price is what the customer is charged.
  - There is no tracking monitor; check Meta Events Manager instead.

---

## 1. Local setup

```bash
cd _app
composer install
cp .env.example .env          # skip if .env already exists
php artisan key:generate      # only for a NEW .env
```

1. Set the database in `.env`. For local XAMPP, use `DB_DATABASE=hhscalp`, `DB_USERNAME=root` and an empty password.
2. Run:

```bash
php artisan migrate
php artisan db:seed            # the Scalp Care Combo product + package (safe to re-run)
php artisan admin:create you@example.com --name="Your Name"   # asks for a password (min 10 chars)
php artisan serve              # http://localhost:8000
```

That is all. **No queue worker and no cron job are needed.**

- Admin: `http://localhost:8000/admin`.
- Tests: run `php artisan test`. They use the database `hhscalp_test`, which must exist.

> **OneDrive:** OneDrive marks new folders read-only on Windows. If Laravel reports "must be present and writable", run `attrib -R "<project>\_app\*" /S /D`.

## 2. Configuration

**Admin → Settings** holds the Meta, Clarity and Bizmation settings:
- Meta: on/off, Pixel ID, access token, test event code, browser/server switches and per-event switches.
- Clarity: on/off and project ID.
- Bizmation: on/off, one access token (used for both normal and failed orders), inventory ID, and incomplete-order capture. The API address is fixed as in the Bizmation documentation and cannot be edited.

How saving works:
- Saved values take effect immediately; no `.env` edit and no cache clear is needed.
- Tokens and keys are stored encrypted. They are never shown again; only the last 4 characters appear.
- Leaving a token field blank keeps the saved token.
- Keep `APP_KEY` unchanged, because it decrypts the saved tokens.

The `.env` values below are only defaults, used when nothing is saved in the admin. Contact numbers and the delivery charge are set only in `.env`.

| Variable | What it does |
|---|---|
| `STORE_PHONE`, `STORE_WHATSAPP`, `STORE_MESSENGER_URL` | Contact buttons and floating WhatsApp/Call buttons |
| `DELIVERY_CHARGE` | `0` = free shipping (as on hhscalp.com) |
| `META_ENABLED`, `META_PIXEL_ID`, `META_ACCESS_TOKEN` | Meta Pixel + Conversions API |
| `META_TEST_EVENT_CODE` | Set only while testing in Events Manager → Test events. Remove before going live. |
| `CLARITY_ENABLED`, `CLARITY_PROJECT_ID` | Microsoft Clarity |
| `CONSENT_MODE` | `off` (default: no banner, tracking on), `opt_out`, or `opt_in` |
| `BIZMATION_ENABLED`, `BIZMATION_ACCESS_TOKEN`, `BIZMATION_INVENTORY_ID` | Bizmation sync |
| `BIZMATION_TIMEOUT` | Seconds to wait for Bizmation (default 12) |
| `CAPTURE_INCOMPLETE_ORDERS` | Send incomplete checkouts to Bizmation as failed orders (default `true`) |
| `TRUSTED_PROXIES` | Set to `*` behind Cloudflare or a load balancer, so the real visitor IP is used |

The Meta access token and the Bizmation token never reach the browser.

### Meta events

| Event | Fires when |
|---|---|
| PageView | The page loads |
| ViewContent | The product section ("কার্যকারিতা") has been visible for about 1 second |
| AddToCart | The visitor first clicks an order button ("এখনই অর্ডার করুন", "অর্ডার করুন", "অফার মূল্যে অর্ডার করুন") |
| InitiateCheckout | The visitor first focuses a field in the order form |
| Purchase | The order is saved. The server event and the one-time browser event on the success page share one `event_id`. |
| ReturningVisitor *(custom)* | First page view of a new session by a browser seen before |
| SectionView *(custom)* | A page section becomes the main one on screen (once per section per page view) |
| VideoProgress *(custom)* | A video reaches 25 / 50 / 75 / 95 / 100 % (`video_id`, `percent`) |
| CTAClick *(custom)* | An order button is clicked (`button` = section key) |
| IncompleteOrder *(custom, server only)* | A failed (unfinished) order is saved |

Each event can be switched off in **Admin → Settings**. Once a visitor has typed their name/phone, custom events carry them hashed, with `external_id` = visitor ID.

- **No health information is sent** (`app/Services/Meta/SafeData.php`): SectionView is skipped for the symptoms, facts and product-benefit sections; product names or categories that mention a condition are left out; server event URLs carry no query string; the Pixel's automatic events (page title, button texts) are off.
- **Deduplication:** each browser event and its server copy carry the same `event_id`.
- **Server events include:**
  - hashed `ph`, `fn`, `ln`, `country` and `external_id`;
  - unhashed `fbp`, `fbc`, IP and user agent.
- **`fbc` source:** taken from the `_fbc` cookie; if that is missing, built from a valid `fbclid` in the landing URL.
- **Retries:** a temporary Meta error is retried once, immediately. A Purchase that still was not delivered is sent again later (same `event_id`) when someone opens the landing page.

### Visitor analytics (Admin → Visitors)

`public/js/tracker.js` keeps a first-party visitor ID (cookie `hh_vid` + localStorage) and, once typed or autofilled, name/phone/address (localStorage `hh_identity` + 10-year cookie `hh_id`; browsers may cap cookie lifetime, e.g. Chrome at 400 days, renewed on every visit). It batches behaviour to `POST /t/b`:

- visits;
- button clicks;
- scroll depth;
- section views and time spent per section;
- last section seen;
- form start;
- video play/pause/seek, watch time and 25/50/75/95 % milestones (YouTube IFrame API or self-hosted `.vplayer[data-src]`).

UTM, `fbclid`, referrer and Meta ad URL parameters are read on the server: `campaign_id/name`, `adset_id/name`, `ad_id/name`, `placement`, `site_source_name`. Set these in Ads Manager → URL parameters, for example:

`utm_source=facebook&utm_medium=paid&utm_campaign={{campaign.name}}&utm_content={{ad.name}}&campaign_id={{campaign.id}}&adset_name={{adset.name}}&adset_id={{adset.id}}&ad_name={{ad.name}}&ad_id={{ad.id}}&placement={{placement}}`

**Admin → Marketing data** lists every order with its source, campaign, ad set, ad, content and placement, totals per campaign + ad set, and a CSV export. An order without URL parameters in the current visit is credited to the last ad visit of that browser in the previous 30 days (cookie `hh_utm`).

This data stays in the website backend only.

The dashboard has:

- one row per visitor, with a New/Returning badge, source, video time, max scroll, last section, clicks and order status;
- a timeline drawer;
- filters;
- a CSV export for Meta Custom Audiences.

A known visitor (name/phone/address saved in this browser) who opens the site is sent as a failed order immediately. This happens at most once per phone every 24 hours, and never if that phone ordered in the last 24 hours. Bizmation gets only orders and failed orders, with no tracking data.

### Bizmation

This implements the endpoints in `BizMation API - Google Docs.pdf`.

**Orders.** When "Place Order" is pressed, the order is saved and sent to `POST /api/orders/store` in the same request, with `check_duplicate_order: "No"`. If Bizmation is down, the customer still gets their order; the outcome is stored on the order.

**Failed / incomplete orders** are sent to `POST /api/orders/custom-ft` by AJAX through our server, because the Bizmation token must stay server-side.
- What is collected: only this form's three fields, saved in this site's own localStorage key `hh_checkout_draft`.
- They are sent when either of these happens:
  - The visitor has filled in name, a valid phone and an address, then leaves the page or switches app without ordering.
  - The visitor opens the page again, and an earlier draft was never sent.
- An order refused at checkout (out of stock or a server error) is also sent as a failed order.
- These are never sent:
  - a draft from a phone number that already ordered in the last 24 hours;
  - the same draft twice.

How each Bizmation result is classified:

| Result | Status |
|---|---|
| 2xx without `success:false` | `synced` |
| 4xx, 429, or connection refused | `failed` |
| Timeout or 5xx | `uncertain`. Bizmation may already have the order. |

Calls are logged in `bizmation_logs` with the phone and address redacted.

## 3. Testing the whole flow

1. Run `php artisan test`: 51 automated tests.
2. Test manually:
   1. Set `META_TEST_EVENT_CODE`.
   2. Open `/?fbclid=test1234567890&utm_source=facebook`.
   3. Scroll, click an order button, fill in the form and place the order.
   4. Check Events Manager → Test events. Every event should show Browser + Server, deduplicated.
   5. Refresh the success page. No new Purchase should appear.
3. Test an incomplete order:
   1. Type a name, a phone and an address, then close the tab.
   2. Check Admin → Incomplete orders and your Bizmation panel.

## 4. Production deployment

- In `.env`, set `APP_ENV=production`, `APP_DEBUG=false` and `APP_URL=https://your-domain`. Serve the site over HTTPS.
- Run:
  1. `composer install --no-dev -o`
  2. `php artisan migrate --force`
  3. `php artisan config:cache route:cache view:cache`
- Use PHP-FPM (any normal host). It sends the page to the customer first and then delivers the Meta server events, so the customer never waits for Meta.
- Never commit `.env`. It is in `.gitignore`.
