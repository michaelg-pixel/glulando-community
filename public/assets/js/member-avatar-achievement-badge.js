/**
 * member-avatar-achievement-badge.js v2.0 (23.07.2026)
 *
 * v2.0: Abzeichen jetzt auch im Feed bei allen Autoren.
 *       Darstellung geaendert: Icon NEBEN DEM NAMEN statt am Avatar.
 *       Grund: Avatar traegt bereits das Punkte-Badge (unten-rechts);
 *       ein zweites Badge am 40px-Kreis wird auf Mobil unruhig.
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

var myList = null;      // volle eigene Liste (fuer Sheet)
var cache  = {};        // uid -> {icon,title,count} | false
var pending = new Set();
var fetchTimer = null;

function injectCSS(){
    if(document.getElementById('gl-aab-css')) return;
    var s=document.createElement('style'); s.id='gl-aab-css';
    s.textContent=[
        '.gl-aab{display:inline-flex;align-items:center;gap:2px;',
        'padding:1px 6px;border-radius:9px;margin-left:6px;vertical-align:middle;',
        'font-size:10px;font-weight:800;line-height:1.4;color:#fff;',
        'background:linear-gradient(135deg,#6C5CE7,#A29BFE);',
        'box-shadow:0 1px 2px rgba(0,0,0,.15);white-space:nowrap;',
        'cursor:pointer;user-select:none}',
        '.gl-aab-ic{font-size:10px}',
        '.gl-aab-n{font-size:9px;opacity:.95}',
        '@media(max-width:600px){.gl-aab{font-size:9px;padding:1px 5px;margin-left:4px}}',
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

function esc(s){
    return String(s==null?'':s).replace(/[&<>"']/g,function(c){
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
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

// ── Sheet (nur fuer eigene Abzeichen) ──
function openSheet(){
    if(document.querySelector('.gl-aab-ov')) return;
    var list = Array.isArray(myList)?myList:[];
    var body = list.length
        ? '<div class="gl-aab-grid">'+list.map(function(a){
              return '<div class="gl-aab-it"><span class="e">'+esc(a.icon||'\u{1F3C5}')+'</span>'+
                     '<div class="t">'+esc(a.title||'')+'</div>'+
                     '<div class="d">'+esc(fmtDate(a.unlocked_at))+'</div></div>';
          }).join('')+'</div>'
        : '<div class="gl-aab-empty">Noch keine Abzeichen freigeschaltet.</div>';

    var ov=document.createElement('div');
    ov.className='gl-aab-ov';
    ov.innerHTML='<div class="gl-aab-sheet" role="dialog" aria-label="Meine Abzeichen">'+
        '<div class="gl-aab-hd"><h3>\u{1F3C5} Meine Abzeichen ('+list.length+')</h3>'+
        '<button class="gl-aab-x" aria-label="Schlie\u{00DF}en">\u{00D7}</button></div>'+body+'</div>';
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

function makeBadge(info, own){
    var b=document.createElement('span');
    b.className='gl-aab';
    b.title=(own?'Deine ':'')+info.count+' Abzeichen \u{2013} '+(info.title||'');
    b.innerHTML='<span class="gl-aab-ic">'+esc(info.icon||'\u{1F3C5}')+'</span>'+
                (info.count>1?'<span class="gl-aab-n">'+info.count+'</span>':'');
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

// Namensknoten einer Feed-Card finden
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
        if(uid>=900000) { card.setAttribute('data-glaab-done','1'); return; } // Fake-Member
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
    var me=myId();
    delete cache[me];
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

window.__glAchievementBadgeLoaded='2.0';
})();
