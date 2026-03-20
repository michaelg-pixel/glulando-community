/**
 * admin-lp-builder-webinar-optin.js v1.0
 * Webinar-Anmelde-Formular Element f\u00fcr den Landing Page Builder.
 * Zeigt: Webinar-Auswahl, Datum/Uhrzeit, Name+Email+Telefon Felder,
 * Anmelde-Button, DSGVO-Checkbox.
 */
(function(){
var Sidebar=window.LPBuilderSidebar;
var Elements=window.LPBuilderElements;
if(!Sidebar||!Elements){return;}

// ── Sidebar: Element einhaengen ──
var _origRP=Sidebar.renderPalette;
Sidebar.renderPalette=function(){
  _origRP();
  var convGrid=document.querySelector('.b-sb-cat[data-cat="conversion"] .b-sb-grid');
  if(convGrid&&!convGrid.querySelector('[data-type="webinar_optin"]')){
    var item=document.createElement('div');
    item.className='b-sb-item';item.draggable=true;
    item.dataset.type='webinar_optin';
    item.innerHTML='<i class="fas fa-calendar-check"></i><span>Webinar-Anmeldung</span>';
    item.addEventListener('dragstart',function(e){Sidebar.onDrag(e,'webinar_optin');});
    item.addEventListener('click',function(){Sidebar.onClick('webinar_optin');});
    convGrid.appendChild(item);
  }
};

// ── Element: create + render ──
var _origCreate=Elements.create;
var _origRender=Elements.render;

Elements.create=function(type){
  if(type==='webinar_optin'){
    return {
      id:'e_'+Math.random().toString(36).substr(2,6),
      type:'webinar_optin',
      content:{
        webinar_id:'',webinar_title:'',scheduled_at:'',duration_minutes:0,
        headline:'Sichere dir deinen Platz!',
        subtext:'Melde dich jetzt kostenlos an:',
        button_text:'Jetzt anmelden',
        show_phone:false,show_date_info:true,show_seats:true,
        gdpr_text:'Ich stimme der Verarbeitung meiner Daten zu.',
        success_text:'Geschafft! Pr\u00fcfe dein Postfach.',
        seats_total:null,seats_sold:0
      },
      styles:{borderRadius:'16px',bgColor:'',accentColor:''}
    };
  }
  return _origCreate(type);
};

Elements.render=function(el){
  if(el.type==='webinar_optin')return renderOptin(el.content,el.styles);
  return _origRender(el);
};

function esc(s){var d=document.createElement('div');d.textContent=s;return d.innerHTML;}
function dk(){return document.body.classList.contains('dark');}

function renderOptin(c,s){
  var bg=s.bgColor||(dk()?'#1e293b':'#f8fafc');
  var acc=s.accentColor||'var(--primary,#8b5cf6)';
  var tx=dk()?'#e2e8f0':'#1f2937';
  var tx2=dk()?'#94a3b8':'#64748b';
  var bd=dk()?'#334155':'#e2e8f0';
  var rad=s.borderRadius||'16px';

  if(!c.webinar_id){
    return '<div style="border:2px dashed #8b5cf6;border-radius:'+rad+';padding:40px;text-align:center;background:rgba(139,92,246,0.05)">'
      +'<i class="fas fa-calendar-check" style="font-size:36px;color:#8b5cf6;margin-bottom:8px;display:block"></i>'
      +'<div style="font-weight:700;font-size:16px;color:#8b5cf6;margin-bottom:4px">Webinar-Anmeldung</div>'
      +'<div style="font-size:13px;color:#64748b">W\u00e4hle ein Webinar in den Einstellungen rechts</div></div>';
  }

  var dateHtml='';
  if(c.show_date_info&&c.scheduled_at){
    try{
      var d=new Date(c.scheduled_at);
      var dStr=d.toLocaleDateString('de-DE',{weekday:'long',day:'numeric',month:'long',year:'numeric'});
      var tStr=d.toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'})+' Uhr';
      dateHtml='<div style="display:flex;align-items:center;gap:8px;padding:10px 14px;background:'+acc+'12;border:1px solid '+acc+'30;border-radius:10px;margin-bottom:14px">'
        +'<span style="font-size:20px">\uD83D\uDCC5</span>'
        +'<div><div style="font-size:13px;font-weight:600;color:'+tx+'">'+esc(dStr)+'</div>'
        +'<div style="font-size:12px;color:'+tx2+'">'+tStr
        +(c.duration_minutes?' \u00b7 '+c.duration_minutes+' Min.':'')+'</div></div></div>';
    }catch(_){}
  }

  var seatsHtml='';
  if(c.show_seats&&c.seats_total){
    var left=Math.max(0,(c.seats_total||0)-(c.seats_sold||0));
    var pct=Math.min(100,((c.seats_sold||0)/(c.seats_total||1))*100);
    var barCol=pct>80?'#ef4444':pct>50?'#f59e0b':'#10b981';
    seatsHtml='<div style="margin-bottom:14px">'
      +'<div style="display:flex;justify-content:space-between;font-size:11px;color:'+tx2+';margin-bottom:4px">'
      +'<span>\uD83D\uDCBA '+left+' Pl\u00e4tze frei</span><span>'+Math.round(pct)+'% belegt</span></div>'
      +'<div style="height:6px;background:'+bd+';border-radius:3px;overflow:hidden">'
      +'<div style="height:100%;width:'+pct+'%;background:'+barCol+';border-radius:3px;transition:width .3s"></div></div></div>';
  }

  var phoneHtml='';
  if(c.show_phone){
    phoneHtml='<div style="margin-bottom:8px">'
      +'<input type="tel" placeholder="Telefon (optional)" disabled style="width:100%;padding:10px 14px;border:1.5px solid '+bd+';border-radius:10px;font-size:13px;background:'+(dk()?'#0f172a':'#fff')+';color:'+tx+';box-sizing:border-box;opacity:.7" /></div>';
  }

  return '<div style="background:'+bg+';border:1px solid '+bd+';border-radius:'+rad+';padding:24px;max-width:440px;margin:0 auto">'
    +'<div style="text-align:center;margin-bottom:16px">'
    +'<div style="font-size:18px;font-weight:700;color:'+tx+';margin-bottom:4px">'+esc(c.headline||'')+'</div>'
    +(c.subtext?'<div style="font-size:13px;color:'+tx2+'">'+esc(c.subtext)+'</div>':'')+'</div>'
    +dateHtml+seatsHtml

    +'<div style="margin-bottom:8px">'
    +'<input type="text" placeholder="Dein Name" disabled style="width:100%;padding:10px 14px;border:1.5px solid '+bd+';border-radius:10px;font-size:13px;background:'+(dk()?'#0f172a':'#fff')+';color:'+tx+';box-sizing:border-box;opacity:.7" /></div>'

    +'<div style="margin-bottom:8px">'
    +'<input type="email" placeholder="Deine E-Mail-Adresse" disabled style="width:100%;padding:10px 14px;border:1.5px solid '+bd+';border-radius:10px;font-size:13px;background:'+(dk()?'#0f172a':'#fff')+';color:'+tx+';box-sizing:border-box;opacity:.7" /></div>'

    +phoneHtml

    +'<div style="margin-bottom:12px">'
    +'<label style="display:flex;align-items:flex-start;gap:8px;font-size:11px;color:'+tx2+';cursor:pointer">'
    +'<input type="checkbox" disabled checked style="margin-top:2px">'
    +'<span>'+esc(c.gdpr_text||'')+'</span></label></div>'

    +'<button disabled style="width:100%;padding:14px;border:none;border-radius:12px;background:'+acc+';color:#fff;font-size:16px;font-weight:700;cursor:default;opacity:.9">'
    +esc(c.button_text||'Jetzt anmelden')+'</button>'

    +'<div style="text-align:center;margin-top:8px;font-size:10px;color:'+tx2+'">'
    +'\uD83D\uDD12 Deine Daten sind sicher. Kein Spam.</div>'
    +'</div>';
}

// ── Settings Panel ──
var webCache=null;
async function loadWebinars(){
  if(webCache)return webCache;
  try{var r=await API.get('/admin/webinars');webCache=r?.webinars||r?.data?.webinars||[];}
  catch(_){webCache=[];}
  return webCache;
}

if(window.LPBuilderSettings){
  var _origRFE=window.LPBuilderSettings.renderForElement;
  window.LPBuilderSettings.renderForElement=function(el,si,ci,ei){
    if(el.type==='webinar_optin'){renderSettings(el,si,ci,ei);return;}
    if(_origRFE)return _origRFE(el,si,ci,ei);
  };
}

async function renderSettings(el,si,ci,ei){
  var panel=document.getElementById('builder-settings-body')||document.getElementById('builder-settings');
  if(!panel)return;
  var c=el.content||{};var s=el.styles||{};
  var webinars=await loadWebinars();
  var opts=webinars.map(function(w){
    var st=w.status==='live'?' \uD83D\uDD34':w.status==='ended'?' \u2705':' \uD83D\uDCC5';
    return '<option value="'+w.id+'"'+(w.id==c.webinar_id?' selected':'')+'>'+esc(w.title)+st+'</option>';
  }).join('');

  panel.innerHTML='<div class="b-settings-section">'
    +'<h4 style="margin:0 0 12px">\uD83D\uDCC5 Webinar-Anmeldung</h4>'

    +'<div class="form-group"><label class="form-label">Webinar ausw\u00e4hlen</label>'
    +'<select class="form-select" id="wo-wid"><option value="">\u2014 Webinar w\u00e4hlen \u2014</option>'+opts+'</select>'
    +(!webinars.length?'<div class="form-hint" style="color:var(--warning)">Noch keine Webinare. <a href="#/admin/webinars" style="color:var(--primary)">Erstellen \u2192</a></div>':'')
    +'</div>'

    +'<div class="form-group"><label class="form-label">\u00dcberschrift</label>'
    +'<input class="form-input" id="wo-hl" value="'+esc(c.headline||'')+'" /></div>'

    +'<div class="form-group"><label class="form-label">Untertext</label>'
    +'<input class="form-input" id="wo-sub" value="'+esc(c.subtext||'')+'" /></div>'

    +'<div class="form-group"><label class="form-label">Button-Text</label>'
    +'<input class="form-input" id="wo-btn" value="'+esc(c.button_text||'')+'" /></div>'

    +'<div class="form-group"><label class="form-label">Erfolgs-Nachricht</label>'
    +'<input class="form-input" id="wo-suc" value="'+esc(c.success_text||'')+'" /></div>'

    +'<div class="form-group"><label class="form-label">DSGVO-Text</label>'
    +'<input class="form-input" id="wo-gdpr" value="'+esc(c.gdpr_text||'')+'" /></div>'

    +'<div class="form-group"><label style="display:flex;align-items:center;gap:8px;cursor:pointer">'
    +'<input type="checkbox" id="wo-phone" '+(c.show_phone?'checked':'')+'>Telefon-Feld anzeigen</label></div>'

    +'<div class="form-group"><label style="display:flex;align-items:center;gap:8px;cursor:pointer">'
    +'<input type="checkbox" id="wo-date" '+(c.show_date_info!==false?'checked':'')+'>Datum/Uhrzeit anzeigen</label></div>'

    +'<div class="form-group"><label style="display:flex;align-items:center;gap:8px;cursor:pointer">'
    +'<input type="checkbox" id="wo-seats" '+(c.show_seats!==false?'checked':'')+'>Platz-Anzeige</label></div>'

    +'<div class="form-group"><label class="form-label">Rahmen-Radius</label>'
    +'<input class="form-input" type="text" id="wo-rad" value="'+(s.borderRadius||'16px')+'" /></div>'

    +'<div class="form-group"><label class="form-label">Akzentfarbe</label>'
    +'<input type="color" id="wo-acc" value="'+(s.accentColor||'#8b5cf6')+'" style="width:48px;height:32px;border:none;cursor:pointer;border-radius:6px" /></div>'

    +'</div>';

  function update(){
    var wid=document.getElementById('wo-wid')?.value||'';
    var sel=webinars.find(function(w){return w.id==wid;});
    LPBuilder.updateElement(si,ci,ei,{
      content:{
        webinar_id:wid,
        webinar_title:sel?.title||'',
        scheduled_at:sel?.scheduled_at||'',
        duration_minutes:sel?.duration_minutes||0,
        seats_total:sel?.seats_total||null,
        seats_sold:sel?.seats_sold||0,
        headline:document.getElementById('wo-hl')?.value||'',
        subtext:document.getElementById('wo-sub')?.value||'',
        button_text:document.getElementById('wo-btn')?.value||'',
        success_text:document.getElementById('wo-suc')?.value||'',
        gdpr_text:document.getElementById('wo-gdpr')?.value||'',
        show_phone:document.getElementById('wo-phone')?.checked||false,
        show_date_info:document.getElementById('wo-date')?.checked??true,
        show_seats:document.getElementById('wo-seats')?.checked??true,
      },
      styles:{
        borderRadius:document.getElementById('wo-rad')?.value||'16px',
        accentColor:document.getElementById('wo-acc')?.value||'',
      }
    });
  }

  ['wo-wid','wo-hl','wo-sub','wo-btn','wo-suc','wo-gdpr','wo-phone','wo-date','wo-seats','wo-rad','wo-acc'].forEach(function(id){
    var el=document.getElementById(id);
    if(el){el.addEventListener('change',update);if(el.type==='text'||el.tagName==='INPUT')el.addEventListener('input',update);}
  });
}

setTimeout(function(){if(Sidebar.renderPalette)Sidebar.renderPalette();},600);
})();
