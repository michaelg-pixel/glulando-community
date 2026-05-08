/**
 * community-widgets-extras-patch.js v1.0
 *
 * Erweitert community-widgets-sidebar.js um Renderer fuer 5 neue Widget-Typen:
 *  - bestsellers
 *  - deal_of_the_day  (mit Live-Countdown)
 *  - recommendation_carousel
 *  - paid_spaces_cta
 *  - trending_posts
 *
 * + Click-Tracking auf Affiliate-Buttons (POST /community/widgets/click).
 *
 * Mechanik: Wir hooken in den globalen Render-Switch. Da der Original-Renderer
 * im IIFE gekapselt ist, nutzen wir einen MutationObserver der nach dem Render
 * leere Karten mit unseren Daten fuellt — und ein delegiertes Click-Listener
 * fuer Affiliate-CTAs.
 */
(function(){
'use strict';

var EXTRA_TYPES = ['bestsellers','deal_of_the_day','recommendation_carousel','paid_spaces_cta','trending_posts'];

function esc(s){ return !s?'':String(s).replace(/[&<>"']/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];}); }
function fmtPrice(p, cur){ if(!p || p<=0) return ''; return Math.round(p) + ' ' + (cur||'EUR').toUpperCase(); }

/* ── Renderer ────────────────────────────────────────────────── */
function renderBestsellers(d){
    var items = (d && d.items) || [];
    if(!items.length) return '<div class="cw-empty">Noch keine Bestseller</div>';
    return items.map(function(p){
        var price = fmtPrice(p.price, p.currency);
        var img = p.image
            ? '<img src="'+esc(p.image)+'" style="width:36px;height:36px;border-radius:6px;object-fit:cover;flex-shrink:0">'
            : '<div style="width:36px;height:36px;border-radius:6px;background:#e2e8f0;flex-shrink:0"></div>';
        return '<a class="cw-bs-item" data-track-pid="'+p.id+'" data-track-type="bestsellers" href="'+esc(p.url||'#')+'" target="_blank" rel="noopener" style="display:flex;align-items:center;gap:8px;padding:6px 0;border-bottom:1px solid #f1f5f9;text-decoration:none;color:inherit">' +
            img +
            '<div style="flex:1;min-width:0"><div style="font-size:11px;font-weight:600;line-height:1.3;color:#1e293b;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">'+esc(p.name||'')+'</div>' +
            (price?'<div style="font-size:10px;color:#00a884;font-weight:700;margin-top:1px">'+price+'</div>':'') +
            '</div></a>';
    }).join('');
}

function renderDealOfTheDay(d){
    if(!d || !d.name) return '<div class="cw-empty">Kein Deal heute</div>';
    var price = fmtPrice(d.price, d.currency);
    var img = d.image ? '<img class="cw-rec-img" src="'+esc(d.image)+'">' : '';
    var badge = d.discount_pct
        ? '<span style="position:absolute;top:6px;right:6px;background:#ef4444;color:#fff;font-size:10px;font-weight:800;padding:3px 7px;border-radius:6px">-'+d.discount_pct+'%</span>'
        : '';
    var endsAt = (d.ends_at || 0) * 1000;
    var cta = '<a class="cw-cta" data-track-pid="'+d.id+'" data-track-type="deal_of_the_day" href="'+esc(d.url||'#')+'" target="_blank" rel="noopener">Sichern'+(price?' &middot; '+price:'')+'</a>';
    return '<div style="position:relative">'+img+badge+'</div>' +
        '<div style="font-weight:700;font-size:12px;line-height:1.3;margin-top:6px">'+esc((d.name||'').substring(0,60))+'</div>' +
        '<div class="cw-deal-cd" data-ends="'+endsAt+'" style="font-size:11px;color:#ef4444;font-weight:700;margin-top:4px;font-variant-numeric:tabular-nums"></div>' +
        cta;
}

function renderRecCarousel(d){
    var items = (d && d.items) || [];
    if(!items.length) return '<div class="cw-empty">Keine Empfehlungen</div>';
    var slides = items.map(function(p, i){
        var price = fmtPrice(p.price, p.currency);
        var img = p.image ? '<img style="width:100%;aspect-ratio:16/9;object-fit:cover;border-radius:8px" src="'+esc(p.image)+'">' : '';
        return '<div class="cw-cs-slide" data-idx="'+i+'" style="display:'+(i===0?'block':'none')+'">' +
            img +
            '<div style="font-weight:700;font-size:12px;line-height:1.3;margin-top:6px">'+esc((p.name||'').substring(0,60))+'</div>' +
            '<a class="cw-cta" data-track-pid="'+p.id+'" data-track-type="recommendation_carousel" href="'+esc(p.url||'#')+'" target="_blank" rel="noopener">Anschauen'+(price?' &middot; '+price:'')+'</a>' +
            '</div>';
    }).join('');
    var dots = items.map(function(_,i){
        return '<button class="cw-cs-dot" data-idx="'+i+'" style="width:7px;height:7px;border-radius:50%;border:none;padding:0;cursor:pointer;background:'+(i===0?'#00a884':'#cbd5e1')+'"></button>';
    }).join('');
    return '<div class="cw-cs-wrap">'+slides+'</div>' +
        '<div style="display:flex;justify-content:center;gap:6px;margin-top:6px">'+dots+'</div>';
}

function renderPaidSpaces(d){
    var items = (d && d.items) || [];
    if(!items.length) return '<div class="cw-empty">Keine Premium-Spaces</div>';
    return items.map(function(s){
        var price = s.price>0 ? Math.round(s.price)+'\u20AC' + (s.interval==='monthly'?'/Mo':(s.interval==='yearly'?'/Jahr':'')) : 'Premium';
        return '<a href="'+esc(s.url||'#')+'" data-link style="display:flex;align-items:center;gap:8px;padding:7px 0;border-bottom:1px solid #f1f5f9;text-decoration:none;color:inherit">' +
            '<div style="width:32px;height:32px;border-radius:8px;background:linear-gradient(135deg,#F59E0B,#D97706);display:flex;align-items:center;justify-content:center;font-size:16px;color:#fff;flex-shrink:0">'+(s.icon||'\u{1F451}')+'</div>' +
            '<div style="flex:1;min-width:0"><div style="font-size:12px;font-weight:700;line-height:1.3;color:#1e293b;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">'+esc(s.name||'')+'</div>' +
            '<div style="font-size:10px;color:#F59E0B;font-weight:700;margin-top:1px">'+esc(price)+'</div></div>' +
            '<span style="color:#cbd5e1;font-size:14px;flex-shrink:0">&rsaquo;</span>' +
            '</a>';
    }).join('');
}

function renderTrending(d){
    var items = (d && d.items) || [];
    if(!items.length) return '<div class="cw-empty">Noch keine Trends</div>';
    return items.map(function(p, i){
        var medal = i===0?'\u{1F947}':(i===1?'\u{1F948}':'\u{1F949}');
        return '<a href="/posts/'+p.id+'" data-link style="display:flex;align-items:flex-start;gap:7px;padding:7px 0;border-bottom:1px solid #f1f5f9;text-decoration:none;color:inherit">' +
            '<span style="font-size:16px;flex-shrink:0;line-height:1.2">'+medal+'</span>' +
            '<div style="flex:1;min-width:0">' +
                '<div style="font-size:11px;color:#1e293b;line-height:1.4">'+esc(p.snippet||'')+'</div>' +
                '<div style="font-size:10px;color:#94a3b8;margin-top:2px">'+esc(p.author||'?')+' &middot; \u2764 '+p.likes+' &middot; \u{1F4AC} '+p.comments+'</div>' +
            '</div></a>';
    }).join('');
}

var RENDERERS = {
    bestsellers: renderBestsellers,
    deal_of_the_day: renderDealOfTheDay,
    recommendation_carousel: renderRecCarousel,
    paid_spaces_cta: renderPaidSpaces,
    trending_posts: renderTrending,
};

/* ── Patch in den Sidebar-Renderer einklinken ─────────────────── */
function patchEmptyCards(scope){
    if(!scope) return;
    scope.querySelectorAll('.cw-card[data-w-id]').forEach(function(card){
        // Schon gerendert? (Body hat schon Inhalt)
        var head = card.querySelector('.cw-h');
        if(!head) return;
        var body = head.nextSibling;
        // Original-Renderer schreibt fuer unbekannte Typen "<div class="cw-empty">{type}</div>"
        var emptyHook = card.querySelector('.cw-empty');
        if(!emptyHook) return;
        var typeFromEmpty = (emptyHook.textContent || '').trim();
        if(EXTRA_TYPES.indexOf(typeFromEmpty) < 0) return;
        // Daten aus dem _community-State holen — dafuer triggern wir das letzte
        // API-Result aus window.__cwData, das wir unten verfuegbar machen
        var wid = card.dataset.wId;
        var w = (window.__cwLatestWidgets || []).find(function(x){ return x.id == wid; });
        if(!w) return;
        var fn = RENDERERS[w.type];
        if(!fn) return;
        emptyHook.outerHTML = fn(w.data || {});
        bindCarousel(card);
    });
}

function bindCarousel(scope){
    scope.querySelectorAll('.cw-cs-wrap').forEach(function(wrap){
        var dots = scope.querySelectorAll('.cw-cs-dot');
        var slides = wrap.querySelectorAll('.cw-cs-slide');
        if(!dots.length || !slides.length) return;
        var auto = setInterval(function(){
            var current = -1;
            slides.forEach(function(s,i){ if(s.style.display !== 'none') current = i; });
            var next = (current + 1) % slides.length;
            slides.forEach(function(s,i){ s.style.display = i===next?'block':'none'; });
            dots.forEach(function(d,i){ d.style.background = i===next?'#00a884':'#cbd5e1'; });
        }, 5000);
        wrap.addEventListener('mouseenter', function(){ clearInterval(auto); });
        dots.forEach(function(dot){
            dot.onclick = function(e){
                e.preventDefault(); e.stopPropagation();
                var idx = parseInt(dot.dataset.idx,10) || 0;
                slides.forEach(function(s,i){ s.style.display = i===idx?'block':'none'; });
                dots.forEach(function(d,i){ d.style.background = i===idx?'#00a884':'#cbd5e1'; });
            };
        });
    });
}

function startCountdowns(){
    setInterval(function(){
        document.querySelectorAll('.cw-deal-cd').forEach(function(el){
            var ends = parseInt(el.dataset.ends,10) || 0;
            var diff = ends - Date.now();
            if(diff <= 0){ el.textContent = 'Abgelaufen'; return; }
            var h = Math.floor(diff/3600000);
            var m = Math.floor((diff%3600000)/60000);
            var s = Math.floor((diff%60000)/1000);
            var pad = function(n){ return n<10?'0'+n:n; };
            el.textContent = '\u23F1 ' + pad(h)+':'+pad(m)+':'+pad(s);
        });
    }, 1000);
}

/* ── API-Wrap fuer Daten-Cache ─────────────────────────────────── */
function hookApi(){
    if(typeof API === 'undefined' || !API.get || API.__cwExtrasHooked) return false;
    var orig = API.get.bind(API);
    API.get = function(url){
        var p = orig.apply(null, arguments);
        if(url && /\/community\/widgets(\?|$)/.test(url) && url.indexOf('/catalog') < 0){
            Promise.resolve(p).then(function(res){
                if(res && res.widgets) window.__cwLatestWidgets = res.widgets;
                else if(res && res.data && res.data.widgets) window.__cwLatestWidgets = res.data.widgets;
                setTimeout(function(){ patchEmptyCards(document); }, 30);
            }).catch(function(){});
        }
        return p;
    };
    API.__cwExtrasHooked = true;
    return true;
}

/* ── Click-Tracking (delegiert) ────────────────────────────────── */
document.addEventListener('click', function(e){
    var el = e.target.closest('[data-track-pid]');
    if(!el) return;
    var pid = parseInt(el.dataset.trackPid,10);
    var type = el.dataset.trackType || 'unknown';
    if(!pid) return;
    if(typeof API === 'undefined' || !API.post) return;
    try {
        API.post('/community/widgets/click', {product_id: pid, widget_type: type})
            .catch(function(){});
    } catch(_){}
}, true);

/* ── Boot ─────────────────────────────────────────────────────── */
var attempts = 0;
var iv = setInterval(function(){
    attempts++;
    if(hookApi() || attempts > 40) clearInterval(iv);
}, 150);

startCountdowns();

// Fallback: Periodisch leere Karten patchen (falls Sidebar verzoegert rendert)
setInterval(function(){ patchEmptyCards(document); }, 1500);
})();
