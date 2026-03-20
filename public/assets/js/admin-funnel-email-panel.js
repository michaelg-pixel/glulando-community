/**
 * admin-funnel-email-panel.js v2.0
 * Email-Sequenz Panel im Funnel Canvas — NUR Autoresponder-Auswahl + KPIs
 * Kein Editor! Admin waehlt Tags/Listen/Automations vom externen Provider.
 */
(function(){
'use strict';

const dk=()=>window.State?.darkMode||document.body.classList.contains('dark');
const C=()=>dk()
  ?{bg:'#1b1e2c',s1:'#222636',s2:'#2a2f45',bd:'#3a4060',acc:'#6c63ff',gr:'#43e5a0',tx:'#e8eaf0',mu:'#8a9ab8',err:'#ff5c6c',warn:'#f59e0b'}
  :{bg:'#f1f5f9',s1:'#fff',s2:'#f8fafc',bd:'#e2e8f0',acc:'#6366f1',gr:'#10b981',tx:'#1e293b',mu:'#94a3b8',err:'#ef4444',warn:'#f59e0b'};

const PROVNAMES={klicktipp:'Klick-Tipp',activecampaign:'ActiveCampaign',getresponse:'GetResponse',
  mailchimp:'Mailchimp',sendinblue:'Brevo',mailjet:'Mailjet',custom:'Custom API'};

const TRIGGERS=[['optin','Nach Opt-in'],['purchase','Nach Kauf'],['no_show','Webinar No-Show'],
  ['webinar_end','Webinar Ende'],['cart_abandon','Checkout-Abbruch'],['manual','Manuell']];

let _fid=0,_sid=0,_arData=null,_stepCfg={};

window.FunnelEmailPanel={

async open(funnelId,stepId){
  _fid=funnelId;_sid=stepId;
  document.getElementById('fep-panel')?.remove();
  const c=C();
  const p=document.createElement('div');p.id='fep-panel';
  p.style.cssText=`position:fixed;right:0;top:0;height:100%;width:400px;max-width:100vw;background:${c.s1};box-shadow:-4px 0 30px ${dk()?'rgba(0,0,0,.5)':'rgba(0,0,0,.1)'};z-index:9999;display:flex;flex-direction:column;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;color:${c.tx}`;

  // Header
  p.innerHTML=`
  <div style="display:flex;align-items:center;gap:10px;padding:14px 16px;border-bottom:1px solid ${c.bd};flex-shrink:0">
    <span style="font-size:18px">&#9993;&#65039;</span>
    <div style="flex:1;min-width:0">
      <div style="font-size:14px;font-weight:700">E-Mail Sequenz</div>
      <div id="fep-status" style="font-size:11px;color:${c.mu}">Lade Autoresponder...</div>
    </div>
    <button id="fep-close" style="background:none;border:none;font-size:20px;color:${c.mu};cursor:pointer;padding:4px">&times;</button>
  </div>
  <div id="fep-body" style="flex:1;overflow-y:auto;padding:16px;display:flex;flex-direction:column;gap:14px">
    <div style="text-align:center;padding:30px 0;color:${c.mu};font-size:12px">Lade...</div>
  </div>`;

  document.body.appendChild(p);
  p.querySelector('#fep-close').onclick=()=>p.remove();

  // Daten laden
  await Promise.all([loadArData(),loadStepConfig()]);
  renderBody();
},
};

async function loadArData(){
  try{const r=await API.get('/admin/autoresponder/data');_arData=r?.data||r||{};}
  catch(e){_arData={connected:false};}
}

async function loadStepConfig(){
  try{const r=await API.get(`/admin/funnels/${_fid}/steps/${_sid}/email-config`);
    _stepCfg=(r?.data||r||{}).config||{};}
  catch(e){_stepCfg={};}
}

function renderBody(){
  const c=C();
  const body=document.getElementById('fep-body');
  const status=document.getElementById('fep-status');
  if(!body)return;

  const ar=_arData||{};
  const connected=ar.connected===true;
  const prov=ar.provider||'';
  const provName=PROVNAMES[prov]||prov||'Keiner';

  // Status Badge
  if(status){
    status.innerHTML=connected
      ?`<span style="color:${c.gr}">&#10003;</span> ${H.esc(provName)} verbunden`
      :`<span style="color:${c.err}">&#9679;</span> Nicht verbunden`;
  }

  // Nicht verbunden → Link zu Einstellungen
  if(!connected){
    body.innerHTML=`
    <div style="background:${c.bg};border-radius:12px;padding:20px;text-align:center">
      <div style="font-size:36px;margin-bottom:10px">&#128233;</div>
      <div style="font-size:13px;font-weight:600;margin-bottom:6px">Kein Autoresponder verbunden</div>
      <div style="font-size:11px;color:${c.mu};margin-bottom:16px;line-height:1.5">
        Verbinde deinen E-Mail-Anbieter (Klick-Tipp, ActiveCampaign, GetResponse, etc.) unter den Einstellungen, um E-Mail Sequenzen im Funnel zu nutzen.
      </div>
      <button id="fep-goto-settings" style="background:${c.acc};color:#fff;border:none;border-radius:8px;padding:10px 20px;font-size:12px;font-weight:600;cursor:pointer">
        &#9881;&#65039; Zu den E-Mail-Einstellungen
      </button>
    </div>`;
    body.querySelector('#fep-goto-settings')?.addEventListener('click',()=>{
      document.getElementById('fep-panel')?.remove();
      document.getElementById('fc2')?.remove();
      document.body.style.overflow='';
      Router.navigate('/admin/settings/email');
    });
    return;
  }

  // Verbunden → Auswahl-Panel
  const lists=ar.lists||[];
  const tags=ar.tags||[];
  const autos=ar.automations||[];
  const hasLists=lists.length>0;
  const hasTags=tags.length>0;
  const hasAutos=autos.length>0;

  let html=`
  <div style="background:${c.bg};border-radius:10px;padding:12px;display:flex;align-items:center;gap:10px">
    <div style="width:36px;height:36px;border-radius:8px;background:${c.gr}20;display:flex;align-items:center;justify-content:center;font-size:16px;flex-shrink:0">&#10003;</div>
    <div style="flex:1;min-width:0">
      <div style="font-size:12px;font-weight:600">${H.esc(provName)}</div>
      <div style="font-size:10px;color:${c.mu}">${lists.length} Listen &middot; ${tags.length} Tags &middot; ${autos.length} Automations</div>
    </div>
  </div>`;

  // Trigger Event
  html+=`<div>
    <label style="font-size:10px;font-weight:700;color:${c.mu};text-transform:uppercase;letter-spacing:.5px;display:block;margin-bottom:4px">Trigger-Event</label>
    <select id="fep-trigger" style="width:100%;padding:9px 10px;background:${c.s2};border:1px solid ${c.bd};border-radius:8px;color:${c.tx};font-size:12px">
      ${TRIGGERS.map(([v,l])=>`<option value="${v}" ${_stepCfg.trigger_event===v?'selected':''}>${l}</option>`).join('')}
    </select>
  </div>`;

  // Tag-Auswahl
  if(hasTags){
    html+=`<div>
      <label style="font-size:10px;font-weight:700;color:${c.mu};text-transform:uppercase;letter-spacing:.5px;display:block;margin-bottom:4px">Tag zuweisen</label>
      <select id="fep-tag" style="width:100%;padding:9px 10px;background:${c.s2};border:1px solid ${c.bd};border-radius:8px;color:${c.tx};font-size:12px">
        <option value="">-- Kein Tag --</option>
        ${tags.map(t=>`<option value="${H.esc(t.id)}" ${_stepCfg.autoresponder_tag==t.id?'selected':''}>${H.esc(t.name)}</option>`).join('')}
      </select>
      <div style="font-size:10px;color:${c.mu};margin-top:3px">Wird beim Trigger-Event automatisch gesetzt</div>
    </div>`;
  }

  // Listen-Auswahl
  if(hasLists){
    html+=`<div>
      <label style="font-size:10px;font-weight:700;color:${c.mu};text-transform:uppercase;letter-spacing:.5px;display:block;margin-bottom:4px">In Liste eintragen</label>
      <select id="fep-list" style="width:100%;padding:9px 10px;background:${c.s2};border:1px solid ${c.bd};border-radius:8px;color:${c.tx};font-size:12px">
        <option value="">-- Keine Liste --</option>
        ${lists.map(l=>`<option value="${H.esc(l.id)}" ${_stepCfg.autoresponder_list==l.id?'selected':''}>${H.esc(l.name)}</option>`).join('')}
      </select>
    </div>`;
  }

  // Automation-Auswahl
  if(hasAutos){
    html+=`<div>
      <label style="font-size:10px;font-weight:700;color:${c.mu};text-transform:uppercase;letter-spacing:.5px;display:block;margin-bottom:4px">Automation starten</label>
      <select id="fep-auto" style="width:100%;padding:9px 10px;background:${c.s2};border:1px solid ${c.bd};border-radius:8px;color:${c.tx};font-size:12px">
        <option value="">-- Keine Automation --</option>
        ${autos.map(a=>`<option value="${H.esc(a.id)}" ${_stepCfg.autoresponder_automation==a.id?'selected':''}>${H.esc(a.name)}</option>`).join('')}
      </select>
    </div>`;
  }

  // Kein Tag/Liste/Automation verfuegbar
  if(!hasTags&&!hasLists&&!hasAutos){
    html+=`<div style="background:${c.warn}10;border:1px solid ${c.warn}30;border-radius:8px;padding:10px;font-size:11px;color:${c.warn}">
      Keine Listen, Tags oder Automations gefunden. Erstelle diese zuerst in deinem ${H.esc(provName)}-Account.
    </div>`;
  }

  // KPIs
  html+=`<div>
    <label style="font-size:10px;font-weight:700;color:${c.mu};text-transform:uppercase;letter-spacing:.5px;display:block;margin-bottom:6px">Performance</label>
    <div id="fep-kpis" style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px">
      ${kpiCard(c,'Gesendet','--',c.acc)}
      ${kpiCard(c,'Geoeffnet','--',c.gr)}
      ${kpiCard(c,'Geklickt','--',c.warn)}
    </div>
    <button id="fep-refresh" style="width:100%;margin-top:8px;padding:7px;background:${c.s2};border:1px solid ${c.bd};border-radius:8px;font-size:11px;color:${c.mu};cursor:pointer">
      &#128260; KPIs aktualisieren
    </button>
  </div>`;

  // Speichern + Einstellungen
  html+=`
  <button id="fep-save" style="width:100%;padding:11px;background:${c.acc};color:#fff;border:none;border-radius:8px;font-size:13px;font-weight:600;cursor:pointer">
    &#128190; Speichern
  </button>
  <button id="fep-settings" style="width:100%;padding:9px;background:transparent;border:1px solid ${c.bd};border-radius:8px;font-size:11px;color:${c.mu};cursor:pointer">
    &#9881;&#65039; Autoresponder-Einstellungen
  </button>`;

  body.innerHTML=html;

  // Events
  body.querySelector('#fep-save')?.addEventListener('click',saveConfig);
  body.querySelector('#fep-refresh')?.addEventListener('click',refreshKpis);
  body.querySelector('#fep-settings')?.addEventListener('click',()=>{
    document.getElementById('fep-panel')?.remove();
    document.getElementById('fc2')?.remove();
    document.body.style.overflow='';
    Router.navigate('/admin/settings/email');
  });

  // KPIs initial laden
  refreshKpis();
}

function kpiCard(c,label,value,color){
  return `<div style="background:${c.bg};border-radius:8px;padding:10px 6px;text-align:center">
    <div style="font-size:18px;font-weight:700;color:${color}">${value}</div>
    <div style="font-size:9px;color:${c.mu};margin-top:2px">${label}</div>
  </div>`;
}

async function saveConfig(){
  const btn=document.getElementById('fep-save');
  if(!btn)return;
  btn.disabled=true;btn.textContent='Speichert...';
  const payload={
    trigger_event:document.getElementById('fep-trigger')?.value||'optin',
    autoresponder_tag:document.getElementById('fep-tag')?.value||'',
    autoresponder_list:document.getElementById('fep-list')?.value||'',
    autoresponder_automation:document.getElementById('fep-auto')?.value||'',
  };
  try{
    await API.patch(`/admin/funnels/${_fid}/steps/${_sid}/email-config`,payload);
    Toast.success('E-Mail-Konfiguration gespeichert!');
  }catch(e){Toast.error('Fehler beim Speichern.');}
  btn.disabled=false;btn.innerHTML='&#128190; Speichern';
}

async function refreshKpis(){
  const c=C();
  const box=document.getElementById('fep-kpis');
  const btn=document.getElementById('fep-refresh');
  if(!box)return;
  if(btn){btn.disabled=true;btn.textContent='Lade...';}
  try{
    const r=await API.get(`/admin/funnels/${_fid}/emails/stats`);
    const s=r?.data?.analysis||r?.analysis||{};
    const sent=s.total_sent||0;
    const opened=s.total_opened||0;
    const clicked=s.total_clicked||0;
    const openRate=sent>0?Math.round(opened/sent*100):0;
    const clickRate=sent>0?Math.round(clicked/sent*100):0;
    box.innerHTML=kpiCard(c,'Gesendet',fmtNum(sent),c.acc)
      +kpiCard(c,'Geoeffnet',openRate+'%',c.gr)
      +kpiCard(c,'Geklickt',clickRate+'%',c.warn);
  }catch(e){
    box.innerHTML=kpiCard(c,'Gesendet','0',c.acc)
      +kpiCard(c,'Geoeffnet','0%',c.gr)
      +kpiCard(c,'Geklickt','0%',c.warn);
  }
  if(btn){btn.disabled=false;btn.innerHTML='&#128260; KPIs aktualisieren';}
}

function fmtNum(n){
  if(n>=1000000)return (n/1000000).toFixed(1)+'M';
  if(n>=1000)return (n/1000).toFixed(1)+'K';
  return String(n);
}

})();
