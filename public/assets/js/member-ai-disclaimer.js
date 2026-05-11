/**
 * glulando — AI Disclosure Notice v1.3
 * v1.3: Datenschutz-Link dynamisch aus Legal-API-Cache (gl_legal_pages_v1)
 *       Kein data-link mehr → normaler Browser-Navigation / neuer Tab
 *       Fallback: /legal/datenschutz ohne data-link
 * v1.2: + Affiliate-/Profiling-Hinweis im Modal (UWG §5a + KI-VO Art. 50)
 * v1.1: + Permanenter Footer-Link "KI-Hinweis"
 * v1.0: Onboarding/Hub/Dashboard-Banner + Consent-Log
 */
(function() {
    'use strict';

    const STORAGE_KEY = 'gl_ai_disclosed';
    const ATTR = 'data-ai-notice';
    const FOOTER_ID = 'gl-ai-footer-link';

    const TEXTS = {
        de: {
            notice: 'Diese Community wird durch KI-Agenten unterstützt, um 24/7 Support und Interaktion zu gewährleisten.',
            short: 'KI-unterstützt',
            footerLink: 'KI- & Werbehinweis',
            modalTitle: 'KI-unterstützte Community',
            modalIntro: 'In dieser Community kommen KI-Agenten zum Einsatz, um Mitglieder rund um die Uhr zu unterstützen.',
            modalPoints: [
                'KI-generierte Beiträge und Antworten sind mit einem <strong>🤖 KI</strong>-Badge gekennzeichnet.',
                'Du kannst jederzeit erkennen, ob ein Beitrag oder Kommentar von einer realen Person oder einer KI stammt.',
                'Die KI analysiert Beiträge und Kommentare, um relevante Empfehlungen auszuspielen (sog. Profiling). Du kannst dies jederzeit in den Einstellungen widersprechen.',
                'Empfohlene Produkte und Kurse sind <strong>Werbung</strong> und mit dem Label <strong>📢 Anzeige</strong> oder <strong>Affiliate</strong> gekennzeichnet. Der Coach erhält eine Provision bei Kauf — für dich entstehen keine Mehrkosten.',
                'Alle KI- und Werbeinhalte werden gemäß EU-KI-Verordnung (Art. 50) und UWG §5a transparent gekennzeichnet.'
            ],
            modalPrivacy: 'Mehr Infos in der Datenschutzerklärung',
            modalClose: 'Verstanden',
            icon: '🤖'
        },
        en: {
            notice: 'This community uses AI agents to provide 24/7 support and interaction.',
            short: 'AI-powered',
            footerLink: 'AI & Ad Notice',
            modalTitle: 'AI-Powered Community',
            modalIntro: 'This community uses AI agents to support members around the clock.',
            modalPoints: [
                'AI-generated posts and replies are marked with a <strong>🤖 AI</strong> badge.',
                'You can always identify whether a post or comment is from a real person or an AI.',
                'AI analyzes posts and comments to surface relevant recommendations (profiling). You may opt out anytime in settings.',
                'Recommended products and courses are <strong>advertising</strong>, labeled as <strong>📢 Sponsored</strong> or <strong>Affiliate</strong>. The coach earns a commission on purchase — no extra cost to you.',
                'All AI and advertising content is transparently labeled according to EU AI Act (Art. 50) and UWG §5a.'
            ],
            modalPrivacy: 'More info in the privacy policy',
            modalClose: 'Got it',
            icon: '🤖'
        }
    };

    function lang() { return window.GL_LANG || 'de'; }
    function t(key) { return (TEXTS[lang()] || TEXTS.en)[key]; }
    function esc(s) { const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    /** v1.3: Datenschutz-URL aus Legal-API-Cache lesen (gesetzt von legal-footer-tenant-patch.js) */
    function getPrivacyUrl() {
        try {
            const cached = sessionStorage.getItem('gl_legal_pages_v1');
            if (cached) {
                const c = JSON.parse(cached);
                const pages = c && c.d ? c.d : [];
                const dp = pages.find(p => p.type === 'datenschutz' || (p.title || '').toLowerCase().includes('datenschutz'));
                if (dp) return dp.url || '/legal/datenschutz';
            }
        } catch (e) {}
        return '/legal/datenschutz';
    }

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

    function injectHubNotice() {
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

    function injectDashboardNotice() {
        if (sessionStorage.getItem(STORAGE_KEY)) return;
        const role = window.GL_USER?.role || '';
        if (role === 'admin' || role === 'superadmin') return;
        const created = window.GL_USER?.created_at;
        if (!created) return;
        const ageH = (Date.now() - new Date(created).getTime()) / 3600000;
        if (ageH > 72) return;

        const dashboard = document.querySelector('.dashboard-content, .member-dashboard, #app-content');
        if (!dashboard || dashboard.hasAttribute(ATTR)) return;
        dashboard.setAttribute(ATTR, '1');

        const banner = document.createElement('div');
        banner.className = 'ai-notice-banner';
        banner.innerHTML = `
            <div class="ai-notice-banner-inner">
                <span class="ai-notice-icon">${t('icon')}</span>
                <span>${esc(t('notice'))}</span>
                <button class="ai-notice-close" id="ai-notice-dismiss">×</button>
            </div>`;
        dashboard.prepend(banner);

        document.getElementById('ai-notice-dismiss')?.addEventListener('click', () => {
            banner.remove();
            sessionStorage.setItem(STORAGE_KEY, '1');
            logDisclosure();
        });
    }

    function injectFooterLink() {
        const role = window.GL_USER?.role || '';
        if (role === 'superadmin') return;
        if (document.getElementById(FOOTER_ID)) return;

        const footer = document.querySelector('.app-footer, .legal-footer, #app-footer');
        const link = document.createElement('a');
        link.id = FOOTER_ID;
        link.href = '#';
        link.className = 'ai-footer-link';
        link.title = t('modalTitle');
        link.innerHTML = `${t('icon')} ${esc(t('footerLink'))}`;
        link.onclick = function(e) { e.preventDefault(); openModal(); };

        if (footer) {
            footer.appendChild(link);
        } else {
            link.classList.add('ai-footer-link-floating');
            document.body.appendChild(link);
        }
    }

    function openModal() {
        if (document.getElementById('ai-notice-modal')) return;

        // v1.3: URL dynamisch aus Cache, kein data-link, target="_blank"
        const privacyUrl = getPrivacyUrl();
        const points = t('modalPoints').map(p => `<li>${p}</li>`).join('');
        const ov = document.createElement('div');
        ov.id = 'ai-notice-modal';
        ov.className = 'ai-modal-overlay';
        ov.innerHTML = `
            <div class="ai-modal">
                <button class="ai-modal-close" aria-label="Schliessen">×</button>
                <div class="ai-modal-icon">${t('icon')}</div>
                <h3>${esc(t('modalTitle'))}</h3>
                <p class="ai-modal-intro">${esc(t('modalIntro'))}</p>
                <ul class="ai-modal-points">${points}</ul>
                <a href="${esc(privacyUrl)}" class="ai-modal-privacy" target="_blank" rel="noopener">→ ${esc(t('modalPrivacy'))}</a>
                <button class="btn btn-primary ai-modal-ok">${esc(t('modalClose'))}</button>
            </div>`;
        document.body.appendChild(ov);

        const close = () => ov.remove();
        ov.addEventListener('click', e => { if (e.target === ov) close(); });
        ov.querySelector('.ai-modal-close').onclick = close;
        ov.querySelector('.ai-modal-ok').onclick = close;
        logDisclosure();
    }

    function logDisclosure() {
        if (localStorage.getItem('gl_ai_consent_logged_v12')) return;
        if (typeof API === 'undefined' || !API.post) return;
        API.post('/privacy/consents', {
            consent_type: 'ai_disclosure',
            action: 'accepted',
            version: '1.2'
        }).then(() => {
            localStorage.setItem('gl_ai_consent_logged_v12', '1');
        }).catch(() => {});
    }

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
.ai-footer-link{display:inline-flex;align-items:center;gap:4px;font-size:11px;color:var(--text-muted,#94a3b8);text-decoration:none;padding:4px 8px;border-radius:6px;transition:all .15s}
.ai-footer-link:hover{color:#8b5cf6;background:rgba(139,92,246,.06)}
.ai-footer-link-floating{position:fixed;bottom:8px;left:8px;z-index:50;background:rgba(255,255,255,.92);backdrop-filter:blur(6px);border:1px solid rgba(139,92,246,.2);font-size:10px;padding:3px 8px;box-shadow:0 1px 3px rgba(0,0,0,.05)}
@media(max-width:640px){.ai-footer-link-floating{bottom:74px}}
.ai-modal-overlay{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:99999;display:flex;align-items:center;justify-content:center;padding:16px;animation:aiFI .2s}
.ai-modal{background:#fff;border-radius:16px;max-width:460px;width:100%;padding:24px 22px 20px;position:relative;animation:aiSU .25s;max-height:90vh;overflow-y:auto;color:#1e293b}
.ai-modal-close{position:absolute;top:8px;right:12px;background:none;border:none;font-size:22px;color:#94a3b8;cursor:pointer;line-height:1;padding:4px 8px}
.ai-modal-icon{font-size:36px;text-align:center;margin-bottom:8px}
.ai-modal h3{margin:0 0 10px;font-size:18px;text-align:center;color:#1e293b}
.ai-modal-intro{font-size:14px;color:#475569;line-height:1.5;margin:0 0 14px;text-align:center}
.ai-modal-points{margin:0 0 16px;padding-left:20px;color:#475569;font-size:13px;line-height:1.6}
.ai-modal-points li{margin-bottom:8px}
.ai-modal-privacy{display:block;font-size:13px;color:#8b5cf6;text-align:center;margin:0 0 16px;text-decoration:none}
.ai-modal-privacy:hover{text-decoration:underline}
.ai-modal-ok{width:100%;padding:11px;font-size:14px;font-weight:600}
@keyframes aiFI{from{opacity:0}to{opacity:1}}
@keyframes aiSU{from{transform:translateY(20px);opacity:0}to{transform:translateY(0);opacity:1}}
@media(max-width:480px){.ai-modal{border-radius:14px;padding:20px 16px 16px}}
`;
        document.head.appendChild(s);
    }

    function run() {
        injectStyles();
        injectOnboardingNotice();
        injectHubNotice();
        injectDashboardNotice();
        injectFooterLink();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(run, 600));
    } else {
        setTimeout(run, 600);
    }

    setInterval(run, 2500);
})();
