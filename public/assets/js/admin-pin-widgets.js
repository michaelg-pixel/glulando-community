/**
 * glulando — Pin-Widgets v1.2
 * v1.2: Delete-Button auf Widget-Cards (Home), CSS Light Mode
 * v1.1: FIX pin button not removed on home render
 * v1.0: + Button auf jeder Admin-Seite -> pinnt als Widget auf Bubble-Home
 */
(function(){
if(typeof BubbleAgent==='undefined')return;

var STORE_KEY='gl_pinned_widgets';
var MAX_PINS=8;

var PIN_MAP={
    '/admin/members':       {icon:'&#128101;',label:'Members',color:'#3B82F6'},
    '/admin/courses':       {icon:'&#128218;',label:'Kurse',color:'#8B5CF6'},
    '/admin/webinars':      {icon:'&#127916;',label:'Webinare',color:'#06B6D4'},
    '/admin/vsls':          {icon:'&#127910;',label:'VSLs',color:'#F59E0B'},
    '/admin/analytics':     {icon:'&#128202;',label:'Analytics',color:'#10B981'},
    '/admin/funnels':       {icon:'&#128279;',label:'Funnels',color:'#EC4899'},
    '/admin/landing-pages': {icon:'&#128196;',label:'Landing Pages',color:'#F97316'},
    '/admin/credits':       {icon:'&#128142;',label:'Credits',color:'#6366F1'},
    '/admin/support':       {icon:'&#127915;',label:'Support',color:'#EF4444'},
    '/admin/push':          {icon:'&#128276;',label:'Push',color:'#14B8A6'},
    '/admin/branding':      {icon:'&#127912;',label:'Branding',color:'#D946EF'},
    '/admin/quizzes':       {icon:'&#10067;',label:'Quizze',color:'#F59E0B'},
    '/admin/coaching':      {icon:'&#129302;',label:'Coaching',color:'#8B5CF6'},
    '/admin/booking':       {icon:'&#128197;',label:'Booking',color:'#06B6D4'},
    '/admin/referral':      {icon:'&#128279;',label:'Referral',color:'#10B981'},
    '/admin/gamification':  {icon:'&#127942;',label:'Gamification',color:'#F97316'},
    '/admin/telephony':     {icon:'&#128222;',label:'Telefonie',color:'#3B82F6'},
    '/admin/spaces':        {icon:'&#128300;',label:'Spaces',color:'#EC4899'},
    '/admin/integrations':  {icon:'&#128268;',label:'Integrationen',color:'#14B8A6'},
    '/admin/rag':           {icon:'&#128218;',label:'Wissen (RAG)',color:'#6366F1'},
    '/admin/content':       {icon:'&#128197;',label:'ContentFlow',color:'#D946EF'},
    '/admin/settings':      {icon:'&#9881;',label:'Einstellungen',color:'#64748B'},
    '/admin/bubble-settings':{icon:'&#128172;',label:'Bubble Settings',color:'#8B5CF6'},
    '/admin/email-settings':{icon:'&#9993;',label:'E-Mail',color:'#3B82F6'},
    '/admin/products':      {icon:'&#128230;',label:'Produkte',color:'#F59E0B'},
};

function getPinned(){try{return JSON.parse(localStorage.getItem(STORE_KEY)||'[]')}catch(_){return[]}}
function savePinned(arr){localStorage.setItem(STORE_KEY,JSON.stringify(arr))}
function isPinned(route){return getPinned().indexOf(route)!==-1}
function pinRoute(route){var a=getPinned();if(a.indexOf(route)!==-1)return;if(a.length>=MAX_PINS)a.shift();a.push(route);savePinned(a)}
function unpinRoute(route){savePinned(getPinned().filter(function(r){return r!==route}))}
function togglePin(route){if(isPinned(route))unpinRoute(route);else pinRoute(route)}
function matchRoute(path){if(PIN_MAP[path])return path;for(var r in PIN_MAP){if(path.startsWith(r))return r}return null}

// ── Pin-Button auf Feature-Seiten ──
function injectPinButton(){
    var old=document.getElementById('ba-pin-btn');if(old)old.remove();
    var route=matchRoute(location.pathname);if(!route)return;
    var pinned=isPinned(route);
    var isDark=document.body.classList.contains('dark');
    var uBorder=isDark?'rgba(255,255,255,.2)':'rgba(0,0,0,.15)';
    var uBg=isDark?'rgba(255,255,255,.06)':'rgba(0,0,0,.04)';
    var uColor=isDark?'#94A3B8':'#64748B';
    var btn=document.createElement('button');
    btn.id='ba-pin-btn';
    btn.title=pinned?'Von Startseite entfernen':'Auf Startseite pinnen';
    btn.innerHTML=pinned?'&#10003;':'&#43;';
    btn.style.cssText='position:fixed;top:10px;right:10px;z-index:9999;width:36px;height:36px;border-radius:10px;border:1.5px solid '+(pinned?'#22C55E':uBorder)+';background:'+(pinned?'rgba(34,197,94,.15)':uBg)+';color:'+(pinned?'#22C55E':uColor)+';font-size:18px;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:all .25s;backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);';
    btn.addEventListener('click',function(){
        togglePin(route);var np=isPinned(route);
        btn.innerHTML=np?'&#10003;':'&#43;';
        btn.style.borderColor=np?'#22C55E':uBorder;
        btn.style.background=np?'rgba(34,197,94,.15)':uBg;
        btn.style.color=np?'#22C55E':uColor;
        btn.title=np?'Von Startseite entfernen':'Auf Startseite pinnen';
        Toast?.success?.(np?'Auf Startseite gepinnt':'Von Startseite entfernt');
    });
    document.body.appendChild(btn);
}

// ── Widget-Leiste auf Bubble Home ──
function renderWidgetBar(){
    var existing=document.getElementById('ba-widget-bar');if(existing)existing.remove();
    var pinned=getPinned();if(!pinned.length)return;
    var msgs=document.getElementById('ba-home-messages');
    if(!msgs||!msgs.parentElement)return;
    var isDark=document.body.classList.contains('dark');

    var bar=document.createElement('div');
    bar.id='ba-widget-bar';
    bar.style.cssText='position:relative;padding:0 16px;margin:8px 0 4px;';

    var scroll=document.createElement('div');
    scroll.id='ba-widget-scroll';
    scroll.style.cssText='display:flex;gap:10px;overflow-x:auto;scroll-behavior:smooth;-webkit-overflow-scrolling:touch;scrollbar-width:none;padding:4px 2px;';

    pinned.forEach(function(route){
        var info=PIN_MAP[route];if(!info)return;
        var card=document.createElement('div');
        card.className='ba-widget-card';
        card.dataset.route=route;
        card.style.cssText='position:relative;flex:0 0 auto;width:calc(25% - 8px);min-width:80px;max-width:100px;padding:10px 6px 8px;border-radius:12px;border:1px solid '+(isDark?'rgba(255,255,255,.08)':'#e2e8f0')+';background:'+(isDark?'rgba(255,255,255,.04)':'rgba(255,255,255,.9)')+';display:flex;flex-direction:column;align-items:center;gap:4px;cursor:pointer;transition:all .2s;color:inherit;';

        // Icon + Label
        card.innerHTML='<span style="font-size:22px;line-height:1;">'+info.icon+'</span>'+
            '<span style="font-size:9px;line-height:1.2;color:'+(isDark?'#94A3B8':'#475569')+';text-align:center;word-break:break-word;">'+info.label+'</span>';

        // Delete Button (×)
        var del=document.createElement('button');
        del.className='ba-wdel';
        del.innerHTML='&times;';
        del.title='Entfernen';
        del.style.cssText='position:absolute;top:-6px;right:-6px;width:20px;height:20px;border-radius:50%;border:none;font-size:13px;line-height:1;cursor:pointer;display:flex;align-items:center;justify-content:center;opacity:0;pointer-events:none;transition:opacity .2s,transform .15s;z-index:3;'+
            'background:'+(isDark?'#EF4444':'#EF4444')+';color:#fff;box-shadow:0 2px 6px rgba(0,0,0,0.25);';
        card.appendChild(del);

        // Show × on touch/hover
        card.addEventListener('mouseenter',function(){del.style.opacity='1';del.style.pointerEvents='auto';card.style.borderColor=info.color});
        card.addEventListener('mouseleave',function(){del.style.opacity='0';del.style.pointerEvents='none';card.style.borderColor=isDark?'rgba(255,255,255,.08)':'#e2e8f0'});

        // Mobile: Tap-and-hold zeigt ×, normaler Tap navigiert
        var holdTimer=null;var didHold=false;
        card.addEventListener('touchstart',function(e){
            didHold=false;
            holdTimer=setTimeout(function(){
                didHold=true;
                del.style.opacity='1';del.style.pointerEvents='auto';
                del.style.transform='scale(1.15)';
                setTimeout(function(){del.style.transform='scale(1)'},150);
            },400);
        },{passive:true});
        card.addEventListener('touchend',function(e){
            clearTimeout(holdTimer);
            if(didHold){didHold=false;return}
            // Normaler Tap = navigieren (aber nicht wenn × getippt)
            if(e.target.closest('.ba-wdel'))return;
            Router.navigate(route);
        });
        card.addEventListener('touchmove',function(){clearTimeout(holdTimer)},{passive:true});

        // Desktop: Click = navigieren
        card.addEventListener('click',function(e){
            if(e.target.closest('.ba-wdel'))return;
            Router.navigate(route);
        });

        // × Click: Widget entfernen
        del.addEventListener('click',function(e){
            e.stopPropagation();
            card.style.opacity='0';card.style.transform='scale(0.8)';
            setTimeout(function(){
                unpinRoute(route);
                renderWidgetBar();
                Toast?.success?.('Widget entfernt');
            },200);
        });

        scroll.appendChild(card);
    });

    bar.appendChild(scroll);

    // Scroll-Pfeile nur wenn mehr als 4
    if(pinned.length>4){
        var mkArr=function(dir){
            var a=document.createElement('button');
            a.innerHTML=dir==='left'?'&#8249;':'&#8250;';
            a.style.cssText='position:absolute;'+(dir==='left'?'left:2px':'right:2px')+';top:50%;transform:translateY(-50%);z-index:2;width:24px;height:24px;border-radius:50%;border:1px solid '+(isDark?'rgba(255,255,255,.15)':'#e2e8f0')+';background:'+(isDark?'rgba(15,23,42,.85)':'rgba(255,255,255,.9)')+';color:'+(isDark?'#94A3B8':'#475569')+';font-size:16px;cursor:pointer;display:flex;align-items:center;justify-content:center;backdrop-filter:blur(4px);';
            a.addEventListener('click',function(){scroll.scrollBy({left:dir==='left'?-200:200,behavior:'smooth'})});
            return a;
        };
        bar.appendChild(mkArr('left'));
        bar.appendChild(mkArr('right'));
    }

    msgs.parentElement.insertBefore(bar,msgs);
}

// ── Hooks ──
var _origRenderFeat=BubbleAgent.renderFeature.bind(BubbleAgent);
BubbleAgent.renderFeature=function(){_origRenderFeat();setTimeout(injectPinButton,100)};

var _origRenderHomePW=BubbleAgent.renderHome.bind(BubbleAgent);
BubbleAgent.renderHome=function(){document.getElementById('ba-pin-btn')?.remove();_origRenderHomePW();setTimeout(renderWidgetBar,50)};

var _origDestroyPW=BubbleAgent.destroy.bind(BubbleAgent);
BubbleAgent.destroy=function(){document.getElementById('ba-pin-btn')?.remove();document.getElementById('ba-widget-bar')?.remove();_origDestroyPW()};

// CSS
var style=document.createElement('style');
style.textContent='#ba-widget-scroll::-webkit-scrollbar{display:none}#ba-widget-scroll{-ms-overflow-style:none}'+
'.ba-wdel:active{transform:scale(0.9)!important}';
document.head.appendChild(style);

})();
