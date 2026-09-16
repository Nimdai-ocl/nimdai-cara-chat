<?php
/**
 * Top-level Nimdai Integrations admin page (B-sprint).
 *
 * Owns the left-rail "Nimdai Integrations" menu entry (separate from
 * "Nimdai Cara Chat") and a card-list hub. Each card is a registered
 * Nimdai_Integration_Card; the hub iterates and renders. When the URL
 * has ?integration=<slug> the hub dispatches to that card's settings
 * panel.
 *
 * For B-sprint only WooCommerce is registered. Adding a new integration
 * is one new card class + one line in self::register_default_cards().
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Nimdai_Integrations_Page {

    const CAPABILITY = 'manage_options';
    const MENU_SLUG  = 'nimdai-integrations';
    const QUERY_VAR  = 'integration';

    /** @var Nimdai_Integration_Card[] */
    private array $cards = array();

    public function __construct() {
        add_action( 'admin_menu', array( $this, 'add_menu' ) );
        add_action( 'admin_init', array( $this, 'register_cards' ) );
    }

    public function add_menu(): void {
        add_menu_page(
            'Nimdai Integrations',
            'Nimdai Integrations',
            self::CAPABILITY,
            self::MENU_SLUG,
            array( $this, 'render_page' ),
            'dashicons-admin-plugins',
            81  // after Settings (80) and Tools (75-ish)
        );
    }

    /**
     * Hook: every integration card class is instantiated and added to
     * the registry. Each card may register its own wp_ajax_* handlers
     * in its constructor (see Nimdai_WooCommerce).
     */
    public function register_cards(): void {
        $this->register_default_cards();
    }

    private function register_default_cards(): void {
        $this->add_card( new Nimdai_WooCommerce() );
        // B3-sprint: Shopify integration card. Mirrors WC shape.
        $this->add_card( new Nimdai_Shopify() );
    }

    public function add_card( Nimdai_Integration_Card $card ): void {
        $this->cards[ $card->slug() ] = $card;
    }

    /** @return Nimdai_Integration_Card[] */
    public function get_cards(): array {
        return $this->cards;
    }

    public function get_active_slug(): ?string {
        $slug = isset( $_GET[ self::QUERY_VAR ] ) ? sanitize_key( wp_unslash( $_GET[ self::QUERY_VAR ] ) ) : '';
        if ( $slug && isset( $this->cards[ $slug ] ) ) {
            return $slug;
        }
        return null;
    }

    public function render_page(): void {
        $active_slug = $this->get_active_slug();
        ?>
        <div class="wrap">
            <h1>Nimdai Integrations</h1>
            <p class="description">
                Connect Nimdai to your external systems. Each integration is independent — disconnecting one doesn't affect the others.
            </p>

            <?php if ( $active_slug && isset( $this->cards[ $active_slug ] ) ) :
                $card = $this->cards[ $active_slug ];
                $back_url = admin_url( 'admin.php?page=' . self::MENU_SLUG );
                ?>
                <p><a href="<?php echo esc_url( $back_url ); ?>" class="button">&larr; Back to all integrations</a></p>
                <hr/>
                <?php $card->render_settings_panel(); ?>
            <?php else : ?>
                <div class="nimdai-integrations-grid" style="display:flex; flex-wrap:wrap; gap:16px; margin-top:16px;">
                    <?php foreach ( $this->cards as $slug => $card ) :
                        $settings_url = add_query_arg(
                            self::QUERY_VAR,
                            $slug,
                            admin_url( 'admin.php?page=' . self::MENU_SLUG )
                        );
                        $status = $card->status_label();
                        $is_connected = $card->is_connected();
                        ?>
                        <div class="nimdai-integration-tile"
                             style="flex:1 1 300px; min-width:280px; max-width:420px; padding:16px; border:1px solid #c3c4c7; border-radius:4px; background:#fff; box-shadow:0 1px 1px rgba(0,0,0,0.04);">
                            <h2 style="margin-top:0;"><?php echo esc_html( $card->name() ); ?></h2>
                            <p style="color:#50575e;"><?php echo esc_html( $card->description() ); ?></p>
                            <p><strong>Status:</strong> <?php echo esc_html( $status ); ?></p>
                            <p>
                                <a href="<?php echo esc_url( $settings_url ); ?>" class="button button-primary">
                                    <?php echo $is_connected ? 'Manage' : 'Connect'; ?>
                                </a>
                            </p>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if ( empty( $this->cards ) ) : ?>
                    <p>No integrations are registered yet.</p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php
    }
}
