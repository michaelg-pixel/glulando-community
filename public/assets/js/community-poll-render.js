/**
 * community-poll-render.js v2.1 (17.05.2026)
 *
 * v2.1: + #wa-msgs als Feed-Container erkennen (WA-Feed)
 *       + findFeedContainers() returnt ALLE matchenden (mehrere Feeds gleichzeitig moeglich)
 * v2.0: Ablöst v1.4 — Observer nur auf Feed-Container statt document.body
 *
 * Architektur:
 *  - Observer NUR auf Feed-Container (#cf-feed-list, #wa-msgs, etc.), NICHT document.body
 *  - Debounce 200ms + Filter auf neue Card-Knoten mit data-post-id
 *  - IntersectionObserver fuer lazy Poll-API-Calls pro Card
 *  - Route-Wechsel: Cache-Reset + Re-Attach
 *  - Admin-Live-Refresh nur fuer sichtbare Polls (20s)
 *
 * Backend (unveraendert):
 *  GET    /api/v1/community/polls/{id}      → Poll-Daten + Counts
 *  POST   /api/v1/community/polls/{id}/vote → Stimme abgeben
 */
(function(){
'use strict';

var _cache = {};
var _checking = {};
var _ioObserved = new WeakSet();
var _io = null;
var _attached = new WeakSet();
var FEED_SELECTORS = '#cf-feed-list,#wa-msgs,.cf-feed-list,.feed-list,.wa-feed-body,.wa-msgs';

function isAdmin(){
    try { var r = (State && State.user && State.user.role) || ''; return r === 'admin' || r === 'superadmin'; } catch(e){ return false; }
}

/* ─── CSS ─── */
if (!document.getElementById('app-pollr-css')) {
    var s = document.createElement('style'); s.id = 'app-pollr-css';
    s.textContent =
        '.poll-box{background:#faf5ff;border:1px solid #e9d5ff;border-radius:12px;padding:12px;margin:10px 16px;font-size:13px;color:#111}'+
        '.poll-box.dark{background:#1e1b3a;border-color:#4c3a8a;color:#e9d5ff}'+
        '.poll-box .poll-q{font-weight:700;font-size:14px;margin-bottom:8px;display:flex;align-items:center;gap:6px}'+
        '.poll-box .poll-opt{position:relative;margin:5px 0;padding:8px 10px;background:#fff;border:1px solid #e9d5ff;border-radius:8px;cursor:pointer;overflow:hidden;transition:transform .1s,border-color .1s;-webkit-tap-highlight-color:transparent}'+
        '.poll-box.dark .poll-opt{background:#2a2552;border-color:#4c3a8a}'+
        '.poll-box .poll-opt:hover:not(.disabled){border-color:#7c3aed;transform:translateY(-1px)}'+
        '.poll-box .poll-opt.voted{border-color:#7c3aed;background:#ede9fe}'+
        '.poll-box.dark .poll-opt.voted{background:#3a2f6e}'+
        '.poll-box .poll-opt.disabled{cursor:default;opacity:.85}'+
        '.poll-box .poll-fill{position:absolute;left:0;top:0;bottom:0;background:rgba(124,58,237,.18);transition:width .4s ease;z-index:0}'+
        '.poll-box .poll-opt-row{position:relative;z-index:1;display:flex;justify-content:space-between;align-items:center;gap:8px}'+
        '.poll-box .poll-opt-label{flex:1;word-break:break-word;min-width:0}'+
        '.poll-box .poll-opt-pct{font-weight:700;color:#6d28d9;font-size:12px;flex-shrink:0}'+
        '.poll-box.dark .poll-opt-pct{color:#c4b5fd}'+
        '.poll-box .poll-meta{margin-top:8px;font-size:11px;color:#6b7280;display:flex;justify-content:space-between;flex-wrap:wrap;gap:4px}'+
        '.poll-box.dark .poll-meta{color:#a78bfa}'+
        '.poll-box .poll-expired{color:#dc2626;font-weight:600}'+
        '.poll-box .poll-admin-badge{font-size:10px;background:rgba(124,58,237,.15);color:#6d28d9;padding:1px 6px;border-radius:6px;font-weight:600;margin-left:auto}'+
        '@media(max-width:480px){.poll-box{margin:10px 8px;padding:10px}}';
    document.head.appendChild(s);
}

function isDarkContext(node){ return !!(node && node.closest && node.closest('.wa-bubble-wrap')); }
function pct(part, total){ if (!total) return 0; return Math.round((part / total) * 100); }
function esc(s){ return (s == null ? '' : String(s)).replace(/[<>&"']/g, function(c){ return {'<':'&lt;','>':'&gt;','&':'&amp;','"':'&quot;',"'":'&#39;'}[c]; }); }

function fmtExpiry(iso){
    if (!iso) return '';
    var d = new Date(iso); if (isNaN(d.getTime())) return '';
    var diff = d.getTime() - Date.now();
    if (diff < 0) return 'abgelaufen';
    var days = Math.floor(diff / 86400000);
    var hours = Math.floor((diff % 86400000) / 3600000);
    if (days > 0) return 'läuft in ' + days + ' Tag' + (days > 1 ? 'en' : '');
    if (hours > 0) return 'läuft in ' + hours + ' Std.';
    var mins = Math.floor(diff / 60000);
    return 'läuft in ' + Math.max(1, mins) + ' Min.';
}

function renderInto(card, postId, data){
    var old = card.querySelector('.poll-box[data-post-id="'+postId+'"]');
    if (old) old.remove();

    var box = document.createElement('div');
    box.className = 'poll-box' + (isDarkContext(card) ? ' dark' : '');
    box.dataset.postId = postId;

    var total = data.total || 0;
    var hasVoted = data.my_vote != null;
    var canVote = !data.expired;
    var admin = isAdmin();
    var showResults = hasVoted || data.expired || admin;

    var optsHtml = (data.options || []).map(function(o, i){
        var count = (data.counts || [])[i] || 0;
        var p = pct(count, total);
        var voted = data.my_vote === i;
        var disabled = !canVote;
        return '<div class="poll-opt'+(voted?' voted':'')+(disabled?' disabled':'')+'" data-idx="'+i+'">'+
            (showResults ? '<div class="poll-fill" style="width:'+p+'%"></div>' : '')+
            '<div class="poll-opt-row">'+
                '<span class="poll-opt-label">'+esc(o)+(voted ? ' ✓' : '')+'</span>'+
                (showResults ? '<span class="poll-opt-pct">'+p+'% ('+count+')</span>' : '')+
            '</div>'+
        '</div>';
    }).join('');

    var expiryText = data.expired ? '<span class="poll-expired">Umfrage abgelaufen</span>' : (fmtExpiry(data.expires_at) || '');
    var adminBadge = (admin && !hasVoted && !data.expired) ? '<span class="poll-admin-badge">Live</span>' : '';

    box.innerHTML =
        '<div class="poll-q">📊 '+esc(data.question || 'Umfrage')+adminBadge+'</div>'+
        '<div class="poll-opts">'+optsHtml+'</div>'+
        '<div class="poll-meta"><span>'+total+' Stimme'+(total===1?'':'n')+'</span><span>'+expiryText+'</span></div>';

    if (canVote) {
        box.querySelectorAll('.poll-opt').forEach(function(el){
            el.addEventListener('click', function(){
                var idx = parseInt(el.dataset.idx, 10);
                if (isNaN(idx)) return;
                box.querySelectorAll('.poll-opt').forEach(function(x){ x.classList.add('disabled'); });
                API.post('/community/polls/'+postId+'/vote', { option_idx: idx }).then(function(res){
                    if (!res) {
                        box.querySelectorAll('.poll-opt').forEach(function(x){ x.classList.remove('disabled'); });
                        return;
                    }
                    data.counts = res.counts || data.counts;
                    data.total = res.total || 0;
                    data.my_vote = res.my_vote != null ? res.my_vote : idx;
                    _cache[postId] = data;
                    renderInto(card, postId, data);
                    if (typeof Toast !== 'undefined') Toast.success('✓ Stimme gespeichert');
                }).catch(function(){
                    box.querySelectorAll('.poll-opt').forEach(function(x){ x.classList.remove('disabled'); });
                    if (typeof Toast !== 'undefined') Toast.error('Vote-Fehler');
                });
            });
        });
    }

    // Anker je nach Feed-Variante (WA oder cf-card)
    var anchor = card.querySelector('.wa-meta')
              || card.querySelector('.wa-reactions')
              || card.querySelector('.cf-card-stats')
              || card.querySelector('.cf-card-actions');
    if (anchor && anchor.parentNode) anchor.parentNode.insertBefore(box, anchor);
    else card.appendChild(box);
}

function loadAndRender(card, postId){
    if (_cache[postId] && _cache[postId] !== false) { renderInto(card, postId, _cache[postId]); return; }
    if (_cache[postId] === false || _checking[postId]) return;
    if (typeof API === 'undefined' || !API.get) return;
    _checking[postId] = true;
    API.get('/community/polls/'+postId).then(function(d){
        delete _checking[postId];
        if (!d || !d.options) { _cache[postId] = false; return; }
        _cache[postId] = d;
        renderInto(card, postId, d);
    }).catch(function(){
        delete _checking[postId];
        _cache[postId] = false;
    });
}

function observeVisibility(card, pid){
    if (!('IntersectionObserver' in window)) { loadAndRender(card, pid); return; }
    if (!_io) {
        _io = new IntersectionObserver(function(entries){
            entries.forEach(function(en){
                if (en.isIntersecting) {
                    var c = en.target;
                    var p = parseInt(c.dataset.postId, 10);
                    _io.unobserve(c);
                    if (p) loadAndRender(c, p);
                }
            });
        }, { rootMargin: '200px' });
    }
    if (_ioObserved.has(card)) return;
    _ioObserved.add(card);
    _io.observe(card);
}

function scanContainer(container, eager){
    if (!container) return;
    var cards = container.querySelectorAll('[data-post-id]');
    cards.forEach(function(card){
        var pid = parseInt(card.dataset.postId, 10);
        if (!pid) return;
        if (card.querySelector('.poll-box[data-post-id="'+pid+'"]')) return;
        if (_cache[pid] && _cache[pid] !== false) { renderInto(card, pid, _cache[pid]); return; }
        if (_cache[pid] === false) return;
        if (eager) loadAndRender(card, pid);
        else observeVisibility(card, pid);
    });
}

function findFeedContainers(){
    return Array.from(document.querySelectorAll(FEED_SELECTORS));
}

function attachFeedObservers(){
    var feeds = findFeedContainers();
    if (!feeds.length) return null;
    feeds.forEach(function(feed){
        if (_attached.has(feed)) return;
        var debounceTimer = null;
        var obs = new MutationObserver(function(muts){
            var hasNewCard = muts.some(function(m){
                return Array.from(m.addedNodes).some(function(n){
                    if (n.nodeType !== 1) return false;
                    if (n.dataset && n.dataset.postId) return true;
                    if (n.querySelector && n.querySelector('[data-post-id]')) return true;
                    return false;
                });
            });
            if (!hasNewCard) return;
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(function(){ scanContainer(feed, false); }, 200);
        });
        obs.observe(feed, { childList: true, subtree: true });
        _attached.add(feed);
    });
    return feeds;
}

/* ─── Boot: attach + initial scan ─── */
var _bootAttempts = 0;
function bootAttach(){
    var feeds = attachFeedObservers();
    if (feeds && feeds.length) {
        feeds.forEach(function(f){ scanContainer(f, true); });
        console.log('[poll-render] attached to', feeds.length, 'feed container(s)');
        return;
    }
    if (++_bootAttempts < 30) setTimeout(bootAttach, 250);
}
bootAttach();

/* ─── Route-Wechsel: Cache leeren + neu attachen ─── */
var _lastPath = location.pathname;
setInterval(function(){
    if (location.pathname === _lastPath) return;
    _lastPath = location.pathname;
    _cache = {}; _checking = {}; _ioObserved = new WeakSet();
    _bootAttempts = 0;
    setTimeout(bootAttach, 500);
}, 800);

/* ─── Admin-Live-Refresh: nur sichtbare Poll-Boxen, alle 20s ─── */
setInterval(function(){
    if (!isAdmin()) return;
    if (typeof API === 'undefined' || !API.get) return;
    var boxes = document.querySelectorAll('.poll-box[data-post-id]');
    boxes.forEach(function(box){
        var pid = parseInt(box.dataset.postId, 10); if (!pid) return;
        var card = box.closest('[data-post-id]'); if (!card) return;
        var rect = box.getBoundingClientRect();
        if (rect.bottom < 0 || rect.top > window.innerHeight) return;
        API.get('/community/polls/'+pid).then(function(d){
            if (!d || !d.options) return;
            _cache[pid] = d;
            renderInto(card, pid, d);
        }).catch(function(){});
    });
}, 20000);

console.log('[poll-render] v2.1 ready');
})();
