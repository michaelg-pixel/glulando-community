/**
 * admin-settings-access-mode.js v1.4 (08.05.2026)
 *
 * v1.4: + Share-Link-Box fuer Paid-Communities. Sobald DS24-ID gespeichert ist,
 *       sieht der Admin zwei dynamische Links zum Bewerben:
 *         1) Beitritts-Link {subdomain}.glulando.de/join (Landingpage mit Buy-Button)
 *         2) DS24-Direkt-Link (springt direkt zur Kasse)
 *       Beide mit Copy-Button.
 * v1.3: Banner verschwindet nach jedem erfolgreichen Speichern.
 * v1.2: BUGFIX Banner /admin/home.
 * v1.1: Stripe-Option entfernt + DS24-Setup-Anleitung.
 *
 * Backend:
 *   GET   /api/v1/admin/plan/access
 *   PATCH /api/v1/admin/plan/access
 */
(function () {
    'use strict';

    var CARD_ID = 'access-mode-card';
    var HINT_ID = 'access-mode-home-hint';
    var DISMISS_KEY = 'gl_access_hint_dismissed';
    var injected = { settings: false, home: false };
    var lastPath = '';

    function loaded() { return typeof API !== 'undefined' && typeof H !== 'undefined' && typeof Toast !== 'undefined'; }

    /* ============================================================
       CARD auf /admin/settings
       ============================================================ */
    async function injectCard() {
        if (injected.settings) return;
        var area = document.getElementById('settings-area');
        if (!area) return;
        if (area.querySelector('.skeleton')) return;
        if (document.getElementById(CARD_ID)) return;
        injected.settings = true;

        var card = document.createElement('div');
        card.className = 'card mt-4';
        card.id = CARD_ID;
        card.innerHTML =
            '<div class="card-header"><h3 style="margin:0">\uD83D\uDD12 Zugangsmodell</h3></div>' +
            '<div class="card-body" id="acc-body">' +
            '<div class="skeleton" style="height:160px"></div>' +
            '</div>';
        area.appendChild(card);

        var data;
        try {
            var res = await API.get('/admin/plan/access');
            data = (res && res.access) || {};
        } catch (e) {
            document.getElementById('acc-body').innerHTML =
                '<div style="color:#ef4444;font-size:13px">Fehler beim Laden: ' + H.esc(e.message || '') + '</div>';
            return;
        }
        renderCard(data);
    }

    function renderCard(d) {
        var body = document.getElementById('acc-body');
        if (!body) return;

        var isPaid = !!d.member_paid_enabled;
        var price = d.member_price_monthly != null ? String(d.member_price_monthly) : '';
        var dsId = d.member_digistore_product_id || '';
        var ipnUrl = location.origin + '/webhooks/digistore24';

        // v1.4: Share-Links nur wenn Paid + DS24-ID gespeichert
        var hasSaved = isPaid && dsId;
        var joinUrl = location.origin + '/join';
        var buyUrl = hasSaved ? ('https://www.digistore24.com/product/' + encodeURIComponent(String(dsId))) : '';

        body.innerHTML =
            '<p style="margin:0 0 14px;font-size:13px;color:var(--text-muted,#64748b);line-height:1.5">' +
            'Lege fest, ob Mitglieder kostenlos beitreten oder vor dem Beitritt einen kostenpflichtigen Plan kaufen m\u00fcssen.' +
            '</p>' +

            '<div style="display:grid;gap:10px;margin-bottom:16px">' +
                modeOption('free', '\uD83C\uDD93', 'Kostenlos', 'Mitglieder treten frei bei. Du verdienst \u00fcber DS24-Affiliate-Empfehlungen der KI-Experten.', !isPaid) +
                modeOption('paid', '\uD83D\uDCB3', 'Kostenpflichtig', 'Mitglieder kaufen \u00fcber Digistore24 vor dem Beitritt. Zugang wird automatisch nach Zahlungseingang aktiviert.', isPaid) +
            '</div>' +

            '<div id="acc-paid-fields" style="display:' + (isPaid ? 'block' : 'none') + ';' +
            'border-top:1px solid var(--border,#e2e8f0);padding-top:14px;margin-top:4px">' +

                '<div style="background:rgba(245,158,11,0.08);border:1px solid rgba(245,158,11,0.25);' +
                'border-radius:10px;padding:12px 14px;margin-bottom:16px;font-size:12px;line-height:1.6;color:var(--text,#0f172a)">' +
                    '<div style="font-weight:700;margin-bottom:6px">\uD83D\uDCDD So richtest du es ein:</div>' +
                    '<ol style="margin:0;padding-left:18px">' +
                        '<li>Erstelle ein Produkt in deinem <a href="https://www.digistore24.com/vendor/products" target="_blank" rel="noopener" style="font-weight:600">DS24-Vendor-Konto</a> mit dem Preis unten.</li>' +
                        '<li>Trage als <b>IPN-URL</b> im DS24-Produkt ein: ' +
                        '<code style="display:inline-block;margin-top:2px;padding:2px 6px;background:var(--bg-secondary,#f1f5f9);border-radius:4px;font-size:11px;word-break:break-all">' + H.esc(ipnUrl) + '</code> ' +
                        '<button class="btn btn-ghost btn-sm acc-copy" data-url="' + H.esc(ipnUrl) + '" style="padding:0 6px;font-size:11px;vertical-align:middle">\uD83D\uDCCB</button></li>' +
                        '<li>Kopiere die <b>Produkt-ID</b> aus DS24 in das Feld unten und speichere.</li>' +
                    '</ol>' +
                '</div>' +

                '<div class="form-group"><label class="form-label" style="font-size:13px">Preis (\u20AC / Monat)</label>' +
                '<input class="form-input" id="acc-price" type="number" min="0" step="0.01" placeholder="29.00" value="' + H.esc(price) + '"></div>' +

                '<div class="form-group"><label class="form-label" style="font-size:13px">Digistore24 Produkt-ID</label>' +
                '<input class="form-input" id="acc-ds-id" placeholder="z.B. 685858" value="' + H.esc(dsId) + '">' +
                '<div style="font-size:11px;color:var(--text-muted,#64748b);margin-top:4px">Findest du in deinem DS24-Vendor-Dashboard unter dem angelegten Produkt.</div></div>' +

                /* v1.4: Share-Link-Box (nur sichtbar wenn gespeichert) */
                (hasSaved ? (
                    '<div style="background:linear-gradient(135deg,rgba(16,185,129,0.08),rgba(59,130,246,0.06));' +
                    'border:1px solid rgba(16,185,129,0.28);border-radius:10px;padding:14px;margin-top:14px">' +
                        '<div style="font-weight:700;font-size:13px;margin-bottom:4px;display:flex;align-items:center;gap:6px">' +
                            '\uD83D\uDD17 Deine Bewerbungs-Links' +
                        '</div>' +
                        '<div style="font-size:12px;color:var(--text-muted,#64748b);margin-bottom:12px;line-height:1.5">' +
                            'Teile diese Links in Social Media, Ads oder E-Mails. K\u00e4ufer landen automatisch im DS24-Checkout, ' +
                            'nach Zahlungseingang erhalten sie Zugang zur Community.' +
                        '</div>' +

                        shareLinkRow('\uD83C\uDFE0 Beitritts-Seite (empfohlen)', joinUrl,
                            'Sch\u00f6ne Landingpage mit Community-Vorschau und Buy-Button.') +

                        shareLinkRow('\u26A1 DS24-Direktlink', buyUrl,
                            'Springt direkt zum Checkout, ohne Zwischenseite.')
                    + '</div>'
                ) : '') +
            '</div>' +

            '<button class="btn btn-primary" id="acc-save" style="width:100%;margin-top:14px">\uD83D\uDCBE Speichern</button>';

        bindCardEvents();
    }

    function modeOption(val, icon, label, desc, active) {
        var bd = active ? 'var(--primary,#3b82f6)' : 'var(--border,#e2e8f0)';
        var bg = active ? 'rgba(59,130,246,0.06)' : 'var(--bg-card,transparent)';
        return '<label class="acc-mode" data-mode="' + val + '" ' +
            'style="display:flex;gap:12px;align-items:flex-start;padding:14px;border:2px solid ' + bd + ';' +
            'border-radius:10px;background:' + bg + ';cursor:pointer;transition:all .15s">' +
            '<input type="radio" name="acc-mode" value="' + val + '"' + (active ? ' checked' : '') + ' ' +
            'style="margin-top:2px;flex-shrink:0;accent-color:var(--primary,#3b82f6)">' +
            '<div style="flex:1;min-width:0">' +
                '<div style="font-weight:600;font-size:14px;margin-bottom:2px">' + icon + ' ' + label + '</div>' +
                '<div style="font-size:12px;color:var(--text-muted,#64748b);line-height:1.5">' + desc + '</div>' +
            '</div></label>';
    }

    /* v1.4: Hilfs-Renderer fuer Share-Link-Zeile */
    function shareLinkRow(title, url, desc) {
        return '<div style="background:var(--bg-card,#fff);border:1px solid var(--border,#e2e8f0);' +
            'border-radius:8px;padding:10px 12px;margin-bottom:8px">' +
            '<div style="font-size:12px;font-weight:600;margin-bottom:2px">' + title + '</div>' +
            '<div style="font-size:11px;color:var(--text-muted,#64748b);margin-bottom:8px;line-height:1.4">' + desc + '</div>' +
            '<div style="display:flex;gap:6px;align-items:center">' +
                '<code style="flex:1;min-width:0;font-size:11px;background:var(--bg-secondary,#f1f5f9);' +
                'padding:6px 8px;border-radius:6px;word-break:break-all;line-height:1.4">' + H.esc(url) + '</code>' +
                '<button class="btn btn-secondary btn-sm acc-copy" data-url="' + H.esc(url) + '" ' +
                'style="flex-shrink:0;padding:6px 10px;font-size:12px">\uD83D\uDCCB Kopieren</button>' +
                '<a href="' + H.esc(url) + '" target="_blank" rel="noopener" class="btn btn-ghost btn-sm" ' +
                'style="flex-shrink:0;padding:6px 8px;font-size:12px" title="\u00d6ffnen">\u2197</a>' +
            '</div>' +
        '</div>';
    }

    function bindCardEvents() {
        document.querySelectorAll('.acc-mode').forEach(function (el) {
            el.addEventListener('click', function () {
                var mode = el.dataset.mode;
                document.querySelectorAll('.acc-mode').forEach(function (e) {
                    var on = e.dataset.mode === mode;
                    e.style.borderColor = on ? 'var(--primary,#3b82f6)' : 'var(--border,#e2e8f0)';
                    e.style.background = on ? 'rgba(59,130,246,0.06)' : 'var(--bg-card,transparent)';
                    var inp = e.querySelector('input'); if (inp) inp.checked = on;
                });
                document.getElementById('acc-paid-fields').style.display = mode === 'paid' ? 'block' : 'none';
            });
        });

        document.querySelectorAll('.acc-copy').forEach(function (b) {
            b.addEventListener('click', function () {
                if (navigator.clipboard) navigator.clipboard.writeText(b.dataset.url);
                Toast.success('Link kopiert!');
            });
        });

        document.getElementById('acc-save').addEventListener('click', saveAccess);
    }

    async function saveAccess() {
        var btn = document.getElementById('acc-save');
        var modeEl = document.querySelector('input[name="acc-mode"]:checked');
        var paid = modeEl && modeEl.value === 'paid';

        var payload = { member_paid_enabled: paid };
        if (paid) {
            var priceVal = parseFloat(document.getElementById('acc-price').value);
            if (!priceVal || priceVal <= 0) { Toast.error('Bitte einen g\u00fcltigen Preis eingeben.'); return; }
            var dsId = document.getElementById('acc-ds-id').value.trim();
            if (!dsId) { Toast.error('DS24-Produkt-ID erforderlich.'); return; }
            payload.member_price_monthly = priceVal;
            payload.member_payment_provider = 'digistore24';
            payload.member_digistore_product_id = dsId;
        }

        btn.disabled = true; btn.textContent = '\u23F3 Speichern...';
        try {
            await API.patch('/admin/plan/access', payload);
            Toast.success(paid ? 'Kostenpflichtige Community gespeichert!' : 'Kostenlose Community gespeichert!');
            try { localStorage.setItem(DISMISS_KEY, '1'); } catch (e) {}
            var existing = document.getElementById(HINT_ID); if (existing) existing.remove();

            // v1.4: Card neu rendern damit Share-Links sofort sichtbar werden
            renderCard({
                member_paid_enabled: payload.member_paid_enabled,
                member_price_monthly: payload.member_price_monthly,
                member_digistore_product_id: payload.member_digistore_product_id
            });
        } catch (e) {
            Toast.error(e.message || 'Fehler beim Speichern');
            btn.disabled = false; btn.textContent = '\uD83D\uDCBE Speichern';
        }
    }

    /* ============================================================
       HINT-BANNER auf /admin/home
       ============================================================ */
    async function injectHomeHint() {
        if (injected.home) return;
        try {
            if (localStorage.getItem(DISMISS_KEY) === '1') return;
        } catch (e) {}
        if (document.getElementById(HINT_ID)) return;

        var host = document.querySelector('.admin-home, #admin-home, .page-content, .app-content, .main-content, #app, main');
        if (!host) return;

        var data;
        try {
            var res = await API.get('/admin/plan/access');
            data = (res && res.access) || {};
        } catch (e) { return; }

        if (data.member_paid_enabled) return;
        injected.home = true;

        var hint = document.createElement('div');
        hint.id = HINT_ID;
        hint.style.cssText =
            'margin:12px 0;padding:12px 14px;border-radius:10px;' +
            'background:linear-gradient(135deg,rgba(59,130,246,0.08),rgba(99,102,241,0.08));' +
            'border:1px solid rgba(59,130,246,0.25);display:flex;gap:10px;align-items:flex-start;' +
            'font-size:13px;line-height:1.5;color:var(--text,#0f172a)';
        hint.innerHTML =
            '<span style="font-size:18px;line-height:1;flex-shrink:0">\uD83D\uDD12</span>' +
            '<div style="flex:1;min-width:0">' +
                '<strong>Zugangsmodell festlegen</strong><br>' +
                '<span style="color:var(--text-muted,#64748b)">Soll deine Community kostenlos sein oder Geld kosten? ' +
                '<a href="/admin/settings" data-link style="font-weight:600;color:var(--primary,#3b82f6)">Jetzt einrichten \u2192</a></span>' +
            '</div>' +
            '<button id="acc-hint-x" aria-label="Schliessen" ' +
            'style="background:transparent;border:0;font-size:18px;color:var(--text-muted,#64748b);cursor:pointer;padding:0 4px;flex-shrink:0">\u00D7</button>';

        host.insertBefore(hint, host.firstChild);

        document.getElementById('acc-hint-x').addEventListener('click', function () {
            try { localStorage.setItem(DISMISS_KEY, '1'); } catch (e) {}
            hint.remove();
        });
    }

    /* ============================================================
       Polling-Loop (500ms)
       ============================================================ */
    function tick() {
        if (!loaded()) return;
        var p = location.pathname;
        if (p !== lastPath) {
            lastPath = p;
            injected.settings = false;
            injected.home = false;
        }
        if (p === '/admin/settings') injectCard();
        else if (p === '/admin/home' || p === '/admin' || p === '/admin/') injectHomeHint();
    }

    setInterval(tick, 500);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', tick);
    } else {
        tick();
    }

    console.log('[AccessMode] v1.4 loaded');
})();
