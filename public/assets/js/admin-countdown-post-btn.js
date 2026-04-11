/**
 * admin-countdown-post-btn.js v1.0
 * Fügt einen ⏰-Button ins Post-Menü (nur Admins).
 * Öffnet ein Mini-Modal zum Setzen/Entfernen eines Countdowns.
 */
(function(){
'use strict';

if(!document.getElementById('cd-btn-css')){
 var s=document.createElement('style');s.id='cd-btn-css';
 s.textContent=`
.cd-modal-bg{position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px}
.cd-modal{background:var(--bg-card,#fff);border-radius:16px;width:100%;max-width:380px;padding:24px;box-shadow:0 12px 40px rgba(0,0,0,.2)}
.cd-modal h3{margin:0 0 16px;font-size:16px;font-weight:700}
.cd-modal label{display:block;font-size:13px;font-weight:600;color:var(--text-muted);margin-bottom:4px}
.cd-modal input,.cd-modal select{width:100%;padding:9px 12px;border:1px solid var(--border);border-radius:10px;font-size:14px;font-family:inherit;background:var(--bg,#f5f6f8);color:var(--text);margin-bottom:12px;box-sizing:border-box}
.cd-modal-btns{display:flex;gap:8px;margin-top:4px}
.cd-modal-btns button{flex:1;padding:10px;border:none;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer;font-family:inherit}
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

function showModal(postId, existingTarget){
 var bg=document.createElement('div');
 bg.className='cd-modal-bg';

 // Default: 60 Tage ab jetzt
 var def=existingTarget||'';
 if(!def){
  var d=new Date();d.setDate(d.getDate()+60);
  def=d.toISOString().slice(0,16);
 }

 var hasExisting=!!existingTarget;

 bg.innerHTML=
  '<div class="cd-modal">'+
   '<h3>\u23f0 Countdown setzen</h3>'+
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
   }catch(e){Toast.error('Fehler');}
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
   // Seite neu laden damit Widget erscheint
   setTimeout(function(){location.reload();},600);
  }catch(e){Toast.error('Fehler beim Speichern');}
  bg.remove();
 };
}

// ⏰-Button in Post-Menüs injizieren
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
   // Prüfen ob schon ein Countdown existiert
   var widget=card.querySelector('.cd-countdown-widget');
   showModal(postId, widget?'':'');
  };
  menu.appendChild(btn);
 });
}

// Observer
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
