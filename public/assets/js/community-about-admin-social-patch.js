/**
 * community-about-admin-social-patch.js v1.0
 * Erweitert die "Ueber den Coach"-Widget-Card um Social-Links (Instagram, YouTube, Website),
 * die im Admin-UI (/admin/widgets → Bearbeiten) gepflegt werden.
 *
 * Warum Patch-File statt direkte Aenderung in community-widgets-sidebar.js?
 *   - Die grosse Datei ist in einer IIFE gekapselt (renderAboutAdmin nicht von aussen erreichbar)
 *   - Patch-File-Architektur (siehe Memory: "scripts.json kritisch, monkey-patch globale APIs")
 *   - Risiko-frei bei grossen Files, gezielt erweiterbar
 *
 * Strategie:
 *   1. Periodisch /community/widgets fetchen, about_admin-Daten cachen (key = widget-id)
 *   2. MutationObserver auf .cw-card[data-w-kind="cmty"]
 *   3. Bei Match (Daten im Cache + noch nicht injected) → Social-Links anhaengen
 */
(function(){
'use strict';

var _cache = {};        // widget_id → { instagram, youtube, website, ... }
var _lastFetch = 0;
var FETCH_COOLDOWN_MS = 30000;
var MARKER = 'data-social-injected';

function getCurrentWebappId(){ try{ return localStorage.getItem('gl_last_community') || null; }catch(e){ return null; } }

function injectCSS(){
    if(document.getElementById('caas-css')) return;
    var s = document.createElement('style'); s.id = 'caas-css';
    s.textContent = [
        '.caas-links{display:flex;gap:8px;margin-top:10px;flex-wrap:wrap}',
        '.caas-link{display:inline-flex;align-items:center;gap:4px;padding:5px 9px;border-radius:8px;background:#f0fdf6;color:#00a884;text-decoration:none;font-size:11px;font-weight:600;border:1px solid rgba(0,168,132,.2);transition:all .15s}',
        '.caas-link:hover{background:#00a884;color:#fff;border-color:#00a884}',
        '.caas-link svg{width:13px;height:13px;flex-shrink:0}',
    ].join('\n');
    document.head.appendChild(s);
}

async function refreshCache(force){
    var now = Date.now();
    if(!force && now - _lastFetch < FETCH_COOLDOWN_MS) return;
    if(typeof API === 'undefined') return;
    if(typeof State === 'undefined' || !State.user) return;
    if(State.user.role === 'superadmin') return;
    _lastFetch = now;
    var wid = getCurrentWebappId();
    var url = wid ? '/community/widgets?webapp_id=' + wid : '/community/widgets';
    try{
        var r = await API.get(url);
        var list = (r && r.widgets) ? r.widgets : [];
        var fresh = {};
        list.forEach(function(w){
            if(w && w.type === 'about_admin' && w.data){
                fresh[w.id] = w.data;
            }
        });
        _cache = fresh;
        // Re-Inject auf bereits gerenderte Cards (z.B. wenn Cache erst nach Render kam)
        document.querySelectorAll('.cw-card[data-w-kind="cmty"]').forEach(function(card){
            card.removeAttribute(MARKER);
            tryInject(card);
        });
    }catch(e){}
}

function tryInject(card){
    if(!card || card.hasAttribute(MARKER)) return;
    var wid = card.dataset.wId;
    if(!wid) return;
    var data = _cache[wid];
    if(!data) return; // Nicht about_admin oder Cache leer
    var hasAny = data.instagram || data.youtube || data.website;
    if(!hasAny){ card.setAttribute(MARKER, '1'); return; }
    // Vermeiden, dass wir doppelt anhaengen
    if(card.querySelector('.caas-links')){ card.setAttribute(MARKER, '1'); return; }

    var html = '<div class="caas-links">';
    if(data.instagram) html += linkBtn(data.instagram, 'Instagram', svgInsta());
    if(data.youtube)   html += linkBtn(data.youtube,   'YouTube',   svgYouTube());
    if(data.website)   html += linkBtn(data.website,   'Website',   svgGlobe());
    html += '</div>';

    var wrap = document.createElement('div');
    wrap.innerHTML = html;
    card.appendChild(wrap.firstChild);
    card.setAttribute(MARKER, '1');
}

function linkBtn(url, label, svg){
    return '<a class="caas-link" href="' + escAttr(url) + '" target="_blank" rel="noopener">' + svg + label + '</a>';
}

function escAttr(s){
    if(!s) return '';
    return String(s).replace(/[&<>"']/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; });
}

function svgInsta(){ return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="2" width="20" height="20" rx="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"/></svg>'; }
function svgYouTube(){ return '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.546 15.568V8.432L15.818 12l-6.272 3.568z"/></svg>'; }
function svgGlobe(){ return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>'; }

// MutationObserver: beobachtet neu eingefuegte Cards in den bekannten Containern
function startObserver(){
    var obs = new MutationObserver(function(mutations){
        mutations.forEach(function(m){
            m.addedNodes.forEach(function(node){
                if(node.nodeType !== 1) return;
                if(node.matches && node.matches('.cw-card[data-w-kind="cmty"]')){
                    tryInject(node);
                }
                if(node.querySelectorAll){
                    node.querySelectorAll('.cw-card[data-w-kind="cmty"]').forEach(tryInject);
                }
            });
        });
    });
    obs.observe(document.body, { childList: true, subtree: true });
}

// Init
injectCSS();
startObserver();

// Erst-Fetch verzoegert (nach App-Boot), dann periodisch
setTimeout(function(){ refreshCache(true); }, 1500);
setInterval(function(){
    if(typeof State === 'undefined' || !State.user) return;
    refreshCache(false);
}, 15000);

// Webapp-Wechsel: Cache invalidieren
var _lastWid = null;
setInterval(function(){
    var wid = getCurrentWebappId();
    if(wid !== _lastWid){
        _lastWid = wid;
        _cache = {};
        refreshCache(true);
    }
}, 1500);

})();
