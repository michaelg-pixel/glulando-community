/**
 * glulando — SmartCRM v2.4 — Dark Mode Fix + Email-Preview + Auto-Call
 * v2.4: Dark Mode komplett, alle Fallbacks auf CSS-Variablen
 */
(function(){
if(typeof Router==='undefined')return;

const STAGES=[{k:'new',l:'Neu',c:'#3b82f6'},{k:'contacted',l:'Kontaktiert',c:'#8b5cf6'},{k:'qualified',l:'Qualifiziert',c:'#f59e0b'},{k:'proposal',l:'Angebot',c:'#ec4899'},{k:'won',l:'Gewonnen',c:'#16a34a'}];
const SOURCES=['manual','webinar','form','import','referral','other'];

window.PageCRM=async function(_,el){
Layout.setTitle('SmartCRM');
el.innerHTML='<div id="crm-root"><div class="skeleton" style="height:500px"></div></div>';
const[pipeData,S,tel]=await Promise.all([API.get('/crm/pipeline'),API.get('/crm/stats'),API.get('/crm/telephony-status').catch(()=>({active:false}))]);
const root=document.getElementById('crm-root');
if(!pipeData?.pipeline){root.innerHTML=empty();return;}
let tab=0,selLead=null,wizOpen=false,allLeads=[];
Object.values(pipeData.pipeline).forEach(s=>s.leads.forEach(l=>allLeads.push(l)));

function render(){
root.innerHTML=`${css()}
<div class="crm-stats">${stat('Leads',S?.total||0)}${stat('Pipeline-Wert',H.formatEur(S?.pipeline_value||0))}${stat('Conversion',(S?.conversion_rate||0)+'%')}${stat('Gewonnen',H.formatEur(S?.won_value||0),'#16a34a')}</div>
<div class="crm-toolbar">
<button class="crm-btn ${wizOpen?'crm-btn-on':''}" onclick="CRM.toggleWiz()">✦ KI-Wizard</button>
<button class="crm-btn" onclick="CRM.aiAnalyse()">📊 Analyse</button>
<button class="crm-btn" onclick="CRM.openModal()">+ Neuer Lead</button>
<span style="margin-left:auto;font-size:11px;display:flex;align-items:center;gap:4px"><span style="width:6px;height:6px;border-radius:50%;background:${tel?.active?'#16a34a':'#94a3b8'}"></span>Telefonie ${tel?.active?'aktiv':'inaktiv'}</span>
</div>
${wizOpen?renderWiz():''}
<div class="crm-tabs">${['Pipeline','Kontakte','Telefonie'].map((t,i)=>`<button class="crm-tab ${i===tab?'on':''}" onclick="CRM.tab(${i})">${t}</button>`).join('')}</div>
<div id="crm-view"></div>`;
renderView();
}

function renderView(){const v=document.getElementById('crm-view');if(!v)return;if(tab===0)renderPipe(v);else if(tab===1)renderList(v);else renderTel(v);}

function renderPipe(v){
v.innerHTML=`<div class="crm-kb">${STAGES.map(s=>{
const p=pipeData.pipeline[s.k]||{leads:[],count:0,value:0};
return`<div class="crm-col"><div class="crm-col-h"><span style="color:${s.c}">${s.l}</span><em>${p.count} · ${H.formatEur(p.value)}</em></div>
<div class="crm-cards" data-stage="${s.k}" ondragover="event.preventDefault();this.classList.add('drag-over')" ondragleave="this.classList.remove('drag-over')" ondrop="CRM.drop(event,'${s.k}')">
${p.leads.map(l=>card(l)).join('')}</div></div>`;}).join('')}</div>`;
}

function card(l){
const sc=l.score>=75?'hot':l.score>=45?'warm':'cold';
return`<div class="crm-cd" draggable="true" ondragstart="CRM.ds(event,${l.id})" ondragend="CRM.de(event)" onclick="CRM.openModal(${l.id})">
<div class="crm-cd-top"><span class="crm-cd-name">${H.esc(l.name||l.first_name)}</span><span class="crm-score sc-${sc}">${l.score}</span></div>
<div class="crm-cd-meta">${H.esc(l.company||l.email)}${l.source&&l.source!=='manual'?' · <span class="crm-src">'+l.source+'</span>':''}</div>
${l.value_eur>0?`<div class="crm-cd-val">${H.formatEur(l.value_eur)}</div>`:''}
<div class="crm-cd-actions"><span class="crm-act" onclick="event.stopPropagation();CRM.aiScore(${l.id})">✦ Score</span><span class="crm-act" onclick="event.stopPropagation();CRM.aiEmail(${l.id})">✉</span>${l.phone?`<span class="crm-act" onclick="event.stopPropagation();CRM.call(${l.id})">📞</span>`:''}</div></div>`;
}

function renderWiz(){
const hot=allLeads.filter(l=>l.score>=75&&l.stage!=='won');
const overdue=allLeads.filter(l=>l.next_followup_at&&new Date(l.next_followup_at)<new Date());
let msg='';
if(hot.length)msg+=`<b>${hot[0].name}</b> (Score ${hot[0].score}) ist kaufbereit — sofort kontaktieren! `;
if(overdue.length)msg+=`${overdue.length} Follow-ups überfällig. `;
if(!msg)msg='Pipeline sieht gut aus — alle Leads auf Kurs.';
return`<div class="crm-wiz"><h3>✦ KI-Wizard empfiehlt</h3><div class="crm-wiz-msg">${msg}</div><div class="crm-wiz-btns">
${hot.length?`<button class="crm-wiz-btn" onclick="CRM.aiEmail(${hot[0].id})">✉ ${hot[0].name} anschreiben</button>`:''}
<button class="crm-wiz-btn" onclick="CRM.aiAnalyse()">📊 Pipeline analysieren</button></div></div>`;
}

function renderList(v){
v.innerHTML=`<input class="form-input" placeholder="Suche…" style="margin-bottom:10px" oninput="CRM.filter(this.value)">
<div id="crm-clist" class="crm-clist">
${allLeads.map(l=>{
return`<div class="crm-contact" onclick="CRM.openModal(${l.id})" data-s="${(l.name+l.email+(l.company||'')).toLowerCase()}">
<div class="crm-avatar">${(l.first_name||'?')[0]}${(l.last_name||'')[0]||''}</div>
<div style="flex:1;min-width:0"><div style="font-weight:600;font-size:13px">${H.esc(l.name)}</div><div style="font-size:11px;color:var(--text-muted)">${H.esc(l.email)}</div></div>
<div style="text-align:right"><span class="crm-score sc-${l.score>=75?'hot':l.score>=45?'warm':'cold'}">${l.score}</span></div></div>`;}).join('')}</div>`;
}

function renderTel(v){
const callable=allLeads.filter(l=>l.phone&&l.stage!=='won'&&l.stage!=='lost').sort((a,b)=>b.score-a.score);
v.innerHTML=`<div class="crm-tel-settings">
<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px"><b style="font-size:13px">📞 Auto-Anruf Einstellungen</b>
<span style="font-size:11px;padding:3px 10px;border-radius:8px;background:${tel?.active?'rgba(22,163,106,.15)':'rgba(220,38,38,.15)'};color:${tel?.active?'#16a34a':'#dc2626'};font-weight:600">${tel?.active?'Aktiv':'Inaktiv'}</span></div>
<p style="font-size:11px;color:var(--text-muted);margin:0 0 10px">Wenn aktiv, ruft die KI neue Leads automatisch an (nur Leads mit Telefonnummer, Score ≥ 50).</p>
<div style="display:flex;gap:8px;flex-wrap:wrap">
<button class="crm-btn" onclick="CRM.autoCallAll()" ${!tel?.active?'disabled style="opacity:.5"':''}>⚡ Alle Hot-Leads jetzt anrufen</button>
<span style="font-size:11px;color:var(--text-muted);align-self:center">${callable.length} Leads mit Telefonnr.</span></div></div>
<div style="font-size:12px;font-weight:600;margin-bottom:8px">Leads mit Telefonnummer</div>
${callable.map(l=>`<div class="crm-tel-card"><div style="display:flex;justify-content:space-between;align-items:center">
<div><b style="font-size:13px">${H.esc(l.name)}</b> <span class="crm-score sc-${l.score>=75?'hot':l.score>=45?'warm':'cold'}">${l.score}</span></div>
<span style="font-size:12px;color:var(--text-muted)">${H.esc(l.phone)}</span></div>
<div style="display:flex;gap:6px;margin-top:6px">
<span class="crm-act" onclick="CRM.call(${l.id})">📞 Jetzt anrufen</span>
<span class="crm-act" onclick="CRM.aiEmail(${l.id})">✉ Email</span></div></div>`).join('')||'<p style="text-align:center;color:var(--text-muted);padding:40px">Keine Leads mit Telefonnummer</p>'}`;
}

// ═══════ EMAIL VORSCHAU MODAL ═══════
function showEmailModal(leadId, subject, body, leadEmail, leadName){
const bg=document.createElement('div');bg.className='crm-modal-bg';bg.onclick=e=>{if(e.target===bg)bg.remove();};
bg.innerHTML=`<div class="crm-modal">
<div class="crm-modal-h"><h3>✉ Email-Vorschau</h3><button class="crm-modal-x" onclick="this.closest('.crm-modal-bg').remove()">✕</button></div>
<div class="crm-modal-body">
<div style="font-size:11px;color:var(--text-muted);margin-bottom:10px">An: <b>${H.esc(leadName)}</b> &lt;${H.esc(leadEmail)}&gt;</div>
<div class="crm-fg"><label>Betreff</label><input id="em-subj" class="form-input" value="${H.esc(subject)}"></div>
<div class="crm-fg"><label>Nachricht</label><textarea id="em-body" class="form-input" rows="8" style="font-size:13px;line-height:1.5">${H.esc(body)}</textarea></div>
<div class="crm-modal-f">
<button class="crm-btn" onclick="this.closest('.crm-modal-bg').remove()">Abbrechen</button>
<button id="em-send" class="btn btn-primary btn-sm" onclick="CRM.sendEmail(${leadId})">📨 Jetzt senden</button>
</div></div></div>`;
document.body.appendChild(bg);
}

// ═══════ ANALYSE MODAL ═══════
function showAnalyseModal(analysis){
const bg=document.createElement('div');bg.className='crm-modal-bg';bg.onclick=e=>{if(e.target===bg)bg.remove();};
const hotHtml=(analysis.hot_leads||[]).map(h=>`<div style="display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid var(--border)"><b style="font-size:13px">${H.esc(h.name)}</b><span style="font-size:12px;color:var(--text-muted)">${H.esc(h.action)}</span></div>`).join('');
const recHtml=(analysis.recommendations||[]).map(r=>`<div style="padding:4px 0;font-size:12px">• ${H.esc(r)}</div>`).join('');
bg.innerHTML=`<div class="crm-modal">
<div class="crm-modal-h"><h3>📊 Pipeline-Analyse</h3><button class="crm-modal-x" onclick="this.closest('.crm-modal-bg').remove()">✕</button></div>
<div class="crm-modal-body">
<div class="crm-analyse-box">${H.esc(analysis.pipeline_health||'Keine Analyse verfügbar')}</div>
${hotHtml?`<div style="margin-bottom:12px"><div style="font-size:11px;font-weight:600;text-transform:uppercase;color:var(--text-muted);margin-bottom:6px">🔥 Hot Leads</div>${hotHtml}</div>`:''}
${recHtml?`<div><div style="font-size:11px;font-weight:600;text-transform:uppercase;color:var(--text-muted);margin-bottom:6px">💡 Empfehlungen</div>${recHtml}</div>`:''}
<div class="crm-modal-f"><button class="crm-btn" onclick="this.closest('.crm-modal-bg').remove()">Schließen</button></div>
</div></div>`;
document.body.appendChild(bg);
}

// ═══════ LEAD MODAL (Create/Edit) ═══════
async function openModal(leadId){
let lead=null,acts=[];
if(leadId){const d=await API.get(`/crm/leads/${leadId}`);lead=d?.lead;acts=d?.activities||[];}
const isEdit=!!lead;
const bg=document.createElement('div');bg.className='crm-modal-bg';bg.onclick=e=>{if(e.target===bg)bg.remove();};
const stOpts=STAGES.map(s=>`<option value="${s.k}" ${lead?.stage===s.k?'selected':''}>${s.l}</option>`).join('')+'<option value="lost"'+(lead?.stage==='lost'?' selected':'')+'>Verloren</option>';
const srcOpts=SOURCES.map(s=>`<option value="${s}" ${lead?.source===s?'selected':''}>${s}</option>`).join('');
bg.innerHTML=`<div class="crm-modal">
<div class="crm-modal-h"><h3>${isEdit?'Lead bearbeiten':'Neuer Lead'}</h3><button class="crm-modal-x" onclick="this.closest('.crm-modal-bg').remove()">✕</button></div>
<form id="crm-form" class="crm-modal-body">
<div class="crm-form-row"><div class="crm-fg"><label>Vorname</label><input name="first_name" class="form-input" value="${H.esc(lead?.first_name||'')}"></div>
<div class="crm-fg"><label>Nachname</label><input name="last_name" class="form-input" value="${H.esc(lead?.last_name||'')}"></div></div>
<div class="crm-fg"><label>E-Mail *</label><input name="email" type="email" class="form-input" value="${H.esc(lead?.email||'')}" required></div>
<div class="crm-form-row"><div class="crm-fg"><label>Telefon</label><input name="phone" class="form-input" value="${H.esc(lead?.phone||'')}"></div>
<div class="crm-fg"><label>Firma</label><input name="company" class="form-input" value="${H.esc(lead?.company||'')}"></div></div>
<div class="crm-form-row"><div class="crm-fg"><label>Stage</label><select name="stage" class="form-input">${stOpts}</select></div>
<div class="crm-fg"><label>Quelle</label><select name="source" class="form-input">${srcOpts}</select></div></div>
<div class="crm-form-row"><div class="crm-fg"><label>Wert (€)</label><input name="value_eur" type="number" step="0.01" class="form-input" value="${lead?.value_eur||0}"></div>
<div class="crm-fg"><label>Score</label><input name="score" type="number" min="0" max="100" class="form-input" value="${lead?.score||0}"></div></div>
<div class="crm-fg"><label>Notizen</label><textarea name="notes" class="form-input" rows="2">${H.esc(lead?.notes||'')}</textarea></div>
${isEdit?`<div style="display:flex;gap:6px;margin:8px 0;flex-wrap:wrap">
<button type="button" class="crm-btn" onclick="CRM.aiScore(${lead.id});this.closest('.crm-modal-bg').remove()">✦ Score</button>
<button type="button" class="crm-btn" onclick="CRM.aiEmail(${lead.id});this.closest('.crm-modal-bg').remove()">✉ Email</button>
${lead.phone?`<button type="button" class="crm-btn" onclick="CRM.call(${lead.id});this.closest('.crm-modal-bg').remove()">📞 Anruf</button>`:''}
<button type="button" class="crm-btn" style="color:#dc2626;margin-left:auto" onclick="CRM.del(${lead.id});this.closest('.crm-modal-bg').remove()">Löschen</button></div>`:''}
<div class="crm-modal-f"><button type="button" class="crm-btn" onclick="this.closest('.crm-modal-bg').remove()">Abbrechen</button>
<button type="submit" class="btn btn-primary btn-sm">${isEdit?'Speichern':'Lead erstellen'}</button></div>
</form>
${acts.length?`<div class="crm-tl"><div style="font-size:12px;font-weight:600;margin-bottom:6px;padding:0 16px">Aktivitäten</div>${acts.slice(0,8).map(a=>`<div class="crm-tl-i"><div class="crm-tl-d">${{email:'✉',call:'📞',ai_analysis:'✦',note:'📝'}[a.type]||'•'} ${H.ago(a.created_at)} — ${H.esc(a.subject)}</div></div>`).join('')}</div>`:''}
</div>`;
document.body.appendChild(bg);
bg.querySelector('#crm-form').addEventListener('submit',async e=>{
e.preventDefault();const fd=new FormData(e.target);const d=Object.fromEntries(fd);
d.value_eur=parseFloat(d.value_eur)||0;d.score=parseInt(d.score)||0;
const btn=e.target.querySelector('[type=submit]');btn.disabled=true;btn.textContent='Speichert…';
let ok;
if(isEdit){ok=await API.patch(`/crm/leads/${lead.id}`,d);}else{if(!d.email){Toast.error('E-Mail erforderlich');btn.disabled=false;return;}ok=await API.post('/crm/leads',d);}
if(ok){Toast.success(isEdit?'Gespeichert':'Erstellt');bg.remove();Router.navigate('/crm');}else{btn.disabled=false;btn.textContent=isEdit?'Speichern':'Erstellen';}
});
}

function stat(l,v,c){return`<div class="crm-stat"><small>${l}</small><b${c?' style="color:'+c+'"':''}>${v}</b></div>`;}

// ═══════ Actions ═══════
let dragId=null;
window.CRM={
ds(e,id){dragId=id;e.target.classList.add('dragging');e.dataTransfer.effectAllowed='move';},
de(e){e.target.classList.remove('dragging');document.querySelectorAll('.drag-over').forEach(x=>x.classList.remove('drag-over'));},
async drop(e,stage){e.preventDefault();e.currentTarget.classList.remove('drag-over');if(!dragId)return;
const r=await API.patch(`/crm/leads/${dragId}/stage`,{stage});
if(r){Toast.success('Verschoben');const l=allLeads.find(x=>x.id===dragId);if(l){pipeData.pipeline[l.stage].leads=pipeData.pipeline[l.stage].leads.filter(x=>x.id!==dragId);pipeData.pipeline[l.stage].count--;l.stage=stage;if(!pipeData.pipeline[stage])pipeData.pipeline[stage]={leads:[],count:0,value:0};pipeData.pipeline[stage].leads.push(l);pipeData.pipeline[stage].count++;}render();}dragId=null;},
tab(i){tab=i;render();},
toggleWiz(){wizOpen=!wizOpen;render();},
openModal(id){openModal(id);},
filter(q){q=q.toLowerCase();document.querySelectorAll('.crm-contact').forEach(r=>{r.style.display=r.dataset.s.includes(q)?'flex':'none';});},
async aiScore(id){Toast.info('KI berechnet Score…');const r=await API.post(`/crm/leads/${id}/ai-score`);if(r)Toast.success(`Score: ${r.score} — ${r.reason||''}`);setTimeout(()=>Router.navigate('/crm'),800);},
async aiEmail(id){
  Toast.info('KI generiert Email…');
  const r=await API.post(`/crm/leads/${id}/ai-email`,{tone:'professionell-freundlich',goal:'Follow-up'});
  if(r?.email){
    const em=r.email;
    const lead=allLeads.find(l=>l.id===id);
    showEmailModal(id, em.subject||'Follow-up', em.body||'', r.lead_email||lead?.email||'', r.lead_name||lead?.name||'');
  }
},
async sendEmail(leadId){
  const subj=document.getElementById('em-subj')?.value||'';
  const body=document.getElementById('em-body')?.value||'';
  if(!subj||!body){Toast.error('Betreff und Text erforderlich');return;}
  const btn=document.getElementById('em-send');if(btn){btn.disabled=true;btn.textContent='Sendet…';}
  const r=await API.post(`/crm/leads/${leadId}/send-email`,{subject:subj,body:body});
  if(r?.sent){Toast.success('Email gesendet!');document.querySelector('.crm-modal-bg')?.remove();setTimeout(()=>Router.navigate('/crm'),500);}
  else{Toast.error('Senden fehlgeschlagen');if(btn){btn.disabled=false;btn.textContent='📨 Jetzt senden';}}
},
async aiAnalyse(){
  Toast.info('Analysiere Pipeline…');
  const r=await API.post('/crm/ai-analyse');
  if(r?.analysis) showAnalyseModal(r.analysis);
  else Toast.error('Analyse fehlgeschlagen');
},
async del(id){if(!confirm('Lead wirklich löschen?'))return;await API.del(`/crm/leads/${id}`);Toast.success('Gelöscht');Router.navigate('/crm');},
async call(id){
  Toast.info('Starte KI-Anruf…');
  const r=await API.post(`/crm/leads/${id}/trigger-call`);
  if(r?.call_id)Toast.success('Anruf gestartet!');
  else if(r?.message)Toast.error(r.message);
  else Toast.error('Anruf fehlgeschlagen');
},
async autoCallAll(){
  const hot=allLeads.filter(l=>l.phone&&l.score>=50&&l.stage!=='won'&&l.stage!=='lost');
  if(!hot.length){Toast.info('Keine qualifizierten Leads');return;}
  if(!confirm(`${hot.length} Leads jetzt anrufen?`))return;
  Toast.info(`Starte ${hot.length} Anrufe…`);
  let ok=0;
  for(const l of hot.slice(0,5)){
    const r=await API.post(`/crm/leads/${l.id}/trigger-call`);
    if(r?.call_id)ok++;
  }
  Toast.success(`${ok} Anrufe gestartet!`);
}
};

function empty(){return`<div style="text-align:center;padding:60px"><div style="font-size:48px;margin-bottom:16px">🎯</div><h3>SmartCRM ist bereit</h3><p style="color:var(--text-muted);margin-bottom:20px">Erstelle deinen ersten Lead.</p><button class="btn btn-primary" onclick="CRM.openModal()">+ Ersten Lead erstellen</button></div>`;}

function css(){return`<style>
.crm-stats{display:flex;gap:8px;margin-bottom:12px;flex-wrap:wrap}
.crm-stat{flex:1;min-width:100px;background:var(--bg-card);border:1px solid var(--border);border-radius:10px;padding:10px 14px}
.crm-stat small{font-size:10px;color:var(--text-muted);text-transform:uppercase;letter-spacing:.5px}
.crm-stat b{font-size:20px;display:block;margin-top:2px;color:var(--text)}
.crm-toolbar{display:flex;gap:6px;margin-bottom:10px;flex-wrap:wrap;align-items:center}
.crm-btn{padding:7px 14px;font-size:12px;border-radius:8px;border:1px solid var(--border);background:var(--bg-card);cursor:pointer;display:flex;align-items:center;gap:5px;color:var(--text);transition:all .15s}
.crm-btn:hover{background:var(--bg-input);border-color:var(--primary)}
.crm-btn-on{background:var(--primary)!important;color:#fff!important;border-color:var(--primary)!important}
.crm-tabs{display:flex;gap:0;border-bottom:1px solid var(--border);margin-bottom:12px}
.crm-tab{padding:8px 16px;font-size:13px;cursor:pointer;border-bottom:2px solid transparent;color:var(--text-muted);background:none;border-top:0;border-left:0;border-right:0}
.crm-tab.on{color:var(--primary);border-bottom-color:var(--primary);font-weight:600}
.crm-kb{display:flex;gap:10px;overflow-x:auto;padding-bottom:8px;height:calc(100vh - 340px);min-height:400px}
.crm-col{min-width:190px;flex:1;background:var(--bg-input);border-radius:12px;padding:8px;display:flex;flex-direction:column;min-height:0}
.crm-col-h{font-size:11px;font-weight:600;color:var(--text-muted);padding:4px 6px 8px;display:flex;justify-content:space-between;text-transform:uppercase;letter-spacing:.5px;flex-shrink:0}
.crm-cards{display:flex;flex-direction:column;gap:6px;flex:1;min-height:50px;border-radius:8px;transition:background .15s;overflow-y:auto;padding-right:2px}
.crm-cards.drag-over{background:rgba(59,130,246,.12)}
.crm-cards::-webkit-scrollbar{width:4px}.crm-cards::-webkit-scrollbar-thumb{background:var(--border);border-radius:4px}
.crm-cd{background:var(--bg-card);border:1px solid var(--border);border-radius:10px;padding:10px 12px;cursor:grab;transition:all .15s;flex-shrink:0}
.crm-cd:hover{border-color:var(--primary);box-shadow:0 2px 8px rgba(59,130,246,.15)}.crm-cd.dragging{opacity:.3}
.crm-cd-top{display:flex;justify-content:space-between;align-items:center}
.crm-cd-name{font-size:13px;font-weight:600;color:var(--text)}
.crm-cd-meta{font-size:11px;color:var(--text-muted);margin-top:3px}
.crm-cd-val{font-size:11px;font-weight:600;color:var(--primary-light);margin-top:4px}
.crm-score{font-size:10px;font-weight:600;padding:2px 7px;border-radius:10px}
.sc-hot{background:rgba(220,38,38,.15);color:#f87171}
.sc-warm{background:rgba(217,119,6,.15);color:#fbbf24}
.sc-cold{background:rgba(37,99,235,.15);color:#60a5fa}
.crm-cd-actions{display:none;margin-top:6px;gap:4px}
.crm-cd:hover .crm-cd-actions{display:flex}
.crm-act{font-size:10px;padding:3px 8px;border-radius:6px;border:1px solid var(--border);background:var(--bg-card);cursor:pointer;color:var(--text-secondary)}
.crm-act:hover{background:var(--primary);color:#fff;border-color:var(--primary)}
.crm-src{font-size:9px;padding:1px 6px;border-radius:4px;background:rgba(37,99,235,.15);color:#60a5fa;font-weight:600}
.crm-wiz{background:var(--bg-input);border:1px solid var(--border);border-radius:12px;padding:14px;margin-bottom:12px}
.crm-wiz h3{font-size:14px;font-weight:600;margin-bottom:6px;color:var(--text)}
.crm-wiz-msg{font-size:12px;line-height:1.5;color:var(--text-secondary);margin-bottom:8px}
.crm-wiz-btns{display:flex;gap:6px;flex-wrap:wrap}
.crm-wiz-btn{padding:5px 11px;font-size:11px;border-radius:8px;border:1px solid var(--primary-light);color:var(--primary-light);background:transparent;cursor:pointer;font-weight:500}
.crm-wiz-btn:hover{background:var(--primary);color:#fff}
.crm-clist{background:var(--bg-card);border:1px solid var(--border);border-radius:12px;overflow:hidden}
.crm-contact{display:flex;align-items:center;gap:10px;padding:10px 12px;border-bottom:1px solid var(--border);cursor:pointer;transition:background .1s}
.crm-contact:hover{background:var(--bg-input)}
.crm-avatar{width:36px;height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:600;flex-shrink:0;background:var(--primary-100);color:var(--primary)}
.crm-tel-settings{background:var(--bg-input);border:1px solid var(--border);border-radius:12px;padding:14px;margin-bottom:12px}
.crm-tel-card{background:var(--bg-card);border:1px solid var(--border);border-radius:10px;padding:12px;margin-bottom:8px}
.crm-modal-bg{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px;animation:fadeIn .15s;backdrop-filter:blur(4px)}
.crm-modal{background:var(--bg-card);border-radius:16px;width:100%;max-width:540px;max-height:90vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,.3);animation:slideUp .2s}
.crm-modal-h{display:flex;justify-content:space-between;align-items:center;padding:16px 20px;border-bottom:1px solid var(--border)}
.crm-modal-h h3{font-size:16px;font-weight:600;margin:0;color:var(--text)}
.crm-modal-x{background:none;border:none;font-size:18px;cursor:pointer;color:var(--text-muted);padding:4px}
.crm-modal-body{padding:16px 20px}
.crm-fg{margin-bottom:10px}.crm-fg label{font-size:11px;font-weight:600;color:var(--text-muted);text-transform:uppercase;letter-spacing:.5px;display:block;margin-bottom:3px}
.crm-form-row{display:flex;gap:10px}.crm-form-row .crm-fg{flex:1}
.crm-modal-f{display:flex;justify-content:flex-end;gap:8px;padding-top:10px;border-top:1px solid var(--border);margin-top:6px}
.crm-analyse-box{background:var(--bg-input);border:1px solid var(--border);border-radius:10px;padding:12px;margin-bottom:12px;font-size:13px;line-height:1.5;color:var(--text)}
.crm-tl{max-height:150px;overflow-y:auto;border-top:1px solid var(--border);padding-top:10px}
.crm-tl-i{padding:4px 16px 4px 28px;border-left:2px solid var(--border);font-size:12px;margin-bottom:4px}
.crm-tl-d{font-size:10px;color:var(--text-muted)}
@keyframes fadeIn{from{opacity:0}to{opacity:1}}
@keyframes slideUp{from{transform:translateY(20px);opacity:0}to{transform:translateY(0);opacity:1}}
@media(max-width:768px){.crm-kb{flex-direction:column;height:auto}.crm-col{min-width:100%}.crm-cards{max-height:300px}.crm-stats{flex-direction:column}.crm-form-row{flex-direction:column;gap:0}.crm-modal{max-width:100%;margin:8px}}
</style>`;}

render();
};
if(Router.routes['/crm'])Router.routes['/crm'].handler=window.PageCRM;
})();
