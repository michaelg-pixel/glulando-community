/**
 * glulando — Admin Home Mobile v2.0
 * Matches mockup: header w/ avatar+badges+hamburger, drawer sidebar,
 * swipe gesture, chips row, wave+input+send bottom bar
 */
(function(){
if(window.innerWidth > 768) return;

var CSS = [
/* Header */
'@media(max-width:768px){',
'#ah-bar{display:flex;align-items:center;gap:8px;padding:10px 12px}',
'#ah-title{display:none}#ah-status{display:none}',
'.ahm-av{width:30px;height:30px;border-radius:50%;border:2px solid #f97316;background:rgba(255,255,255,0.08);color:#fff;display:flex;align-items:center;justify-content:center;font-size:11px;flex-shrink:0}',
'.ahm-name{flex:1;font-size:12px;font-weight:500;color:#fff;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
'body:not(.dark) .ahm-name{color:#1e293b}',
'.ahm-badge{padding:3px 7px;border-radius:10px;font-size:9px;flex-shrink:0}',
'.ahm-cr{background:rgba(249,115,22,0.12);color:#f97316;border:1px solid rgba(249,115,22,0.25)}',
'.ahm-me{background:rgba(168,85,247,0.12);color:#a78bfa;border:1px solid rgba(168,85,247,0.25)}',
'body:not(.dark) .ahm-cr{background:rgba(30,64,175,0.08);color:#1E40AF;border-color:rgba(30,64,175,0.2)}',
'body:not(.dark) .ahm-me{background:rgba(99,102,241,0.08);color:#4f46e5;border-color:rgba(99,102,241,0.2)}',
'.ahm-hb{width:26px;height:26px;border-radius:7px;background:rgba(255,255,255,0.06);color:#888;display:flex;align-items:center;justify-content:center;font-size:14px;cursor:pointer;flex-shrink:0;transition:all .2s}',
'.ahm-hb.active{background:rgba(249,115,22,0.12);color:#f97316}',
'body:not(.dark) .ahm-hb{background:#f1f5f9;color:#64748b}',
'body:not(.dark) .ahm-hb.active{background:rgba(30,64,175,0.08);color:#1E40AF}',

/* Overlay + Drawer */
'.ahm-ov{position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.5);z-index:900;opacity:0;pointer-events:none;transition:opacity .3s}',
'.ahm-ov.show{opacity:1;pointer-events:all}',
'.ahm-dr{position:fixed;top:56px;left:0;width:260px;bottom:0;z-index:901;transform:translateX(-100%);transition:transform .3s cubic-bezier(.22,1,.36,1);display:flex;flex-direction:column;overflow-y:auto}',
'.dark .ahm-dr{background:#0d0f1a;border-right:1px solid rgba(255,255,255,0.08)}',
'body:not(.dark) .ahm-dr{background:#fff;border-right:1px solid #e2e8f0}',
'.ahm-dr.show{transform:translateX(0)}',

/* Drawer Stats */
'.ahm-stats{display:grid;grid-template-columns:1fr 1fr;gap:5px;padding:12px 10px}',
'.ahm-sc{border-radius:8px;padding:7px;text-align:center}',
'.dark .ahm-sc{background:rgba(255,255,255,0.04);border:1px solid rgba(255,255,255,0.07)}',
'body:not(.dark) .ahm-sc{background:#f8fafc;border:1px solid #e2e8f0}',
'.ahm-sl{font-size:8px;text-transform:uppercase;letter-spacing:.4px;color:#666}',
'.ahm-sv{font-size:15px;font-weight:700;line-height:1.2}',
'.dark .ahm-sv{color:#fff}body:not(.dark) .ahm-sv{color:#1e293b}',
'.ahm-sv.or{color:#f97316}',
'.ahm-ss{font-size:8px;color:#555}',
'.ahm-dvd{height:1px;margin:0 10px}',
'.dark .ahm-dvd{background:rgba(255,255,255,0.06)}body:not(.dark) .ahm-dvd{background:#e2e8f0}',

/* Drawer Nav */
'.ahm-nav{flex:1;padding:8px 0;overflow-y:auto}',
'.ahm-ni{display:flex;align-items:center;gap:8px;padding:8px 14px;font-size:12px;cursor:pointer;border-left:3px solid transparent;transition:all .15s}',
'.dark .ahm-ni{color:#ccc}body:not(.dark) .ahm-ni{color:#475569}',
'.ahm-ni:hover,.ahm-ni.act{border-left-color:#f97316}',
'.dark .ahm-ni:hover,.dark .ahm-ni.act{background:rgba(249,115,22,0.06);color:#fff}',
'body:not(.dark) .ahm-ni:hover,body:not(.dark) .ahm-ni.act{background:rgba(249,115,22,0.04);color:#1e293b}',
'.ahm-nd{width:6px;height:6px;border-radius:50%;flex-shrink:0}',
'.ahm-ab{font-size:8px;padding:1px 5px;border-radius:4px;margin-left:auto;background:rgba(34,197,94,0.15);color:#4ade80}',
'.ahm-empty{padding:20px 14px;text-align:center}',
'.ahm-empty-i{font-size:28px;opacity:.2;margin-bottom:8px}',
'.ahm-empty-t{font-size:11px;line-height:1.5}',
'.dark .ahm-empty-t{color:#555}body:not(.dark) .ahm-empty-t{color:#94a3b8}',
'.ahm-empty-h{margin-top:10px;padding:7px 10px;border-radius:7px;font-size:10px;line-height:1.4;background:rgba(249,115,22,0.06);border:1px solid rgba(249,115,22,0.15);color:#f97316}',

/* Chat */
'#ah-msgs{padding:12px 12px}',
'.ah-bub{max-width:90%;font-size:12px;padding:10px 13px}',
'.ah-dot{width:24px;height:24px}',
'.ah-msg{gap:8px;margin-bottom:10px}',
'.ah-actions{gap:5px}',
'.ah-act{padding:6px 12px;font-size:11px}',

/* Bottom */
'#ah-bottom{flex-wrap:wrap;padding:0 0 8px;gap:0}',
'#ah-chips{order:1;width:100%;max-width:100%;overflow-x:auto;gap:5px;padding:6px 10px;-webkit-overflow-scrolling:touch}',
'.ah-chip{padding:4px 10px;font-size:10px}',
'.ahm-irow{order:2;display:flex;align-items:center;gap:8px;padding:4px 10px;width:100%}',
'#ah-wave{width:38px;height:38px}',
'#ah-input{flex:1;min-width:0;padding:9px 14px;font-size:12px;border-radius:20px}',
'#ah-send{width:32px;height:32px;font-size:13px}',

/* Swipe Hint */
'.ahm-hint{position:fixed;bottom:120px;left:50%;transform:translateX(-50%);padding:3px 10px;border-radius:8px;font-size:9px;z-index:11;white-space:nowrap;background:rgba(249,115,22,0.1);border:1px solid rgba(249,115,22,0.2);color:#f97316;opacity:0;transition:opacity .3s;pointer-events:none}',
'.ahm-hint.show{opacity:1}',
'}',

/* Small phones */
'@media(max-width:400px){',
'.ah-bub{max-width:95%;font-size:11px}',
'.ah-actions{flex-direction:column}.ah-act{width:100%;text-align:center}',
'#ah-wave{width:34px;height:34px}',
'.ahm-dr{width:240px}',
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
    document.querySelector('.ahm-hb')?.classList.toggle('active',_drOpen);
}
function closeDr(){
    _drOpen=false;
    document.querySelector('.ahm-dr')?.classList.remove('show');
    document.querySelector('.ahm-ov')?.classList.remove('show');
    document.querySelector('.ahm-hb')?.classList.remove('active');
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
        '<div class="ahm-badge ahm-me">'+H.esc(String(me))+'</div>'+
        '<div class="ahm-hb" onclick="void(0)">&#9776;</div>';
    bar.querySelector('.ahm-hb').addEventListener('click',togDr);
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
    var sx=0;
    phone.addEventListener('touchstart',function(e){sx=e.touches[0].clientX},{passive:true});
    phone.addEventListener('touchend',function(e){
        var dx=e.changedTouches[0].clientX-sx;
        if(dx>60&&!_drOpen) togDr();
        if(dx<-60&&_drOpen) closeDr();
    },{passive:true});
}

function showHint(msg){
    var h=document.querySelector('.ahm-hint');
    if(!h){h=document.createElement('div');h.className='ahm-hint';document.body.appendChild(h)}
    h.textContent=msg;h.classList.add('show');
    setTimeout(function(){h.classList.remove('show')},2500);
}

function init(){
    if(location.pathname!=='/admin/home') return;
    inject();
    setTimeout(function(){
        buildHeader();buildDrawer();wrapBottomInputs();addSwipe();
        showHint('Swipe von links oder tippe \u2630 f\u00fcr Shortcuts');
    },200);
}

// Watch for route changes
var _lastP='';
setInterval(function(){
    var p=location.pathname;
    if(p===_lastP) return;
    _lastP=p;
    if(p==='/admin/home') init();
    else{closeDr();document.querySelector('.ahm-dr')?.remove();document.querySelector('.ahm-ov')?.remove();document.querySelector('.ahm-hint')?.remove()}
},300);
init();

})();
