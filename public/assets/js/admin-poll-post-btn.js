/**
 * admin-poll-post-btn.js v1.6
 * v1.6 (22.08.2026): 3 Aenderungen.
 *       1) Default-Laufzeit 7 -> 5 Tage (defaultExpiry). Nach Ablauf blockt
 *          das Backend neue Stimmen (410), der Renderer zeigt das Ergebnis.
 *       2) Hinweistext nennt die 5 Punkte, die Teilnehmer laut
 *          PollPostController v1.6 einmalig gutgeschrieben bekommen.
 *       3) MUTATIONOBSERVER ENTFERNT. Der Observer lief auf document.body mit
 *          subtree:true und feuerte bei JEDER DOM-Aenderung im Feed -> genau
 *          das CPU-Freeze-Muster, das in admin-riddle-post-btn.js v1.2 schon
 *          beseitigt wurde. Ersetzt durch gedrosseltes setInterval mit Guard
 *          (tryInject bricht sofort ab, wenn der Button schon sichtbar ist).
 * v1.5: RACE-FIX — nach erfolgreichem /set window.GLPollRender.refresh(postId)
 *       aufrufen. Der Feed wird in sendPost() oft SCHON neu geladen bevor /set
 *       durchlaeuft -> poll-render cached has_poll:false (sticky) -> Umfrage
 *       erschien nie. refresh() loescht den false-Cache + rendert gezielt nach.
 * v1.4: Farb-Picker im Modal (6 Presets), color in _pending + set()-Payload
 * v1.3: BUGFIX — Post-ID direkt aus POST-Response (res.post.id) statt Umweg
 * v1.2: Hook-Resilienz fuer await API.post
 * v1.1: BUGFIX — _pending bei Route-Wechsel + Modal-Close zuruecksetzen
 * v1.0: Admin-only Umfrage-Button im Composer + Modal
 */
