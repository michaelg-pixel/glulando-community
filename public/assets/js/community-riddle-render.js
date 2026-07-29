/**
 * community-riddle-render.js v1.1 (29.07.2026)
 * v1.1: KOMMENTAR-SPERRE. Solange das Rätsel läuft, wird die Kommentar-UI der
 *       Karte ausgeblendet (Button, Zähler, offener Kommentarbereich) und statt
 *       dessen ein Hinweis mit Freigabe-Zeitpunkt gezeigt. Der harte Block
 *       sitzt im Backend (CommentController v2.9 + RiddleCommentGuard) — das
 *       hier ist nur die saubere Oberfläche dazu. Nach Ablauf werden die
 *       Elemente wieder eingeblendet, damit der Coach die Lösung posten kann.
 * v1.0: Rendering + Lösungs-Eingabe.
 *
 * Backend:
 *  GET  /api/v1/community/riddles/{id}        → Daten OHNE Lösung
 *  POST /api/v1/community/riddles/{id}/solve  → { answer }
 *
 * Kein MutationObserver auf document.body (CPU-Freeze-Risiko) — Scan laeuft
 * ueber API.get-Hook + gedrosseltes Intervall.
 */
(function(){
'use strict';

var _cache = {};   // pid -> data | false
var _busy  = {};
var _miss  = {};
var MISS_MAX = 4;

function toast(kind, msg){ try { if (typeof Toast !== 'undefined' && Toast[kind]) Toast[kind](msg); } catch(e){} }
function esc(s){ return (s == null ? '' : String(s)).replace(/[<>&"']/g, function(c){ return {'<':'&lt;','>':'&gt;','&':'&amp;','"':'&quot;',"'":'&#39;'}[c]; }); }
function isDark(node){ return !!(node && node.closest && node.closest('.wa-bubble-wrap')); }

if (!document.getElementById('app-ridr-css')) {
    var s = document.createElement('style'); s.id = 'app-ridr-css';
    s.textContent =
        '.rid-box{background:#fffbeb;border:1px solid #fde68a;border-radius:12px;padding:12px;margin:10px 16px;font-size:13px;color:#111}'+
        '.rid-box.dark{background:#3a2f14;border-color:#a16207;color:#fde68a}'+
        '.rid-q{font-weight:700;font-size:14px;margin-bottom:6px;display:flex;gap:6px;align-items:flex-start}'+
        '.rid-hint{font-size:12px;color:#92400e;margin-bottom:8px}'+
        '.rid-box.dark .rid-hint{color:#fcd34d}'+
        '.rid-row{display:flex;gap:8px;align-items:center}'+
        '.rid-row input{flex:1;min-width:0;padding:10px 12px;border:1.5px solid #fcd34d;border-radius:10px;font-size:14px;box-sizing:border-box;font-family:inherit;background:#fff;color:#111b21}'+
        '.rid-row button{background:#d97706;color:#fff;border:none;border-radius:10px;padding:10px 16px;font-size:14px;font-weight:600;cursor:pointer;font-family:inherit;flex-shrink:0}'+
        '.rid-row button:disabled{opacity:.55;cursor:not-allowed}'+
        '.rid-meta{margin-top:8px;font-size:11px;color:#92400e;display:flex;justify-content:space-between;flex-wrap:wrap;gap:6px}'+
        '.rid-box.dark .rid-meta{color:#fcd34d}'+
        '.rid-state{margin-top:6px;font-size:13px;font-weight:600}'+
        '.rid-ok{color:#047857}.rid-wait{color:#b45309}.rid-off{color:#dc2626}'+
        '.rid-lock{margin-top:8px;font-size:11px;color:#6b7280;background:rgba(0,0,0,.04);border-radius:8px;padding:6px 9px}'+
        '.rid-box.dark .rid-lock{color:#cbd5e1;background:rgba(255,255,255,.07)}'+
        '@media(max-width:480px){.rid-box{margin:10px 8px;padding:10px}.rid-row{flex-wrap:wrap}.rid-row button{width:100%}}';
    document.head.appendChild(s);
}

function fmtExpiry(iso){
    if (!iso) return '';
    var d = new Date(iso); if (isNaN(d.getTime())) return '';
    var diff = d.getTime() - Date.now();
    if (diff < 0) return 'abgelaufen';
    var days = Math.floor(diff / 86400000);
    if (days > 0) return 'noch ' + days + ' Tag' + (days > 1 ? 'e' : '');
    var hrs = Math.floor(diff / 3600000);
    if (hrs > 0) return 'noch ' + hrs + ' Std.';
    return 'noch ' + Math.max(1, Math.floor(diff / 60000)) + ' Min.';
}

function fmtDate(iso){
    var d = new Date(iso);
    if (isNaN(d.getTime())) return '';
    return d.toLocaleDateString('de-DE', { day:'2-digit', month:'2-digit' }) + ' ' +
           d.toLocaleTimeString('de-DE', { hour:'2-digit', minute:'2-digit' }) + ' Uhr';
}

function untilMidnight(){
    var n = new Date(), m = new Date(n.getFullYear(), n.getMonth(), n.getDate() + 1, 0, 0, 0);
    var diff = m - n;
    var h = Math.floor(diff / 3600000), mi = Math.floor((diff % 3600000) / 60000);
    return h > 0 ? (h + ' Std. ' + mi + ' Min.') : (mi + ' Min.');
}

/* ─── v1.1: Kommentar-UI der Karte sperren / freigeben ───
   Die Feeds rendern Kommentare unterschiedlich (cf-cards, wfc, wa, Detail).
   Statt jede Variante einzeln zu treffen, werden Elemente anhand ihrer
   Funktion erkannt: Kommentar-Buttons/Zaehler + der Kommentarbereich selbst.
   Alles Ausgeblendete wird markiert und nach Ablauf wieder eingeblendet. */
function commentNodes(card){
    var out = [];
    var direct = card.querySelectorAll(
        '.comment-toggle, .comments-section, [id^="comments-"], ' +
        '[data-action="comment"], .wfc-comment, .wfc-comment-btn, .wa-comment-btn'
    );
    Array.prototype.push.apply(out, Array.prototype.slice.call(direct));

    card.querySelectorAll('button, span, a').forEach(function(el){
        if (el.closest('.rid-box')) return;                 // eigene Box nie anfassen
        var t = (el.textContent || '').trim();
        if (t.length > 40) return;
        if (/kommentar/i.test(t) || t.indexOf('\uD83D\uDCAC') !== -1) out.push(el);
    });
    return out;
}

function lockComments(card){
    commentNodes(card).forEach(function(el){
        if (el.dataset.ridHidden === '1') return;
        el.dataset.ridHidden = '1';
        el.dataset.ridPrevDisplay = el.style.display || '';
        el.style.display = 'none';
    });
}

function unlockComments(card){
    card.querySelectorAll('[data-rid-hidden="1"]').forEach(function(el){
        el.style.display = el.dataset.ridPrevDisplay || '';
        delete el.dataset.ridHidden;
        delete el.dataset.ridPrevDisplay;
    });
}

function renderInto(card, pid, d){
    var old = card.querySelector('.rid-box[data-post-id="'+pid+'"]');
    if (old) old.remove();

    var box = document.createElement('div');
    box.className = 'rid-box' + (isDark(card) ? ' dark' : '');
    box.dataset.postId = pid;

    var solvedTxt = d.solved_count === 1 ? '1 Mitglied hat gelöst' : d.solved_count + ' Mitglieder haben gelöst';
    var body = '';

    if (d.solved) {
        body = '<div class="rid-state rid-ok">✅ Gelöst – +' + d.my_points + ' Punkte</div>';
    } else if (d.expired) {
        body = '<div class="rid-state rid-off">⏱️ Rätsel beendet – die Lösung steht in den Kommentaren</div>';
    } else if (d.is_owner) {
        body = '<div class="rid-state rid-wait">👑 Dein Rätsel – ' + solvedTxt + '</div>';
    } else if (d.tried_today) {
        body = '<div class="rid-state rid-wait">⏳ Heute schon versucht – nächster Versuch in ' + untilMidnight() + '</div>';
    } else {
        body = '<div class="rid-row">'+
                 '<input type="text" maxlength="100" placeholder="Lösungswort eingeben" data-rid-input>'+
                 '<button type="button" data-rid-send>Prüfen</button>'+
               '</div>';
    }

    var lockNote = '';
    if (d.comments_locked) {
        lockNote = '<div class="rid-lock">🔒 Kommentare sind gesperrt, damit niemand die Lösung verrät.'+
                   (d.expires_at ? ' Freigabe: ' + esc(fmtDate(d.expires_at)) : '') + '</div>';
    }

    box.innerHTML =
        '<div class="rid-q">🧩 <span>'+esc(d.question)+'</span></div>'+
        (d.hint ? '<div class="rid-hint">💡 '+esc(d.hint)+'</div>' : '')+
        body+
        '<div class="rid-meta"><span>🏆 '+d.points+' Punkte</span><span>'+esc(solvedTxt)+'</span>'+
            (d.expires_at ? '<span>'+esc(fmtExpiry(d.expires_at))+'</span>' : '')+'</div>'+
        lockNote;

    var input = box.querySelector('[data-rid-input]');
    var send  = box.querySelector('[data-rid-send]');
    if (send && input) {
        var submit = function(){
            var val = (input.value || '').trim();
            if (!val) { toast('error','Bitte Lösungswort eingeben'); return; }
            if (_busy[pid]) return;
            _busy[pid] = true; send.disabled = true; input.disabled = true;
            API.post('/community/riddles/'+pid+'/solve', { answer: val }).then(function(res){
                _busy[pid] = false;
                if (!res) { send.disabled = false; input.disabled = false; return; }
                d.solved_count = res.solved_count != null ? res.solved_count : d.solved_count;
                if (res.correct) {
                    d.solved = true; d.my_points = res.points || 0; d.tried_today = true;
                    toast('success','🎉 Richtig! +' + d.my_points + ' Punkte' + (res.fast_bonus ? ' (Schnell-Bonus)' : ''));
                    try { window.dispatchEvent(new CustomEvent('gl:points-updated')); } catch(e){}
                } else {
                    d.tried_today = true;
                    toast('error','Leider falsch – nächster Versuch morgen ⏳');
                }
                _cache[pid] = d;
                renderInto(card, pid, d);
            }).catch(function(){
                _busy[pid] = false; send.disabled = false; input.disabled = false;
                toast('error','Versuch nicht möglich – evtl. heute bereits genutzt');
            });
        };
        send.addEventListener('click', submit);
        input.addEventListener('keydown', function(e){ if (e.key === 'Enter') { e.preventDefault(); submit(); } });
    }

    var anchor = card.querySelector('.wfc-stats')
              || card.querySelector('.wa-meta')
              || card.querySelector('.wa-reactions')
              || card.querySelector('.cf-card-stats')
              || card.querySelector('.cf-card-actions')
              || card.querySelector('.post-actions');
    if (anchor && anchor.parentNode) anchor.parentNode.insertBefore(box, anchor);
    else card.appendChild(box);

    /* v1.1: Kommentar-UI passend sperren bzw. wieder freigeben */
    if (d.comments_locked) lockComments(card); else unlockComments(card);
}

function load(card, pid){
    if (_cache[pid] && _cache[pid] !== false) { renderInto(card, pid, _cache[pid]); return; }
    if (_cache[pid] === false || _busy['load'+pid]) return;
    if (typeof API === 'undefined' || !API.get) return;
    _busy['load'+pid] = true;
    API.get('/community/riddles/'+pid).then(function(d){
        delete _busy['load'+pid];
        if (!d || !d.has_riddle) {
            _miss[pid] = (_miss[pid] || 0) + 1;
            if (_miss[pid] >= MISS_MAX) _cache[pid] = false;
            return;
        }
        delete _miss[pid];
        _cache[pid] = d;
        renderInto(card, pid, d);
    }).catch(function(){
        delete _busy['load'+pid];
        _miss[pid] = (_miss[pid] || 0) + 1;
        if (_miss[pid] >= MISS_MAX) _cache[pid] = false;
    });
}

function dedupe(){
    var seen = {};
    document.querySelectorAll('.rid-box[data-post-id]').forEach(function(b){
        var p = b.dataset.postId;
        if (seen[p]) { b.remove(); return; }
        seen[p] = 1;
    });
}

function scan(){
    dedupe();
    var seen = {};
    document.querySelectorAll('[data-post-id]').forEach(function(card){
        var pid = parseInt(card.dataset.postId, 10);
        if (!pid || seen[pid]) return;
        seen[pid] = 1;
        if (_cache[pid] === false) return;
        var box = card.querySelector('.rid-box[data-post-id="'+pid+'"]');
        if (box) {
            /* Karte kann neu gerendert worden sein -> Sperre nachziehen */
            if (_cache[pid] && _cache[pid].comments_locked) lockComments(card);
            return;
        }
        if (_cache[pid]) { renderInto(card, pid, _cache[pid]); return; }
        load(card, pid);
    });
}

function refreshPost(pid){
    pid = parseInt(pid, 10); if (!pid) return;
    function go(){
        var card = document.querySelector('[data-post-id="'+pid+'"]');
        if (!card) return;
        if (card.querySelector('.rid-box[data-post-id="'+pid+'"]')) return;
        delete _cache[pid]; delete _miss[pid]; delete _busy['load'+pid];
        load(card, pid);
    }
    go(); setTimeout(go, 500); setTimeout(go, 1500); setTimeout(go, 3000);
}
window.GLRiddleRender = { refresh: refreshPost, scan: scan };

(function hookAPI(){
    if (typeof API === 'undefined' || !API.get) { setTimeout(hookAPI, 200); return; }
    if (API._riddleScanHooked) return; API._riddleScanHooked = true;
    var orig = API.get.bind(API);
    API.get = function(path){
        var p = orig.apply(null, arguments);
        var feedLike = typeof path === 'string' && (
            path.indexOf('/feed') === 0 ||
            /^\/posts\/\d+$/.test(path) ||
            (path.indexOf('/spaces/') === 0 && path.indexOf('/feed') !== -1)
        );
        if (feedLike) {
            Promise.resolve(p).then(function(){
                setTimeout(scan, 60); setTimeout(scan, 500);
            }).catch(function(){});
        }
        return p;
    };
})();

setTimeout(scan, 700);
setTimeout(scan, 2000);
setInterval(scan, 4000);

var _lastPath = location.pathname;
setInterval(function(){
    if (location.pathname === _lastPath) return;
    _lastPath = location.pathname;
    _cache = {}; _miss = {}; _busy = {};
    setTimeout(scan, 500); setTimeout(scan, 1500);
}, 800);

console.log('[riddle-render] v1.1 ready');
})();
