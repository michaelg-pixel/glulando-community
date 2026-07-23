/**
 * member-avatar-achievement-badge.js v2.6 (23.07.2026)
 *
 * v2.6: PUNKTE-ANZEIGE. Jedes Abzeichen zeigt jetzt seinen Punktwert
 *      (+25 / +50 / +100). Backend liefert 'points' je Achievement und
 *      'points_max' als Summe (siehe MemberEngagementController v1.3).
 *      Freigeschaltete Badges zeigen die Punkte in Gold, offene in Grau
 *      mit dem Hinweis, was es zu holen gibt. Subline zeigt zusaetzlich
 *      die bereits verdienten Punkte / Maximum.
 *      Fallback: fehlt 'points' (alter Backend-Stand), wird der Chip
 *      einfach weggelassen — kein Layout-Bruch.
 * v2.5: ROLLEN-FILTER entfernt. isMember() liess nur member/free durch,
 *      dadurch sahen Admins/SuperAdmins gar keine Abzeichen — auch nicht
 *      die eigenen. Jetzt isLoggedIn(): Abzeichen sind rollenunabhaengig.
 * v2.4: KI-Filter aus v2.3 wieder ENTFERNT. Er blendete auch die
 *      eigenen Autoposts aus (is_ai_generated=1), obwohl diese vom
 *      Admin selbst stammen -> Badge verschwand unter dem eigenen
 *      Namen. Echte KI-Personas werden ohnehin ueber fake_member_id
 *      als uid >= 900000 ausgeliefert und weiterhin uebersprungen.
 *      Das Badge gehoert an den AUTOR, nicht an die Entstehungsart.
 * v2.3: 2 Aenderungen.
 *   1) Badge sitzt wieder RECHTS NEBEN dem Namen in derselben Zeile.
 *      v2.2 hatte es als Geschwister neben .wfc-name gehaengt, um den
 *      Klick-Konflikt zu loesen — dadurch rutschte es UNTER den Namen,
 *      weil .wfc-head seine Kinder vertikal stapelt. Jetzt wieder IN
 *      .wfc-name; der Klick wird stattdessen ueber einen
 *      document-Capture-Guard abgefangen (siehe 2).
 *   2) Klick oeffnet zuverlaessig das Sheet: document-Capture-Listener,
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
var pointsMax = 0;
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
        '.gl-aab-sub b{color:#b8860b;font-weight:800}',
        '.gl-aab-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(96px,1fr));gap:10px}',
        '.gl-aab-it{background:#fffdf5;border:1px solid #ffe8a3;border-radius:12px;',
        'padding:12px 8px 10px;text-align:center}',
        '.gl-aab-it.locked{background:#f8f9fa;border-color:#e9ecef;opacity:.6}',
        '.gl-aab-it .e{font-size:26px;line-height:1;display:block;margin-bottom:6px}',
        '.gl-aab-it.locked .e{filter:grayscale(1)}',
        '.gl-aab-it .t{font-size:11px;font-weight:700;color:#343a40;line-height:1.25}',
        '.gl-aab-it .d{font-size:9.5px;color:#868e96;margin-top:3px}',
        // v2.6: Punkte-Chip
        '.gl-aab-pt{display:inline-block;margin-top:6px;padding:2px 8px;',
        'border-radius:8px;font-size:10px;font-weight:900;line-height:1.5;',
        'background:linear-gradient(135deg,#FFD700,#FFA500);color:#5a3a00}',
        '.gl-aab-it.locked .gl-aab-pt{background:#e9ecef;color:#868e96}',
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

// v2.5: Rollen-Filter entfernt. Vorher nur member/free -> Admins und
// SuperAdmins sahen ueberhaupt keine Abzeichen (auch nicht die eigenen),
// weil tick() sofort abbrach. Abzeichen sind rollenunabhaengig; das
// Batch-Backend ist ohnehin auf die eigene webapp_id gescoped.
function isLoggedIn(){
    return typeof State!=='undefined' && !!State.user;
}

function openSheet(){
    if(document.querySelector('.gl-aab-ov')) return;
    var list = Array.isArray(allDefs)?allDefs:[];
    var got  = list.filter(function(a){ return a.unlocked; });

    // v2.6: bereits verdiente Punkte aus den freigeschalteten Badges
    var ptsGot = got.reduce(function(sum,a){ return sum + (parseInt(a.points,10)||0); },0);
    var ptsMax = pointsMax || list.reduce(function(sum,a){ return sum + (parseInt(a.points,10)||0); },0);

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
    if(ptsMax>0){
        var b=document.createElement('b');
        b.textContent=ptsGot+' / '+ptsMax+' Punkte';
        sub.appendChild(document.createTextNode('  \u{00B7}  '));
        sub.appendChild(b);
    }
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

            // v2.6: Punktwert. Fehlt das Feld (altes Backend), Chip weglassen.
            var p=parseInt(a.points,10)||0;
            if(p>0){
                var pt=document.createElement('span');
                pt.className='gl-aab-pt';
                pt.textContent='+'+p+' P';
                pt.title=a.unlocked ? p+' Punkte erhalten' : p+' Punkte zu holen';
                it.appendChild(pt);
            }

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
        pointsMax=(r&&parseInt(r.points_max,10))||0;
    }).catch(function(){ allDefs=[]; pointsMax=0; });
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
    if(!isLoggedIn()) return;
    scanFeed();
    applySelf();
}

function refresh(){
    delete cache[myId()];
    allDefs=null;
    pointsMax=0;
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

window.__glAchievementBadgeLoaded='2.6';
})();
