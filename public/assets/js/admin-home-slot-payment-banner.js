/**
 * glulando — Admin Home Slot-Payment-Missed Banner v1
 * v1 01.06.2026: Zeigt im Admin-Dashboard ein rotes Reminder-Banner, wenn
 *      DS24 fuer ein Community-Slot-Abo einen Zahlungsausfall gemeldet hat
 *      (tenants.slot_payment_missed=1, gesetzt vom BillingController v3.11
 *      ueber das Event on_payment_missed). Liest das Flag aus dem bereits
 *      vorhandenen Quota-Endpoint /admin/community/additional/quota
 *      (slot_payment_missed:boolean). Button fuehrt ins DS24-Kaeuferkonto,
 *      wo der Kunde die offene Rate direkt nachzahlen kann. Sobald die
 *      Zahlung erfolgreich ist, loescht der Webhook das Flag und das Banner
 *      verschwindet beim naechsten Poll (60s) automatisch.
 *      KEIN Zugang wird gesperrt — reines freundliches Reminder-Banner.
 */
(function () {
    if (window.__gl_slot_pay_banner_v1) return; window.__gl_slot_pay_banner_v1 = true;

    const BANNER_ID = 'gl-slot-pay-banner';
    const BANNER_HEIGHT = 52;
    // DS24-Kaeuferkonto: hier sieht der Kunde offene Raten und kann nachzahlen.
    const DS24_CUSTOMER_URL = 'https://www.digistore24.com/customer/';

    let pollHandle = null;
    let active = false;

    function isAdminRoute() {
        const p = location.pathname;
        if (!p.startsWith('/admin')) return false;
        return !/\/admin\/(login|signup|logout|reset|verify|setup)/i.test(p);
    }

    async function check() {
        let missed = false;
        try {
            const res = await API.get('/admin/community/additional/quota');
            missed = !!(res && res.slot_payment_missed === true);
        } catch (e) {
            missed = false;
        }
        render(missed);
        return missed;
    }

    function render(missed) {
        const host = document.getElementById(BANNER_ID);

        if (!missed) {
            if (host) { host.remove(); recalcPadding(); }
            active = false;
            return;
        }

        active = true;
        if (host) return; // bereits sichtbar

        const div = document.createElement('div');
        div.id = BANNER_ID;
        div.setAttribute('role', 'alert');
        div.style.cssText = `
            position:fixed;top:0;left:0;right:0;z-index:10000;
            background:linear-gradient(90deg,#fee2e2 0%,#fecaca 100%);
            border-bottom:1px solid #ef4444;
            padding:9px 14px;
            display:flex;align-items:center;justify-content:center;gap:14px;
            font-size:13px;color:#7f1d1d;font-weight:500;
            line-height:1.35;flex-wrap:wrap;
            min-height:${BANNER_HEIGHT}px;box-sizing:border-box;
        `;
        div.innerHTML = `
            <span style="display:flex;align-items:center;gap:8px;max-width:760px;">
                <span style="font-size:18px;flex-shrink:0;">\u26A0\uFE0F</span>
                <span>
                    Die Zahlung f\u00fcr deine zus\u00e4tzlichen Community-Slots ist offen.
                    Deine Communities bleiben weiterhin aktiv \u2014 bitte gleiche die offene
                    Rate aus, damit alles reibungslos weiterl\u00e4uft.
                </span>
            </span>
            <a id="gl-slot-pay-cta" href="${DS24_CUSTOMER_URL}" target="_blank" rel="noopener noreferrer"
               style="background:#dc2626;color:#fff;text-decoration:none;font-weight:600;
                      padding:7px 16px;border-radius:6px;font-size:13px;white-space:nowrap;flex-shrink:0;">
                Jetzt nachzahlen \u2192
            </a>
        `;
        document.body.insertBefore(div, document.body.firstChild);
        recalcPadding();
    }

    /**
     * Setzt body.padding-top so, dass das fixed-Banner den Inhalt nicht
     * ueberdeckt. Beruecksichtigt ein evtl. ebenfalls sichtbares Addon-Banner
     * (gl-addon-banner), damit sich beide nicht ueberlappen.
     */
    function recalcPadding() {
        const payH = document.getElementById(BANNER_ID)?.offsetHeight || 0;
        const addonEl = document.getElementById('gl-addon-banner');
        // Beide Banner sind fixed/top:0. Wenn beide aktiv sind, schieben wir das
        // Addon-Banner unter das (wichtigere) Payment-Banner.
        if (addonEl) {
            addonEl.style.top = payH ? (payH + 'px') : '0';
            const addonH = addonEl.offsetHeight || 0;
            document.body.style.paddingTop = (payH + addonH) + 'px';
        } else {
            document.body.style.paddingTop = payH ? (payH + 'px') : '';
        }
    }

    function ensurePolling() {
        if (pollHandle) return;
        check();
        pollHandle = setInterval(() => {
            if (!isAdminRoute()) {
                clearInterval(pollHandle); pollHandle = null;
                const h = document.getElementById(BANNER_ID); if (h) h.remove();
                recalcPadding();
                return;
            }
            check();
        }, 60000);
    }

    function boot() {
        if (isAdminRoute()) ensurePolling();
        window.addEventListener('popstate', () => setTimeout(() => {
            if (isAdminRoute()) { ensurePolling(); check(); }
            else {
                if (pollHandle) { clearInterval(pollHandle); pollHandle = null; }
                const h = document.getElementById(BANNER_ID); if (h) h.remove();
                recalcPadding();
            }
        }, 250));
    }

    window.glSlotPayBanner = {
        check: check,
        isActive: () => active,
    };

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();

    console.log('[gl-slot-pay-banner v1] Loaded');
})();
