/**
 * glulando — Admin Feature Gate Core v1.0
 *
 * Zentrales Modul fuer Feature-Sperren im Admin-Bereich.
 *  - Laedt bei Admin-Login /api/v1/features/my
 *  - Exponiert window.AdminFeatures { has, checkoutUrl, showUpgrade, ... }
 *  - Baut Upgrade-Modal (beim Klick auf gesperrtes Feature)
 *
 * Route-Feature-Mapping: siehe admin-feature-gate-sidebar.js
 *
 * Erweiterung:
 *  - window.AdminFeatures.onReady(cb)  — Callback wenn Daten geladen
 *  - window.AdminFeatures.refresh()    — Daten neu laden (z.B. nach Kauf)
 */

(function() {
    'use strict';

    const state = {
        loaded: false,
        features: {},      // { feature_key: {enabled, checkout_url, ...} }
        readyCallbacks: [],
    };

    async function loadFeatures() {
        try {
            if (typeof State === 'undefined' || !State.token) return;
            if (!State.user || (State.user.role !== 'admin' && State.user.role !== 'superadmin')) return;

            const res = await API.get('/features/my');
            if (!res || !Array.isArray(res.features)) return;

            const map = {};
            res.features.forEach(f => { map[f.key] = f; });
            state.features = map;
            state.loaded   = true;

            state.readyCallbacks.forEach(cb => {
                try { cb(map); } catch (e) { console.warn('[feat-gate] cb fehler:', e); }
            });
            state.readyCallbacks = [];

            document.dispatchEvent(new CustomEvent('adminFeaturesLoaded', { detail: map }));
        } catch (e) {
            console.warn('[feat-gate] load fehler:', e);
        }
    }

    function has(key) {
        if (!key) return true;
        // SuperAdmin sieht immer alles
        if (typeof State !== 'undefined' && State.user && State.user.role === 'superadmin') return true;
        // Pre-launch + nicht geladen: erstmal durchlassen, dann nachladen
        if (!state.loaded) return true;
        const f = state.features[key];
        return f ? !!f.enabled : false;
    }

    function getFeature(key) {
        return state.features[key] || null;
    }

    function checkoutUrl(key) {
        const f = state.features[key];
        return f && f.checkout_url ? f.checkout_url : null;
    }

    function priceText(key) {
        const f = state.features[key];
        if (!f || !f.price_eur) return '';
        return new Intl.NumberFormat('de-DE', {
            style: 'currency', currency: 'EUR',
        }).format(f.price_eur);
    }

    function labelFor(key) {
        const f = state.features[key];
        return f ? (f.label || key) : key;
    }

    function iconFor(key) {
        const f = state.features[key];
        return f ? (f.icon || '✨') : '✨';
    }

    // ═══════════════════════════════════════════════════
    // UPGRADE-MODAL
    // ═══════════════════════════════════════════════════

    function closeModal() {
        const m = document.getElementById('feat-upgrade-modal');
        if (m) m.remove();
    }

    function showUpgrade(key) {
        const f = state.features[key];
        const label = f ? (f.label || key) : key;
        const icon  = f ? (f.icon  || '✨') : '✨';
        const price = f && f.price_eur ? priceText(key) : null;
        const url   = f ? f.checkout_url : null;

        closeModal();

        const backdrop = document.createElement('div');
        backdrop.id = 'feat-upgrade-modal';
        backdrop.style.cssText = 'position:fixed;inset:0;background:rgba(15,23,42,0.6);backdrop-filter:blur(4px);z-index:9998;display:flex;align-items:center;justify-content:center;padding:16px;';

        const card = document.createElement('div');
        card.style.cssText = 'background:var(--bg-card,#fff);border-radius:20px;max-width:440px;width:100%;overflow:hidden;box-shadow:0 25px 50px rgba(0,0,0,0.3);animation:fadeInUp .3s ease;';
        card.innerHTML = _modalHtml(icon, label, price, url, key, !!f);

        backdrop.appendChild(card);
        document.body.appendChild(backdrop);

        backdrop.addEventListener('click', (e) => {
            if (e.target === backdrop) closeModal();
        });

        const escHandler = (e) => { if (e.key === 'Escape') { closeModal(); document.removeEventListener('keydown', escHandler); } };
        document.addEventListener('keydown', escHandler);

        card.querySelector('#feat-upgrade-later')?.addEventListener('click', closeModal);

        const buyBtn = card.querySelector('#feat-upgrade-buy');
        if (buyBtn && url) {
            buyBtn.addEventListener('click', () => {
                window.open(url, '_blank', 'noopener');
                closeModal();
            });
        }
    }

    function _modalHtml(icon, label, price, url, key, hasData) {
        const hero = '<div style="background:linear-gradient(135deg,#534AB7 0%,#185FA5 100%);padding:32px 24px;text-align:center;color:#fff;">'
            + '<div style="font-size:48px;margin-bottom:8px;line-height:1;">' + icon + '</div>'
            + '<div style="font-size:11px;text-transform:uppercase;letter-spacing:1px;opacity:0.85;margin-bottom:4px;">Premium-Feature</div>'
            + '<h2 style="font-size:22px;font-weight:600;margin:0;line-height:1.2;">' + _esc(label) + '</h2>'
            + '</div>';

        let body = '<div style="padding:24px;">';

        if (!hasData) {
            body += '<p style="font-size:14px;color:var(--text-secondary);margin:0 0 16px;line-height:1.5;">Dieses Feature ist noch nicht verfügbar. Bitte warte bis zum nächsten Launch oder kontaktiere den Support.</p>';
            body += '<button id="feat-upgrade-later" class="btn btn-secondary btn-block" style="width:100%;">Schließen</button>';
        } else if (!url) {
            body += '<p style="font-size:14px;color:var(--text-secondary);margin:0 0 16px;line-height:1.5;">Dieses Feature ist aktuell noch nicht käuflich. Bitte melde dich beim Support für weitere Informationen.</p>';
            body += '<button id="feat-upgrade-later" class="btn btn-secondary btn-block" style="width:100%;">Schließen</button>';
        } else {
            body += '<ul style="list-style:none;padding:0;margin:0 0 20px;font-size:14px;color:var(--text-primary);">';
            body += '<li style="padding:8px 0;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:10px;"><span style="color:#1D9E75;font-weight:600;flex-shrink:0;">✓</span>Sofortige Freischaltung nach Zahlung</li>';
            body += '<li style="padding:8px 0;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:10px;"><span style="color:#1D9E75;font-weight:600;flex-shrink:0;">✓</span>14 Tage Geld-zurück-Garantie</li>';
            body += '<li style="padding:8px 0;display:flex;align-items:center;gap:10px;"><span style="color:#1D9E75;font-weight:600;flex-shrink:0;">✓</span>Sicherer Checkout über Digistore24</li>';
            body += '</ul>';

            if (price) {
                body += '<div style="background:var(--bg-secondary,#F9FAFB);padding:12px 16px;border-radius:10px;margin-bottom:16px;display:flex;align-items:center;justify-content:space-between;">';
                body += '<span style="font-size:13px;color:var(--text-secondary);">Einmalig</span>';
                body += '<span style="font-size:20px;font-weight:700;color:var(--text-primary);">' + price + '</span>';
                body += '</div>';
            }

            body += '<button id="feat-upgrade-buy" class="btn btn-primary btn-block btn-lg" style="width:100%;background:linear-gradient(135deg,#534AB7,#185FA5);border:none;padding:14px;font-size:15px;font-weight:600;">💎 Jetzt freischalten</button>';
            body += '<button id="feat-upgrade-later" class="btn btn-ghost btn-block" style="width:100%;margin-top:8px;color:var(--text-tertiary);font-size:13px;">Später</button>';
        }

        body += '</div>';
        return hero + body;
    }

    function _esc(s) {
        if (typeof H !== 'undefined' && H.esc) return H.esc(s);
        return String(s || '').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    // ═══════════════════════════════════════════════════
    // ROUTE-GATE — bei direktem Aufruf einer gesperrten URL
    // ═══════════════════════════════════════════════════

    function showLockedPage(key, container) {
        const f = state.features[key];
        const label = f ? (f.label || key) : key;
        const icon  = f ? (f.icon  || '🔒') : '🔒';
        const price = f && f.price_eur ? priceText(key) : null;
        const url   = f ? f.checkout_url : null;

        if (typeof Layout !== 'undefined') Layout.setTitle('Feature gesperrt');

        const el = container || document.getElementById('page-content');
        if (!el) return;

        let html = '<div style="max-width:520px;margin:40px auto;padding:16px;text-align:center;">'
            + '<div style="font-size:72px;margin-bottom:16px;line-height:1;">' + icon + '</div>'
            + '<h1 style="font-size:26px;font-weight:600;margin:0 0 8px;">' + _esc(label) + '</h1>'
            + '<p style="font-size:15px;color:var(--text-secondary);margin:0 0 24px;line-height:1.6;">Dieses Feature ist noch nicht für dich freigeschaltet. Schalte es jetzt frei und starte sofort.</p>';

        if (url) {
            if (price) {
                html += '<div style="background:var(--bg-secondary,#F9FAFB);padding:16px 20px;border-radius:12px;margin-bottom:16px;display:inline-flex;align-items:center;gap:12px;">';
                html += '<span style="font-size:13px;color:var(--text-secondary);">Einmalig</span>';
                html += '<span style="font-size:24px;font-weight:700;">' + price + '</span>';
                html += '</div><br>';
            }
            html += '<button id="locked-buy" class="btn btn-primary btn-lg" style="background:linear-gradient(135deg,#534AB7,#185FA5);border:none;padding:14px 32px;font-size:15px;font-weight:600;">💎 Jetzt freischalten</button>';
        } else {
            html += '<p style="font-size:13px;color:var(--text-tertiary);">Kaufoption aktuell nicht verfügbar. Bitte melde dich beim Support.</p>';
        }

        html += '</div>';
        el.innerHTML = html;

        const buyBtn = document.getElementById('locked-buy');
        if (buyBtn && url) {
            buyBtn.addEventListener('click', () => window.open(url, '_blank', 'noopener'));
        }
    }

    // ═══════════════════════════════════════════════════
    // BOOT
    // ═══════════════════════════════════════════════════

    window.AdminFeatures = {
        has: has,
        get: getFeature,
        all: () => state.features,
        checkoutUrl: checkoutUrl,
        priceText: priceText,
        labelFor: labelFor,
        iconFor: iconFor,
        showUpgrade: showUpgrade,
        showLockedPage: showLockedPage,
        closeModal: closeModal,
        isLoaded: () => state.loaded,
        onReady: (cb) => {
            if (state.loaded) cb(state.features);
            else state.readyCallbacks.push(cb);
        },
        refresh: loadFeatures,
    };

    // Load nach Auth (State.token vorhanden)
    function tryBoot() {
        if (typeof State === 'undefined' || typeof API === 'undefined') {
            setTimeout(tryBoot, 200);
            return;
        }
        if (State.token && State.user) loadFeatures();
        else {
            // Warten bis User eingeloggt - check alle 500ms max 20x
            let tries = 0;
            const iv = setInterval(() => {
                tries++;
                if (State.token && State.user) { clearInterval(iv); loadFeatures(); }
                else if (tries > 20) clearInterval(iv);
            }, 500);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(tryBoot, 300));
    } else {
        setTimeout(tryBoot, 300);
    }
})();
