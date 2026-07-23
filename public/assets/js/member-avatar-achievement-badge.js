/**
 * member-avatar-achievement-badge.js v1.0 (23.07.2026)
 *
 * Problem: Freigeschaltete Abzeichen (member_achievements) waren nirgends
 * sichtbar. Am Avatar erschien nur der Punktestand
 * (member-avatar-points-badge.js).
 *
 * Loesung: Neuestes Achievement-Icon als Badge OBEN-LINKS am eigenen Avatar.
 * Punkte-Badge bleibt unten-rechts -> kein Konflikt.
 * Tap oeffnet Sheet mit allen Abzeichen.
 *
 * Endpoint (existiert bereits): GET /gamification/achievements
 * Fail-silent, mobil-optimiert, keine Aenderung an Hauptdateien.
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

var achievements = null;   // Array | null (noch nicht geladen) | false (Fehler/leer)
var loadPromise = null;    // laufender Request (verhindert Doppel-Fetch + Rekursion)

function injectCSS(){
    if(document.getElementById('gl-aab-css')) return;
    var s=document.createElement('style'); s.id='gl-aab-css';
    s.textContent=[
        '.gl-aab-host{position:relative}',
        '.gl-aab{position:absolute;top:-4px;left:-4px;z-index:5;',
        'min-width:18px;height:18px;padding:0 3px;border-radius:9px;',
        'display:inline-flex;align-items:center;justify-content:center;gap:1px;',
        'font-size:10px;font-weight:800;line-height:1;',
        'background:linear-gradient(135deg,#6C5CE7,#A29BFE);color:#fff;',
        'border:1.5px solid #fff;box-shadow:0 1px 3px rgba(0,0,0,.25);',
        'white-space:nowrap;cursor:pointer}',
        '.gl-aab-ic{font-size:11px;line-height:1}',
        '.gl-aab-n{font-size:8.5px;opacity:.95}',
        '.gl-aab-lg{top:0;left:0;min-width:24px;height:24px;border-radius:12px}',
        '.gl-aab-lg .gl-aab-ic{font-size:14px}',
        '@media(max-width:480px){.gl-aab{min-width:17px;height:17px}}',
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

function esc(s){
    return String(s==null?'':s).replace(/[&<>"']/g,function(c){
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}

function load(){
    if(achievements!==null) return Promise.resolve();
    if(loadPromise) return loadPromise;
    loadPromise = API.get('/gamification/achievements').then(function(r){
        var list=(r&&r.achievements)||[];
        achievements = (list && list.length) ? list : false;
    }).catch(function(){
        achievements=false;
    }).then(function(){
        loadPromise=null;
    });
    return loadPromise;
}

function openSheet(){
    if(document.querySelector('.gl-aab-ov')) return;
    var list = Array.isArray(achievements)?achievements:[];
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

function placeBadge(host, large){
    if(!host || !Array.isArray(achievements) || !achievements.length) return;
    if(host.querySelector(':scope > .gl-aab')) return;
    host.classList.add('gl-aab-host');

    var newest = achievements[0];           // API liefert DESC sortiert
    var extra  = achievements.length - 1;

    var b=document.createElement('span');
    b.className='gl-aab'+(large?' gl-aab-lg':'');
    b.title=achievements.length+' Abzeichen \u{2013} '+(newest.title||'');
    b.innerHTML='<span class="gl-aab-ic">'+esc(newest.icon||'\u{1F3C5}')+'</span>'+
                (extra>0?'<span class="gl-aab-n">+'+extra+'</span>':'');
    b.addEventListener('click',function(e){
        e.preventDefault(); e.stopPropagation(); openSheet();
    });
    host.appendChild(b);
}

function selfHosts(){
    var sels=[
        '.wa-rail-avatar','.wa-me-avatar','#m-profile-avatar',
        '.member-profile-avatar','.mp-avatar','.profile-avatar-lg',
        '[data-self-avatar]'
    ];
    var out=[];
    sels.forEach(function(s){
        document.querySelectorAll(s).forEach(function(el){ out.push(el); });
    });
    return out;
}

function apply(){
    var hosts=selfHosts();
    if(!hosts.length) return;
    var need=hosts.filter(function(h){ return !h.querySelector(':scope > .gl-aab'); });
    if(!need.length) return;

    if(achievements===null){ load().then(apply); return; }
    if(achievements===false) return;

    need.forEach(function(h){
        var large = h.classList.contains('mp-avatar') ||
                    h.classList.contains('profile-avatar-lg') ||
                    h.classList.contains('member-profile-avatar');
        placeBadge(h, large);
    });
}

function isMember(){
    return typeof State!=='undefined' && State.user &&
        (State.user.role==='member' || State.user.role==='free');
}

function tick(){
    if(!isMember()) return;
    apply();
}

function refresh(){
    loadPromise=null;   // laufenden Request verwerfen, sonst ueberschreibt er das Reset
    achievements=null;
    selfHosts().forEach(function(h){
        var old=h.querySelector(':scope > .gl-aab');
        if(old) old.remove();
    });
    setTimeout(apply, 800);
}

function boot(){
    injectCSS();
    tick();
    setInterval(tick, 1800);
    // Nach Punkte-Aenderung koennen neue Achievements dazukommen
    window.addEventListener('gulu:points-changed', refresh);
}

var bi=setInterval(function(){
    if(typeof State!=='undefined' && State.user){
        clearInterval(bi);
        boot();
    }
},400);
setTimeout(function(){ clearInterval(bi); }, 30000);

window.__glAchievementBadgeLoaded='1.0';
})();
