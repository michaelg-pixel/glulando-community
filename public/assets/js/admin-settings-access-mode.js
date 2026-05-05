/**
 * admin-settings-access-mode.js v1.0 (05.05.2026)
 *
 * Zugangsmodell-Card auf /admin/settings (3. Card unter Allgemein + KI-Coach)
 * + dismissible Hinweis-Banner auf /admin/home wenn noch nicht konfiguriert.
 *
 * Backend:
 *   GET   /api/v1/admin/plan/access
 *   PATCH /api/v1/admin/plan/access
 *
 * DB: webapp_access_settings.member_paid_enabled / member_price_monthly /
 *     member_payment_provider / member_digistore_product_id / member_stripe_price_id
 *
 * Mobile-first. Verwendet vorhandene CSS-Variablen.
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
        // Warten bis Skeleton weg ist (lite-patch hat geladen)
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
        var provider = d.member_payment_provider || 'digistore24';
        var dsId = d.member_digistore_product_id || '';
        var stripeId = d.member_stripe_price_id || '';

        body.innerHTML =
            '<p style="margin:0 0 14px;font-size:13px;color:var(--text-muted,#64748b);line-height:1.5">' +
            'Lege fest, ob Mitglieder kostenlos beitreten oder vor dem Beitritt einen kostenpflichtigen Plan kaufen m\u00fcssen.' +
            '</p>' +

            /* Mode-Switch — als 2 stapelbare Cards (mobile-first) */
            '<div style="display:grid;gap:10px;margin-bottom:16px">' +
                modeOption('free', '\uD83C\uDD93', 'Kostenlos', 'Mitglieder treten frei bei. Du verdienst \u00fcber DS24-Affiliate-Empfehlungen der KI-Experten.', !isPaid) +
                modeOption('paid', '\uD83D\uDCB3', 'Kostenpflichtig', 'Mitglieder kaufen einen Plan via Stripe oder Digistore24, bevor sie Zugang erhalten.', isPaid) +
            '</div>' +

            /* Paid-Detail-Felder */
            '<div id="acc-paid-fields" style="display:' + (isPaid ? 'block' : 'none') + ';' +
            'border-top:1px solid var(--border,#e2e8f0);padding-top:14px;margin-top:4px">' +
                '<div class="form-group"><label class="form-label" style="font-size:13px">Preis (\u20AC / Monat)</label>' +
                '<input class="form-input" id="acc-price" type="number" min="0" step="0.01" placeholder="29.00" value="' + H.esc(price) + '"></div>' +

                '<div class="form-group"><label class="form-label" style="font-size:13px">Zahlungsanbieter</label>' +
                '<select class="form-input" id="acc-provider">' +
                    '<option value="digistore24"' + (provider === 'digistore24' ? ' selected' : '') + '>Digistore24</option>' +
                    '<option value="stripe"' + (provider === 'stripe' ? ' selected' : '') + '>Stripe</option>' +
                '</select></div>' +

                '<div class="form-group" id="acc-ds-wrap" style="display:' + (provider === 'digistore24' ? 'block' : 'none') + '">' +
                '<label class="form-label" style="font-size:13px">Digistore24 Produkt-ID</label>' +
                '<input class="form-input" id="acc-ds-id" placeholder="z.B. 685858" value="' + H.esc(dsId) + '">' +
                '<div style="font-size:11px;color:var(--text-muted,#64748b);margin-top:4px">Lege das Produkt in deinem DS24-Konto an und trage die ID ein.</div></div>' +

                '<div class="form-group" id="acc-stripe-wrap" style="display:' + (provider === 'stripe' ? 'block' : 'none') + '">' +
                '<label class="form-label" style="font-size:13px">Stripe Price-ID</label>' +
                '<input class="form-input" id="acc-stripe-id" placeholder="price_..." value="' + H.esc(stripeId) + '"></div>' +
            '</div>' +

            '<button class="btn btn-primary" id="acc-save" style="width:100%;margin-top:6px">\uD83D\uDCBE Speichern</button>';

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

        var prov = document.getElementById('acc-provider');
        if (prov) prov.addEventListener('change', function () {
            document.getElementById('acc-ds-wrap').style.display = prov.value === 'digistore24' ? 'block' : 'none';
            document.getElementById('acc-stripe-wrap').style.display = prov.value === 'stripe' ? 'block' : 'none';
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
            var prov = document.getElementById('acc-provider').value;
            payload.member_price_monthly = priceVal;
            payload.member_payment_provider = prov;
            if (prov === 'digistore24') {
                var dsId = document.getElementById('acc-ds-id').value.trim();
                if (!dsId) { Toast.error('DS24-Produkt-ID erforderlich.'); return; }
                payload.member_digistore_product_id = dsId;
            } else {
                var spId = document.getElementById('acc-stripe-id').value.trim();
                if (!spId) { Toast.error('Stripe Price-ID erforderlich.'); return; }
                payload.member_stripe_price_id = spId;
            }
        }

        btn.disabled = true; btn.textContent = '\u23F3 Speichern...';
        try {
            await API.patch('/admin/plan/access', payload);
            try { localStorage.setItem(DISMISS_KEY, '1'); } catch (e) {}
            Toast.success(paid ? 'Kostenpflichtige Community gespeichert!' : 'Kostenlose Community gespeichert!');
        } catch (e) {
            Toast.error(e.message || 'Fehler beim Speichern');
        }
        btn.disabled = false; btn.textContent = '\uD83D\uDCBE Speichern';
    }

    /* ============================================================
       HINT-BANNER auf /admin/home (Option B – leichter Hinweis)
       ============================================================ */
    async function injectHomeHint() {
        if (injected.home) return;
        try { if (localStorage.getItem(DISMISS_KEY) === '1') return; } catch (e) {}
        if (document.getElementById(HINT_ID)) return;

        // Mount-Point: Erste sinnvolle Stelle auf /admin/home
        var host = document.querySelector('.admin-home, #admin-home, .page-content, main');
        if (!host) return;

        // Nur fuer ganz neue Communities (noch nichts gesetzt) — Default = nicht configured
        var data;
        try {
            var res = await API.get('/admin/plan/access');
            data = (res && res.access) || {};
        } catch (e) { return; }

        // Wenn member_paid_enabled bereits true ODER explizit konfiguriert mit DS24/Stripe ID -> kein Hinweis
        if (data.member_paid_enabled || data.member_digistore_product_id || data.member_stripe_price_id) {
            try { localStorage.setItem(DISMISS_KEY, '1'); } catch (e) {}
            return;
        }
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
       Polling-Loop (500ms — laut User-Memory zuverlaessiger als MutationObserver)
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
        else if (p === '/admin/home' || p === '/admin') injectHomeHint();
    }

    setInterval(tick, 500);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', tick);
    } else {
        tick();
    }

    console.log('[AccessMode] v1.0 loaded');
})();
