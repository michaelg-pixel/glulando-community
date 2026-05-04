/**
 * community-counter-render.js v1.0
 * Rendert Token [live-counter:total:sold] inline in Posts als Slot-Counter-Widget.
 * Lite-Variante: Werte stehen direkt im Post-Content (keine Server-Persistenz noetig).
 * Pendant zum Composer-Eingabe-Panel in admin-composer-extras.js.
 */
(function(){
'use strict';

if (document.getElementById('glc-counter-css')) return;
var st = document.createElement('style'); st.id = 'glc-counter-css';
st.textContent =
 '.glc-counter{background:linear-gradient(135deg,#0f172a,#1e293b);border-radius:12px;padding:14px 16px;margin:12px 0;text-align:center;color:#fff;border:1px solid #334155;box-shadow:0 2px 8px rgba(15,23,42,.15)}'+
 '.glc-counter-label{font-size:11px;opacity:.7;text-transform:uppercase;letter-spacing:.6px;font-weight:600;margin-bottom:4px}'+
 '.glc-counter-num{font-size:32px;font-weight:900;letter-spacing:-.02em;line-height:1.1}'+
 '.glc-counter-num small{font-size:13px;font-weight:600;opacity:.65;margin-left:6px}'+
 '.glc-counter-bar{height:8px;background:rgba(255,255,255,.1);border-radius:4px;margin:10px 0 0;overflow:hidden}'+
 '.glc-counter-fill{height:100%;border-radius:4px;background:linear-gradient(90deg,#10b981,#3b82f6);transition:width .4s ease}'+
 '.glc-counter.warn .glc-counter-fill{background:linear-gradient(90deg,#f59e0b,#ef4444)}'+
 '.glc-counter.crit .glc-counter-fill{background:linear-gradient(90deg,#ef4444,#dc2626)}'+
 '.glc-counter.crit .glc-counter-num{color:#fca5a5}'+
 '.glc-counter-sub{font-size:12px;opacity:.6;margin-top:6px}'+
 '.glc-counter.sold-out{background:linear-gradient(135deg,#7f1d1d,#991b1b);border-color:#b91c1c}'+
 '.glc-counter.sold-out .glc-counter-num{color:#fff}'+
 '@media(max-width:480px){.glc-counter{padding:12px 14px;margin:10px 0}.glc-counter-num{font-size:26px}.glc-counter-num small{font-size:12px}}';
document.head.appendChild(st);

var TOKEN_RE = /\[live-counter:(\d+):(\d+)\]/g;

function buildCounter(total, sold) {
    if (total < 1) total = 1;
    if (sold < 0) sold = 0;
    if (sold > total) sold = total;
    var avail = total - sold;
    var pct = Math.round(sold / total * 100);
    var cls = '';
    if (avail === 0) cls = 'sold-out';
    else if (pct >= 90) cls = 'crit';
    else if (pct >= 70) cls = 'warn';

    if (avail === 0) {
        return '<div class="glc-counter ' + cls + '">' +
               '<div class="glc-counter-label">\u26d4 Ausverkauft</div>' +
               '<div class="glc-counter-num">0<small>von ' + total + '</small></div>' +
               '<div class="glc-counter-sub">Alle Pl\u00e4tze vergeben</div>' +
               '</div>';
    }
    return '<div class="glc-counter ' + cls + '">' +
           '<div class="glc-counter-label">\ud83d\udcca Noch verf\u00fcgbar</div>' +
           '<div class="glc-counter-num">' + avail + '<small>von ' + total + '</small></div>' +
           '<div class="glc-counter-bar"><div class="glc-counter-fill" style="width:' + pct + '%"></div></div>' +
           '<div class="glc-counter-sub">' + sold + ' bereits vergeben</div>' +
           '</div>';
}

function processNode(node) {
    if (!node || node.nodeType !== 1) return;
    var html = node.innerHTML;
    if (!html || html.indexOf('[live-counter') === -1) return;
    var replaced = html.replace(TOKEN_RE, function(_, t, s){
        return buildCounter(parseInt(t, 10), parseInt(s, 10));
    });
    if (replaced !== html) node.innerHTML = replaced;
}

function scan(root) {
    var r = root || document;
    if (r.nodeType !== 1 && r.nodeType !== 9) return;
    // Direkt-Match
    if (r.matches && (r.matches('.post-content') || r.matches('.cf-card-content'))) {
        processNode(r);
    }
    // Nested-Match
    if (r.querySelectorAll) {
        r.querySelectorAll('.post-content, .cf-card-content').forEach(processNode);
    }
}

var mo = new MutationObserver(function(muts){
    muts.forEach(function(m){
        m.addedNodes.forEach(function(n){ scan(n); });
        // Edit-Save setzt innerHTML neu — Char-/Text-Mutations koennen wir auch abfangen
        if (m.type === 'childList' && m.target && m.target.nodeType === 1) {
            if (m.target.classList && (m.target.classList.contains('post-content') || m.target.classList.contains('cf-card-content'))) {
                processNode(m.target);
            }
        }
    });
});

function boot() {
    if (!document.body) { setTimeout(boot, 100); return; }
    mo.observe(document.body, { childList: true, subtree: true });
    scan(document);
}
boot();
})();
