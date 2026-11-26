=== Repliva Chat ===
Contributors: repliva
Tags: chat, live chat, ai chatbot, customer support, woocommerce
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add the Repliva AI chat to your site: a chat bubble, an inline chat, signed-in customers and WooCommerce orders your agent can look up.

== Description ==

Repliva answers your customers with an AI agent trained on your business, and hands the conversation to your team when it should. This plugin puts the Repliva website chat on your WordPress site without touching code.

* **Chat bubble** on every page, or only on the content types you pick, with addresses you can exclude.
* **Inline chat** with the "Repliva Chat" block or the `[repliva_chat]` shortcode, for a contact or help page.
* **Recognised customers.** With the identity secret from Repliva, signed-in users are recognised with a signed hash, so their conversations follow them across devices.
* **WooCommerce.** Shares the cart (items, total, currency) and the product being viewed, can use the billing name, email and phone of signed-in customers, and can add a "Support" tab to My Account.
* **Order lookup for your agent.** A signed endpoint lets your Repliva agent check an order's status, items and tracking, and only tells customers about their own orders.
* **Languages.** English, French and Arabic, chosen by the visitor's browser or fixed by you.

You need a Repliva account and a website chat channel. Create one at [repliva.app](https://repliva.app).

== External services ==

This plugin connects to Repliva (https://repliva.app, or the address you set) to show the chat. Nothing is loaded until you enter a widget key.

* On the pages where the chat is shown, the visitor's browser loads `widget.js` and the chat from Repliva. The chat sends the messages the visitor writes, their browser language and, when you enable them, the signed-in user's ID with a signature, their name, email and phone, and the WooCommerce cart and product details listed above.
* When you click "Test connection" in Settings › Repliva, your server requests the widget's public settings from Repliva.
* If you add order lookup as a custom tool in Repliva, Repliva's servers call this site's `/wp-json/repliva/v1/order` and `/wp-json/repliva/v1/orders` endpoints. Each call is signed with your identity secret; the plugin answers only correctly signed, recent calls, and only shares an order with the customer it belongs to.

Repliva [terms of service](https://repliva.app/terms) and [privacy policy](https://repliva.app/privacy).

== Installation ==

1. Install the plugin from Plugins › Add New, or upload the `repliva` folder to `/wp-content/plugins/`.
2. Activate it.
3. In Repliva, open Channels › Website chat and copy the widget key (it starts with `wc_`), or the whole embed code.
4. In WordPress, go to Settings › Repliva, turn on "Chat bubble", paste the key, click "Test connection", then "Save changes".
5. If you limited the widget to allowed sites in Repliva, add this site's address there.

== Frequently Asked Questions ==

= Where do I find my widget key? =

In Repliva, under Channels › Website chat. It looks like `wc_` followed by 24 letters and numbers. You can paste the whole embed code, `<script src="https://repliva.app/widget.js" data-key="wc_…" async></script>`, and the plugin keeps only the key.

= I already have the embed code in my theme. =

Remove it from the theme and use the plugin instead, or turn off "Chat bubble" in the plugin, so the chat is not added twice.

= What is the identity secret? =

It lets Repliva trust who is signed in on your site, and it signs your agent's order lookups. In Repliva, open Channels › Website chat › Identity verification, click "Create secret" and paste it in Settings › Repliva. It is kept in your WordPress database and only used on your server; it is never printed in pages or sent to browsers, and the settings page does not show it again after you save it.

= How does order lookup work? =

Settings › Repliva shows the endpoint and the steps to add it in Repliva under Automation › Custom tools (name `order_lookup`, method POST, parameters `orderNumber` and `email`). When a customer asks about an order, the agent calls it. The plugin checks Repliva's signature, then answers whether the order belongs to the person chatting: their signed-in account, their verified email or phone, or the email they used at checkout. Only then does it share the status, items, total, shipping method and tracking. It needs WooCommerce, the identity secret, and a site served over https.

= How do I show the chat inside a page? =

Add the "Repliva Chat" block, or the shortcode `[repliva_chat height="600"]`. Add `lang="fr"` (or `en`, `ar`) to fix the language.

= The chat does not show. =

Check that "Chat bubble" is on and that "Test connection" succeeds. If it says the widget does not allow this site, add your site's address to the widget's allowed sites in Repliva. Also check that the page is not excluded under "Hide it on these pages", and that a caching plugin has been cleared after you saved the settings.

= Does it work with page caching? =

Yes for visitors. For signed-in users and WooCommerce carts, the page includes data about that visitor, so make sure those pages are not cached for everyone (most caching plugins already skip signed-in users and carts).

= Can developers change what is sent? =

Yes. Filters: `repliva_should_load`, `repliva_user`, `repliva_attributes`, `repliva_init_options`, and for order lookup `repliva_find_order`, `repliva_order_belongs_to_customer`, `repliva_order_tracking` and `repliva_signed_urls`.

== Screenshots ==

1. The chat bubble on a site.
2. Settings › Repliva.
3. The Repliva Chat block in the editor.
4. The Support tab in WooCommerce My Account.

== Changelog ==

= 1.0.0 =
* First release: chat bubble (standard embed code, with an on/off switch), display rules, signed identity, order lookup for the agent, Repliva Chat block and shortcode, WooCommerce context and My Account tab.

== Upgrade Notice ==

= 1.0.0 =
First release.
