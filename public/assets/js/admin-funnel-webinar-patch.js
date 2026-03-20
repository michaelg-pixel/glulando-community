/**
 * admin-funnel-webinar-patch.js v1.0
 * Erweitertes Webinar-Panel im Funnel-Canvas:
 * - Link zu /admin/webinars
 * - Webinar auswaehlen mit Details-Anzeige
 * - Webinarraum-Einstellungen (Chat, CTA, Replay, Sitze)
 * MUSS vor admin-funnel-panels-v2.js geladen werden!
 */
(function(){
'use strict';
function dk(){return window.State?.darkMode||document.body.classList.contains('dark');}
function fid(){return((location.hash||'')+' '+(location.pathname||'')).match(/\/admin\/funnels\/(\d+)/)?.[1];}
function C(){
  return dk()
    ?{s1:'#222636',s2:'#2a2f45',bd:'#3a4060',tx:'#e8eaf0',mu:'#8a9ab8',bg:'#1b1e2c',acc:'#6c63ff',gr:'#43e5a0'}
    :{s1:'#fff',s2:'#f8fafc',bd:'#e2e8f0',tx:'#1e293b',mu:'#94a3b8',bg:'#f1f5f9',acc:'#6366f1',gr:'#10b981'};
}

document.addEventListener('click', function(e){
  if(e.target.classList.contains('fc2-port')||e.target.classList.contains('fst-port'))return;
  var node=e.target.closest('.fc2-node');if(!node)return;
  if(node.dataset.stype!=='webinar')return;
  e.stopImmediatePropagation();e.preventDefault();
  openWebinarPanel(parseInt(node.dataset.sid),node);
}, true);

var webCache=null;
async function loadWebinars(){
  if(webCache)return webCache;
  try{var r=await API.get('/admin/webinars');webCache=r?.webinars||r?.data||[];}
  catch(_){webCache=[];}
  return webCache;
}

async function openWebinarPanel(sid,node){
  var f=fid();if(!f)return;
  var p=document.getElementById('fc2-panel');if(!p)return;
  var c=C();
  var step={title:'',config:{}};
  try{var r=await API.get('/admin/funnels/'+f+'/steps/'+sid);
    step={...step,...(r?.step||r?.data?.step||r||{})};
  }catch(_){}
  var cfg=typeof step.config==='string'?JSON.parse(step.config||'{}'):(step.config||{});
  var webinars=await loadWebinars();
  var opts=webinars.map(function(w){
    var st=w.status==='live'?' \uD83D\uDD34':w.status==='ended'?' \u2705':' \uD83D\uDCC5';
    return '<option value="'+w.id+'"'+(step.linked_webinar_id==w.id?' selected':'')+'>'+H.esc(w.title)+st+'</option>';
  }).join('');

  p.innerHTML='<h3>\uD83D\uDCFA Webinar<button class="close" id="fwp-c">&times;</button></h3>'
    +'<div class="fc2-pf">'
    +'<div><label>Name</label><input id="fwp-t" value="'+H.esc(step.title||'Webinar')+'" /></div>'

    +'<div><label>Webinar verkn\u00fcpfen</label>'
    +'<select id="fwp-wid" style="width:100%;padding:8px;background:'+c.s2+';border:1px solid '+c.bd+';border-radius:7px;color:'+c.tx+';font-size:12px">'
    +'<option value="">\u2014 Webinar w\u00e4hlen \u2014</option>'+opts+'</select></div>'

    +'<div id="fwp-details"></div>'

    +'<div style="display:flex;gap:6px">'
    +'<button class="btn-s btn-e" id="fwp-manage" style="flex:1">\uD83D\uDCFA Webinare verwalten</button>'
    +'<button class="btn-s btn-e" id="fwp-new" style="flex:1">\u2728 Neues erstellen</button></div>'

    +'<button class="btn-s btn-p" id="fwp-s">Speichern</button>'
    +'<button class="btn-s btn-d" id="fwp-d">&#128465; Step l\u00f6schen</button>'
    +'</div>';

  p.classList.add('open');
  p.querySelector('#fwp-c').onclick=function(){p.classList.remove('open');};
  p.querySelector('#fwp-manage').onclick=function(){
    document.getElementById('fc2')?.remove();document.body.style.overflow='';
    Router.navigate('/admin/webinars');};
  p.querySelector('#fwp-new').onclick=function(){
    document.getElementById('fc2')?.remove();document.body.style.overflow='';
    Router.navigate('/admin/webinar-wizard');};

  // Detail-Anzeige bei Auswahl
  var selEl=p.querySelector('#fwp-wid');
  selEl.addEventListener('change',function(){showDetails(webinars,selEl.value,c);});
  if(step.linked_webinar_id)showDetails(webinars,step.linked_webinar_id,c);

  // Speichern
  p.querySelector('#fwp-s').onclick=async function(){
    var title=p.querySelector('#fwp-t')?.value.trim()||'Webinar';
    var wid=selEl.value||null;
    var config={};
    p.querySelectorAll('#fwp-details input,#fwp-details select').forEach(function(el){
      var k=el.dataset.key;if(k)config[k]=el.type==='checkbox'?el.checked:el.value;
    });
    config.webinar_type=config.webinar_type||'evergreen';
    await API.patch('/admin/funnels/'+f+'/steps/'+sid,{
      title:title,linked_webinar_id:wid?parseInt(wid):null,config:config
    });
    if(node){var nn=node.querySelector('.fc2-nn');if(nn)nn.textContent=title;}
    p.classList.remove('open');Toast.success('Gespeichert.');
    webCache=null;
  };

  // Loeschen
  p.querySelector('#fwp-d').onclick=async function(){
    if(!confirm('Step wirklich l\u00f6schen?'))return;
    await API.del('/admin/funnels/'+f+'/steps/'+sid);
    p.classList.remove('open');Toast.success('Gel\u00f6scht.');
    setTimeout(function(){Router.navigate('/admin/funnels/'+f);},200);
  };
}

function showDetails(webinars,wid,c){
  var box=document.getElementById('fwp-details');if(!box)return;
  if(!wid){box.innerHTML='';return;}
  var w=webinars.find(function(x){return x.id==wid;});
  if(!w){box.innerHTML='<div style="font-size:11px;color:'+c.mu+'">Webinar nicht gefunden.</div>';return;}

  var typeLabel=w.type==='live'?'Live':'Evergreen';
  var statusMap={upcoming:'\uD83D\uDCC5 Geplant',live:'\uD83D\uDD34 Live',ended:'\u2705 Beendet',draft:'\u270F\uFE0F Entwurf'};
  var statusText=statusMap[w.status]||w.status;
  var date=w.scheduled_at?new Date(w.scheduled_at).toLocaleString('de-DE',{day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'}):'Nicht geplant';

  box.innerHTML=''
    // Info-Card
    +'<div style="background:'+c.bg+';border-radius:10px;padding:12px;margin-bottom:8px">'
    +'<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">'
    +'<span style="font-size:12px;font-weight:600;color:'+c.tx+'">'+H.esc(w.title)+'</span>'
    +'<span style="font-size:10px;padding:2px 8px;border-radius:6px;background:'+c.s2+';color:'+c.mu+'">'+statusText+'</span></div>'
    +'<div style="display:grid;grid-template-columns:1fr 1fr;gap:4px;font-size:10px;color:'+c.mu+'">'
    +'<span>\uD83C\uDFA5 '+typeLabel+'</span>'
    +'<span>\u23F1 '+(w.duration_minutes||'--')+' Min.</span>'
    +'<span>\uD83D\uDCC5 '+date+'</span>'
    +'<span>\uD83D\uDCBA '+(w.seats_sold||0)+'/'+(w.seats_total||'\u221E')+' Pl\u00e4tze</span>'
    +'</div></div>'

    // Webinarraum-Einstellungen
    +'<div style="font-size:10px;font-weight:700;color:'+c.mu+';text-transform:uppercase;letter-spacing:.5px;margin:8px 0 4px">Webinarraum-Einstellungen</div>'

    +'<div style="display:flex;flex-direction:column;gap:6px">'

    +'<label style="display:flex;align-items:center;gap:8px;font-size:11px;color:'+c.tx+';cursor:pointer">'
    +'<input type="checkbox" data-key="chat_enabled" '+(w.chat_enabled!=0?'checked':'')+'>'
    +'\uD83D\uDCAC Live-Chat anzeigen</label>'

    +'<label style="display:flex;align-items:center;gap:8px;font-size:11px;color:'+c.tx+';cursor:pointer">'
    +'<input type="checkbox" data-key="replay_available" '+(w.replay_available!=0?'checked':'')+'>'
    +'\uD83D\uDD01 Replay verf\u00fcgbar</label>'

    +'<label style="display:flex;align-items:center;gap:8px;font-size:11px;color:'+c.tx+';cursor:pointer">'
    +'<input type="checkbox" data-key="exit_popup_enabled" '+(w.exit_popup_enabled==1?'checked':'')+'>'
    +'\uD83D\uDEAA Exit-Popup aktiv</label>'

    +'<label style="display:flex;align-items:center;gap:8px;font-size:11px;color:'+c.tx+';cursor:pointer">'
    +'<input type="checkbox" data-key="registration_required" '+(w.registration_required==1?'checked':'')+'>'
    +'\uD83D\uDD10 Anmeldung erforderlich</label>'

    +'</div>'

    +'<div style="margin-top:8px"><label style="font-size:10px;font-weight:700;color:'+c.mu+';text-transform:uppercase">CTA-Button Text</label>'
    +'<input data-key="cta_button_text" value="'+H.esc(w.cta_button_text||'Jetzt kaufen')+'" style="width:100%;padding:6px 8px;background:'+c.s2+';border:1px solid '+c.bd+';border-radius:6px;color:'+c.tx+';font-size:11px;box-sizing:border-box" /></div>'

    +'<div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-top:4px">'
    +'<div><label style="font-size:10px;font-weight:700;color:'+c.mu+'">CTA nach Sek.</label>'
    +'<input data-key="cta_timestamp" type="number" min="0" value="'+(w.cta_timestamp||0)+'" style="width:100%;padding:6px 8px;background:'+c.s2+';border:1px solid '+c.bd+';border-radius:6px;color:'+c.tx+';font-size:11px;box-sizing:border-box" /></div>'
    +'<div><label style="font-size:10px;font-weight:700;color:'+c.mu+'">Fake Zuschauer</label>'
    +'<input data-key="fake_viewer_count" type="number" min="0" value="'+(w.fake_viewer_count||0)+'" style="width:100%;padding:6px 8px;background:'+c.s2+';border:1px solid '+c.bd+';border-radius:6px;color:'+c.tx+';font-size:11px;box-sizing:border-box" /></div>'
    +'</div>'

    +'<div style="margin-top:6px"><label style="font-size:10px;font-weight:700;color:'+c.mu+'">CTA Link</label>'
    +'<input data-key="cta_url" value="'+H.esc(w.cta_url||'')+'" placeholder="https://..." style="width:100%;padding:6px 8px;background:'+c.s2+';border:1px solid '+c.bd+';border-radius:6px;color:'+c.tx+';font-size:11px;box-sizing:border-box" /></div>';
}

})();
