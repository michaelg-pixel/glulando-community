/**
 * member-course-chat-limit.js v1.0
 * Zeigt verbleibende Chat-Nachrichten im Kurs-Player
 * Faengt 429 (Limit erreicht) ab und zeigt Hinweis
 */
(function(){
'use strict';

/* ═══ CSS ═══ */
var s=document.createElement('style');s.id='mccl-css';
s.textContent=[
'.mccl-badge{display:inline-flex;align-items:center;gap:4px;font-size:11px;color:#64748b;padding:2px 8px;border-radius:10px;background:#f1f5f9;position:absolute;top:6px;right:44px;z-index:5;transition:all .3s}',
'.mccl-badge.low{background:#fef2f2;color:#dc2626}',
'.mccl-badge.out{background:#fecaca;color:#991b1b;font-weight:700}',
'.mccl-limit-msg{text-align:center;padding:16px;font-size:13px;color:#64748b;line-height:1.5}',
'.mccl-limit-msg b{color:#dc2626}'
].join('\n');
if(document.getElementById('mccl-css'))document.getElementById('mccl-css').remove();
document.head.appendChild(s);

/* ═══ State ═══ */
var _limit=0,_used=0,_badgeEl=null;

/* ═══ Badge rendern ═══ */
function updateBadge(remaining,limit){
 var box=document.getElementById('glMessages');
 if(!box)return;
 if(!_badgeEl){
  _badgeEl=document.createElement('div');
  _badgeEl.className='mccl-badge';
  box.style.position='relative';
  box.appendChild(_badgeEl);
 }
 _badgeEl.textContent=remaining+'/'+limit;
 _badgeEl.classList.toggle('low',remaining<=3&&remaining>0);
 _badgeEl.classList.toggle('out',remaining<=0);
 _badgeEl.title=remaining+' Nachrichten heute verbleibend';
}

/* ═══ 429-Fehler abfangen ═══ */
function showLimitReached(data){
 var box=document.getElementById('glMessages');
 if(!box)return;
 var typ=document.getElementById('ah-typ')||box.querySelector('.gl-typing');
 if(typ)typ.remove();
 var el=document.createElement('div');
 el.className='gl-msg gl-msg-agent';
 el.innerHTML='<div class="mccl-limit-msg">'+
  '<b>Tageslimit erreicht</b><br>'+
  'Du hast heute '+(data?.used||_limit)+' von '+(data?.limit||_limit)+' Nachrichten genutzt.<br>'+
  'Morgen kannst du wieder Fragen stellen!'+
  '</div>';
 box.appendChild(el);
 box.scrollTop=box.scrollHeight;
 var inp=document.getElementById('glAgentInput');
 if(inp){inp.disabled=true;inp.placeholder='Limit erreicht \u2014 morgen wieder verf\u00fcgbar';}
 var btn=document.getElementById('glSendBtn');
 if(btn){btn.disabled=true;btn.style.opacity='.4';}
 updateBadge(0,data?.limit||_limit);
}

/* ═══ Patch: fetch abfangen ═══ */
var _origFetch=window.fetch;
window.fetch=function(url,opts){
 return _origFetch.apply(this,arguments).then(function(resp){
  // Nur fuer chat/message Responses
  if(typeof url==='string'&&url.indexOf('/chat/message')!==-1){
   var clone=resp.clone();
   clone.json().then(function(json){
    if(resp.status===429){
     showLimitReached(json?.errors||json?.data||{});
     return;
    }
    // remaining_messages aus Response lesen
    var d=json?.data||json;
    if(typeof d.remaining_messages==='number'){
     _limit=d.daily_limit||_limit||20;
     _used=(_limit-d.remaining_messages);
     updateBadge(d.remaining_messages,_limit);
    }
   }).catch(function(){});
  }
  return resp;
 });
};

/* ═══ Init: Nur im Kurs-Player ═══ */
function tryInit(){
 var root=document.getElementById('gl-course-player');
 if(!root||root.dataset.mcclInit)return;
 root.dataset.mcclInit='1';
 // Initial-Badge mit ? bis erste Antwort kommt
 updateBadge('?','?');
}

var _obs=new MutationObserver(function(){tryInit();});
_obs.observe(document.body,{childList:true,subtree:true});
setTimeout(tryInit,300);

})();
