/**
 * member-dashboard-wa.js v2.0 — WhatsApp Desktop Layout
 * 3-column: Icon Rail | List Panel | Content Panel
 * Mobile: Bottom tabs + panel switching
 */
(function(){
if(typeof Router==='undefined')return;
var SEC='chats',ITEMS={},SEL=null,_filter='all';

function injectCSS(){
 if(document.getElementById('wa-desk-css'))return;
 var l=document.createElement('link');l.id='wa-desk-css';l.rel='stylesheet';
 l.href='/assets/css/member-wa-desktop.css?v=20260325';document.head.appendChild(l);
}

var NAV=[
 {id:'chats',ico:'&#128172;',label:'Chats'},
 {id:'community',ico:'&#128101;',label:'Community'},
 {id:'courses',ico:'&#128218;',label:'Kurse'},
 {id:'coach',ico:'&#129302;',label:'Coach'},
];
var NAV_BOT=[{id:'settings',ico:'&#9881;',label:'Mehr'}];

Router.add('/dashboard',async function(_,el){
 injectCSS();Layout.setTitle('');
 var sb=document.querySelector('.sidebar');if(sb)sb.style.display='none';
 var tb=document.querySelector('.topbar');if(tb)tb.style.display='none';
 var pc=document.getElementById('page-content');if(pc)pc.style.padding='0';
 var fw=document.getElementById('ba-feature-wrap');if(fw)fw.style.display='none';
 var bt=document.querySelector('.bubble-toggle');if(bt)bt.style.display='none';

 var branding=null;
 try{var bd=await API.get('/webapp/branding');branding=bd?.branding||bd;}catch(e){}
 var logo=branding?.logo_url||'',bname=branding?.name||'Community';
 var u=State.user,ini=H.initials(u);
 var avHtml=u?.avatar_url?'<img class="wa-rb-av" src="'+H.esc(u.avatar_url)+'">':'<span style="width:32px;height:32px;border-radius:50%;background:#2a3942;display:inline-flex;align-items:center;justify-content:center;font-size:12px;font-weight:700">'+ini+'</span>';

 el.innerHTML='<div class="wa-shell" id="wa-shell">'+
  '<div class="wa-rail"><div class="wa-rail-top">'+
   NAV.map(function(n){return '<button class="wa-rb'+(n.id===SEC?' active':'')+'" data-s="'+n.id+'" title="'+n.label+'">'+n.ico+'</button>';}).join('')+
  '</div><div class="wa-rail-bot">'+
   NAV_BOT.map(function(n){return '<button class="wa-rb" data-s="'+n.id+'" title="'+n.label+'">'+n.ico+'</button>';}).join('')+
   '<button class="wa-rb" id="wa-prof" title="Profil">'+avHtml+'</button>'+
  '</div></div>'+
  '<div class="wa-list" id="wa-list">'+
   '<div class="wa-lh"><h2 id="wa-lh-title">Chats</h2><div class="wa-lh-btns">'+
    '<button id="wa-dark-btn" title="Dark Mode">&#9681;</button>'+
   '</div></div>'+
   '<div class="wa-search"><div class="wa-search-wrap"><input id="wa-search" placeholder="Suchen oder starten..."></div></div>'+
   '<div class="wa-filters" id="wa-filters"></div>'+
   '<div class="wa-items" id="wa-items"></div>'+
  '</div>'+
  '<div class="wa-ct" id="wa-ct">'+
   '<div class="wa-welcome" id="wa-welcome"><div class="wa-welcome-ico">'+(logo?'<img src="'+H.esc(logo)+'" style="width:80px;border-radius:20px">':'&#128172;')+'</div><h3>'+H.esc(bname)+'</h3><p>W&auml;hle einen Chat oder starte etwas Neues.</p></div>'+
  '</div>'+
  '<div class="wa-mob-tabs" id="wa-mob-tabs">'+
   NAV.map(function(n){return '<button data-s="'+n.id+'"'+(n.id===SEC?' class="active"':'')+'><span>'+n.ico+'</span>'+n.label+'</button>';}).join('')+
   '<button data-s="settings"><span>&#9881;</span>Mehr</button>'+
  '</div>'+
 '</div>';

 bindEvents();
 switchSection(SEC);
},{auth:true});

function bindEvents(){
 document.querySelectorAll('.wa-rb[data-s],.wa-mob-tabs button[data-s]').forEach(function(b){
  b.addEventListener('click',function(){switchSection(b.dataset.s);});
 });
 document.getElementById('wa-dark-btn')?.addEventListener('click',function(){
  State.darkMode=!State.darkMode;document.body.classList.toggle('dark',State.darkMode);
  document.documentElement.classList.toggle('dark',State.darkMode);localStorage.setItem('gl_dark',State.darkMode?'1':'0');
 });
 document.getElementById('wa-prof')?.addEventListener('click',function(){Router.navigate('/profile');});
 document.getElementById('wa-search')?.addEventListener('input',function(e){filterItems(e.target.value);});
}

function switchSection(s){
 SEC=s;SEL=null;_filter='all';
 document.querySelectorAll('.wa-rb[data-s]').forEach(function(b){b.classList.toggle('active',b.dataset.s===s);});
 document.querySelectorAll('.wa-mob-tabs button').forEach(function(b){b.classList.toggle('active',b.dataset.s===s);});
 var titles={chats:'Chats',community:'Community',courses:'Kurse',coach:'KI-Coach',settings:'Einstellungen'};
 var t=document.getElementById('wa-lh-title');if(t)t.textContent=titles[s]||s;
 renderFilters();loadSection(s);showWelcome();
 document.getElementById('wa-shell')?.classList.remove('wa-show-ct');
}

function renderFilters(){
 var fl=document.getElementById('wa-filters');if(!fl)return;
 var fMap={
  chats:[['all','Alle'],['unread','Ungelesen'],['rooms','R&auml;ume'],['dm','Direkt']],
  community:[['all','Alle'],['spaces','Spaces'],['feed','Feed']],
  courses:[['all','Alle'],['progress','Gestartet'],['new','Neu']],
  coach:[],settings:[]
 };
 var items=fMap[SEC]||[];
 fl.innerHTML=items.map(function(f){return '<button class="wa-fb'+(f[0]===_filter?' active':'')+'" data-f="'+f[0]+'">'+f[1]+'</button>';}).join('');
 fl.querySelectorAll('.wa-fb').forEach(function(b){
  b.addEventListener('click',function(){_filter=b.dataset.f;
   fl.querySelectorAll('.wa-fb').forEach(function(x){x.classList.toggle('active',x.dataset.f===_filter);});
   renderItems();
  });
 });
}

async function loadSection(s){
 var box=document.getElementById('wa-items');if(!box)return;
 box.innerHTML='<div class="wa-empty">Lade...</div>';
 try{
  if(s==='chats'){
   var r=await API.get('/hub/channels');ITEMS.chats=(r?.channels||[]);
   var r2=await API.get('/chat-rooms');ITEMS.rooms=(r2?.rooms||r2||[]);
  }else if(s==='community'){
   var r=await API.get('/spaces');ITEMS.spaces=(r?.spaces||r||[]);
   var r2=await API.get('/feed?limit=20');ITEMS.feed=(r2?.posts||[]);
  }else if(s==='courses'){
   var r=await API.get('/courses');ITEMS.courses=(r?.courses||[]);
  }else if(s==='coach'){ITEMS.coach=true;
  }else if(s==='settings'){ITEMS.settings=true;}
 }catch(e){ITEMS[s]=[];}
 renderItems();
}

function renderItems(){
 var box=document.getElementById('wa-items');if(!box)return;
 if(SEC==='chats')renderChats(box);
 else if(SEC==='community')renderCommunity(box);
 else if(SEC==='courses')renderCourses(box);
 else if(SEC==='coach')renderCoachList(box);
 else if(SEC==='settings')renderSettings(box);
}

function renderChats(box){
 var all=[];
 (ITEMS.chats||[]).forEach(function(c){all.push({id:'ch-'+c.id,type:'channel',name:c.name||'Chat',msg:c.last_message||'',time:c.last_message_at,unread:c.unread_count||0,avatar:c.partner_avatar,ico:c.channel_type==='feed'?'&#128101;':'&#128172;',raw:c});});
 (ITEMS.rooms||[]).forEach(function(r){all.push({id:'rm-'+r.id,type:'room',name:r.name||'Raum',msg:r.last_message||'',time:r.last_message_at||r.updated_at,unread:r.unread_count||0,avatar:r.avatar_url,ico:'&#128101;',raw:r});});
 if(_filter==='unread')all=all.filter(function(x){return x.unread>0;});
 else if(_filter==='rooms')all=all.filter(function(x){return x.type==='room';});
 else if(_filter==='dm')all=all.filter(function(x){return x.type==='channel';});
 all.sort(function(a,b){return new Date(b.time||0)-new Date(a.time||0);});
 if(!all.length){box.innerHTML='<div class="wa-empty">Noch keine Chats</div>';return;}
 box.innerHTML=all.map(function(c){
  return '<div class="wa-it" data-id="'+c.id+'"><div class="wa-it-av">'+(c.avatar?'<img src="'+H.esc(c.avatar)+'">':c.ico)+'</div><div class="wa-it-info"><div class="wa-it-row"><span class="wa-it-name">'+H.esc(c.name)+'</span><span class="wa-it-time">'+(c.time?H.ago(c.time):'')+'</span></div><div class="wa-it-row"><span class="wa-it-msg">'+H.esc(H.truncate(c.msg,50))+'</span>'+(c.unread?'<span class="wa-badge">'+c.unread+'</span>':'')+'</div></div></div>';
 }).join('');
 box.querySelectorAll('.wa-it').forEach(function(el){el.addEventListener('click',function(){selectItem(el.dataset.id,all.find(function(x){return x.id===el.dataset.id;}));});});
}

function renderCommunity(box){
 var html='';
 if(_filter==='all'||_filter==='spaces'){
  (ITEMS.spaces||[]).forEach(function(s){
   html+='<div class="wa-it" data-nav="/spaces/'+s.id+'"><div class="wa-it-av" style="border-radius:12px">'+(s.icon||'&#127760;')+'</div><div class="wa-it-info"><div class="wa-it-name">'+H.esc(s.name)+'</div><div class="wa-it-msg">'+(s.description?H.esc(H.truncate(s.description,50)):'Space')+'</div></div></div>';
  });
 }
 if(_filter==='all'||_filter==='feed'){
  (ITEMS.feed||[]).forEach(function(p){
   html+='<div class="wa-it" data-nav="/feed"><div class="wa-it-av">'+H.initials(p)+'</div><div class="wa-it-info"><div class="wa-it-row"><span class="wa-it-name">'+H.esc(H.fullName(p))+'</span><span class="wa-it-time">'+H.ago(p.created_at)+'</span></div><div class="wa-it-msg">'+H.esc(H.truncate(p.content,60))+'</div></div></div>';
  });
 }
 if(!html)box.innerHTML='<div class="wa-empty">Keine Eintr&auml;ge</div>';
 else{box.innerHTML=html;box.querySelectorAll('.wa-it[data-nav]').forEach(function(el){el.addEventListener('click',function(){Router.navigate(el.dataset.nav);});});}
}

function renderCourses(box){
 var courses=ITEMS.courses||[];
 if(_filter==='progress')courses=courses.filter(function(c){return(c.progress_pct||0)>0;});
 else if(_filter==='new')courses=courses.filter(function(c){return(c.progress_pct||0)===0;});
 if(!courses.length){box.innerHTML='<div class="wa-empty">Keine Kurse</div>';return;}
 box.innerHTML=courses.map(function(c){var p=c.progress_pct||0;
  return '<div class="wa-it" data-nav="/courses/'+c.id+'"><div class="wa-it-av" style="border-radius:10px">'+(c.thumbnail_url?'<img src="'+H.esc(c.thumbnail_url)+'" style="border-radius:10px">':'&#128218;')+'</div><div class="wa-it-info"><div class="wa-it-name">'+H.esc(c.title)+'</div><div class="wa-it-msg">'+(c.video_count||0)+' Videos'+(p?' &middot; '+p+'%':'')+'</div>'+(p?'<div class="wa-pbar" style="background:rgba(0,168,132,.15)"><div style="height:4px;width:'+p+'%;background:#00a884;border-radius:2px"></div></div>':'')+'</div></div>';
 }).join('');
 box.querySelectorAll('.wa-it[data-nav]').forEach(function(el){el.addEventListener('click',function(){Router.navigate(el.dataset.nav);});});
}

function renderCoachList(box){
 var cn=(State.branding||{}).agent_name||'KI-Coach';
 var chips=['Was soll ich heute tun?','Fasse meinen Fortschritt zusammen','Zeig mir meine Credits','Hilf mir beim Lernen'];
 box.innerHTML='<div style="padding:20px;text-align:center"><div style="width:64px;height:64px;border-radius:50%;background:linear-gradient(135deg,#00a884,#005c4b);display:flex;align-items:center;justify-content:center;font-size:28px;margin:0 auto 10px">&#129302;</div><div style="font-weight:700;font-size:16px;margin-bottom:12px">'+H.esc(cn)+'</div>'+
  chips.map(function(q){return '<div class="wa-it" data-coach="'+H.esc(q)+'" style="border-radius:10px;margin-bottom:4px"><div class="wa-it-av" style="width:36px;height:36px;font-size:16px">&#128172;</div><div class="wa-it-info"><div class="wa-it-name" style="font-size:14px;font-weight:400">'+H.esc(q)+'</div></div></div>';}).join('')+'</div>';
 box.querySelectorAll('.wa-it[data-coach]').forEach(function(el){el.addEventListener('click',function(){
  openCoachChat(el.dataset.coach);
 });});
}

function renderSettings(box){
 var u=State.user;var bal='...';
 API.get('/credits/balance').then(function(r){var el=document.querySelector('[data-set="credits"] .wa-it-msg');if(el)el.textContent=(r?.balance??0)+' Credits';}).catch(function(){});
 box.innerHTML=[
  {ico:'&#128100;',name:H.fullName(u),sub:u?.email||'',nav:'/profile'},
  {ico:'&#128176;',name:'Credits',sub:'Lade...',set:'credits',nav:'/credits'},
  {ico:'&#127775;',name:'Gamification',sub:'Punkte & Belohnungen',nav:'/rewards'},
  {ico:'&#128279;',name:'Affiliate',sub:'Empfehlungen',nav:'/affiliate'},
  {ico:'&#128222;',name:'Support',sub:'Hilfe & Tickets',nav:'/support'},
  {ico:'&#128274;',name:'Datenschutz',sub:'Deine Daten',nav:'/profile'},
  {ico:'&#128721;',name:'Abmelden',sub:'',act:'logout'}
 ].map(function(s){return '<div class="wa-settings-item'+(s.act?' wa-logout':'')+'" '+(s.nav?'data-nav="'+s.nav+'"':'')+(s.act?'data-act="'+s.act+'"':'')+(s.set?' data-set="'+s.set+'"':'')+'><div style="font-size:22px;width:36px;text-align:center">'+s.ico+'</div><div><div style="font-weight:600;font-size:15px">'+H.esc(s.name)+'</div>'+(s.sub?'<div class="wa-it-msg">'+H.esc(s.sub)+'</div>':'')+'</div></div>';}).join('');
 box.querySelectorAll('[data-nav]').forEach(function(el){el.addEventListener('click',function(){Router.navigate(el.dataset.nav);});});
 box.querySelector('[data-act="logout"]')?.addEventListener('click',function(){Auth.logout();});
}

function selectItem(id,item){
 SEL=item;
 document.querySelectorAll('.wa-it').forEach(function(el){el.classList.toggle('active',el.dataset.id===id);});
 document.getElementById('wa-shell')?.classList.add('wa-show-ct');
 if(typeof WaContent!=='undefined')WaContent.open(item);
}

function openCoachChat(msg){
 SEL={type:'coach',msg:msg};
 document.getElementById('wa-shell')?.classList.add('wa-show-ct');
 if(typeof WaContent!=='undefined')WaContent.openCoach(msg);
}

function showWelcome(){
 var ct=document.getElementById('wa-ct');if(!ct)return;
 var w=document.getElementById('wa-welcome');if(w)w.style.display='flex';
}

function filterItems(q){
 if(!q){renderItems();return;}
 q=q.toLowerCase();
 document.querySelectorAll('#wa-items .wa-it').forEach(function(el){
  var name=el.querySelector('.wa-it-name');
  el.style.display=name&&name.textContent.toLowerCase().includes(q)?'':'none';
 });
}

/* Cleanup on route leave */
var _wasDash=false;
setInterval(function(){var on=location.pathname==='/dashboard';if(!on&&_wasDash){
 var sb=document.querySelector('.sidebar');if(sb)sb.style.display='';
 var tb=document.querySelector('.topbar');if(tb)tb.style.display='';
 var pc=document.getElementById('page-content');if(pc)pc.style.padding='';
 var fw=document.getElementById('ba-feature-wrap');if(fw)fw.style.display='';
 var bt=document.querySelector('.bubble-toggle');if(bt)bt.style.display='';
}_wasDash=on;},400);

/* Suppress BubbleAgent on dashboard */
var _waitBA=setInterval(function(){if(typeof BubbleAgent==='undefined')return;clearInterval(_waitBA);var _o=BubbleAgent.isHomePage;BubbleAgent.isHomePage=function(){if(location.pathname==='/dashboard')return false;return _o.call(this);};},50);

window.WaDash={switchSection:switchSection,selectItem:selectItem};
})();
