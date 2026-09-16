<?php
/**
 * Integration card contract (B-sprint).
 *
 * Each integration (WooCommerce, Shopify, ...) ships a card class
 * implementing this interface. The hub page iterates registered cards
 * and renders them as clickable cards + their settings panel.
 *
 * Adding a new integration is one new file + one line in
 * Nimdai_Integrations_Page::register_cards() — no hub-page changes.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

interface Nimdai_Integration_Card {

    /** Human name ("WooCommerce"). */
    public function name(): string;

    /** Slug used in URLs + storage ("woocommerce"). */
    public function slug(): string;

    /** One-line marketing description. */
    public function description(): string;

    /** True if the admin has finished the connect flow successfully. */
    public function is_connected(): bool;

    /** Short status label for the card tile (e.g. "✓ Connected as X"). */
    public function status_label(): string;

    /** Echo the card's settings panel HTML (form or connected state). */
    public function render_settings_panel(): void;
}
