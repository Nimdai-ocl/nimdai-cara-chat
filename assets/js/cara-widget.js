/*!
 * Nimdai Cara Chat Widget — vanilla JS client.
 * Reads config from window.NimdaiCara (set by wp_localize_script).
 */
(function () {
    'use strict';

    function init() {
        if (window.NimdaiCaraBooted) return;
        window.NimdaiCaraBooted = true;

        var cfg = window.NimdaiCara || {};
        if (!cfg.apiUrl || !cfg.businessId) return;

        var root    = document.getElementById('nimdai-cara-root');
        if (!root) return;
        var bubble  = document.getElementById('nimdai-cara-bubble');
        var panel   = document.getElementById('nimdai-cara-panel');
        var close   = panel ? panel.querySelector('.nimdai-cara-close') : null;
        var msgs    = document.getElementById('nimdai-cara-messages');
        var form    = document.getElementById('nimdai-cara-form');
        var input   = document.getElementById('nimdai-cara-input');
        var send    = form ? form.querySelector('.nimdai-cara-send') : null;

        if (!bubble || !panel || !msgs || !form || !input || !send) return;

        // Apply theme color via CSS variable on root
        if (cfg.themeColor) {
            root.style.setProperty('--nimdai-cara-primary', cfg.themeColor);
            root.style.setProperty('--nimdai-cara-primary-hover', shade(cfg.themeColor, -10));
        }

        var conversationId = null;
        var history = loadHistory();

        function loadHistory() {
            try {
                var raw = localStorage.getItem(historyKey());
                return raw ? JSON.parse(raw) : [];
            } catch (e) { return []; }
        }
        function saveHistory() {
            try {
                // Keep last 50 messages only
                if (history.length > 50) history = history.slice(-50);
                localStorage.setItem(historyKey(), JSON.stringify(history));
            } catch (e) {}
        }
        function historyKey() {
            return 'nimdai_cara_history_' + cfg.businessId + '_' + cfg.persona;
        }

        function renderHistory() {
            if (!history.length) return;
            msgs.innerHTML = '';
            if (cfg.greeting) {
                appendMsg('bot', cfg.greeting);
            }
            history.forEach(function (m) { appendMsg(m.role === 'user' ? 'user' : 'bot', m.content, false); });
        }

        // B20: Show/hide via a CSS class instead of inline style.display.
        // Class is inspectable in DevTools and wins over CSS rules that set
        // display:flex via the UA [hidden] fallback. See cara-widget.css for
        // the corresponding `.nimdai-cara-panel.nimdai-cara-open` rule.
        function open() {
            panel.classList.add('nimdai-cara-open');
            panel.setAttribute('data-mobile-open', '1');
            bubble.setAttribute('aria-expanded', 'true');
            renderHistory();
            scrollBottom();
            try { input.focus(); } catch (e) { /* focus can fail silently */ }
        }
        function closePanel() {
            panel.classList.remove('nimdai-cara-open');
            panel.removeAttribute('data-mobile-open');
            bubble.setAttribute('aria-expanded', 'false');
        }
        function isOpen() { return panel.classList.contains('nimdai-cara-open'); }

        bubble.addEventListener('click', function () {
            if (isOpen()) {
                closePanel();
            } else {
                open();
            }
        });
        if (close) close.addEventListener('click', closePanel);

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var text = (input.value || '').trim();
            if (!text) return;
            // Refresh the nimdai_session cookie first (in-flight), then send.
            // This ensures the cookie is fresh for the chat POST below.
            var p = refreshSessionCookie();
            if (p && typeof p.then === 'function') {
                p.then(function () { sendMessage(text); });
            } else {
                sendMessage(text);
            }
        });

        /**
         * Refresh the nimdai_session cookie by POSTing the raw refresh_token
         * to /v1/oauth/session-bootstrap. The cookie's HttpOnly + SameSite=lax
         * attrs are set by Nimdai on its own origin (api.nimdai.com), so the
         * browser will then auto-send it with subsequent /v1/widget/chat calls.
         *
         * Resolves (no value) when done — caller should not wait on the cookie
         * value, just on "the request completed". Failures are non-fatal: chat
         * still works via the back-compat open /v1/widget/chat path.
         */
        function refreshSessionCookie() {
            if (!cfg.refreshToken || !cfg.apiUrl) {
                return Promise.resolve();
            }
            var url = cfg.apiUrl.replace(/\/$/, '') + '/v1/oauth/session-bootstrap';
            // Use fetch with credentials:'include' so the browser accepts and
            // stores the Set-Cookie response. crossorigin:true is implied when
            // the request URL is a different origin from the page.
            return fetch(url, {
                method: 'POST',
                credentials: 'include',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({ refresh_token: cfg.refreshToken })
            }).then(function (r) {
                if (r.ok) return r.json();
                if (r.status === 401) {
                    // Refresh token revoked or expired server-side. Surface to
                    // admin via console; user-facing UI is unaffected (chat
                    // still works via the open /v1/widget/chat path until the
                    // admin re-connects).
                    if (window.console && console.warn) {
                        console.warn('Nimdai session bootstrap: refresh token rejected (401). The WP admin will need to reconnect under Settings → Nimdai Cara Chat.');
                    }
                    return null;
                }
                return null;
            }).catch(function (e) {
                if (window.console && console.warn) {
                    console.warn('Nimdai session bootstrap failed:', e && e.message ? e.message : e);
                }
                return null;
            });
        }

        function sendMessage(text) {
            appendMsg('user', text);
            history.push({ role: 'user', content: text, ts: Date.now() });
            saveHistory();
            input.value = '';
            send.disabled = true;

            var typing = document.createElement('div');
            typing.className = 'nimdai-cara-typing';
            typing.textContent = 'Cara is thinking';
            msgs.appendChild(typing);
            scrollBottom();

            var endpoint = cfg.apiUrl.replace(/\/$/, '') + '/v1/widget/chat';

            fetch(endpoint, {
                method: 'POST',
                // credentials: 'include' so the browser sends the nimdai_session
                // cookie that /v1/oauth/session-bootstrap set. Without it, cross-origin
                // requests refuse to attach cookies and the chat 401s / fails entirely.
                credentials: 'include',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    business_id:     cfg.businessId,
                    persona:         cfg.persona,
                    message:         text,
                    conversation_id: conversationId
                })
            })
            .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
            .then(function (resp) {
                typing.remove();
                send.disabled = false;
                if (!resp.ok) {
                    var err = (resp.data && resp.data.detail) ? resp.data.detail : ('HTTP ' + resp.ok);
                    appendMsg('error', 'Sorry, something went wrong: ' + err);
                    return;
                }
                var reply = resp.data.response || '';
                conversationId = resp.data.conversation_id || conversationId;
                appendMsg('bot', reply);
                history.push({ role: 'assistant', content: reply, ts: Date.now() });
                saveHistory();
                input.focus();
            })
            .catch(function (err) {
                typing.remove();
                send.disabled = false;
                appendMsg('error', 'Network error: ' + (err.message || err));
            });
        }

        function appendMsg(role, text, scroll) {
            if (scroll === undefined) scroll = true;
            var div = document.createElement('div');
            div.className = 'nimdai-cara-msg nimdai-cara-msg-' + role;
            if (role === 'bot') {
                // Bot messages: markdown-rendered with clickable links + basic formatting
                div.innerHTML = renderMarkdown(text);
            } else {
                // User messages: stay plain text (humans typed them; rendering
                // as HTML would let them inject fake <a> tags or fake styling
                // into their own bubble, which is confusing even though we
                // already escape below — better to keep them visually
                // unambiguous).
                div.textContent = text;
            }
            msgs.appendChild(div);
            if (scroll) scrollBottom();
        }

        /**
         * Minimal XSS-safe markdown → HTML renderer.
         *
         * Strategy: HTML-escape FIRST, then apply markdown transformations on
         * the escaped string. Only `<a>`, `<em>`, `<strong>`, `<code>`, `<p>`,
         * `<br>`, `<ul>`, `<ol>`, `<li>`, `<h3>` tags are emitted — never any
         * raw user content. This keeps the widget's bot bubble as safe as the
         * user bubble (which already uses textContent).
         *
         * Supported syntax:
         *   - URLs (http://, https://) → clickable <a target="_blank">
         *   - **bold**                 → <strong>
         *   - *italic* / _italic_      → <em>
         *   - `inline code`            → <code>
         *   - - item / * item          → <ul><li>
         *   - 1. item                  → <ol><li>
         *   - ### Heading              → <h3> (smaller than #/## for chat)
         *   - blank-line breaks        → <p>…</p>
         *   - single newline           → <br> within a paragraph
         */
        function escapeHtml(s) {
            return s.replace(/[&<>"']/g, function (c) {
                return ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c];
            });
        }

        function renderMarkdown(text) {
            if (text === null || text === undefined) text = '';
            // 1. Escape HTML FIRST so any <script> or attribute injection in the
            //    raw bot reply becomes harmless entities.
            var safe = escapeHtml(String(text));

            var html = safe;

            // Headings — ### only (## / # would be too big inside a chat bubble).
            // Must run before bold/italic to keep the # out of the URL regex's way.
            html = html.replace(/^###\s+(.+)$/gm, '<h3 class="nimdai-cara-h3">$1</h3>');

            // Bold (**text**) — non-greedy, doesn't cross newlines.
            html = html.replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>');

            // Italic (*text* or _text_) — anchored to word boundary-ish so we
            // don't catch asterisks inside snake_case identifiers. Anchored to
            // start-or-non-* on the left and not-* on the right, with a
            // negative lookahead to avoid the ** case.
            html = html.replace(/(^|[^*\w])\*([^*\s][^*\n]*?)\*(?!\*)/g, '$1<em>$2</em>');
            html = html.replace(/(^|[^_\w])_([^_\s][^_\n]*?)_(?!_)/g,           '$1<em>$2</em>');

            // Inline code (`text`) — before URL linkification so backticks
            // around a URL render as code, not as a link.
            html = html.replace(/`([^`\n]+)`/g, '<code class="nimdai-cara-code">$1</code>');

            // Auto-link http(s) URLs. After escape, the angle-brackets that
            // could appear in markdown URLs are already entities — use a relaxed
            // character class that excludes spaces and the entities themselves.
            html = html.replace(
                /(https?:\/\/[^\s<]+)/g,
                '<a href="$1" target="_blank" rel="noopener noreferrer" class="nimdai-cara-link">$1</a>'
            );

            // Lists — process line-by-line. Group consecutive `- `, `* `, or
            // `N. ` lines into a single <ul>/<ol>. Other lines pass through
            // untouched (we'll paragraph-wrap them below).
            var lines = html.split('\n');
            var out = [];
            var inList = null; // null | 'ul' | 'ol'
            for (var i = 0; i < lines.length; i++) {
                var line = lines[i];
                var ulMatch = line.match(/^\s*[-*]\s+(.+)$/);
                var olMatch = line.match(/^\s*\d+\.\s+(.+)$/);
                if (ulMatch) {
                    if (inList !== 'ul') {
                        if (inList) out.push('</' + inList + '>');
                        out.push('<ul class="nimdai-cara-list">');
                        inList = 'ul';
                    }
                    out.push('<li>' + ulMatch[1] + '</li>');
                } else if (olMatch) {
                    if (inList !== 'ol') {
                        if (inList) out.push('</' + inList + '>');
                        out.push('<ol class="nimdai-cara-list">');
                        inList = 'ol';
                    }
                    out.push('<li>' + olMatch[1] + '</li>');
                } else {
                    if (inList) {
                        out.push('</' + inList + '>');
                        inList = null;
                    }
                    out.push(line);
                }
            }
            if (inList) out.push('</' + inList + '>');
            html = out.join('\n');

            // Paragraphs — wrap double-newline-separated blocks in <p>.
            // Single newlines become <br> (but only inside paragraphs; block
            // elements already stand on their own).
            html = html.replace(/\n{2,}/g, '</p>\n<p>');
            html = '<p>' + html + '</p>';

            // Drop empty paragraphs created by leading/trailing blank lines.
            html = html.replace(/<p>\s*<\/p>/g, '');

            // Don't wrap block-level elements (<ul>, <ol>, <h3>) in <p>.
            html = html.replace(/<p>(<(?:ul|ol|h3)[^>]*>)/g, '$1');
            html = html.replace(/(<\/(?:ul|ol|h3)>)<\/p>/g, '$1');

            // Single newlines inside paragraphs → <br>.
            html = html.replace(/\n/g, '<br>');

            return html;
        }

        function scrollBottom() {
            msgs.scrollTop = msgs.scrollHeight;
        }

        // Tiny color shade util — only used when admin sets theme_color
        function shade(hex, percent) {
            try {
                var h = hex.replace('#', '');
                if (h.length === 3) h = h.split('').map(function (c) { return c + c; }).join('');
                var n = parseInt(h, 16);
                var r = Math.max(0, Math.min(255, ((n >> 16) & 0xff) + percent));
                var g = Math.max(0, Math.min(255, ((n >> 8)  & 0xff) + percent));
                var b = Math.max(0, Math.min(255, ( n        & 0xff) + percent));
                return '#' + ((r << 16) | (g << 8) | b).toString(16).padStart(6, '0');
            } catch (e) { return hex; }
        }
    }

    // DOMContentLoaded guard — script may load before DOM is parsed
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        // DOM already ready (e.g. script loaded after DOMContentLoaded fired)
        init();
    }
})();
