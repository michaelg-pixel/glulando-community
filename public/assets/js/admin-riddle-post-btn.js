/**
 * admin-riddle-post-btn.js v1.3 (29.07.2026)
 * v1.3: Ablaufdatum ist PFLICHT (Backend v1.1 erzwingt es ebenfalls). Grund:
 *       Kommentare sind bis zum Ablauf gesperrt — ohne Ablauf blieben sie
 *       dauerhaft zu. Modal erklaert die Sperre jetzt direkt.
 * v1.2 BUGFIX SICHTBARKEIT: Der Button trug die Klasse `wce-btn`.
 *      member-wa-composer-extras.js v3.0 raeumt bei jedem Neuaufbau des
 *      Composers ALLE `.wce-btn` weg -> der Button verschwand sofort wieder.
 *      Jetzt eigenstaendige Klasse `app-rid-btn` + window.glRiddleDebug().
 * v1.1 Escaping komplett + Ablaufdatum beim Wiederoeffnen erhalten.
 * v1.0 Admin-only "Rätsel"-Button im Composer + Modal.
 *
 * Merkt sich die Konfiguration vor und haengt sie nach dem Posten via
 * POST /community/riddles/{id}/set an den frisch erstellten Post an.
 *
 * Bewusst KEIN MutationObserver auf document.body (CPU-Freeze-Risiko):
 * Injection laeuft ueber ein gedrosseltes setInterval mit Guard.
 */
