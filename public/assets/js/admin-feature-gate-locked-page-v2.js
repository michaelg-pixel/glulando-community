/**
 * glulando — Feature Gate Locked Page v2
 * Überschreibt AdminFeatures.showLockedPage mit verbesserter UI:
 *  - Preis + "zzgl. MwSt." Hinweis
 *  - Digistore24 Badge
 *  - Urgency-Balken
 *  - Deutlicherer CTA-Button (weißer Text, großer Schatten)
 */
(function() {
    'use strict';

    function init() {
        if (!window.AdminFeatures || !window.AdminFeatures.showLockedPage) {
            setTimeout(init, 250);
            return;
        }

        window.AdminFeatures.showLockedPage = function(key, container) {
            const label = window.AdminFeatures.labelFor(key);
            const icon  = window.AdminFeatures.iconFor(key);
            const feat  = window.AdminFeatures.get(key);
            const price = feat && feat.price_eur
                ? new Intl.NumberFormat('de-DE', { style: 'currency', currency: 'EUR' }).format(feat.price_eur)
                : null;
            const url = feat ? feat.checkout_url : null;

            if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Feature gesperrt');

            const el = container || document.getElementById('page-content');
            if (!el) return;

            const esc = (s) => String(s || '').replace(/</g, '&lt;').replace(/>/g, '&gt;');

            let html = `<div style="max-width:460px;margin:48px auto;padding:16px;text-align:center;">
                <div style="font-size:68px;margin-bottom:14px;line-height:1;">${icon}</div>
                <h1 style="font-size:26px;font-weight:700;margin:0 0 10px;color:var(--text-primary);">${esc(label)}</h1>
                <p style="font-size:15px;color:var(--text-secondary);margin:0 0 24px;line-height:1.6;">
                    Dieses Feature ist noch nicht für dich freigeschaltet.<br>Schalte es jetzt frei und starte sofort.
                </p>`;

            if (url) {
                if (price) {
                    html += `<div style="background:var(--bg-secondary,#F9FAFB);padding:16px 24px;border-radius:14px;margin-bottom:6px;display:inline-flex;align-items:center;gap:14px;">
                        <span style="font-size:13px;color:var(--text-secondary);">Einmalig</span>
                        <span style="font-size:30px;font-weight:800;color:var(--text-primary);letter-spacing:-0.5px;">${price}</span>
                    </div>
                    <p style="font-size:12px;color:var(--text-tertiary);margin:4px 0 20px;">zzgl. MwSt.</p>`;
                }

                // Urgency
                html += `<div style="background:#FFF7ED;border:1px solid #FED7AA;border-radius:10px;padding:10px 16px;margin-bottom:20px;font-size:13px;color:#C2410C;font-weight:600;">
                    🔥 Nur für kurze Zeit zu diesem Einmalpreis erhältlich
                </div>`;

                // CTA
                html += `<button id="locked-buy-v2" style="display:block;width:100%;background:linear-gradient(135deg,#534AB7 0%,#185FA5 100%);color:#ffffff;border:none;border-radius:14px;padding:17px 32px;font-size:17px;font-weight:700;cursor:pointer;margin-bottom:14px;box-shadow:0 6px 20px rgba(83,74,183,0.45);transition:transform 0.15s,box-shadow 0.15s;"
                    onmouseover="this.style.transform='translateY(-1px)';this.style.boxShadow='0 8px 24px rgba(83,74,183,0.55)'"
                    onmouseout="this.style.transform='';this.style.boxShadow='0 6px 20px rgba(83,74,183,0.45)'">
                    💎 Jetzt freischalten
                </button>`;

                // Digistore24
                html += `<div style="display:flex;align-items:center;justify-content:center;gap:6px;margin-bottom:20px;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#6b7280" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    <span style="font-size:12px;color:var(--text-tertiary);">Sicherer Checkout über</span>
                    <span style="font-size:12px;font-weight:700;color:#1a56db;">Digistore24</span>
                </div>`;

                // Benefits
                html += `<div style="font-size:13px;color:var(--text-secondary);line-height:1.8;">
                    ✓ Sofortige Freischaltung nach Zahlung &nbsp;·&nbsp; ✓ 14 Tage Geld-zurück-Garantie
                </div>`;

            } else {
                html += `<div style="background:var(--bg-secondary,#F9FAFB);padding:14px 20px;border-radius:12px;display:inline-block;">
                    <p style="font-size:13px;color:var(--text-secondary);margin:0;">⏳ Dieses Feature ist noch nicht käuflich. Komm später wieder!</p>
                </div>`;
            }

            html += '</div>';
            el.innerHTML = html;

            const buyBtn = document.getElementById('locked-buy-v2');
            if (buyBtn && url) {
                buyBtn.addEventListener('click', () => window.open(url, '_blank', 'noopener'));
            }
        };
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(init, 600));
    } else {
        setTimeout(init, 600);
    }
})();
