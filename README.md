# Repliva for WordPress

The WordPress plugin that embeds the Repliva website chat. Source lives in
`repliva/`; that folder is exactly what ships to WordPress.org.

## Layout

| Path | What |
| --- | --- |
| `repliva/repliva.php` | Plugin header, bootstrap, activation hooks |
| `repliva/includes/functions.php` | Settings access, URL helpers, `repliva_user_identity()` (HMAC) |
| `repliva/includes/class-repliva-settings.php` | Settings › Repliva: one Settings API option rendered as Repliva-styled cards (`assets/admin.css`), "Test connection" AJAX |
| `repliva/includes/class-repliva-frontend.php` | Footer bubble: enqueues `{base}/widget.js` async with the queue stub and `Repliva("init", …)` inline before it |
| `repliva/includes/class-repliva-embed.php` | `[repliva_chat]` shortcode and `repliva/chat` block render (iframe of `{base}/api/widget/{key}/page`) |
| `repliva/includes/class-repliva-woocommerce.php` | Billing identity, cart/product `attributes`, My Account "Support" tab |
| `repliva/includes/class-repliva-orders.php` | Signed REST endpoints for the agent's order lookup (`/wp-json/repliva/v1/order`, `/orders`) |
| `repliva/blocks/chat/` | No-build block: `block.json`, ES5 `index.js` on `wp.*` globals, hand-written `index.asset.php` |
| `repliva/languages/` | `repliva.pot` plus `fr_FR` and `ar` `.po` stubs (the build compiles `.mo`) |

## Widget contract

The bubble is the standard embed code, so it works with every widget.js version:

```html
<script src="https://repliva.app/widget.js" data-key="wc_…" data-lang="fr" data-open="true" async></script>
```

`data-lang` and `data-open` appear only when set. The "Show the chat bubble" switch at the top of
Settings › Repliva turns it on or off; the widget key field also accepts the whole pasted snippet.

Signed-in users and WooCommerce context need widget.js v2. When there is any, the queue stub and
an init call are printed just before the tag:

```js
window.Repliva = window.Repliva || function () { (Repliva.q = Repliva.q || []).push(arguments) };
Repliva("init", { key, baseUrl, lang, open, user: { id, hash, name, email, phone }, attributes });
```

v1 replaces `window.Repliva` and ignores the queue, so it just boots from `data-key`. v2 treats the
tag and a queued `init` with the same key as one widget: the tag's attributes are defaults and the
init's `user`, `attributes`, `lang` and `open` win.

- `user` is sent only for signed-in users and only when the identity secret is saved (Repliva:
  Channels › Website chat › Identity verification). `hash = hash_hmac('sha256', (string) $user_id, $secret)`.
- `attributes` (WooCommerce): `cartItems`, `cartTotal`, `currency`, `productName`, `productSku`.
- Inline chat always uses the iframe of the hosted page, which works with any widget version.
- "Hide on phones" is a CSS rule on `[data-repliva-widget]` (`max-width: 767px`), so it holds
  however the widget boots and survives page caching.
- The widget refuses sites missing from its allowed-sites list (HTTP 403). "Test connection" sends
  the site's `Origin`, so it reports this too.

Filters for site developers: `repliva_should_load`, `repliva_user`, `repliva_attributes`, `repliva_init_options`.

The Repliva address is not a setting: it is `REPLIVA_BASE_URL` (`https://repliva.app`), fixed per plugin
release and shown read-only under the settings form.

## Order lookup

Repliva's agent calls these as custom tools ([how it works](https://repliva.app/en/docs/recipes/order-lookup)). Both are
`POST`, need WooCommerce and the identity secret, and answer only signed calls:

```
x-repliva-customer   base64url(JSON { name, phone, phoneVerified, verified, userId, email, channel, site })
x-repliva-timestamp  unix seconds (rejected when more than 300 s off)
x-repliva-signature  "sha256=" + hex(HMAC-SHA256(identity secret, "{timestamp}.{url}.{x-repliva-customer}.{raw body}"))
```

`url` is `rest_url('repliva/v1/order')` (its `https` form is accepted too, for sites behind a proxy;
`repliva_signed_urls` adds more). A bad, stale or missing signature is a 401; more than 30 calls a
minute from one address is a 429. The signature is checked in `permission_callback`, answered once
per request (WordPress asks again for the `Allow` header).

- `/order` with `{ orderNumber, email? }`: `{found:false}`; `{found:true, belongsToCustomer:false}`
  with nothing else; or `{found:true, belongsToCustomer:true, number, status, date, total, currency,
  items:[{name, quantity}], shippingMethod, tracking}`. It belongs to the customer when: verified and
  the order's customer is `userId`; verified and `email` is the billing email; the `email` argument is
  the billing email; or `phoneVerified` and the last nine digits of the phone match. Orders are found
  by ID, `#ID`, `_order_number` meta, or the `repliva_find_order` filter. `tracking` comes from the
  Shipment Tracking meta (`_wc_shipment_tracking_items`), `_tracking_number`, or `repliva_order_tracking`.
- `/orders`: a verified customer's five latest orders in the same shape, else 403.

Repliva only signs web chat calls (with the widget's identity secret), so calls from other channels,
such as WhatsApp, are refused with 401 until Repliva signs those too.


## Develop

Needs Docker.

```bash
npx @wordpress/env start
```

WordPress runs at http://localhost:8892 (admin / password) with WooCommerce installed. To point the
plugin at a local Repliva, define `REPLIVA_BASE_URL` in `wp-config.php` (for example with
`npx @wordpress/env run cli wp config set REPLIVA_BASE_URL http://host.docker.internal:3000`); the
browser side needs an address the browser can reach.

Regenerate the template after changing strings:

```bash
npx @wordpress/env run cli wp i18n make-pot wp-content/plugins/repliva wp-content/plugins/repliva/languages/repliva.pot --exclude=languages
```

## Build

```bash
./scripts/build-wordpress.sh
```

Lints every PHP file, compiles the `.po` files and writes `dist/repliva-wordpress.zip` with a single
`repliva/` folder inside. Upload that zip in Plugins › Add New, or commit the folder to the
WordPress.org SVN `trunk/` (screenshots go in SVN `assets/` as `screenshot-1.png` … matching
`readme.txt`).
