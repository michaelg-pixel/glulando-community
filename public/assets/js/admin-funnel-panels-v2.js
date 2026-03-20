/**
 * admin-funnel-panels-v2.js v1.2
 * v1.2: FIX Push-Panel speichert jetzt push_title/push_body/push_delay_hours
 *        + Test-Push Button, Subscriber-Count, Platzhalter-Hinweise
 * v1.1: FIX WebinarWizard.open() statt Router.navigate
 * Dedizierte Editor-Panels fuer ALLE Canvas-Elemente.
 */
(function(){
'use strict';
const HANDLED=['email_sequence','phone_call','call_booking','sms','push','wait',
  'condition','checkout','webinar','course','note','tag',
  'optin','vsl','salespage','thankyou','downsell'];
function dk(){return window.State?.darkMode||document.body.classList.contains('dark');}
function fid(){return((location.hash||'')+' '+(location.pathname||'')).match(/\/admin\/funnels\/(\d+)/)?.[1];}
function C(){
  return dk()
    ?{s1:'#222636',s2:'#2a2f45',bd:'#3a4060',tx:'#e8eaf0',mu:'#8a9ab8',bg:'#1b1e2c',acc:'#6c63ff',gr:'#43e5a0'}
    :{s1:'#fff',s2:'#f8fafc',bd:'#e2e8f0',tx:'#1e293b',mu:'#94a3b8',bg:'#f1f5f9',acc:'#6366f1',gr:'#10b981'};
}
function sel(c,id,val,opts){
  return `<select id="${id}" style="width:100%;padding:8px;background:${c.s2};border:1px solid ${c.bd};border-radius:7px;color:${c.tx};font-size:12px">`+
    opts.map(([v,l])=>`<option value="${v}" ${val===v?'selected':''}>${l}</option>`).join('')+'</select>';
}
function hint(c,t){return `<div style="background:${c.bg};border-radius:8px;padding:10px;font-size:11px;color:${c.mu};line-height:1.5">${t}</div>`;}

document.addEventListener('click',e=>{
  if(e.target.classList.contains('fc2-port')||e.target.classList.contains('fst-port'))return;
  const node=e.target.closest('.fc2-node');if(!node)return;
  const stype=node.dataset.stype;if(!HANDLED.includes(stype))return;
  e.stopImmediatePropagation();e.preventDefault();
  go(stype,parseInt(node.dataset.sid),node);
},true);

async function go(type,sid,node){
  const f=fid();if(!f)return;
  if(type==='email_sequence'&&window.FunnelEmailPanel){FunnelEmailPanel.open(+f,sid);return;}
  if(type==='phone_call'&&window.FunnelPhonePanel){FunnelPhonePanel.open(+f,sid);return;}
  const p=document.getElementById('fc2-panel');if(!p)return;const c=C();
  let step={title:'',config:{},linked_page_id:null};
  try{const r=await API.get('/admin/funnels/'+f+'/steps/'+sid);
    step={...step,...(r?.step||r?.data?.step||r||{})};
  }catch(_){}
  const cfg=typeof step.config==='string'?JSON.parse(step.config||'{}'):(step.config||{});
  const R={call_booking:pCB,sms:pSms,push:pPush,wait:pWait,condition:pCond,
    checkout:pCO,webinar:pWeb,course:pCrs,note:pNote,tag:pTag,
    optin:pPg,vsl:pPg,salespage:pPg,thankyou:pPg,downsell:pPg};
  if(R[type])R[type](p,f,sid,step,cfg,c,node,type);
}

function pPg(p,f,sid,step,cfg,c,node,type){
  const L={optin:'\uD83D\uDCE7 Opt-in Seite',vsl:'\uD83C\uDFAC VSL Seite',salespage:'\uD83D\uDE80 Salespage',thankyou:'\uD83C\uDF89 Danke-Seite',downsell:'\u2198\uFE0F Downsell'};
  const hp=step.linked_page_id;
  let extra='';
  if(type==='optin')extra=`<div><label>Autoresponder-Tag</label><input id="pv2-artag" value="${H.esc(cfg.autoresponder_tag||'')}" placeholder="z.B. optin-funnel-1" /></div>
    <div><label>Double-Opt-in</label>${sel(c,'pv2-doi',cfg.doi||'1',[['1','Ja (DSGVO)'],['0','Nein']])}</div>`;
  if(type==='vsl')extra=`<div><label>CTA nach Sekunden</label><input id="pv2-ctadelay" type="number" min="0" value="${cfg.cta_delay||60}" /></div>
    <div><label>CTA-Button Text</label><input id="pv2-ctabtn" value="${H.esc(cfg.cta_text||'Jetzt sichern!')}" /></div>`;
  p.innerHTML=`<h3>${L[type]||type}<button class="close" id="pv2-c">&times;</button></h3>
    <div class="fc2-pf"><div><label>Name</label><input id="pv2-t" value="${H.esc(step.title||'')}" /></div>
      <div class="fc2-kpi"><div><div class="kv" style="color:${c.acc}">0</div><div class="kl">Views</div></div>
        <div><div class="kv" style="color:${c.gr}">0%</div><div class="kl">Conv.</div></div>
        <div><div class="kv" style="color:${c.tx}">0</div><div class="kl">Leads</div></div></div>
      ${extra}
      ${hp?`<button class="btn-s btn-e" id="pv2-pb">\u270F\uFE0F Im Page Builder bearbeiten</button>`
        :hint(c,'Seite wird beim Speichern erstellt')}
      <button class="btn-s btn-p" id="pv2-s">Speichern</button>
      <button class="btn-s btn-d" id="pv2-d">&#128465; Step l\u00f6schen</button></div>`;
  wire(p,f,sid,node);
  p.querySelector('#pv2-pb')?.addEventListener('click',()=>{
    document.getElementById('fc2')?.remove();document.body.style.overflow='';
    if(window._funnelRef)_funnelRef.set(f);Router.navigate('/admin/page-builder/'+hp);
  });
}

function pCO(p,f,sid,step,cfg,c){
  p.innerHTML=`<h3>\uD83D\uDCB3 Checkout<button class="close" id="pv2-c">&times;</button></h3>
    <div class="fc2-pf"><div><label>Name</label><input id="pv2-t" value="${H.esc(step.title||'Checkout')}" /></div>
      <div><label>Zahlungsanbieter</label>${sel(c,'pv2-provider',cfg.provider||'stripe',[['stripe','Stripe'],['digistore24','Digistore24'],['copecart','CopeCart'],['elopage','Elopage'],['invoice','Auf Rechnung'],['custom','Eigener Link']])}</div>
      <div><label>Produkt-Name</label><input id="pv2-product" value="${H.esc(cfg.product_name||'')}" placeholder="Premium Coaching" /></div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
        <div><label>Preis (\u20AC)</label><input id="pv2-price" type="number" min="0" step="0.01" value="${cfg.price||''}" /></div>
        <div><label>Streichpreis</label><input id="pv2-origprice" type="number" min="0" step="0.01" value="${cfg.original_price||''}" /></div></div>
      <div><label>Produkt-ID (extern)</label><input id="pv2-extid" value="${H.esc(cfg.product_id||'')}" placeholder="DS24/Stripe ID" /></div>
      ${hint(c,'API-Keys unter Einstellungen &rarr; Integrationen hinterlegen.')}
      <button class="btn-s btn-p" id="pv2-s">Speichern</button>
      <button class="btn-s btn-d" id="pv2-d">&#128465; Step l\u00f6schen</button></div>`;
  wire(p,f,sid);
}

/**
 * v1.2: Push-Panel komplett ueberarbeitet
 * - Liest aus step.push_title (DB-Spalte) UND cfg.pushtitle (config)
 * - Speichert in BEIDE: config JSON + dedizierte DB-Spalten
 * - Test-Push Button mit Live-Feedback
 * - Subscriber-Count Anzeige
 * - Platzhalter-Hinweise
 */
function pPush(p,f,sid,step,cfg,c){
  // Daten aus DB-Spalten ODER config lesen (Prioritaet: DB > config)
  const pushTitle = step.push_title || cfg.pushtitle || cfg.push_title || '';
  const pushBody  = step.push_body  || cfg.pushbody  || cfg.push_body  || '';
  const pushDelay = step.push_delay_hours || cfg.delayhours || cfg.delay_hours || 0;
  const pushTrigger = cfg.pushtrigger || cfg.trigger || 'step_reached';
  const pushUrl   = cfg.pushurl || cfg.push_url || '';
  const pushImage = cfg.pushimage || cfg.image || '';

  p.innerHTML=`<h3>\uD83D\uDD14 Push-Nachricht<button class="close" id="pv2-c">&times;</button></h3>
    <div class="fc2-pf">
      <div id="pv2-push-stats" class="fc2-kpi" style="margin-bottom:12px">
        <div><div class="kv" id="pv2-sub-count" style="color:${c.acc}">...</div><div class="kl">Abonnenten</div></div>
        <div><div class="kv" style="color:${c.gr}">0</div><div class="kl">Gesendet</div></div>
        <div><div class="kv" style="color:${c.tx}">0</div><div class="kl">Geklickt</div></div>
      </div>
      <div><label style="color:${c.mu};font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:0.5px">Name</label><input id="pv2-t" value="${H.esc(step.title||'Push')}" /></div>
      <div><label style="color:${c.mu};font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:0.5px">Titel</label><input id="pv2-pushtitle" value="${H.esc(pushTitle)}" placeholder="Nicht verpassen!" /></div>
      <div><label style="color:${c.mu};font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:0.5px">Nachricht</label><textarea id="pv2-pushbody" rows="3" style="width:100%;padding:8px;background:${c.s2};border:1px solid ${c.bd};border-radius:7px;color:${c.tx};font-size:12px;resize:vertical">${H.esc(pushBody)}</textarea></div>
      ${hint(c,'Platzhalter: <code>{name}</code>, <code>{email}</code>, <code>{phone}</code>')}
      <div><label style="color:${c.mu};font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:0.5px">Verz\u00f6gerung (Std.)</label><input id="pv2-delayhours" type="number" min="0" value="${pushDelay}" /></div>
      <div><label style="color:${c.mu};font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:0.5px">Trigger</label>${sel(c,'pv2-pushtrigger',pushTrigger,[['step_reached','Step erreicht'],['no_purchase','Kein Kauf'],['cart_abandon','Checkout-Abbruch'],['inactive','Inaktiv']])}</div>
      <div><label style="color:${c.mu};font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:0.5px">Link-URL</label><input id="pv2-pushurl" value="${H.esc(pushUrl)}" placeholder="https://..." /></div>
      <div><label style="color:${c.mu};font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:0.5px">Bild-URL (optional)</label><input id="pv2-pushimage" value="${H.esc(pushImage)}" placeholder="https://...jpg (1350x900)" /></div>

      <div style="display:flex;gap:8px;margin-top:4px">
        <button class="btn-s btn-p" id="pv2-push-save" style="flex:1">Speichern</button>
        <button class="btn-s btn-e" id="pv2-push-test" style="flex:0 0 auto;white-space:nowrap">\uD83D\uDCE8 Test senden</button>
      </div>
      <button class="btn-s btn-d" id="pv2-d">&#128465; Step l\u00f6schen</button>
    </div>`;

  p.classList.add('open');
  p.querySelector('#pv2-c').onclick=()=>p.classList.remove('open');

  // Subscriber-Count laden
  API.get('/push/stats').then(r=>{
    const el=p.querySelector('#pv2-sub-count');
    if(el) el.textContent = (r?.subscribers ?? r?.data?.subscribers ?? 0);
  }).catch(()=>{});

  // ── Speichern: config + dedizierte Push-Felder ─────────────
  p.querySelector('#pv2-push-save').onclick = async ()=>{
    const title     = p.querySelector('#pv2-t')?.value.trim() || 'Push';
    const pushTitle = p.querySelector('#pv2-pushtitle')?.value.trim() || '';
    const pushBody  = p.querySelector('#pv2-pushbody')?.value.trim() || '';
    const delayH    = parseInt(p.querySelector('#pv2-delayhours')?.value || '0', 10);
    const trigger   = p.querySelector('#pv2-pushtrigger')?.value || 'step_reached';
    const url       = p.querySelector('#pv2-pushurl')?.value.trim() || '';
    const image     = p.querySelector('#pv2-pushimage')?.value.trim() || '';

    // Config-JSON fuer Automation-Engine (Fallback-Keys)
    const config = {
      pushtitle: pushTitle,
      pushbody: pushBody,
      delayhours: delayH,
      pushtrigger: trigger,
      pushurl: url,
      pushimage: image,
    };

    try {
      await API.patch('/admin/funnels/'+f+'/steps/'+sid, {
        title,
        config,
        // Dedizierte DB-Spalten (v1.8 Backend)
        push_title: pushTitle,
        push_body: pushBody,
        push_delay_hours: delayH,
      });
      // Node-Label im Canvas aktualisieren
      const allNodes = document.querySelectorAll(`.fc2-node[data-sid="${sid}"]`);
      allNodes.forEach(n => {
        const nn = n.querySelector('.fc2-nn');
        if(nn) nn.textContent = title;
      });
      p.classList.remove('open');
      Toast.success('Push-Step gespeichert.');
    } catch(err) {
      Toast.error('Fehler: ' + (err.message || 'Speichern fehlgeschlagen'));
    }
  };

  // ── Test-Push senden ───────────────────────────────────────
  p.querySelector('#pv2-push-test').onclick = async ()=>{
    const btn = p.querySelector('#pv2-push-test');
    const orig = btn.textContent;
    btn.textContent = '\u23F3 Sende...';
    btn.disabled = true;
    try {
      const title = p.querySelector('#pv2-pushtitle')?.value || 'Test Push';
      const body  = p.querySelector('#pv2-pushbody')?.value || 'Push-Test vom Funnel Builder';
      const url   = p.querySelector('#pv2-pushurl')?.value || '/';
      const image = p.querySelector('#pv2-pushimage')?.value || '';
      const payload = { title, body, url };
      if(image) payload.image = image;
      const r = await API.post('/push/test', payload);
      const sent = r?.sent ?? r?.data?.sent ?? 0;
      Toast.success(`\u2705 Test-Push gesendet (${sent} Geraet${sent!==1?'e':''}).`);
    } catch(err) {
      Toast.error('Push-Test fehlgeschlagen: ' + (err.message || 'Fehler'));
    } finally {
      btn.textContent = orig;
      btn.disabled = false;
    }
  };

  // ── Loeschen ───────────────────────────────────────────────
  p.querySelector('#pv2-d').onclick = async ()=>{
    if(!confirm('Push-Step wirklich l\u00f6schen?')) return;
    await API.del('/admin/funnels/'+f+'/steps/'+sid);
    p.classList.remove('open');
    Toast.success('Gel\u00f6scht.');
    setTimeout(()=>Router.navigate('/admin/funnels/'+f),200);
  };
}

function pWait(p,f,sid,step,cfg,c){
  p.innerHTML=`<h3>\u23F1\uFE0F Warten<button class="close" id="pv2-c">&times;</button></h3>
    <div class="fc2-pf"><div><label>Name</label><input id="pv2-t" value="${H.esc(step.title||'Warten')}" /></div>
      <div><label>Warte-Typ</label>${sel(c,'pv2-waittype',cfg.wait_type||'delay',[['delay','Feste Verz\u00f6gerung'],['event','Auf Event warten'],['date','Bis Datum']])}</div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
        <div><label>Wert</label><input id="pv2-waitval" type="number" min="0" value="${cfg.delay_value||24}" /></div>
        <div><label>Einheit</label>${sel(c,'pv2-waitunit',cfg.delay_unit||'hours',[['minutes','Minuten'],['hours','Stunden'],['days','Tage']])}</div></div>
      <div><label>Event</label>${sel(c,'pv2-waitevent',cfg.wait_event||'',[['','-- kein --'],['purchase','Kauf'],['optin','Opt-in'],['webinar_end','Webinar Ende'],['call_done','Call fertig']])}</div>
      <button class="btn-s btn-p" id="pv2-s">Speichern</button>
      <button class="btn-s btn-d" id="pv2-d">&#128465; Step l\u00f6schen</button></div>`;
  wire(p,f,sid);
}

function pCond(p,f,sid,step,cfg,c){
  p.innerHTML=`<h3>\uD83D\uDD00 Bedingung<button class="close" id="pv2-c">&times;</button></h3>
    <div class="fc2-pf"><div><label>Name</label><input id="pv2-t" value="${H.esc(step.title||'Bedingung')}" /></div>
      <div><label>Wenn...</label>${sel(c,'pv2-condparam',cfg.condition_param||'tag',[['tag','Tag vorhanden'],['utm_source','UTM Source'],['purchased','Hat gekauft'],['watched','Video geschaut (%)'],['opened_email','E-Mail geoeffnet'],['device','Geraet']])}</div>
      <div><label>Wert</label><input id="pv2-condval" value="${H.esc(cfg.condition_value||'')}" placeholder="z.B. facebook, buyer, 50" /></div>
      ${hint(c,'Verbinde Port A (\u2713 Ja) und Port B (\u2717 Nein) mit Ziel-Nodes.')}
      <button class="btn-s btn-p" id="pv2-s">Speichern</button>
      <button class="btn-s btn-d" id="pv2-d">&#128465; Step l\u00f6schen</button></div>`;
  wire(p,f,sid);
}

function pSms(p,f,sid,step,cfg,c){
  p.innerHTML=`<h3>\uD83D\uDCF1 SMS<button class="close" id="pv2-c">&times;</button></h3>
    <div class="fc2-pf"><div><label>Name</label><input id="pv2-t" value="${H.esc(step.title||'SMS')}" /></div>
      <div><label>Nachricht</label><textarea id="pv2-smsmsg" rows="3" maxlength="160" style="width:100%;padding:8px;background:${c.s2};border:1px solid ${c.bd};border-radius:7px;color:${c.tx};font-size:12px;resize:vertical">${H.esc(cfg.message||'')}</textarea>
        <div style="font-size:10px;color:${c.mu};text-align:right" id="pv2-ch">0/160</div></div>
      ${hint(c,'Platzhalter: {name}, {link}, {code}')}
      <div><label>Trigger</label>${sel(c,'pv2-smstrigger',cfg.trigger||'after_call',[['after_call','Nach KI-Call'],['checkout_link','Checkout-Link'],['reminder','Erinnerung']])}</div>
      <button class="btn-s btn-p" id="pv2-s">Speichern</button>
      <button class="btn-s btn-d" id="pv2-d">&#128465; Step l\u00f6schen</button></div>`;
  wire(p,f,sid);
  const ta=p.querySelector('#pv2-smsmsg'),ch=p.querySelector('#pv2-ch');
  if(ta&&ch){const u=()=>{ch.textContent=ta.value.length+'/160';};ta.oninput=u;u();}
}

function pCB(p,f,sid,step,cfg,c){
  p.innerHTML=`<h3>\uD83D\uDCC5 Call-Buchung<button class="close" id="pv2-c">&times;</button></h3>
    <div class="fc2-pf"><div><label>Name</label><input id="pv2-t" value="${H.esc(step.title||'Call-Buchung')}" /></div>
      <div><label>Buchungsslot</label><select id="pv2-slotid" style="width:100%;padding:8px;background:${c.s2};border:1px solid ${c.bd};border-radius:7px;color:${c.tx};font-size:12px"><option>Laden...</option></select></div>
      <div><label>Erinnerung</label>${sel(c,'pv2-cbremind',cfg.reminder||'60',[['15','15 Min.'],['60','1 Stunde'],['1440','1 Tag']])}</div>
      ${hint(c,'Nutzt SmartBooking. <a href="#/admin/booking" style="color:'+c.acc+'" onclick="document.getElementById(\'fc2\')?.remove();document.body.style.overflow=\'\'">Slots verwalten &rarr;</a>')}
      <button class="btn-s btn-p" id="pv2-s">Speichern</button>
      <button class="btn-s btn-d" id="pv2-d">&#128465; Step l\u00f6schen</button></div>`;
  wire(p,f,sid);
  API.get('/admin/booking/slots').then(r=>{
    const s=p.querySelector('#pv2-slotid');if(!s)return;const slots=r?.slots||[];
    s.innerHTML='<option value="">-- Slot waehlen --</option>'+slots.map(x=>
      `<option value="${x.id}" ${cfg.booking_slot_id==x.id?'selected':''}>${H.esc(x.title)} (${x.duration_minutes}m)</option>`).join('');
  }).catch(()=>{});
}

// FIX v1.1: WebinarWizard.open() statt Router.navigate('/admin/webinar-wizard')
function pWeb(p,f,sid,step,cfg,c){
  p.innerHTML=`<h3>\uD83D\uDCFA Webinar<button class="close" id="pv2-c">&times;</button></h3>
    <div class="fc2-pf"><div><label>Name</label><input id="pv2-t" value="${H.esc(step.title||'Webinar')}" /></div>
      <div><label>Webinar verkn\u00fcpfen</label><select id="pv2-webid" style="width:100%;padding:8px;background:${c.s2};border:1px solid ${c.bd};border-radius:7px;color:${c.tx};font-size:12px"><option>Laden...</option></select></div>
      <div><label>Typ</label>${sel(c,'pv2-webtype',cfg.webinar_type||'evergreen',[['evergreen','Evergreen'],['live','Live']])}</div>
      <button class="btn-s btn-e" id="pv2-wnew">\u2728 Neues Webinar erstellen</button>
      <button class="btn-s btn-p" id="pv2-s">Speichern</button>
      <button class="btn-s btn-d" id="pv2-d">&#128465; Step l\u00f6schen</button></div>`;
  wire(p,f,sid);
  p.querySelector('#pv2-wnew')?.addEventListener('click',()=>{
    document.getElementById('fc2')?.remove();document.body.style.overflow='';
    if(window.WebinarWizard&&typeof WebinarWizard.open==='function'){
      setTimeout(()=>WebinarWizard.open(),150);
    } else {
      Router.navigate('/admin/webinars');
    }
  });
  API.get('/admin/webinars').then(r=>{
    const s=p.querySelector('#pv2-webid');if(!s)return;const list=r?.webinars||r?.data||[];
    s.innerHTML='<option value="">-- Webinar waehlen --</option>'+list.map(w=>
      `<option value="${w.id}" ${cfg.linked_webinar_id==w.id?'selected':''}>${H.esc(w.title)}</option>`).join('');
  }).catch(()=>{});
}

function pCrs(p,f,sid,step,cfg,c){
  p.innerHTML=`<h3>\uD83C\uDF93 Videokurs<button class="close" id="pv2-c">&times;</button></h3>
    <div class="fc2-pf"><div><label>Name</label><input id="pv2-t" value="${H.esc(step.title||'Videokurs')}" /></div>
      <div><label>Kurs verkn\u00fcpfen</label><select id="pv2-crsid" style="width:100%;padding:8px;background:${c.s2};border:1px solid ${c.bd};border-radius:7px;color:${c.tx};font-size:12px"><option>Laden...</option></select></div>
      <button class="btn-s btn-e" id="pv2-cnew">\u2728 Neuen Kurs erstellen</button>
      <button class="btn-s btn-p" id="pv2-s">Speichern</button>
      <button class="btn-s btn-d" id="pv2-d">&#128465; Step l\u00f6schen</button></div>`;
  wire(p,f,sid);
  p.querySelector('#pv2-cnew')?.addEventListener('click',()=>{
    document.getElementById('fc2')?.remove();document.body.style.overflow='';Router.navigate('/admin/course-wizard');});
  API.get('/admin/courses').then(r=>{
    const s=p.querySelector('#pv2-crsid');if(!s)return;const list=r?.courses||r?.data||[];
    s.innerHTML='<option value="">-- Kurs waehlen --</option>'+list.map(k=>
      `<option value="${k.id}" ${cfg.linked_course_id==k.id?'selected':''}>${H.esc(k.title)}</option>`).join('');
  }).catch(()=>{});
}

function pNote(p,f,sid,step,cfg,c){
  p.innerHTML=`<h3>\uD83D\uDCDD Notiz<button class="close" id="pv2-c">&times;</button></h3>
    <div class="fc2-pf"><div><label>Titel</label><input id="pv2-t" value="${H.esc(step.title||'Notiz')}" /></div>
      <div><label>Notiz</label><textarea id="pv2-notetext" rows="6" style="width:100%;padding:8px;background:${c.s2};border:1px solid ${c.bd};border-radius:7px;color:${c.tx};font-size:12px;resize:vertical">${H.esc(cfg.note_text||'')}</textarea></div>
      <div><label>Farbe</label><input id="pv2-notecolor" type="color" value="${cfg.note_color||'#fbbf24'}" style="width:48px;height:32px;border:none;cursor:pointer;border-radius:6px" /></div>
      <button class="btn-s btn-p" id="pv2-s">Speichern</button>
      <button class="btn-s btn-d" id="pv2-d">&#128465; Step l\u00f6schen</button></div>`;
  wire(p,f,sid);
}

function pTag(p,f,sid,step,cfg,c){
  p.innerHTML=`<h3>\uD83C\uDFF7\uFE0F Tag setzen<button class="close" id="pv2-c">&times;</button></h3>
    <div class="fc2-pf"><div><label>Name</label><input id="pv2-t" value="${H.esc(step.title||'Tag')}" /></div>
      <div><label>Tag-Name</label><input id="pv2-tagname" value="${H.esc(cfg.tag_name||'')}" placeholder="buyer, interested, vip" /></div>
      <div><label>Aktion</label>${sel(c,'pv2-tagaction',cfg.tag_action||'add',[['add','Tag hinzuf\u00fcgen'],['remove','Tag entfernen']])}</div>
      <div><label>Autoresponder sync?</label>${sel(c,'pv2-tagsync',cfg.sync_autoresponder||'1',[['1','Ja (an KlickTipp/AC)'],['0','Nein (nur intern)']])}</div>
      <button class="btn-s btn-p" id="pv2-s">Speichern</button>
      <button class="btn-s btn-d" id="pv2-d">&#128465; Step l\u00f6schen</button></div>`;
  wire(p,f,sid);
}

function wire(p,f,sid,node){
  p.classList.add('open');
  p.querySelector('#pv2-c').onclick=()=>p.classList.remove('open');
  p.querySelector('#pv2-s').onclick=async()=>{
    const title=p.querySelector('#pv2-t')?.value.trim()||'Step';
    const config={};
    p.querySelectorAll('.fc2-pf input,.fc2-pf select,.fc2-pf textarea').forEach(el=>{
      const id=el.id?.replace('pv2-','');
      if(id&&id!=='t'&&id!=='s'&&id!=='d'&&id!=='c'&&id!=='pb'&&id!=='wnew'&&id!=='cnew'&&id!=='ch')
        config[id]=el.type==='checkbox'?el.checked:el.value;
    });
    await API.patch('/admin/funnels/'+f+'/steps/'+sid,{title,config});
    if(node){const nn=node.querySelector('.fc2-nn');if(nn)nn.textContent=title;}
    p.classList.remove('open');Toast.success('Gespeichert.');
  };
  p.querySelector('#pv2-d').onclick=async()=>{
    if(!confirm('Step wirklich l\u00f6schen?'))return;
    await API.del('/admin/funnels/'+f+'/steps/'+sid);
    p.classList.remove('open');Toast.success('Gel\u00f6scht.');
    setTimeout(()=>Router.navigate('/admin/funnels/'+f),200);
  };
}
})();
