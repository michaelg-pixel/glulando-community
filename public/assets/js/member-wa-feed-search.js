/**
 * member-wa-feed-search.js v2.0 — Mitglieder-Suche im Aktuelles-Tab
 * v2.0: Uses /members/search (real + fake), click opens profile popup
 */
(function(){
'use strict';

function isFeedActive(){
 return !!(document.querySelector('.wa-rb[data-s="feed"].active')||
           document.querySelector('.wa-mob-tabs button[data-s="feed"].active'));
}

var _timer=null,_inited=false;

function init(){
 if(_inited)return;
 var inp=document.getElementById('wa-search');
 if(!inp)return;
 _inited=true;

 inp.addEventListener('input',function(e){
  if(!isFeedActive())return;
  e.stopImmediatePropagation();
  clearTimeout(_timer);
  var q=e.target.value.trim();
  if(!q){restoreFeed();return;}
  _timer=setTimeout(function(){searchMembers(q);},300);
 },true);

 inp.addEventListener('focus',function(){
  if(isFeedActive()&&!inp.dataset.wfsP){
   inp.dataset.wfsP='1';
   inp.placeholder='Mitglieder suchen...';
  }
 });
}

function restoreFeed(){
 if(typeof WaDash!=='undefined')WaDash.switchSection('feed');
}

async function searchMembers(q){
 var box=document.getElementById('wa-items');if(!box)return;
 box.innerHTML='<div class="wa-empty">Suche...</div>';
 try{
  var r=await API.get('/members/search?q='+encodeURIComponent(q));
  var members=r?.data?.members||r?.members||[];
  if(!members.length){
   box.innerHTML='<div class="wa-empty">Keine Mitglieder gefunden</div>';
   return;
  }
  box.innerHTML=members.map(function(m){
   var ini=(m.name||'?')[0].toUpperCase();
   var avHtml=m.avatar_url
    ?'<img src="'+H.esc(m.avatar_url)+'" style="width:42px;height:42px;border-radius:50%;object-fit:cover">'
    :ini;
   var roleLabel=m.role==='admin'?'Coach':'Mitglied';
   var bioSnip=m.bio?H.esc(H.truncate(m.bio,50)):roleLabel;
   return '<div class="wa-it wfs-member" data-uid="'+m.id+'">'+
    '<div class="wa-it-av" style="background:#6366f1;color:#fff;font-weight:700;font-size:14px">'+avHtml+'</div>'+
    '<div class="wa-it-info">'+
     '<div class="wa-it-row"><span class="wa-it-name">'+H.esc(m.name||'?')+'</span>'+
      '<span style="font-size:10px;padding:2px 6px;border-radius:4px;background:'+(m.role==='admin'?'rgba(0,168,132,.15)':'#f0f2f5')+';color:'+(m.role==='admin'?'#00a884':'#64748b')+'">'+roleLabel+'</span>'+
     '</div>'+
     '<div class="wa-it-row"><span class="wa-it-msg">'+bioSnip+'</span></div>'+
    '</div>'+
   '</div>';
  }).join('');

  box.querySelectorAll('.wfs-member').forEach(function(el){
   el.addEventListener('click',function(){
    var uid=el.dataset.uid;
    if(typeof showMemberProfile==='function'){
     showMemberProfile(uid);
    }
   });
  });
 }catch(e){
  box.innerHTML='<div class="wa-empty">Suchfehler</div>';
 }
}

var _iv=setInterval(function(){
 if(typeof API==='undefined'||typeof State==='undefined')return;
 if(!document.getElementById('wa-search'))return;
 init();clearInterval(_iv);
},300);

})();