(function(){
'use strict';

var _pending = null; // {question, options, expires_at, color}

/* v1.6: Default-Laufzeit in Tagen */
var DEFAULT_DAYS = 5;
/* v1.6: muss mit PollPostController::POINTS_PER_VOTE uebereinstimmen */
var VOTE_POINTS = 5;

/* v1.4: Farb-Presets – Keys müssen mit Backend-Whitelist matchen */
var COLORS = {
    purple: { label:'Lila',    swatch:'#7c3aed' },
    blue:   { label:'Blau',    swatch:'#2563eb' },
    green:  { label:'Grün',    swatch:'#059669' },
    pink:   { label:'Pink',    swatch:'#db2777' },
    orange: { label:'Orange',  swatch:'#ea580c' },
    teal:   { label:'Türkis',  swatch:'#0891b2' }
};

function isAdmin(){
    try { var r = (State && State.user && State.user.role) || ''; return r === 'admin' || r === 'superadmin'; } catch(e){ return false; }
}

function clearPending(){ _pending = null; markBtnActive(false); }

/* ─── CSS einmalig ─── */
if (!document.getElementById('app-poll-css')) {
    var s = document.createElement('style'); s.id = 'app-poll-css';
    s.textContent =
        '.app-poll-btn{background:#f3f4f6;border:none;border-radius:8px;padding:6px 12px;cursor:pointer;font-size:13px;display:inline-flex;align-items:center;gap:6px;color:#374151;font-family:inherit;font-weight:500;line-height:1;height:32px;white-space:nowrap}'+
        '.app-poll-btn:hover{background:#e5e7eb}'+
        '.app-poll-btn.active{background:#ede9fe;color:#6d28d9}'+
        '.app-poll-ov{position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:99999;display:flex;align-items:flex-end;justify-content:center}'+
        '.app-poll-modal{background:#fff;border-radius:16px 16px 0 0;padding:18px 16px 24px;width:100%;max-width:520px;max-height:90vh;overflow-y:auto;-webkit-overflow-scrolling:touch}'+
        '.app-poll-modal h3{margin:0 0 12px;font-size:16px;color:#111b21;display:flex;justify-content:space-between;align-items:center}'+
        '.app-poll-modal label{display:block;font-size:12px;font-weight:600;color:#6b7280;margin:10px 0 4px}'+
        '.app-poll-modal input[type=text],.app-poll-modal input[type=datetime-local]{width:100%;padding:10px 12px;border:1.5px solid #d1d7db;border-radius:10px;font-size:14px;box-sizing:border-box;background:#fff;color:#111b21;font-family:inherit}'+
        '.app-poll-opt{display:flex;gap:6px;margin-bottom:6px;align-items:center}'+
        '.app-poll-opt input{flex:1}'+
        '.app-poll-opt button{background:#fee2e2;color:#991b1b;border:none;border-radius:8px;width:36px;height:36px;font-size:16px;cursor:pointer;flex-shrink:0}'+
        '.app-poll-add{background:#f3f4f6;border:1px dashed #d1d7db;color:#374151;border-radius:10px;padding:10px;width:100%;cursor:pointer;font-size:13px;font-family:inherit;margin-top:4px}'+
        '.app-poll-add:hover{background:#e5e7eb}'+
        /* v1.4: Farb-Picker */
        '.app-poll-colors{display:flex;gap:8px;flex-wrap:wrap;margin-top:2px}'+
        '.app-poll-color{width:36px;height:36px;border-radius:50%;cursor:pointer;border:3px solid transparent;transition:transform .1s,border-color .15s;position:relative;flex-shrink:0;-webkit-tap-highlight-color:transparent}'+
        '.app-poll-color:hover{transform:scale(1.08)}'+
        '.app-poll-color.selected{border-color:#111b21}'+
        '.app-poll-color.selected::after{content:"✓";position:absolute;inset:0;display:flex;align-items:center;justify-content:center;color:#fff;font-size:16px;font-weight:700;text-shadow:0 1px 2px rgba(0,0,0,.3)}'+
        '.app-poll-submit{margin-top:14px;width:100%;padding:12px;background:#7c3aed;color:#fff;border:none;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer;font-family:inherit}'+
        '.app-poll-submit:disabled{opacity:.5;cursor:not-allowed}'+
        '.app-poll-clear{margin-top:8px;width:100%;padding:9px;background:transparent;border:1px solid #e5e7eb;color:#6b7280;border-radius:10px;font-size:13px;cursor:pointer;font-family:inherit}'+
        '.app-poll-hint{font-size:11px;color:#9ca3af;margin-top:2px;line-height:1.45}'+
        '.app-poll-pts{font-size:11px;color:#6d28d9;background:#f5f3ff;border:1px solid #ddd6fe;border-radius:8px;padding:8px 10px;margin-top:8px;line-height:1.45}'+
        '@media(min-width:560px){.app-poll-ov{align-items:center}.app-poll-modal{border-radius:16px;max-height:80vh}}';
    document.head.appendChild(s);
}

function makeBtn(){
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'app-poll-btn wce-btn';
    b.title = 'Umfrage erstellen';
    b.dataset.appPoll = '1';
    b.innerHTML = '<span style="font-size:15px;line-height:1">📊</span><span>Umfrage</span>';
    b.onclick = function(e){ e.preventDefault(); e.stopPropagation(); openModal(); };
    return b;
}

function colorSwatchesHtml(selected){
    var html = '<div class="app-poll-colors" id="app-poll-colors">';
    Object.keys(COLORS).forEach(function(k){
        var c = COLORS[k];
        var sel = (k === selected) ? ' selected' : '';
        html += '<div class="app-poll-color'+sel+'" data-color="'+k+'" title="'+c.label+'" style="background:'+c.swatch+'"></div>';
    });
    return html + '</div>';
}

function openModal(){
    var old = document.getElementById('app-poll-ov'); if (old) { old.remove(); return; }
    var def = _pending || { question:'', options:['',''], expires_at: defaultExpiry(), color:'purple' };
    if (!def.color) def.color = 'purple';

    var ov = document.createElement('div');
    ov.id = 'app-poll-ov';
    ov.className = 'app-poll-ov';
    var clearBtn = _pending ? '<button class="app-poll-clear" id="app-poll-clear-btn">✕ Vorgemerkte Umfrage entfernen</button>' : '';
    ov.innerHTML =
        '<div class="app-poll-modal">'+
            '<h3>📊 Umfrage erstellen <button id="app-poll-x" style="background:none;border:none;font-size:22px;cursor:pointer;color:#54656f">✕</button></h3>'+
            '<label>Frage</label>'+
            '<input type="text" id="app-poll-q" maxlength="200" placeholder="z.B. Welches Thema interessiert dich am meisten?">'+
            '<label>Antwortmöglichkeiten (2–6)</label>'+
            '<div id="app-poll-opts"></div>'+
            '<button class="app-poll-add" id="app-poll-add-opt">+ Option hinzufügen</button>'+
            '<label>Farbe</label>'+
            colorSwatchesHtml(def.color)+
            '<label>Läuft bis</label>'+
            '<input type="datetime-local" id="app-poll-exp">'+
            '<div class="app-poll-hint">Voreingestellt sind '+DEFAULT_DAYS+' Tage. Danach schließt die Umfrage automatisch – es können keine neuen Stimmen mehr abgegeben werden, das Ergebnis bleibt sichtbar.</div>'+
            '<div class="app-poll-pts">⭐ Teilnehmer erhalten <b>'+VOTE_POINTS+' Punkte</b> – einmalig pro Umfrage. Ein späteres Umstimmen bringt keine weiteren Punkte.</div>'+
            '<button class="app-poll-submit" id="app-poll-save">📊 Übernehmen</button>'+
            clearBtn+
        '</div>';
    document.body.appendChild(ov);

    document.getElementById('app-poll-q').value = def.question || '';
    document.getElementById('app-poll-exp').value = def.expires_at || defaultExpiry();
    renderOpts(def.options && def.options.length ? def.options : ['','']);

    /* Farb-Picker Click-Handler */
    document.querySelectorAll('#app-poll-colors .app-poll-color').forEach(function(el){
        el.onclick = function(){
            document.querySelectorAll('#app-poll-colors .app-poll-color').forEach(function(x){ x.classList.remove('selected'); });
            el.classList.add('selected');
        };
    });

    ov.querySelector('#app-poll-x').onclick = function(){ ov.remove(); };
    ov.addEventListener('click', function(e){ if (e.target === ov) ov.remove(); });
    document.getElementById('app-poll-add-opt').onclick = function(){
        var cur = collectOpts();
        if (cur.length >= 6) { if (typeof Toast !== 'undefined') Toast.error('Max. 6 Optionen'); return; }
        cur.push(''); renderOpts(cur);
    };
    document.getElementById('app-poll-save').onclick = saveModal;
    var cb = document.getElementById('app-poll-clear-btn');
    if (cb) cb.onclick = function(){
        clearPending(); ov.remove();
        if (typeof Toast !== 'undefined') Toast.info('Vorgemerkte Umfrage entfernt');
    };
}

function renderOpts(opts){
    var c = document.getElementById('app-poll-opts'); if (!c) return;
    c.innerHTML = opts.map(function(v, i){
        return '<div class="app-poll-opt">'+
            '<input type="text" maxlength="100" placeholder="Option '+(i+1)+'" value="'+(v||'').replace(/"/g,'&quot;')+'">'+
            (opts.length > 2 ? '<button type="button" data-rm="'+i+'" title="Entfernen">✕</button>' : '')+
        '</div>';
    }).join('');
    c.querySelectorAll('[data-rm]').forEach(function(b){
        b.onclick = function(){
            var idx = parseInt(b.dataset.rm, 10);
            var cur = collectOpts();
            cur.splice(idx, 1);
            renderOpts(cur);
        };
    });
}

function collectOpts(){
    var inputs = document.querySelectorAll('#app-poll-opts input');
    var out = []; inputs.forEach(function(inp){ out.push(inp.value); });
    return out;
}

function getSelectedColor(){
    var sel = document.querySelector('#app-poll-colors .app-poll-color.selected');
    var c = sel && sel.dataset.color;
    return COLORS[c] ? c : 'purple';
}

/* v1.6: 5 statt 7 Tage */
function defaultExpiry(){
    var d = new Date(); d.setDate(d.getDate() + DEFAULT_DAYS);
    function pad(n){ return n < 10 ? '0'+n : n; }
    return d.getFullYear()+'-'+pad(d.getMonth()+1)+'-'+pad(d.getDate())+'T'+pad(d.getHours())+':'+pad(d.getMinutes());
}

function saveModal(){
    var q = (document.getElementById('app-poll-q').value || '').trim();
    var exp = document.getElementById('app-poll-exp').value;
    var rawOpts = collectOpts();
    var opts = [];
    rawOpts.forEach(function(o){ var t = (o||'').trim(); if (t) opts.push(t); });

    if (!q) { if (typeof Toast !== 'undefined') Toast.error('Bitte Frage eingeben'); return; }
    if (opts.length < 2) { if (typeof Toast !== 'undefined') Toast.error('Mindestens 2 Optionen'); return; }
    if (exp && new Date(exp).getTime() < Date.now() + 60000) {
        if (typeof Toast !== 'undefined') Toast.error('Ablauf muss in der Zukunft liegen'); return;
    }

    _pending = {
        question: q,
        options: opts,
        expires_at: exp ? new Date(exp).toISOString() : null,
        color: getSelectedColor()
    };
    var ov = document.getElementById('app-poll-ov'); if (ov) ov.remove();
    markBtnActive(true);
    if (typeof Toast !== 'undefined') Toast.success('Umfrage bereit – jetzt "Posten" drücken');
}

function markBtnActive(active){
    document.querySelectorAll('.app-poll-btn').forEach(function(b){
        if (active) b.classList.add('active'); else b.classList.remove('active');
    });
}

function attachPoll(postId, poll){
    return API.post('/community/polls/'+postId+'/set', poll).then(function(r){
        if (r === null) {
            if (typeof Toast !== 'undefined') Toast.error('Umfrage konnte nicht gesetzt werden');
            markBtnActive(false); return;
        }
        if (typeof Toast !== 'undefined') Toast.info('📊 Umfrage angehängt');
        markBtnActive(false);
        // v1.5: Race-Fix — Feed wurde ggf. SCHON vor diesem /set neu geladen und
        // hat den Post mit has_poll:false gecached. Render gezielt nachziehen.
        try { if (window.GLPollRender && window.GLPollRender.refresh) window.GLPollRender.refresh(postId); } catch(e){}
    }).catch(function(){
        if (typeof Toast !== 'undefined') Toast.error('Umfrage-Fehler');
        markBtnActive(false);
    });
}

(function hookAPI(){
    if (typeof API === 'undefined' || !API.post) { setTimeout(hookAPI, 200); return; }
    if (API._appPollHooked) return; API._appPollHooked = true;
    var orig = API.post.bind(API);
    API.post = function(path, body, opts){
        var isPost = (path === '/posts' || path === 'posts');
        var promise = orig(path, body, opts);
        if (isPost && _pending) {
            var poll = _pending;
            _pending = null;
            Promise.resolve(promise).then(function(res){
                if (!res) { markBtnActive(false); return; }
                var directId = null;
                if (res && res.post && res.post.id) directId = res.post.id;
                else if (res && res.id) directId = res.id;
                if (directId) { attachPoll(directId, poll); return; }
                setTimeout(function(){
                    API.get('/feed?limit=1').then(function(r){
                        var ps = (r && r.posts) || [];
                        if (!ps.length) { markBtnActive(false); return; }
                        var target = ps.find(function(p){ return !p.is_pinned; }) || ps[0];
                        attachPoll(target.id, poll);
                    }).catch(function(){ markBtnActive(false); });
                }, 800);
            }).catch(function(){ markBtnActive(false); });
        }
        return promise;
    };
})();

function findAnchor(){
    var wce = document.querySelector('.wce-btn[data-wce-pos="left"]');
    if (wce && wce.offsetParent) return wce;
    var ids = ['wfc-counter-btn', 'wfc-cd-btn', 'wfc-cta-btn'];
    for (var i = 0; i < ids.length; i++) {
        var el = document.getElementById(ids[i]);
        if (el && el.offsetParent) return el;
    }
    return null;
}

function tryInject(){
    if (!isAdmin()) return;
    var existing = document.querySelector('button[data-app-poll]');
    if (existing && existing.offsetParent) return;
    var anchor = findAnchor();
    if (!anchor || !anchor.parentNode) return;
    document.querySelectorAll('button[data-app-poll]').forEach(function(b){ b.remove(); });
    var btn = makeBtn();
    anchor.parentNode.insertBefore(btn, anchor.nextSibling);
    if (_pending) markBtnActive(true);
}

/* v1.6: KEIN MutationObserver mehr (CPU-Freeze-Risiko) — gedrosseltes Polling
   wie in admin-riddle-post-btn.js v1.2. tryInject() bricht sofort ab, solange
   der Button sichtbar ist, kostet also im Normalfall einen querySelector. */
setTimeout(tryInject, 600);
setTimeout(tryInject, 1800);
setInterval(tryInject, 1200);

var _lastPath = location.pathname;
setInterval(function(){
    if (location.pathname !== _lastPath) {
        _lastPath = location.pathname;
        if (_pending) clearPending();
    }
}, 600);

console.log('[app-poll] v1.6 ready');
})();
