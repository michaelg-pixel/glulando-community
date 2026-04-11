/**
 * glulando — Launch Live Counter Widget v1.0
 * Rendert [live-counter] im Post-Text als animiertes Slot-Widget.
 * Pollt alle 30s fuer Echtzeit-Updates.
 * Admin kann Counter via API updaten:
 *   PATCH /api/v1/admin/launch/slots { sold: 73 }
 *   PATCH /api/v1/admin/launch/slots { increment: 1 }
 *   PATCH /api/v1/admin/launch/slots { total: 200 }
 *
 * 20260412-v001
 */
(function() {
'use strict';

const SHORTCODE = /\[live-counter\]/gi;
const POLL_INTERVAL = 30000;
let lastData = null;
let pollTimer = null;

function authHeaders() {
    const h = {};
    const t = (typeof State !== 'undefined' && State.token) || localStorage.getItem('gl_token');
    if (t) h['Authorization'] = 'Bearer ' + t;
    return h;
}

async function fetchSlots() {
    try {
        const r = await fetch('/api/v1/launch/slots', { headers: authHeaders() });
        const d = await r.json();
        lastData = d;
        return d;
    } catch { return lastData || { total: 100, sold: 0, remaining: 100, pct: 0 }; }
}

function buildWidget(data) {
    const { total, sold, remaining, pct } = data;
    const urgency = remaining <= 10 ? 'lc-urgent' : remaining <= 30 ? 'lc-warm' : '';
    const soldOut = remaining <= 0;

    return `<div class="lc-widget ${urgency}" data-lc-widget>
        <div class="lc-header">
            <span class="lc-fire">${soldOut ? '\uD83D\uDED1' : '\uD83D\uDD25'}</span>
            <span class="lc-title">${soldOut ? 'Ausverkauft!' : 'Limitierte Pl\u00e4tze'}</span>
        </div>
        <div class="lc-bar-wrap">
            <div class="lc-bar" style="width:${Math.min(pct, 100)}%"></div>
        </div>
        <div class="lc-stats">
            <span class="lc-sold"><strong>${sold}</strong> von ${total} vergeben</span>
            <span class="lc-remain">${soldOut
                ? '<span style="color:#ef4444;font-weight:700;">Keine Pl\u00e4tze mehr</span>'
                : '<strong>' + remaining + '</strong> noch frei'
            }</span>
        </div>
        ${remaining > 0 && remaining <= 20
            ? '<div class="lc-urgency-text">\u26A1 Nur noch ' + remaining + ' Pl\u00e4tze \u2014 sichere dir deinen jetzt!</div>'
            : ''
        }
    </div>`;
}

function injectCSS() {
    if (document.getElementById('lc-css')) return;
    const s = document.createElement('style');
    s.id = 'lc-css';
    s.textContent = `
.lc-widget{background:linear-gradient(135deg,#0f172a,#1e1b4b);border:1px solid rgba(99,102,241,.3);
    border-radius:14px;padding:16px;margin:12px 0;color:#e2e8f0;overflow:hidden;}
.lc-widget.lc-warm{border-color:rgba(251,191,36,.4);background:linear-gradient(135deg,#1a1207,#27200a);}
.lc-widget.lc-urgent{border-color:rgba(239,68,68,.4);background:linear-gradient(135deg,#1a0707,#270a0a);
    animation:lcPulse 2s ease infinite;}
@keyframes lcPulse{0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,0)}50%{box-shadow:0 0 16px 2px rgba(239,68,68,.15)}}
.lc-header{display:flex;align-items:center;gap:8px;margin-bottom:12px;}
.lc-fire{font-size:22px;}
.lc-title{font-size:16px;font-weight:700;color:#fff;}
.lc-bar-wrap{height:10px;background:rgba(255,255,255,.1);border-radius:5px;overflow:hidden;margin-bottom:10px;}
.lc-bar{height:100%;border-radius:5px;background:linear-gradient(90deg,#6366f1,#8b5cf6);
    transition:width 1s ease;position:relative;}
.lc-bar::after{content:'';position:absolute;inset:0;
    background:linear-gradient(90deg,transparent 40%,rgba(255,255,255,.2) 50%,transparent 60%);
    animation:lcShimmer 2s ease infinite;}
@keyframes lcShimmer{0%{transform:translateX(-100%)}100%{transform:translateX(200%)}}
.lc-widget.lc-warm .lc-bar{background:linear-gradient(90deg,#f59e0b,#f97316);}
.lc-widget.lc-urgent .lc-bar{background:linear-gradient(90deg,#ef4444,#dc2626);}
.lc-stats{display:flex;justify-content:space-between;font-size:13px;color:#94a3b8;}
.lc-stats strong{color:#fff;}
.lc-remain{text-align:right;}
.lc-urgency-text{margin-top:10px;text-align:center;font-size:13px;font-weight:600;
    color:#fbbf24;animation:lcFade 1.5s ease infinite alternate;}
@keyframes lcFade{0%{opacity:.6}100%{opacity:1}}
@media(max-width:480px){.lc-widget{padding:12px;}.lc-title{font-size:14px;}.lc-stats{font-size:12px;}}
    `;
    document.head.appendChild(s);
}

function renderWidgets() {
    if (!lastData) return;
    document.querySelectorAll('[data-lc-widget]').forEach(w => {
        const parent = w.parentElement;
        if (!parent) return;
        const newHtml = buildWidget(lastData);
        const temp = document.createElement('div');
        temp.innerHTML = newHtml;
        const newWidget = temp.firstElementChild;
        parent.replaceChild(newWidget, w);
    });
}

function scanAndReplace() {
    const textEls = document.querySelectorAll('.post-text, .wa-msg-text, .comment-text');
    textEls.forEach(el => {
        if (el.dataset.lcScanned) return;
        if (!SHORTCODE.test(el.innerHTML)) return;
        el.dataset.lcScanned = '1';
        el.innerHTML = el.innerHTML.replace(SHORTCODE, buildWidget(lastData || { total: 100, sold: 0, remaining: 100, pct: 0 }));
    });
}

function startPolling() {
    if (pollTimer) return;
    pollTimer = setInterval(async () => {
        const hasWidgets = document.querySelector('[data-lc-widget]');
        if (!hasWidgets) return;
        await fetchSlots();
        renderWidgets();
    }, POLL_INTERVAL);
}

// Observer for dynamically loaded posts
const obs = new MutationObserver(() => {
    const els = document.querySelectorAll('.post-text:not([data-lc-scanned]), .wa-msg-text:not([data-lc-scanned])');
    if (els.length) scanAndReplace();
});

async function init() {
    injectCSS();
    await fetchSlots();
    scanAndReplace();
    startPolling();
    obs.observe(document.body, { childList: true, subtree: true });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => setTimeout(init, 1000));
} else {
    setTimeout(init, 1000);
}

})();
