<?php
/**
 * Front-end widget HTML — bubble + panel. JS in assets/js/cara-widget.js
 * hydrates this and handles chat.
 *
 * @var array $s Settings.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<div id="nimdai-cara-root" class="nimdai-cara-position-<?php echo esc_attr( $s['position'] ); ?>" aria-live="polite">
    <button type="button" id="nimdai-cara-bubble" class="nimdai-cara-bubble" aria-label="Open chat with Cara" aria-expanded="false">
        <svg viewBox="0 0 24 24" width="28" height="28" aria-hidden="true">
            <path fill="currentColor" d="M12 3C6.48 3 2 6.94 2 11.8c0 2.62 1.43 4.96 3.69 6.49-.13.5-.45 1.66-.51 1.92-.07.32.18.6.49.5.21-.07 1.66-.83 2.13-1.07 1.36.39 2.79.6 4.2.6 5.52 0 10-3.94 10-8.8S17.52 3 12 3z"/>
        </svg>
    </button>

    <div id="nimdai-cara-panel" class="nimdai-cara-panel" hidden role="dialog" aria-label="Cara chat">
        <header class="nimdai-cara-header">
            <div class="nimdai-cara-header-text">
                <strong>Cara</strong>
                <span class="nimdai-cara-status">Online</span>
            </div>
            <button type="button" class="nimdai-cara-close" aria-label="Close chat">&times;</button>
        </header>

        <div class="nimdai-cara-messages" id="nimdai-cara-messages" role="log">
            <div class="nimdai-cara-msg nimdai-cara-msg-bot">
                <?php echo esc_html( $s['greeting'] ); ?>
            </div>
        </div>

        <form class="nimdai-cara-form" id="nimdai-cara-form">
            <input type="text" id="nimdai-cara-input" class="nimdai-cara-input"
                   placeholder="Type a message…" autocomplete="off" maxlength="2000" required>
            <button type="submit" class="nimdai-cara-send" aria-label="Send">
                <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="currentColor" d="M2 21l21-9L2 3v7l15 2-15 2v7z"/></svg>
            </button>
        </form>
    </div>
</div>
