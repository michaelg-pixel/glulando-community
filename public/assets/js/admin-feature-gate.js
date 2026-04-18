/**
 * glulando — Admin Feature Gate Core v1.1
 * v1.1: + Label-Fallback-Mapping fuer alle 30 Features (schoene Namen statt raw keys
 *         wenn Feature nicht in /features/my enthalten ist, z.B. bei Zukunfts-Features)
 *       + Login-Hook: Nach frischem Login wird AdminFeatures.refresh() automatisch
 *         getriggert (sonst fehlen beim ersten Page-View die Gates)
 *
 * Zentrales Modul fuer Feature-Sperren im Admin-Bereich.
 *  - Laedt bei Admin-Login /api/v1/features/my
 *  - Exponiert window.AdminFeatures { has, checkoutUrl, showUpgrade, ... }
 *  - Baut Upgrade-Modal (beim Klick auf gesperrtes Feature)
 */

(function() {
    'use strict';

    // Fallback-Mapping fuer schoene Labels + Icons wenn Feature nicht in
    // /features/my enthalten ist (z.B. Zukunfts-Features die noch nicht kaufbar sind)
    const LABEL_FALLBACK = {
        community_feed:          { label: 'Community Feed',        icon: '💬' },
        ki_coach:                { label: 'KI-Coach',              icon: '🤖' },
        video_courses:           { label: 'Video-Kurse',           icon: '📚' },
        onboarding_flow:         { label: 'Onboarding-Flow',       icon: '🚀' },
        support_system:          { label: 'Support-System',        icon: '🎧' },
        page_builder:            { label: 'Landing Page Builder',  icon: '🎨' },
        funnel_builder:          { label: 'Funnel Builder 3.0',    icon: '🔄' },
        vsl:                     { label: 'VSL-Builder',           icon: '🎬' },
        webinars:                { label: 'Webinare',              icon: '📹' },
        smart_crm:               { label: 'SmartCRM',              icon: '💼' },
        smart_booking:           { label: 'SmartBooking',          icon: '📅' },
        affiliate_system:        { label: 'Affiliate-System',      icon: '🤝' },
        sales_agent:             { label: 'KI-Verkaufsagent',      icon: '💰' },
        coaching_1on1:           { label: '1:1-Coaching',          icon: '🎓' },
        group_coaching:          { label: 'Gruppen-Coaching',      icon: '👥' },
        buddy_system:            { label: 'Buddy-System',          icon: '🫂' },
        auto_pilot:              { label: 'Auto-Pilot Mode',       icon: '✈️' },
        voice_clone:             { label: 'Voice-Clone',           icon: '🎙️' },
        telephony:               { label: 'KI-Telefonie',          icon: '📞' },
        contentflow:             { label: 'ContentFlow',           icon: '✍️' },
        rag_knowledge:           { label: 'RAG-Wissensbasis',      icon: '📖' },
        analytics:               { label: 'Analytics',             icon: '📊' },
        push_notifications:      { label: 'Push-Benachrichtigungen',icon: '🔔' },
        launch_content:          { label: 'Launch-Content',        icon: '🚀' },
        premium_coach_profile:   { label: 'Premium Coach-Profil',  icon: '⭐' },
        gamification:            { label: 'Gamification',          icon: '🎮' },
        member_landing_pages:    { label: 'Member Landing Pages',  icon: '🌐' },
        lifetime_future_upgrades:{ label: 'Lifetime-Upgrades',     icon: '♾️' },
        unlimited_communities:   { label: 'Unlimitierte Communities',icon: '🌟' },
        course_templates_pack:   { label: '100 Kursvorlagen',      icon: '📦' },
    };

    const state = {
        loaded: false,
        features: {},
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
        if (typeof State !== 'undefined' && State.user && State.user.role === 'superadmin') return true;
        if (!state.loaded) return true;
        const f = state.features[key];
        return f ? !!f.enabled : false;
    }

    function getFeature(key) { return state.features[key] || null; }

    function checkoutUrl(key) {
        const f = state.features[key];
        return f && f.checkout_url ? f.checkout_url : null;
    }

    function priceText(key) {
        const f = state.features[key];
        if (!f || !f.price_eur) return '';
        return new Intl.NumberFormat('de-DE', { style: 'currency', currency: 'EUR' }).format(f.price_eur);
    }

    // v1.1: Label-Fallback wenn Feature nicht geladen
    function labelFor(key) {
        const f = state.features[key];
        if (f && f.label) return f.label;
        if (LABEL_FALLBACK[key]) return LABEL_FALLBACK[key].label;
        return key;
    }

    function iconFor(key) {
        const f = state.features[key];
        if (f && f.icon) return f.icon;
        if (LABEL_FALLBACK[key]) return LABEL_FALLBACK[key].icon;
        return '🔒';
    }

    // ═══════════════════════════════════════════════════
    // UPGRADE-MODAL
    // ═══════════════════════════════════════════════════

    function closeModal() {
        const m = document.getElementById('feat-upgrade-modal');
        if (m) m.remove();
    }

    function showUpgrade(key) {
        const label = labelFor(key);
        const icon  = iconFor(key);
        const price = state.features[key] && state.features[key].price_eur ? priceText(key) : null;
        const url   = state.features[key] ? state.features[key].checkout_url : null;
        const hasData = !!state.features[key];

        closeModal();

        const backdrop = document.createElement('div');
        backdrop.id = 'feat-upgrade-modal';
        backdrop.style.cssText = 'position:fixed;inset:0;background:rgba(15,23,42,0.6);backdrop-filter:blur(4px);z-index:9998;display:flex;align-items:center;justify-content:center;padding:16px;';

        const card = document.createElement('div');
        card.style.cssText = 'background:var(--bg-card,#fff);border-radius:20px;max-width:440px;width:100%;overflow:hidden;box-shadow:0 25px 50px rgba(0,0,0,0.3);animation:fadeInUp .3s ease;';
        card.innerHTML = _modalHtml(icon, label, price, url, key, hasData);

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

        if (!url) {
            body += '<p style="font-size:14px;color:var(--text-secondary);margin:0 0 16px;line-height:1.5;">Dieses Feature ist aktuell noch nicht käuflich. Entweder ist der Launch noch nicht erfolgt, oder es wurde noch keine Kaufoption hinterlegt.</p>';
            body += '<p style="font-size:13px;color:var(--text-tertiary);margin:0 0 16px;">Bitte melde dich beim Support, wenn du vorab Interesse hast.</p>';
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
    // LOCKED-PAGE
    // ═══════════════════════════════════════════════════

    function showLockedPage(key, container) {
        const label = labelFor(key);
        const icon  = iconFor(key);
        const price = state.features[key] && state.features[key].price_eur ? priceText(key) : null;
        const url   = state.features[key] ? state.features[key].checkout_url : null;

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
            html += '<div style="background:var(--bg-secondary,#F9FAFB);padding:14px 20px;border-radius:12px;display:inline-block;">';
            html += '<p style="font-size:13px;color:var(--text-secondary);margin:0;">⏳ Dieses Feature ist noch nicht käuflich. Komm später wieder!</p>';
            html += '</div>';
        }

        html += '</div>';
        el.innerHTML = html;

        const buyBtn = document.getElementById('locked-buy');
        if (buyBtn && url) {
            buyBtn.addEventListener('click', () => window.open(url, '_blank', 'noopener'));
        }
    }

    // ═══════════════════════════════════════════════════
    // BOOT + LOGIN-HOOK (v1.1)
    // ═══════════════════════════════════════════════════

    window.AdminFeatures = {
        has, get: getFeature, all: () => state.features,
        checkoutUrl, priceText, labelFor, iconFor,
        showUpgrade, showLockedPage, closeModal,
        isLoaded: () => state.loaded,
        onReady: (cb) => {
            if (state.loaded) cb(state.features);
            else state.readyCallbacks.push(cb);
        },
        refresh: loadFeatures,
    };

    function tryBoot() {
        if (typeof State === 'undefined' || typeof API === 'undefined') {
            setTimeout(tryBoot, 200);
            return;
        }
        if (State.token && State.user) loadFeatures();
        else {
            let tries = 0;
            const iv = setInterval(() => {
                tries++;
                if (State.token && State.user) { clearInterval(iv); loadFeatures(); }
                else if (tries > 20) clearInterval(iv);
            }, 500);
        }
    }

    // v1.1: Login-Hook - nach Auth.login() muessen wir die Features nachladen
    function patchAuthLogin() {
        if (typeof Auth === 'undefined' || !Auth.login || Auth._featGatePatched) {
            setTimeout(patchAuthLogin, 300);
            return;
        }
        Auth._featGatePatched = true;
        const origLogin = Auth.login.bind(Auth);
        Auth.login = async function(...args) {
            const ok = await origLogin(...args);
            if (ok) {
                state.loaded = false;
                state.features = {};
                setTimeout(loadFeatures, 300);
            }
            return ok;
        };
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => {
            setTimeout(tryBoot, 300);
            setTimeout(patchAuthLogin, 300);
        });
    } else {
        setTimeout(tryBoot, 300);
        setTimeout(patchAuthLogin, 300);
    }
})();
