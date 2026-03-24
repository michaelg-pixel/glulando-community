/**
 * member-dashboard-patch.js v5.0 — WhatsApp-Style Community Hub
 * Prototyp-Design umgesetzt:
 * - Community-Scrollbar oben (alle beigetretenen Communities)
 * - Klick → Community-Kontext wechseln
 * - Tabs: Chats, Spaces, Content, Coach
 * - "Entdecken" zum Beitreten neuer Communities
 * - Kein Sidebar, eigene Topbar mit Branding
 */
(function(){
if(typeof Router==='undefined') return;

var C={bg:'#0b141a',card:'#111b21',el:'#1f2c34',hov:'#2a3942',brd:'#222d34',txt:'#e9edef',mut:'#8696a0',grn:'#00A884',badge:'#25D366'};

var s=document.createElement('style');s.id='dash-v5-css';
s.textContent=[
'.dv-wrap{display:flex;flex-direction:column;height:100vh;height:100dvh;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}',
'.dark .dv-wrap{background:'+C.bg+';color:'+C.txt+'}body:not(.dark) .dv-wrap{background:#f8fafc;color:#1e293b}',
'.dv-top{display:flex;align-items:center;justify-content:space-between;padding:8px 16px;flex-shrink:0}',
'.dark .dv-top{background:'+C.el+'}body:not(.dark) .dv-top{background:#fff;border-bottom:1px solid #e2e8f0}',
'.dv-logo{display:flex;align-items:center;gap:8px;font-size:16px;font-weight:700;min-width:0}',
'.dv-logo img{max-height:28px;border-radius:6px}',
'.dv-btns{display:flex;gap:4px;flex-shrink:0}',
'.dv-btn{background:none;border:none;font-size:18px;padding:6px;cursor:pointer;border-radius:50%;transition:background .15s}',
'.dark .dv-btn{color:'+C.mut+'}body:not(.dark) .dv-btn{color:#64748b}',
'.dv-btn:active{background:rgba(255,255,255,.06)}',
/* Community Rail */
'.dv-rail{display:flex;gap:10px;padding:12px 16px;overflow-x:auto;flex-shrink:0;-webkit-overflow-scrolling:touch}',
'.dark .dv-rail{background:'+C.el+';border-bottom:1px solid '+C.brd+'}',
'body:not(.dark) .dv-rail{background:#f1f5f9;border-bottom:1px solid #e2e8f0}',
'.dv-rail::-webkit-scrollbar{display:none}',
'.dv-com{flex-shrink:0;text-align:center;cursor:pointer;position:relative}',
'.dv-com-av{width:52px;height:52px;display:flex;align-items:center;justify-content:center;font-size:24px;transition:border-radius .2s}',
'.dv-com-av img{width:100%;height:100%;object-fit:cover}',
'.dv-com-name{font-size:11px;margin-top:3px;max-width:56px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}',
'.dark .dv-com-name{color:'+C.mut+'}body:not(.dark) .dv-com-name{color:#64748b}',
'.dv-com.active .dv-com-name{color:'+C.txt+'!important;font-weight:600}',
'.dv-com-badge{position:absolute;top:-2px;right:-2px;background:'+C.badge+';color:#111;border-radius:9px;font-size:10px;font-weight:800;padding:1px 5px;border:2px solid '+C.el+'}',
/* Info bar */
'.dv-info{padding:8px 16px 4px;display:flex;align-items:center;justify-content:space-between}',
'.dv-info-name{font-weight:700;font-size:17px}',
'.dv-info-sub{font-size:12px}',
'.dark .dv-info-sub{color:'+C.mut+'}body:not(.dark) .dv-info-sub{color:#94a3b8}',
/* Tabs */
'.dv-tabs{display:flex;flex-shrink:0;padding:0 8px}',
'.dark .dv-tabs{border-bottom:1px solid '+C.brd+'}body:not(.dark) .dv-tabs{border-bottom:1px solid #e2e8f0}',
'.dv-tab{flex:1;padding:10px 0 8px;background:none;border:none;border-bottom:2px solid transparent;font-size:12px;font-weight:400;cursor:pointer;text-align:center}',
'.dark .dv-tab{color:'+C.mut+'}body:not(.dark) .dv-tab{color:#64748b}',
'.dv-tab.on{border-bottom-color:var(--dv-accent,'+C.grn+');color:var(--dv-accent,'+C.grn+');font-weight:700}',
'.dv-tab span{display:block;font-size:18px}',
/* Content */
'.dv-content{flex:1;overflow-y:auto;-webkit-overflow-scrolling:touch}',
/* Items */
'.dv-item{display:flex;align-items:center;gap:14px;padding:14px 16px;cursor:pointer;transition:background .1s}',
'.dark .dv-item:active{background:rgba(255,255,255,.03)}body:not(.dark) .dv-item:active{background:#f1f5f9}',
'.dark .dv-item+.dv-item{border-top:1px solid '+C.brd+'}body:not(.dark) .dv-item+.dv-item{border-top:1px solid #f1f5f9}',
'.dv-av{width:50px;height:50px;border-radius:25px;display:flex;align-items:center;justify-content:center;flex-shrink:0;font-size:20px;font-weight:700}',
'.dv-av img{width:100%;height:100%;border-radius:25px;object-fit:cover}',
'.dark .dv-av{background:'+C.hov+';color:'+C.mut+'}body:not(.dark) .dv-av{background:#e2e8f0;color:#64748b}',
'.dv-av-space{border-radius:14px!important}',
'.dv-body{flex:1;min-width:0}',
'.dv-row{display:flex;justify-content:space-between;align-items:center;gap:8px}',
'.dv-row+.dv-row{margin-top:3px}',
'.dv-name{font-size:16px;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}',
'.dv-time{font-size:12px;flex-shrink:0}',
'.dark .dv-time{color:'+C.mut+'}body:not(.dark) .dv-time{color:#94a3b8}',
'.dv-msg{font-size:14px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}',
'.dark .dv-msg{color:'+C.mut+'}body:not(.dark) .dv-msg{color:#64748b}',
'.dv-badge{background:var(--dv-accent,'+C.badge+');color:#fff;font-size:11px;font-weight:800;padding:2px 7px;border-radius:10px;flex-shrink:0}',
'.dv-lbl{padding:10px 16px 4px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.8px;opacity:.35}',
/* Progress */
'.dv-prog{height:4px;border-radius:2px;margin-top:6px}',
'.dark .dv-prog{background:rgba(255,255,255,.08)}body:not(.dark) .dv-prog{background:#e2e8f0}',
'.dv-prog-bar{height:100%;border-radius:2px;background:var(--dv-accent,'+C.grn+')}',
/* Empty */
'.dv-empty{text-align:center;padding:48px 20px;font-size:15px;line-height:1.8;opacity:.5}',
/* Discover */
'.dv-disc-card{display:flex;align-items:center;gap:12px;padding:12px 16px}',
'.dv-join{background:none;border:1px solid var(--dv-accent,'+C.grn+');color:var(--dv-accent,'+C.grn+');border-radius:16px;padding:5px 14px;font-size:13px;font-weight:600;cursor:pointer;flex-shrink:0;transition:all .15s}',
'.dv-join:active{transform:scale(.95)}',
/* Coach */
'.dv-coach{display:flex;flex-direction:column;align-items:center;padding:32px 20px;text-align:center;gap:10px}',
'.dv-coach-av{width:72px;height:72px;border-radius:36px;display:flex;align-items:center;justify-content:center;font-size:36px}',
'.dark .dv-coach-av{background:rgba(0,168,132,.15)}body:not(.dark) .dv-coach-av{background:#dcfce7}',
'.dv-coach-av img{width:100%;height:100%;border-radius:36px;object-fit:cover}',
'.dv-chip{padding:8px 16px;border-radius:20px;font-size:13px;cursor:pointer;border:none;width:100%;text-align:left;transition:all .15s}',
'.dark .dv-chip{background:'+C.el+';color:'+C.txt+';border:1px solid '+C.hov+'}body:not(.dark) .dv-chip{background:#fff;color:#334155;border:1px solid #e2e8f0}',
'.dv-chip:active{transform:scale(.98)}'
].join('\n');
document.head.appendChild(s);

function _esc(v){return(v||'').replace(/</g,'&lt;').replace(/"/g,'&quot;');}
function _tAgo(d){if(!d)return'';var x=(Date.now()-new Date(d).getTime())/1000;if(x<60)return'jetzt';if(x<3600)return Math.floor(x/60)+'m';if(x<86400)return Math.floor(x/3600)+'h';if(x<604800)return Math.floor(x/86400)+'d';return new Date(d).toLocaleDateString('de-DE',{day:'2-digit',month:'short'});}

Router.add('/dashboard', async function(_,el){
    if(!State.token){Router.navigate('/login',true);return;}
    var role=State.user?.role;
    if(role==='admin'){Router.navigate('/admin/home',true);return;}
    if(role==='superadmin'){Router.navigate('/superadmin',true);return;}

    /* Load data parallel */
    var res=await Promise.all([
        API.get('/webapp/branding').catch(function(){return null;}),
        API.get('/member/communities').catch(function(){return null;}),
        API.get('/communities/discover').catch(function(){return null;})
    ]);
    var brand=res[0], myComs=res[1]?.communities||res[1]||[], discover=res[2]?.communities||res[2]||[];
    if(!Array.isArray(myComs))myComs=[];
    if(!Array.isArray(discover))discover=[];

    /* Fallback: wenn API nicht existiert, aktuelle Community aus branding */
    if(!myComs.length && brand){
        myComs=[{id:brand.webapp_id||1,name:brand.name||'Community',logo_url:brand.logo_url,primary_color:brand.primary_color,description:brand.description,member_count:0}];
    }

    var activeCom=myComs[0]||null;
    var accentColor=activeCom?.primary_color||brand?.primary_color||C.grn;
    document.documentElement.style.setProperty('--dv-accent',accentColor);
    if(brand?.name)document.title=brand.name;

    var name=H.userName(State.user)||'';
    var hour=new Date().getHours();
    var greet=hour<12?'Guten Morgen':hour<18?'Hallo':'Guten Abend';

    el.innerHTML='<div class="dv-wrap" id="dv-wrap"></div>';
    var wrap=document.getElementById('dv-wrap');

    function renderShell(){
        var logoHtml=activeCom?.logo_url?'<img src="'+_esc(activeCom.logo_url)+'">':'<span>'+_esc(activeCom?.name||'glulando')+'</span>';
        wrap.innerHTML=
            '<div class="dv-top">'+
                '<div class="dv-logo">'+logoHtml+'</div>'+
                '<div class="dv-btns">'+
                    '<button class="dv-btn" id="dv-dark">&#9681;</button>'+
                    '<button class="dv-btn" id="dv-set">&#9881;</button>'+
                    '<button class="dv-btn" id="dv-out">&#10154;</button>'+
                '</div>'+
            '</div>'+
            '<div class="dv-rail" id="dv-rail"></div>'+
            '<div class="dv-info"><div class="dv-info-name" id="dv-cname">'+_esc(activeCom?.name||'')+'</div><div class="dv-info-sub" id="dv-csub">'+(activeCom?.member_count||0)+' Mitglieder</div></div>'+
            '<div class="dv-tabs" id="dv-tabs">'+
                '<button class="dv-tab on" data-t="chats"><span>&#128172;</span>Chats</button>'+
                '<button class="dv-tab" data-t="spaces"><span>&#127760;</span>Spaces</button>'+
                '<button class="dv-tab" data-t="content"><span>&#128218;</span>Content</button>'+
                '<button class="dv-tab" data-t="coach"><span>&#129302;</span>Coach</button>'+
            '</div>'+
            '<div class="dv-content" id="dv-content"></div>';

        /* Events */
        document.getElementById('dv-dark')?.addEventListener('click',function(){
            State.darkMode=!State.darkMode;document.body.classList.toggle('dark',State.darkMode);
            document.documentElement.classList.toggle('dark',State.darkMode);localStorage.setItem('gl_dark',State.darkMode?'1':'0');
        });
        document.getElementById('dv-set')?.addEventListener('click',function(){Router.navigate('/profile');});
        document.getElementById('dv-out')?.addEventListener('click',function(){
            if(State.isGuest){Auth.clearState();Router.navigate('/register',true);}else Auth.logout();
        });
        document.getElementById('dv-tabs')?.addEventListener('click',function(e){
            var btn=e.target.closest('.dv-tab');if(!btn)return;
            document.querySelectorAll('.dv-tab').forEach(function(t){t.classList.remove('on');});
            btn.classList.add('on');loadTab(btn.dataset.t);
        });
        renderRail();
        loadTab('chats');
    }

    /* ── Community Rail ── */
    function renderRail(){
        var rail=document.getElementById('dv-rail');if(!rail)return;
        var html='';
        myComs.forEach(function(c){
            var isOn=activeCom&&activeCom.id===c.id;
            var avInner=c.logo_url?'<img src="'+_esc(c.logo_url)+'">':(_esc(c.emoji||c.name?.charAt(0)||'?'));
            html+='<div class="dv-com'+(isOn?' active':'')+'" data-cid="'+c.id+'">'+
                '<div class="dv-com-av" style="border-radius:'+(isOn?'14px':'26px')+';background:'+(c.primary_color||'#444')+'22;'+(isOn?'border:2px solid '+(c.primary_color||C.grn):'border:2px solid transparent')+'">'+avInner+'</div>'+
                (c.unread_count?'<div class="dv-com-badge">'+c.unread_count+'</div>':'')+
                '<div class="dv-com-name">'+_esc(c.name?.split(' ')[0]||'')+'</div>'+
            '</div>';
        });
        /* + Entdecken */
        html+='<div class="dv-com" id="dv-discover-btn">'+
            '<div class="dv-com-av" style="border-radius:26px;border:2px dashed var(--dv-accent,'+C.grn+');background:transparent;color:var(--dv-accent,'+C.grn+');font-size:26px">+</div>'+
            '<div class="dv-com-name" style="color:var(--dv-accent)">Mehr</div>'+
        '</div>';
        rail.innerHTML=html;

        rail.querySelectorAll('.dv-com[data-cid]').forEach(function(el){
            el.addEventListener('click',function(){
                var c=myComs.find(function(x){return x.id===parseInt(el.dataset.cid);});
                if(c&&(!activeCom||activeCom.id!==c.id)){
                    activeCom=c;
                    accentColor=c.primary_color||C.grn;
                    document.documentElement.style.setProperty('--dv-accent',accentColor);
                    document.getElementById('dv-cname').textContent=c.name||'';
                    document.getElementById('dv-csub').textContent=(c.member_count||0)+' Mitglieder';
                    renderRail();
                    _cache={};loadTab(_currentTab);
                }
            });
        });
        document.getElementById('dv-discover-btn')?.addEventListener('click',function(){ loadTab('discover'); 
            document.querySelectorAll('.dv-tab').forEach(function(t){t.classList.remove('on');});
        });
    }

    /* ── Tab Loading ── */
    var _cache={},_currentTab='chats';
    function loadTab(tab){
        _currentTab=tab;
        var el2=document.getElementById('dv-content');if(!el2)return;
        el2.innerHTML='<div style="display:flex;gap:6px;justify-content:center;padding:40px"><span style="width:8px;height:8px;border-radius:50%;background:'+C.mut+';animation:dvP 1.2s ease infinite"></span><span style="width:8px;height:8px;border-radius:50%;background:'+C.mut+';animation:dvP 1.2s ease .15s infinite"></span><span style="width:8px;height:8px;border-radius:50%;background:'+C.mut+';animation:dvP 1.2s ease .3s infinite"></span></div>';
        if(!document.getElementById('dvP-anim')){var a=document.createElement('style');a.id='dvP-anim';a.textContent='@keyframes dvP{0%,60%,100%{transform:scale(1);opacity:.4}30%{transform:scale(1.3);opacity:1}}';document.head.appendChild(a);}
        if(tab==='chats')_tabChats(el2);
        else if(tab==='spaces')_tabSpaces(el2);
        else if(tab==='content')_tabContent(el2);
        else if(tab==='coach')_tabCoach(el2);
        else if(tab==='discover')_tabDiscover(el2);
    }

    async function _tabChats(el2){
        var data=await API.get('/feed?page=1&limit=8').catch(function(){return null;});
        var posts=data?.posts||[];
        var html='';
        if(!posts.length){html='<div class="dv-empty">&#128172;<br>Noch keine Beitr&auml;ge.<br>Starte die Diskussion!</div>';}
        else{posts.forEach(function(p){
            var auth=p.author?.name||'?';var init=auth.charAt(0).toUpperCase();
            var txt=(p.content||'').substring(0,60);
            if(p.media_url&&!p.content)txt='&#128247; Bild geteilt';
            var isAdmin=p.author?.role==='admin';
            html+='<div class="dv-item" onclick="Router.navigate(\'/feed\')">'+
                '<div class="dv-av">'+init+'</div>'+
                '<div class="dv-body"><div class="dv-row"><span class="dv-name">'+_esc(auth)+(isAdmin?' &#128081;':'')+'</span><span class="dv-time">'+_tAgo(p.created_at)+'</span></div>'+
                '<div class="dv-row"><span class="dv-msg">'+_esc(txt)+'</span>'+(p.comments_count?'<span class="dv-badge">'+p.comments_count+'</span>':'')+'</div></div></div>';
        });}
        el2.innerHTML=html;
    }

    async function _tabSpaces(el2){
        var data=await API.get('/spaces').catch(function(){return null;});
        var list=data?.spaces||data||[];if(!Array.isArray(list))list=[];
        var html='';
        if(!list.length){html='<div class="dv-empty">&#127760;<br>Keine Spaces.</div>';}
        else{list.forEach(function(sp){
            html+='<div class="dv-item" onclick="Router.navigate(\'/spaces/'+sp.id+'\')">'+
                '<div class="dv-av dv-av-space">'+(sp.icon||'&#128172;')+'</div>'+
                '<div class="dv-body"><div class="dv-row"><span class="dv-name">'+_esc(sp.name||'Space')+'</span></div>'+
                '<div class="dv-row"><span class="dv-msg">'+_esc((sp.description||'').substring(0,50))+'</span>'+(sp.members_count?'<span style="font-size:12px;opacity:.4">'+sp.members_count+'</span>':'')+'</div></div></div>';
        });}
        el2.innerHTML=html;
    }

    async function _tabContent(el2){
        var data=await API.get('/courses').catch(function(){return null;});
        var list=data?.courses||[];if(!Array.isArray(list))list=[];
        var html='';
        if(!list.length){html='<div class="dv-empty">&#128218;<br>Noch keine Kurse.</div>';}
        else{html+='<div class="dv-lbl">Kurse</div>';
            list.forEach(function(c){
                var pct=Math.round(c.progress_pct||0);
                html+='<div class="dv-item" onclick="Router.navigate(\'/courses/'+c.id+'\')">'+
                    (c.thumbnail_url?'<img src="'+_esc(c.thumbnail_url)+'" class="dv-av dv-av-space" style="object-fit:cover">':'<div class="dv-av dv-av-space">&#128218;</div>')+
                    '<div class="dv-body"><div class="dv-row"><span class="dv-name">'+_esc(c.title||'Kurs')+'</span><span style="font-size:22px;color:var(--dv-accent)">&#9654;</span></div>'+
                    '<div class="dv-prog"><div class="dv-prog-bar" style="width:'+pct+'%"></div></div></div></div>';
            });
        }
        el2.innerHTML=html;
    }

    function _tabCoach(el2){
        var cn='KI-Coach';
        if(typeof BubbleAgent!=='undefined'&&BubbleAgent.coach?.name)cn=BubbleAgent.coach.name;
        var ca=(typeof BubbleAgent!=='undefined'&&BubbleAgent.coach?.avatar)?BubbleAgent.coach.avatar:'';
        el2.innerHTML=
            '<div class="dv-coach">'+
                '<div class="dv-coach-av">'+(ca?'<img src="'+_esc(ca)+'">':'&#129302;')+'</div>'+
                '<div style="font-weight:700;font-size:18px">'+_esc(cn)+'</div>'+
                '<div style="font-size:14px;opacity:.5">Frag mich zu deinem Kurs oder Training</div>'+
                '<button class="dv-chip" onclick="Router.navigate(\'/chat\')">&#128172; Chat starten</button>'+
                '<button class="dv-chip" onclick="Router.navigate(\'/courses\')">&#128218; Meine Kurse</button>'+
                '<button class="dv-chip" onclick="Router.navigate(\'/feed\')">&#128101; Community Feed</button>'+
            '</div>';
    }

    function _tabDiscover(el2){
        if(!discover.length){el2.innerHTML='<div class="dv-empty">&#128269;<br>Keine weiteren Communities gefunden.</div>';return;}
        var html='<div class="dv-lbl">Communities entdecken</div>';
        discover.forEach(function(c){
            var avInner=c.logo_url?'<img src="'+_esc(c.logo_url)+'">':(_esc(c.name?.charAt(0)||'?'));
            html+='<div class="dv-disc-card">'+
                '<div class="dv-av" style="background:'+(c.primary_color||'#444')+'22;color:'+(c.primary_color||C.mut)+'">'+avInner+'</div>'+
                '<div style="flex:1;min-width:0"><div class="dv-name" style="font-size:15px">'+_esc(c.name)+'</div><div class="dv-msg" style="font-size:12px">'+_esc((c.description||'').substring(0,60))+'</div><div style="font-size:11px;opacity:.4;margin-top:2px">'+(c.member_count||0)+' Mitglieder</div></div>'+
                '<button class="dv-join" data-jid="'+c.id+'">Beitreten</button>'+
            '</div>';
        });
        el2.innerHTML=html;
        el2.querySelectorAll('.dv-join').forEach(function(btn){
            btn.addEventListener('click',async function(){
                btn.disabled=true;btn.textContent='...';
                var r=await API.post('/communities/'+btn.dataset.jid+'/join').catch(function(){return null;});
                if(r){Toast?.success?.('Beigetreten!');Router.navigate('/dashboard');}
                else{btn.disabled=false;btn.textContent='Beitreten';Toast?.error?.('Fehler');}
            });
        });
    }

    /* Bubble verstecken */
    var fw=document.getElementById('ba-feature-wrap');if(fw)fw.style.display='none';
    var bt=document.querySelector('.bubble-toggle');if(bt)bt.style.display='none';

    renderShell();
},{auth:false});

Router.add('/settings',function(){Router.navigate('/profile',true);},{auth:true});

var _wasDash=false;
setInterval(function(){var on=location.pathname==='/dashboard';
    if(!on&&_wasDash){var fw=document.getElementById('ba-feature-wrap');if(fw)fw.style.display='';
        var bt=document.querySelector('.bubble-toggle');if(bt)bt.style.display='';}_wasDash=on;},300);
})();
