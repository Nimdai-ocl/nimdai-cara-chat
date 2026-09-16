=== Nimdai Cara Chat ===
Contributors: nimdai
Tags: ai, chat, customer support, widget, cara
Requires at least: 5.8
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 1.3.0
License: MIT
License URI: https://opensource.org/licenses/MIT

Embed the Nimdai Cara AI chat widget on any WordPress site.

== Description ==

Nimdai Cara Chat adds an AI-powered chat bubble to your WordPress site. Cara greets
visitors, answers FAQs, and routes complex questions to the right team member.

* Floating chat bubble (bottom-right by default)
* Calls Nimdai's public `/v1/widget/chat` endpoint
* Mobile-responsive
* Customizable greeting, color, position, and persona
* Lightweight — vanilla JS, no jQuery dependency

== Installation ==

1. Upload the `nimdai-cara-chat` folder to `/wp-content/plugins/` (or upload the zip via Plugins → Add New).
2. Activate the plugin via the Plugins menu.
3. Go to Settings → Nimdai Cara Chat.
4. Enter your Nimdai **API URL** and **Business ID** (UUID).
5. Save. The chat bubble will appear on every front-end page.

== Configuration ==

* **API URL** — Public URL of your Nimdai deployment.
* **Business ID** — UUID of your Nimdai tenant.
* **Widget token** — Optional. Reserved for future auth.
* **Persona** — Which Nimdai persona to chat as (default: Cara).
* **Greeting** — First message shown in the chat panel.
* **Theme color** — Bubble and accent color.
* **Position** — bottom-right (default), bottom-left, top-right, top-left.

== Frequently Asked Questions ==

= Where do I find my Business ID? =

Log in to your Nimdai portal, then go to Settings → Business. Copy the UUID.

= Does this require jQuery? =

No. The widget is vanilla JS.

= Does this store chat history? =

Conversation history is stored in the visitor's `localStorage` only. Server-side
conversations are persisted by Nimdai based on the `business_id` + `conversation_id`.

== Changelog ==

= 1.3.0 =
* New: Shopify integration card — connect a Shopify store by pasting the Admin API access token (from your Custom-app API credentials). Credentials are encrypted locally with the same wp_salt('auth') AES-256-CBC scheme as the OAuth refresh token + WC card. The Save & Test flow first GETs /admin/api/2024-04/shop.json to confirm the token works, then posts to Nimdai's /v1/integrations/shopify/register endpoint.
* New: per-store Shopify webhook signing — Nimdai's webhook_inbound falls back to the Nimdai-app client_secret (which IS Shopify's webhook secret) when NIMDAI_SHOPIFY_WEBHOOK_SECRET is unset. This is the B3 fix for "Shopify's webhook secret = app client_secret, not per-tenant".
* New: 3 new admin-AJAX endpoints — nimdai_cara_shopify_save, nimdai_cara_shopify_test, nimdai_cara_shopify_disconnect (all gated by manage_options + per-action nonce).
* Tweak: integrations hub page now renders the Shopify card alongside the WooCommerce card.
* New: bot chat replies now render basic markdown — **bold**, *italic*, `inline code`, `### headings`, `- bullet` lists, `1. numbered` lists — plus auto-linkified http(s) URLs that open in a new tab. User messages still render as plain text (humans typed them; we don't trust them as HTML). The renderer is a ~40-LOC inline helper that HTML-escapes first, then applies the transformations, so XSS payloads like `<script>alert(1)</script>` show as escaped text instead of executing.


= 1.2.0 =
* New: top-level "Nimdai Integrations" admin page (separate from Cara Chat settings) with a card-list hub.
* New: WooCommerce integration card — connect a WC store with consumer key/secret (Read scope); credentials are encrypted locally with the same wp_salt('auth') AES-256-CBC scheme as the OAuth refresh token, and the register flow posts to Nimdai's /v1/integrations/woocommerce/register endpoint.
* New: per-tenant webhook secret — Nimdai signs each WC webhook with the secret stored alongside the credentials, so tenants can rotate independently.
* New: 3 new admin-AJAX endpoints — nimdai_cara_wc_save, nimdai_cara_wc_test, nimdai_cara_wc_disconnect (all gated by manage_options + per-action nonce).
* Tweak: the existing Cara Chat settings page is unchanged; integrations live on their own page.


= 1.1.6 =
* Tidy: remove B20 debug console.log statements (keep the 2 production warn signals for session bootstrap failures).
* The mirror directory at /home/nimdai/nimdai-infra/caddy/ on the docker daemon host is now an orphan (no longer referenced). Safe to leave.


= 1.1.5 =
* Fix: Chat panel still didn't open despite v1.1.3/v1.1.4. open()/closePanel() now toggle a `nimdai-cara-open` class instead of `style.display`, with the CSS rule `.nimdai-cara-panel.nimdai-cara-open { display: flex !important; }` and an `[hidden]`-override rule so the show/hide mechanism is inspectable in DevTools and wins over any UA `[hidden]` default.
* Diagnostic: Click handler wrapped in try/catch and now logs `[NimdaiCara] bubble click, isOpen=…` and `[NimdaiCara] after toggle, panel classes=… computed display=…` so the next failure mode is visible instead of silent.
* Build: JS asset enqueue version bumped to `1.1.5-b20` so browsers with Cloudflare-cached copies of v1.1.4 re-fetch on upgrade.

= 1.1.4 =
* Fix: Recover from a desync where the refresh_token was stored but the settings option's `business_id` was empty (B19). On every front-end page load the plugin now reconciles `business_id` from the `nimdai_cara_connected_business` meta into the settings option when missing. A "Recover connection state" button is also shown on the settings page as a safety net.

= 1.1.3 =
* Fix: Chat panel didn't open on click. Replaced `hidden` attribute with explicit `style.display` + wrapped init in DOMContentLoaded.

= 1.1.2 =
* Fix: Chat panel never closed (CSS `display: flex` overrode HTML `hidden` attribute).
* Fix: Chat send failed cross-origin because `credentials: 'include'` was missing.

= 1.1.1 =
* Fix: OAuth popup form submission was blocked by CORS on the /v1/auth/login fetch. Form now submits naturally; cookies are set on the same-origin form-POST path. Works in all browsers.

= 1.1.0 =
* Initial release with self-serve OAuth Connect flow.


= 1.0.0 =
* Initial release.
