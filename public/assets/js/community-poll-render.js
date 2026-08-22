/**
 * community-poll-render.js v2.9 (22.08.2026)
 *
 * v2.9: KORREKTUR zu v2.8. Die dortige Skalierung "an der staerksten Option"
 *       war falsch gedacht: bei Gleichstand (1:1) bekamen BEIDE Optionen
 *       SMALL_N_MAX_FILL (70%) — also mehr Fuellung als die 50% vorher.
 *       Richtig ist die Skalierung an der SCHWELLE: count / MIN_VOTES_FOR_PCT.
 *       1 Stimme = 20%, 2 = 40%, 3 = 60%, 4 = 80%. Der Balken waechst damit
 *       mit der Beteiligung, statt bei der ersten Stimme auszuschlagen, und
 *       geht nahtlos in die echte Prozentdarstellung ab 5 Stimmen ueber.
 * v2.8: KLEINE-STICHPROBEN-FIX. Der Balken zeigte immer count/total — bei der
 *       ersten Stimme stand eine Option damit auf 100% und war randvoll, bei
 *       zwei Stimmen auf 50/50. Optisch wirkte eine frische Umfrage dadurch
 *       wie eine abgeschlossene ("nach drei Klicks ist der Balken voll"),
 *       obwohl von 91 Mitgliedern erst 2 abgestimmt hatten.
 *       Unter MIN_VOTES_FOR_PCT (5) Stimmen daher: keine Prozentangabe,
 *       stattdessen die absolute Stimmenzahl + dezenter Hinweis, ab wann
 *       Prozente erscheinen. Ab 5 Stimmen unveraendert wie bisher.
 *       Reines Rendering — Backend, DB und gespeicherte Votes bleiben gleich,
 *       die Umstellung wirkt daher sofort auch auf bestehende Umfragen.
 * v2.7: STICKY-FALSE-FIX (Kernursache "Umfrage erscheint nie"). Bisher setzte
 *       EIN einziger Fehlschlag von GET /polls/{id} (Race mit /set, Timing,
 *       kurzzeitiger Auth/Netz, Space-Feed-Reload) _cache[pid]=false DAUERHAFT
 *       -> der Post wurde nie wieder geprueft, auch nachdem die Umfrage laengst
 *       in der DB stand. Folge: Autopost-Polls UND manuell angehaengte Polls
 *       blieben unsichtbar.
 *       Fix: Fehlschlag zaehlt nur als Miss (_miss[pid]); erst nach MISS_MAX (6)
 *       Versuchen gilt "kein Poll" als endgueltig (_cache=false). Der periodische
 *       Scan laeuft jetzt EAGER (3s) und zieht Misses aktiv nach -> Race heilt
 *       sich selbst in wenigen Sekunden, unabhaengig vom Feed/Pfad.
 *       Zusaetzlich: API.get-Hook feuert nun auch bei /spaces/{id}/feed
 *       (Space-Feed laedt nicht ueber /feed) -> sofortiger Scan im Space.
 * v2.6: window.GLPollRender.refresh(pid) gegen Race nach nachtraeglichem /set.
 * v2.5: WA-FEED FIX — .wfc-stats als Anker + MutationObserver auf neue Cards.
 * v2.4: CSS-Variablen für Farb-Theming (data.color, Default lila).
 * v2.3: Fix Duplikate-Rendering
 * v2.2: API.get-Hook + globaler scan(document)
 *
 * Backend (unveraendert):
 *  GET    /api/v1/community/polls/{id}      → Poll-Daten + Counts + color
 *  POST   /api/v1/community/polls/{id}/vote → Stimme abgeben
 */
