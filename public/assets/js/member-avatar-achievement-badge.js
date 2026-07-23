/**
 * member-avatar-achievement-badge.js v2.3 (23.07.2026)
 *
 * v2.3: 3 Aenderungen.
 *   1) KEIN Badge auf KI-/Autopost-Beitraegen. Abzeichen sind eine
 *      Auszeichnung fuer echte Mitglieder-Aktivitaet; auf automatisch
 *      erzeugten Posts wirkten sie zufaellig. Erkennung ueber
 *      [data-ai], .gl-ai-badge, .wfc-ai o.ae. innerhalb der Card.
 *   2) Badge sitzt wieder RECHTS NEBEN dem Namen in derselben Zeile.
 *      v2.2 hatte es als Geschwister neben .wfc-name gehaengt, um den
 *      Klick-Konflikt zu loesen — dadurch rutschte es UNTER den Namen,
 *      weil .wfc-head seine Kinder vertikal stapelt. Jetzt wieder IN
 *      .wfc-name; der Klick wird stattdessen ueber einen
 *      document-Capture-Guard abgefangen (siehe 3).
 *   3) Klick oeffnet zuverlaessig das Sheet: document-Capture-Listener,
 *      registriert BEVOR member-wfc-avatar-click.js laedt (Reihenfolge
 *      laut scripts.json) + stopImmediatePropagation().
 * v2.2: Klick-Fix + Sheet zeigt offene Abzeichen.
 * v2.1: Immer Pokal statt DB-Icon.
 * v2.0: Feed + Icon neben Namen.
 *
 * Hinweis: Zwei Accounts koennen denselben Anzeigenamen haben
 * (z.B. superadmin id 1 + admin id 18). Unterschiedliche Zahlen am
 * gleichen Namen sind dann korrekt — es sind verschiedene User.
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

var TROPHY = '\u{1F3C6}';

var allDefs = null;
var cache  = {};
var pending = new Set();
var fetchTimer = null;

function injectCSS(){
    if(document.getElementById('gl-aab-css')) return;
    var s=document.createElement('style'); s.id='gl-aab-css';
    s.textContent=[
        '.gl-aab{display:inline-flex;align-items:center;gap:3px;',
        'padding:2px 7px;border-radius:10px;margin-left:6px;',
        'vertical-align:middle;flex:none;',
        'font-size:10px;font-weight:800;line-height:1.4;color:#5a3a00;',
        'background:linear-gradient(135deg,#FFD700,#FFA500);',
        'box-shadow:0 1px 3px rgba(0,0,0,.18);white-space:nowrap;',
        'user-select:none;position:relative;z-index:3}',
        '.gl-aab-own{cursor:pointer}',
        '.gl-aab-ic{font-size:11px;line-height:1}',
        '.gl-aab-n{font-size:9.5px;font-weight:900}',
        '@media(max-width:600px){.gl-aab{font-size:9px;padding:1px 6px;margin-left:4px}}',
        '.gl-aab-ov{position:fixed;inset:0;z-index:99999;background:rgba(0,0,0,.45);',
        'display:flex;align-items:flex-end;justify-content:center}',
        '.gl-aab-sheet{background:#fff;width:100%;max-width:480px;',
        'border-radius:16px 16px 0 0;padding:18px 16px calc(18px + env(safe-area-inset-bottom));',
        'max-height:78vh;overflow:auto;box-shadow:0 -4px 24px rgba(0,0,0,.2)}',
        '@media(min-width:768px){.gl-aab-ov{align-items:center}',
        '.gl-aab-sheet{border-radius:16px;padding-bottom:18px}}',
        '.gl-aab-hd{display:flex;align-items:center;justify-content:space-between;margin-bottom:6px}',
        '.gl-aab-hd h3{margin:0;font-size:16px;font-weight:800;color:#1a202c}',
        '.gl-aab-x{border:0;background:#f1f3f5;width:30px;height:30px;border-radius:50%;',
        'font-size:17px;line-height:1;cursor:pointer;color:#495057;flex:none}',
        '.gl-aab-sub{font-size:12px;color:#868e96;margin-bottom:14px}',
        '.gl-aab-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(96px,1fr));gap:10px}',
        '.gl-aab-it{background:#fffdf5;border:1px solid #ffe8a3;border-radius:12px;',
        'padding:12px 8px;text-align:center}',
        '.gl-aab-it.locked{background:#f8f9fa;border-color:#e9ecef;opacity:.6}',
        '.gl-aab-it .e{font-size:26px;line-height:1;display:block;margin-bottom:6px}',
        '.gl-aab-it.locked .e{filter:grayscale(1)}',
        '.gl-aab-it .t{font-size:11px;font-weight:700;color:#343a40;line-height:1.25}',
        '.gl-aab-it .d{font-size:9.5px;color:#868e96;margin-top:3px}',
        '.gl-aab-empty{text-align:center;color:#868e96;font-size:13px;padding:20px 0}'
    ].join('');
    document.head.appendChild(s);
}

function fmtDate(s){
    if(!s) return '';
    var d=new Date(String(s).replace(' ','T'));
    if(isNaN(d.getTime())) return '';
    return d.toLocaleDateString('de-DE',{day:'2-digit',month:'2-digit',year:'2-digit'});
}

function myId(){
    return (typeof State!=='undefined' && State.user) ? parseInt(State.user.id||0,10) : 0;
}

function isMember(){
    return typeof State!=='undefined' && State.user &&
        (State.user.role==='member' || State.user.role==='free');
}

// v2.3: KI-/Autopost-Karten bekommen kein Abzeichen-Badge.
function isAiCard(card){
    if(!card) return false;
    if(card.hasAttribute('data-ai') && card.getAttribute('data-ai') !== '0') return true;
    if(card.getAttribute('data-is-ai') === '1') return true;
    if(card.querySelector('.gl-ai-badge, .wfc-ai, .ai-badge, [data-ai-badge]')) return true;
    // Text-Fallback: KI-Chip im Kopfbereich der Karte
    var head = card.querySelector('.wfc-head') || card;
    var chips = head.querySelectorAll('span,small,em,b');
    for (var i=0; i<chips.length; i++){
        var t = (chips[i].textContent||'').trim();
        if (t === 'KI' || t === '\u{1F916} KI' || t === 'AI') return true;
    }
    return false;
}

function openSheet(){
    if(document.querySelector('.gl-aab-ov')) return;
    var list = Array.isArray(allDefs)?allDefs:[];
    var got  = list.filter(function(a){ return a.unlocked; });

    var ov=document.createElement('div');
    ov.className='gl-aab-ov';

    var sheet=document.createElement('div');
    sheet.className='gl-aab-sheet';
    sheet.setAttribute('role','dialog');
    sheet.setAttribute('aria-label','Abzeichen');

    var hd=document.createElement('div');
    hd.className='gl-aab-hd';
    var h3=document.createElement('h3');
    h3.textContent=TROPHY+' Meine Abzeichen';
    var x=document.createElement('button');
    x.className='gl-aab-x';
    x.setAttribute('aria-label','Schlie\u{00DF}en');
    x.textContent='\u{00D7}';
    hd.appendChild(h3); hd.appendChild(x);
    sheet.appendChild(hd);

    var sub=document.createElement('div');
    sub.className='gl-aab-sub';
    sub.textContent=got.length+' von '+list.length+' freigeschaltet';
    sheet.appendChild(sub);

    if(list.length){
        var sorted=list.slice().sort(function(a,b){
            return (b.unlocked?1:0)-(a.unlocked?1:0);
        });
        var grid=document.createElement('div');
        grid.className='gl-aab-grid';
        sorted.forEach(function(a){
            var it=document.createElement('div');
            it.className='gl-aab-it'+(a.unlocked?'':' locked');
            var e=document.createElement('span');
            e.className='e';
            e.textContent=a.icon || TROPHY;
            var t=document.createElement('div');
            t.className='t';
            t.textContent=a.title || '';
            var d=document.createElement('div');
            d.className='d';
            d.textContent=a.unlocked ? fmtDate(a.unlocked_at) : 'noch offen';
            it.appendChild(e); it.appendChild(t); it.appendChild(d);
            grid.appendChild(it);
        });
        sheet.appendChild(grid);
    } else {
        var em=document.createElement('div');
        em.className='gl-aab-empty';
        em.textContent='Keine Abzeichen verf\u{00FC}gbar.';
        sheet.appendChild(em);
    }

    ov.appendChild(sheet);
    ov.addEventListener('click',function(e){
        if(e.target===ov || e.target.classList.contains('gl-aab-x')) ov.remove();
    });
    document.body.appendChild(ov);
}

function loadDefs(){
    if(allDefs!==null) return Promise.resolve();
    return API.get('/engagement/achievements').then(function(r){
        allDefs=(r&&r.achievements)||[];
    }).catch(function(){ allDefs=[]; });
}

function scheduleFetch(){
    if(fetchTimer) return;
    fetchTimer=setTimeout(function(){
        fetchTimer=null;
        var ids=[];
        pending.forEach(function(id){ if(!(id in cache)) ids.push(id); });
        pending.clear();
        if(!ids.length){ applyKnown(); return; }
        while(ids.length) doFetch(ids.splice(0,60));
    },300);
}

function doFetch(ids){
    API.get('/gamification/achievements-batch?uids='+ids.join(',')).then(function(res){
        var b=(res&&res.badges)||{};
        ids.forEach(function(id){
            var info=b[String(id)];
            cache[id]=(info&&info.count>0)?info:false;
        });
    }).catch(function(){
        ids.forEach(function(id){ cache[id]=false; });
    }).then(applyKnown);
}

function makeBadge(info, own){
    var b=document.createElement('span');
    b.className='gl-aab'+(own?' gl-aab-own':'');
    b.setAttribute('data-gl-aab','1');
    b.title=(own?'Deine ':'')+info.count+' Abzeichen'+(own?' \u{2013} tippen f\u{00FC}r Details':'');

    var ic=document.createElement('span');
    ic.className='gl-aab-ic';
    ic.textContent=TROPHY;
    b.appendChild(ic);

    var n=document.createElement('span');
    n.className='gl-aab-n';
    n.textContent=info.count;
    b.appendChild(n);

    if(own) b.setAttribute('data-gl-aab-own','1');
    return b;
}

// v2.3: Guard auf document — faengt Klicks aufs eigene Badge ab,
// egal welcher fremde Handler sonst noch registriert ist.
function bindGlobalClick(){
    if(window.__glAabClickBound) return;
    window.__glAabClickBound = true;
    document.addEventListener('click', function(e){
        var b = e.target.closest ? e.target.closest('[data-gl-aab-own]') : null;
        if(!b) return;
        e.preventDefault();
        e.stopPropagation();
        if(e.stopImmediatePropagation) e.stopImmediatePropagation();
        loadDefs().then(openSheet);
    }, true);
}

function nameNode(card){
    return card.querySelector('.wfc-name') ||
           card.querySelector('.wa-msg-name') ||
           card.querySelector('.wa-it-name') ||
           card.querySelector('.post-author') ||
           card.querySelector('.author-name');
}

// v2.3: Badge INS Namens-Element (wie v2.0) -> sitzt zuverlaessig rechts
// neben dem Namen in derselben Zeile. Der Klick-Konflikt mit
// member-wfc-avatar-click.js wird NICHT ueber die DOM-Position geloest
// (das haette das Badge unter den Namen geschoben, weil .wfc-head seine
// Kinder vertikal stapelt), sondern ueber den document-Capture-Guard in
// bindGlobalClick(): unser Script laedt laut scripts.json VOR
// member-wfc-avatar-click.js, bei gleicher Capture-Phase gewinnt der
// zuerst registrierte Listener. stopImmediatePropagation() stoppt den Rest.
function attachBadge(nameEl, badge){
    nameEl.appendChild(badge);
}

function badgeNearby(nameEl){
    if(!nameEl) return true;
    if(nameEl.querySelector && nameEl.querySelector('.gl-aab')) return true;
    var sib=nameEl.nextElementSibling;
    return !!(sib && sib.classList && sib.classList.contains('gl-aab'));
}

function applyKnown(){
    var me=myId();
    document.querySelectorAll('[data-author-id]:not([data-glaab-done])').forEach(function(card){
        var uid=parseInt(card.getAttribute('data-author-id'),10);
        if(!uid) return;
        if(uid>=900000){ card.setAttribute('data-glaab-done','1'); return; }
        // v2.3: KI-/Autoposts bekommen kein Abzeichen
        if(isAiCard(card)){ card.setAttribute('data-glaab-done','1'); return; }
        if(!(uid in cache)){ pending.add(uid); return; }
        card.setAttribute('data-glaab-done','1');
        var info=cache[uid];
        if(!info) return;
        var n=nameNode(card);
        if(!n || badgeNearby(n)) return;
        attachBadge(n, makeBadge(info, uid===me));
    });
    if(pending.size) scheduleFetch();
}

function scanFeed(){
    document.querySelectorAll('[data-author-id]:not([data-glaab-scan])').forEach(function(c){
        c.setAttribute('data-glaab-scan','1');
        if(isAiCard(c)) return;
        var uid=parseInt(c.getAttribute('data-author-id'),10);
        if(uid && uid<900000) pending.add(uid);
    });
    if(pending.size) scheduleFetch();
    applyKnown();
}

function selfNameNodes(){
    var sels=['[data-self-name]','.wa-me-name','#m-profile-name','.mp-name','.member-profile-name'];
    var out=[];
    sels.forEach(function(s){
        document.querySelectorAll(s).forEach(function(el){
            if(!badgeNearby(el)) out.push(el);
        });
    });
    return out;
}

function applySelf(){
    var nodes=selfNameNodes();
    if(!nodes.length) return;
    var me=myId();
    if(!me) return;
    if(!(me in cache)){ pending.add(me); scheduleFetch(); return; }
    var info=cache[me];
    if(!info) return;
    nodes.forEach(function(n){
        if(!badgeNearby(n)) attachBadge(n, makeBadge(info, true));
    });
}

function tick(){
    if(!isMember()) return;
    scanFeed();
    applySelf();
}

function refresh(){
    delete cache[myId()];
    allDefs=null;
    document.querySelectorAll('.gl-aab').forEach(function(b){ b.remove(); });
    document.querySelectorAll('[data-glaab-done]').forEach(function(c){
        c.removeAttribute('data-glaab-done');
        c.removeAttribute('data-glaab-scan');
    });
    setTimeout(tick, 800);
}

function boot(){
    injectCSS();
    bindGlobalClick();
    tick();
    setInterval(tick, 1800);
    window.addEventListener('gulu:points-changed', refresh);
}

var bi=setInterval(function(){
    if(typeof State!=='undefined' && State.user){
        clearInterval(bi);
        boot();
    }
},400);
setTimeout(function(){ clearInterval(bi); }, 30000);

window.__glAchievementBadgeLoaded='2.3';
})();
