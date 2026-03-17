/**
 * glulando — Admin Branding v2.0
 * Fixes: upload field name, community name editable, section save, better preview, mobile
 * 20260317-v001
 */
(function(){
if(typeof Router!=='undefined') Router.add('/admin/branding',PageAdminBranding,{auth:true,admin:true});
})();

async function PageAdminBranding(_,el){
Layout.setTitle('Branding');
el.innerHTML='<h1 class="page-title">Branding &amp; Design</h1><div class="skeleton" style="height:400px"></div>';
const data=await API.get('/admin/branding');
if(!data)return;
const b=data.branding,fonts=data.allowed_fonts||[],domains=data.domains||[];
const social=b.social_links||{},footerLinks=b.footer_links||[];
let links=[...footerLinks],domainList=[...domains];

el.innerHTML=`
<style>
.br-grid{display:grid;grid-template-columns:1fr 380px;gap:24px;}
.br-section .section-save{margin-top:12px;width:100%;opacity:.7;transition:opacity .2s;}
.br-section .section-save:hover{opacity:1;}
.br-preview-frame{font-family:var(--br-font,'Inter'),sans-serif;border-radius:0 0 12px 12px;overflow:hidden;}
.br-preview-header{padding:14px 16px;display:flex;align-items:center;gap:10px;color:#fff;}
.br-preview-body{padding:16px;background:var(--bg-secondary);}
.br-preview-card{background:var(--card-bg,#fff);border-radius:10px;padding:16px;margin-bottom:12px;}
.br-preview-footer{padding:10px 16px;font-size:11px;display:flex;justify-content:space-between;flex-wrap:wrap;gap:4px;background:var(--bg-tertiary);color:var(--text-muted);}
.br-color-row{display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;}
.br-social-row{display:flex;align-items:center;gap:8px;margin-bottom:8px;}
.br-social-row span{width:80px;font-size:13px;text-transform:capitalize;flex-shrink:0;}
.br-upload-area{display:flex;gap:8px;align-items:center;}
.br-logo-thumb{max-height:40px;border-radius:6px;margin-top:6px;}
@media(max-width:900px){.br-grid{grid-template-columns:1fr;}.br-sticky{position:static!important;}}
</style>
<div class="flex justify-between items-center mb-4">
  <h1 class="page-title" style="margin:0">Branding &amp; Design</h1>
</div>
<div class="br-grid">
<div>
  <!-- Community Name -->
  <div class="card mb-4 br-section" data-section="identity">
    <div class="card-header"><h3>Community-Name</h3></div>
    <div class="card-body">
      <div class="form-group"><label class="form-label">Name deiner Community</label>
        <input class="form-input" id="br-name" value="${H.esc(b.name||'')}" placeholder="z.B. Abnehm Coaching von Anton" maxlength="100">
      </div>
      <div class="form-group"><label class="form-label">Willkommensnachricht</label>
        <input class="form-input" id="br-welcome" value="${H.esc(b.welcome_message||'')}" placeholder="Willkommen bei deinem Coaching!" maxlength="500">
      </div>
      <button class="btn btn-primary btn-sm section-save" data-save="identity">Speichern</button>
    </div>
  </div>

  <!-- Logo & Favicon -->
  <div class="card mb-4 br-section" data-section="logo">
    <div class="card-header"><h3>Logo &amp; Favicon</h3></div>
    <div class="card-body">
      <div class="form-group"><label class="form-label">Logo</label>
        <div class="br-upload-area"><input class="form-input" id="br-logo" value="${H.esc(b.logo_url||'')}" placeholder="https://..."><button class="btn btn-secondary btn-sm br-upload" data-field="logo">Upload</button></div>
        ${b.logo_url?`<img src="${H.esc(b.logo_url)}" class="br-logo-thumb">`:''}
      </div>
      <div class="form-group"><label class="form-label">Favicon (32x32 PNG)</label>
        <div class="br-upload-area"><input class="form-input" id="br-favicon" value="${H.esc(b.favicon_url||'')}" placeholder="32x32 PNG"><button class="btn btn-secondary btn-sm br-upload" data-field="favicon">Upload</button></div>
      </div>
      <button class="btn btn-primary btn-sm section-save" data-save="logo">Speichern</button>
    </div>
  </div>

  <!-- Farben & Font -->
  <div class="card mb-4 br-section" data-section="design">
    <div class="card-header"><h3>Farben &amp; Schriftart</h3></div>
    <div class="card-body">
      <div class="br-color-row">
        ${['primary','secondary','accent'].map(c=>{const lab={primary:'Primaer',secondary:'Sekundaer',accent:'Akzent'};const def={primary:'#1E40AF',secondary:'#6B7280',accent:'#F59E0B'};const v=b[c+'_color']||def[c];return`<div class="form-group"><label class="form-label">${lab[c]}</label><div class="flex items-center gap-2"><input type="color" id="br-${c}" value="${v}" style="width:36px;height:32px;border:none;cursor:pointer;"><input class="form-input br-hex" data-color="${c}" id="br-${c}-hex" value="${v}" style="font-size:13px;" maxlength="7"></div></div>`;}).join('')}
      </div>
      <div class="form-group" style="margin-top:12px;"><label class="form-label">Schriftart</label>
        <select class="form-input" id="br-font">${fonts.map(f=>`<option value="${f}" ${f===b.font_family?'selected':''}>${f}</option>`).join('')}</select>
      </div>
      <button class="btn btn-primary btn-sm section-save" data-save="design">Speichern</button>
    </div>
  </div>

  <!-- Footer Links -->
  <div class="card mb-4 br-section" data-section="footer">
    <div class="card-header flex justify-between items-center"><h3>Footer-Links</h3><button class="btn btn-ghost btn-sm" id="br-add-link">${icon('plus')} Link</button></div>
    <div class="card-body">
      <div id="br-footer-links">${footerLinks.length?footerLinks.map((l,i)=>footerLinkRow(l,i)).join(''):'<p class="text-muted text-sm">Z.B. Impressum, Datenschutz</p>'}</div>
      <button class="btn btn-primary btn-sm section-save" data-save="footer">Speichern</button>
    </div>
  </div>

  <!-- Social Media -->
  <div class="card mb-4 br-section" data-section="social">
    <div class="card-header"><h3>Social Media</h3></div>
    <div class="card-body">
      ${['instagram','youtube','tiktok','facebook','linkedin','twitter','website'].map(s=>`<div class="br-social-row"><span>${s}</span><input class="form-input" id="br-social-${s}" value="${H.esc(social[s]||'')}" placeholder="https://..." style="font-size:13px;"></div>`).join('')}
      <button class="btn btn-primary btn-sm section-save" data-save="social">Speichern</button>
    </div>
  </div>

  <!-- E-Mail Branding -->
  <div class="card mb-4 br-section" data-section="email">
    <div class="card-header"><h3>E-Mail Branding</h3></div>
    <div class="card-body">
      <div class="form-group"><label class="form-label">Absendername</label><input class="form-input" id="br-sender" value="${H.esc(b.sender_name||'')}" placeholder="z.B. Lars Fitness"></div>
      <div class="form-group"><label class="form-label">Reply-To E-Mail</label><input class="form-input" type="email" id="br-reply" value="${H.esc(b.reply_to_email||'')}" placeholder="kontakt@deinedomain.de"></div>
      <button class="btn btn-primary btn-sm section-save" data-save="email">Speichern</button>
    </div>
  </div>

  <!-- Domains -->
  <div class="card mb-4 br-section" data-section="domain">
    <div class="card-header flex justify-between items-center"><h3>${icon('globe')} Eigene Domain</h3><button class="btn btn-primary btn-sm" id="br-add-domain">${icon('plus')} Domain</button></div>
    <div class="card-body">
      <div id="br-domains">${domains.length?domains.map(d=>domainRow(d)).join(''):'<p class="text-muted text-sm">Verbinde deine eigene Domain mit deiner Community.</p>'}</div>
      <div id="br-domain-form" class="hidden" style="margin-top:12px;padding-top:12px;border-top:1px solid var(--border);">
        <div class="form-group"><label class="form-label">Domain</label><input class="form-input" id="br-new-domain" placeholder="app.deinedomain.de"></div>
        <div class="flex gap-2"><button class="btn btn-primary btn-sm" id="br-domain-submit">Hinzufuegen</button><button class="btn btn-ghost btn-sm" id="br-domain-cancel">Abbrechen</button></div>
      </div>
    </div>
  </div>

  <!-- Powered by -->
  <div class="card mb-4"><div class="card-body flex justify-between items-center">
    <div><div class="font-semibold">&quot;Powered by Glulando&quot;</div><div class="text-sm text-muted">Im Footer des Member-Bereichs</div></div>
    <label class="toggle-switch"><input type="checkbox" id="br-powered" ${b.powered_by_visible?'checked':''}><span class="toggle-slider"></span></label>
  </div></div>
</div>

<!-- Preview Sidebar -->
<div><div class="card br-sticky" style="position:sticky;top:80px;">
  <div class="card-header"><h3>Live-Vorschau</h3></div>
  <div id="br-preview" class="br-preview-frame"></div>
</div></div>
</div>`;

// ── Color sync ──
['primary','secondary','accent'].forEach(c=>{
  const p=document.getElementById('br-'+c),h=document.getElementById('br-'+c+'-hex');
  p.addEventListener('input',()=>{h.value=p.value;updatePreview();});
  h.addEventListener('input',()=>{if(/^#[0-9A-Fa-f]{6}$/.test(h.value)){p.value=h.value;updatePreview();}});
});

// ── Upload fix: use 'file' not 'image' ──
el.querySelectorAll('.br-upload').forEach(btn=>{
  btn.addEventListener('click',()=>{
    const field=btn.dataset.field,inp=document.createElement('input');
    inp.type='file';inp.accept='image/*';
    inp.onchange=async()=>{
      const file=inp.files[0];if(!file)return;
      const fd=new FormData();fd.append('file',file);fd.append('purpose','branding');
      btn.disabled=true;btn.textContent='...';
      const res=await fetch(API.base+'/admin/upload/image',{method:'POST',headers:{'Authorization':'Bearer '+State.token},body:fd});
      const d=await res.json();
      btn.disabled=false;btn.textContent='Upload';
      if(d?.data?.url){document.getElementById('br-'+field).value=d.data.url;Toast.success('Hochgeladen!');updatePreview();}
      else Toast.error(d?.error||'Upload fehlgeschlagen');
    };inp.click();
  });
});

// ── Footer links ──
document.getElementById('br-add-link').addEventListener('click',()=>{
  if(links.length>=6){Toast.error('Max. 6 Links');return;}
  links.push({label:'',url:''});renderFooterLinks();
});
function renderFooterLinks(){
  const c=document.getElementById('br-footer-links');
  c.innerHTML=links.map((l,i)=>footerLinkRow(l,i)).join('')||'<p class="text-muted text-sm">Keine Links.</p>';
  c.querySelectorAll('.br-link-del').forEach(b=>b.addEventListener('click',()=>{links.splice(+b.dataset.idx,1);renderFooterLinks();}));
}

// ── Domain management ──
document.getElementById('br-add-domain').addEventListener('click',()=>{
  if(domainList.length>=2){Toast.error('Max. 2 Domains');return;}
  document.getElementById('br-domain-form').classList.remove('hidden');
});
document.getElementById('br-domain-cancel').addEventListener('click',()=>{
  document.getElementById('br-domain-form').classList.add('hidden');
});
document.getElementById('br-domain-submit').addEventListener('click',async()=>{
  const domain=document.getElementById('br-new-domain').value.trim();
  if(!domain){Toast.error('Domain eingeben');return;}
  const btn=document.getElementById('br-domain-submit');
  btn.disabled=true;btn.textContent='...';
  const res=await API.post('/admin/domains',{domain,slot:domainList.length?'secondary':'primary'});
  btn.disabled=false;btn.textContent='Hinzufuegen';
  if(res){Toast.success('Domain hinzugefuegt!');domainList.push({id:res.id,domain:res.domain,slot:res.slot,verified:false,ssl_status:'pending'});renderDomains();document.getElementById('br-domain-form').classList.add('hidden');document.getElementById('br-new-domain').value='';if(res.setup_instructions)Toast.info('CNAME auf cname.glulando.de setzen, dann DNS pruefen.');}
});
function renderDomains(){
  const c=document.getElementById('br-domains');
  c.innerHTML=domainList.length?domainList.map(d=>domainRow(d)).join(''):'<p class="text-muted text-sm">Keine Domain verbunden.</p>';
  c.querySelectorAll('.br-domain-verify').forEach(b=>b.addEventListener('click',async()=>{
    b.disabled=true;b.textContent='Pruefe...';
    const res=await API.post('/admin/domains/'+b.dataset.id+'/verify');
    if(res?.verified){Toast.success('Verifiziert!');const d=domainList.find(x=>x.id==b.dataset.id);if(d){d.verified=true;d.ssl_status=res.ssl_status||'active';}renderDomains();}
    else{b.disabled=false;b.textContent='DNS pruefen';}
  }));
  c.querySelectorAll('.br-domain-del').forEach(b=>b.addEventListener('click',async()=>{
    if(!confirm('Domain wirklich entfernen?'))return;
    const res=await API.del('/admin/domains/'+b.dataset.id);
    if(res){Toast.success('Entfernt');domainList=domainList.filter(x=>x.id!=b.dataset.id);renderDomains();}
  }));
  updatePreview();
}
renderDomains();

// ── Live Preview ──
function updatePreview(){
  const pc=document.getElementById('br-primary').value;
  const sc=document.getElementById('br-secondary').value;
  const ac=document.getElementById('br-accent').value;
  const logo=document.getElementById('br-logo').value;
  const font=document.getElementById('br-font').value;
  const name=document.getElementById('br-name').value||'Deine Community';
  const welcome=document.getElementById('br-welcome').value||'Willkommen in deinem Bereich!';
  const powered=document.getElementById('br-powered')?.checked;
  const fl=getFooterLinksFromDom();
  const activeDomain=domainList.find(d=>d.verified&&d.ssl_status==='active');
  document.getElementById('br-preview').innerHTML=`
  <div style="font-family:'${font}',sans-serif;">
    <div class="br-preview-header" style="background:${pc};">
      ${logo?`<img src="${H.esc(logo)}" style="height:26px;border-radius:4px;">`:'<div style="width:26px;height:26px;background:rgba(255,255,255,.2);border-radius:4px;"></div>'}
      <span style="font-weight:600;font-size:14px;">${H.esc(name)}</span>
    </div>
    ${activeDomain?`<div style="background:#065f46;color:#a7f3d0;padding:4px 16px;font-size:11px;">${H.esc(activeDomain.domain)}</div>`:''}
    <div class="br-preview-body">
      <div class="br-preview-card">
        <div style="font-weight:600;margin-bottom:4px;font-size:15px;">${H.esc(welcome)}</div>
        <div style="color:${sc};font-size:13px;margin-bottom:10px;">Dein Member-Bereich mit eigenem Branding.</div>
        <button style="background:${ac};color:#fff;border:none;padding:7px 16px;border-radius:6px;font-size:13px;cursor:default;">Jetzt starten</button>
      </div>
      <div class="br-preview-card" style="display:flex;gap:10px;align-items:center;">
        <div style="width:36px;height:36px;border-radius:50%;background:${pc};opacity:.3;"></div>
        <div><div style="font-size:12px;font-weight:600;">Kurs-Beispiel</div><div style="font-size:11px;color:${sc};">3 Module &middot; 12 Lektionen</div></div>
      </div>
    </div>
    <div class="br-preview-footer">
      <span>${fl.map(l=>H.esc(l.label)).join(' &middot; ')||'Impressum'}</span>
      <span>${powered?'Powered by Glulando':''}</span>
    </div>
  </div>`;
}
['br-font','br-powered'].forEach(id=>document.getElementById(id)?.addEventListener('change',updatePreview));
['br-logo','br-name','br-welcome'].forEach(id=>document.getElementById(id)?.addEventListener('input',updatePreview));
updatePreview();

// ── Section Save ──
function collectPayload(){
  const socialData={};
  ['instagram','youtube','tiktok','facebook','linkedin','twitter','website'].forEach(s=>{const v=document.getElementById('br-social-'+s).value.trim();if(v)socialData[s]=v;});
  return{
    name:document.getElementById('br-name').value.trim(),
    welcome_message:document.getElementById('br-welcome').value.trim(),
    logo_url:document.getElementById('br-logo').value.trim(),
    favicon_url:document.getElementById('br-favicon').value.trim(),
    primary_color:document.getElementById('br-primary').value,
    secondary_color:document.getElementById('br-secondary').value,
    accent_color:document.getElementById('br-accent').value,
    font_family:document.getElementById('br-font').value,
    footer_links:getFooterLinksFromDom(),
    social_links:socialData,
    sender_name:document.getElementById('br-sender').value.trim(),
    reply_to_email:document.getElementById('br-reply').value.trim(),
    powered_by_visible:document.getElementById('br-powered').checked,
  };
}
el.querySelectorAll('.section-save').forEach(btn=>{
  btn.addEventListener('click',async()=>{
    btn.disabled=true;btn.textContent='Speichern...';
    const res=await API.patch('/admin/branding',collectPayload());
    btn.disabled=false;btn.textContent='Speichern';
    if(res)Toast.success('Gespeichert!');
  });
});
}

function domainRow(d){
  const badge=d.verified&&d.ssl_status==='active'?'<span class="badge badge-success">Aktiv</span>':d.verified?'<span class="badge badge-warning">SSL pending</span>':'<span class="badge badge-neutral">Nicht verifiziert</span>';
  return`<div class="flex justify-between items-center mb-2" style="padding:10px;background:var(--bg-secondary);border-radius:8px;">
    <div style="min-width:0;flex:1;"><div class="font-semibold text-sm">${H.esc(d.domain)}</div><div class="flex gap-2 mt-1">${badge}<span class="badge badge-neutral">${d.slot}</span></div></div>
    <div class="flex gap-2">${!d.verified?`<button class="btn btn-secondary btn-sm br-domain-verify" data-id="${d.id}">DNS pruefen</button>`:''}<button class="btn btn-ghost btn-sm br-domain-del" data-id="${d.id}" style="color:#ef4444;">&times;</button></div>
  </div>`;
}
function footerLinkRow(l,i){
  return`<div class="flex gap-2 mb-2 items-center"><input class="form-input br-link-label" value="${H.esc(l.label||'')}" placeholder="Label" data-idx="${i}" style="flex:1;font-size:13px;"><input class="form-input br-link-url" value="${H.esc(l.url||'')}" placeholder="URL" data-idx="${i}" style="flex:2;font-size:13px;"><button class="btn btn-ghost btn-sm br-link-del" data-idx="${i}" style="color:#ef4444;">&times;</button></div>`;
}
function getFooterLinksFromDom(){
  const labels=document.querySelectorAll('.br-link-label'),urls=document.querySelectorAll('.br-link-url'),r=[];
  labels.forEach((el,i)=>{const l=el.value.trim(),u=urls[i]?.value.trim();if(l&&u)r.push({label:l,url:u});});
  return r;
}
