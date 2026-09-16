# Changelog

All notable changes to the Nimdai Cara Chat WordPress plugin are documented
in this file. Versions follow [Semantic Versioning](https://semver.org/).

## [1.3.0] - 2026-09-16

### Added
- Concierge-facing install URL: published on
  https://github.com/Nimdai-ocl/nimdai-cara-chat/releases so admins can
  download a stable zip version.

### Changed
- Plugin is now distributed via GitHub Releases. The in-monorepo copy
  at `nimdai-v2/nimdai-wordpress-plugin/nimdai-cara-chat/` is kept in
  sync but is no longer the canonical distribution.

## [1.3.0] - 2026-08-27

### Added
- Markdown rendering for bot replies (bold, italics, lists, clickable
  URLs) with safe-HTML sanitisation. Clickable URLs in the chat panel
  now actually navigate when clicked.
- Integrations hub: Settings → Nimdai Cara Chat → Integrations shows
  Shopify + WooCommerce connector cards with one-click connect.
- WooCommerce card renders recent orders, low-stock alerts, and product
  search via the WC connector.

### Changed
- Widget init script uses CSS class toggling instead of inline style
  for bulletproof panel open/close. No console.log noise in production.

## [1.1.x] - 2026-07-xx

### Added
- Self-serve OAuth Connect: "Connect to Nimdai" button replaces manual
  Business ID + widget token fields. Opens popup at
  `https://api.nimdai.com/v1/oauth/authorize`, exchanges auth code for
  hashed refresh token stored in `wp_options`. No long-lived secrets
  in plaintext.

## [1.0.x] - 2026-06-xx

### Added
- Initial release. Renders a floating chat bubble on every WP page,
  sends visitor messages to Nimdai's `/v1/widget/chat` endpoint,
  displays Cara's reply, persists chat history in visitor `localStorage`.