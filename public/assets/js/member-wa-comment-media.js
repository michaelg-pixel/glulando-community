/**
 * member-wa-comment-media.js v1.0
 * Bild/Video/Dokument Upload in Kommentaren
 */
(function(){
'use strict';

// Observer: Senden-Buttons in Kommentaren erweitern
var obs=new MutationObserver(function(muts){
 muts.forEach(function(m){
  m.addedNodes.forEach(function(n){
   if(n.nodeType!==1)return;
   var scs=n.querySelectorAll?n.querySelectorAll('.wgf-sc'):[];
   scs.forEach(enhanceCommentInput);
  });
 });
});
obs.observe(document.body,{childList:true,subtree:true});

// Media in geladenen Kommentaren anzeigen
var _origGet=API.get;
API.get=async function(url){
 var result=await _origGet.apply(this,arguments);
 if(typeof url==='string'&&/\/posts\/\d+$/.test(url)&&result?.comments){
  setTimeout(function(){injectCmtMedia(result.comments);},250);
 }
 return result;
};

function injectCmtMedia(cmts){
 cmts.forEach(function(c){
  if(!c.media_url||c.media_type==='none')return;
  document.querySelectorAll('[id^="wgf-c-"] .text-sm').forEach(function(t){
   if(t.dataset.cmtMediaDone)return;
   if(t.style.whiteSpace==='pre-wrap'&&t.textContent.trim()===c.content){
    t.dataset.cmtMediaDone='1';
    var d=document.createElement('div');
    d.style.marginTop='6px';
    d.innerHTML=mHtml(c.media_url,c.media_type);
    t.parentElement.appendChild(d);
   }
  });
 });
}

function mHtml(url,type){
 if(type==='image')return '<img src="'+H.esc(url)+'" style="max-width:260px;max-height:180px;border-radius:8px;margin-top:4px;cursor:pointer;" onclick="window.open(\''+H.esc(url)+'\',\'_blank\')" loading="lazy">';
 if(type==='video')return '<video src="'+H.esc(url)+'" controls style="max-width:260px;max-height:180px;border-radius:8px;margin-top:4px;"></video>';
 if(type==='document'){var nm=url.split('/').pop();return '<a href="'+H.esc(url)+'" target="_blank" style="display:inline-flex;align-items:center;gap:6px;padding:6px 10px;background:#f0f2f5;border:1px solid var(--border);border-radius:8px;font-size:12px;text-decoration:none;color:var(--text);margin-top:4px;">&#128196; '+H.esc(nm)+'</a>';}
 return '';
}

function enhanceCommentInput(btn){
 if(!btn||btn.dataset.wcm)return;
 btn.dataset.wcm='1';
 var pid=btn.dataset.id;
 var row=btn.parentElement;if(!row)return;

 var uRow=document.createElement('div');
 uRow.style.cssText='display:flex;align-items:center;gap:6px;margin-bottom:6px;flex-wrap:wrap';
 uRow.innerHTML=
  '<label style="cursor:pointer;font-size:16px;padding:2px 4px;border-radius:6px" title="Bild">&#128444;&#65039;<input type="file" accept="image/*" data-tp="image" style="display:none"></label>'+
  '<label style="cursor:pointer;font-size:16px;padding:2px 4px;border-radius:6px" title="Video">&#127910;<input type="file" accept="video/mp4,video/webm" data-tp="video" style="display:none"></label>'+
  '<label style="cursor:pointer;font-size:16px;padding:2px 4px;border-radius:6px" title="Dokument">&#128196;<input type="file" accept=".pdf,.doc,.docx,.txt" data-tp="document" style="display:none"></label>'+
  '<span id="wcm-p-'+pid+'" style="display:none;background:var(--primary,#00a884);color:#fff;font-size:11px;padding:2px 8px;border-radius:10px;font-weight:600"></span>';
 row.parentElement.insertBefore(uRow,row);

 var mu=null,mt='none';

 uRow.querySelectorAll('input[type="file"]').forEach(function(fi){
  fi.addEventListener('change',async function(e){
   var f=e.target.files[0];if(!f)return;
   var tp=fi.dataset.tp;
   var max=tp==='video'?100:tp==='document'?20:5;
   if(f.size>max*1024*1024){Toast.error('Max '+max+' MB');e.target.value='';return;}
   var fd=new FormData();fd.append('file',f);fd.append('purpose','comment');fd.append('type',tp);
   Toast.info('Hochladen...');
   try{
    var r=await fetch(API.base+(tp==='image'?'/upload/image':'/upload/media'),{method:'POST',headers:{'Authorization':'Bearer '+State.token},credentials:'include',body:fd});
    var d=await r.json();
    if(r.ok&&d.data?.url){mu=d.data.url;mt=tp;var p=document.getElementById('wcm-p-'+pid);if(p){p.style.display='inline';p.textContent=(tp==='image'?'Bild':tp==='video'?'Video':'Dokument')+' \u2713';}Toast.success('Bereit!');}
    else Toast.error('Fehlgeschlagen');
   }catch(err){Toast.error('Fehler');}
   e.target.value='';
  });
 });

 // Senden patchen
 btn.onclick=async function(){
  var inp=document.getElementById('wgf-ci-'+pid);
  var txt=inp?.value?.trim()||'';
  if(!txt&&!mu){Toast.error('Text oder Medium erforderlich');return;}
  inp.disabled=true;btn.disabled=true;
  var body={content:txt};
  if(mu){body.media_url=mu;body.media_type=mt;}
  await API.post('/posts/'+pid+'/comments',body);
  Toast.success('Kommentar gesendet!');
  inp.value='';inp.disabled=false;btn.disabled=false;
  mu=null;mt='none';
  var p=document.getElementById('wcm-p-'+pid);if(p)p.style.display='none';
  var sec=inp.closest('[id^="wgf-c-"]');
  if(sec)sec.style.display='none';
  var tog=document.querySelector('.wgf-cmt[data-id="'+pid+'"]');
  if(tog)setTimeout(function(){tog.click();},150);
 };
}
})();
