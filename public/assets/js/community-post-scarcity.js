/**
 * community-post-scarcity.js v1.0
 * Verstaerkt den Salespage-CTA-Button und rendert optional einen Scarcity-Countdown.
 *  - Glow-Effekt auf allen Salespage-Buttons (ueber renderSalespageBadge gerendert)
 *  - post.scarcity = {text, expires_at, expired} -> Countdown ueber dem Button
 *  - Bei abgelaufener Scarcity: Button wird deaktiviert + "Angebot abgelaufen"
 * Quelle der Daten: post.scarcity aus /feed + /posts/{id} (Backend v4.2)
 */
(function(){
'use strict';

if (document.getElementById('cps-css')) return;
var s = document.createElement('style'); s.id = 'cps-css';
s.textContent =
 '@keyframes cps-glow{0%,100%{box-shadow:0 0 0 0 rgba(59,130,246,.6),0 2px 6px rgba(59,130,246,.3)}50%{box-shadow:0 0 18px 4px rgba(139,92,246,.55),0 4px 14px rgba(59,130,246,.45)}}' +
 '@keyframes cps-shine{0%{background-position:-200% 50%}100%{background-position:200% 50%}}' +
 '.cps-glow a[data-link]{position:relative;background:linear-gradient(110deg,rgba(59,130,246,.14),rgba(139,92,246,.18),rgba(59,130,246,.14))!important;background-size:200% 100%!important;border:1.5px solid rgba(139,92,246,.45)!important;animation:cps-glow 2.4s ease-in-out infinite,cps-shine 3s linear infinite;font-weight:700!important;padding:12px 22px!important;transition:transform .15s}' +
 '.cps-glow a[data-link]:hover{transform:translateY(-1px) scale(1.02)}' +
 '.cps-scarcity{margin:10px 12px 2px;padding:10px 14px;border-radius:12px;background:linear-gradient(135deg,rgba(239,68,68,.08),rgba(245,158,11,.1));border:1px solid rgba(239,68,68,.25);display:flex;align-items:center;gap:10px;font-size:13px;line-height:1.3;animation:cps-pulse 2s ease-in-out infinite}' +
 '@keyframes cps-pulse{0%,100%{border-color:rgba(239,68,68,.25)}50%{border-color:rgba(239,68,68,.55)}}' +
 '.cps-scarcity-txt{flex:1;font-weight:600;color:var(--text,#1f2937)}' +
 '.cps-scarcity-timer{font-variant-numeric:tabular-nums;font-weight:800;color:#dc2626;background:rgba(255,255,255,.65);padding:4px 10px;border-radius:8px;font-size:13px;white-space:nowrap}' +
 '.cps-expired{background:rgba(156,163,175,.15)!important;border-color:rgba(156,163,175,.35)!important;animation:none}' +
 '.cps-expired .cps-scarcity-timer{background:rgba(156,163,175,.2);color:#6b7280}' +
 '.cps-expired-btn{opacity:.55;pointer-events:none;filter:grayscale(1)}' +
 '@media(max-width:640px){.cps-scarcity{margin:8px 8px 2px;padding:8px 12px;font-size:12px}.cps-scarcity-timer{font-size:12px;padding:3px 8px}}';
document.head.appendChild(s);

function fmtRemaining(ms) {
    if (ms <= 0) return 'abgelaufen';
    var s = Math.floor(ms/1000), d = Math.floor(s/86400); s -= d*86400;
    var h = Math.floor(s/3600); s -= h*3600;
    var m = Math.floor(s/60); s -= m*60;
    if (d > 0) return d + 'd ' + String(h).padStart(2,'0') + 'h ' + String(m).padStart(2,'0') + 'm';
    if (h > 0) return String(h).padStart(2,'0') + ':' + String(m).padStart(2,'0') + ':' + String(s).padStart(2,'0');
    return String(m).padStart(2,'0') + ':' + String(s).padStart(2,'0');
}

function parseExpiry(str) {
    if (!str) return 0;
    var d = String(str);
    if (d.length >= 19 && !d.endsWith('Z') && !/[+-]\d{2}:\d{2}$/.test(d)) d = d.replace(' ','T') + 'Z';
    var t = new Date(d).getTime();
    return isNaN(t) ? 0 : t;
}

var _scarcity = {};  // postId -> {text, expiresMs}

// Feed/Show-API abfangen und scarcity cachen
(function hook(){
    if (typeof API === 'undefined' || !API.get) { setTimeout(hook, 200); return; }
    if (API._cpsHooked) return; API._cpsHooked = true;
    var _o = API.get.bind(API);
    API.get = function(path){
        var p = _o.apply(null, arguments);
        if (typeof path === 'string' && (path.indexOf('/feed') === 0 || path.indexOf('/posts/') === 0)) {
            Promise.resolve(p).then(function(r){
                var list = (r && r.posts) || (r && r.post ? [r.post] : []);
                list.forEach(function(po){
                    if (po && po.id && po.scarcity && po.scarcity.text) {
                        _scarcity[po.id] = { text: po.scarcity.text, expiresMs: parseExpiry(po.scarcity.expires_at) };
                    }
                });
                setTimeout(apply, 60); setTimeout(apply, 300); setTimeout(apply, 900);
            }).catch(function(){});
        }
        return p;
    };
})();

function apply() {
    document.querySelectorAll('.cf-card[data-post-id], .feed-post[data-post-id]').forEach(function(card){
        var id = card.dataset.postId;
        if (!id) return;
        // Salespage-Badge finden (wird von renderSalespageBadge erzeugt, enthaelt <a data-link> mit Gradient-Background)
        var badgeWrap = Array.prototype.find.call(card.querySelectorAll('div'), function(d){
            if (d.dataset.cpsWrapped) return false;
            var a = d.querySelector('a[data-link]');
            return a && a.getAttribute('href') && /rgba\(59,130,246/.test(d.innerHTML);
        });
        if (!badgeWrap || badgeWrap.dataset.cpsWrapped) return;
        badgeWrap.dataset.cpsWrapped = '1';
        badgeWrap.classList.add('cps-glow');

        var sc = _scarcity[id];
        if (!sc) return;

        // Scarcity-Banner DIREKT vor dem Badge einfuegen
        var banner = document.createElement('div');
        banner.className = 'cps-scarcity';
        banner.dataset.cpsBanner = id;
        banner.dataset.cpsExpires = sc.expiresMs;
        banner.innerHTML = '<span>\u23F3</span><span class="cps-scarcity-txt"></span><span class="cps-scarcity-timer"></span>';
        banner.querySelector('.cps-scarcity-txt').textContent = sc.text;
        badgeWrap.parentNode.insertBefore(banner, badgeWrap);
        tick(banner, badgeWrap);
    });
}

function tick(banner, badgeWrap) {
    function update() {
        var exp = parseInt(banner.dataset.cpsExpires, 10) || 0;
        var remaining = exp - Date.now();
        banner.querySelector('.cps-scarcity-timer').textContent = fmtRemaining(remaining);
        if (remaining <= 0) {
            banner.classList.add('cps-expired');
            var a = badgeWrap.querySelector('a[data-link]');
            if (a) { a.classList.add('cps-expired-btn'); a.textContent = '\u23F0 Angebot abgelaufen'; }
            clearInterval(timer);
        }
    }
    update();
    var timer = setInterval(update, 1000);
}

// Neue Cards per MutationObserver (InfiniteScroll)
var mo = new MutationObserver(function(){ apply(); });
function boot(){ if (document.body) mo.observe(document.body, {childList:true, subtree:true}); else setTimeout(boot, 100); }
boot();
})();
