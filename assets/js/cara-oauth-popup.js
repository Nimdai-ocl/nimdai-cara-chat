/**
 * Nimdai OAuth popup orchestrator (B10 / Task 11 / B13).
 *
 * Click "Connect to Nimdai" → opens a popup at /v1/oauth/login (B13).
 * The login page renders a branded email/password form. On success it
 * sets the nimdai_admin_session cookie on api.nimdai.com and redirects
 * to /v1/oauth/authorize, which now reads that cookie and issues an
 * authorization code. /authorize redirects back to the WP admin-ajax
 * callback with ?code=... We poll the popup, extract the code, POST it
 * to our admin-ajax handler which exchanges it for a refresh_token,
 * stores it (hashed) in wp_options, then redirects the parent window
 * back to the settings page with a status flag.
 *
 * Browser-first: if the admin is already logged into api.nimdai.com,
 * the popup just walks straight through /v1/oauth/login (which has no
 * form to fill since they have a valid session cookie).
 *
 * B13 fallback: if Nimdai is too old to have /v1/oauth/login (404), the
 * JS detects this via the popup document title and shows a clear error
 * — admins can't proceed without an updated Nimdai backend.
 */
(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {
    var btn = document.getElementById('nimdai-cara-connect-btn');
    if (!btn) { return; }

    btn.addEventListener('click', function (e) {
      e.preventDefault();

      var apiUrl = btn.dataset.apiUrl || 'https://api.nimdai.com';
      var nonce  = btn.dataset.nonce || '';
      // CSRF-style state: timestamp + random. We don't echo-validate yet
      // (Task 11 scope); left here as the seam for session-fixation defense.
      var state  = btoa(String(Date.now()) + ':' + Math.random().toString(36).slice(2));

      // Build the URL the popup navigates to. B13: target /v1/oauth/login
      // (Nimdai's HTML login form) instead of /v1/oauth/authorize
      // directly. The login page lets the admin authenticate and then
      // redirects to /authorize with a session cookie set, which fixes
      // the "Authorization: Bearer *** required" 401 error from older
      // popup flows where /authorize returned bare JSON to admins who
      // weren't already logged in.
      var redirectUri = window.location.origin
        + '/wp-admin/admin-ajax.php?action=nimdai_cara_callback';

      var authorizeUrl = apiUrl.replace(/\/+$/, '') + '/v1/oauth/login?'
        + 'client_id=nimdai-cara-chat'
        + '&redirect_uri=' + encodeURIComponent(redirectUri)
        + '&scope=widget:embed'
        + '&response_type=code'
        + '&state=' + encodeURIComponent(state);

      var popup = window.open(
        authorizeUrl,
        'nimdai-oauth',
        'width=520,height=720,menubar=no,toolbar=no,location=yes'
      );

      if (!popup || popup.closed || typeof popup.closed === 'undefined') {
        alert('Popup blocked — please allow popups for this site, then click Connect again.');
        return;
      }

      // Disable the button while the popup is open.
      btn.disabled = true;
      btn.textContent = 'Waiting for Nimdai…';

      var pollTimer = null;
      var timeoutTimer = setTimeout(function () {
        if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
        if (popup && !popup.closed) { popup.close(); }
        btn.disabled = false;
        btn.textContent = 'Connect to Nimdai';
        redirectWithStatus('nimdai_oauth_failed=' + encodeURIComponent('Timed out waiting for Nimdai'));
      }, 5 * 60 * 1000); // 5 minutes

      pollTimer = setInterval(function () {
        try {
          if (!popup || popup.closed) {
            clearInterval(pollTimer);
            pollTimer = null;
            clearTimeout(timeoutTimer);
            btn.disabled = false;
            btn.textContent = 'Connect to Nimdai';
            return;
          }

          // B13: detect old-Nimdai 404 fallback. If the popup landed on
          // /v1/oauth/login but the server doesn't have it, the title
          // will contain "Not Found". We can't always read the title
          // (cross-origin), but once the popup is same-origin with
          // itself (it's on api.nimdai.com either way) we can.
          try {
            var title = popup.document && popup.document.title;
            if (title && /not\s*found/i.test(title)) {
              clearInterval(pollTimer);
              pollTimer = null;
              clearTimeout(timeoutTimer);
              try { popup.close(); } catch (_) {}
              btn.disabled = false;
              btn.textContent = 'Connect to Nimdai';
              redirectWithStatus('nimdai_oauth_failed=' + encodeURIComponent(
                'Nimdai is too old to support popup-based OAuth. Please update Nimdai (requires /v1/oauth/login).'
              ));
              return;
            }
          } catch (_) {
            // Cross-origin access — expected until popup navigates back to us.
          }

          var popupUrl = popup.location.href;
          // Wait until the popup has navigated back to our admin-ajax callback.
          if (!popupUrl || popupUrl.indexOf('nimdai_cara_callback') === -1) {
            return;
          }

          // We have the redirect — stop polling and exchange the code.
          clearInterval(pollTimer);
          pollTimer = null;
          clearTimeout(timeoutTimer);

          var u = new URL(popupUrl);
          var code  = u.searchParams.get('code');
          var err   = u.searchParams.get('error');

          if (err) {
            try { popup.close(); } catch (_) {}
            btn.disabled = false;
            btn.textContent = 'Connect to Nimdai';
            redirectWithStatus('nimdai_oauth_failed=' + encodeURIComponent(err));
            return;
          }

          if (!code) {
            try { popup.close(); } catch (_) {}
            btn.disabled = false;
            btn.textContent = 'Connect to Nimdai';
            redirectWithStatus('nimdai_oauth_failed=' + encodeURIComponent('No authorization code in callback URL'));
            return;
          }

          var fd = new FormData();
          fd.append('action', 'nimdai_cara_callback');
          fd.append('nonce',  nonce);
          fd.append('code',   code);
          fd.append('state',  state);

          var ajaxUrl = window.location.origin + '/wp-admin/admin-ajax.php';
          fetch(ajaxUrl, {
            method: 'POST',
            body: fd,
            credentials: 'same-origin'
          })
            .then(function (r) { return r.json(); })
            .then(function (j) {
              try { popup.close(); } catch (_) {}
              btn.disabled = false;
              btn.textContent = 'Connect to Nimdai';
              if (j && j.success) {
                redirectWithStatus('nimdai_connected=1');
              } else {
                var msg = (j && j.data) ? String(j.data) : 'Unknown error';
                redirectWithStatus('nimdai_oauth_failed=' + encodeURIComponent(msg));
              }
            })
            .catch(function (fetchErr) {
              try { popup.close(); } catch (_) {}
              btn.disabled = false;
              btn.textContent = 'Connect to Nimdai';
              redirectWithStatus('nimdai_oauth_failed=' + encodeURIComponent(
                (fetchErr && fetchErr.message) ? fetchErr.message : 'Network error'
              ));
            });
        } catch (_) {
          // Cross-origin until popup navigates back to our origin — expected.
        }
      }, 500);
    });

    function redirectWithStatus(queryString) {
      var url = window.location.pathname + '?page=nimdai-cara-chat';
      if (queryString) { url += '&' + queryString; }
      window.location.href = url;
    }
  });
})();
