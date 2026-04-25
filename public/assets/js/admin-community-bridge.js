/**
 * admin-community-bridge.js v1.4
 * v1.4: REMOVED Hint-Banner auf /admin/landing-pages (Conversion-Tipps aus der Community)
 * v1.3: REMOVED Hint-Banner auf /admin/courses (Tutorial: So erstellst du deinen ersten Kurs)
 * v1.2: FIX post click → /posts/:id, "Alle" → /dashboard
 * v1.1: FIX author name from p.author.name, likes from p.likes_count
 * 1) Switch-Button im Rail: "Zur Community"
 * 2) Community-Posts-Widget auf /admin/home (3 neueste Posts)
 * 3) Deep-Link Hints auf Admin-Seiten
 */
(function(){
'use strict';

// ── 1. SWITCH BUTTON IM RAIL ──
function injectSwitchBtn(){
 if(document.getElementById('ar-switch-btn'))return;
 var bot=document.querySelector('#admin-rail .ar-bot');
 if(!bot)return;
 var btn=document.createElement('button');
 btn.id='ar-switch-btn';
 btn.className='ar-btn';
 btn.title='Zur Community wechseln';
 btn.innerHTML='<span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg></span>';
 btn.style.cssText='position:relative;margin-bottom:4px';
 var badge=document.createElement('span');
 badge.id='ar-switch-badge';
 badge.style.cssText='display:none;position:absolute;top:4px;right:4px;min-width:14px;height:14px;border-radius:7px;background:#ef4444;color:#fff;font-size:9px;font-weight:700;text-align:center;line-height:14px;padding:0 3px';
 btn.appendChild(badge);
 var prof=document.getElementById('ar-prof');
 if(prof)bot.insertBefore(btn,prof);
 else bot.prepend(btn);
 btn.addEventListener('click',function(){
  if(typeof Router!=='undefined')Router.navigate('/dashboard');
 });
 fetchUnreadCount();
}

async function fetchUnreadCount(){
 try{
  var d=await API.get('/feed/unread-count');
  var badge=document.getElementById('ar-switch-badge');
  if(!badge)return;
  var c=d?.unread_count||0;
  if(c>0){badge.textContent=c>99?'99+':c;badge.style.display='block';}
  else badge.style.display='none';
 }catch(e){}
}

// ── 2. COMMUNITY POSTS WIDGET ──
function injectPostsWidget(){
 var side=document.querySelector('.ask-side');
 if(!side||document.getElementById('ask-posts-widget'))return;
 var box=document.createElement('div');
 box.id='ask-posts-widget';
 box.className='ask-box';
 box.innerHTML='<div class="ask-bh"><span>\uD83D\uDCAC Community Feed</span><a href="#" class="acb-link" id="acb-feed-link">Alle &rarr;</a></div><div class="ask-bp" id="acb-posts-body"><div style="text-align:center;padding:8px;color:#94a3b8;font-size:12px">Lade...</div></div>';
 var coms=document.getElementById('ask-coms');
 if(coms&&coms.nextSibling)side.insertBefore(box,coms.nextSibling);
 else side.appendChild(box);
 document.getElementById('acb-feed-link')?.addEventListener('click',function(e){
  e.preventDefault();Router.navigate('/dashboard');
 });
 loadPosts();
}

async function loadPosts(){
 var el=document.getElementById('acb-posts-body');
 if(!el)return;
 try{
  var d=await API.get('/feed?limit=3');
  var posts=d?.posts||d?.data||[];
  if(!posts.length){
   el.innerHTML='<div style="text-align:center;padding:12px;color:#94a3b8;font-size:12px">Noch keine Beitr\u00e4ge</div>';
   return;
  }
  el.innerHTML=posts.map(function(p){
   var name=(p.author&&p.author.name)||p.author_name||p.user_name||'Unbekannt';
   var avatar=(p.author&&p.author.avatar)||p.author_avatar||null;
   var ini=name.charAt(0).toUpperCase();
   var ago=typeof H!=='undefined'&&H.ago?H.ago(p.created_at):'';
   var txt=(p.content||p.body||'').replace(/<[^>]*>/g,'');
   var preview=txt.length>80?txt.substring(0,80)+'...':txt;
   var likes=p.likes_count||p.like_count||0;
   var comments=p.comments_count||p.comment_count||0;
   var avHtml=avatar
    ?'<img src="'+H.esc(avatar)+'" class="acb-post-av" style="object-fit:cover" onerror="this.outerHTML=\'<div class=acb-post-av style=background:'+randColor(name)+'>'+H.esc(ini)+'</div>\'">'
    :'<div class="acb-post-av" style="background:'+randColor(name)+'">'+H.esc(ini)+'</div>';
   return '<div class="acb-post" data-id="'+p.id+'">'+
    '<div class="acb-post-head">'+avHtml+
     '<div style="flex:1;min-width:0">'+
      '<div class="acb-post-name">'+H.esc(name)+'</div>'+
      '<div class="acb-post-time">'+ago+'</div>'+
     '</div>'+
    '</div>'+
    '<div class="acb-post-text">'+H.esc(preview)+'</div>'+
    '<div class="acb-post-stats">'+
     '<span>\u2764\uFE0F '+likes+'</span>'+
     '<span>\uD83D\uDCAC '+comments+'</span>'+
    '</div>'+
   '</div>';
  }).join('');
  el.querySelectorAll('.acb-post').forEach(function(p){
   p.addEventListener('click',function(){
    Router.navigate('/posts/'+p.dataset.id);
   });
  });
 }catch(e){
  el.innerHTML='<div style="color:#94a3b8;font-size:12px;padding:8px">Feed nicht verf\u00fcgbar</div>';
 }
}

function randColor(name){
 var colors=['#6366f1','#0ea5e9','#10b981','#f59e0b','#ef4444','#8b5cf6','#ec4899','#14b8a6'];
 var h=0;for(var i=0;i<name.length;i++)h=name.charCodeAt(i)+((h<<5)-h);
 return colors[Math.abs(h)%colors.length];
}

// ── 3. DEEP-LINK HINTS ──
// v1.4: '/admin/landing-pages' Eintrag entfernt - Conversion-Tipps Banner war redundant
// v1.3: '/admin/courses' Eintrag entfernt - Tutorial-Banner war doppelt mit Erklärvideo-Banner
var HINTS={
 '/admin/funnels':{text:'Funnel-Strategien aus der Community',link:'/dashboard',icon:'\uD83D\uDD17'},
 '/admin/contentflow':{text:'Content-Ideen aus deiner Community',link:'/dashboard',icon:'\uD83D\uDCA1'},
 '/admin/content':{text:'Content-Ideen aus deiner Community',link:'/dashboard',icon:'\uD83D\uDCA1'}
};

function injectHint(){
 var p=location.pathname;
 var hint=HINTS[p];
 if(!hint||document.getElementById('acb-hint'))return;
 var pc=document.querySelector('.page-content')||document.querySelector('#page-content');
 if(!pc)return;
 var bar=document.createElement('div');
 bar.id='acb-hint';
 bar.className='acb-hint';
 bar.innerHTML='<span>'+hint.icon+' '+hint.text+'</span><a href="#" class="acb-hint-link">Ansehen &rarr;</a>';
 pc.prepend(bar);
 bar.querySelector('.acb-hint-link')?.addEventListener('click',function(e){
  e.preventDefault();Router.navigate(hint.link);
 });
}

// ── CSS ──
function injectCSS(){
 if(document.getElementById('acb-css'))return;
 var s=document.createElement('style');s.id='acb-css';
 s.textContent=[
  '.acb-link{font-size:11px;color:#1E40AF;text-decoration:none;font-weight:500}',
  '.acb-link:hover{text-decoration:underline}',
  '.acb-post{padding:10px 0;border-bottom:1px solid #f1f5f9;cursor:pointer;transition:background .1s}',
  '.acb-post:last-child{border-bottom:none}',
  '.acb-post:hover{background:#f8fafc;border-radius:8px;margin:0 -8px;padding:10px 8px}',
  '.acb-post-head{display:flex;align-items:center;gap:8px;margin-bottom:6px}',
  '.acb-post-av{width:28px;height:28px;border-radius:50%;color:#fff;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;flex-shrink:0}',
  '.acb-post-name{font-size:12px;font-weight:600;color:#334155}',
  '.acb-post-time{font-size:10px;color:#94a3b8}',
  '.acb-post-text{font-size:12px;color:#64748b;line-height:1.4;margin-bottom:6px}',
  '.acb-post-stats{display:flex;gap:12px;font-size:11px;color:#94a3b8}',
  '.acb-hint{display:flex;align-items:center;justify-content:space-between;padding:10px 16px;margin:0 0 12px;background:linear-gradient(135deg,#eef2ff,#f0fdf4);border:1px solid #c7d2fe;border-radius:10px;font-size:12px;color:#4338ca}',
  '.acb-hint-link{font-size:12px;color:#1E40AF;text-decoration:none;font-weight:600;white-space:nowrap;margin-left:12px}',
  '.acb-hint-link:hover{text-decoration:underline}',
  '@media(max-width:768px){.acb-hint{flex-direction:column;gap:6px;text-align:center}.acb-hint-link{margin-left:0}}'
 ].join('\n');
 document.head.appendChild(s);
}

// ── INIT ──
function init(){
 injectCSS();
 if(location.pathname==='/admin/home'||location.pathname==='/admin'){
  setTimeout(injectPostsWidget,200);
 }
 if(document.getElementById('admin-rail')){
  injectSwitchBtn();
 }
 injectHint();
}

var _p=setInterval(function(){
 if(typeof Router==='undefined'||typeof API==='undefined')return;
 clearInterval(_p);
 var _o=Router.resolve.bind(Router);
 Router.resolve=async function(){
  await _o();
  var oh=document.getElementById('acb-hint');if(oh)oh.remove();
  setTimeout(init,150);
 };
 setTimeout(init,200);
},80);

setInterval(function(){
 if(document.getElementById('ar-switch-badge'))fetchUnreadCount();
},120000);
})();
