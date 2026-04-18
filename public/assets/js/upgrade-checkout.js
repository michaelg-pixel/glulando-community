/**
 * glulando - Upgrade Checkout Page v1.1
 *
 * v1.1: + Gruendungsmitglied-Badge mit Anzahl Kaeufe + kumulative Ersparnis
 *         macht Bestandskunden-Vorteil visuell erlebbar.
 *
 * SPA-Route: /upgrade/:feature
 *
 * Flow:
 *  1. User klickt Community-Post-Link (z.B. glulando.de/upgrade/webinars)
 *  2. SPA laedt -> diese Page zeigt kurzen Loading-Screen
 *  3. API-Call an /upgrade-checkout/{feature_key}
 *  4. Auto-Redirect zur passenden Digistore-URL (regulaer oder upgrade)
 */

(function() {
    'use strict';

    try {
        function _esc(s) {
            if (typeof H !== 'undefined' && H.esc) return H.esc(s);
            return String(s || '').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        }

        function _fmt(n) {
            return Number(n || 0).toFixed(2).replace('.', ',');
        }

        function _fmtDate(iso) {
            if (!iso) return '';
            try {
                var d = new Date(iso);
                return d.toLocaleDateString('de-DE', { day: '2-digit', month: 'long', year: 'numeric' });
            } catch (e) { return iso; }
        }

        function _renderLoading(el) {
            el.innerHTML = ''
                + '<div style="min-height:calc(100vh - 100px);display:flex;align-items:center;justify-content:center;padding:16px;">'
                + '<div style="max-width:360px;width:100%;text-align:center;">'
                + '<div style="font-size:48px;margin-bottom:16px;">&#x1F6D2;</div>'
                + '<div style="font-size:18px;font-weight:600;margin-bottom:8px;color:var(--text-primary);">Weiterleitung zum Checkout...</div>'
                + '<div id="upg-status" style="font-size:14px;color:var(--text-secondary);margin-bottom:20px;">Einen Moment, wir pruefen dein Angebot.</div>'
                + '<div class="spinner" style="width:32px;height:32px;border:3px solid var(--border);border-top-color:var(--primary,#6c63ff);border-radius:50%;margin:0 auto;animation:upg-spin .8s linear infinite;"></div>'
                + '</div></div>'
                + '<style>@keyframes upg-spin{to{transform:rotate(360deg)}}</style>';
        }

        function _renderError(el, title, msg, retryFn) {
            var btnHtml = retryFn
                ? '<button class="btn btn-primary" id="upg-retry" style="padding:10px 20px;font-size:14px;">Erneut versuchen</button>'
                : '';
            el.innerHTML = ''
                + '<div style="min-height:calc(100vh - 100px);display:flex;align-items:center;justify-content:center;padding:16px;">'
                + '<div style="max-width:420px;width:100%;text-align:center;">'
                + '<div style="font-size:48px;margin-bottom:16px;">&#x26A0;&#xFE0F;</div>'
                + '<div style="font-size:18px;font-weight:600;margin-bottom:8px;">' + _esc(title) + '</div>'
                + '<div style="font-size:14px;color:var(--text-secondary);margin-bottom:20px;line-height:1.5;">' + _esc(msg) + '</div>'
                + btnHtml
                + '</div></div>';
            if (retryFn) {
                var btn = document.getElementById('upg-retry');
                if (btn) btn.addEventListener('click', retryFn);
            }
        }

        function _renderFoundingBadge(data) {
            if (!data.is_existing_customer) return '';
            var count = Number(data.purchases_count || 0);
            if (count <= 0) return '';

            var sinceTxt = data.member_since
                ? 'Seit ' + _esc(_fmtDate(data.member_since))
                : '';
            var savingsTxt = data.total_savings_eur > 0
                ? '&euro;' + _fmt(data.total_savings_eur) + ' insgesamt gespart'
                : '';

            // Mobile-optimiert: Stats untereinander auf kleinen Screens
            return ''
                + '<div style="background:linear-gradient(135deg,#6366f1,#8b5cf6);border-radius:12px;padding:14px 16px;margin-bottom:16px;color:#fff;">'
                + '<div style="display:flex;align-items:center;gap:8px;margin-bottom:6px;">'
                + '<span style="font-size:20px;">&#x1F3C6;</span>'
                + '<span style="font-size:14px;font-weight:700;">Gruendungsmitglied</span>'
                + '</div>'
                + (sinceTxt ? '<div style="font-size:12px;opacity:.9;">' + sinceTxt + '</div>' : '')
                + '<div style="display:flex;gap:12px;margin-top:8px;flex-wrap:wrap;">'
                + '<div style="flex:1;min-width:100px;"><div style="font-size:20px;font-weight:800;">' + count + '</div>'
                + '<div style="font-size:11px;opacity:.9;">' + (count === 1 ? 'Launch' : 'Launches') + ' gesichert</div></div>'
                + (data.total_savings_eur > 0
                    ? '<div style="flex:1;min-width:100px;"><div style="font-size:20px;font-weight:800;">&euro;' + _fmt(data.total_savings_eur) + '</div>'
                      + '<div style="font-size:11px;opacity:.9;">gespart bisher</div></div>'
                    : '')
                + '</div></div>';
        }

        function _renderPreview(el, data) {
            var isUp    = data.is_upgrade;
            var label   = data.feature_label || 'Angebot';
            var icon    = data.feature_icon || '\u2728';
            var price   = _fmt(data.price_eur);
            var regular = _fmt(data.price_eur_regular);
            var savings = isUp && data.price_eur_regular > data.price_eur
                ? _fmt(data.price_eur_regular - data.price_eur)
                : null;

            var badge = isUp
                ? '<div style="display:inline-block;padding:4px 12px;background:#22c55e;color:#fff;font-size:12px;font-weight:600;border-radius:999px;margin-bottom:12px;">&#x1F48E; Bestandskunden-Preis</div>'
                : '';
            var saveInfo = savings
                ? '<div style="font-size:13px;color:#22c55e;margin-top:4px;font-weight:600;">Du sparst &euro;' + savings + ' bei diesem Kauf</div>'
                : '';
            var strikethrough = (isUp && data.price_eur_regular > data.price_eur)
                ? '<div style="font-size:14px;color:var(--text-tertiary);text-decoration:line-through;">Normalpreis &euro;' + regular + '</div>'
                : '';

            el.innerHTML = ''
                + '<div style="min-height:calc(100vh - 100px);display:flex;align-items:center;justify-content:center;padding:16px;">'
                + '<div style="max-width:420px;width:100%;">'
                + _renderFoundingBadge(data)
                + '<div style="text-align:center;">'
                + badge
                + '<div style="font-size:48px;margin-bottom:12px;">' + _esc(icon) + '</div>'
                + '<div style="font-size:22px;font-weight:700;margin-bottom:16px;color:var(--text-primary);">' + _esc(label) + '</div>'
                + strikethrough
                + '<div style="font-size:36px;font-weight:800;margin-bottom:4px;color:var(--primary,#6c63ff);">&euro;' + price + '</div>'
                + saveInfo
                + '<button class="btn btn-primary" id="upg-go" style="margin-top:24px;padding:14px 32px;font-size:16px;font-weight:600;width:100%;max-width:300px;">Zur sicheren Bezahlung &rarr;</button>'
                + '<div style="margin-top:16px;font-size:11px;color:var(--text-tertiary);">Bezahlung ueber Digistore24. Du wirst weitergeleitet.</div>'
                + '</div></div></div>';

            var btn = document.getElementById('upg-go');
            if (btn) {
                btn.addEventListener('click', function() {
                    btn.disabled = true;
                    btn.textContent = 'Weiterleitung...';
                    window.location.href = data.checkout_url;
                });
            }
        }

        async function PageUpgrade(params, el) {
            if (typeof Layout !== 'undefined' && Layout.setTitle) {
                Layout.setTitle('Angebot sichern');
            }
            _renderLoading(el);

            var featureKey = (params && params.feature) || '';
            if (!featureKey) {
                _renderError(el, 'Link unvollstaendig', 'Der Angebots-Link ist ungueltig. Bitte wende dich an den Support.');
                return;
            }

            try {
                var res = await API.get('/upgrade-checkout/' + encodeURIComponent(featureKey));
                if (!res || !res.checkout_url) {
                    _renderError(el, 'Angebot nicht verfuegbar',
                        'Dieses Angebot kann gerade nicht geladen werden. Bitte versuche es spaeter erneut.',
                        function() { PageUpgrade(params, el); });
                    return;
                }
                _renderPreview(el, res);
            } catch (err) {
                console.warn('[upg] api fehler:', err);
                _renderError(el, 'Fehler beim Laden',
                    'Die Angebots-Details konnten nicht geladen werden.',
                    function() { PageUpgrade(params, el); });
            }
        }

        function _register() {
            if (typeof Router !== 'undefined' && Router.add) {
                Router.add('/upgrade/:feature', PageUpgrade, { auth: true });
            } else {
                setTimeout(_register, 150);
            }
        }
        _register();
    } catch (e) {
        console.warn('[upg] toplevel fehler:', e);
    }
})();
