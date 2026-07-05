/**
 * glulando — Admin Push A/B-Ergebnisse v1.0
 * Ergänzt das Analytics-Tab von /admin/push (admin-push.js v2.6) OHNE die
 * Datei anzufassen: rendert eine Karte "A/B-Test Ergebnisse", die pro
 * Kampagne Titel A vs. B gegenüberstellt, die CTR vergleicht und den
 * Gewinner markiert. Rein lesend (GET /campaign/analytics/ab). Mobil-optimiert.
 */
(function () {
    'use strict';
    const API = '/api/v1/admin/push/campaign/analytics/ab';
    let busy = false;

    function tok() { return (typeof State !== 'undefined' && State.token) ? State.token : localStorage.getItem('gl_token'); }
    function esc(s) { return String(s || '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); }
    function ctrCls(c) { return c >= 10 ? 'good' : (c >= 3 ? 'mid' : 'low'); }

    function ensureStyle() {
        if (document.getElementById('glab-style')) return;
        const s = document.createElement('style');
        s.id = 'glab-style';
        s.textContent = `
        #glab-card{margin-top:14px;}
        .glab-pair{padding:10px 12px;border-radius:9px;background:#f9fafb;border:1px solid #f3f4f6;margin-bottom:10px;}
        .glab-pair-meta{font-size:11px;color:#9ca3af;margin-bottom:8px;}
        .glab-vars{display:grid;grid-template-columns:1fr 1fr;gap:8px;}
        @media(max-width:560px){.glab-vars{grid-template-columns:1fr;}}
        .glab-var{padding:8px 10px;border-radius:8px;background:#fff;border:1px solid #e5e7eb;position:relative;}
        .glab-var.win{border-color:#22c55e;box-shadow:0 0 0 1px rgba(34,197,94,.35);}
        .glab-var-tag{font-size:10px;font-weight:700;letter-spacing:.5px;color:#6b7280;text-transform:uppercase;margin-bottom:3px;display:flex;align-items:center;gap:5px;}
        .glab-var.win .glab-var-tag{color:#16a34a;}
        .glab-var-title{font-size:13px;font-weight:600;color:#111;line-height:1.35;margin-bottom:6px;word-break:break-word;}
        .glab-var-stats{display:flex;align-items:center;justify-content:space-between;gap:8px;}
        .glab-var-nums{font-size:11px;color:#6b7280;}
        `;
        document.head.appendChild(s);
    }

    function renderVar(tag, v, isWin) {
        return `<div class="glab-var${isWin ? ' win' : ''}">
            <div class="glab-var-tag">Variante ${tag}${isWin ? ' 🏆 Gewinner' : ''}</div>
            <div class="glab-var-title">${esc(v.title)}</div>
            <div class="glab-var-stats">
                <span class="glab-var-nums">${v.sent} gesendet · ${v.clicked} Klicks</span>
                <span class="pn-ctr ${ctrCls(v.ctr)}">${v.ctr}%</span>
            </div>
        </div>`;
    }

    function renderPairs(pairs) {
        if (!pairs.length) {
            return `<div class="pn-empty">Noch keine A/B-Tests gesendet. Aktiviere beim Senden „🧪 A/B-Test" für zwei Titel-Varianten.</div>`;
        }
        return pairs.map(p => {
            const date = new Date(String(p.created_at).replace(' ', 'T')).toLocaleString('de-DE', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
            const tie = p.winner === 'tie';
            const note = tie ? '<div class="glab-pair-meta">⚖️ Unentschieden — gleiche CTR (evtl. noch zu wenige Klicks).</div>' : '';
            return `<div class="glab-pair">
                <div class="glab-pair-meta">📅 ${date}${p.body ? ' · ' + esc(p.body) : ''}</div>
                <div class="glab-vars">
                    ${renderVar('A', p.a, p.winner === 'a')}
                    ${renderVar('B', p.b, p.winner === 'b')}
                </div>
                ${note}
            </div>`;
        }).join('');
    }

    async function loadAndRender() {
        const pane = document.getElementById('pn-tab-analytics');
        if (!pane || busy) return;
        // Erst rendern, wenn das Analytics-Tab tatsächlich befüllt + sichtbar ist
        if (pane.style.display === 'none' || !pane.querySelector('.pn-kpi-grid')) return;
        if (document.getElementById('glab-card')) return;
        busy = true;
        ensureStyle();

        const card = document.createElement('div');
        card.className = 'pn-card';
        card.id = 'glab-card';
        card.innerHTML = `<div class="pn-card-title">🧪 A/B-Test Ergebnisse</div><div id="glab-body"><div class="pn-empty">⏳ Lade...</div></div>`;
        pane.appendChild(card);

        try {
            const res = await fetch(API, { headers: { 'Authorization': 'Bearer ' + tok() } });
            const json = await res.json();
            const pairs = (json && json.data ? json.data.pairs : json.pairs) || [];
            const body = document.getElementById('glab-body');
            if (body) body.innerHTML = renderPairs(pairs);
        } catch (e) {
            const body = document.getElementById('glab-body');
            if (body) body.innerHTML = '<div class="pn-empty">Fehler beim Laden der A/B-Daten</div>';
        }
        busy = false;
    }

    function boot() {
        const obs = new MutationObserver(() => {
            if (location.pathname.indexOf('/admin/push') !== 0) return;
            const pane = document.getElementById('pn-tab-analytics');
            // Karte entfernen, wenn Analytics-Tab neu gerendert/verlassen wurde
            if (!pane || pane.style.display === 'none') return;
            loadAndRender();
        });
        obs.observe(document.body, { childList: true, subtree: true });
        if (location.pathname.indexOf('/admin/push') === 0) loadAndRender();
    }
    if (document.body) boot();
    else document.addEventListener('DOMContentLoaded', boot);
})();
