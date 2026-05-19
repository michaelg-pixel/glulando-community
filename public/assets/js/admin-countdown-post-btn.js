/**
 * admin-countdown-post-btn.js v1.3
 * v1.3 (19.05.2026): Frontend-isOwnPost-Check ENTFERNT — Backend
 *   (CountdownPostController v1.4) ist die einzige Wahrheit.
 *   Backend erlaubt Countdown nur wenn $post->user_id === $user->sub,
 *   also automatisch nur auf eigenen Admin-Posts (inkl. KI-Experten-Posts,
 *   weil dort user_id immer der Admin ist) und blockt Member-Posts mit 403.
 *   Vorteil: Robust gegen Renderer die kein data-author-id setzen oder
 *   bei KI-Posts fake-IDs (900xxx) eintragen.
 *   Bei 403 vom Backend: spezifische Toast-Meldung.
 * v1.2: KI-Experten-Posts (fake IDs >= 900000) als eigene Posts erkannt.
 * v1.1: Button nur auf eigenen Posts + Re-Lookup im Click-Handler.
 */
(function(){
'use strict';

if(!document.getElementById('cd-btn-css')){
 var s=document.createElement('style');s.id='cd-btn-css';
 s.textContent=`
.cd-modal-bg{position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px}
.cd-modal{background:var(--bg-card,#fff);border-radius:16px;width:100%;max-width:380px;padding:24px;box-shadow:0 12px 40px rgba(0,0,0,.2)}
.cd-modal h3{margin:0 0 16px;font-size:16px;font-weight:700}
.cd-modal .cd-post-ref{font-size:12px;color:var(--text-muted,#64748b);background:var(--bg,#f5f6f8);border-radius:8px;padding:8px 10px;margin-bottom:14px;line-height:1.4;border:1px solid var(--border,#e5e7eb)}
.cd-modal label{display:block;font-size:13px;font-weight:600;color:var(--text-muted);margin-bottom:4px}
.cd-modal input,.cd-modal select{width:100%;padding:9px 12px;border:1px solid var(--border);border-radius:10px;font-size:14px;font-family:inherit;background:var(--bg,#f5f6f8);color:var(--text);margin-bottom:12px;box-sizing:border-box}
.cd-modal-btns{display:flex;gap:8px;margin-top:4px;flex-wrap:wrap}
.cd-modal-btns button{flex:1;min-width:90px;padding:10px;border:none;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer;font-family:inherit}
.cd-btn-save{background:var(--primary,#1a9e7a);color:#fff}
.cd-btn-remove{background:#fef2f2;color:#ef4444}
.cd-btn-cancel{background:var(--bg,#f5f6f8);color:var(--text)}
`;
 document.head.appendChild(s);
}

function isAdmin(){
 var r=window.State?.user?.role||'';
 return r==='admin'||r==='superadmin';
}

function showModal(postId, existingTarget, postPreview){
 var bg=document.createElement('div');
 bg.className='cd-modal-bg';

 var def=existingTarget||'';
 if(!def){
  var d=new Date();d.setDate(d.getDate()+60);
  def=d.toISOString().slice(0,16);
 }

 var hasExisting=!!existingTarget;
 var ref=postPreview?'<div class="cd-post-ref"><strong>Post #'+postId+':</strong> '+postPreview+'</div>':'';

 bg.innerHTML=
  '<div class="cd-modal">'+
   '<h3>\u23f0 Countdown setzen</h3>'+
   ref+
   '<label>Zieldatum & Uhrzeit</label>'+
   '<input type="datetime-local" id="cd-target" value="'+def+'">'+
   '<label>Label (optional)</label>'+
   '<input type="text" id="cd-label" placeholder="z.B. Launch Countdown" value="Launch Countdown" maxlength="60">'+
   '<label>Emoji</label>'+
   '<select id="cd-emoji">'+
    '<option value="\ud83d\ude80">\ud83d\ude80 Rakete</option>'+
    '<option value="\ud83d\udd25">\ud83d\udd25 Feuer</option>'+
    '<option value="\u23f0">\u23f0 Wecker</option>'+
    '<option value="\ud83c\udf89">\ud83c\udf89 Party</option>'+
    '<option value="\u26a1">\u26a1 Blitz</option>'+
    '<option value="\ud83c\udf1f">\ud83c\udf1f Stern</option>'+
   '</select>'+
   '<div class="cd-modal-btns">'+
    '<button class="cd-btn-cancel" id="cd-cancel">Abbrechen</button>'+
    (hasExisting?'<button class="cd-btn-remove" id="cd-remove">Entfernen</button>':'')+
    '<button class="cd-btn-save" id="cd-save">Speichern</button>'+
   '</div>'+
  '</div>';

 document.body.appendChild(bg);
 bg.querySelector('.cd-modal').onclick=function(e){e.stopPropagation();};
 bg.onclick=function(){bg.remove();};
 bg.querySelector('#cd-cancel').onclick=function(){bg.remove();};

 if(hasExisting){
  bg.querySelector('#cd-remove').onclick=async function(){
   try{
    await API.delete('/community/countdown-posts/'+postId);
    Toast.success('Countdown entfernt');
   }catch(e){
    var m=String(e?.message||'');
    Toast.error(m.indexOf('eigenen')!==-1?'Countdown nur auf eigenen Posts erlaubt':'Fehler');
   }
   bg.remove();
  };
 }

 bg.querySelector('#cd-save').onclick=async function(){
  var target=bg.querySelector('#cd-target').value;
  var label=bg.querySelector('#cd-label').value.trim()||'Launch Countdown';
  var emoji=bg.querySelector('#cd-emoji').value;
  if(!target){Toast.error('Datum w\u00e4hlen');return;}
  try{
   await API.post('/community/countdown-posts/'+postId,{
    countdown_target:target,
    countdown_label:label,
    countdown_emoji:emoji
   });
   Toast.success('Countdown gesetzt!');
   setTimeout(function(){location.reload();},600);
  }catch(e){
   var m=String(e?.message||'');
   Toast.error(m.indexOf('eigenen')!==-1?'Countdown nur auf eigenen Posts erlaubt':'Fehler beim Speichern');
  }
  bg.remove();
 };
}

function getPreview(card){
 var b=card.querySelector('.post-content,.wfc-body');
 if(!b) return '';
 var t=(b.textContent||'').trim().replace(/\s+/g,' ');
 if(t.length>60) t=t.slice(0,60)+'\u2026';
 var div=document.createElement('div');div.textContent=t;return div.innerHTML;
}

/* v1.3: kein isOwnPost-Check mehr — Backend (v1.4) ist die Wahrheit.
   Backend prueft user_id === auth_user.sub und blockt Member-Posts mit 403. */
function inject(){
 if(!isAdmin()) return;
 document.querySelectorAll('.cf-menu-actions, .wfc-actions').forEach(function(menu){
  if(menu.querySelector('.cd-timer-btn')) return;
  var card=menu.closest('[data-post-id]')||menu.closest('.cf-card')||menu.closest('.wfc-card');
  if(!card) return;
  var postId=card.dataset?.postId||card.getAttribute('data-post-id');
  if(!postId) return;

  var btn=document.createElement('button');
  btn.className='btn btn-ghost btn-sm cd-timer-btn';
  btn.dataset.id=postId;
  btn.title='Countdown setzen';
  btn.style.cssText='font-size:14px';
  btn.textContent='\u23f0';
  btn.onclick=function(e){
   e.stopPropagation();
   var freshCard=btn.closest('[data-post-id]')||btn.closest('.cf-card')||btn.closest('.wfc-card');
   var freshId=freshCard?(freshCard.dataset?.postId||freshCard.getAttribute('data-post-id')):postId;
   if(!freshId){Toast.error('Post nicht gefunden');return;}
   var widget=freshCard?freshCard.querySelector('.cd-countdown-widget'):null;
   var preview=freshCard?getPreview(freshCard):'';
   showModal(freshId, widget?'':'', preview);
  };
  menu.appendChild(btn);
 });
}

var obs=new MutationObserver(function(){inject();});

function init(){
 if(!isAdmin()) return;
 inject();
 obs.observe(document.body,{childList:true,subtree:true});
}

var lastPath='';
setInterval(function(){
 var p=location.pathname;
 if(p===lastPath) return;
 lastPath=p;
 if(p==='/feed'||p==='/dashboard'||p.startsWith('/community')||p.startsWith('/spaces')){
  setTimeout(init,700);
 }
},400);

if(location.pathname==='/feed'||location.pathname==='/dashboard'){
 setTimeout(init,900);
}

})();
