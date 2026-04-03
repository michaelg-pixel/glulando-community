/**
 * member-course-chat-limit.js v1.1
 * Zeigt verbleibende Chat-Nachrichten im Kurs-Player
 * v1.1: Keine Credits — nur einfacher Limit-Hinweis
 */
(function(){
'use strict';

var s=document.createElement('style');s.id='mccl-css';
s.textContent=[
'.mccl-badge{display:inline-flex;align-items:center;gap:4px;font-size:11px;color:#64748b;padding:2px 8px;border-radius:10px;background:#f1f5f9;position:absolute;top:6px;right:44px;z-index:5;transition:all .3s}',
'.mccl-badge.low{background:#fef2f2;color:#dc2626}',
'.mccl-badge.out{background:#fecaca;color:#991b1b;font-weight:700}',
'.mccl-limit-msg{text-align:center;padding:20px 16px;font-size:13px;color:#64748b;line-height:1.6}'
].join('\n');
if(document.getElementById('mccl-css'))document.getElementById('mccl-css').remove();
document.head.appendChild(s);

var _badgeEl=null;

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

function showLimitReached(){
 var box=document.getElementById('glMessages');
 if(!box)return;
 var typ=box.querySelector('.gl-typing');
 if(typ)typ.remove();
 var el=document.createElement('div');
 el.className='gl-msg gl-msg-agent';
 el.innerHTML='<div class="mccl-limit-msg">Du hast dein Tageslimit f\u00fcr Fragen erreicht.<br>Morgen kannst du wieder Fragen stellen!</div>';
 box.appendChild(el);
 box.scrollTop=box.scrollHeight;
 var inp=document.getElementById('glAgentInput');
 if(inp){inp.disabled=true;inp.placeholder='Morgen wieder verf\u00fcgbar';}
 var btn=document.getElementById('glSendBtn');
 if(btn){btn.disabled=true;btn.style.opacity='.4';}
}

var _origFetch=window.fetch;
window.fetch=function(url,opts){
 return _origFetch.apply(this,arguments).then(function(resp){
  if(typeof url==='string'&&url.indexOf('/chat/message')!==-1){
   var clone=resp.clone();
   clone.json().then(function(json){
    if(resp.status===429){showLimitReached();return;}
    var d=json?.data||json;
    if(typeof d.remaining_messages==='number'){
     updateBadge(d.remaining_messages,d.daily_limit||20);
     if(d.remaining_messages<=0)showLimitReached();
    }
   }).catch(function(){});
  }
  return resp;
 });
};

function tryInit(){
 var root=document.getElementById('gl-course-player');
 if(!root||root.dataset.mcclInit)return;
 root.dataset.mcclInit='1';
 updateBadge('?','?');
}

var _obs=new MutationObserver(function(){tryInit();});
_obs.observe(document.body,{childList:true,subtree:true});
setTimeout(tryInit,300);

})();
