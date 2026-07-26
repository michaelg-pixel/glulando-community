/**
 * member-notification-bell.js v1.1
 * Glocken-/In-App-Benachrichtigungen für Member (kein Push, kein Opt-in nötig).
 * - Festes Glocken-Icon oben rechts, LINKS neben dem DM-Icon (#gl-dm-hdr).
 * - Badge zeigt ungelesene Anzahl (/notifications/unread-count, alle 30s).
 * - Klick öffnet Dropdown mit den letzten 6 Benachrichtigungen.
 * - Item-Klick: als gelesen markieren + zum verknüpften Link navigieren.
 * - "Alle gelesen"-Button.
 * - Hüpf-Animation, wenn eine NEUE Benachrichtigung reinkommt (Unread steigt).
 * Nur für Member auf /dashboard sichtbar (analog member-dm-header-icon.js).
 *
 * v1.1 (2026-07-26): Post-Benachrichtigungen öffnen den Beitrag jetzt DIREKT
 *   im Feed (Scroll + Highlight) statt in einer separaten Detail-Ansicht.
 *   - Link wird normalisiert: "/posts/{id}" und "?openPost={id}" -> Post-ID.
 *   - Auf /dashboard: Query-Param setzen + community-wa-open-post-from-url.js
 *     erneut ausführen (gleiches Muster wie community-wa-sw-open-url-patch.js).
 *     Kein Full-Reload, kein Kontextverlust.
 *   - Guard (__glOpenPostGuard) wird zurückgesetzt, damit derselbe Post auch
 *     mehrfach hintereinander geöffnet werden kann.
 *   - Andere Links (z.B. /rewards) laufen unverändert über den Router.
 *
 * Nutzt die bereits existierende NotificationController-API:
 *   GET   /notifications?limit=6        -> { notifications: [...] }
 *   GET   /notifications/unread-count   -> { unread: N }
 *   PATCH /notifications/{id}/read
 *   POST  /notifications/read-all
 */
