/**
 * glulando — Admin Home Mobile v2.8
 * v2.8: PERFORMANCE — setInterval(cleanBarElements,600ms) ersetzt durch
 *       gezielten MutationObserver auf #ah-bar. Pathname-Polling durch
 *       popstate + Router-Hook ersetzt. console.log entfernt.
 *       Spart auf Mobile dauerhaft CPU + Battery.
 * v2.7: Aggressiver Hamburger-Cleanup
 * v2.5: Chat-Schrift groesser
 */
(function(){
if(window.innerWidth > 768) return;

var CSS = [
'@media(max-width:768px){',

/* Header */
'#ah-bar{display:flex;align-items:center;gap:10px;padding:12px 14px}',
'#ah-title{display:none}#ah-status{display:none}',
'.ahm-av{width:36px;height:36px;border-radius:50%;border:2px solid #f97316;background:rgba(255,255,255,0.08);color:#fff;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:600;flex-shrink:0}',
'.ahm-name{flex:1;font-size:16px;font-weight:600;color:#fff;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
'body:not(.dark) .ahm-name{color:#1e293b}',
'.ahm-badge{padding:4px 8px;border-radius:10px;font-size:12px;font-weight:600;flex-shrink:0}',
'.ahm-cr{background:rgba(249,115,22,0.12);color:#f97316;border:1px solid rgba(249,115,22,0.25)}',
'.ahm-me{background:rgba(168,85,247,0.12);color:#a78bfa;border:1px solid rgba(168,85,247,0.25)}',
'body:not(.dark) .ahm-cr{background:rgba(30,64,175,0.08);color:#1E40AF;border-color:rgba(30,64,175,0.2)}',
'body:not(.dark) .ahm-me{background:rgba(99,102,241,0.08);color:#4f46e5;border-color:rgba(99,102,241,0.2)}',
'.ahm-hb{display:none!important}',
'#ah-bar #ba-quick-toggle{display:none!important}',
'#ah-bar .ba-topbar-btn{display:none!important}',
'#ah-bar .menu-toggle{display:none!important}',
'#ah-bar #menu-toggle{display:none!important}',

/* Overlay + Drawer */
'.ahm-ov{position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.5);z-index:900;opacity:0;pointer-events:none;transition:opacity .3s}',
'.ahm-ov.show{opacity:1;pointer-events:all}',
'.ahm-dr{position:fixed;top:56px;left:0;width:270px;bottom:0;z-index:901;transform:translateX(-100%);transition:transform .3s cubic-bezier(.22,1,.36,1);display:flex;flex-direction:column;overflow-y:auto}',
'.dark .ahm-dr{background:#0d0f1a;border-right:1px solid rgba(255,255,255,0.08)}',
'body:not(.dark) .ahm-dr{background:#fff;border-right:1px solid #e2e8f0}',
'.ahm-dr.show{transform:translateX(0)}',

/* Drawer Stats */
'.ahm-stats{display:grid;grid-template-columns:1fr 1fr;gap:6px;padding:14px 12px}',
'.ahm-sc{border-radius:10px;padding:10px 8px;text-align:center}',
'.dark .ahm-sc{background:rgba(255,255,255,0.04);border:1px solid rgba(255,255,255,0.07)}',
'body:not(.dark) .ahm-sc{background:#f8fafc;border:1px solid #e2e8f0}',
'.ahm-sl{font-size:11px;text-transform:uppercase;letter-spacing:.5px;color:#666;margin-bottom:2px}',
'.ahm-sv{font-size:20px;font-weight:700;line-height:1.2}',
'.dark .ahm-sv{color:#fff}body:not(.dark) .ahm-sv{color:#1e293b}',
'.ahm-sv.or{color:#f97316}',
'.ahm-ss{font-size:11px;color:#555;margin-top:1px}',
'.ahm-dvd{height:1px;margin:0 12px}',
'.dark .ahm-dvd{background:rgba(255,255,255,0.06)}body:not(.dark) .ahm-dvd{background:#e2e8f0}',

/* Drawer Nav */
'.ahm-nav{flex:1;padding:8px 0;overflow-y:auto}',
'.ahm-ni{display:flex;align-items:center;gap:10px;padding:10px 16px;font-size:15px;cursor:pointer;border-left:3px solid transparent;transition:all .15s;min-height:44px}',
'.dark .ahm-ni{color:#ccc}body:not(.dark) .ahm-ni{color:#475569}',
'.ahm-ni:hover,.ahm-ni.act{border-left-color:#f97316}',
'.dark .ahm-ni:hover,.dark .ahm-ni.act{background:rgba(249,115,22,0.06);color:#fff}',
'body:not(.dark) .ahm-ni:hover,body:not(.dark) .ahm-ni.act{background:rgba(249,115,22,0.04);color:#1e293b}',
'.ahm-nd{width:7px;height:7px;border-radius:50%;flex-shrink:0}',
'.ahm-ab{font-size:11px;padding:2px 6px;border-radius:4px;margin-left:auto;background:rgba(34,197,94,0.15);color:#4ade80}',
'.ahm-empty{padding:24px 16px;text-align:center}',
'.ahm-empty-i{font-size:32px;opacity:.2;margin-bottom:10px}',
'.ahm-empty-t{font-size:15px;line-height:1.6}',
'.dark .ahm-empty-t{color:#555}body:not(.dark) .ahm-empty-t{color:#94a3b8}',
'.ahm-empty-h{margin-top:12px;padding:8px 12px;border-radius:8px;font-size:14px;line-height:1.5;background:rgba(249,115,22,0.06);border:1px solid rgba(249,115,22,0.15);color:#f97316}',

/* Chat */
'#ah-msgs{padding:14px 14px}',
'.ah-bub{max-width:88%;font-size:17px;line-height:1.6;padding:14px 18px;border-radius:16px}',
'.ah-dot{width:34px;height:34px;font-size:18px}',
'.ah-msg{gap:10px;margin-bottom:14px}',
'.ah-actions{gap:8px}',
'.ah-act{padding:11px 18px;font-size:16px;border-radius:10px;min-height:44px;display:flex;align-items:center;justify-content:center}',

/* Bottom */
'#ah-bottom{flex-wrap:wrap;padding:0 0 8px;gap:0}',
'#ah-chips{order:1;width:100%;max-width:100%;overflow-x:auto;gap:6px;padding:8px 12px;-webkit-overflow-scrolling:touch}',
'.ah-chip{padding:8px 14px;font-size:14px;border-radius:18px;min-height:38px;display:flex;align-items:center}',
'.ahm-irow{order:2;display:flex;align-items:center;gap:10px;padding:6px 12px;width:100%}',
'#ah-wave{width:42px;height:42px}',
'#ah-input{flex:1;min-width:0;padding:12px 16px;font-size:16px;border-radius:22px}',
'#ah-send{width:40px;height:40px;font-size:17px;border-radius:50%}',

/* Swipe Hint */
'.ahm-hint{position:fixed;bottom:130px;left:50%;transform:translateX(-50%);padding:4px 12px;border-radius:8px;font-size:12px;z-index:11;white-space:nowrap;background:rgba(249,115,22,0.1);border:1px solid rgba(249,115,22,0.2);color:#f97316;opacity:0;transition:opacity .3s;pointer-events:none}',
'.ahm-hint.show{opacity:1}',
'}',

/* Small phones */
'@media(max-width:400px){',
'.ah-bub{max-width:92%;font-size:15px;padding:12px 14px}',
'.ah-act{font-size:14px;padding:10px 14px}',
'.ah-actions{flex-direction:column}.ah-act{width:100%;text-align:center}',
'#ah-wave{width:38px;height:38px}',
'#ah-input{font-size:16px}',
'.ahm-dr{width:250px}',
'.ah-chip{font-size:13px;padding:6px 12px}',
'}'
].join('\n');

function inject(){
    if(document.getElementById('ahm-css')) return;
    var s=document.createElement('style');s.id='ahm-css';s.textContent=CSS;document.head.appendChild(s);
}

var _drOpen=false;
function togDr(){
    _drOpen=!_drOpen;
    document.querySelector('.ahm-dr')?.classList.toggle('show',_drOpen);
    document.querySelector('.ahm-ov')?.classList.toggle('show',_drOpen);
}
function closeDr(){
    _drOpen=false;
    document.querySelector('.ahm-dr')?.classList.remove('show');
    document.querySelector('.ahm-ov')?.classList.remove('show');
}

/* Whitelist erlaubter Elemente in #ah-bar */
var ALLOWED_SELECTORS = [
    '.ahm-av', '.ahm-name', '.ahm-badge',
    '#ah-analyse-toggle', '.ah-at-btn',
    '#ahh-del-btn',
    '.ask-cdot',
    '#ah-title', '#ah-status'
];

function cleanBarElements(){
    var bar = document.getElementById('ah-bar');
    if(!bar) return;
    var children = Array.from(bar.children);
    children.forEach(function(child){
        var dominated = ALLOWED_SELECTORS.some(function(sel){
            return child.matches && child.matches(sel);
        });
        if(!dominated){
            child.remove();
        }
    });
}

function buildHeader(){
    var bar=document.getElementById('ah-bar');
    if(!bar||bar.dataset.mPatched) return;
    bar.dataset.mPatched='1';
    var u=State.user||{};
    var init=(u.first_name||'?')[0].toUpperCase();
    var name='Hallo, '+(u.first_name||u.name||'')+'!';
    var cr=u.credits||State.webapp?.credits||'0';
    if(cr>=1000) cr=Math.round(cr/100)/10+'K';
    var me=State.webapp?.member_count||'0';

    bar.innerHTML='<div class="ahm-av">'+H.esc(init)+'</div>'+
        '<div class="ahm-name">'+H.esc(name)+'</div>'+
        '<div class="ahm-badge ahm-cr">'+H.esc(String(cr))+'</div>'+
        '<div class="ahm-badge ahm-me">'+H.esc(String(me))+'</div>';
}

function buildDrawer(){
    if(document.querySelector('.ahm-dr')) return;
    var u=State.user||{};var w=State.webapp||{};
    var cr=u.credits||w.credits||'0';
    if(cr>=1000) cr=Math.round(cr/100)/10+'K';

    var ov=document.createElement('div');ov.className='ahm-ov';ov.addEventListener('click',closeDr);
    document.body.appendChild(ov);

    var dr=document.createElement('div');dr.className='ahm-dr';
    dr.innerHTML='<div class="ahm-stats">'+
        '<div class="ahm-sc"><div class="ahm-sl">Credits</div><div class="ahm-sv or">'+H.esc(String(cr))+'</div><div class="ahm-ss">verbr.</div></div>'+
        '<div class="ahm-sc"><div class="ahm-sl">Members</div><div class="ahm-sv">'+H.esc(String(w.member_count||0))+'</div><div class="ahm-ss">+0 heute</div></div>'+
        '<div class="ahm-sc"><div class="ahm-sl">Support</div><div class="ahm-sv">0</div><div class="ahm-ss">offen</div></div>'+
        '<div class="ahm-sc"><div class="ahm-sl">Umsatz</div><div class="ahm-sv">0</div><div class="ahm-ss">EUR/Mo</div></div>'+
        '</div><div class="ahm-dvd"></div><div class="ahm-nav">'+
        '<div class="ahm-empty"><div class="ahm-empty-i">&#9776;</div>'+
        '<div class="ahm-empty-t">Noch keine Shortcuts.<br>Nutze den Chat &mdash; besuchte Seiten erscheinen hier automatisch.</div>'+
        '<div class="ahm-empty-h">Sag z.B. &bdquo;Zeig mir meine Kurse&ldquo;</div></div></div>';
    document.body.appendChild(dr);
}

function wrapBottomInputs(){
    var bottom=document.getElementById('ah-bottom');
    if(!bottom||bottom.dataset.mPatched) return;
    bottom.dataset.mPatched='1';
    var wave=document.getElementById('ah-wave');
    var inp=document.getElementById('ah-input');
    var send=document.getElementById('ah-send');
    if(!wave||!inp||!send) return;
    var row=document.createElement('div');row.className='ahm-irow';
    row.appendChild(wave);row.appendChild(inp);row.appendChild(send);
    bottom.appendChild(row);
}

function addSwipe(){
    var phone=document.getElementById('ah-wrap');
    if(!phone||phone.dataset.swipe) return;
    phone.dataset.swipe='1';
    var sx=0,sy=0;
    phone.addEventListener('touchstart',function(e){
        sx=e.touches[0].clientX;
        sy=e.touches[0].clientY;
    },{passive:true});
    phone.addEventListener('touchend',function(e){
        var dx=e.changedTouches[0].clientX-sx;
        var dy=e.changedTouches[0].clientY-sy;
        if(Math.abs(dy)>Math.abs(dx)) return;
        if(dx>80&&!_drOpen) togDr();
        if(dx<-80&&_drOpen) closeDr();
    },{passive:true});
}

/* v2.8: Gezielter Observer auf #ah-bar — nur aktiv wenn auf /admin/home */
var _barObs = null;
function attachBarObserver(){
    if(_barObs) return;
    var bar = document.getElementById('ah-bar');
    if(!bar) return;
    _barObs = new MutationObserver(function(){
        if(location.pathname !== '/admin/home') return;
        cleanBarElements();
    });
    _barObs.observe(bar, {childList:true});
}
function detachBarObserver(){
    if(_barObs){ _barObs.disconnect(); _barObs = null; }
}

function init(){
    if(location.pathname!=='/admin/home') return;
    inject();
    setTimeout(function(){
        buildHeader();buildDrawer();wrapBottomInputs();addSwipe();
        cleanBarElements();
        attachBarObserver();
    },200);
}

function teardown(){
    detachBarObserver();
    closeDr();
    document.querySelector('.ahm-dr')?.remove();
    document.querySelector('.ahm-ov')?.remove();
    document.querySelector('.ahm-hint')?.remove();
}

/* v2.8: popstate + Router-Hook statt setInterval-Polling */
function onRoute(){
    if(location.pathname==='/admin/home') init();
    else teardown();
}
window.addEventListener('popstate', onRoute);
if(typeof Router !== 'undefined' && Router.navigate){
    var _origNav = Router.navigate.bind(Router);
    Router.navigate = function(p, r){
        var res = _origNav(p, r);
        if(res && typeof res.then === 'function') res.then(onRoute);
        else setTimeout(onRoute, 50);
        return res;
    };
}

init();

})();
