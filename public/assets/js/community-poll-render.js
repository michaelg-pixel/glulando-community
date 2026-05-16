/**
 * community-poll-render.js v1.0
 * Rendert Umfragen in Posts (anhand posts.metadata.poll), holt Live-Counts vom Server
 * und behandelt Votes. Funktioniert mit allen Feed-Layouts:
 *   - .cf-card (community-feed-cards.js)
 *   - .wa-bubble-wrap (community-wa-feed.js)
 *   - .feed-post (allgemein)
 * Suchpattern: data-post-id Attribut.
 */
(function(){
'use strict';

var _cache = {}; // post_id → {options, counts, total, my_vote, expired, expires_at, question}
var _seen = {};  // post_id → true (Renderer schon gelaufen)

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
        '@media(max-width:480px){.poll-box{margin:10px 8px;padding:10px}}';
    document.head.appendChild(s);
}

function isDarkContext(node){
    // Heuristik: in wa-bubble-wrap → dunkler Hintergrund
    return !!(node && node.closest && node.closest('.wa-bubble-wrap'));
}

function pct(part, total){
    if (!total) return 0;
    return Math.round((part / total) * 100);
}

function fmtExpiry(iso){
    if (!iso) return '';
    var d = new Date(iso);
    if (isNaN(d.getTime())) return '';
    var now = Date.now();
    var diff = d.getTime() - now;
    if (diff < 0) return 'abgelaufen';
    var days = Math.floor(diff / 86400000);
    var hours = Math.floor((diff % 86400000) / 3600000);
    if (days > 0) return 'läuft in ' + days + ' Tag' + (days > 1 ? 'en' : '');
    if (hours > 0) return 'läuft in ' + hours + ' Std.';
    var mins = Math.floor(diff / 60000);
    return 'läuft in ' + Math.max(1, mins) + ' Min.';
}

function esc(s){
    return (s == null ? '' : String(s)).replace(/[<>&"']/g, function(c){
        return {'<':'&lt;','>':'&gt;','&':'&amp;','"':'&quot;',"'":'&#39;'}[c];
    });
}

function renderInto(card, postId, data){
    // Bestehende Poll-Box entfernen (Re-Render)
    var old = card.querySelector('.poll-box[data-post-id="'+postId+'"]');
    if (old) old.remove();

    var box = document.createElement('div');
    box.className = 'poll-box' + (isDarkContext(card) ? ' dark' : '');
    box.dataset.postId = postId;

    var total = data.total || 0;
    var hasVoted = data.my_vote != null;
    var canVote = !data.expired;
    var showResults = hasVoted || data.expired;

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

    box.innerHTML =
        '<div class="poll-q">📊 '+esc(data.question || 'Umfrage')+'</div>'+
        '<div class="poll-opts">'+optsHtml+'</div>'+
        '<div class="poll-meta"><span>'+total+' Stimme'+(total===1?'':'n')+'</span><span>'+expiryText+'</span></div>';

    // Voting-Handler
    if (canVote) {
        box.querySelectorAll('.poll-opt').forEach(function(el){
            el.addEventListener('click', function(){
                var idx = parseInt(el.dataset.idx, 10);
                if (isNaN(idx)) return;
                // Optimistic: visuell sperren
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

    // Einfüge-Strategie: nach Content-Bereich, vor Actions/Stats
    var anchor = card.querySelector('.cf-card-stats')
              || card.querySelector('.wa-meta')
              || card.querySelector('.cf-card-actions')
              || card.querySelector('.wa-reactions');
    if (anchor && anchor.parentNode) {
        anchor.parentNode.insertBefore(box, anchor);
    } else {
        card.appendChild(box);
    }
}

function loadAndRender(card, postId){
    if (_cache[postId]) {
        renderInto(card, postId, _cache[postId]);
        return;
    }
    API.get('/community/polls/'+postId).then(function(d){
        if (!d || !d.options) return;
        _cache[postId] = d;
        renderInto(card, postId, d);
    }).catch(function(){ /* kein Poll oder Fehler — egal */ });
}

/* ─── Scanner: findet neue Cards mit data-poll-needed ─── */
function scan(){
    // Cards mit data-post-id, die noch nicht gescannt wurden
    var cards = document.querySelectorAll('[data-post-id]');
    cards.forEach(function(card){
        var pid = parseInt(card.dataset.postId, 10);
        if (!pid || _seen[pid]) return;
        // Markieren als gescannt
        _seen[pid] = true;
        // Nur wenn wir nicht schon wissen, dass kein Poll → API-Call lohnt nur bei Hinweis
        // Hinweis: wir prüfen, ob im Card-Content schon ein Poll-Marker steckt — wenn nicht, dennoch fragen
        // (sparsamer Modus: nur bei Sichtbarkeit anfragen)
        observeVisibility(card, pid);
    });
}

var _io = null;
function observeVisibility(card, pid){
    if (!('IntersectionObserver' in window)) {
        loadAndRender(card, pid);
        return;
    }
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
    _io.observe(card);
}

/* Auf Feed-Reload (z.B. Router.navigate) Cache leeren */
function resetSeen(){ _seen = {}; }

var _obs = new MutationObserver(function(){ scan(); });
_obs.observe(document.body, { childList: true, subtree: true });
setTimeout(scan, 600);

// Path-Wechsel → Seen-Cache leeren (sonst werden re-renderte Posts nicht erneut gescannt)
var _lastPath = location.pathname;
setInterval(function(){
    if (location.pathname !== _lastPath) {
        _lastPath = location.pathname;
        resetSeen();
    }
}, 800);

console.log('[poll-render] v1.0 ready');
})();
