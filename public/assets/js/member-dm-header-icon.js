/**
 * member-dm-header-icon.js v1.1
 * Festes Nachrichten-Icon oben rechts (im WA-Dashboard, neben Zahnrad).
 * - Klick öffnet die DM-Inbox (glOpenDmInbox aus member-dm-inbox-popup.js).
 * - Badge zeigt ungelesene DMs (/chat-rooms/unread-count, alle 15s).
 * - Hüpf-Animation, wenn eine NEUE DM reinkommt (Unread steigt).
 * Nur für Member auf /dashboard sichtbar.
 * v1.1: Mobile Position nach links (right:114px), damit das Icon nicht mehr
 *       den Punkte-Chip (#m-rew-chip @ right:56px, ~50px breit) überdeckt.
 */
(function(){
if(window.__glDmHeaderIconLoaded)return;
window.__glDmHeaderIconLoaded=true;

/* ─── CSS ─── */
var sty=document.createElement('style');
sty.textContent=`
#gl-dm-hdr{position:fixed;top:8px;right:104px;z-index:9000;width:38px;height:38px;border-radius:50%;
 background:#fff;border:1px solid #e5e7eb;display:none;align-items:center;justify-content:center;
 cursor:pointer;box-shadow:0 2px 8px rgba(0,0,0,.08);transition:transform .15s}
.dark #gl-dm-hdr{background:#1e293b;border-color:#334155}
#gl-dm-hdr:hover{transform:scale(1.08)}
#gl-dm-hdr svg{width:20px;height:20px;stroke:#475569}
.dark #gl-dm-hdr svg{stroke:#cbd5e1}
#gl-dm-hdr-badge{position:absolute;top:-4px;right:-4px;min-width:18px;height:18px;border-radius:9px;
 background:#ef4444;color:#fff;font-size:11px;font-weight:700;display:none;align-items:center;
 justify-content:center;padding:0 5px;border:2px solid #fff;box-sizing:border-box}
.dark #gl-dm-hdr-badge{border-color:#1e293b}
#gl-dm-hdr.gl-bounce{animation:glDmBounce .6s ease 3}
@keyframes glDmBounce{0%,100%{transform:translateY(0)}25%{transform:translateY(-7px)}50%{transform:translateY(0)}75%{transform:translateY(-4px)}}
@media(max-width:768px){#gl-dm-hdr{right:114px;width:34px;height:34px}#gl-dm-hdr svg{width:18px;height:18px}}
`;
document.head.appendChild(sty);

function ensureIcon(){
 if(document.getElementById('gl-dm-hdr'))return document.getElementById('gl-dm-hdr');
 var b=document.createElement('button');
 b.id='gl-dm-hdr';
 b.title='Nachrichten';
 b.innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">'+
  '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>'+
  '<span id="gl-dm-hdr-badge">0</span>';
 b.addEventListener('click',function(){
  b.classList.remove('gl-bounce');
  if(typeof window.glOpenDmInbox==='function')window.glOpenDmInbox();
 });
 document.body.appendChild(b);
 return b;
}

function isMember(){
 var r=(typeof State!=='undefined'&&State.user&&State.user.role)||'';
 return r&&r!=='admin'&&r!=='superadmin';
}

function toggleVisible(){
 var b=document.getElementById('gl-dm-hdr');
 if(!b)return;
 // Nur auf /dashboard (WA-Shell) für Member
 var show=location.pathname==='/dashboard'&&isMember();
 b.style.display=show?'flex':'none';
}

var _last=null;
async function refreshBadge(){
 if(typeof State==='undefined'||!State.token)return;
 var b=document.getElementById('gl-dm-hdr');
 if(!b||b.style.display==='none')return;
 try{
  var d=await API.get('/chat-rooms/unread-count');
  var c=(d&&d.unread)||0;
  var badge=document.getElementById('gl-dm-hdr-badge');
  if(badge){
   if(c>0){badge.textContent=c>99?'99+':c;badge.style.display='flex';}
   else{badge.style.display='none';}
  }
  // Hüpfen bei NEUER DM
  if(_last!==null&&c>_last){
   b.classList.remove('gl-bounce');
   void b.offsetWidth; // reflow → Animation neu starten
   b.classList.add('gl-bounce');
  }
  _last=c;
 }catch(e){}
}

// Icon anlegen + Sichtbarkeit/Badge pflegen
ensureIcon();
setInterval(function(){toggleVisible();},600);
setInterval(refreshBadge,15000);
setTimeout(function(){toggleVisible();refreshBadge();},800);
})();
