/**
 * admin-funnel-new-panels.js v1.0
 * Panels fuer: exit_popup, countdown, utm_routing, whatsapp, booking
 * Capture-Klick oeffnet dediziertes Panel statt Generic-Panel.
 */
(function(){

const PANEL_TYPES = ['exit_popup','countdown','utm_routing','whatsapp','booking'];

function dk(){return window.State?.darkMode||document.body.classList.contains('dark');}
function fid(){const u=(location.hash||'')+' '+(location.pathname||'');const m=u.match(/\/admin\/funnels\/(\d+)/);return m?m[1]:null;}
function C(){
  return dk()
    ?{s1:'#222636',s2:'#2a2f45',bd:'#3a4060',tx:'#e8eaf0',mu:'#8a9ab8',bg:'#1b1e2c',acc:'#6c63ff'}
    :{s1:'#fff',s2:'#f8fafc',bd:'#e2e8f0',tx:'#1e293b',mu:'#94a3b8',bg:'#f1f5f9',acc:'#6366f1'};
}

// Capture-Klick fuer neue Panel-Typen
document.addEventListener('click', e => {
  if(e.target.classList.contains('fc2-port')) return;
  const node = e.target.closest('.fc2-node');
  if(!node) return;
  const stype = node.dataset.stype;
  if(!PANEL_TYPES.includes(stype)) return;
  e.stopImmediatePropagation();
  e.preventDefault();
  openPanel(stype, parseInt(node.dataset.sid), node);
}, true);

async function openPanel(type, stepId, node){
  const panel = document.getElementById('fc2-panel');
  if(!panel) return;
  const f = fid();
  if(!f) return;
  const c = C();

  let step = {title: '', config: {}};
  try{
    const res = await API.get(`/admin/funnels/${f}/steps/${stepId}`);
    step = res?.step || res?.data?.step || res || step;
  }catch(_){}

  const cfg = typeof step.config === 'string' ? JSON.parse(step.config || '{}') : (step.config || {});
  const PANELS = {
    exit_popup: exitPopupPanel,
    countdown: countdownPanel,
    utm_routing: utmRoutingPanel,
    whatsapp: whatsappPanel,
    booking: bookingPanel,
  };
  const renderFn = PANELS[type];
  if(renderFn) renderFn(panel, f, stepId, step, cfg, c, node);
}

function exitPopupPanel(panel, f, stepId, step, cfg, c, node){
  panel.innerHTML = `<h3>\uD83D\uDEAA Exit-Intent Popup<button class="close" id="fnp-close">&times;</button></h3>
    <div class="fc2-pf" id="fnp-body">
      <div><label>Name</label><input id="fnp-title" value="${H.esc(step.title||'Exit-Popup')}" /></div>
      <div><label>Headline</label><input id="fnp-hl" value="${H.esc(cfg.headline||'Warte! Bevor du gehst...')}" /></div>
      <div><label>Text</label><textarea id="fnp-text" rows="3" style="width:100%;padding:8px;background:${c.s2};border:1px solid ${c.bd};border-radius:7px;color:${c.tx};font-size:12px;resize:vertical">${H.esc(cfg.text||'Sichere dir jetzt noch 10% Rabatt!')}</textarea></div>
      <div><label>Button-Text</label><input id="fnp-btn" value="${H.esc(cfg.button_text||'Rabatt sichern!')}" /></div>
      <div><label>Rabatt-Code (optional)</label><input id="fnp-code" value="${H.esc(cfg.discount_code||'')}" placeholder="z.B. EXIT10" /></div>
      <div><label>Verzoegerung (Sek.)</label><input id="fnp-delay" type="number" min="0" value="${cfg.delay_seconds||0}" /></div>
      <button class="btn-s btn-p" id="fnp-save">Speichern</button>
      <button class="btn-s btn-d" id="fnp-del">&#128465; Step loeschen</button>
    </div>`;
  panel.classList.add('open');
  panel.querySelector('#fnp-close').onclick = () => panel.classList.remove('open');
  panel.querySelector('#fnp-save').onclick = () => saveStep(f, stepId, panel, node, 'fnp');
  panel.querySelector('#fnp-del').onclick = () => delStep(f, stepId, panel);
}

function countdownPanel(panel, f, stepId, step, cfg, c, node){
  panel.innerHTML = `<h3>\u23F0 Countdown<button class="close" id="fnp-close">&times;</button></h3>
    <div class="fc2-pf" id="fnp-body">
      <div><label>Name</label><input id="fnp-title" value="${H.esc(step.title||'Countdown')}" /></div>
      <div><label>Countdown-Typ</label><select id="fnp-ctype" style="width:100%;padding:8px;background:${c.s2};border:1px solid ${c.bd};border-radius:7px;color:${c.tx};font-size:12px">
        <option value="fixed" ${cfg.countdown_type==='fixed'?'selected':''}>Festes Datum</option>
        <option value="evergreen" ${cfg.countdown_type==='evergreen'?'selected':''}>Evergreen (pro Besucher)</option>
      </select></div>
      <div><label>Dauer (Stunden, bei Evergreen)</label><input id="fnp-hours" type="number" min="1" value="${cfg.hours||48}" /></div>
      <div><label>Festes Enddatum</label><input id="fnp-date" type="datetime-local" value="${H.esc(cfg.end_date||'')}" /></div>
      <div><label>Ablauf-Aktion</label><select id="fnp-action" style="width:100%;padding:8px;background:${c.s2};border:1px solid ${c.bd};border-radius:7px;color:${c.tx};font-size:12px">
        <option value="hide" ${cfg.expire_action==='hide'?'selected':''}>Element ausblenden</option>
        <option value="redirect" ${cfg.expire_action==='redirect'?'selected':''}>Weiterleiten</option>
        <option value="show_expired" ${cfg.expire_action==='show_expired'?'selected':''}>Abgelaufen-Text zeigen</option>
      </select></div>
      <div><label>Redirect-URL (optional)</label><input id="fnp-redir" value="${H.esc(cfg.redirect_url||'')}" placeholder="https://..." /></div>
      <button class="btn-s btn-p" id="fnp-save">Speichern</button>
      <button class="btn-s btn-d" id="fnp-del">&#128465; Step loeschen</button>
    </div>`;
  panel.classList.add('open');
  panel.querySelector('#fnp-close').onclick = () => panel.classList.remove('open');
  panel.querySelector('#fnp-save').onclick = () => saveStep(f, stepId, panel, node, 'fnp');
  panel.querySelector('#fnp-del').onclick = () => delStep(f, stepId, panel);
}

function utmRoutingPanel(panel, f, stepId, step, cfg, c, node){
  const rules = cfg.rules || [{utm_source:'facebook',target_step:''},{utm_source:'google',target_step:''}];
  panel.innerHTML = `<h3>\uD83D\uDEA6 UTM-Routing<button class="close" id="fnp-close">&times;</button></h3>
    <div class="fc2-pf" id="fnp-body">
      <div><label>Name</label><input id="fnp-title" value="${H.esc(step.title||'UTM-Routing')}" /></div>
      <div style="background:${c.bg};border-radius:8px;padding:10px;font-size:11px;color:${c.mu}">
        Leitet Besucher basierend auf UTM-Parametern an verschiedene Funnel-Pfade weiter.
      </div>
      <div><label>UTM-Parameter</label><select id="fnp-param" style="width:100%;padding:8px;background:${c.s2};border:1px solid ${c.bd};border-radius:7px;color:${c.tx};font-size:12px">
        <option value="utm_source" ${cfg.param==='utm_source'?'selected':''}>utm_source</option>
        <option value="utm_medium" ${cfg.param==='utm_medium'?'selected':''}>utm_medium</option>
        <option value="utm_campaign" ${cfg.param==='utm_campaign'?'selected':''}>utm_campaign</option>
      </select></div>
      <div id="fnp-rules">${rules.map((r,i) => `<div style="display:flex;gap:6px;align-items:center;margin-bottom:6px">
        <input placeholder="Wert (z.B. facebook)" value="${H.esc(r.utm_source||'')}" class="fnp-rule-val" style="flex:1;padding:6px 8px;background:${c.s2};border:1px solid ${c.bd};border-radius:6px;color:${c.tx};font-size:11px" />
        <span style="font-size:10px;color:${c.mu}">\u2192 Pfad ${String.fromCharCode(65+i)}</span>
      </div>`).join('')}</div>
      <div style="font-size:10px;color:${c.mu}">Verbinde die Ports A/B mit den Ziel-Nodes im Canvas.</div>
      <button class="btn-s btn-p" id="fnp-save">Speichern</button>
      <button class="btn-s btn-d" id="fnp-del">&#128465; Step loeschen</button>
    </div>`;
  panel.classList.add('open');
  panel.querySelector('#fnp-close').onclick = () => panel.classList.remove('open');
  panel.querySelector('#fnp-save').onclick = () => saveStep(f, stepId, panel, node, 'fnp');
  panel.querySelector('#fnp-del').onclick = () => delStep(f, stepId, panel);
}

function whatsappPanel(panel, f, stepId, step, cfg, c, node){
  panel.innerHTML = `<h3>\uD83D\uDCAC WhatsApp-Nachricht<button class="close" id="fnp-close">&times;</button></h3>
    <div class="fc2-pf" id="fnp-body">
      <div><label>Name</label><input id="fnp-title" value="${H.esc(step.title||'WhatsApp')}" /></div>
      <div><label>Nachricht</label><textarea id="fnp-msg" rows="4" style="width:100%;padding:8px;background:${c.s2};border:1px solid ${c.bd};border-radius:7px;color:${c.tx};font-size:12px;resize:vertical">${H.esc(cfg.message||'Hallo {name}, danke fuer deine Anmeldung!')}</textarea></div>
      <div style="font-size:10px;color:${c.mu}">Platzhalter: {name}, {email}, {phone}</div>
      <div><label>Verzoegerung (Min.)</label><input id="fnp-delay" type="number" min="0" value="${cfg.delay_minutes||5}" /></div>
      <div><label>Trigger</label><select id="fnp-trigger" style="width:100%;padding:8px;background:${c.s2};border:1px solid ${c.bd};border-radius:7px;color:${c.tx};font-size:12px">
        <option value="optin" ${cfg.trigger==='optin'?'selected':''}>Nach Opt-in</option>
        <option value="purchase" ${cfg.trigger==='purchase'?'selected':''}>Nach Kauf</option>
        <option value="booking" ${cfg.trigger==='booking'?'selected':''}>Nach Terminbuchung</option>
      </select></div>
      <div style="background:#25D36610;border:1px solid #25D36640;border-radius:8px;padding:8px;font-size:10px;color:#25D366">
        Erfordert Twilio oder Meta WhatsApp Business API in den Integrationen.
      </div>
      <button class="btn-s btn-p" id="fnp-save">Speichern</button>
      <button class="btn-s btn-d" id="fnp-del">&#128465; Step loeschen</button>
    </div>`;
  panel.classList.add('open');
  panel.querySelector('#fnp-close').onclick = () => panel.classList.remove('open');
  panel.querySelector('#fnp-save').onclick = () => saveStep(f, stepId, panel, node, 'fnp');
  panel.querySelector('#fnp-del').onclick = () => delStep(f, stepId, panel);
}

function bookingPanel(panel, f, stepId, step, cfg, c, node){
  panel.innerHTML = `<h3>\uD83D\uDCC5 Terminbuchung<button class="close" id="fnp-close">&times;</button></h3>
    <div class="fc2-pf" id="fnp-body">
      <div><label>Name</label><input id="fnp-title" value="${H.esc(step.title||'Terminbuchung')}" /></div>
      <div><label>Dauer (Minuten)</label><select id="fnp-dur" style="width:100%;padding:8px;background:${c.s2};border:1px solid ${c.bd};border-radius:7px;color:${c.tx};font-size:12px">
        <option value="15" ${cfg.duration==='15'?'selected':''}>15 Min.</option>
        <option value="30" ${(cfg.duration||'30')==='30'?'selected':''}>30 Min.</option>
        <option value="45" ${cfg.duration==='45'?'selected':''}>45 Min.</option>
        <option value="60" ${cfg.duration==='60'?'selected':''}>60 Min.</option>
        <option value="90" ${cfg.duration==='90'?'selected':''}>90 Min.</option>
      </select></div>
      <div><label>Erinnerung vorher</label><select id="fnp-remind" style="width:100%;padding:8px;background:${c.s2};border:1px solid ${c.bd};border-radius:7px;color:${c.tx};font-size:12px">
        <option value="15" ${cfg.reminder==='15'?'selected':''}>15 Min. vorher</option>
        <option value="60" ${(cfg.reminder||'60')==='60'?'selected':''}>1 Stunde vorher</option>
        <option value="1440" ${cfg.reminder==='1440'?'selected':''}>1 Tag vorher</option>
      </select></div>
      <div><label>Erinnerung per</label><select id="fnp-remind-via" style="width:100%;padding:8px;background:${c.s2};border:1px solid ${c.bd};border-radius:7px;color:${c.tx};font-size:12px">
        <option value="email" ${(cfg.remind_via||'email')==='email'?'selected':''}>E-Mail</option>
        <option value="push" ${cfg.remind_via==='push'?'selected':''}>Push</option>
        <option value="sms" ${cfg.remind_via==='sms'?'selected':''}>SMS</option>
        <option value="whatsapp" ${cfg.remind_via==='whatsapp'?'selected':''}>WhatsApp</option>
      </select></div>
      <div style="background:${c.bg};border-radius:8px;padding:8px;font-size:10px;color:${c.mu}">
        Nutzt das integrierte Booking-System. Verfuegbare Zeiten werden automatisch angezeigt.
      </div>
      <button class="btn-s btn-p" id="fnp-save">Speichern</button>
      <button class="btn-s btn-d" id="fnp-del">&#128465; Step loeschen</button>
    </div>`;
  panel.classList.add('open');
  panel.querySelector('#fnp-close').onclick = () => panel.classList.remove('open');
  panel.querySelector('#fnp-save').onclick = () => saveStep(f, stepId, panel, node, 'fnp');
  panel.querySelector('#fnp-del').onclick = () => delStep(f, stepId, panel);
}

// ─── Shared Save/Delete ──────────────────────────────────────────────────────
async function saveStep(funnelId, stepId, panel, node, prefix){
  const title = panel.querySelector('#'+prefix+'-title')?.value.trim() || 'Step';
  const config = {};
  panel.querySelectorAll('#'+prefix+'-body input, #'+prefix+'-body select, #'+prefix+'-body textarea').forEach(el => {
    const id = el.id?.replace(prefix+'-','');
    if(id && id !== 'title' && id !== 'save' && id !== 'del' && id !== 'close'){
      config[id] = el.value;
    }
  });
  await API.patch(`/admin/funnels/${funnelId}/steps/${stepId}`, { title, config });
  if(node){
    const nn = node.querySelector('.fc2-nn');
    if(nn) nn.textContent = title;
  }
  panel.classList.remove('open');
  Toast.success('Gespeichert.');
}

async function delStep(funnelId, stepId, panel){
  await API.del(`/admin/funnels/${funnelId}/steps/${stepId}`);
  panel.classList.remove('open');
  Toast.success('Geloescht.');
  setTimeout(() => Router.navigate(`/admin/funnels/${funnelId}`), 200);
}

})();
