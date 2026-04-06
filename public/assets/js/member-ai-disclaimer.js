/**
 * glulando — AI Disclosure Notice v1.0
 * EU AI Act Art. 50: Transparenzhinweis beim Onboarding + Community-Join.
 * 
 * Zeigt dezenten Hinweis:
 * - Im Onboarding-Header (nach Registration)
 * - Im Hub-Discover/Join-Flow
 * - Protokolliert Kenntnisnahme in consent_log
 */
(function() {
    'use strict';

    const STORAGE_KEY = 'gl_ai_disclosed';
    const ATTR = 'data-ai-notice';

    const TEXTS = {
        de: {
            notice: 'Diese Community wird durch KI-Agenten unterst\u00fctzt, um 24/7 Support und Interaktion zu gew\u00e4hrleisten.',
            short: 'KI-unterst\u00fctzte Community',
            icon: '\u{1F916}'
        },
        en: {
            notice: 'This community uses AI agents to provide 24/7 support and interaction.',
            short: 'AI-powered community',
            icon: '\u{1F916}'
        }
    };

    function lang() { return window.GL_LANG || 'de'; }
    function t(key) { return (TEXTS[lang()] || TEXTS.en)[key]; }

    // === Onboarding-Seite: Disclaimer im Header ===
    function injectOnboardingNotice() {
        const header = document.querySelector('.gl-onboard-header');
        if (!header || header.hasAttribute(ATTR)) return;
        header.setAttribute(ATTR, '1');

        const notice = document.createElement('div');
        notice.className = 'ai-notice';
        notice.innerHTML = `<span class="ai-notice-icon">${t('icon')}</span> ${esc(t('notice'))}`;
        header.appendChild(notice);

        logDisclosure();
    }

    // === Hub-Communities: Disclaimer unter jeder Join-Card ===
    function injectHubNotice() {
        // Discovery-Overlay (Cross-Community Funnel)
        const overlay = document.getElementById('gl-discover-overlay');
        if (overlay && !overlay.hasAttribute(ATTR)) {
            overlay.setAttribute(ATTR, '1');
            const header = overlay.querySelector('.gd-header');
            if (header) {
                const notice = document.createElement('div');
                notice.className = 'ai-notice ai-notice-sm';
                notice.innerHTML = `${t('icon')} ${esc(t('notice'))}`;
                header.appendChild(notice);
            }
        }

        // Hub Discover-Liste
        const discoverSection = document.querySelector('.hub-discover, .discover-list, #discover-communities');
        if (discoverSection && !discoverSection.hasAttribute(ATTR)) {
            discoverSection.setAttribute(ATTR, '1');
            const notice = document.createElement('div');
            notice.className = 'ai-notice ai-notice-sm';
            notice.style.margin = '0 0 12px';
            notice.innerHTML = `${t('icon')} ${esc(t('notice'))}`;
            discoverSection.prepend(notice);
        }
    }

    // === Dashboard: Einmaliger Hinweis fuer neue User ===
    function injectDashboardNotice() {
        if (sessionStorage.getItem(STORAGE_KEY)) return;

        const role = window.GL_USER?.role || '';
        if (role === 'admin' || role === 'superadmin') return;

        const created = window.GL_USER?.created_at;
        if (!created) return;
        const ageH = (Date.now() - new Date(created).getTime()) / 3600000;
        if (ageH > 72) return; // Nur fuer User < 72h

        const dashboard = document.querySelector('.dashboard-content, .member-dashboard, #app-content');
        if (!dashboard || dashboard.hasAttribute(ATTR)) return;
        dashboard.setAttribute(ATTR, '1');

        const banner = document.createElement('div');
        banner.className = 'ai-notice-banner';
        banner.innerHTML = `
            <div class="ai-notice-banner-inner">
                <span class="ai-notice-icon">${t('icon')}</span>
                <span>${esc(t('notice'))}</span>
                <button class="ai-notice-close" id="ai-notice-dismiss">\u00d7</button>
            </div>`;
        dashboard.prepend(banner);

        document.getElementById('ai-notice-dismiss')?.addEventListener('click', () => {
            banner.remove();
            sessionStorage.setItem(STORAGE_KEY, '1');
            logDisclosure();
        });
    }

    // === Consent loggen ===
    function logDisclosure() {
        if (localStorage.getItem('gl_ai_consent_logged')) return;
        API.post('/privacy/consents', {
            consent_type: 'ai_disclosure',
            action: 'accepted',
            version: '1.0'
        }).then(() => {
            localStorage.setItem('gl_ai_consent_logged', '1');
        }).catch(() => {}); // Nicht kritisch wenn es fehlschlaegt
    }

    // === Styles ===
    function injectStyles() {
        if (document.getElementById('ai-notice-css')) return;
        const s = document.createElement('style');
        s.id = 'ai-notice-css';
        s.textContent = `
.ai-notice{display:flex;align-items:center;gap:8px;padding:10px 14px;margin-top:12px;background:rgba(139,92,246,.08);border:1px solid rgba(139,92,246,.2);border-radius:10px;font-size:12px;color:#a78bfa;line-height:1.45}
.ai-notice-sm{font-size:11px;padding:8px 12px;margin-top:10px}
.ai-notice-icon{font-size:16px;flex-shrink:0}
.ai-notice-banner{padding:0 12px;margin-bottom:12px}
.ai-notice-banner-inner{display:flex;align-items:center;gap:8px;padding:10px 14px;background:rgba(139,92,246,.08);border:1px solid rgba(139,92,246,.2);border-radius:12px;font-size:12px;color:#a78bfa;line-height:1.45}
.ai-notice-close{background:none;border:none;color:#a78bfa;font-size:18px;cursor:pointer;padding:0 0 0 8px;margin-left:auto;opacity:.7;line-height:1}
.ai-notice-close:hover{opacity:1}
`;
        document.head.appendChild(s);
    }

    function esc(s) { const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    function run() {
        injectStyles();
        injectOnboardingNotice();
        injectHubNotice();
        injectDashboardNotice();
    }

    // Init + Observer
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(run, 600));
    } else {
        setTimeout(run, 600);
    }

    // Re-check bei Route-Wechsel
    setInterval(run, 2500);
})();
