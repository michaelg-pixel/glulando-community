/**
 * glulando — Admin Home Light Mode v1.2
 * v1.2: BATTERY-FIX — Wave-Animation stoppt jetzt wenn /admin/home verlassen
 *       wird. Vorher lief requestAnimationFrame ohne Abbruch-Bedingung
 *       permanent weiter (Battery-Drain auf Mobile).
 *       setInterval(300ms) durch popstate + Router-Hook ersetzt.
 * v1.1: + Global Sidebar Text Fix
 * v1.0: Optimiert /admin/home fuer den White/Light Mode
 */
(function(){
var s = document.createElement('style');
s.id = 'ah-light-css';
s.textContent = [

/* ══════ GLOBAL: Sidebar immer hell-auf-dunkel ══════ */
'body:not(.dark) .sidebar{background:#0f172a!important}',
'body:not(.dark) .sidebar-nav a{color:rgba(255,255,255,0.75)!important}',
'body:not(.dark) .sidebar-nav a:hover{color:#fff!important;background:rgba(255,255,255,0.08)!important}',
'body:not(.dark) .sidebar-nav a.active{color:#fff!important;background:rgba(255,255,255,0.12)!important}',
'body:not(.dark) .sidebar-nav a .icon{color:rgba(255,255,255,0.5)!important}',
'body:not(.dark) .sidebar-nav a.active .icon{color:rgba(255,255,255,0.9)!important}',
'body:not(.dark) .sidebar-section{color:rgba(255,255,255,0.4)!important}',
'body:not(.dark) .sidebar-section span{color:rgba(255,255,255,0.4)!important}',
'body:not(.dark) .sidebar-logo{color:#fff!important}',
'body:not(.dark) .sidebar-logo span{color:#f97316!important}',
'body:not(.dark) .sidebar-footer{color:rgba(255,255,255,0.6)!important;border-top-color:rgba(255,255,255,0.08)!important}',
'body:not(.dark) .sidebar-footer .font-semibold,.dark .sidebar-footer .font-semibold{color:#fff!important}',
'body:not(.dark) .sidebar-footer .text-sm{color:rgba(255,255,255,0.5)!important}',
'body:not(.dark) .sidebar-close{color:rgba(255,255,255,0.6)!important}',
'body:not(.dark) #gl-branding-footer a,.dark #gl-branding-footer a{color:rgba(255,255,255,0.55)!important}',
'body:not(.dark) #gl-branding-social a,.dark #gl-branding-social a{color:rgba(255,255,255,0.45)!important}',
'body:not(.dark) .sidebar-pin-item{color:rgba(255,255,255,0.75)!important}',
'body:not(.dark) .sidebar-pin-item.active{color:#fff!important}',
'body:not(.dark) .sidebar-pin-item .sidebar-pin-badge{color:rgba(255,255,255,0.4)!important}',

/* ══════ LIGHT MODE — /admin/home ══════ */
'body:not(.dark) #ah-wrap{background:linear-gradient(180deg,#f8fafc 0%,#eef2ff 100%)}',
'body:not(.dark) #ah-bar{background:#fff;border-bottom:1px solid #e2e8f0;box-shadow:0 1px 3px rgba(0,0,0,0.04)}',
'body:not(.dark) #ah-title{color:#1e293b;font-weight:700}',
'body:not(.dark) #ah-status{background:rgba(22,163,74,0.08);color:#16a34a;border:1px solid rgba(22,163,74,0.15);font-weight:600}',
'body:not(.dark) .ah-msg-ai .ah-bub{background:#fff;border:1px solid #e2e8f0;color:#334155;box-shadow:0 1px 4px rgba(0,0,0,0.06)}',
'body:not(.dark) .ah-dot{background:radial-gradient(circle at 35% 35%,#c7d2fe,#6366f1)!important;box-shadow:0 2px 8px rgba(99,102,241,0.3)}',
'body:not(.dark) .ah-msg-u .ah-bub{background:linear-gradient(135deg,#1E40AF,#4f46e5);color:#fff;box-shadow:0 2px 10px rgba(30,64,175,0.25)}',
'body:not(.dark) .ah-act-p{background:linear-gradient(135deg,#1E40AF,#3730a3)!important;color:#fff!important;box-shadow:0 2px 8px rgba(30,64,175,0.25)}',
'body:not(.dark) .ah-act-p:hover{box-shadow:0 4px 14px rgba(30,64,175,0.35);transform:scale(1.03)}',
'body:not(.dark) .ah-act:not(.ah-act-p){background:#f1f5f9!important;color:#475569!important;border:1px solid #e2e8f0!important}',
'body:not(.dark) .ah-act:not(.ah-act-p):hover{background:#e2e8f0!important;border-color:#cbd5e1!important;color:#1e293b!important}',
'body:not(.dark) .ah-chip{background:#fff!important;border:1px solid #e2e8f0!important;color:#475569!important;box-shadow:0 1px 2px rgba(0,0,0,0.04)}',
'body:not(.dark) .ah-chip:hover{background:#eef2ff!important;border-color:#818cf8!important;color:#4338ca!important}',
'body:not(.dark) #ah-bottom{background:#fff;border-top:1px solid #e2e8f0;box-shadow:0 -1px 6px rgba(0,0,0,0.04)}',
'body:not(.dark) #ah-input{background:#f8fafc!important;border:1.5px solid #e2e8f0!important;color:#1e293b!important}',
'body:not(.dark) #ah-input:focus{border-color:#818cf8!important;box-shadow:0 0 0 3px rgba(99,102,241,0.1)!important}',
'body:not(.dark) #ah-input::placeholder{color:#94a3b8!important}',
'body:not(.dark) #ah-send{background:linear-gradient(135deg,#1E40AF,#4f46e5)!important;color:#fff;box-shadow:0 2px 8px rgba(30,64,175,0.3)}',
'body:not(.dark) #ah-send:hover{box-shadow:0 4px 14px rgba(30,64,175,0.4);transform:scale(1.06)}',
'body:not(.dark) #ah-wave{box-shadow:0 2px 10px rgba(99,102,241,0.15);border-radius:50%}',
'body:not(.dark) .ah-typing span{background:#818cf8!important}',
'body:not(.dark) .ah-ch[data-a="ki"]{background:linear-gradient(135deg,#1E40AF,#4f46e5)!important;color:#fff!important}',
'body:not(.dark) .ah-ch[data-a="manual"]{background:#f1f5f9!important;color:#4338ca!important;border:1px solid #c7d2fe!important}',
'body:not(.dark) #ah-msgs::-webkit-scrollbar{width:4px}',
'body:not(.dark) #ah-msgs::-webkit-scrollbar-thumb{background:#cbd5e1;border-radius:4px}',

'@media(max-width:768px){',
'  body:not(.dark) .ahm-irow{background:transparent}',
'  body:not(.dark) #ah-bottom{box-shadow:0 -2px 8px rgba(0,0,0,0.05)}',
'  body:not(.dark) .ahm-av{border-color:#1E40AF;background:#eef2ff;color:#1E40AF}',
'}'

].join('\n');

if(document.getElementById('ah-light-css')) document.getElementById('ah-light-css').remove();
document.head.appendChild(s);

/* v1.2: Wave-Canvas mit Stop-Mechanismus */
var _waveRAF = null;

function stopWave(){
    if(_waveRAF){ cancelAnimationFrame(_waveRAF); _waveRAF = null; }
}

function patchWave(){
    if(location.pathname !== '/admin/home') { stopWave(); return; }
    var cv = document.getElementById('ah-wave');
    if(!cv) return;
    if(document.body.classList.contains('dark')) return;
    if(cv._lightPatched && _waveRAF) return; /* schon laeuft */
    cv._lightPatched = true;
    var ctx = cv.getContext('2d');
    var t = 0;
    function draw(){
        /* Stop-Bedingung: Canvas weg oder Route gewechselt */
        if(!cv.isConnected || location.pathname !== '/admin/home'){
            _waveRAF = null; return;
        }
        ctx.clearRect(0,0,80,80);ctx.save();
        ctx.beginPath();ctx.arc(40,40,38,0,Math.PI*2);ctx.clip();
        var g=ctx.createRadialGradient(30,30,5,40,40,40);
        g.addColorStop(0,'#e0e7ff');g.addColorStop(0.5,'#a5b4fc');g.addColorStop(1,'#4f46e5');
        ctx.fillStyle=g;ctx.fillRect(0,0,80,80);
        for(var i=0;i<3;i++){ctx.beginPath();ctx.strokeStyle='rgba(255,255,255,'+(0.15+i*0.06)+')';ctx.lineWidth=1.5;
        for(var x=0;x<80;x++){var y=40+Math.sin(x*0.08+t+i*1.2)*5+Math.cos(x*0.05+t*0.7+i)*2.5;ctx.lineTo(x,y)}ctx.stroke()}
        ctx.restore();
        var a=0.25+Math.sin(t)*0.1;
        ctx.beginPath();ctx.arc(40,40,39+Math.sin(t*0.8),0,Math.PI*2);
        ctx.strokeStyle='rgba(99,102,241,'+a+')';ctx.lineWidth=1.5;ctx.stroke();
        t+=0.03;
        _waveRAF = requestAnimationFrame(draw);
    }
    _waveRAF = requestAnimationFrame(draw);
}

/* v1.2: popstate + Router-Hook statt setInterval */
function onRoute(){
    if(location.pathname === '/admin/home' && !document.body.classList.contains('dark')){
        setTimeout(patchWave, 400);
    } else {
        stopWave();
    }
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
setTimeout(patchWave, 500);

})();
