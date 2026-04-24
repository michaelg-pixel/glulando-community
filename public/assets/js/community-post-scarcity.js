/**
 * community-post-scarcity.js v1.2
 * v1.2: Erkennt auch CTA-Buttons aus community-cta-render (.ccr-wrap mit .ccr-btn)
 *         Banner direkt ueber dem jeweiligen Button + full-width
 * v1.1: Salespage-Button Glow + polished Banner
 * v1.0: Initial
 */
(function(){
'use strict';
if (document.getElementById('cps-css')) return;
var s = document.createElement('style'); s.id = 'cps-css';
s.textContent =
 /* Glow-Aufwertung nur fuer alte Salespage-Badges (a[data-link]) */
 '@keyframes cps-glow{0%,100%{box-shadow:0 0 0 0 rgba(59,130,246,.55),0 2px 6px rgba(59,130,246,.28)}50%{box-shadow:0 0 22px 5px rgba(139,92,246,.55),0 6px 18px rgba(59,130,246,.4)}}' +
 '@keyframes cps-shine{0%{background-position:-200% 50%}100%{background-position:200% 50%}}' +
 '.cps-glow{margin:10px 12px !important;text-align:center}' +
 '.cps-glow a[data-link]{display:flex !important;width:100% !important;align-items:center;justify-content:center;gap:8px;box-sizing:border-box;position:relative;background:linear-gradient(110deg,rgba(59,130,246,.16),rgba(139,92,246,.22),rgba(59,130,246,.16))!important;background-size:200% 100%!important;border:1.5px solid rgba(139,92,246,.5)!important;animation:cps-glow 2.4s ease-in-out infinite,cps-shine 3s linear infinite;font-weight:700!important;padding:14px 22px!important;border-radius:12px !important;transition:transform .15s;text-decoration:none}' +

 /* SCARCITY-Banner */
 '@keyframes cps-pulse{0%,100%{border-color:#fca5a5;box-shadow:0 2px 10px rgba(239,68,68,.1)}50%{border-color:#ef4444;box-shadow:0 4px 18px rgba(239,68,68,.22)}}' +
 '@keyframes cps-shake{0%,100%{transform:rotate(0) scale(1)}25%{transform:rotate(-10deg) scale(1.1)}75%{transform:rotate(10deg) scale(1.1)}}' +
 '.cps-scarcity{margin:12px 16px 8px;padding:12px 14px;border-radius:14px;background:linear-gradient(135deg,#fef2f2 0%,#fff7ed 100%);border:1.5px solid #fca5a5;display:flex;align-items:center;gap:12px;font-size:14px;line-height:1.35;box-shadow:0 2px 10px rgba(239,68,68,.1);animation:cps-pulse 2.6s ease-in-out infinite;flex-wrap:wrap}' +
 '.cps-scarcity-icon{font-size:22px;display:inline-block;animation:cps-shake 2.2s ease-in-out infinite;flex-shrink:0;line-height:1}' +
 '.cps-scarcity-txt{flex:1;min-width:140px;font-weight:700;color:#991b1b;letter-spacing:-.01em}' +
 '.cps-scarcity-timer{font-variant-numeric:tabular-nums;font-weight:800;color:#fff;background:linear-gradient(135deg,#dc2626 0%,#f97316 100%);padding:7px 14px;border-radius:10px;font-size:14px;white-space:nowrap;box-shadow:0 2px 6px rgba(220,38,38,.35);letter-spacing:.02em;flex-shrink:0}' +
 '.cps-expired{background:linear-gradient(135deg,#f3f4f6,#e5e7eb)!important;border-color:#d1d5db!important;animation:none;box-shadow:none!important}' +
 '.cps-expired .cps-scarcity-icon{animation:none;opacity:.5}' +
 '.cps-expired .cps-scarcity-txt{color:#6b7280}' +
 '.cps-expired .cps-scarcity-timer{background:#9ca3af!important;color:#fff;box-shadow:none}' +
 '.cps-expired-btn{opacity:.5!important;pointer-events:none!important;filter:grayscale(1)!important;animation:none!important}' +
 '@media(max-width:640px){.cps-scarcity{margin:8px 12px 6px;padding:10px 12px;gap:10px;font-size:13px}.cps-scarcity-icon{font-size:20px}.cps-scarcity-timer{font-size:13px;padding:6px 11px}}';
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

var _scarcity = {};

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
                setTimeout(apply, 80); setTimeout(apply, 400); setTimeout(apply, 1000);
            }).catch(function(){});
        }
        return p;
    };
})();

function apply() {
    document.querySelectorAll('.cf-card[data-post-id], .feed-post[data-post-id]').forEach(function(card){
        var id = card.dataset.postId;
        if (!id) return;
        var sc = _scarcity[id];

        // v1.2: Primaer-Target ist .ccr-wrap (community-cta-render), Fallback altes Salespage-Badge
        var targetWrap = card.querySelector('.ccr-wrap:not([data-cps-wrapped])');
        var targetBtn = null;
        if (targetWrap) {
            targetBtn = targetWrap.querySelector('.ccr-btn:not(.founder)');
        } else {
            var badgeWrap = Array.prototype.find.call(card.querySelectorAll('div'), function(d){
                if (d.dataset.cpsWrapped) return false;
                var a = d.querySelector('a[data-link]');
                return a && a.getAttribute('href') && /rgba\(59,130,246/.test(d.innerHTML);
            });
            if (badgeWrap) { targetWrap = badgeWrap; targetWrap.classList.add('cps-glow'); targetBtn = badgeWrap.querySelector('a[data-link]'); }
        }

        if (!targetWrap || targetWrap.dataset.cpsWrapped) return;
        targetWrap.dataset.cpsWrapped = '1';

        if (!sc) return;

        var banner = document.createElement('div');
        banner.className = 'cps-scarcity';
        banner.dataset.cpsExpires = sc.expiresMs;
        banner.innerHTML = '<span class="cps-scarcity-icon">\u23F3</span><span class="cps-scarcity-txt"></span><span class="cps-scarcity-timer"></span>';
        banner.querySelector('.cps-scarcity-txt').textContent = sc.text;
        targetWrap.parentNode.insertBefore(banner, targetWrap);
        tick(banner, targetBtn);
    });
}

function tick(banner, btn) {
    function update() {
        var exp = parseInt(banner.dataset.cpsExpires, 10) || 0;
        var remaining = exp - Date.now();
        banner.querySelector('.cps-scarcity-timer').textContent = fmtRemaining(remaining);
        if (remaining <= 0) {
            banner.classList.add('cps-expired');
            if (btn) { btn.classList.add('cps-expired-btn'); btn.textContent = '\u23F0 Angebot abgelaufen'; }
            clearInterval(timer);
        }
    }
    update();
    var timer = setInterval(update, 1000);
}

var mo = new MutationObserver(function(){ apply(); });
function boot(){ if (document.body) mo.observe(document.body, {childList:true, subtree:true}); else setTimeout(boot, 100); }
boot();
})();
