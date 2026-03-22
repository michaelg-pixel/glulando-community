/**
 * glulando — Admin Home Branding Sync v1.0
 * Wendet Branding-Farben (primary, accent) dynamisch auf /admin/home an.
 * Ersetzt hardcodierte #f97316, #7c3aed, #1E40AF mit echten Branding-Farben.
 */
(function(){
var _styleEl = null;
var _cache = null;
var _lastPath = '';

async function loadBranding(){
    if(_cache) return _cache;
    try {
        var res = await API.get('/admin/branding');
        if(res?.branding){
            _cache = {
                primary: res.branding.primary_color || '#1E40AF',
                secondary: res.branding.secondary_color || '#6B7280',
                accent: res.branding.accent_color || '#F59E0B'
            };
        }
    } catch(_){}
    return _cache;
}

function hexToRgb(hex){
    var r=parseInt(hex.slice(1,3),16), g=parseInt(hex.slice(3,5),16), b=parseInt(hex.slice(5,7),16);
    return {r:r,g:g,b:b};
}
function lighten(hex,pct){
    var c=hexToRgb(hex);
    return '#'+[c.r+(255-c.r)*pct/100, c.g+(255-c.g)*pct/100, c.b+(255-c.b)*pct/100]
        .map(function(x){return Math.max(0,Math.min(255,Math.round(x))).toString(16).padStart(2,'0')}).join('');
}
function darken(hex,pct){
    var c=hexToRgb(hex);
    return '#'+[c.r*(1-pct/100), c.g*(1-pct/100), c.b*(1-pct/100)]
        .map(function(x){return Math.max(0,Math.min(255,Math.round(x))).toString(16).padStart(2,'0')}).join('');
}
function rgba(hex,a){
    var c=hexToRgb(hex);
    return 'rgba('+c.r+','+c.g+','+c.b+','+a+')';
}

function applyColors(colors){
    if(!colors) return;
    var p = colors.primary;
    var a = colors.accent;
    var pLight = lighten(p, 30);
    var pDark = darken(p, 15);

    if(!_styleEl){
        _styleEl = document.createElement('style');
        _styleEl.id = 'ah-branding-css';
        document.head.appendChild(_styleEl);
    }

    _styleEl.textContent = [
        /* === DARK MODE === */
        /* User message bubble — accent color */
        '.dark .ah-msg-u .ah-bub{background:'+a+'}',
        /* AI dot gradient — primary color */
        '.dark .ah-dot{background:radial-gradient(circle at 35% 35%,'+pLight+','+p+')!important}',
        /* Send button — accent */
        '.dark #ah-send{background:'+a+'}',
        /* Primary action buttons — accent */
        '.dark .ah-act-p{background:'+a+'!important}',
        /* Chip hover — accent */
        '.dark .ah-chip:hover{border-color:'+a+'!important;color:'+a+'!important}',
        /* Wave canvas glow — primary */
        '.dark #ah-wave{box-shadow:0 0 12px 2px '+rgba(p,0.35)+'}',
        '.dark #ah-wave:hover{box-shadow:0 0 18px 4px '+rgba(p,0.45)+'}',
        /* Typing dots — primary light */
        '.dark .ah-typing span{background:'+pLight+'}',
        /* Action chips from ##ACTIONS## */
        '.dark .ah-action-chip{border-color:'+p+';color:'+pLight+'}',
        '.dark .ah-action-chip:hover{background:'+rgba(p,0.12)+'}',

        /* === LIGHT MODE === */
        /* User message bubble — primary gradient */
        'body:not(.dark) .ah-msg-u .ah-bub{background:linear-gradient(135deg,'+p+','+pDark+')}',
        /* AI dot — primary gradient */
        'body:not(.dark) .ah-dot{background:radial-gradient(circle at 35% 35%,'+pLight+','+p+')!important}',
        /* Send button — primary */
        'body:not(.dark) #ah-send{background:linear-gradient(135deg,'+p+','+pDark+')!important}',
        /* Primary action buttons */
        'body:not(.dark) .ah-act-p{background:linear-gradient(135deg,'+p+','+pDark+')!important}',
        /* Chip hover */
        'body:not(.dark) .ah-chip:hover{border-color:'+p+'!important;color:'+p+'!important}',
        /* Wave glow */
        'body:not(.dark) #ah-wave{box-shadow:0 2px 12px '+rgba(p,0.2)+'}',
        /* Action chips from ##ACTIONS## */
        'body:not(.dark) .ah-action-chip{border-color:'+p+';color:'+p+'}',
        'body:not(.dark) .ah-action-chip:hover{background:'+rgba(p,0.06)+'}',
        /* Choice buttons */
        'body:not(.dark) .ah-ch[data-a="ki"]{background:linear-gradient(135deg,'+p+','+pDark+')!important}',
        'body:not(.dark) .ah-ch[data-a="manual"]{color:'+p+'!important;border-color:'+pLight+'!important}',

        /* Mobile avatar border */
        '@media(max-width:768px){',
        '  body:not(.dark) .ahm-av{border-color:'+p+';color:'+p+'}',
        '  .dark .ahm-av{border-color:'+a+'}',
        '}'
    ].join('\n');
}

// Wave Canvas: Farben anpassen
function patchWaveCanvas(colors){
    var cv = document.getElementById('ah-wave');
    if(!cv || cv._brandPatched) return;
    cv._brandPatched = true;

    var p = colors.primary;
    var pL = lighten(p, 30);
    var pD = darken(p, 30);
    var isDark = document.body.classList.contains('dark');

    // Original draw ueberschreiben — nur Farbwerte aendern
    var ctx = cv.getContext('2d');
    var t = 0;
    function draw(){
        var w=cv.width, h=cv.height;
        var dpr = window.devicePixelRatio||1;
        var sz = parseInt(getComputedStyle(cv).width)||40;
        ctx.clearRect(0,0,w,h);
        ctx.save();
        var cx=sz/2*dpr||40, cy=cx, r=cx-2;
        ctx.beginPath(); ctx.arc(w/2,h/2,Math.min(w,h)/2-2,0,Math.PI*2); ctx.clip();

        var g = ctx.createRadialGradient(w*0.37,h*0.37,2,w/2,h/2,Math.min(w,h)/2);
        if(isDark){ g.addColorStop(0,pL); g.addColorStop(0.5,p); g.addColorStop(1,pD); }
        else { g.addColorStop(0,lighten(p,50)); g.addColorStop(0.5,pL); g.addColorStop(1,p); }
        ctx.fillStyle=g; ctx.fillRect(0,0,w,h);

        for(var i=0;i<3;i++){
            ctx.beginPath();
            ctx.strokeStyle='rgba(255,255,255,'+(0.15+i*0.06)+')';
            ctx.lineWidth=1.5;
            for(var x=0;x<w;x++){
                var y=h/2+Math.sin(x*0.08+t+i*1.2)*5+Math.cos(x*0.05+t*0.7+i)*2.5;
                if(x===0) ctx.moveTo(x,y); else ctx.lineTo(x,y);
            }
            ctx.stroke();
        }
        ctx.restore();
        var a=0.3+Math.sin(t)*0.12;
        ctx.beginPath();ctx.arc(w/2,h/2,Math.min(w,h)/2-1+Math.sin(t*0.8),0,Math.PI*2);
        ctx.strokeStyle=rgba(p,a);ctx.lineWidth=1.5;ctx.stroke();
        t+=0.03;
        requestAnimationFrame(draw);
    }
    draw();
}

// Route watcher
function check(){
    var p = location.pathname;
    if(p === _lastPath) return;
    _lastPath = p;
    if(p === '/admin/home'){
        loadBranding().then(function(c){
            if(!c) return;
            applyColors(c);
            setTimeout(function(){ patchWaveCanvas(c); }, 400);
        });
    }
}

// Init + Observer
setInterval(check, 300);
if(location.pathname === '/admin/home'){
    loadBranding().then(function(c){
        if(!c) return;
        applyColors(c);
        setTimeout(function(){ patchWaveCanvas(c); }, 500);
    });
}

// Invalidate cache wenn Branding gespeichert wird
var origPatch = API.patch;
if(origPatch) API.patch = async function(url){
    var res = await origPatch.apply(API, arguments);
    if(url === '/admin/branding' && res){
        _cache = null; // Cache leeren
        loadBranding().then(function(c){
            if(location.pathname === '/admin/home' && c) applyColors(c);
        });
    }
    return res;
};

console.log('[AH-Branding] v1.0');
})();