(function(){
'use strict';

var _cache = {};     // pid -> Poll-Objekt | false (endgueltig kein Poll)
var _checking = {};
var _miss = {};      // v2.7: pid -> Anzahl Fehlschlaege (vor endgueltigem false)
var MISS_MAX = 6;    // v2.7: so oft retryen bevor "kein Poll" feststeht (~18s bei 3s-Scan)
var _ioObserved = new WeakSet();
var _io = null;

/* v2.8: ab wie vielen Stimmen Prozente aussagekraeftig sind.
   v2.9: dient zugleich als Bezugsgroesse fuer die Balkenbreite darunter. */
var MIN_VOTES_FOR_PCT = 5;

/* v2.4: Farb-Themes – matcht Backend-Whitelist */
var COLOR_THEMES = {
    purple: { accent:'#7c3aed', dark:'#6d28d9', bg:'#faf5ff', border:'#e9d5ff', hover:'#ede9fe', fill:'rgba(124,58,237,.18)', badge:'rgba(124,58,237,.15)' },
    blue:   { accent:'#2563eb', dark:'#1d4ed8', bg:'#eff6ff', border:'#bfdbfe', hover:'#dbeafe', fill:'rgba(37,99,235,.18)',  badge:'rgba(37,99,235,.15)'  },
    green:  { accent:'#059669', dark:'#047857', bg:'#ecfdf5', border:'#a7f3d0', hover:'#d1fae5', fill:'rgba(5,150,105,.18)',  badge:'rgba(5,150,105,.15)'  },
    pink:   { accent:'#db2777', dark:'#be185d', bg:'#fdf2f8', border:'#fbcfe8', hover:'#fce7f3', fill:'rgba(219,39,119,.18)', badge:'rgba(219,39,119,.15)' },
    orange: { accent:'#ea580c', dark:'#c2410c', bg:'#fff7ed', border:'#fed7aa', hover:'#ffedd5', fill:'rgba(234,88,12,.18)',  badge:'rgba(234,88,12,.15)'  },
    teal:   { accent:'#0891b2', dark:'#0e7490', bg:'#ecfeff', border:'#a5f3fc', hover:'#cffafe', fill:'rgba(8,145,178,.18)',  badge:'rgba(8,145,178,.15)'  }
};

function isAdmin(){
    try { var r = (State && State.user && State.user.role) || ''; return r === 'admin' || r === 'superadmin'; } catch(e){ return false; }
}

/* ─── CSS via CSS-Variablen ─── */
if (!document.getElementById('app-pollr-css')) {
    var s = document.createElement('style'); s.id = 'app-pollr-css';
    s.textContent =
        '.poll-box{--poll-accent:#7c3aed;--poll-dark:#6d28d9;--poll-bg:#faf5ff;--poll-border:#e9d5ff;--poll-hover:#ede9fe;--poll-fill:rgba(124,58,237,.18);--poll-badge:rgba(124,58,237,.15);'+
            'background:var(--poll-bg);border:1px solid var(--poll-border);border-radius:12px;padding:12px;margin:10px 16px;font-size:13px;color:#111}'+
        '.poll-box.dark{background:#1e1b3a;border-color:#4c3a8a;color:#e9d5ff}'+
        '.poll-box .poll-q{font-weight:700;font-size:14px;margin-bottom:8px;display:flex;align-items:center;gap:6px}'+
        '.poll-box .poll-opt{position:relative;margin:5px 0;padding:8px 10px;background:#fff;border:1px solid var(--poll-border);border-radius:8px;cursor:pointer;overflow:hidden;transition:transform .1s,border-color .1s;-webkit-tap-highlight-color:transparent}'+
        '.poll-box.dark .poll-opt{background:#2a2552;border-color:#4c3a8a}'+
        '.poll-box .poll-opt:hover:not(.disabled){border-color:var(--poll-accent);transform:translateY(-1px)}'+
        '.poll-box .poll-opt.voted{border-color:var(--poll-accent);background:var(--poll-hover)}'+
        '.poll-box.dark .poll-opt.voted{background:#3a2f6e}'+
        '.poll-box .poll-opt.disabled{cursor:default;opacity:.85}'+
        '.poll-box .poll-fill{position:absolute;left:0;top:0;bottom:0;background:var(--poll-fill);transition:width .4s ease;z-index:0}'+
        '.poll-box .poll-opt-row{position:relative;z-index:1;display:flex;justify-content:space-between;align-items:center;gap:8px}'+
        '.poll-box .poll-opt-label{flex:1;word-break:break-word;min-width:0}'+
        '.poll-box .poll-opt-pct{font-weight:700;color:var(--poll-dark);font-size:12px;flex-shrink:0}'+
        '.poll-box.dark .poll-opt-pct{color:#c4b5fd}'+
        '.poll-box .poll-meta{margin-top:8px;font-size:11px;color:#6b7280;display:flex;justify-content:space-between;flex-wrap:wrap;gap:4px}'+
        '.poll-box.dark .poll-meta{color:#a78bfa}'+
        '.poll-box .poll-earlynote{margin-top:6px;font-size:10.5px;color:#9ca3af;line-height:1.4}'+
        '.poll-box.dark .poll-earlynote{color:#8b7fc7}'+
        '.poll-box .poll-expired{color:#dc2626;font-weight:600}'+
        '.poll-box .poll-admin-badge{font-size:10px;background:var(--poll-badge);color:var(--poll-dark);padding:1px 6px;border-radius:6px;font-weight:600;margin-left:auto}'+
        '@media(max-width:480px){.poll-box{margin:10px 8px;padding:10px}}';
    document.head.appendChild(s);
}

console.log('[poll-render] v2.9 loaded');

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

/* v2.4: Theme als Inline-Style auf .poll-box anwenden */
function applyColorTheme(box, colorKey){
    var t = COLOR_THEMES[colorKey] || COLOR_THEMES.purple;
    box.style.setProperty('--poll-accent', t.accent);
    box.style.setProperty('--poll-dark', t.dark);
    box.style.setProperty('--poll-bg', t.bg);
    box.style.setProperty('--poll-border', t.border);
    box.style.setProperty('--poll-hover', t.hover);
    box.style.setProperty('--poll-fill', t.fill);
    box.style.setProperty('--poll-badge', t.badge);
}

function renderInto(card, postId, data){
    var old = card.querySelector('.poll-box[data-post-id="'+postId+'"]');
    if (old) old.remove();

    var box = document.createElement('div');
    box.className = 'poll-box' + (isDarkContext(card) ? ' dark' : '');
    box.dataset.postId = postId;
    applyColorTheme(box, data.color || 'purple');

    var total = data.total || 0;
    var hasVoted = data.my_vote != null;
    var canVote = !data.expired;
    var admin = isAdmin();
    var showResults = hasVoted || data.expired || admin;

    /* v2.8/v2.9: Prozente erst ab MIN_VOTES_FOR_PCT. Darunter absolute Zahlen
       und ein an der Schwelle skalierter Balken (1 Stimme = 20%, 2 = 40% ...),
       damit die erste Stimme nicht sofort einen vollen Balken erzeugt. */
    var counts = data.counts || [];
    var showPct = total >= MIN_VOTES_FOR_PCT;

    function fillWidth(count){
        if (!count) return 0;
        if (showPct) return pct(count, total);
        return Math.min(100, Math.round((count / MIN_VOTES_FOR_PCT) * 100));
    }
    function valueLabel(count){
        if (showPct) return pct(count, total) + '% (' + count + ')';
        return count + (count === 1 ? ' Stimme' : ' Stimmen');
    }

    var optsHtml = (data.options || []).map(function(o, i){
        var count = counts[i] || 0;
        var voted = data.my_vote === i;
        var disabled = !canVote;
        return '<div class="poll-opt'+(voted?' voted':'')+(disabled?' disabled':'')+'" data-idx="'+i+'">'+
            (showResults ? '<div class="poll-fill" style="width:'+fillWidth(count)+'%"></div>' : '')+
            '<div class="poll-opt-row">'+
                '<span class="poll-opt-label">'+esc(o)+(voted ? ' ✓' : '')+'</span>'+
                (showResults ? '<span class="poll-opt-pct">'+valueLabel(count)+'</span>' : '')+
            '</div>'+
        '</div>';
    }).join('');

    var expiryText = data.expired ? '<span class="poll-expired">Umfrage abgelaufen</span>' : (fmtExpiry(data.expires_at) || '');
    var adminBadge = (admin && !hasVoted && !data.expired) ? '<span class="poll-admin-badge">Live</span>' : '';

    /* v2.8: erklaert die fehlenden Prozente — nur solange Ergebnisse sichtbar
       sind, die Stichprobe klein ist und ueberhaupt schon abgestimmt wurde. */
    var earlyNote = (showResults && !showPct && total > 0)
        ? '<div class="poll-earlynote">Prozentwerte erscheinen ab '+MIN_VOTES_FOR_PCT+' Stimmen.</div>'
        : '';

    box.innerHTML =
        '<div class="poll-q">📊 '+esc(data.question || 'Umfrage')+adminBadge+'</div>'+
        '<div class="poll-opts">'+optsHtml+'</div>'+
        '<div class="poll-meta"><span>'+total+' Stimme'+(total===1?'':'n')+'</span><span>'+expiryText+'</span></div>'+
        earlyNote;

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

    // v2.5: .wfc-stats zuerst -> Box sitzt zwischen Body und Reaktions-Zeile
    // im Member-WA-Feed. Danach die alten Layouts (Detail-View / cf-cards).
    var anchor = card.querySelector('.wfc-stats')
              || card.querySelector('.wa-meta')
              || card.querySelector('.wa-reactions')
              || card.querySelector('.cf-card-stats')
              || card.querySelector('.cf-card-actions')
              || card.querySelector('.post-actions');
    if (anchor && anchor.parentNode) anchor.parentNode.insertBefore(box, anchor);
    else card.appendChild(box);
}

/* v2.7: Fehlschlag = Miss (zaehlen), NICHT sofort sticky-false. Erst nach
   MISS_MAX gilt "kein Poll" endgueltig -> Race/Timing heilt sich von selbst. */
function loadAndRender(card, postId){
    if (_cache[postId] && _cache[postId] !== false) { renderInto(card, postId, _cache[postId]); return; }
    if (_cache[postId] === false || _checking[postId]) return;
    if (typeof API === 'undefined' || !API.get) return;
    _checking[postId] = true;
    API.get('/community/polls/'+postId).then(function(d){
        delete _checking[postId];
        if (!d || !d.options) {
            _miss[postId] = (_miss[postId] || 0) + 1;
            if (_miss[postId] >= MISS_MAX) _cache[postId] = false;
            return;
        }
        delete _miss[postId];
        _cache[postId] = d;
        renderInto(card, postId, d);
    }).catch(function(){
        delete _checking[postId];
        _miss[postId] = (_miss[postId] || 0) + 1;
        if (_miss[postId] >= MISS_MAX) _cache[postId] = false;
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

function dedupeBoxes(){
    var seen = {};
    document.querySelectorAll('.poll-box[data-post-id]').forEach(function(box){
        var pid = box.dataset.postId;
        if (seen[pid]) { box.remove(); return; }
        seen[pid] = box;
    });
}

function scan(eager){
    dedupeBoxes();
    var cards = document.querySelectorAll('[data-post-id]');
    if (!cards.length) return 0;
    var seenPids = {};
    var processed = 0;
    cards.forEach(function(card){
        var pid = parseInt(card.dataset.postId, 10);
        if (!pid) return;
        if (seenPids[pid]) return;
        seenPids[pid] = true;
        if (document.querySelector('.poll-box[data-post-id="'+pid+'"]')) return;
        if (_cache[pid] === false) return;
        if (_cache[pid]) { renderInto(card, pid, _cache[pid]); processed++; return; }
        if (eager) loadAndRender(card, pid);
        else observeVisibility(card, pid);
        processed++;
    });
    return processed;
}

/* v2.6: Gezielter Refresh nach dem nachtraeglichen /set (Race-Fix).
   Loescht Cache/Miss und rendert den einen Post, mit Retries falls die Card
   waehrend eines Feed-Reloads noch nicht im DOM ist. No-op sobald Box da. */
function refreshPost(pid){
    pid = parseInt(pid, 10); if (!pid) return;
    function go(){
        var card = document.querySelector('[data-post-id="'+pid+'"]');
        if (!card) return;
        if (card.querySelector('.poll-box[data-post-id="'+pid+'"]')) return; // schon gerendert
        delete _cache[pid]; delete _checking[pid]; delete _miss[pid];
        loadAndRender(card, pid);
    }
    go();
    setTimeout(go, 400);
    setTimeout(go, 1200);
    setTimeout(go, 2500);
}
window.GLPollRender = { refresh: refreshPost };

(function hookAPI(){
    if (typeof API === 'undefined' || !API.get) { setTimeout(hookAPI, 200); return; }
    if (API._pollScanHooked) return;
    API._pollScanHooked = true;
    var orig = API.get.bind(API);
    API.get = function(path){
        var p = orig.apply(null, arguments);
        // v2.7: auch Space-Feed (/spaces/{id}/feed) triggert einen Scan
        var isFeedLike = typeof path === 'string' && (
            path.indexOf('/feed') === 0 ||
            /^\/posts\/\d+$/.test(path) ||
            (path.indexOf('/spaces/') === 0 && path.indexOf('/feed') !== -1)
        );
        if (isFeedLike) {
            Promise.resolve(p).then(function(){
                setTimeout(function(){ scan(true); }, 50);
                setTimeout(function(){ scan(true); }, 400);
            }).catch(function(){});
        }
        return p;
    };
    console.log('[poll-render] API.get hooked');
})();

setTimeout(function(){ scan(true); }, 600);
setTimeout(function(){ scan(true); }, 1800);
setTimeout(function(){ scan(true); }, 3500);

/* v2.5: MutationObserver — Feeds (wfc/cf/space) rendern Cards dynamisch nach.
   Beobachtet neue [data-post-id]-Cards (debounced) und loest scan(true) aus.
   Fuegt selbst nur .poll-box ein -> keine Endlosschleife. */
(function mountMO(){
    if (typeof MutationObserver === 'undefined') return;
    if (!document.body) { setTimeout(mountMO, 150); return; }
    var scheduled = false;
    var mo = new MutationObserver(function(muts){
        if (scheduled) return;
        for (var i = 0; i < muts.length; i++) {
            var nodes = muts[i].addedNodes;
            for (var j = 0; j < nodes.length; j++) {
                var n = nodes[j];
                if (n.nodeType !== 1) continue;
                if ((n.matches && n.matches('[data-post-id]')) ||
                    (n.querySelector && n.querySelector('[data-post-id]'))) {
                    scheduled = true;
                    setTimeout(function(){ scheduled = false; scan(true); }, 150);
                    return;
                }
            }
        }
    });
    mo.observe(document.body, { childList: true, subtree: true });
})();

var _lastPath = location.pathname;
setInterval(function(){
    if (location.pathname === _lastPath) return;
    _lastPath = location.pathname;
    _cache = {}; _checking = {}; _miss = {}; _ioObserved = new WeakSet();
    setTimeout(function(){ scan(true); }, 500);
    setTimeout(function(){ scan(true); }, 1500);
}, 800);

/* v2.7: periodischer Scan jetzt EAGER -> zieht Misses (Race) aktiv nach,
   bis Poll erscheint oder MISS_MAX erreicht ist. Danach Ruhe (false/Box). */
setInterval(function(){ scan(true); }, 3000);

setInterval(function(){
    if (!isAdmin()) return;
    if (typeof API === 'undefined' || !API.get) return;
    dedupeBoxes();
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

console.log('[poll-render] v2.9 ready');
})();
