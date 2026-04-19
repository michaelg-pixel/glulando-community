/**
 * chat-sales-cards.js — v1.0
 * Rendert sales_cards aus der Chat-API-Response inline im Chat.
 *
 * Patch-Strategie: Wrappt API.post('/chat/message') transparent und
 * rendert eingehende sales_cards im letzten AI-Bubble. Auto-Routing
 * wird durch einen kleinen Hinweis-Chip unter der Bubble signalisiert.
 *
 * Kein Eingriff in chat-v3.js — rein additiv.
 */
(function () {
    'use strict';

    function patch() {
        if (typeof API === 'undefined' || !API.post) {
            setTimeout(patch, 200);
            return;
        }

        const originalPost = API.post.bind(API);
        API.post = async function (path, body) {
            const res = await originalPost(path, body);
            // Nur bei /chat/message nachbearbeiten
            if (path === '/chat/message' && res && typeof res === 'object') {
                setTimeout(() => injectSalesUI(res), 50);
            }
            return res;
        };
    }

    /** Findet die zuletzt gerenderte AI-Bubble im Chat */
    function findLastAiBubble() {
        const wrap = document.getElementById('cv3m');
        if (!wrap) return null;
        const bubbles = wrap.querySelectorAll('.cb.a');
        return bubbles[bubbles.length - 1] || null;
    }

    /** Haengt Cards + Routing-Hint an die letzte AI-Bubble an */
    function injectSalesUI(res) {
        const bubble = findLastAiBubble();
        if (!bubble) return;

        // Schon behandelt? (Doppel-Injection verhindern)
        if (bubble.dataset.salesInjected === '1') return;
        bubble.dataset.salesInjected = '1';

        // Auto-Routing-Hinweis
        if (res.auto_routed && res.routing_signal) {
            const hint = document.createElement('div');
            hint.className = 'sc-hint';
            const signal = res.routing_signal.signal || '';
            const labels = {
                'budget_inquiry':   '\ud83d\udcb0 Budget-Frage erkannt',
                'product_interest': '\ud83d\udecd\ufe0f Produkt-Interesse erkannt',
                'ready_to_buy':     '\u2705 Kaufbereitschaft erkannt',
                'objection_raised': '\ud83e\udd14 Einwand erkannt',
                'pain_expressed':   '\ud83d\udca1 Herausforderung erkannt',
            };
            hint.textContent = labels[signal] || '\ud83e\udd16 Sales-Agent aktiv';
            bubble.appendChild(hint);
        }

        // Sales-Cards rendern
        const cards = res.sales_cards || [];
        if (!cards.length) {
            const wrap = document.getElementById('cv3m');
            if (wrap) wrap.scrollTop = wrap.scrollHeight;
            return;
        }

        const container = document.createElement('div');
        container.className = 'sc-cards';

        cards.forEach(card => {
            const el = renderCard(card);
            if (el) container.appendChild(el);
        });

        bubble.appendChild(container);

        const wrap = document.getElementById('cv3m');
        if (wrap) wrap.scrollTop = wrap.scrollHeight;
    }

    function renderCard(card) {
        switch (card.type) {
            case 'product_offer':  return productOfferCard(card);
            case 'checkout_cta':   return checkoutCard(card);
            case 'booking_cta':    return bookingCard(card);
            default: return null;
        }
    }

    function escapeHtml(s) {
        const d = document.createElement('div');
        d.textContent = s == null ? '' : String(s);
        return d.innerHTML;
    }

    function formatPrice(eur, billing) {
        if (!eur) return '';
        const p = new Intl.NumberFormat('de-DE', { style: 'currency', currency: 'EUR' }).format(eur);
        if (billing === 'recurring') return p + ' / Monat';
        if (billing === 'free') return 'Kostenlos';
        return p;
    }

    function productOfferCard(card) {
        const el = document.createElement('div');
        el.className = 'sc-card sc-product';
        const img = card.image
            ? `<img src="${escapeHtml(card.image)}" alt="" class="sc-img">`
            : '<div class="sc-img sc-img-ph">\ud83d\udecd\ufe0f</div>';
        el.innerHTML = `
            ${img}
            <div class="sc-body">
                <div class="sc-title">${escapeHtml(card.title)}</div>
                ${card.description ? `<div class="sc-desc">${escapeHtml(card.description)}</div>` : ''}
                <div class="sc-row">
                    <span class="sc-price">${escapeHtml(formatPrice(card.price_eur, card.billing))}</span>
                    <button class="sc-btn sc-btn-primary" data-action="checkout" data-pid="${card.product_id}">
                        ${escapeHtml(card.cta_label || 'Jetzt ansehen')}
                    </button>
                </div>
            </div>`;
        el.querySelector('[data-action="checkout"]')?.addEventListener('click', async (e) => {
            const btn = e.currentTarget;
            const pid = btn.dataset.pid;
            btn.disabled = true;
            btn.textContent = 'Lade...';
            // Sende Folge-Nachricht fuer Checkout-Generierung
            if (typeof API !== 'undefined') {
                try {
                    const r = await API.post('/chat/message', {
                        message: `Ja, ich moechte Produkt #${pid} kaufen. Bitte erstelle mir den Checkout-Link.`,
                        agent: 'sales',
                    });
                    if (r?.message && typeof window.addAi === 'function') {
                        window.addAi(r.model || 'Sales-Agent', r.message, r.model);
                    }
                } catch (err) {
                    btn.textContent = 'Fehler';
                }
            }
        });
        return el;
    }

    function checkoutCard(card) {
        const el = document.createElement('div');
        el.className = 'sc-card sc-checkout';
        el.innerHTML = `
            <div class="sc-body">
                <div class="sc-title">\ud83d\udcb3 ${escapeHtml(card.title)}</div>
                <div class="sc-row">
                    <span class="sc-price">${escapeHtml(formatPrice(card.price_eur))}</span>
                    <a href="${escapeHtml(card.cta_url)}" target="_blank" rel="noopener" class="sc-btn sc-btn-primary">
                        ${escapeHtml(card.cta_label || 'Zum Checkout')}
                    </a>
                </div>
                ${card.coupon ? `<div class="sc-coupon">Coupon: <code>${escapeHtml(card.coupon)}</code></div>` : ''}
            </div>`;
        return el;
    }

    function bookingCard(card) {
        const el = document.createElement('div');
        el.className = 'sc-card sc-booking';
        el.innerHTML = `
            <div class="sc-body">
                <div class="sc-title">\ud83d\udcc5 ${escapeHtml(card.title)}</div>
                <a href="${escapeHtml(card.cta_url)}" target="_blank" rel="noopener" class="sc-btn sc-btn-primary">
                    ${escapeHtml(card.cta_label || 'Termin buchen')}
                </a>
            </div>`;
        return el;
    }

    // === Styles — minimal, mobile-first ===
    function injectStyles() {
        if (document.getElementById('sc-cards-css')) return;
        const s = document.createElement('style');
        s.id = 'sc-cards-css';
        s.textContent = `
.sc-hint{display:inline-block;margin-top:6px;padding:3px 10px;font-size:11px;background:var(--primary,#2563eb);color:#fff;border-radius:10px;opacity:.85}
.sc-cards{margin-top:10px;display:flex;flex-direction:column;gap:10px}
.sc-card{background:var(--bg-card,#fff);border:1px solid var(--border,#e5e7eb);border-radius:12px;overflow:hidden;box-shadow:0 2px 6px rgba(0,0,0,.04);display:flex;flex-direction:column}
.sc-product{flex-direction:row;align-items:stretch}
.sc-img{width:88px;height:88px;object-fit:cover;flex-shrink:0;background:#f3f4f6}
.sc-img-ph{display:flex;align-items:center;justify-content:center;font-size:32px}
.sc-body{padding:10px 12px;flex:1;display:flex;flex-direction:column;gap:6px;min-width:0}
.sc-title{font-size:14px;font-weight:600;color:var(--text,#111);line-height:1.3}
.sc-desc{font-size:12px;color:var(--text-muted,#6b7280);line-height:1.4;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.sc-row{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-top:auto;flex-wrap:wrap}
.sc-price{font-size:14px;font-weight:700;color:var(--primary,#2563eb)}
.sc-btn{display:inline-block;padding:7px 14px;font-size:13px;border-radius:8px;border:0;cursor:pointer;text-decoration:none;font-weight:500;transition:.15s;white-space:nowrap}
.sc-btn-primary{background:var(--primary,#2563eb);color:#fff}
.sc-btn-primary:hover{opacity:.9}
.sc-btn:disabled{opacity:.5;cursor:not-allowed}
.sc-coupon{font-size:12px;color:var(--text-muted,#6b7280);margin-top:4px}
.sc-coupon code{background:var(--bg-secondary,#f3f4f6);padding:1px 6px;border-radius:4px;font-family:monospace}
@media(max-width:480px){.sc-product{flex-direction:column}.sc-img{width:100%;height:120px}}
`;
        document.head.appendChild(s);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => { injectStyles(); patch(); });
    } else {
        injectStyles();
        patch();
    }
})();
