/**
 * glulando — Admin Branding v3.1
 * v3.1: Domain-Anleitung, E-Mail Hinweis, Branding-Anwendung Hinweis
 * 20260317-v003
 */
(function(){
if(typeof Router!=='undefined') Router.add('/admin/branding',PageAdminBranding,{auth:true,admin:true});
})();

const COLOR_PRESETS=[
  {name:'Modern Blue',primary:'#1E40AF',secondary:'#6B7280',accent:'#F59E0B'},
  {name:'Warm Sunset',primary:'#DC2626',secondary:'#78716C',accent:'#F97316'},
  {name:'Dark Elegant',primary:'#1F2937',secondary:'#9CA3AF',accent:'#8B5CF6'},
  {name:'Fresh Green',primary:'#059669',secondary:'#6B7280',accent:'#FBBF24'},
  {name:'Ocean Teal',primary:'#0D9488',secondary:'#64748B',accent:'#EC4899'},
  {name:'Royal Purple',primary:'#7C3AED',secondary:'#A1A1AA',accent:'#F43F5E'},
];

async function PageAdminBranding(_,el){
Layout.setTitle('Branding');
el.innerHTML='<h1 class="page-title">Branding &amp; Design</h1><div class="skeleton" style="height:400px"></div>';
const data=await API.get('/admin/branding');
if(!data)return;
const b=data.branding,fonts=data.allowed_fonts||[],domains=data.domains||[];
const social=b.social_links||{},footerLinks=b.footer_links||[];
let links=[...footerLinks],domainList=[...domains];
const subdomain=b.subdomain||'deine-community';

el.innerHTML=`
<style>
.br-grid{display:grid;grid-template-columns:1fr 380px;gap:24px;}
.br-section .section-save{margin-top:12px;width:100%;}
.br-color-row{display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;}
.br-social-row{display:flex;align-items:center;gap:8px;margin-bottom:8px;}
.br-social-row span{width:80px;font-size:13px;text-transform:capitalize;flex-shrink:0;}
.br-upload-area{display:flex;gap:8px;align-items:center;}
.br-logo-thumb{max-height:40px;border-radius:6px;margin-top:6px;}
.br-preset-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-bottom:12px;}
.br-preset{border:2px solid var(--border);border-radius:8px;padding:8px;cursor:pointer;text-align:center;transition:.2s;}
.br-preset:hover{border-color:var(--primary);transform:scale(1.03);}
.br-preset-colors{display:flex;gap:4px;justify-content:center;margin-bottom:4px;}
.br-preset-colors span{width:20px;height:20px;border-radius:50%;display:block;}
.br-preset-name{font-size:11px;color:var(--text-muted);}
.br-preview-frame{border-radius:0 0 12px 12px;overflow:hidden;}
.br-preview-header{padding:14px 16px;display:flex;align-items:center;gap:10px;color:#fff;}
.br-preview-body{padding:16px;}
.br-preview-card{border-radius:10px;padding:14px;margin-bottom:10px;box-shadow:0 1px 3px rgba(0,0,0,.08);}
.br-preview-footer{padding:10px 16px;font-size:11px;display:flex;justify-content:space-between;flex-wrap:wrap;gap:4px;}
.br-email-preview{border:1px solid var(--border);border-radius:10px;overflow:hidden;font-size:13px;}
.br-tabs{display:flex;gap:4px;margin-bottom:16px;flex-wrap:wrap;}
.br-tab{padding:6px 14px;border-radius:6px;font-size:13px;cursor:pointer;background:var(--bg-secondary);border:1px solid var(--border);transition:.2s;}
.br-tab.active{background:var(--primary);color:#fff;border-color:var(--primary);}
.br-tab-content{display:none;}.br-tab-content.active{display:block;}
.br-login-preview{border-radius:10px;overflow:hidden;position:relative;min-height:200px;display:flex;align-items:center;justify-content:center;background:#1e293b;}
.br-step{display:flex;gap:12px;margin-bottom:16px;}.br-step-num{width:28px;height:28px;border-radius:50%;background:var(--primary);color:#fff;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;flex-shrink:0;margin-top:2px;}
.br-step-body{flex:1;}.br-step-body h4{margin:0 0 4px;font-size:14px;}.br-step-body p{margin:0;font-size:13px;color:var(--text-muted);}
.br-code{background:var(--bg-secondary);border:1px solid var(--border);border-radius:6px;padding:10px 14px;font-family:monospace;font-size:12px;word-break:break-all;margin:8px 0;position:relative;}
.br-code-copy{position:absolute;top:6px;right:6px;background:var(--primary);color:#fff;border:none;padding:3px 8px;border-radius:4px;font-size:11px;cursor:pointer;}
.br-info-box{background:var(--bg-secondary);border-left:3px solid var(--primary);border-radius:0 8px 8px 0;padding:12px 16px;margin:12px 0;font-size:13px;}
@media(max-width:900px){.br-grid{grid-template-columns:1fr;}.br-sticky{position:static!important;}.br-preset-grid{grid-template-columns:repeat(2,1fr);}}
</style>
<div class="flex justify-between items-center mb-4">
  <h1 class="page-title" style="margin:0">Branding &amp; Design</h1>
</div>
<div class="br-tabs">
  <div class="br-tab active" data-tab="design">Design</div>
  <div class="br-tab" data-tab="login">Login-Seite</div>
  <div class="br-tab" data-tab="content">Texte &amp; Onboarding</div>
  <div class="br-tab" data-tab="email">E-Mail Branding</div>
  <div class="br-tab" data-tab="advanced">Erweitert</div>
</div>

<!-- TAB: Design -->
<div class="br-tab-content active" data-tab="design">
<div class="br-grid"><div>
  <div class="card mb-4 br-section"><div class="card-header"><h3>Community-Name</h3></div><div class="card-body">
    <div class="form-group"><label class="form-label">Name</label><input class="form-input" id="br-name" value="${H.esc(b.name||'')}" placeholder="z.B. Abnehm Coaching von Anton" maxlength="100"></div>
    <button class="btn btn-primary btn-sm section-save">Speichern</button>
  </div></div>
  <div class="card mb-4 br-section"><div class="card-header"><h3>Logo &amp; Favicon</h3></div><div class="card-body">
    <div class="form-group"><label class="form-label">Logo</label><div class="br-upload-area"><input class="form-input" id="br-logo" value="${H.esc(b.logo_url||'')}" placeholder="https://..."><button class="btn btn-secondary btn-sm br-upload" data-field="logo">Upload</button></div>${b.logo_url?`<img src="${H.esc(b.logo_url)}" class="br-logo-thumb">`:''}</div>
    <div class="form-group"><label class="form-label">Favicon (32x32)</label><div class="br-upload-area"><input class="form-input" id="br-favicon" value="${H.esc(b.favicon_url||'')}" placeholder="32x32 PNG"><button class="btn btn-secondary btn-sm br-upload" data-field="favicon">Upload</button></div></div>
    <button class="btn btn-primary btn-sm section-save">Speichern</button>
  </div></div>
  <div class="card mb-4 br-section"><div class="card-header"><h3>Farbschema-Vorlagen</h3></div><div class="card-body">
    <div class="br-preset-grid">${COLOR_PRESETS.map((p,i)=>`<div class="br-preset" data-preset="${i}"><div class="br-preset-colors"><span style="background:${p.primary}"></span><span style="background:${p.secondary}"></span><span style="background:${p.accent}"></span></div><div class="br-preset-name">${p.name}</div></div>`).join('')}</div>
  </div></div>
  <div class="card mb-4 br-section"><div class="card-header"><h3>Farben &amp; Schriftart</h3></div><div class="card-body">
    <div class="br-color-row">${['primary','secondary','accent'].map(c=>{const lab={primary:'Primaer',secondary:'Sekundaer',accent:'Akzent'};const def={primary:'#1E40AF',secondary:'#6B7280',accent:'#F59E0B'};const v=b[c+'_color']||def[c];return`<div class="form-group"><label class="form-label">${lab[c]}</label><div class="flex items-center gap-2"><input type="color" id="br-${c}" value="${v}" style="width:36px;height:32px;border:none;cursor:pointer;"><input class="form-input br-hex" id="br-${c}-hex" value="${v}" style="font-size:13px;" maxlength="7"></div></div>`;}).join('')}</div>
    <div class="form-group" style="margin-top:12px"><label class="form-label">Schriftart</label><select class="form-input" id="br-font">${fonts.map(f=>`<option value="${f}" ${f===b.font_family?'selected':''}>${f}</option>`).join('')}</select></div>
    <div class="form-group"><label class="form-label">Dark Mode (Member-Bereich)</label>
      <label class="toggle-switch"><input type="checkbox" id="br-darkmode" ${b.dark_mode?'checked':''}><span class="toggle-slider"></span></label>
      <span class="text-sm text-muted" style="margin-left:8px;">Members sehen dunkles Design</span></div>
    <button class="btn btn-primary btn-sm section-save">Speichern</button>
  </div></div>
  <div class="card mb-4 br-section"><div class="card-header flex justify-between items-center"><h3>Footer-Links</h3><button class="btn btn-ghost btn-sm" id="br-add-link">${icon('plus')} Link</button></div><div class="card-body">
    <div id="br-footer-links">${footerLinks.length?footerLinks.map((l,i)=>brFooterRow(l,i)).join(''):'<p class="text-muted text-sm">Z.B. Impressum, Datenschutz</p>'}</div>
    <button class="btn btn-primary btn-sm section-save">Speichern</button>
  </div></div>
  <div class="card mb-4 br-section"><div class="card-header"><h3>Social Media</h3></div><div class="card-body">
    ${['instagram','youtube','tiktok','facebook','linkedin','twitter','website'].map(s=>`<div class="br-social-row"><span>${s}</span><input class="form-input" id="br-social-${s}" value="${H.esc(social[s]||'')}" placeholder="https://..." style="font-size:13px;"></div>`).join('')}
    <button class="btn btn-primary btn-sm section-save">Speichern</button>
  </div></div>
  <div class="card mb-4"><div class="card-body flex justify-between items-center">
    <div><div class="font-semibold">&quot;Powered by Glulando&quot;</div><div class="text-sm text-muted">Im Footer des Member-Bereichs</div></div>
    <label class="toggle-switch"><input type="checkbox" id="br-powered" ${b.powered_by_visible?'checked':''}><span class="toggle-slider"></span></label>
  </div></div>
</div>
<div><div class="card br-sticky" style="position:sticky;top:80px;"><div class="card-header"><h3>Live-Vorschau</h3></div><div id="br-preview" class="br-preview-frame"></div></div></div>
</div></div>

<!-- TAB: Login -->
<div class="br-tab-content" data-tab="login"><div class="br-grid"><div>
  <div class="card mb-4 br-section"><div class="card-header"><h3>Login-Seite</h3></div><div class="card-body">
    <div class="form-group"><label class="form-label">Hintergrundbild</label><div class="br-upload-area"><input class="form-input" id="br-loginbg" value="${H.esc(b.login_bg_url||'')}" placeholder="https://... oder Upload"><button class="btn btn-secondary btn-sm br-upload" data-field="loginbg">Upload</button></div>
    <p class="text-sm text-muted" style="margin-top:4px;">Empfohlen: 1920x1080, dunkles Bild funktioniert am besten.</p></div>
    <button class="btn btn-primary btn-sm section-save">Speichern</button>
  </div></div>
</div><div><div class="card"><div class="card-header"><h3>Login-Vorschau</h3></div><div class="card-body" style="padding:0;"><div class="br-login-preview" id="br-login-preview"></div></div></div></div></div></div>

<!-- TAB: Content -->
<div class="br-tab-content" data-tab="content"><div style="max-width:700px;">
  <div class="card mb-4 br-section"><div class="card-header"><h3>Willkommensnachricht</h3></div><div class="card-body">
    <div class="form-group"><label class="form-label">Text im Member-Dashboard</label><input class="form-input" id="br-welcome" value="${H.esc(b.welcome_message||'')}" placeholder="Willkommen bei deinem Coaching, {name}!" maxlength="500"></div>
    <p class="text-sm text-muted">Platzhalter: <code>{name}</code> = Vorname des Members</p>
    <button class="btn btn-primary btn-sm section-save">Speichern</button>
  </div></div>
  <div class="card mb-4 br-section"><div class="card-header"><h3>Onboarding-Text</h3></div><div class="card-body">
    <div class="form-group"><label class="form-label">Was neue Members nach der Anmeldung sehen</label><textarea class="form-input" id="br-onboarding" rows="4" placeholder="Schoen, dass du dabei bist! Starte am besten mit...">${H.esc(b.onboarding_text||'')}</textarea></div>
    <p class="text-sm text-muted">Wird beim ersten Login angezeigt. Platzhalter: <code>{name}</code></p>
    <button class="btn btn-primary btn-sm section-save">Speichern</button>
  </div></div>
</div></div>

<!-- TAB: E-Mail -->
<div class="br-tab-content" data-tab="email"><div class="br-grid"><div>
  <div class="br-info-box">Diese Einstellungen betreffen E-Mails, die <strong>du als Coach</strong> an deine Members sendest (Willkommen, Kurs-Zugang, Erinnerungen). Die Plattform versendet keine E-Mails in deinem Namen.</div>
  <div class="card mb-4 br-section"><div class="card-header"><h3>E-Mail Branding</h3></div><div class="card-body">
    <div class="form-group"><label class="form-label">Absendername</label><input class="form-input" id="br-sender" value="${H.esc(b.sender_name||'')}" placeholder="z.B. Lars Fitness"><p class="text-sm text-muted" style="margin-top:4px;">Dieser Name erscheint als Absender in allen E-Mails an deine Members.</p></div>
    <div class="form-group"><label class="form-label">Reply-To E-Mail</label><input class="form-input" type="email" id="br-reply" value="${H.esc(b.reply_to_email||'')}" placeholder="kontakt@deinedomain.de"><p class="text-sm text-muted" style="margin-top:4px;">Wenn Members auf deine E-Mail antworten, landet die Antwort hier.</p></div>
    <button class="btn btn-primary btn-sm section-save">Speichern</button>
  </div></div>
</div>
<div><div class="card"><div class="card-header"><h3>E-Mail Vorschau</h3></div><div class="card-body" style="padding:0;"><div id="br-email-preview" class="br-email-preview"></div></div></div></div>
</div></div>

<!-- TAB: Advanced -->
<div class="br-tab-content" data-tab="advanced"><div style="max-width:700px;">

  <div class="card mb-4 br-section"><div class="card-header flex justify-between items-center"><h3>${icon('globe')} Eigene Domain verbinden</h3><button class="btn btn-primary btn-sm" id="br-add-domain">${icon('plus')} Domain</button></div><div class="card-body">
    <p class="text-sm" style="margin-bottom:12px;">Verbinde eine eigene Subdomain (z.B. <strong>app.deinedomain.de</strong>) mit deiner Community. Deine Members sehen dann nur deine Domain, nicht glulando.de.</p>

    <div style="background:var(--bg-secondary);border-radius:10px;padding:16px;margin-bottom:16px;">
      <div style="font-weight:600;margin-bottom:12px;">So gehts — Schritt fuer Schritt:</div>

      <div class="br-step"><div class="br-step-num">1</div><div class="br-step-body"><h4>Subdomain waehlen</h4><p>Waehle eine Subdomain wie <strong>app.deinedomain.de</strong> oder <strong>community.deinedomain.de</strong>. Wichtig: Es muss eine Subdomain sein (mit Punkt), keine Hauptdomain.</p></div></div>

      <div class="br-step"><div class="br-step-num">2</div><div class="br-step-body"><h4>CNAME-Eintrag setzen</h4><p>Gehe zu deinem Domain-Anbieter (z.B. IONOS, Strato, GoDaddy, Namecheap) und erstelle einen neuen DNS-Eintrag:</p>
        <div class="br-code">Typ: <strong>CNAME</strong><br>Name/Host: <strong>app</strong> (oder deine gewaehlte Subdomain)<br>Ziel/Value: <strong>cname.glulando.de</strong><br>TTL: <strong>3600</strong> (oder Auto)<div class="br-code-copy" onclick="navigator.clipboard.writeText('cname.glulando.de');Toast.success('Kopiert!');">Kopieren</div></div>
        <p style="margin-top:8px;"><strong>Beispiel bei IONOS:</strong> Domains &rarr; DNS &rarr; Record hinzufuegen &rarr; CNAME &rarr; Name: app &rarr; Ziel: cname.glulando.de</p>
        <p><strong>Beispiel bei Strato:</strong> Domains &rarr; DNS-Verwaltung &rarr; CNAME &rarr; Subdomain: app &rarr; Wert: cname.glulando.de</p>
      </div></div>

      <div class="br-step"><div class="br-step-num">3</div><div class="br-step-body"><h4>Domain hier hinzufuegen</h4><p>Klicke oben auf "+ Domain", gib deine vollstaendige Subdomain ein (z.B. app.deinedomain.de) und klicke "Hinzufuegen".</p></div></div>

      <div class="br-step"><div class="br-step-num">4</div><div class="br-step-body"><h4>DNS pruefen &amp; SSL</h4><p>Warte 5-30 Minuten bis der DNS-Eintrag aktiv ist, dann klicke "DNS pruefen". Wenn alles korrekt ist, wird automatisch ein SSL-Zertifikat erstellt. Das kann bis zu 10 Minuten dauern.</p></div></div>
    </div>

    <div class="br-info-box">Aktuelle Community-URL: <strong>${H.esc(subdomain)}.glulando.de</strong></div>

    <div id="br-domains" style="margin-top:12px;"></div>
    <div id="br-domain-form" class="hidden" style="margin-top:12px;padding-top:12px;border-top:1px solid var(--border);">
      <div class="form-group"><label class="form-label">Deine Subdomain</label><input class="form-input" id="br-new-domain" placeholder="app.deinedomain.de"></div>
      <div class="flex gap-2"><button class="btn btn-primary btn-sm" id="br-domain-submit">Hinzufuegen</button><button class="btn btn-ghost btn-sm" id="br-domain-cancel">Abbrechen</button></div>
    </div>
  </div></div>

  <div class="card mb-4 br-section"><div class="card-header"><h3>Custom CSS</h3></div><div class="card-body">
    <div class="form-group"><label class="form-label">Eigenes CSS (max 5000 Zeichen)</label>
    <textarea class="form-input" id="br-css" rows="8" style="font-family:monospace;font-size:12px;" placeholder=".member-header { background: #333; }&#10;.sidebar-nav { border-radius: 0; }" maxlength="5000">${H.esc(b.custom_css||'')}</textarea></div>
    <p class="text-sm text-muted">Wird im Member-Bereich geladen. Nur fuer fortgeschrittene Nutzer.</p>
    <button class="btn btn-primary btn-sm section-save">Speichern</button>
  </div></div>
</div></div>
`;

// ── Tabs ──
el.querySelectorAll('.br-tab').forEach(tab=>{tab.addEventListener('click',()=>{
  el.querySelectorAll('.br-tab').forEach(t=>t.classList.remove('active'));
  el.querySelectorAll('.br-tab-content').forEach(c=>c.classList.remove('active'));
  tab.classList.add('active');el.querySelector('.br-tab-content[data-tab="'+tab.dataset.tab+'"]').classList.add('active');
  if(tab.dataset.tab==='email')updateEmailPreview();if(tab.dataset.tab==='login')updateLoginPreview();
});});
// ── Color sync ──
['primary','secondary','accent'].forEach(c=>{const p=document.getElementById('br-'+c),h=document.getElementById('br-'+c+'-hex');p.addEventListener('input',()=>{h.value=p.value;updatePreview();});h.addEventListener('input',()=>{if(/^#[0-9A-Fa-f]{6}$/.test(h.value)){p.value=h.value;updatePreview();}});});
// ── Color Presets ──
el.querySelectorAll('.br-preset').forEach(p=>{p.addEventListener('click',()=>{const pr=COLOR_PRESETS[+p.dataset.preset];if(!pr)return;['primary','secondary','accent'].forEach(c=>{document.getElementById('br-'+c).value=pr[c];document.getElementById('br-'+c+'-hex').value=pr[c];});Toast.success('Farbschema "'+pr.name+'" angewendet');updatePreview();});});
// ── Uploads ──
el.querySelectorAll('.br-upload').forEach(btn=>{btn.addEventListener('click',()=>{const field=btn.dataset.field,inp=document.createElement('input');inp.type='file';inp.accept='image/*';inp.onchange=async()=>{const file=inp.files[0];if(!file)return;const fd=new FormData();fd.append('file',file);fd.append('purpose','branding');btn.disabled=true;btn.textContent='...';const res=await fetch(API.base+'/admin/upload/image',{method:'POST',headers:{'Authorization':'Bearer '+State.token},body:fd});const d=await res.json();btn.disabled=false;btn.textContent='Upload';if(d?.data?.url){const target=field==='loginbg'?'br-loginbg':'br-'+field;document.getElementById(target).value=d.data.url;Toast.success('Hochgeladen!');updatePreview();updateLoginPreview();}else Toast.error(d?.error||'Upload fehlgeschlagen');};inp.click();});});
// ── Footer links ──
document.getElementById('br-add-link').addEventListener('click',()=>{if(links.length>=6){Toast.error('Max. 6 Links');return;}links.push({label:'',url:''});renderBrFooterLinks();});
function renderBrFooterLinks(){const c=document.getElementById('br-footer-links');c.innerHTML=links.map((l,i)=>brFooterRow(l,i)).join('')||'<p class="text-muted text-sm">Keine Links.</p>';c.querySelectorAll('.br-link-del').forEach(b=>b.addEventListener('click',()=>{links.splice(+b.dataset.idx,1);renderBrFooterLinks();}));}
// ── Domains ──
document.getElementById('br-add-domain').addEventListener('click',()=>{if(domainList.length>=2){Toast.error('Max. 2 Domains');return;}document.getElementById('br-domain-form').classList.remove('hidden');});
document.getElementById('br-domain-cancel').addEventListener('click',()=>document.getElementById('br-domain-form').classList.add('hidden'));
document.getElementById('br-domain-submit').addEventListener('click',async()=>{const domain=document.getElementById('br-new-domain').value.trim();if(!domain){Toast.error('Domain eingeben');return;}const btn=document.getElementById('br-domain-submit');btn.disabled=true;btn.textContent='...';const res=await API.post('/admin/domains',{domain,slot:domainList.length?'secondary':'primary'});btn.disabled=false;btn.textContent='Hinzufuegen';if(res){Toast.success('Domain hinzugefuegt!');domainList.push({id:res.id,domain:res.domain,slot:res.slot,verified:false,ssl_status:'pending'});renderBrDomains();document.getElementById('br-domain-form').classList.add('hidden');}});
function renderBrDomains(){const c=document.getElementById('br-domains');c.innerHTML=domainList.length?domainList.map(d=>brDomainRow(d)).join(''):'<p class="text-muted text-sm">Noch keine Domain verbunden.</p>';c.querySelectorAll('.br-domain-verify').forEach(b=>b.addEventListener('click',async()=>{b.disabled=true;b.textContent='Pruefe...';const res=await API.post('/admin/domains/'+b.dataset.id+'/verify');if(res?.verified){Toast.success('Verifiziert!');const d=domainList.find(x=>x.id==b.dataset.id);if(d){d.verified=true;d.ssl_status=res.ssl_status||'active';}renderBrDomains();}else{b.disabled=false;b.textContent='DNS pruefen';}}));c.querySelectorAll('.br-domain-del').forEach(b=>b.addEventListener('click',async()=>{if(!confirm('Domain entfernen?'))return;const res=await API.del('/admin/domains/'+b.dataset.id);if(res){Toast.success('Entfernt');domainList=domainList.filter(x=>x.id!=b.dataset.id);renderBrDomains();}}));}
renderBrDomains();
// ── Preview ──
function updatePreview(){const pc=document.getElementById('br-primary').value,sc=document.getElementById('br-secondary').value,ac=document.getElementById('br-accent').value,logo=document.getElementById('br-logo').value,font=document.getElementById('br-font').value,name=document.getElementById('br-name').value||'Deine Community',dark=document.getElementById('br-darkmode')?.checked,bg=dark?'#0f172a':'#f8fafc',cardBg=dark?'#1e293b':'#fff',txt=dark?'#e2e8f0':'#1e293b',mt=dark?'#94a3b8':'#64748b',fl=getBrFooterLinks();document.getElementById('br-preview').innerHTML='<div style="font-family:\''+font+'\',sans-serif;background:'+bg+';min-height:300px;"><div class="br-preview-header" style="background:'+pc+';">'+(logo?'<img src="'+H.esc(logo)+'" style="height:26px;border-radius:4px;">':'<div style="width:26px;height:26px;background:rgba(255,255,255,.2);border-radius:4px;"></div>')+'<span style="font-weight:600;font-size:14px;">'+H.esc(name)+'</span></div><div class="br-preview-body"><div class="br-preview-card" style="background:'+cardBg+';color:'+txt+';"><div style="font-weight:600;margin-bottom:4px;font-size:15px;">Willkommen!</div><div style="color:'+mt+';font-size:13px;margin-bottom:10px;">Dein Bereich mit eigenem Branding.</div><button style="background:'+ac+';color:#fff;border:none;padding:7px 16px;border-radius:6px;font-size:13px;">Jetzt starten</button></div><div class="br-preview-card" style="background:'+cardBg+';color:'+txt+';display:flex;gap:10px;align-items:center;"><div style="width:36px;height:36px;border-radius:50%;background:'+pc+';opacity:.3;"></div><div><div style="font-size:12px;font-weight:600;">Kurs-Beispiel</div><div style="font-size:11px;color:'+mt+';">3 Module</div></div></div></div><div class="br-preview-footer" style="background:'+(dark?'#0b1120':'#1e293b')+';color:#94a3b8;"><span>'+(fl.map(l=>H.esc(l.label)).join(' &middot; ')||'Impressum')+'</span><span>'+(document.getElementById('br-powered')?.checked?'Powered by Glulando':'')+'</span></div></div>';}
['br-font','br-powered','br-darkmode'].forEach(id=>document.getElementById(id)?.addEventListener('change',updatePreview));
['br-logo','br-name'].forEach(id=>document.getElementById(id)?.addEventListener('input',updatePreview));
updatePreview();
// ── Login Preview ──
function updateLoginPreview(){const bg=document.getElementById('br-loginbg')?.value,pc=document.getElementById('br-primary').value,name=document.getElementById('br-name').value||'Community',logo=document.getElementById('br-logo').value,prev=document.getElementById('br-login-preview');if(!prev)return;prev.innerHTML='<div class="br-login-preview" style="'+(bg?'background:url('+H.esc(bg)+') center/cover;':'background:#1e293b;')+'min-height:260px;"><div style="background:rgba(255,255,255,.95);border-radius:12px;padding:24px;width:220px;text-align:center;">'+(logo?'<img src="'+H.esc(logo)+'" style="height:32px;margin-bottom:8px;">':'')+'<div style="font-weight:600;font-size:14px;margin-bottom:12px;">'+H.esc(name)+'</div><div style="background:#e2e8f0;height:32px;border-radius:6px;margin-bottom:8px;"></div><div style="background:#e2e8f0;height:32px;border-radius:6px;margin-bottom:12px;"></div><div style="background:'+pc+';color:#fff;padding:8px;border-radius:6px;font-size:13px;">Anmelden</div></div></div>';}
document.getElementById('br-loginbg')?.addEventListener('input',updateLoginPreview);
// ── Email Preview ──
function updateEmailPreview(){const pc=document.getElementById('br-primary').value,sender=document.getElementById('br-sender')?.value||'Dein Coach',name=document.getElementById('br-name').value||'Community',logo=document.getElementById('br-logo').value,prev=document.getElementById('br-email-preview');if(!prev)return;prev.innerHTML='<div style="background:'+pc+';padding:16px;text-align:center;color:#fff;">'+(logo?'<img src="'+H.esc(logo)+'" style="height:28px;display:block;margin:0 auto 4px;">':'')+'<div style="font-weight:600;font-size:14px;">'+H.esc(name)+'</div></div><div style="padding:20px;background:#fff;color:#333;"><div style="font-weight:600;margin-bottom:8px;">Hallo {name},</div><div style="font-size:13px;color:#555;line-height:1.6;">willkommen in deinem neuen Kurs! Klicke auf den Button um zu starten.</div><div style="text-align:center;margin:16px 0;"><span style="background:'+pc+';color:#fff;padding:10px 24px;border-radius:6px;font-size:13px;display:inline-block;">Zum Kurs</span></div><div style="font-size:13px;color:#555;">Viele Gruesse,<br>'+H.esc(sender)+'</div></div><div style="padding:12px;background:#f1f5f9;color:#64748b;font-size:11px;text-align:center;">'+H.esc(name)+' &middot; Diese E-Mail wurde automatisch versendet.</div>';}
['br-sender','br-reply'].forEach(id=>document.getElementById(id)?.addEventListener('input',updateEmailPreview));
// ── Save ──
function collectBrPayload(){const sd={};['instagram','youtube','tiktok','facebook','linkedin','twitter','website'].forEach(s=>{const v=document.getElementById('br-social-'+s)?.value.trim();if(v)sd[s]=v;});return{name:document.getElementById('br-name')?.value.trim(),welcome_message:document.getElementById('br-welcome')?.value.trim(),onboarding_text:document.getElementById('br-onboarding')?.value.trim(),logo_url:document.getElementById('br-logo')?.value.trim(),favicon_url:document.getElementById('br-favicon')?.value.trim(),login_bg_url:document.getElementById('br-loginbg')?.value.trim(),primary_color:document.getElementById('br-primary')?.value,secondary_color:document.getElementById('br-secondary')?.value,accent_color:document.getElementById('br-accent')?.value,font_family:document.getElementById('br-font')?.value,footer_links:getBrFooterLinks(),social_links:sd,sender_name:document.getElementById('br-sender')?.value.trim(),reply_to_email:document.getElementById('br-reply')?.value.trim(),powered_by_visible:document.getElementById('br-powered')?.checked,dark_mode:document.getElementById('br-darkmode')?.checked,custom_css:document.getElementById('br-css')?.value.trim()};}
el.querySelectorAll('.section-save').forEach(btn=>{btn.addEventListener('click',async()=>{btn.disabled=true;btn.textContent='Speichern...';const res=await API.patch('/admin/branding',collectBrPayload());btn.disabled=false;btn.textContent='Speichern';if(res)Toast.success('Gespeichert!');});});
}

function brDomainRow(d){const badge=d.verified&&d.ssl_status==='active'?'<span class="badge badge-success">Aktiv</span>':d.verified?'<span class="badge badge-warning">SSL pending</span>':'<span class="badge badge-neutral">Nicht verifiziert</span>';return'<div class="flex justify-between items-center mb-2" style="padding:10px;background:var(--bg-secondary);border-radius:8px;"><div style="min-width:0;flex:1;"><div class="font-semibold text-sm">'+H.esc(d.domain)+'</div><div class="flex gap-2 mt-1">'+badge+'<span class="badge badge-neutral">'+d.slot+'</span></div></div><div class="flex gap-2">'+(!d.verified?'<button class="btn btn-secondary btn-sm br-domain-verify" data-id="'+d.id+'">DNS pruefen</button>':'')+'<button class="btn btn-ghost btn-sm br-domain-del" data-id="'+d.id+'" style="color:#ef4444;">&times;</button></div></div>';}
function brFooterRow(l,i){return'<div class="flex gap-2 mb-2 items-center"><input class="form-input br-link-label" value="'+H.esc(l.label||'')+'" placeholder="Label" data-idx="'+i+'" style="flex:1;font-size:13px;"><input class="form-input br-link-url" value="'+H.esc(l.url||'')+'" placeholder="URL" data-idx="'+i+'" style="flex:2;font-size:13px;"><button class="btn btn-ghost btn-sm br-link-del" data-idx="'+i+'" style="color:#ef4444;">&times;</button></div>';}
function getBrFooterLinks(){const labels=document.querySelectorAll('.br-link-label'),urls=document.querySelectorAll('.br-link-url'),r=[];labels.forEach((el,i)=>{const l=el.value.trim(),u=urls[i]?.value.trim();if(l&&u)r.push({label:l,url:u});});return r;}
