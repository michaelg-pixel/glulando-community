/**
 * member-dashboard-wa.js v1.0 — WhatsApp-Style Community Hub
 * Community-Rail + 4 Tabs (Chats, Spaces, Content, Coach)
 * Mobile-first, Dark/Light Mode
 */
(function(){
if(typeof Router==='undefined') return;

/* ── Colors ── */
var D={bg:'#0b141a',card:'#111b21',el:'#1f2c34',hov:'#2a3942',brd:'#222d34',txt:'#e9edef',mut:'#8696a0',grn:'#00A884',badge:'#25D366'};
var L={bg:'#f0f2f5',card:'#ffffff',el:'#f8fafc',hov:'#e2e8f0',brd:'#e2e8f0',txt:'#1e293b',mut:'#64748b',grn:'#25D366',badge:'#25D366'};
function C(k){return document.body.classList.contains('dark')?D[k]:L[k];}

/* ── CSS inject ── */
function injectCSS(){
if(document.getElementById('wa-dash-css')) return;
var s=document.createElement('style');s.id='wa-dash-css';
s.textContent=`
.wa-d{display:flex;flex-direction:column;height:100vh;height:100dvh;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;overflow:hidden}
.dark .wa-d{background:${D.bg};color:${D.txt}} body:not(.dark) .wa-d{background:${L.bg};color:${L.txt}}
.wa-d-top{display:flex;align-items:center;justify-content:space-between;padding:10px 16px;flex-shrink:0}
.dark .wa-d-top{background:${D.el}} body:not(.dark) .wa-d-top{background:${L.card};border-bottom:1px solid ${L.brd}}
.wa-d-logo{display:flex;align-items:center;gap:8px;font-size:17px;font-weight:700;min-width:0}
.wa-d-logo img{max-height:28px;border-radius:6px}
.wa-d-btns{display:flex;gap:2px;flex-shrink:0}
.wa-d-btn{background:none;border:none;font-size:18px;padding:8px;cursor:pointer;border-radius:50%;opacity:.7}
.wa-d-btn:active{opacity:1}
.wa-d-rail{display:flex;gap:10px;padding:10px 16px;overflow-x:auto;flex-shrink:0;-webkit-overflow-scrolling:touch}
.dark .wa-d-rail{background:${D.el};border-bottom:1px solid ${D.brd}}
body:not(.dark) .wa-d-rail{background:${L.el};border-bottom:1px solid ${L.brd}}
.wa-d-rail::-webkit-scrollbar{display:none}
.wa-d-com{flex-shrink:0;text-align:center;cursor:pointer;position:relative}
.wa-d-av{width:52px;height:52px;display:flex;align-items:center;justify-content:center;font-size:20px;font-weight:700;border-radius:50%;transition:border-radius .2s,border .2s}
.wa-d-av.active{border-radius:16px}
.wa-d-unread{position:absolute;top:-2px;right:-2px;background:${D.badge};color:#111;border-radius:9px;font-size:10px;font-weight:800;padding:1px 5px;min-width:16px;text-align:center}
.wa-d-info{padding:8px 16px 4px;display:flex;align-items:center;justify-content:space-between;flex-shrink:0}
.wa-d-tabs{display:flex;flex-shrink:0;border-bottom:1px solid var(--border,#333)}
.dark .wa-d-tabs{border-color:${D.brd}} body:not(.dark) .wa-d-tabs{border-color:${L.brd}}
.wa-d-tab{flex:1;padding:10px 0 8px;background:none;border:none;border-bottom:2px solid transparent;font-size:12px;cursor:pointer;text-align:center;transition:color .15s}
.wa-d-tab.active{border-bottom-color:${D.grn};font-weight:700}
.dark .wa-d-tab{color:${D.mut}} .dark .wa-d-tab.active{color:${D.grn}}
body:not(.dark) .wa-d-tab{color:${L.mut}} body:not(.dark) .wa-d-tab.active{color:${L.grn}}
.wa-d-body{flex:1;overflow-y:auto;-webkit-overflow-scrolling:touch}
.wa-d-item{display:flex;align-items:center;padding:14px 16px;gap:14px;cursor:pointer;transition:background .1s}
.dark .wa-d-item{border-bottom:1px solid ${D.brd}} body:not(.dark) .wa-d-item{border-bottom:1px solid ${L.brd}}
.wa-d-item:active{background:rgba(0,168,132,.08)}
.wa-d-ic{width:50px;height:50px;border-radius:25px;display:flex;align-items:center;justify-content:center;font-size:22px;flex-shrink:0}
.dark .wa-d-ic{background:${D.hov};color:${D.mut}} body:not(.dark) .wa-d-ic{background:${L.hov};color:${L.mut}}
.wa-d-empty{text-align:center;padding:48px 20px;opacity:.5;font-size:14px}
.wa-d-chip{display:inline-block;border-radius:20px;padding:10px 16px;font-size:14px;cursor:pointer;text-align:left;width:100%;margin-bottom:8px;transition:background .15s}
.dark .wa-d-chip{background:${D.el};color:${D.txt};border:1px solid ${D.brd}}
body:not(.dark) .wa-d-chip{background:${L.card};color:${L.txt};border:1px solid ${L.brd}}
.wa-d-chip:active{opacity:.8}
.wa-d-pbar{height:4px;border-radius:2px;overflow:hidden;margin-top:6px}
.dark .wa-d-pbar{background:${D.hov}} body:not(.dark) .wa-d-pbar{background:${L.hov}}
.wa-d-discover{padding:16px;display:flex;flex-direction:column;gap:10px}
.wa-d-disc-card{display:flex;align-items:center;gap:12px;padding:12px;border-radius:12px;cursor:pointer}
.dark .wa-d-disc-card{background:${D.el}} body:not(.dark) .wa-d-disc-card{background:${L.card};border:1px solid ${L.brd}}
.wa-d-join{border:none;border-radius:16px;padding:6px 16px;font-size:13px;font-weight:600;cursor:pointer;background:none;border:1px solid ${D.grn};color:${D.grn}}
`;
document.head.appendChild(s);
}

/* ── State ── */
var _coms=[], _active=null, _tab='chats', _disc=[];

/* ── Dashboard Route ── */
Router.add('/dashboard', async function(_, el){
    injectCSS();
    Layout.setTitle('Community Hub');
    /* Hide sidebar + bubble on dashboard */
    var sidebar=document.querySelector('.sidebar');if(sidebar)sidebar.style.display='none';
    var fw=document.getElementById('ba-feature-wrap');if(fw)fw.style.display='none';
    var bt=document.querySelector('.bubble-toggle');if(bt)bt.style.display='none';

    var branding=null;
    try{var bd=await API.get('/webapp/branding');branding=bd?.branding||bd;}catch(e){}
    var logo=branding?.logo_url||'';
    var name=branding?.name||'Community';

    el.innerHTML='<div class="wa-d" id="wa-dash">'+
        '<div class="wa-d-top">'+
            '<div class="wa-d-logo">'+(logo?'<img src="'+H.esc(logo)+'" alt="">':'')+
            '<span>'+H.esc(name)+'</span></div>'+
            '<div class="wa-d-btns">'+
                '<button class="wa-d-btn" id="wad-dark" title="Dark Mode">&#9681;</button>'+
                '<button class="wa-d-btn" id="wad-settings" title="Einstellungen">&#9881;</button>'+
                '<button class="wa-d-btn" id="wad-logout" title="Logout">&#10148;</button>'+
            '</div>'+
        '</div>'+
        '<div class="wa-d-rail" id="wad-rail"><div style="padding:20px;opacity:.4;font-size:13px">Lade...</div></div>'+
        '<div class="wa-d-info" id="wad-info"></div>'+
        '<div class="wa-d-tabs" id="wad-tabs">'+
            '<button class="wa-d-tab active" data-t="chats">&#128172;<br>Chats</button>'+
            '<button class="wa-d-tab" data-t="spaces">&#127760;<br>Spaces</button>'+
            '<button class="wa-d-tab" data-t="content">&#128218;<br>Kurse</button>'+
            '<button class="wa-d-tab" data-t="coach">&#129302;<br>Coach</button>'+
        '</div>'+
        '<div class="wa-d-body" id="wad-body"></div>'+
    '</div>';

    /* Top buttons */
    document.getElementById('wad-dark')?.addEventListener('click',function(){
        State.darkMode=!State.darkMode;document.body.classList.toggle('dark',State.darkMode);
        document.documentElement.classList.toggle('dark',State.darkMode);
        localStorage.setItem('gl_dark',State.darkMode?'1':'0');
    });
    document.getElementById('wad-settings')?.addEventListener('click',function(){Router.navigate('/profile');});
    document.getElementById('wad-logout')?.addEventListener('click',function(){if(typeof Auth!=='undefined')Auth.logout();});

    /* Tabs */
    document.getElementById('wad-tabs')?.addEventListener('click',function(e){
        var btn=e.target.closest('.wa-d-tab');if(!btn)return;
        document.querySelectorAll('.wa-d-tab').forEach(function(t){t.classList.remove('active');});
        btn.classList.add('active');_tab=btn.dataset.t;renderTab();
    });

    /* Load communities */
    try{
        var res=await API.get('/hub/communities');
        _coms=(res?.communities)||[];
    }catch(e){_coms=[];}

    if(!_coms.length){
        /* Fallback: show current webapp as single community */
        _coms=[{webapp_id:0,name:name,primary_color:branding?.primary_color||'#25D366',logo_url:logo,member_count:0,online_count:0,unread_count:0}];
    }
    _active=_coms[0];
    renderRail();renderInfo();renderTab();

},{auth:true});

/* ── Rail ── */
function renderRail(){
    var rail=document.getElementById('wad-rail');if(!rail)return;
    var html='';
    _coms.forEach(function(c){
        var isA=_active&&_active.webapp_id===c.webapp_id;
        var col=c.primary_color||'#25D366';
        var ini=(c.name||'?').charAt(0).toUpperCase();
        html+='<div class="wa-d-com" data-wid="'+c.webapp_id+'">'+
            '<div class="wa-d-av'+(isA?' active':'')+'" style="background:'+col+'22;border:2px solid '+(isA?col:'transparent')+'">'+
                (c.logo_url?'<img src="'+H.esc(c.logo_url)+'" style="width:36px;height:36px;border-radius:50%;object-fit:cover">':'<span>'+ini+'</span>')+
            '</div>'+
            (c.unread_count>0?'<div class="wa-d-unread">'+c.unread_count+'</div>':'')+
            '<div style="font-size:10px;margin-top:3px;max-width:56px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;opacity:.7">'+H.esc(c.name.split(' ')[0])+'</div>'+
        '</div>';
    });
    /* + Discover Button */
    html+='<div class="wa-d-com" id="wad-discover-btn">'+
        '<div class="wa-d-av" style="background:'+C('hov')+';font-size:24px;color:'+C('grn')+'">+</div>'+
        '<div style="font-size:10px;margin-top:3px;opacity:.7">Mehr</div></div>';
    rail.innerHTML=html;

    rail.querySelectorAll('.wa-d-com[data-wid]').forEach(function(el){
        el.addEventListener('click',function(){
            var wid=parseInt(el.dataset.wid);
            _active=_coms.find(function(c){return c.webapp_id===wid;})||_active;
            renderRail();renderInfo();renderTab();
            /* Update last_seen */
            if(wid)API.post('/hub/seen/'+wid).catch(function(){});
        });
    });
    document.getElementById('wad-discover-btn')?.addEventListener('click',showDiscover);
}

/* ── Info Bar ── */
function renderInfo(){
    var info=document.getElementById('wad-info');if(!info||!_active)return;
    info.innerHTML='<div style="font-weight:700;font-size:17px">'+H.esc(_active.name)+'</div>'+
        '<div style="font-size:13px;opacity:.5">'+(_active.online_count||0)+' online</div>';
}

/* ── Tab Router ── */
function renderTab(){
    if(_tab==='chats')renderChats();
    else if(_tab==='spaces')renderSpaces();
    else if(_tab==='content')renderContent();
    else if(_tab==='coach')renderCoach();
}

/* ── Chats Tab ── */
async function renderChats(){
    var body=document.getElementById('wad-body');if(!body)return;
    body.innerHTML='<div class="wa-d-empty">Lade Chats...</div>';
    try{var res=await API.get('/hub/channels');var ch=res?.channels||[];
        if(!ch.length){body.innerHTML='<div class="wa-d-empty">Noch keine Chats oder Spaces</div>';return;}
        body.innerHTML=ch.map(function(c){
            var ico=c.icon||c.channel_type==='chat'?'&#128172;':'&#127760;';
            var t=c.last_message?H.esc(c.last_message).substring(0,50):'Noch keine Nachrichten';
            var sender=c.last_sender?H.esc(c.last_sender)+': ':'';
            return '<div class="wa-d-item" data-type="'+c.channel_type+'" data-id="'+c.id+'">'+
                '<div class="wa-d-ic">'+(c.partner_avatar?'<img src="'+H.esc(c.partner_avatar)+'" style="width:50px;height:50px;border-radius:25px;object-fit:cover">':ico)+'</div>'+
                '<div style="flex:1;min-width:0">'+
                    '<div style="display:flex;justify-content:space-between;margin-bottom:3px">'+
                        '<span style="font-weight:600;font-size:15px">'+H.esc(c.name)+'</span>'+
                        '<span style="font-size:12px;opacity:.5">'+(c.last_message_at?H.ago(c.last_message_at):'')+'</span>'+
                    '</div>'+
                    '<div style="display:flex;justify-content:space-between;align-items:center">'+
                        '<span style="font-size:13px;opacity:.6;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">'+sender+t+'</span>'+
                        (c.unread_count>0?'<span class="wa-d-unread" style="position:static">'+c.unread_count+'</span>':'')+
                    '</div>'+
                '</div></div>';
        }).join('');
        body.querySelectorAll('.wa-d-item').forEach(function(el){
            el.addEventListener('click',function(){
                var type=el.dataset.type,id=el.dataset.id;
                if(type==='space')Router.navigate('/spaces/'+id);
                else Router.navigate('/messages');
            });
        });
    }catch(e){body.innerHTML='<div class="wa-d-empty">Fehler beim Laden</div>';}
}

/* ── Spaces Tab ── */
async function renderSpaces(){
    var body=document.getElementById('wad-body');if(!body)return;
    body.innerHTML='<div class="wa-d-empty">Lade Spaces...</div>';
    try{var res=await API.get('/spaces');var sp=res?.spaces||res||[];
        if(!sp.length){body.innerHTML='<div class="wa-d-empty">Noch keine Spaces erstellt</div>';return;}
        body.innerHTML=sp.map(function(s){
            return '<div class="wa-d-item" data-sid="'+s.id+'">'+
                '<div class="wa-d-ic" style="border-radius:12px">'+(s.icon||'&#127760;')+'</div>'+
                '<div style="flex:1"><div style="font-weight:600;font-size:15px">'+H.esc(s.name)+'</div>'+
                '<div style="font-size:13px;opacity:.5">'+(s.description?H.esc(s.description).substring(0,60):'Space')+'</div></div>'+
                (s.access_type&&s.access_type!=='free'?'<span style="font-size:11px;opacity:.5">&#128274;</span>':'')+
            '</div>';
        }).join('');
        body.querySelectorAll('.wa-d-item').forEach(function(el){
            el.addEventListener('click',function(){Router.navigate('/spaces/'+el.dataset.sid);});
        });
    }catch(e){body.innerHTML='<div class="wa-d-empty">Fehler beim Laden</div>';}
}

/* ── Content Tab ── */
async function renderContent(){
    var body=document.getElementById('wad-body');if(!body)return;
    body.innerHTML='<div class="wa-d-empty">Lade Kurse...</div>';
    try{var res=await API.get('/courses');var courses=res?.courses||[];
        if(!courses.length){body.innerHTML='<div class="wa-d-empty">Noch keine Kurse verfuegbar</div>';return;}
        body.innerHTML='<div style="padding:12px 16px">'+courses.map(function(c){
            var pct=c.progress_pct||0;
            return '<div class="wa-d-item" data-cid="'+c.id+'" style="border-radius:12px;margin-bottom:8px">'+
                '<div class="wa-d-ic" style="border-radius:10px;font-size:18px">'+(c.thumbnail_url?'<img src="'+H.esc(c.thumbnail_url)+'" style="width:50px;height:50px;border-radius:10px;object-fit:cover">':'&#128218;')+'</div>'+
                '<div style="flex:1"><div style="font-weight:600;font-size:15px">'+H.esc(c.title)+'</div>'+
                '<div style="font-size:13px;opacity:.5">'+(c.video_count||0)+' Videos'+(pct>0?' &middot; '+pct+'%':'')+
                (c.has_access?'':' &middot; &#128274; Premium')+'</div>'+
                (pct>0?'<div class="wa-d-pbar"><div style="height:100%;width:'+pct+'%;background:'+D.grn+';border-radius:2px"></div></div>':'')+
                '</div>'+
                (c.has_access?'<span style="font-size:22px;color:'+D.grn+'">&#9654;</span>':'')+
            '</div>';
        }).join('')+'</div>';
        body.querySelectorAll('.wa-d-item[data-cid]').forEach(function(el){
            el.addEventListener('click',function(){Router.navigate('/courses/'+el.dataset.cid);});
        });
    }catch(e){body.innerHTML='<div class="wa-d-empty">Fehler beim Laden</div>';}
}

/* ── Coach Tab ── */
function renderCoach(){
    var body=document.getElementById('wad-body');if(!body)return;
    var branding=State.branding||{};
    var coachName=branding.agent_name||'KI-Coach';
    body.innerHTML='<div style="padding:24px 20px;text-align:center">'+
        '<div style="width:64px;height:64px;border-radius:32px;background:linear-gradient(135deg,'+D.grn+',#005c4b);display:flex;align-items:center;justify-content:center;font-size:32px;margin:0 auto 12px">&#129302;</div>'+
        '<div style="font-weight:700;font-size:17px;margin-bottom:4px">'+H.esc(coachName)+'</div>'+
        '<div style="opacity:.5;font-size:14px;margin-bottom:20px">Frag mich alles!</div>'+
        '<div id="wad-chips"></div></div>';
    var chips=['Was soll ich heute machen?','Fasse die letzten Tage zusammen','Zeig mir meinen Fortschritt','Wie viele Credits hab ich?'];
    var chipsEl=document.getElementById('wad-chips');
    chipsEl.innerHTML=chips.map(function(q){return '<div class="wa-d-chip" data-q="'+H.esc(q)+'">'+H.esc(q)+'</div>';}).join('');
    chipsEl.addEventListener('click',function(e){
        var chip=e.target.closest('.wa-d-chip');if(!chip)return;
        try{sessionStorage.setItem('gl_coach_msg',chip.dataset.q);}catch(_){}
        Router.navigate('/chat');
    });
}

/* ── Discover Modal ── */
async function showDiscover(){
    var body=document.getElementById('wad-body');if(!body)return;
    _tab='discover';
    document.querySelectorAll('.wa-d-tab').forEach(function(t){t.classList.remove('active');});
    body.innerHTML='<div class="wa-d-empty">Lade Communities...</div>';
    try{
        var res=await API.get('/hub/discover');_disc=res?.communities||[];
        if(!_disc.length){body.innerHTML='<div class="wa-d-empty">Keine weiteren Communities verfuegbar</div>';return;}
        body.innerHTML='<div class="wa-d-discover">'+
            '<div style="font-weight:700;font-size:15px;margin-bottom:4px">Entdecken</div>'+
            _disc.map(function(c){
                var col=c.primary_color||'#25D366';var ini=(c.name||'?').charAt(0);
                return '<div class="wa-d-disc-card" data-wid="'+c.webapp_id+'">'+
                    '<div style="width:48px;height:48px;border-radius:14px;background:'+col+'22;display:flex;align-items:center;justify-content:center;font-size:20px;font-weight:700;flex-shrink:0">'+
                        (c.logo_url?'<img src="'+H.esc(c.logo_url)+'" style="width:36px;height:36px;border-radius:10px;object-fit:cover">':ini)+
                    '</div>'+
                    '<div style="flex:1;min-width:0"><div style="font-weight:600;font-size:15px">'+H.esc(c.name)+'</div>'+
                    '<div style="font-size:12px;opacity:.5">'+(c.member_count||0)+' Mitglieder</div></div>'+
                    '<button class="wa-d-join" data-wid="'+c.webapp_id+'">Beitreten</button>'+
                '</div>';
            }).join('')+'</div>';
        body.querySelectorAll('.wa-d-join').forEach(function(btn){
            btn.addEventListener('click',async function(e){
                e.stopPropagation();btn.disabled=true;btn.textContent='...';
                try{
                    await API.post('/hub/join/'+btn.dataset.wid);
                    Toast.success('Willkommen!');
                    var res2=await API.get('/hub/communities');_coms=res2?.communities||[];
                    _active=_coms.find(function(c){return c.webapp_id==btn.dataset.wid;})||_active;
                    renderRail();renderInfo();_tab='chats';
                    document.querySelectorAll('.wa-d-tab').forEach(function(t){t.classList.remove('active');});
                    document.querySelector('.wa-d-tab[data-t="chats"]')?.classList.add('active');
                    renderTab();
                }catch(er){btn.disabled=false;btn.textContent='Beitreten';Toast.error('Fehler');}
            });
        });
    }catch(e){body.innerHTML='<div class="wa-d-empty">Fehler beim Laden</div>';}
}

/* ── Cleanup: restore sidebar when leaving /dashboard ── */
var _wasDash=false;
setInterval(function(){
    var on=location.pathname==='/dashboard';
    if(!on&&_wasDash){
        var sb=document.querySelector('.sidebar');if(sb)sb.style.display='';
        var fw=document.getElementById('ba-feature-wrap');if(fw)fw.style.display='';
        var bt=document.querySelector('.bubble-toggle');if(bt)bt.style.display='';
    }
    _wasDash=on;
},400);

})();
