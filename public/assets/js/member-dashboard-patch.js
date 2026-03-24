/**
 * member-dashboard-patch.js v4.0
 * - /dashboard ohne Sidebar (auth:false)
 * - Branding vom Admin
 * - Chats-Tab: Community-Feed als WA-Gruppen + Chat-Rooms
 * - Spaces, Kurse, Coach Tabs
 */
(function(){
if(typeof Router==='undefined') return;

var s = document.createElement('style'); s.id = 'dash-nosidebar-css';
s.textContent = [
'.gl-dash-bar{display:flex;align-items:center;justify-content:space-between;padding:10px 16px;border-bottom:1px solid var(--border,#e2e8f0)}',
'.dark .gl-dash-bar{border-color:rgba(255,255,255,0.06);background:rgba(10,15,25,.4)}',
'body:not(.dark) .gl-dash-bar{background:#f8fafc}',
'.gl-dash-bar-logo{display:flex;align-items:center;gap:8px;font-size:17px;font-weight:700;min-width:0}',
'.gl-dash-bar-logo img{max-height:32px;border-radius:6px;flex-shrink:0}',
'.dark .gl-dash-bar-logo{color:#fff}body:not(.dark) .gl-dash-bar-logo{color:#1e293b}',
'.gl-dash-bar-right{display:flex;align-items:center;gap:6px;flex-shrink:0}',
'.gl-dash-bar-btn{padding:5px 10px;border-radius:8px;border:1px solid var(--border,#e2e8f0);background:transparent;font-size:13px;cursor:pointer;transition:all .15s}',
'.dark .gl-dash-bar-btn{border-color:rgba(255,255,255,0.1);color:#ccc}body:not(.dark) .gl-dash-bar-btn{color:#475569}',
'.gl-dash-bar-btn:hover{border-color:var(--primary,#1E40AF);color:var(--primary,#1E40AF)}',
'.wa-section-lbl{padding:10px 16px 4px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.8px;opacity:.35}'
].join('\n');
document.head.appendChild(s);

function _esc(v){ return (v||'').replace(/</g,'&lt;').replace(/"/g,'&quot;'); }

function _applyBranding(b){
    if(!b) return;
    var root = document.documentElement;
    if(b.primary_color){
        var pc = b.primary_color;
        root.style.setProperty('--primary', pc);
        var ts = document.getElementById('dash-brand-tab-css');
        if(!ts){ ts = document.createElement('style'); ts.id='dash-brand-tab-css'; document.head.appendChild(ts); }
        ts.textContent = '.wa-tab-active{border-bottom-color:'+pc+'!important;color:'+pc+'!important}'+
            '.wa-link{color:'+pc+'!important}.wa-badge{background:'+pc+'!important}'+
            '.wa-progress-bar{background:'+pc+'!important}.wa-coach-input button{background:'+pc+'!important}'+
            '.wa-fab{background:'+pc+'!important;box-shadow:0 4px 16px '+pc+'66!important}'+
            '.wa-credit-btn{background:'+pc+'18!important;color:'+pc+'!important}';
    }
    if(b.favicon_url){ var fav=document.querySelector('link[rel="icon"]'); if(fav) fav.href=b.favicon_url; }
    if(b.name) document.title = b.name;
}

function _renderLogo(b){
    if(b?.logo_url) return '<img src="'+_esc(b.logo_url)+'" alt="'+_esc(b.name||'')+'">';
    if(b?.name) return '<span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">'+_esc(b.name)+'</span>';
    return '<span style="color:var(--primary)">glulando</span>';
}

function _tAgo(d){
    if(!d) return '';
    var diff=(Date.now()-new Date(d).getTime())/1000;
    if(diff<60) return 'jetzt';
    if(diff<3600) return Math.floor(diff/60)+'m';
    if(diff<86400) return Math.floor(diff/3600)+'h';
    if(diff<604800) return Math.floor(diff/86400)+'d';
    return new Date(d).toLocaleDateString('de-DE',{day:'2-digit',month:'short'});
}

Router.add('/dashboard', async function(_, el){
    if(!State.token){ Router.navigate('/login',true); return; }
    var role = State.user?.role;
    if(role==='admin'){ Router.navigate('/admin/home',true); return; }
    if(role==='superadmin'){ Router.navigate('/superadmin',true); return; }

    var brand = null;
    try{ brand = await API.get('/webapp/branding'); }catch(_){}
    _applyBranding(brand);

    var name = H.userName(State.user)||'';
    var hour = new Date().getHours();
    var greet = hour<12?'Guten Morgen':hour<18?'Hallo':'Guten Abend';

    el.innerHTML =
        '<div class="gl-dash-bar">'+
            '<div class="gl-dash-bar-logo">'+_renderLogo(brand)+'</div>'+
            '<div class="gl-dash-bar-right">'+
                '<button class="gl-dash-bar-btn" id="gdb-dark">&#9681;</button>'+
                '<button class="gl-dash-bar-btn" id="gdb-settings">&#9881;</button>'+
                '<button class="gl-dash-bar-btn" id="gdb-logout">'+(State.isGuest?'Registrieren':'Logout')+'</button>'+
            '</div>'+
        '</div>'+
        '<div id="gdb-content" style="flex:1;overflow:hidden;display:flex;flex-direction:column"></div>';

    document.getElementById('gdb-dark')?.addEventListener('click',function(){
        State.darkMode=!State.darkMode; document.body.classList.toggle('dark',State.darkMode);
        document.documentElement.classList.toggle('dark',State.darkMode); localStorage.setItem('gl_dark',State.darkMode?'1':'0');
    });
    document.getElementById('gdb-settings')?.addEventListener('click',function(){ Router.navigate('/profile'); });
    document.getElementById('gdb-logout')?.addEventListener('click',function(){
        if(State.isGuest){Auth.clearState();Router.navigate('/register',true);}else Auth.logout();
    });

    var content=document.getElementById('gdb-content'); if(!content) return;
    var _tab='chats',_loaded={};

    content.innerHTML =
        '<div class="wa-hub" style="height:100%;display:flex;flex-direction:column">'+
            '<div class="wa-header">'+
                '<div class="wa-header-top">'+
                    '<div class="wa-header-greet">'+greet+(name?', '+H.esc(name):'')+'</div>'+
                    '<div class="wa-header-actions" id="wa-header-actions"></div>'+
                '</div>'+
                (brand?.name?'<div style="font-size:13px;opacity:.4;margin:-6px 0 8px">'+H.esc(brand.name)+'</div>':'')+
                '<div class="wa-search" id="wa-search-btn">'+
                    '<span class="wa-search-icon">&#128269;</span>'+
                    '<span class="wa-search-text">Suchen...</span>'+
                '</div>'+
            '</div>'+
            '<div class="wa-tabs" id="wa-tabs">'+
                '<button class="wa-tab wa-tab-active" data-tab="chats">&#128172; Chats</button>'+
                '<button class="wa-tab" data-tab="spaces">&#128101; Spaces</button>'+
                '<button class="wa-tab" data-tab="kurse">&#128218; Kurse</button>'+
                '<button class="wa-tab" data-tab="coach">&#129302; Coach</button>'+
            '</div>'+
            '<div class="wa-content" id="wa-content" style="flex:1;overflow-y:auto">'+
                '<div class="wa-loading"><span></span><span></span><span></span></div>'+
            '</div>'+
        '</div>';

    document.getElementById('wa-search-btn')?.addEventListener('click',function(){ Toast?.info?.('Suche kommt bald!'); });
    document.getElementById('wa-tabs')?.addEventListener('click',function(e){
        var btn=e.target.closest('.wa-tab'); if(!btn) return;
        _tab=btn.dataset.tab;
        document.querySelectorAll('.wa-tab').forEach(function(t){t.classList.remove('wa-tab-active');});
        btn.classList.add('wa-tab-active'); _loadTab(_tab);
    });
    var fw=document.getElementById('ba-feature-wrap');if(fw) fw.style.display='none';
    var bt=document.querySelector('.bubble-toggle');if(bt) bt.style.display='none';
    _loadTab('chats');

    /* ── Tab Loader ── */
    async function _loadTab(tab){
        var el2=document.getElementById('wa-content'); if(!el2) return;
        if(_loaded[tab]){el2.innerHTML=_loaded[tab]; return;}
        el2.innerHTML='<div class="wa-loading"><span></span><span></span><span></span></div>';
        if(tab==='chats') await _tabChats(el2);
        else if(tab==='spaces') await _tabSpaces(el2);
        else if(tab==='kurse') await _tabKurse(el2);
        else if(tab==='coach') _tabCoach(el2);
    }

    /* ── CHATS TAB: Community Feed + Chat-Rooms ── */
    async function _tabChats(el2){
        var results = await Promise.all([
            API.get('/feed?page=1&limit=5').catch(function(){return null;}),
            API.get('/chat/rooms').catch(function(){return null;})
        ]);
        var feedData=results[0], roomsData=results[1];
        var posts=feedData?.posts||[];
        var rooms=roomsData?.rooms||roomsData||[];
        if(!Array.isArray(rooms)) rooms=[];
        var html='';

        /* Community-Feed als Gruppen-Chat */
        if(posts.length){
            var lastPost=posts[0];
            var authorName=lastPost.author?.name||'';
            var preview=authorName?(authorName.split(' ')[0]+': '):'';
            preview+=((lastPost.content||'').substring(0,50));
            if(lastPost.media_url) preview='&#128247; Bild';
            var cLogo=brand?.logo_url;
            var cName=brand?.name||'Community Feed';
            var cColor=brand?.primary_color||'var(--primary)';

            html+='<div class="wa-section-lbl">Community</div>';
            html+='<div class="wa-item" onclick="Router.navigate(\'/feed\')">'+
                (cLogo
                    ? '<img src="'+_esc(cLogo)+'" class="wa-item-avatar" style="border-radius:14px">'
                    : '<div class="wa-item-avatar wa-avatar-space" style="background:'+cColor+'20;color:'+cColor+';font-size:20px;border-radius:14px">&#128101;</div>')+
                '<div class="wa-item-body">'+
                    '<div class="wa-item-row"><span class="wa-item-name">'+H.esc(cName)+'</span><span class="wa-item-time">'+_tAgo(lastPost.created_at)+'</span></div>'+
                    '<div class="wa-item-row"><span class="wa-item-msg">'+preview+'</span><span class="wa-badge">'+posts.length+'</span></div>'+
                '</div></div>';

            /* Letzte Posts als Preview-Items */
            posts.slice(0,3).forEach(function(p){
                var pAuthor=p.author?.name||'?';
                var pInit=pAuthor.charAt(0).toUpperCase();
                var pText=(p.content||'').substring(0,60);
                if(p.media_url && !p.content) pText='&#128247; Bild geteilt';
                html+='<div class="wa-item" onclick="Router.navigate(\'/feed\')" style="padding:10px 16px 10px 32px">'+
                    '<div class="wa-item-avatar wa-avatar-placeholder" style="width:36px;height:36px;font-size:14px">'+H.esc(pInit)+'</div>'+
                    '<div class="wa-item-body">'+
                        '<div class="wa-item-row"><span class="wa-item-name" style="font-size:14px">'+H.esc(pAuthor)+'</span><span class="wa-item-time">'+_tAgo(p.created_at)+'</span></div>'+
                        '<div class="wa-item-row"><span class="wa-item-msg" style="font-size:13px">'+H.esc(pText)+'</span></div>'+
                    '</div></div>';
            });
        } else {
            /* Keine Posts, aber Community trotzdem zeigen */
            var cName2=brand?.name||'Community';
            var cLogo2=brand?.logo_url;
            html+='<div class="wa-section-lbl">Community</div>';
            html+='<div class="wa-item" onclick="Router.navigate(\'/feed\')">'+
                (cLogo2
                    ? '<img src="'+_esc(cLogo2)+'" class="wa-item-avatar" style="border-radius:14px">'
                    : '<div class="wa-item-avatar wa-avatar-space" style="border-radius:14px;font-size:20px">&#128101;</div>')+
                '<div class="wa-item-body">'+
                    '<div class="wa-item-row"><span class="wa-item-name">'+H.esc(cName2)+'</span></div>'+
                    '<div class="wa-item-row"><span class="wa-item-msg">Noch keine Beitr&auml;ge. Starte die Diskussion!</span></div>'+
                '</div></div>';
        }

        /* Chat-Rooms */
        if(rooms.length){
            html+='<div class="wa-section-lbl">Direktnachrichten</div>';
            rooms.forEach(function(r){
                var av=r.avatar_url
                    ?'<img src="'+H.esc(r.avatar_url)+'" class="wa-item-avatar">'
                    :'<div class="wa-item-avatar wa-avatar-placeholder">'+H.esc((r.name||'?').charAt(0))+'</div>';
                var time=r.last_message_at?_tAgo(r.last_message_at):'';
                var un=r.unread_count||0;
                html+='<div class="wa-item" onclick="Router.navigate(\'/chat-rooms/'+r.id+'\')">'+av+
                    '<div class="wa-item-body"><div class="wa-item-row"><span class="wa-item-name">'+H.esc(r.name||'Chat')+'</span><span class="wa-item-time'+(un?' wa-green':'')+'">'+time+'</span></div>'+
                    '<div class="wa-item-row"><span class="wa-item-msg">'+H.esc((r.last_message||'').substring(0,60))+'</span>'+(un?'<span class="wa-badge">'+un+'</span>':'')+'</div></div></div>';
            });
        }
        el2.innerHTML=html; _loaded['chats']=html;
    }

    /* ── SPACES TAB ── */
    async function _tabSpaces(el2){
        var data=null; try{data=await API.get('/spaces');}catch(_){}
        var list=data?.spaces||data||[]; if(!Array.isArray(list)) list=[];
        var html='';
        if(!list.length){ html='<div class="wa-empty">&#128101;<br>Keine Spaces.</div>'; }
        else { list.forEach(function(sp){
            html+='<div class="wa-item" onclick="Router.navigate(\'/spaces/'+sp.id+'\')">'+
                '<div class="wa-item-avatar wa-avatar-space">'+(sp.icon||'&#128172;')+'</div>'+
                '<div class="wa-item-body"><div class="wa-item-row"><span class="wa-item-name">'+H.esc(sp.name||'Space')+'</span></div>'+
                '<div class="wa-item-row"><span class="wa-item-msg">'+H.esc((sp.description||'').substring(0,60))+'</span>'+(sp.members_count?'<span class="wa-meta">'+sp.members_count+'</span>':'')+'</div></div></div>';
        }); }
        el2.innerHTML=html; _loaded['spaces']=html;
    }

    /* ── KURSE TAB ── */
    async function _tabKurse(el2){
        var data=null; try{data=await API.get('/courses');}catch(_){}
        var list=data?.courses||[]; if(!Array.isArray(list)) list=[];
        var html='';
        if(!list.length){ html='<div class="wa-empty">&#128218;<br>Noch keine Kurse.</div>'; }
        else { list.forEach(function(c){
            var pct=Math.round(c.progress_pct||0);
            html+='<div class="wa-item" onclick="Router.navigate(\'/courses/'+c.id+'\')">'+
                (c.thumbnail_url?'<img src="'+H.esc(c.thumbnail_url)+'" class="wa-item-avatar wa-thumb">':'<div class="wa-item-avatar wa-avatar-space">&#128218;</div>')+
                '<div class="wa-item-body"><div class="wa-item-row"><span class="wa-item-name">'+H.esc(c.title||'Kurs')+'</span><span class="wa-item-time">'+pct+'%</span></div>'+
                '<div class="wa-progress"><div class="wa-progress-bar" style="width:'+pct+'%"></div></div></div></div>';
        }); }
        el2.innerHTML=html; _loaded['kurse']=html;
    }

    /* ── COACH TAB ── */
    function _tabCoach(el2){
        var cn=brand?.agent_name||'KI-Coach';
        if(typeof BubbleAgent!=='undefined'&&BubbleAgent.coach?.name) cn=BubbleAgent.coach.name;
        var ca=(typeof BubbleAgent!=='undefined'&&BubbleAgent.coach?.avatar)?BubbleAgent.coach.avatar:(brand?.avatar_url||'');
        el2.innerHTML=
            '<div class="wa-coach">'+
                '<div class="wa-coach-avatar">'+(ca?'<img src="'+H.esc(ca)+'" style="width:100%;height:100%;border-radius:50%;object-fit:cover">':'&#129302;')+'</div>'+
                '<div class="wa-coach-name">'+H.esc(cn)+'</div>'+
                '<div class="wa-coach-sub">Frag mich alles!</div>'+
                '<div class="wa-coach-chips" id="wa-coach-chips">'+
                    '<button class="wa-chip" data-r="/chat">&#128172; Chat</button>'+
                    '<button class="wa-chip" data-r="/courses">&#128218; Kurse</button>'+
                    '<button class="wa-chip" data-r="/feed">&#128101; Community</button>'+
                '</div>'+
                '<div class="wa-coach-input">'+
                    '<input id="wa-coach-msg" placeholder="Nachricht an '+H.esc(cn)+'..." autocomplete="off">'+
                    '<button id="wa-coach-send">&#10148;</button>'+
                '</div>'+
            '</div>';
        document.getElementById('wa-coach-send')?.addEventListener('click',function(){_sendC();});
        document.getElementById('wa-coach-msg')?.addEventListener('keydown',function(e){if(e.key==='Enter')_sendC();});
        document.getElementById('wa-coach-chips')?.addEventListener('click',function(e){
            var btn=e.target.closest('.wa-chip'); if(btn&&btn.dataset.r) Router.navigate(btn.dataset.r);
        });
    }
    function _sendC(){ var inp=document.getElementById('wa-coach-msg'); var msg=inp?.value?.trim(); if(!msg) return;
        try{sessionStorage.setItem('gl_coach_msg',msg);}catch(_){} Router.navigate('/chat'); }

}, { auth: false });

Router.add('/settings',function(){Router.navigate('/profile',true);},{auth:true});

var _wasDash=false;
setInterval(function(){ var on=location.pathname==='/dashboard';
    if(!on&&_wasDash){ var fw=document.getElementById('ba-feature-wrap');if(fw)fw.style.display='';
        var bt=document.querySelector('.bubble-toggle');if(bt)bt.style.display=''; } _wasDash=on; },300);
})();
