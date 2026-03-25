/**
 * member-dashboard-wa.js v2.7 — WhatsApp Desktop+Mobile Layout
 * v2.7: Mobile CSS, FAB button, better tabs with SVG icons
 */
(function(){
if(typeof Router==='undefined')return;
var SEC='community',ITEMS={},SEL=null,_filter='all',_wasDarkBefore=false,_autoOpened=false,_branding=null;

function injectCSS(){
 if(document.getElementById('wa-desk-css'))return;
 var l=document.createElement('link');l.id='wa-desk-css';l.rel='stylesheet';
 l.href='/assets/css/member-wa-desktop.css?v=20260325h';document.head.appendChild(l);
 var l2=document.createElement('link');l2.id='wa-mob-css';l2.rel='stylesheet';
 l2.href='/assets/css/member-wa-mobile.css?v=20260325';document.head.appendChild(l2);
}
function forceLightMode(){_wasDarkBefore=document.body.classList.contains('dark');document.body.classList.remove('dark');document.documentElement.classList.remove('dark');}
function restoreDarkMode(){if(_wasDarkBefore){document.body.classList.add('dark');document.documentElement.classList.add('dark');}}

var svgChat='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>';
var svgGroup='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>';
var svgGlobe='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 014 10 15.3 15.3 0 01-4 10 15.3 15.3 0 01-4-10 15.3 15.3 0 014-10z"/></svg>';
var svgBook='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19.5A2.5 2.5 0 016.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 014 19.5v-15A2.5 2.5 0 016.5 2z"/></svg>';
var svgBot='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="11" width="18" height="10" rx="2"/><path d="M12 11V3"/><circle cx="12" cy="3" r="1"/><path d="M7 15h.01M17 15h.01M7 19h10"/></svg>';
var svgClock='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>';
var svgMedia='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>';
var svgGear='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83-2.83l.06-.06A1.65 1.65 0 004.68 15a1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 012.83-2.83l.06.06A1.65 1.65 0 009 4.68a1.65 1.65 0 001-1.51V3a2 2 0 014 0v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 2.83l-.06.06A1.65 1.65 0 0019.4 9a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z"/></svg>';
var svgSearch='<svg class="wa-search-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>';
/* Tab icons (smaller, for mobile bottom bar) */
var tChat='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:24px;height:24px"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>';
var tComm='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:24px;height:24px"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>';
var tCourse='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:24px;height:24px"><path d="M4 19.5A2.5 2.5 0 016.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 014 19.5v-15A2.5 2.5 0 016.5 2z"/></svg>';
var tMore='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:24px;height:24px"><circle cx="12" cy="12" r="1"/><circle cx="12" cy="5" r="1"/><circle cx="12" cy="19" r="1"/></svg>';

var NAV=[
 {id:'community',ico:svgGroup,label:'Community'},
 {id:'chats',ico:svgChat,label:'Chats'},
 {id:'channels',ico:svgGlobe,label:'Kan\u00e4le'},
 {id:'courses',ico:svgBook,label:'Kurse'},
 {id:'coach',ico:svgBot,label:'Coach'},
 {id:'feed',ico:svgClock,label:'Updates'},
 {id:'media',ico:svgMedia,label:'Medien'},
];

Router.add('/dashboard',async function(_,el){
 injectCSS();Layout.setTitle('');forceLightMode();_autoOpened=false;
 var sb=document.querySelector('.sidebar');if(sb)sb.style.display='none';
 var tb=document.querySelector('.topbar');if(tb)tb.style.display='none';
 var pc=document.getElementById('page-content');if(pc)pc.style.padding='0';
 var fw=document.getElementById('ba-feature-wrap');if(fw)fw.style.display='none';
 var bt=document.querySelector('.bubble-toggle');
 if(bt){bt.style.display='';bt.style.background='#fff';bt.style.color='#111';bt.style.boxShadow='0 2px 12px rgba(0,0,0,.12)';bt.style.border='1px solid #e2e8f0';}

 try{var bd=await API.get('/webapp/branding');_branding=bd?.branding||bd;}catch(e){_branding=null;}
 var logo=_branding?.logo_url||'',bname=_branding?.name||'Community';
 var u=State.user,ini=H.initials(u);
 var avHtml=u?.avatar_url?'<img class="wa-rb-av" src="'+H.esc(u.avatar_url)+'">':'<span style="width:32px;height:32px;border-radius:50%;background:#dfe5e7;color:#54656f;display:inline-flex;align-items:center;justify-content:center;font-size:12px;font-weight:700">'+ini+'</span>';

 el.innerHTML='<div class="wa-shell" id="wa-shell"><div class="wa-rail"><div class="wa-rail-top">'+
  NAV.map(function(n){return '<button class="wa-rb'+(n.id===SEC?' active':'')+'" data-s="'+n.id+'" title="'+n.label+'">'+n.ico+'</button>';}).join('')+
  '</div><div class="wa-rail-bot"><button class="wa-rb" data-s="settings" title="Einstellungen">'+svgGear+'</button><button class="wa-rb" id="wa-prof" title="Profil">'+avHtml+'</button></div></div>'+
  '<div class="wa-list" id="wa-list"><div class="wa-lh"><h2 id="wa-lh-title">'+H.esc(bname)+'</h2><div class="wa-lh-btns"><button id="wa-menu-btn" title="Men\u00fc"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px"><circle cx="12" cy="5" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="12" cy="19" r="1"/></svg></button></div></div>'+
  '<div class="wa-search"><div class="wa-search-wrap">'+svgSearch+'<input id="wa-search" placeholder="Suchen oder neuen Chat beginnen"></div></div>'+
  '<div class="wa-filters" id="wa-filters"></div><div class="wa-items" id="wa-items"></div></div>'+
  '<div class="wa-ct" id="wa-ct"><div class="wa-welcome" id="wa-welcome"><div class="wa-welcome-ico">'+(logo?'<img src="'+H.esc(logo)+'" style="width:80px;border-radius:20px">':'&#128172;')+'</div><h3>'+H.esc(bname)+'</h3><p>W&auml;hle eine Community oder starte einen Chat.</p></div></div>'+
  /* Mobile bottom tabs — WhatsApp style with SVG icons */
  '<div class="wa-mob-tabs" id="wa-mob-tabs">'+
   '<button data-s="chats" class="active"><span>'+tChat+'</span>Chats</button>'+
   '<button data-s="feed"><span>'+tCourse+'</span>Aktuelles</button>'+
   '<button data-s="community"><span>'+tComm+'</span>Community</button>'+
   '<button data-s="settings"><span>'+tMore+'</span>Mehr</button>'+
  '</div>'+
  /* FAB button for mobile */
  '<button class="wa-fab" id="wa-fab" title="Neuer Chat">+</button>'+
 '</div>';
 bindEvents();switchSection('community',true);
},{auth:true});

function bindEvents(){
 document.querySelectorAll('.wa-rb[data-s],.wa-mob-tabs button[data-s]').forEach(function(b){b.addEventListener('click',function(){switchSection(b.dataset.s);});});
 document.getElementById('wa-prof')?.addEventListener('click',function(){Router.navigate('/profile');});
 document.getElementById('wa-search')?.addEventListener('input',function(e){filterItems(e.target.value);});
 /* FAB button → open plus menu */
 document.getElementById('wa-fab')?.addEventListener('click',function(){
  var btn=document.getElementById('wa-menu-btn');if(btn)btn.click();
 });
}

function switchSection(s,isInit){
 SEC=s;SEL=null;_filter='all';
 document.querySelectorAll('.wa-rb[data-s]').forEach(function(b){b.classList.toggle('active',b.dataset.s===s);});
 document.querySelectorAll('.wa-mob-tabs button').forEach(function(b){b.classList.toggle('active',b.dataset.s===s);});
 var titles={community:'Community',chats:'Chats',channels:'Kan\u00e4le',courses:'Kurse',coach:'KI-Coach',feed:'Aktuelles',media:'Medien',settings:'Einstellungen'};
 var t=document.getElementById('wa-lh-title');if(t)t.textContent=titles[s]||s;
 if(s==='media')return;
 renderFilters();loadSection(s,!!isInit);
 if(!isInit){showWelcome();document.getElementById('wa-shell')?.classList.remove('wa-show-ct');}
}

function renderFilters(){var fl=document.getElementById('wa-filters');if(!fl)return;var fMap={community:[['all','Alle'],['joined','Beigetreten'],['discover','Entdecken']],chats:[['all','Alle'],['unread','Ungelesen'],['groups','Gruppen']],channels:[],courses:[['all','Alle'],['progress','Gestartet'],['new','Neu']],feed:[],coach:[],settings:[]};var items=fMap[SEC]||[];if(!items.length){fl.innerHTML='';return;}fl.innerHTML=items.map(function(f){return '<button class="wa-fb'+(f[0]===_filter?' active':'')+'" data-f="'+f[0]+'">'+f[1]+'</button>';}).join('');fl.querySelectorAll('.wa-fb').forEach(function(b){b.addEventListener('click',function(){_filter=b.dataset.f;fl.querySelectorAll('.wa-fb').forEach(function(x){x.classList.toggle('active',x.dataset.f===_filter);});renderItems();});});}

async function loadSection(s,isInit){var box=document.getElementById('wa-items');if(!box)return;box.innerHTML='<div class="wa-empty">Lade...</div>';try{if(s==='community'){var r=null;try{r=await API.get('/hub/communities');}catch(e){}ITEMS.joined=(r&&r.communities)?r.communities:[];if(!ITEMS.joined.length&&_branding){ITEMS.joined=[{webapp_id:_branding.webapp_id||0,name:_branding.name||'Community',logo_url:_branding.logo_url,primary_color:_branding.primary_color||'#00a884',member_count:0}];}var r2=null;try{r2=await API.get('/hub/discover');}catch(e){}ITEMS.discover=(r2&&r2.communities)?r2.communities:[];}else if(s==='chats'){var r=await API.get('/hub/channels');ITEMS.chats=(r?.channels||[]);var r2=await API.get('/chat-rooms');ITEMS.rooms=(r2?.rooms||r2||[]);}else if(s==='channels'){var r=await API.get('/spaces');ITEMS.spaces=(r?.spaces||r||[]);}else if(s==='courses'){var r=await API.get('/courses');ITEMS.courses=(r?.courses||[]);}else if(s==='feed'){var r=await API.get('/feed?limit=30');ITEMS.feed=(r?.posts||[]);}else if(s==='coach'){ITEMS.coach=true;}else if(s==='settings'){ITEMS.settings=true;}}catch(e){}renderItems();if(isInit&&!_autoOpened){_autoOpened=true;autoOpenCommunity();}}

function autoOpenCommunity(){var joined=ITEMS.joined||[];if(!joined.length)return;var target=joined[0];try{var lastId=localStorage.getItem('gl_last_community');if(lastId){var f=joined.find(function(c){return''+c.webapp_id===lastId;});if(f)target=f;}}catch(e){}setTimeout(function(){selectItem('com-'+target.webapp_id,{id:'com-'+target.webapp_id,type:'community',name:target.name,raw:target});},200);}

function renderItems(){var box=document.getElementById('wa-items');if(!box)return;if(SEC==='community')renderCommunities(box);else if(SEC==='chats')renderChats(box);else if(SEC==='channels')renderChannels(box);else if(SEC==='courses')renderCourses(box);else if(SEC==='coach')renderCoachList(box);else if(SEC==='feed')renderFeed(box);else if(SEC==='settings')renderSettings(box);}

function renderCommunities(box){var joined=ITEMS.joined||[],discover=ITEMS.discover||[];if(_filter==='joined')discover=[];else if(_filter==='discover')joined=[];var html='';if(joined.length){html+='<div class="wa-com-label">Deine Communities</div>';joined.forEach(function(c){var col=c.primary_color||'#00a884',ini=(c.name||'?')[0].toUpperCase();html+='<div class="wa-it wa-com-joined" data-id="com-'+c.webapp_id+'" style="border-left-color:'+col+'"><div class="wa-com-av" style="background:'+col+'18">'+(c.logo_url?'<img src="'+H.esc(c.logo_url)+'">':'<span style="color:'+col+'">'+ini+'</span>')+'</div><div class="wa-it-info"><div class="wa-it-name">'+H.esc(c.name)+'</div><div class="wa-com-members">'+(c.member_count||0)+' Mitglieder</div></div>'+(c.unread_count?'<span class="wa-badge">'+c.unread_count+'</span>':'')+'</div>';});}if(discover.length){html+='<div class="wa-com-label">Entdecken</div>';discover.forEach(function(c){var col=c.primary_color||'#54656f',ini=(c.name||'?')[0].toUpperCase();html+='<div class="wa-it" data-disco="'+c.webapp_id+'"><div class="wa-com-av" style="background:'+col+'12">'+(c.logo_url?'<img src="'+H.esc(c.logo_url)+'">':'<span style="color:'+col+'">'+ini+'</span>')+'</div><div class="wa-it-info"><div class="wa-it-name">'+H.esc(c.name)+'</div><div class="wa-com-members">'+(c.member_count||0)+' Mitglieder'+(c.niche?' &middot; '+H.esc(c.niche):'')+'</div></div><button class="wa-com-join" data-wid="'+c.webapp_id+'">Beitreten</button></div>';});}if(!html)html='<div class="wa-empty">Keine Communities</div>';box.innerHTML=html;box.querySelectorAll('.wa-it[data-id]').forEach(function(el){el.addEventListener('click',function(){var wid=el.dataset.id.replace('com-',''),c=(ITEMS.joined||[]).find(function(x){return''+x.webapp_id===wid;});if(c)selectItem(el.dataset.id,{id:el.dataset.id,type:'community',name:c.name,raw:c});});});box.querySelectorAll('.wa-com-join').forEach(function(btn){btn.addEventListener('click',async function(e){e.stopPropagation();btn.disabled=true;btn.textContent='...';try{await API.post('/hub/join/'+btn.dataset.wid);Toast.success('Willkommen!');loadSection('community');}catch(er){btn.disabled=false;btn.textContent='Beitreten';}});});}
function renderChats(box){var all=buildChatList();if(_filter==='unread')all=all.filter(function(x){return x.unread>0;});else if(_filter==='groups')all=all.filter(function(x){return x.type==='room';});if(!all.length){box.innerHTML='<div class="wa-empty">Keine Chats</div>';return;}box.innerHTML=all.map(chatItemHtml).join('');bindChatClicks(box,all);}
function renderChannels(box){var all=(ITEMS.spaces||[]).map(function(s){return{id:'sp-'+s.id,type:'space',name:s.name||'Space',msg:s.description?H.truncate(s.description,50):'',time:null,unread:0,ico:'&#127760;',raw:s};});if(!all.length){box.innerHTML='<div class="wa-empty">Keine Kan&auml;le</div>';return;}box.innerHTML=all.map(function(c){return'<div class="wa-it" data-id="'+c.id+'"><div class="wa-it-av" style="border-radius:12px">'+c.ico+'</div><div class="wa-it-info"><div class="wa-it-name">'+H.esc(c.name)+'</div><div class="wa-it-msg">'+H.esc(c.msg)+'</div></div></div>';}).join('');bindChatClicks(box,all);}
function renderFeed(box){var posts=ITEMS.feed||[];if(!posts.length){box.innerHTML='<div class="wa-empty">Keine Updates</div>';return;}var all=posts.map(function(p){return{id:'fp-'+p.id,type:'feed',name:H.fullName(p)||'Mitglied',msg:H.truncate(p.content,60),time:p.created_at,unread:0,avatar:p.avatar_url,ico:'&#128172;',raw:p};});box.innerHTML=all.map(chatItemHtml).join('');bindChatClicks(box,all);}
function renderCourses(box){var courses=ITEMS.courses||[];if(_filter==='progress')courses=courses.filter(function(c){return(c.progress_pct||0)>0;});else if(_filter==='new')courses=courses.filter(function(c){return(c.progress_pct||0)===0;});if(!courses.length){box.innerHTML='<div class="wa-empty">Keine Kurse</div>';return;}box.innerHTML=courses.map(function(c){var p=c.progress_pct||0;return'<div class="wa-it" data-id="cr-'+c.id+'"><div class="wa-it-av" style="border-radius:10px">'+(c.thumbnail_url?'<img src="'+H.esc(c.thumbnail_url)+'" style="border-radius:10px">':'&#128218;')+'</div><div class="wa-it-info"><div class="wa-it-name">'+H.esc(c.title||'Kurs')+'</div><div class="wa-it-msg">'+(c.video_count||0)+' Videos'+(p?' - '+p+'%':'')+'</div>'+(p?'<div class="wa-pbar" style="background:rgba(0,168,132,.15)"><div style="height:4px;width:'+p+'%;background:#00a884;border-radius:2px"></div></div>':'')+'</div></div>';}).join('');var allC=courses.map(function(c){return{id:'cr-'+c.id,type:'course',name:c.title,raw:c};});bindChatClicks(box,allC);}
function renderCoachList(box){var cn=(State.branding||{}).agent_name||'KI-Coach';var chips=['Was soll ich heute tun?','Fasse meinen Fortschritt zusammen','Zeig mir meine Credits'];box.innerHTML='<div style="padding:20px;text-align:center"><div style="width:64px;height:64px;border-radius:50%;background:linear-gradient(135deg,#00a884,#005c4b);display:flex;align-items:center;justify-content:center;font-size:28px;margin:0 auto 10px">&#129302;</div><div style="font-weight:700;font-size:16px;margin-bottom:12px">'+H.esc(cn)+'</div>'+chips.map(function(q){return'<div class="wa-it" data-coach="'+H.esc(q)+'" style="border-radius:10px;margin-bottom:4px"><div class="wa-it-av" style="width:36px;height:36px;font-size:16px">&#128172;</div><div class="wa-it-info"><div class="wa-it-name" style="font-size:14px;font-weight:400">'+H.esc(q)+'</div></div></div>';}).join('')+'</div>';box.querySelectorAll('[data-coach]').forEach(function(el){el.addEventListener('click',function(){openCoachChat(el.dataset.coach);});});}
function renderSettings(box){var u=State.user;API.get('/credits/balance').then(function(r){var el=document.querySelector('[data-set="credits"] .wa-it-msg');if(el)el.textContent=(r?.balance??0)+' Credits';}).catch(function(){});box.innerHTML=[{ico:'&#128100;',name:H.fullName(u),sub:u?.email||'',nav:'/profile'},{ico:'&#128176;',name:'Credits',sub:'Lade...',set:'credits',nav:'/credits'},{ico:'&#128247;',name:'Medien',sub:'Deine Uploads',act:'media'},{ico:'&#127775;',name:'Gamification',sub:'Punkte',nav:'/rewards'},{ico:'&#128279;',name:'Affiliate',sub:'Empfehlungen',nav:'/affiliate'},{ico:'&#128222;',name:'Support',sub:'Tickets',nav:'/support'},{ico:'&#128721;',name:'Abmelden',act:'logout'}].map(function(s){return'<div class="wa-settings-item'+(s.act==='logout'?' wa-logout':'')+'" '+(s.nav?'data-nav="'+s.nav+'"':'')+(s.act?'data-act="'+s.act+'"':'')+(s.set?' data-set="'+s.set+'"':'')+'><div style="font-size:22px;width:36px;text-align:center">'+s.ico+'</div><div><div style="font-weight:600;font-size:15px">'+H.esc(s.name)+'</div>'+(s.sub?'<div class="wa-it-msg">'+H.esc(s.sub)+'</div>':'')+'</div></div>';}).join('');box.querySelectorAll('[data-nav]').forEach(function(el){el.addEventListener('click',function(){Router.navigate(el.dataset.nav);});});box.querySelector('[data-act="logout"]')?.addEventListener('click',function(){Auth.logout();});box.querySelector('[data-act="media"]')?.addEventListener('click',function(){switchSection('media');});}

function buildChatList(){var all=[];(ITEMS.chats||[]).forEach(function(c){all.push({id:'ch-'+c.id,type:'channel',name:c.name||'Chat',msg:c.last_message||'',time:c.last_message_at,unread:c.unread_count||0,avatar:c.partner_avatar,ico:'&#128172;',raw:c});});(ITEMS.rooms||[]).forEach(function(r){all.push({id:'rm-'+r.id,type:'room',name:r.name||'Raum',msg:r.last_message||'',time:r.last_message_at||r.updated_at,unread:r.unread_count||0,avatar:r.avatar_url,ico:'&#128101;',raw:r});});all.sort(function(a,b){return new Date(b.time||0)-new Date(a.time||0);});return all;}
function chatItemHtml(c){return'<div class="wa-it" data-id="'+c.id+'"><div class="wa-it-av">'+(c.avatar?'<img src="'+H.esc(c.avatar)+'">':c.ico)+'</div><div class="wa-it-info"><div class="wa-it-row"><span class="wa-it-name">'+H.esc(c.name)+'</span>'+(c.time?'<span class="wa-it-time">'+H.ago(c.time)+'</span>':'')+'</div><div class="wa-it-row"><span class="wa-it-msg">'+H.esc(H.truncate(c.msg,50))+'</span>'+(c.unread?'<span class="wa-badge">'+c.unread+'</span>':'')+'</div></div></div>';}
function bindChatClicks(box,all){box.querySelectorAll('.wa-it[data-id]').forEach(function(el){el.addEventListener('click',function(){var item=all.find(function(x){return x.id===el.dataset.id;});if(item)selectItem(el.dataset.id,item);});});}
function selectItem(id,item){SEL=item;document.querySelectorAll('#wa-items .wa-it').forEach(function(el){el.classList.toggle('active',el.dataset.id===id);});document.getElementById('wa-shell')?.classList.add('wa-show-ct');if(item.type==='community')try{localStorage.setItem('gl_last_community',''+item.raw.webapp_id);}catch(e){}if(typeof WaContent!=='undefined')WaContent.open(item);}
function openCoachChat(msg){SEL={type:'coach',msg:msg};document.getElementById('wa-shell')?.classList.add('wa-show-ct');if(typeof WaContent!=='undefined')WaContent.openCoach(msg);}
function showWelcome(){var ct=document.getElementById('wa-ct');if(!ct)return;ct.innerHTML='<div class="wa-welcome" id="wa-welcome"><div class="wa-welcome-ico">&#128172;</div><h3>Glulando</h3><p>W&auml;hle eine Community oder starte einen Chat.</p></div>';}
function filterItems(q){if(!q){renderItems();return;}q=q.toLowerCase();document.querySelectorAll('#wa-items .wa-it').forEach(function(el){var name=el.querySelector('.wa-it-name');el.style.display=name&&name.textContent.toLowerCase().includes(q)?'':'none';});}

var _wasDash=false;setInterval(function(){var on=location.pathname==='/dashboard';if(!on&&_wasDash){restoreDarkMode();['sidebar','topbar'].forEach(function(c){var e=document.querySelector('.'+c);if(e)e.style.display='';});var pc=document.getElementById('page-content');if(pc)pc.style.padding='';var fw=document.getElementById('ba-feature-wrap');if(fw)fw.style.display='';var bt=document.querySelector('.bubble-toggle');if(bt){bt.style.background='';bt.style.color='';bt.style.boxShadow='';bt.style.border='';}/* Remove FAB */var fab=document.getElementById('wa-fab');if(fab)fab.remove();}_wasDash=on;},400);

var _waitBA=setInterval(function(){if(typeof BubbleAgent==='undefined')return;clearInterval(_waitBA);var _o=BubbleAgent.isHomePage;BubbleAgent.isHomePage=function(){if(location.pathname==='/dashboard')return false;return _o.call(this);};},50);
window.WaDash={switchSection:switchSection,selectItem:selectItem};
})();
