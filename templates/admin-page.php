<?php
/**
 * Admin settings page template.
 *
 * @var array $s Settings.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$connected = ! empty( $s['business_id'] ) && Nimdai_OAuth::has_refresh_token();
$conn_meta = Nimdai_OAuth::get_connection_meta();
$api_url   = ! empty( $s['api_url'] ) ? $s['api_url'] : 'https://api.nimdai.com';
?>
<div class="wrap">
    <h1>Nimdai Cara Chat</h1>
    <p style="max-width:760px;">
        Embed the Nimdai Cara AI assistant on your site. Cara greets visitors, answers
        frequently asked questions, and routes complex questions to the right person on your team.
    </p>

    <?php if ( $connected ) : ?>
        <div class="nimdai-cara-connection-card notice notice-success inline" style="max-width:760px;padding:16px 20px;border-left:4px solid #46b450;background:#f7fff7;">
            <h2 style="margin-top:0;">✓ Connected to Nimdai</h2>
            <p>
                Connected as business
                <code><?php echo esc_html( $s['business_id'] ); ?></code>
                (scope: <code><?php echo esc_html( $conn_meta['scope'] ?? 'widget:embed' ); ?></code>).
            </p>
            <?php if ( ! empty( $conn_meta['connected_at'] ) ) : ?>
                <p style="color:#50575e;font-size:13px;margin-bottom:8px;">
                    Connected <?php echo esc_html( human_time_diff( $conn_meta['connected_at'], time() ) ); ?> ago.
                </p>
            <?php endif; ?>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-top:8px;">
                <input type="hidden" name="action" value="nimdai_cara_disconnect">
                <?php wp_nonce_field( 'nimdai_cara_disconnect' ); ?>
                <?php submit_button( 'Disconnect', 'secondary', 'submit', false ); ?>
            </form>
        </div>
    <?php else : ?>
        <?php
        // B19: if the settings option is empty but CONNECTED_META has a
        // business_id, surface that as a desync warning with a one-click
        // "Recover connection state" button. The front-end self-heal
        // runs on every page load, so this is a safety net.
        $has_meta = is_array( $conn_meta ) && ! empty( $conn_meta['business_id'] );
        ?>
        <?php if ( $has_meta ) : ?>
            <div class="notice notice-warning inline" style="max-width:760px;padding:16px 20px;border-left:4px solid #ffb900;background:#fffaf0;">
                <h2 style="margin-top:0;">Connection state desync detected</h2>
                <p>
                    The plugin has a stored refresh_token and connection metadata
                    (business <code><?php echo esc_html( $conn_meta['business_id'] ); ?></code>),
                    but the settings option is missing the <code>business_id</code>.
                    The front-end widget won't initialize until this is fixed.
                </p>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:8px;">
                    <input type="hidden" name="action" value="nimdai_cara_recover">
                    <?php wp_nonce_field( 'nimdai_cara_recover' ); ?>
                    <?php submit_button( 'Recover connection state', 'secondary', 'submit', false ); ?>
                </form>
            </div>
        <?php endif; ?>
        <div class="nimdai-cara-connection-card notice notice-warning inline" style="max-width:760px;padding:16px 20px;border-left:4px solid #ffb900;background:#fffaf0;">
            <h2 style="margin-top:0;">Connect to Nimdai</h2>
            <p>
                Click below to connect this WordPress site to your Nimdai tenant. A popup will
                open; log in with your Nimdai admin credentials if you're not already logged in.
            </p>
            <p>
                <button id="nimdai-cara-connect-btn" class="button button-primary"
                        data-api-url="<?php echo esc_attr( $api_url ); ?>"
                        data-nonce="<?php echo esc_attr( wp_create_nonce( 'nimdai_cara_oauth' ) ); ?>">
                    Connect to Nimdai
                </button>
            </p>
            <p class="description" style="margin-top:12px;">
                Callback URL (must be registered for client_id
                <code>nimdai-cara-chat</code> in Nimdai):
                <code style="user-select:all"><?php echo esc_html( Nimdai_OAuth::get_redirect_uri() ); ?></code>
            </p>
        </div>
    <?php endif; ?>

    <form method="post" action="options.php" style="max-width:760px;margin-top:24px;">
        <?php settings_fields( 'nimdai_cara_settings_group' ); ?>

        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="nimdai-enabled">Enable widget</label></th>
                <td>
                    <label>
                        <input type="checkbox" id="nimdai-enabled" name="<?php echo esc_attr( NIMDAI_CARA_OPTION_KEY ); ?>[enabled]" value="1" <?php checked( $s['enabled'], 1 ); ?>>
                        Show Cara on every front-end page
                    </label>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="nimdai-api-url">Nimdai API URL</label></th>
                <td>
                    <input type="url" id="nimdai-api-url" class="regular-text"
                        name="<?php echo esc_attr( NIMDAI_CARA_OPTION_KEY ); ?>[api_url]"
                        value="<?php echo esc_attr( $s['api_url'] ); ?>" placeholder="https://api.nimdai.com">
                    <p class="description">Public URL of your Nimdai deployment. Use <code>https://api.nimdai.com</code> for the hosted service, or your local Nimdai dev container URL if you run the platform yourself.</p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="nimdai-persona">Persona</label></th>
                <td>
                    <select id="nimdai-persona" name="<?php echo esc_attr( NIMDAI_CARA_OPTION_KEY ); ?>[persona]">
                        <?php foreach ( array( 'cara' => 'Cara — Greeting & FAQ', 'hugo' => 'Hugo — Support', 'seren' => 'Seren — Sales', 'kai' => 'Kai — Knowledge', 'otto' => 'Otto — Operations' ) as $p => $label ) : ?>
                            <option value="<?php echo esc_attr( $p ); ?>" <?php selected( $s['persona'], $p ); ?>><?php echo esc_html( $label ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="nimdai-greeting">Greeting message</label></th>
                <td>
                    <textarea id="nimdai-greeting" class="large-text" rows="2"
                        name="<?php echo esc_attr( NIMDAI_CARA_OPTION_KEY ); ?>[greeting]"><?php echo esc_textarea( $s['greeting'] ); ?></textarea>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="nimdai-theme-color">Theme color</label></th>
                <td>
                    <input type="color" id="nimdai-theme-color"
                        name="<?php echo esc_attr( NIMDAI_CARA_OPTION_KEY ); ?>[theme_color]"
                        value="<?php echo esc_attr( $s['theme_color'] ); ?>">
                    <code style="margin-left:8px;"><?php echo esc_html( $s['theme_color'] ); ?></code>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="nimdai-position">Position</label></th>
                <td>
                    <select id="nimdai-position" name="<?php echo esc_attr( NIMDAI_CARA_OPTION_KEY ); ?>[position]">
                        <?php foreach ( array( 'bottom-right' => 'Bottom right', 'bottom-left' => 'Bottom left', 'top-right' => 'Top right', 'top-left' => 'Top left' ) as $p => $label ) : ?>
                            <option value="<?php echo esc_attr( $p ); ?>" <?php selected( $s['position'], $p ); ?>><?php echo esc_html( $label ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </td>
            </tr>
        </table>

        <?php submit_button( 'Save settings' ); ?>
    </form>

    <?php if ( $connected ) : ?>
    <hr style="margin:32px 0;">

    <h2>Test connection</h2>
    <p>Pings your Nimdai API and confirms the <code>business_id</code> resolves.</p>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:24px;">
        <input type="hidden" name="action" value="nimdai_cara_verify">
        <?php wp_nonce_field( 'nimdai_cara_verify' ); ?>
        <?php submit_button( 'Verify connection', 'secondary', 'submit', false ); ?>
    </form>
    <?php endif; ?>

    <h2>Shortcode (optional)</h2>
    <p>To embed the bubble only on specific pages, disable the global setting above and use:</p>
    <p><code>[nimdai_cara_chat]</code></p>
</div>