(function(){
'use strict';

var _pending = null; // {question, solution, hint, points, expires_at, _expLocal}

function isAdmin(){
    try { var r = (State && State.user && State.user.role) || ''; return r === 'admin' || r === 'superadmin'; }
    catch(e){ return false; }
}
function toast(kind, msg){ try { if (typeof Toast !== 'undefined' && Toast[kind]) Toast[kind](msg); } catch(e){} }
function clearPending(){ _pending = null; markBtnActive(false); }

if (!document.getElementById('app-riddle-css')) {
    var s = document.createElement('style'); s.id = 'app-riddle-css';
    s.textContent =
        '.app-rid-btn{background:#f3f4f6;border:none;border-radius:8px;padding:6px 12px;cursor:pointer;font-size:13px;display:inline-flex;align-items:center;gap:6px;color:#374151;font-family:inherit;font-weight:500;line-height:1;height:32px;white-space:nowrap}'+
        '.app-rid-btn:hover{background:#e5e7eb}'+
        '.app-rid-btn.active{background:#fef3c7;color:#b45309}'+
        'body.dark .app-rid-btn{background:#253345;color:#e2e8f0}'+
        '.app-rid-ov{position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:99999;display:flex;align-items:flex-end;justify-content:center}'+
        '.app-rid-modal{background:#fff;border-radius:16px 16px 0 0;padding:18px 16px 24px;width:100%;max-width:520px;max-height:90vh;overflow-y:auto;-webkit-overflow-scrolling:touch}'+
        '.app-rid-modal h3{margin:0 0 12px;font-size:16px;color:#111b21;display:flex;justify-content:space-between;align-items:center}'+
        '.app-rid-modal label{display:block;font-size:12px;font-weight:600;color:#6b7280;margin:10px 0 4px}'+
        '.app-rid-modal input,.app-rid-modal textarea{width:100%;padding:10px 12px;border:1.5px solid #d1d7db;border-radius:10px;font-size:14px;box-sizing:border-box;background:#fff;color:#111b21;font-family:inherit}'+
        '.app-rid-modal textarea{min-height:70px;resize:vertical}'+
        '.app-rid-hint{font-size:11px;color:#9ca3af;margin-top:4px}'+
        '.app-rid-lock{font-size:11px;color:#92400e;background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:8px 10px;margin-top:8px;line-height:1.45}'+
        '.app-rid-submit{margin-top:14px;width:100%;padding:12px;background:#d97706;color:#fff;border:none;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer;font-family:inherit}'+
        '.app-rid-clear{margin-top:8px;width:100%;padding:9px;background:transparent;border:1px solid #e5e7eb;color:#6b7280;border-radius:10px;font-size:13px;cursor:pointer;font-family:inherit}'+
        '@media(min-width:560px){.app-rid-ov{align-items:center}.app-rid-modal{border-radius:16px;max-height:80vh}}';
    document.head.appendChild(s);
}

function esc(v){
    return (v == null ? '' : String(v)).replace(/[<>&"']/g, function(c){
        return {'<':'&lt;','>':'&gt;','&':'&amp;','"':'&quot;',"'":'&#39;'}[c];
    });
}

function pad(n){ return n < 10 ? '0'+n : n; }
function toLocal(d){
    return d.getFullYear()+'-'+pad(d.getMonth()+1)+'-'+pad(d.getDate())+'T'+pad(d.getHours())+':'+pad(d.getMinutes());
}
function defaultExpiry(){ var d = new Date(); d.setDate(d.getDate() + 3); return toLocal(d); }
function minExpiry(){ return toLocal(new Date(Date.now() + 5*60000)); }

/* v1.2: KEINE wce-btn-Klasse mehr (wird sonst von wce v3.0 entfernt) */
function makeBtn(){
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'app-rid-btn';
    b.title = 'Rätsel erstellen';
    b.dataset.appRiddle = '1';
    b.innerHTML = '<span style="font-size:15px;line-height:1">🧩</span><span>Rätsel</span>';
    b.onclick = function(e){ e.preventDefault(); e.stopPropagation(); openModal(); };
    return b;
}

function openModal(){
    var old = document.getElementById('app-rid-ov'); if (old) { old.remove(); return; }
    var d = _pending || { question:'', solution:'', hint:'', points:20, _expLocal: defaultExpiry() };

    var ov = document.createElement('div');
    ov.id = 'app-rid-ov'; ov.className = 'app-rid-ov';
    ov.innerHTML =
        '<div class="app-rid-modal">'+
            '<h3>🧩 Rätsel erstellen <button id="app-rid-x" style="background:none;border:none;font-size:22px;cursor:pointer;color:#54656f">✕</button></h3>'+
            '<label>Rätselfrage</label>'+
            '<textarea id="app-rid-q" maxlength="300" placeholder="z.B. Ich habe Städte, aber keine Häuser. Was bin ich?">'+esc(d.question)+'</textarea>'+
            '<label>Lösungswort</label>'+
            '<input type="text" id="app-rid-sol" maxlength="100" placeholder="z.B. Landkarte" value="'+esc(d.solution)+'">'+
            '<div class="app-rid-hint">Groß-/Kleinschreibung, Umlaute und Leerzeichen werden ignoriert.</div>'+
            '<label>Hinweis (optional)</label>'+
            '<input type="text" id="app-rid-hint" maxlength="200" placeholder="z.B. Man faltet es zusammen" value="'+esc(d.hint)+'">'+
            '<label>Punkte bei richtiger Lösung</label>'+
            '<input type="number" id="app-rid-pts" min="1" max="500" step="1" value="'+esc(d.points)+'">'+
            '<label>Rätsel läuft bis (Pflicht)</label>'+
            '<input type="datetime-local" id="app-rid-exp" min="'+esc(minExpiry())+'" value="'+esc(d._expLocal || defaultExpiry())+'">'+
            '<div class="app-rid-lock">🔒 Bis zu diesem Zeitpunkt sind die <b>Kommentare gesperrt</b> – niemand kann die Lösung verraten. Danach öffnen sie automatisch und du postest die Auflösung als Kommentar.</div>'+
            '<div class="app-rid-hint">1 Versuch pro Mitglied und Tag. Die ersten 3 Löser bekommen +25 % Bonus.</div>'+
            '<button class="app-rid-submit" id="app-rid-save">🧩 Übernehmen</button>'+
            (_pending ? '<button class="app-rid-clear" id="app-rid-clear-btn">✕ Vorgemerktes Rätsel entfernen</button>' : '')+
        '</div>';
    document.body.appendChild(ov);

    ov.querySelector('#app-rid-x').onclick = function(){ ov.remove(); };
    ov.addEventListener('click', function(e){ if (e.target === ov) ov.remove(); });
    ov.querySelector('#app-rid-save').onclick = saveModal;
    var cb = ov.querySelector('#app-rid-clear-btn');
    if (cb) cb.onclick = function(){ clearPending(); ov.remove(); toast('info','Vorgemerktes Rätsel entfernt'); };
}

function saveModal(){
    var q   = (document.getElementById('app-rid-q').value || '').trim();
    var sol = (document.getElementById('app-rid-sol').value || '').trim();
    var hint= (document.getElementById('app-rid-hint').value || '').trim();
    var pts = parseInt(document.getElementById('app-rid-pts').value, 10);
    var exp = document.getElementById('app-rid-exp').value;

    if (!q)   { toast('error','Bitte Rätselfrage eingeben'); return; }
    if (!sol) { toast('error','Bitte Lösungswort eingeben'); return; }
    if (isNaN(pts) || pts < 1 || pts > 500) { toast('error','Punkte: 1 bis 500'); return; }
    /* v1.3: Ablauf ist Pflicht — daran haengt die Kommentar-Freigabe */
    if (!exp) { toast('error','Bitte Laufzeit-Ende wählen (steuert die Kommentar-Freigabe)'); return; }
    if (new Date(exp).getTime() < Date.now() + 60000) { toast('error','Ende muss in der Zukunft liegen'); return; }

    _pending = {
        question: q, solution: sol, hint: hint, points: pts,
        expires_at: new Date(exp).toISOString(),
        _expLocal: exp
    };
    var ov = document.getElementById('app-rid-ov'); if (ov) ov.remove();
    markBtnActive(true);
    toast('success','Rätsel bereit – jetzt "Posten" drücken');
}

function markBtnActive(active){
    document.querySelectorAll('.app-rid-btn').forEach(function(b){
        if (active) b.classList.add('active'); else b.classList.remove('active');
    });
}

function attach(postId, riddle){
    var body = {
        question: riddle.question, solution: riddle.solution,
        hint: riddle.hint, points: riddle.points, expires_at: riddle.expires_at
    };
    return API.post('/community/riddles/'+postId+'/set', body).then(function(r){
        if (r === null) { toast('error','Rätsel konnte nicht gesetzt werden'); markBtnActive(false); return; }
        toast('info','🧩 Rätsel angehängt – Kommentare bis zum Ende gesperrt');
        markBtnActive(false);
        try { if (window.GLRiddleRender && window.GLRiddleRender.refresh) window.GLRiddleRender.refresh(postId); } catch(e){}
    }).catch(function(){ toast('error','Rätsel-Fehler'); markBtnActive(false); });
}

(function hookAPI(){
    if (typeof API === 'undefined' || !API.post) { setTimeout(hookAPI, 200); return; }
    if (API._appRiddleHooked) return; API._appRiddleHooked = true;
    var orig = API.post.bind(API);
    API.post = function(path, body, opts){
        var isPost = (path === '/posts' || path === 'posts');
        var promise = orig(path, body, opts);
        if (isPost && _pending) {
            var riddle = _pending; _pending = null;
            Promise.resolve(promise).then(function(res){
                if (!res) { markBtnActive(false); return; }
                var id = (res.post && res.post.id) || res.id || null;
                if (id) { attach(id, riddle); return; }
                setTimeout(function(){
                    API.get('/feed?limit=1').then(function(r){
                        var ps = (r && r.posts) || [];
                        if (!ps.length) { markBtnActive(false); return; }
                        var t = ps.find(function(p){ return !p.is_pinned; }) || ps[0];
                        attach(t.id, riddle);
                    }).catch(function(){ markBtnActive(false); });
                }, 800);
            }).catch(function(){ markBtnActive(false); });
        }
        return promise;
    };
})();

function findAnchor(){
    var poll = document.querySelector('button[data-app-poll]');
    if (poll && poll.offsetParent) return poll;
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
    var existing = document.querySelector('button[data-app-riddle]');
    if (existing && existing.offsetParent) return;
    var anchor = findAnchor();
    if (!anchor || !anchor.parentNode) return;
    document.querySelectorAll('button[data-app-riddle]').forEach(function(b){ b.remove(); });
    var btn = makeBtn();
    anchor.parentNode.insertBefore(btn, anchor.nextSibling);
    if (_pending) markBtnActive(true);
}

setTimeout(tryInject, 700);
setTimeout(tryInject, 2000);
setInterval(tryInject, 1200);

var _lastPath = location.pathname;
setInterval(function(){
    if (location.pathname !== _lastPath) { _lastPath = location.pathname; if (_pending) clearPending(); }
}, 800);

window.glRiddleDebug = function(){
    return {
        version: '1.3',
        isAdmin: isAdmin(),
        role: (typeof State !== 'undefined' && State.user && State.user.role) || null,
        anchorFound: !!findAnchor(),
        btnInDom: document.querySelectorAll('button[data-app-riddle]').length,
        pending: !!_pending
    };
};

console.log('[app-riddle] v1.3 ready');
})();
