/**
 * member-avatar-achievement-badge.js v2.1 (23.07.2026)
 *
 * v2.1: Badge zeigt jetzt IMMER den Pokal (Trophaee) statt des wechselnden
 *       Achievement-Icons. Grund: einheitliches, wiedererkennbares Abzeichen;
 *       die DB-Icons waren teils als HTML-Entities gespeichert und wurden
 *       als Text ausgegeben. Icons erscheinen weiterhin im Sheet (dort
 *       via textContent, also entity-sicher).
 * v2.0: Abzeichen auch im Feed bei allen Autoren, Icon neben dem Namen.
 * v1.0: Nur eigener Avatar.
 *
 * Endpoints:
 *   GET /gamification/achievements                (eigene, volle Liste)
 *   GET /gamification/achievements-batch?uids=... (Feed, neuestes + Anzahl)
 *
 * Fail-silent, mobil-optimiert, keine Aenderung an Hauptdateien.
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

var TROPHY = '\u{1F3C6}';   // Pokal

var myList = null;      // volle eigene Liste (fuer Sheet)
var cache  = {};        // uid -> {title,count} | false
var pending = new Set();
var fetchTimer = null;

function injectCSS(){
    if(document.getElementById('gl-aab-css')) return;
    var s=document.createElement('style'); s.id='gl-aab-css';
    s.textContent=[
        '.gl-aab{display:inline-flex;align-items:center;gap:3px;',
        'padding:2px 7px;border-radius:10px;margin-left:6px;vertical-align:middle;',
        'font-size:10px;font-weight:800;line-height:1.4;color:#5a3a00;',
        'background:linear-gradient(135deg,#FFD700,#FFA500);',
        'box-shadow:0 1px 3px rgba(0,0,0,.18);white-space:nowrap;',
        'cursor:pointer;user-select:none}',
        '.gl-aab-ic{font-size:11px;line-height:1}',
        '.gl-aab-n{font-size:9.5px;font-weight:900}',
        '@media(max-width:600px){.gl-aab{font-size:9px;padding:1px 6px;margin-left:4px}}',
        '.gl-aab-ov{position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.45);',
        'display:flex;align-items:flex-end;justify-content:center}',
        '.gl-aab-sheet{background:#fff;width:100%;max-width:480px;',
        'border-radius:16px 16px 0 0;padding:18px 16px calc(18px + env(safe-area-inset-bottom));',
        'max-height:75vh;overflow:auto;box-shadow:0 -4px 24px rgba(0,0,0,.2)}',
        '@media(min-width:768px){.gl-aab-ov{align-items:center}',
        '.gl-aab-sheet{border-radius:16px;padding-bottom:18px}}',
        '.gl-aab-hd{display:flex;align-items:center;justify-content:space-between;margin-bottom:14px}',
        '.gl-aab-hd h3{margin:0;font-size:16px;font-weight:800;color:#1a202c}',
        '.gl-aab-x{border:0;background:#f1f3f5;width:30px;height:30px;border-radius:50%;',
        'font-size:17px;line-height:1;cursor:pointer;color:#495057}',
        '.gl-aab-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(96px,1fr));gap:10px}',
        '.gl-aab-it{background:#f8f9fa;border:1px solid #e9ecef;border-radius:12px;',
        'padding:12px 8px;text-align:center}',
        '.gl-aab-it .e{font-size:26px;line-height:1;display:block;margin-bottom:6px}',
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

// ── Sheet (nur eigene Abzeichen) ──
// Aufbau per DOM-API statt innerHTML: falls ein Icon noch als HTML-Entity
// in der DB liegt, wird es so als Text gezeigt statt interpretiert.
function openSheet(){
    if(document.querySelector('.gl-aab-ov')) return;
    var list = Array.isArray(myList)?myList:[];

    var ov=document.createElement('div');
    ov.className='gl-aab-ov';

    var sheet=document.createElement('div');
    sheet.className='gl-aab-sheet';
    sheet.setAttribute('role','dialog');
    sheet.setAttribute('aria-label','Meine Abzeichen');

    var hd=document.createElement('div');
    hd.className='gl-aab-hd';
    var h3=document.createElement('h3');
    h3.textContent=TROPHY+' Meine Abzeichen ('+list.length+')';
    var x=document.createElement('button');
    x.className='gl-aab-x';
    x.setAttribute('aria-label','Schlie\u{00DF}en');
    x.textContent='\u{00D7}';
    hd.appendChild(h3); hd.appendChild(x);
    sheet.appendChild(hd);

    if(list.length){
        var grid=document.createElement('div');
        grid.className='gl-aab-grid';
        list.forEach(function(a){
            var it=document.createElement('div');
            it.className='gl-aab-it';
            var e=document.createElement('span');
            e.className='e';
            e.textContent=a.icon || TROPHY;
            var t=document.createElement('div');
            t.className='t';
            t.textContent=a.title || '';
            var d=document.createElement('div');
            d.className='d';
            d.textContent=fmtDate(a.unlocked_at);
            it.appendChild(e); it.appendChild(t); it.appendChild(d);
            grid.appendChild(it);
        });
        sheet.appendChild(grid);
    } else {
        var em=document.createElement('div');
        em.className='gl-aab-empty';
        em.textContent='Noch keine Abzeichen freigeschaltet.';
        sheet.appendChild(em);
    }

    ov.appendChild(sheet);
    ov.addEventListener('click',function(e){
        if(e.target===ov || e.target.classList.contains('gl-aab-x')) ov.remove();
    });
    document.body.appendChild(ov);
}

function loadMine(){
    if(myList!==null) return Promise.resolve();
    return API.get('/gamification/achievements').then(function(r){
        myList=(r&&r.achievements)||[];
    }).catch(function(){ myList=[]; });
}

// ── Batch-Fetch fuer Feed-Autoren ──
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

// Badge: immer Pokal + Anzahl. Kein DB-Icon -> entity-sicher.
function makeBadge(info, own){
    var b=document.createElement('span');
    b.className='gl-aab';
    b.title=(own?'Deine ':'')+info.count+' Abzeichen';

    var ic=document.createElement('span');
    ic.className='gl-aab-ic';
    ic.textContent=TROPHY;
    b.appendChild(ic);

    var n=document.createElement('span');
    n.className='gl-aab-n';
    n.textContent=info.count;
    b.appendChild(n);

    if(own){
        b.addEventListener('click',function(e){
            e.preventDefault(); e.stopPropagation();
            loadMine().then(openSheet);
        });
    } else {
        b.style.cursor='default';
    }
    return b;
}

function nameNode(card){
    return card.querySelector('.wfc-name') ||
           card.querySelector('.wa-msg-name') ||
           card.querySelector('.wa-it-name') ||
           card.querySelector('.post-author') ||
           card.querySelector('.author-name');
}

function applyKnown(){
    var me=myId();
    document.querySelectorAll('[data-author-id]:not([data-glaab-done])').forEach(function(card){
        var uid=parseInt(card.getAttribute('data-author-id'),10);
        if(!uid) return;
        if(uid>=900000){ card.setAttribute('data-glaab-done','1'); return; } // Fake-Member
        if(!(uid in cache)){ pending.add(uid); return; }
        card.setAttribute('data-glaab-done','1');
        var info=cache[uid];
        if(!info) return;
        var n=nameNode(card);
        if(!n || n.querySelector('.gl-aab')) return;
        n.appendChild(makeBadge(info, uid===me));
    });
    if(pending.size) scheduleFetch();
}

function scanFeed(){
    document.querySelectorAll('[data-author-id]:not([data-glaab-scan])').forEach(function(c){
        c.setAttribute('data-glaab-scan','1');
        var uid=parseInt(c.getAttribute('data-author-id'),10);
        if(uid && uid<900000) pending.add(uid);
    });
    if(pending.size) scheduleFetch();
    applyKnown();
}

// ── Eigener Bereich (Header/Profil) ──
function selfNameNodes(){
    var sels=['[data-self-name]','.wa-me-name','#m-profile-name','.mp-name','.member-profile-name'];
    var out=[];
    sels.forEach(function(s){
        document.querySelectorAll(s).forEach(function(el){
            if(!el.querySelector('.gl-aab')) out.push(el);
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
        if(!n.querySelector('.gl-aab')) n.appendChild(makeBadge(info, true));
    });
}

function tick(){
    if(!isMember()) return;
    scanFeed();
    applySelf();
}

function refresh(){
    delete cache[myId()];
    myList=null;
    document.querySelectorAll('.gl-aab').forEach(function(b){ b.remove(); });
    document.querySelectorAll('[data-glaab-done]').forEach(function(c){
        c.removeAttribute('data-glaab-done');
        c.removeAttribute('data-glaab-scan');
    });
    setTimeout(tick, 800);
}

function boot(){
    injectCSS();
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

window.__glAchievementBadgeLoaded='2.1';
})();
