/**
 * admin-autopost-source-picker-patch.js v1.0 (20.07.2026)
 * Gezielter Post aus GENAU EINEM Wissens-Video/Dokument.
 *
 * Fuegt auf /admin/community-autopost einen "Quelle"-Picker unter dem
 * Themen-Feld ein (Liste aktiver knowledge_sources via GET /admin/knowledge/
 * sources). Ist eine Quelle gewaehlt, geben "Vorschau" und "Jetzt testen"
 * zusaetzlich source_id mit -> Backend (CommunityAutoPost v9.4) nutzt den
 * Rohtext GENAU dieser Quelle als Wissensbasis statt der themen-getriebenen
 * Vektorsuche. Der Post basiert dann garantiert auf diesem Video.
 *
 * Nicht-destruktiv: bei Auswahl "Automatisch (nach Thema)" exakt altes
 * Verhalten. Wrappt nur die beiden Buttons neu (source_id-Zusatz), keine
 * Aenderung an der Basis-Datei. Max 300 Zeilen, mobil optimiert.
 */
(function(){
'use strict';
var _lastP='',_injected=false,_loading=false;

function isPage(){return location.pathname==='/admin/community-autopost';}

function typeLabel(t){
 switch(t){
  case 'youtube_video': return '&#127909; Video';
  case 'pdf':           return '&#128196; PDF';
  case 'url':           return '&#127760; Webseite';
  case 'text':          return '&#128221; Text';
  default:              return '&#128218; Quelle';
 }
}

async function inject(){
 if(!isPage()||_injected)return;
 var topics=document.getElementById('ap-topics');
 if(!topics)return; // Themen-Feld noch nicht gerendert
 _injected=true;

 // Container fuer den Picker direkt unter dem Themen-Feld
 var grp=topics.closest('.form-group')||topics.parentElement;
 var wrap=document.createElement('div');
 wrap.className='form-group';
 wrap.style.marginTop='12px';
 wrap.id='ap-source-group';
 wrap.innerHTML=
  '<label class="form-label">Post gezielt aus einem Video/Dokument '+
   '<span style="font-weight:400;color:var(--text-muted)">(optional)</span></label>'+
  '<select class="form-input" id="ap-source-sel" style="max-width:100%">'+
   '<option value="0">Automatisch &mdash; passend zum Thema</option>'+
  '</select>'+
  '<div class="text-sm text-muted" id="ap-source-hint" style="margin-top:6px">'+
   'W&auml;hle eine Quelle aus deiner '+
   '<a href="/admin/knowledge" data-link style="color:var(--primary)">Wissensdatenbank</a>, '+
   'damit "Vorschau"/"Jetzt testen" einen Post genau aus diesem Inhalt erstellen.'+
  '</div>';
 grp.after(wrap);

 // Quellen laden (nur aktive)
 try{
  var r=await API.get('/admin/knowledge/sources');
  var list=(r&&r.sources)||[];
  var sel=document.getElementById('ap-source-sel');
  if(sel&&list.length){
   list.forEach(function(s){
    var o=document.createElement('option');
    o.value=String(s.id);
    // typeLabel ist HTML-Entity -> als Text via temp-Element dekodieren
    var tmp=document.createElement('span');tmp.innerHTML=typeLabel(s.source_type);
    var title=(s.title||'Quelle').replace(/\s+/g,' ').trim();
    o.textContent=tmp.textContent+' '+(title.length>60?title.slice(0,60)+'\u2026':title);
    sel.appendChild(o);
   });
  }else if(sel){
   var hint=document.getElementById('ap-source-hint');
   if(hint&&!list.length){
    hint.innerHTML='Noch keine aktiven Quellen. F&uuml;ge zuerst ein Video/Dokument in der '+
     '<a href="/admin/knowledge" data-link style="color:var(--primary)">Wissensdatenbank</a> hinzu.';
   }
  }
 }catch(e){/* still: Picker bleibt mit nur "Automatisch" nutzbar */}

 wrapButtons();
}

function currentSourceId(){
 var sel=document.getElementById('ap-source-sel');
 return sel?(parseInt(sel.value)||0):0;
}

function showResult(title,content,postId){
 var box=document.getElementById('ap-result');
 if(!box)return;
 box.style.display='block';
 var t=document.getElementById('ap-result-title');
 var b=document.getElementById('ap-result-body');
 if(t)t.textContent=title;
 if(b){
  b.innerHTML='<div style="white-space:pre-wrap;line-height:1.6;padding:12px;background:rgba(34,197,94,.08);border-radius:8px;font-size:14px">'+
   H.esc(content)+'</div>'+
   (postId?'<div class="text-sm text-muted" style="margin-top:8px">ID: #'+postId+'</div>':'');
 }
 box.scrollIntoView({behavior:'smooth'});
}

// Ueberschreibt die beiden Button-Handler, damit source_id mitgeht.
// Bei source_id=0 identisches Verhalten wie Basis (themen-getrieben).
function wrapButtons(){
 var testBtn=document.getElementById('ap-test');
 var prevBtn=document.getElementById('ap-preview');

 if(testBtn&&!testBtn._srcHooked){
  testBtn._srcHooked=true;
  testBtn.onclick=async function(){
   var sid=currentSourceId();
   var btn=this;btn.disabled=true;btn.innerHTML='KI denkt...';
   var payload=sid>0?{source_id:sid}:{};
   var r=await API.post('/admin/community-autopost/test-now',payload);
   btn.disabled=false;btn.innerHTML='&#10003; Jetzt testen';
   if(r&&r.content){
    Toast.success(sid>0?'Post aus deiner Quelle ver\u00f6ffentlicht!':'Post ver\u00f6ffentlicht!');
    showResult('Gepostet',r.content,r.post_id);
   }
  };
 }

 if(prevBtn&&!prevBtn._srcHooked){
  prevBtn._srcHooked=true;
  prevBtn.onclick=async function(){
   var sid=currentSourceId();
   var btn=this;btn.disabled=true;btn.innerHTML='KI denkt...';
   var topicEl=document.getElementById('ap-topics');
   var topic=topicEl?(topicEl.value.split(',')[0]||'').trim():'';
   var payload={topic:topic};
   if(sid>0)payload.source_id=sid;
   var r=await API.post('/admin/community-autopost/preview',payload);
   btn.disabled=false;btn.innerHTML='&#128065; Vorschau';
   if(r&&r.content){
    var box=document.getElementById('ap-result');
    if(box)box.style.display='block';
    var t=document.getElementById('ap-result-title');if(t)t.textContent='Vorschau';
    var b=document.getElementById('ap-result-body');
    if(b){
     b.innerHTML='<div style="white-space:pre-wrap;line-height:1.6;padding:12px;background:var(--bg);border-radius:8px;font-size:14px">'+
      H.esc(r.content)+'</div>'+
      '<div style="display:flex;gap:8px;margin-top:12px;align-items:center;flex-wrap:wrap">'+
       '<button class="btn btn-ghost btn-sm" id="ap-src-retry">Nochmal</button>'+
       '<button class="btn btn-primary btn-sm" id="ap-src-pn">Jetzt posten</button>'+
      '</div>';
     var retry=document.getElementById('ap-src-retry');
     if(retry)retry.onclick=function(){prevBtn.click();};
     var pn=document.getElementById('ap-src-pn');
     if(pn)pn.onclick=async function(){
      var x=await API.post('/posts',{content:r.content});
      if(x){Toast.success('Gepostet!');if(box)box.style.display='none';}
     };
    }
    if(box)box.scrollIntoView({behavior:'smooth'});
   }
  };
 }
}

setInterval(function(){
 var p=location.pathname;
 if(p!==_lastP){_lastP=p;_injected=false;_loading=false;}
 if(isPage()&&!_injected&&!_loading){
  _loading=true;
  // kurz warten bis Basis-Seite (inkl. Themen-Feld + Buttons) gerendert ist
  setTimeout(function(){_loading=false;inject();},300);
 }
},400);
})();
