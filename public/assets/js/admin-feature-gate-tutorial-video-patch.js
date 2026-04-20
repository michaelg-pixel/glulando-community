/**
 * admin-feature-gate-tutorial-video-patch.js v1.0
 *
 * Zeigt Tutorial-Video auch auf GESPERRTEN Admin-Seiten als Preview.
 * Der Admin kann so VOR dem Kauf sehen, was das Feature macht -> bessere Conversion.
 *
 * Hook: AdminFeatures.showLockedPage(key, container)
 * Nutzt initAdminTutorialBanner(container) aus superadmin-tutorial-videos.js.
 * Auto-expand, da Locked-Page ein Sales-Moment ist (nicht zusammengeklappt lassen).
 */
(function () {
    'use strict';

    function patchLockedPage() {
        if (!window.AdminFeatures || !window.AdminFeatures.showLockedPage) {
            setTimeout(patchLockedPage, 250);
            return;
        }
        if (window.AdminFeatures._videoPatched) return;
        window.AdminFeatures._videoPatched = true;

        const origShowLocked = window.AdminFeatures.showLockedPage;

        window.AdminFeatures.showLockedPage = function (key, container) {
            // 1. Originale Locked-Page rendern (ersetzt innerHTML des Containers)
            origShowLocked(key, container);

            // 2. Tutorial-Video-Banner NACHTRAEGLICH oben einfuegen
            const el = container || document.getElementById('page-content');
            if (!el) return;
            if (typeof initAdminTutorialBanner !== 'function') return;

            // Verhindert doppeltes Einfuegen bei schnellen Route-Wechseln
            if (el.querySelector('#tutorial-video-banner')) return;

            Promise.resolve(initAdminTutorialBanner(el))
                .then(() => injectSalesEnhancements(el, key))
                .catch(() => { /* silent - kein Video konfiguriert ist ok */ });
        };
    }

    function injectSalesEnhancements(el, featureKey) {
        setTimeout(() => {
            const banner = el.querySelector('#tutorial-video-banner');
            if (!banner) return; // kein Tutorial-Video fuer diese Seite

            // --- Badge umlabeln: "Nur fuer Admins" -> "Feature-Vorschau" ---
            banner.querySelectorAll('span').forEach(sp => {
                if (sp.textContent && sp.textContent.indexOf('Nur für Admins') !== -1) {
                    sp.innerHTML = '🎬 Feature-Vorschau';
                    sp.style.background = 'rgba(255,215,0,0.25)';
                }
            });

            // --- Auto-Open (Sales-Preview sofort sichtbar) ---
            const wrap = banner.querySelector('#tv-banner-video-wrap');
            const header = banner.querySelector('.tv-banner-header');
            const isClosed = wrap && (wrap.style.height === '0px' || wrap.style.height === '0' || wrap.style.height === '');
            if (isClosed && header) {
                header.click();
            }

            // --- CTA "Jetzt freischalten" direkt UNTER dem Video (zusaetzlich) ---
            const feat = window.AdminFeatures.get ? window.AdminFeatures.get(featureKey) : null;
            const url  = feat && feat.checkout_url ? feat.checkout_url : null;
            if (url && !banner.querySelector('.tv-sales-cta')) {
                const cta = document.createElement('div');
                cta.className = 'tv-sales-cta';
                cta.style.cssText = `
                    background:rgba(255,255,255,0.08);
                    padding:12px 16px;margin:0 16px 16px;
                    border-radius:10px;display:flex;align-items:center;
                    justify-content:space-between;gap:12px;flex-wrap:wrap;
                `;
                const priceTxt = feat.price_eur
                    ? new Intl.NumberFormat('de-DE', { style: 'currency', currency: 'EUR' }).format(feat.price_eur)
                    : '';
                cta.innerHTML = `
                    <div style="color:#fff;font-size:13px;font-weight:600;">
                        💡 Gefällt dir was du siehst?
                        ${priceTxt ? `<span style="opacity:0.85;font-weight:400;">· Einmalig ${priceTxt}</span>` : ''}
                    </div>
                    <button class="tv-sales-buy" style="
                        background:#fff;color:#185FA5;border:none;
                        padding:8px 16px;border-radius:8px;
                        font-weight:700;font-size:13px;cursor:pointer;
                        white-space:nowrap;
                    ">💎 Jetzt freischalten</button>
                `;
                banner.appendChild(cta);
                cta.querySelector('.tv-sales-buy').addEventListener('click', (e) => {
                    e.stopPropagation();
                    window.open(url, '_blank', 'noopener');
                });
            }
        }, 350);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(patchLockedPage, 500));
    } else {
        setTimeout(patchLockedPage, 500);
    }
})();