(function(){
if(window.__glMemberBellLoaded)return;
window.__glMemberBellLoaded=true;

/* ─── CSS ─── */
var sty=document.createElement('style');
sty.textContent=`
#gl-mbell{position:fixed;top:8px;right:150px;z-index:9000;width:38px;height:38px;border-radius:50%;
 background:#fff;border:1px solid #e5e7eb;display:none;align-items:center;justify-content:center;
 cursor:pointer;box-shadow:0 2px 8px rgba(0,0,0,.08);transition:transform .15s}
.dark #gl-mbell{background:#1e293b;border-color:#334155}
#gl-mbell:hover{transform:scale(1.08)}
#gl-mbell svg{width:20px;height:20px;stroke:#475569;fill:none}
.dark #gl-mbell svg{stroke:#cbd5e1}
#gl-mbell-badge{position:absolute;top:-4px;right:-4px;min-width:18px;height:18px;border-radius:9px;
 background:#ef4444;color:#fff;font-size:11px;font-weight:700;display:none;align-items:center;
 justify-content:center;padding:0 5px;border:2px solid #fff;box-sizing:border-box;line-height:1}
.dark #gl-mbell-badge{border-color:#1e293b}
#gl-mbell.gl-bounce{animation:glBellBounce .6s ease 2}
@keyframes glBellBounce{0%,100%{transform:translateY(0)}25%{transform:translateY(-7px)}50%{transform:translateY(0)}75%{transform:translateY(-4px)}}
#gl-mbell-drop{position:fixed;top:54px;right:12px;width:330px;max-width:calc(100vw - 24px);
 background:#fff;border:1px solid #e2e8f0;border-radius:14px;box-shadow:0 12px 40px rgba(0,0,0,.16);
 z-index:9001;overflow:hidden;display:none}
.dark #gl-mbell-drop{background:#1e293b;border-color:#334155}
#gl-mbell-drop .gl-mb-head{display:flex;justify-content:space-between;align-items:center;
 padding:13px 16px;border-bottom:1px solid #f1f5f9;font-weight:700;font-size:14px;color:#1e293b}
.dark #gl-mbell-drop .gl-mb-head{color:#f1f5f9;border-color:#334155}
.gl-mb-readall{background:none;border:none;color:#1E40AF;font-size:12px;cursor:pointer;font-weight:600;padding:0}
.gl-mb-readall:hover{text-decoration:underline}
.gl-mb-list{max-height:62vh;overflow-y:auto}
.gl-mb-item{display:flex;gap:10px;padding:11px 16px;cursor:pointer;transition:background .1s;
 border-bottom:1px solid #f1f5f9}
.dark .gl-mb-item{border-color:#273449}
.gl-mb-item:hover{background:rgba(0,0,0,.03)}
.dark .gl-mb-item:hover{background:rgba(255,255,255,.04)}
.gl-mb-item.read{opacity:.5}
.gl-mb-item:last-child{border-bottom:none}
.gl-mb-ic{font-size:18px;flex-shrink:0;width:26px;text-align:center;line-height:24px}
.gl-mb-bd{flex:1;min-width:0}
.gl-mb-ti{font-size:13px;font-weight:600;color:#1e293b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.dark .gl-mb-ti{color:#e2e8f0}
.gl-mb-ms{font-size:12px;color:#94a3b8;margin-top:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.gl-mb-tm{font-size:11px;color:#b6c0cc;white-space:nowrap;flex-shrink:0;padding-top:1px}
.gl-mb-empty{padding:28px 16px;text-align:center;color:#94a3b8;font-size:13px}
@media(max-width:768px){#gl-mbell{right:156px;width:34px;height:34px}#gl-mbell svg{width:18px;height:18px}
 #gl-mbell-drop{top:50px;right:8px;width:calc(100vw - 16px)}}
`;
document.head.appendChild(sty);

var TYPE_ICONS={
 new_post:'\u{1F4DD}',community_post:'\u{1F4DD}',comment_on_post:'\u{1F4AC}',
 reply_to_comment:'\u{1F4AC}',coach_reply:'\u{1F916}',coach_welcome_dm:'\u{1F44B}',
 coach_dm_priority:'\u{1F916}',private_coach:'\u{1F916}',winback_dm:'\u{1F4A1}',
 achievement:'\u{1F3C6}',level_up:'\u2B50',gamification_points:'\u2728',
 super_like:'\u2764\uFE0F',group_invite:'\u{1F465}',group_coaching_scheduled:'\u{1F4C5}',
 nurture:'\u{1F4A1}',re_engagement:'\u{1F44B}',support_escalation:'\u{1F198}'
};

function isMember(){
 var r=(typeof State!=='undefined'&&State.user&&State.user.role)||'';
 return r&&r!=='admin'&&r!=='superadmin';
}
function esc(s){return (typeof H!=='undefined'&&H.esc)?H.esc(s||''):String(s||'').replace(/[<>&]/g,'');}
function trunc(s,n){s=String(s||'');return s.length>n?s.slice(0,n-1)+'\u2026':s;}
function ago(ts){
 if(typeof H!=='undefined'&&H.ago)return H.ago(ts);
 try{var d=Math.floor((Date.now()-new Date(ts).getTime())/1000);
  if(d<60)return 'jetzt';if(d<3600)return Math.floor(d/60)+'m';
  if(d<86400)return Math.floor(d/3600)+'h';return Math.floor(d/86400)+'d';}catch(e){return '';}
}

/* ─── v1.1: Post-Deep-Link im Feed öffnen ─── */

/** Holt die Post-ID aus "/dashboard?openPost=12" ODER "/posts/12". */
function postIdFromLink(link){
 if(!link)return null;
 var s=String(link);
 var m=s.match(/[?&]openPost=(\d+)/)||s.match(/^\/posts\/(\d+)/);
 return m?m[1]:null;
}

/** Setzt einen Query-Param in die aktuelle URL (ohne Reload). */
function setParam(key,val){
 try{
  var u=new URL(location.href);
  u.searchParams.set(key,val);
  history.replaceState({},'',u.pathname+u.search+(u.hash||''));
 }catch(e){}
}

/** Lädt den vorhandenen Deep-Link-Handler erneut (Muster wie SW-Patch). */
function rerunOpenPostHandler(){
 try{
  var s=document.createElement('script');
  s.src='/assets/js/community-wa-open-post-from-url.js?t='+Date.now();
  s.async=false;
  s.onload=function(){try{s.remove();}catch(e){}};
  s.onerror=function(){try{s.remove();}catch(e){}};
  document.body.appendChild(s);
 }catch(e){}
}

/** Zentrale Navigation für Benachrichtigungs-Klicks. */
function goTo(link){
 var pid=postIdFromLink(link);
 if(!pid){
  if(link&&typeof Router!=='undefined'&&Router.navigate)Router.navigate(link);
  return;
 }
 if(location.pathname==='/dashboard'){
  setParam('openPost',pid);
  // Guard zurücksetzen -> derselbe Post kann erneut geöffnet werden
  try{if(window.__glOpenPostGuard)window.__glOpenPostGuard.pid=0;}catch(e){}
  rerunOpenPostHandler();
 }else{
  // Bell ist nur auf /dashboard sichtbar; Fallback mit Full-Load,
  // damit der Deep-Link-Handler sicher anläuft.
  location.href='/dashboard?openPost='+pid;
 }
}

var cached=[];
var _lastUnread=null;
var dropOpen=false;

function ensureBell(){
 if(document.getElementById('gl-mbell'))return document.getElementById('gl-mbell');
 var b=document.createElement('button');
 b.id='gl-mbell';
 b.title='Benachrichtigungen';
 b.setAttribute('aria-label','Benachrichtigungen');
 b.innerHTML='<svg viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'+
  '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/>'+
  '<path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>'+
  '<span id="gl-mbell-badge">0</span>';
 b.addEventListener('click',function(e){e.stopPropagation();toggleDrop();});
 document.body.appendChild(b);
 return b;
}

function toggleVisible(){
 var b=document.getElementById('gl-mbell');
 if(!b)return;
 var show=location.pathname==='/dashboard'&&isMember();
 b.style.display=show?'flex':'none';
 if(!show)closeDrop();
}

function dropHTML(){
 var head='<div class="gl-mb-head"><span>Benachrichtigungen</span>'+
  (cached.length?'<button class="gl-mb-readall" id="gl-mb-readall">Alle gelesen</button>':'')+'</div>';
 if(!cached.length){
  return head+'<div class="gl-mb-empty">Keine neuen Benachrichtigungen</div>';
 }
 var list=cached.slice(0,6).map(function(n){
  return '<div class="gl-mb-item '+(n.is_read?'read':'')+'" data-id="'+n.id+'" data-link="'+esc(n.link||'')+'">'+
   '<div class="gl-mb-ic">'+(TYPE_ICONS[n.type]||'\u{1F514}')+'</div>'+
   '<div class="gl-mb-bd"><div class="gl-mb-ti">'+esc(n.title||'')+'</div>'+
   '<div class="gl-mb-ms">'+esc(trunc(n.message||'',62))+'</div></div>'+
   '<div class="gl-mb-tm">'+ago(n.created_at)+'</div></div>';
 }).join('');
 return head+'<div class="gl-mb-list">'+list+'</div>';
}

function closeDrop(){
 var d=document.getElementById('gl-mbell-drop');
 if(d)d.remove();
 dropOpen=false;
}

function openDrop(){
 closeDrop();
 var d=document.createElement('div');
 d.id='gl-mbell-drop';
 d.innerHTML=dropHTML();
 d.style.display='block';
 document.body.appendChild(d);
 dropOpen=true;

 var ra=document.getElementById('gl-mb-readall');
 if(ra)ra.addEventListener('click',async function(e){
  e.stopPropagation();
  try{await API.post('/notifications/read-all');}catch(err){}
  cached.forEach(function(n){n.is_read=true;});
  _lastUnread=0;setBadge(0);closeDrop();
  if(typeof Toast!=='undefined'&&Toast.success)Toast.success('Alle als gelesen markiert');
 });

 d.querySelectorAll('.gl-mb-item').forEach(function(item){
  item.addEventListener('click',async function(){
   var id=item.dataset.id,link=item.dataset.link;
   try{await API.patch('/notifications/'+id+'/read');}catch(err){}
   var n=cached.find(function(x){return String(x.id)===String(id);});
   if(n&&!n.is_read){n.is_read=true;_lastUnread=Math.max(0,(_lastUnread||1)-1);setBadge(_lastUnread);}
   closeDrop();
   goTo(link);
  });
 });
}

function toggleDrop(){
 if(dropOpen){closeDrop();return;}
 openDrop();
}

function setBadge(c){
 var badge=document.getElementById('gl-mbell-badge');
 if(!badge)return;
 if(c>0){badge.textContent=c>99?'99+':c;badge.style.display='flex';}
 else{badge.style.display='none';}
}

async function refresh(){
 if(typeof State==='undefined'||!State.token||!isMember())return;
 var b=document.getElementById('gl-mbell');
 if(!b||b.style.display==='none')return;
 try{
  var cd=await API.get('/notifications/unread-count');
  var c=(cd&&typeof cd.unread!=='undefined')?cd.unread:0;
  // Hüpfen bei NEUER Benachrichtigung
  if(_lastUnread!==null&&c>_lastUnread){
   b.classList.remove('gl-bounce');void b.offsetWidth;b.classList.add('gl-bounce');
  }
  _lastUnread=c;setBadge(c);
  // Liste nur laden, wenn Dropdown offen ODER es ungelesene gibt (spart Requests)
  if(dropOpen||c>0){
   var d=await API.get('/notifications?limit=6');
   if(d&&d.notifications)cached=d.notifications;
   if(dropOpen){var dd=document.getElementById('gl-mbell-drop');if(dd)openDrop();}
  }
 }catch(e){}
}

// Klick außerhalb schließt Dropdown
document.addEventListener('click',function(e){
 if(dropOpen&&!e.target.closest('#gl-mbell-drop')&&!e.target.closest('#gl-mbell')){
  closeDrop();
 }
});

// Init
ensureBell();
setInterval(toggleVisible,600);
setInterval(refresh,30000);
setTimeout(function(){toggleVisible();refresh();},800);
})();
