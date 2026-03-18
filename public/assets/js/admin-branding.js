/**
 * glulando — Admin Branding v3.4
 * v3.4: fix login preview bg image visibility
 * 20260318-v006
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

const PUSH_BANNER_PRESETS=[
  {name:'Indigo',bg:'#4F46E5',text:'#FFFFFF',btn:'#FFFFFF',btnText:'#4F46E5'},
  {name:'Emerald',bg:'#059669',text:'#FFFFFF',btn:'#ECFDF5',btnText:'#059669'},
  {name:'Rose',bg:'#E11D48',text:'#FFFFFF',btn:'#FFF1F2',btnText:'#E11D48'},
  {name:'Dark',bg:'#1E293B',text:'#E2E8F0',btn:'#F59E0B',btnText:'#1E293B'},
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
const $=s=>el.querySelector(s);

// Push banner defaults
const pb={
  enabled: b.push_banner_enabled!==undefined?!!b.push_banner_enabled:true,
  title: b.push_banner_title||'Verpasse keine wichtigen Updates mehr!',
  text: b.push_banner_text||'Neue Kurse, Webinare & exklusive Angebote \u2014 direkt auf dein Ger\u00e4t. Kostenlos & jederzeit abschaltbar.',
  btn_text: b.push_banner_btn_text||'Jetzt aktivieren',
  btn_emoji: b.push_banner_btn_emoji||'\u2705',
  bg_color: b.push_banner_bg_color||'#4F46E5',
  text_color: b.push_banner_text_color||'#FFFFFF',
  btn_color: b.push_banner_btn_color||'#FFFFFF',
  btn_text_color: b.push_banner_btn_text_color||'#4F46E5',
  image_url: b.push_banner_image_url||'',
  icon: b.push_banner_icon||'\uD83D\uDD14'
};

el.innerHTML=`
<style>
.br-grid{display:grid;grid-template-columns:1fr 380px;gap:24px;}
.br-section .section-save{margin-top:12px;width:100%;}
.br-color-row{display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;}
.br-color-row-2{display:grid;grid-template-columns:1fr 1fr;gap:12px;}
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
.br-login-preview{border-radius:10px;overflow:hidden;position:relative;min-height:320px;display:flex;align-items:center;justify-content:center;background:#1e293b;background-size:cover;background-position:center;}
.br-step{display:flex;gap:12px;margin-bottom:16px;}.br-step-num{width:28px;height:28px;border-radius:50%;background:var(--primary);color:#fff;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;flex-shrink:0;margin-top:2px;}
.br-step-body{flex:1;}.br-step-body h4{margin:0 0 4px;font-size:14px;}.br-step-body p{margin:0;font-size:13px;color:var(--text-muted);}
.br-code{background:var(--bg-secondary);border:1px solid var(--border);border-radius:6px;padding:10px 14px;font-family:monospace;font-size:12px;word-break:break-all;margin:8px 0;position:relative;}
.br-code-copy{position:absolute;top:6px;right:6px;background:var(--primary);color:#fff;border:none;padding:3px 8px;border-radius:4px;font-size:11px;cursor:pointer;}
.br-info-box{background:var(--bg-secondary);border-left:3px solid var(--primary);border-radius:0 8px 8px 0;padding:12px 16px;margin:12px 0;font-size:13px;}
.pb-preset-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-bottom:12px;}
.pb-preset{border:2px solid var(--border);border-radius:8px;padding:8px 6px;cursor:pointer;text-align:center;transition:.2s;}
.pb-preset:hover{border-color:var(--primary);transform:scale(1.03);}
.pb-preset-bar{height:24px;border-radius:4px;margin-bottom:4px;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:700;}
.pb-preset-name{font-size:10px;color:var(--text-muted);}
.pb-emoji-btn{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border:1px solid var(--border);border-radius:8px;background:var(--bg-secondary);cursor:pointer;font-size:20px;min-width:60px;justify-content:center;}
.pb-emoji-btn:hover{border-color:var(--primary);}
.pb-emoji-picker{position:absolute;z-index:100;background:var(--bg);border:1px solid var(--border);border-radius:10px;padding:8px;box-shadow:0 8px 24px rgba(0,0,0,.2);display:grid;grid-template-columns:repeat(8,1fr);gap:4px;max-height:200px;overflow-y:auto;}
.pb-emoji-picker span{font-size:20px;cursor:pointer;padding:4px;border-radius:4px;text-align:center;}
.pb-emoji-picker span:hover{background:var(--bg-secondary);}
@media(max-width:900px){.br-grid{grid-template-columns:1fr;}.br-sticky{position:static!important;}.br-preset-grid{grid-template-columns:repeat(2,1fr);}.pb-preset-grid{grid-template-columns:repeat(2,1fr);}}
</style>
<div class="flex justify-between items-center mb-4">
  <h1 class="page-title" style="margin:0">Branding &amp; Design</h1>
</div>
<div class="br-tabs">
  <div class="br-tab active" data-tab="design">Design</div>
  <div class="br-tab" data-tab="push">Push-Banner</div>
  <div class="br-tab" data-tab="login">Login-Seite</div>
  <div class="br-tab" data-tab="content">Texte &amp; Onboarding</div>
  <div class="br-tab" data-tab="email">E-Mail Branding</div>
  <div class="br-tab" data-tab="advanced">Erweitert</div>
</div>
<!-- TAB: Design -->
<div class="br-tab-content active" data-tab="design"><div class="br-grid"><div>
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

<!-- TAB: Push-Banner -->
<div class="br-tab-content" data-tab="push"><div class="br-grid"><div>
  <div class="card mb-4"><div class="card-body flex justify-between items-center">
    <div><div class="font-semibold">Push-Banner aktiviert</div><div class="text-sm text-muted">Banner wird neuen Members angezeigt, die noch keine Push-Benachrichtigungen aktiviert haben.</div></div>
    <label class="toggle-switch"><input type="checkbox" id="pb-enabled" ${pb.enabled?'checked':''}><span class="toggle-slider"></span></label>
  </div></div>
  <div class="card mb-4 br-section"><div class="card-header"><h3>Farb-Vorlagen</h3></div><div class="card-body">
    <div class="pb-preset-grid">${PUSH_BANNER_PRESETS.map((p,i)=>`<div class="pb-preset" data-pbpreset="${i}"><div class="pb-preset-bar" style="background:${p.bg};color:${p.text};">Aa</div><div class="pb-preset-name">${p.name}</div></div>`).join('')}</div>
  </div></div>
  <div class="card mb-4 br-section"><div class="card-header"><h3>Texte</h3></div><div class="card-body">
    <div class="form-group"><label class="form-label">Titel</label><input class="form-input" id="pb-title" value="${H.esc(pb.title)}" maxlength="200"></div>
    <div class="form-group"><label class="form-label">Beschreibung</label><textarea class="form-input" id="pb-text" rows="3" maxlength="500">${H.esc(pb.text)}</textarea></div>
    <div class="form-group"><label class="form-label">Button-Text</label><input class="form-input" id="pb-btn-text" value="${H.esc(pb.btn_text)}" maxlength="100"></div>
    <button class="btn btn-primary btn-sm section-save">Speichern</button>
  </div></div>
  <div class="card mb-4 br-section"><div class="card-header"><h3>Emojis</h3></div><div class="card-body">
    <div class="flex gap-4" style="align-items:flex-start;">
      <div class="form-group" style="position:relative;"><label class="form-label">Icon (links)</label><div class="pb-emoji-btn" id="pb-icon-btn">${pb.icon}</div><div class="pb-emoji-picker hidden" id="pb-icon-picker"></div></div>
      <div class="form-group" style="position:relative;"><label class="form-label">Button-Emoji</label><div class="pb-emoji-btn" id="pb-emoji-btn">${pb.btn_emoji}</div><div class="pb-emoji-picker hidden" id="pb-emoji-picker"></div></div>
    </div>
    <input type="hidden" id="pb-icon" value="${H.esc(pb.icon)}">
    <input type="hidden" id="pb-btn-emoji" value="${H.esc(pb.btn_emoji)}">
    <button class="btn btn-primary btn-sm section-save">Speichern</button>
  </div></div>
  <div class="card mb-4 br-section"><div class="card-header"><h3>Farben</h3></div><div class="card-body">
    <div class="br-color-row-2">
      <div class="form-group"><label class="form-label">Hintergrund</label><div class="flex items-center gap-2"><input type="color" id="pb-bg-color" value="${pb.bg_color}" style="width:36px;height:32px;border:none;cursor:pointer;"><input class="form-input pb-hex" data-target="pb-bg-color" value="${pb.bg_color}" style="font-size:13px;" maxlength="7"></div></div>
      <div class="form-group"><label class="form-label">Textfarbe</label><div class="flex items-center gap-2"><input type="color" id="pb-text-color" value="${pb.text_color}" style="width:36px;height:32px;border:none;cursor:pointer;"><input class="form-input pb-hex" data-target="pb-text-color" value="${pb.text_color}" style="font-size:13px;" maxlength="7"></div></div>
      <div class="form-group"><label class="form-label">Button-Farbe</label><div class="flex items-center gap-2"><input type="color" id="pb-btn-color" value="${pb.btn_color}" style="width:36px;height:32px;border:none;cursor:pointer;"><input class="form-input pb-hex" data-target="pb-btn-color" value="${pb.btn_color}" style="font-size:13px;" maxlength="7"></div></div>
      <div class="form-group"><label class="form-label">Button-Textfarbe</label><div class="flex items-center gap-2"><input type="color" id="pb-btn-text-color" value="${pb.btn_text_color}" style="width:36px;height:32px;border:none;cursor:pointer;"><input class="form-input pb-hex" data-target="pb-btn-text-color" value="${pb.btn_text_color}" style="font-size:13px;" maxlength="7"></div></div>
    </div>
    <button class="btn btn-primary btn-sm section-save">Speichern</button>
  </div></div>
  <div class="card mb-4 br-section"><div class="card-header"><h3>Bild (optional)</h3></div><div class="card-body">
    <div class="form-group"><label class="form-label">Bild statt Emoji-Icon</label>
      <div class="br-upload-area"><input class="form-input" id="pb-image-url" value="${H.esc(pb.image_url)}" placeholder="https://... oder Upload"><button class="btn btn-secondary btn-sm br-upload" data-field="pb-image">Upload</button></div>
      <p class="text-sm text-muted" style="margin-top:4px;">Wenn gesetzt, wird das Bild statt des Emoji-Icons angezeigt. Empfohlen: 48x48 oder 96x96 PNG.</p>
    </div>
    <button class="btn btn-primary btn-sm section-save">Speichern</button>
  </div></div>
</div>
<div><div class="card br-sticky" style="position:sticky;top:80px;"><div class="card-header"><h3>Banner-Vorschau</h3></div><div class="card-body" style="padding:0;"><div id="pb-preview" style="border-radius:0 0 12px 12px;overflow:hidden;"></div></div></div></div>
</div></div>

<!-- TAB: Login -->
<div class="br-tab-content" data-tab="login"><div class="br-grid"><div>
  <div class="card mb-4 br-section"><div class="card-header"><h3>Login-Seite</h3></div><div class="card-body">
    <div class="form-group"><label class="form-label">Hintergrundbild</label><div class="br-upload-area"><input class="form-input" id="br-loginbg" value="${H.esc(b.login_bg_url||'')}" placeholder="https://... oder Upload"><button class="btn btn-secondary btn-sm br-upload" data-field="loginbg">Upload</button></div>
    <p class="text-sm text-muted" style="margin-top:4px;">Empfohlen: 1920x1080, dunkles Bild funktioniert am besten.</p></div>
    <button class="btn btn-primary btn-sm section-save">Speichern</button>
  </div></div>
</div><div><div class="card"><div class="card-header"><h3>Login-Vorschau</h3></div><div class="card-body" style="padding:0;"><div id="br-login-preview" style="border-radius:0 0 10px 10px;overflow:hidden;"></div></div></div></div></div></div>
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
  if(tab.dataset.tab==='email')updateEmailPreview();
  if(tab.dataset.tab==='login')updateLoginPreview();
  if(tab.dataset.tab==='push')updatePushPreview();
});});

// ── Color sync (design tab) ──
['primary','secondary','accent'].forEach(c=>{const p=$('#br-'+c),h=$('#br-'+c+'-hex');if(!p||!h)return;p.addEventListener('input',()=>{h.value=p.value;updatePreview();});h.addEventListener('input',()=>{if(/^#[0-9A-Fa-f]{6}$/.test(h.value)){p.value=h.value;updatePreview();}});});

// ── Color sync (push banner tab) ──
el.querySelectorAll('.pb-hex').forEach(hex=>{
  const tgt=hex.dataset.target;const cp=$('#'+tgt);if(!cp)return;
  cp.addEventListener('input',()=>{hex.value=cp.value;updatePushPreview();});
  hex.addEventListener('input',()=>{if(/^#[0-9A-Fa-f]{6}$/.test(hex.value)){cp.value=hex.value;updatePushPreview();}});
});

// ── Push Banner Presets ──
el.querySelectorAll('.pb-preset').forEach(p=>{p.addEventListener('click',()=>{
  const pr=PUSH_BANNER_PRESETS[+p.dataset.pbpreset];if(!pr)return;
  $('#pb-bg-color').value=pr.bg; el.querySelector('.pb-hex[data-target="pb-bg-color"]').value=pr.bg;
  $('#pb-text-color').value=pr.text; el.querySelector('.pb-hex[data-target="pb-text-color"]').value=pr.text;
  $('#pb-btn-color').value=pr.btn; el.querySelector('.pb-hex[data-target="pb-btn-color"]').value=pr.btn;
  $('#pb-btn-text-color').value=pr.btnText; el.querySelector('.pb-hex[data-target="pb-btn-text-color"]').value=pr.btnText;
  Toast.success('Farbvorlage "'+pr.name+'" angewendet');
  updatePushPreview();
});});

// ── Emoji Picker ──
const EMOJI_LIST=['\uD83D\uDD14','\uD83D\uDCE2','\uD83D\uDCF1','\u2B50','\uD83D\uDD25','\uD83C\uDF89','\uD83D\uDCA1','\uD83C\uDFAF','\uD83D\uDE80','\uD83D\uDCAC','\u2764\uFE0F','\uD83C\uDF1F','\uD83D\uDCE3','\uD83D\uDCC8','\uD83C\uDF81','\uD83D\uDCCC','\u2705','\u2714\uFE0F','\uD83D\uDC4D','\uD83D\uDE4C','\uD83C\uDF08','\u26A1','\uD83C\uDF0D','\uD83D\uDCAA','\uD83D\uDD51','\uD83C\uDF93','\uD83D\uDCDA','\uD83C\uDFC6','\u2728','\uD83C\uDF3F','\uD83C\uDF1E','\uD83E\uDDE0'];
function setupEmojiPicker(btnId,pickerId,hiddenId){
  const btn=$(btnId),picker=$(pickerId),hidden=$(hiddenId);if(!btn||!picker||!hidden)return;
  picker.innerHTML=EMOJI_LIST.map(e=>'<span data-e="'+e+'">'+e+'</span>').join('');
  btn.addEventListener('click',e=>{e.stopPropagation();picker.classList.toggle('hidden');});
  picker.querySelectorAll('span').forEach(s=>{s.addEventListener('click',e=>{
    e.stopPropagation();hidden.value=s.dataset.e;btn.textContent=s.dataset.e;picker.classList.add('hidden');updatePushPreview();
  });});
  document.addEventListener('click',()=>picker.classList.add('hidden'));
}
setupEmojiPicker('#pb-icon-btn','#pb-icon-picker','#pb-icon');
setupEmojiPicker('#pb-emoji-btn','#pb-emoji-picker','#pb-btn-emoji');

// ── Push Banner Preview ──
function updatePushPreview(){
  const prev=$('#pb-preview');if(!prev)return;
  const bgC=$('#pb-bg-color')?.value||'#4F46E5';
  const txtC=$('#pb-text-color')?.value||'#FFFFFF';
  const btnC=$('#pb-btn-color')?.value||'#FFFFFF';
  const btnTxtC=$('#pb-btn-text-color')?.value||'#4F46E5';
  const title=$('#pb-title')?.value||'Push aktivieren';
  const text=$('#pb-text')?.value||'';
  const btnText=$('#pb-btn-text')?.value||'Aktivieren';
  const btnEmoji=$('#pb-btn-emoji')?.value||'\u2705';
  const iconE=$('#pb-icon')?.value||'\uD83D\uDD14';
  const imgUrl=$('#pb-image-url')?.value||'';
  const enabled=$('#pb-enabled')?.checked;

  if(!enabled){prev.innerHTML='<div style="padding:24px;text-align:center;color:var(--text-muted);font-size:13px;">Banner ist deaktiviert</div>';return;}

  prev.innerHTML=`<div style="background:${bgC};color:${txtC};padding:18px 20px;display:flex;align-items:center;gap:14px;flex-wrap:wrap;">
    ${imgUrl?`<img src="${H.esc(imgUrl)}" style="height:48px;width:48px;object-fit:cover;border-radius:8px;flex-shrink:0;">`:`<div style="font-size:28px;flex-shrink:0">${iconE}</div>`}
    <div style="flex:1;min-width:180px;">
      <div style="font-weight:700;font-size:15px;margin-bottom:3px;color:${txtC}">${H.esc(title)}</div>
      <div style="font-size:13px;opacity:.85;color:${txtC}">${H.esc(text)}</div>
    </div>
    <button style="background:${btnC};color:${btnTxtC};border:none;padding:10px 22px;border-radius:8px;font-size:14px;font-weight:700;white-space:nowrap;box-shadow:0 2px 8px rgba(0,0,0,.2);flex-shrink:0;cursor:default;">${btnEmoji} ${H.esc(btnText)}</button>
    <span style="opacity:.6;font-size:12px;cursor:default;flex-shrink:0;">Nein danke</span>
  </div>`;
}
// Wire up push preview updates
['pb-title','pb-text','pb-btn-text','pb-image-url'].forEach(id=>$('#'+id)?.addEventListener('input',updatePushPreview));
$('#pb-enabled')?.addEventListener('change',updatePushPreview);
updatePushPreview();

// ── Color Presets (design) ──
el.querySelectorAll('.br-preset').forEach(p=>{p.addEventListener('click',()=>{const pr=COLOR_PRESETS[+p.dataset.preset];if(!pr)return;['primary','secondary','accent'].forEach(c=>{const pc=$('#br-'+c),hc=$('#br-'+c+'-hex');if(pc)pc.value=pr[c];if(hc)hc.value=pr[c];});Toast.success('Farbschema "'+pr.name+'" angewendet');updatePreview();});});

// ── Uploads ──
el.querySelectorAll('.br-upload').forEach(btn=>{btn.addEventListener('click',()=>{const field=btn.dataset.field,inp=document.createElement('input');inp.type='file';inp.accept='image/*';inp.onchange=async()=>{const file=inp.files[0];if(!file)return;const fd=new FormData();fd.append('file',file);fd.append('purpose','branding');btn.disabled=true;btn.textContent='...';const res=await fetch(API.base+'/admin/upload/image',{method:'POST',headers:{'Authorization':'Bearer '+State.token},body:fd});const d=await res.json();btn.disabled=false;btn.textContent='Upload';if(d?.data?.url){
  let target;
  if(field==='loginbg')target='br-loginbg';
  else if(field==='pb-image')target='pb-image-url';
  else target='br-'+field;
  $('#'+target).value=d.data.url;Toast.success('Hochgeladen!');updatePreview();updateLoginPreview();updatePushPreview();
}else Toast.error(d?.error||'Upload fehlgeschlagen');};inp.click();});});

// ── Footer links ──
$('#br-add-link')?.addEventListener('click',()=>{if(links.length>=6){Toast.error('Max. 6 Links');return;}links.push({label:'',url:''});renderBrFooterLinks();});
function renderBrFooterLinks(){const c=$('#br-footer-links');if(!c)return;c.innerHTML=links.map((l,i)=>brFooterRow(l,i)).join('')||'<p class="text-muted text-sm">Keine Links.</p>';c.querySelectorAll('.br-link-del').forEach(b=>b.addEventListener('click',()=>{links.splice(+b.dataset.idx,1);renderBrFooterLinks();}));}

// ── Domains ──
const domAddBtn=$('#br-add-domain');
const domForm=$('#br-domain-form');
const domSubmit=$('#br-domain-submit');
const domCancel=$('#br-domain-cancel');
const domInput=$('#br-new-domain');
if(domAddBtn) domAddBtn.addEventListener('click',()=>{
  if(domainList.length>=2){Toast.error('Max. 2 Domains');return;}
  if(domForm){domForm.classList.remove('hidden');domForm.scrollIntoView({behavior:'smooth',block:'center'});}
  if(domInput) domInput.focus();
});
if(domCancel) domCancel.addEventListener('click',()=>{if(domForm)domForm.classList.add('hidden');});
if(domSubmit) domSubmit.addEventListener('click',async()=>{
  const domain=domInput?.value.trim();
  if(!domain){Toast.error('Domain eingeben');return;}
  domSubmit.disabled=true;domSubmit.textContent='...';
  const res=await API.post('/admin/domains',{domain,slot:domainList.length?'secondary':'primary'});
  domSubmit.disabled=false;domSubmit.textContent='Hinzufuegen';
  if(res){Toast.success('Domain hinzugefuegt!');domainList.push({id:res.id,domain:res.domain,slot:res.slot,verified:false,ssl_status:'pending'});renderBrDomains();if(domForm)domForm.classList.add('hidden');}
});
function renderBrDomains(){const c=$('#br-domains');if(!c)return;c.innerHTML=domainList.length?domainList.map(d=>brDomainRow(d)).join(''):'<p class="text-muted text-sm">Noch keine Domain verbunden.</p>';c.querySelectorAll('.br-domain-verify').forEach(b=>b.addEventListener('click',async()=>{b.disabled=true;b.textContent='Pruefe...';const res=await API.post('/admin/domains/'+b.dataset.id+'/verify');if(res?.verified){Toast.success('Verifiziert!');const d=domainList.find(x=>x.id==b.dataset.id);if(d){d.verified=true;d.ssl_status=res.ssl_status||'active';}renderBrDomains();}else{b.disabled=false;b.textContent='DNS pruefen';}}));c.querySelectorAll('.br-domain-del').forEach(b=>b.addEventListener('click',async()=>{if(!confirm('Domain entfernen?'))return;const res=await API.del('/admin/domains/'+b.dataset.id);if(res){Toast.success('Entfernt');domainList=domainList.filter(x=>x.id!=b.dataset.id);renderBrDomains();}}));}
renderBrDomains();

// ── Design Preview ──
function updatePreview(){const pc=$('#br-primary')?.value||'#1E40AF',sc=$('#br-secondary')?.value||'#6B7280',ac=$('#br-accent')?.value||'#F59E0B',logo=$('#br-logo')?.value||'',font=$('#br-font')?.value||'Inter',name=$('#br-name')?.value||'Deine Community',dark=$('#br-darkmode')?.checked,bg=dark?'#0f172a':'#f8fafc',cardBg=dark?'#1e293b':'#fff',txt=dark?'#e2e8f0':'#1e293b',mt=dark?'#94a3b8':'#64748b',fl=getBrFooterLinks(),prev=$('#br-preview');if(!prev)return;prev.innerHTML='<div style="font-family:\''+font+'\',sans-serif;background:'+bg+';min-height:300px;"><div class="br-preview-header" style="background:'+pc+';">'+(logo?'<img src="'+H.esc(logo)+'" style="height:26px;border-radius:4px;">':'<div style="width:26px;height:26px;background:rgba(255,255,255,.2);border-radius:4px;"></div>')+'<span style="font-weight:600;font-size:14px;">'+H.esc(name)+'</span></div><div class="br-preview-body"><div class="br-preview-card" style="background:'+cardBg+';color:'+txt+';"><div style="font-weight:600;margin-bottom:4px;font-size:15px;">Willkommen!</div><div style="color:'+mt+';font-size:13px;margin-bottom:10px;">Dein Bereich mit eigenem Branding.</div><button style="background:'+ac+';color:#fff;border:none;padding:7px 16px;border-radius:6px;font-size:13px;">Jetzt starten</button></div><div class="br-preview-card" style="background:'+cardBg+';color:'+txt+';display:flex;gap:10px;align-items:center;"><div style="width:36px;height:36px;border-radius:50%;background:'+pc+';opacity:.3;"></div><div><div style="font-size:12px;font-weight:600;">Kurs-Beispiel</div><div style="font-size:11px;color:'+mt+';">3 Module</div></div></div></div><div class="br-preview-footer" style="background:'+(dark?'#0b1120':'#1e293b')+';color:#94a3b8;"><span>'+(fl.map(l=>H.esc(l.label)).join(' &middot; ')||'Impressum')+'</span><span>'+($('#br-powered')?.checked?'Powered by Glulando':'')+'</span></div></div>';}
['br-font','br-powered','br-darkmode'].forEach(id=>$('#'+id)?.addEventListener('change',updatePreview));
['br-logo','br-name'].forEach(id=>$('#'+id)?.addEventListener('input',updatePreview));
updatePreview();

// ── Login Preview (v3.4 — fixed: no nested div, bg image visible with overlay) ──
function updateLoginPreview(){
  const bg=$('#br-loginbg')?.value,pc=$('#br-primary')?.value||'#1E40AF',name=$('#br-name')?.value||'Community',logo=$('#br-logo')?.value,prev=$('#br-login-preview');
  if(!prev)return;
  const bgStyle=bg?'background-image:url(\''+H.esc(bg)+'\');background-size:cover;background-position:center;':'background:#1e293b;';
  prev.innerHTML='<div style="position:relative;min-height:340px;display:flex;align-items:center;justify-content:center;'+bgStyle+'">'
    +(bg?'<div style="position:absolute;inset:0;background:rgba(0,0,0,.35);"></div>':'')
    +'<div style="position:relative;z-index:1;background:rgba(255,255,255,.95);border-radius:14px;padding:28px 24px;width:240px;text-align:center;box-shadow:0 8px 32px rgba(0,0,0,.25);">'
    +(logo?'<img src="'+H.esc(logo)+'" style="height:36px;margin-bottom:10px;">':'')
    +'<div style="font-weight:700;font-size:15px;margin-bottom:14px;color:#1e293b;">'+H.esc(name)+'</div>'
    +'<div style="background:#e2e8f0;height:36px;border-radius:8px;margin-bottom:10px;"></div>'
    +'<div style="background:#e2e8f0;height:36px;border-radius:8px;margin-bottom:14px;"></div>'
    +'<div style="background:'+pc+';color:#fff;padding:10px;border-radius:8px;font-size:14px;font-weight:600;cursor:default;">Anmelden</div>'
    +'</div></div>';
}
$('#br-loginbg')?.addEventListener('input',updateLoginPreview);
updateLoginPreview();

// ── Email Preview ──
function updateEmailPreview(){const pc=$('#br-primary')?.value||'#1E40AF',sender=$('#br-sender')?.value||'Dein Coach',name=$('#br-name')?.value||'Community',logo=$('#br-logo')?.value,prev=$('#br-email-preview');if(!prev)return;prev.innerHTML='<div style="background:'+pc+';padding:16px;text-align:center;color:#fff;">'+(logo?'<img src="'+H.esc(logo)+'" style="height:28px;display:block;margin:0 auto 4px;">':'')+'<div style="font-weight:600;font-size:14px;">'+H.esc(name)+'</div></div><div style="padding:20px;background:#fff;color:#333;"><div style="font-weight:600;margin-bottom:8px;">Hallo {name},</div><div style="font-size:13px;color:#555;line-height:1.6;">willkommen in deinem neuen Kurs! Klicke auf den Button um zu starten.</div><div style="text-align:center;margin:16px 0;"><span style="background:'+pc+';color:#fff;padding:10px 24px;border-radius:6px;font-size:13px;display:inline-block;">Zum Kurs</span></div><div style="font-size:13px;color:#555;">Viele Gruesse,<br>'+H.esc(sender)+'</div></div><div style="padding:12px;background:#f1f5f9;color:#64748b;font-size:11px;text-align:center;">'+H.esc(name)+' &middot; Diese E-Mail wurde automatisch versendet.</div>';}
['br-sender','br-reply'].forEach(id=>$('#'+id)?.addEventListener('input',updateEmailPreview));

// ── Save (collect ALL fields incl. push banner) ──
function collectBrPayload(){
  const sd={};['instagram','youtube','tiktok','facebook','linkedin','twitter','website'].forEach(s=>{const v=$('#br-social-'+s)?.value.trim();if(v)sd[s]=v;});
  return{
    name:$('#br-name')?.value.trim(),
    welcome_message:$('#br-welcome')?.value.trim(),
    onboarding_text:$('#br-onboarding')?.value.trim(),
    logo_url:$('#br-logo')?.value.trim(),
    favicon_url:$('#br-favicon')?.value.trim(),
    login_bg_url:$('#br-loginbg')?.value.trim(),
    primary_color:$('#br-primary')?.value,
    secondary_color:$('#br-secondary')?.value,
    accent_color:$('#br-accent')?.value,
    font_family:$('#br-font')?.value,
    footer_links:getBrFooterLinks(),
    social_links:sd,
    sender_name:$('#br-sender')?.value.trim(),
    reply_to_email:$('#br-reply')?.value.trim(),
    powered_by_visible:$('#br-powered')?.checked,
    dark_mode:$('#br-darkmode')?.checked,
    custom_css:$('#br-css')?.value.trim(),
    push_banner_enabled:$('#pb-enabled')?.checked,
    push_banner_title:$('#pb-title')?.value.trim(),
    push_banner_text:$('#pb-text')?.value.trim(),
    push_banner_btn_text:$('#pb-btn-text')?.value.trim(),
    push_banner_btn_emoji:$('#pb-btn-emoji')?.value,
    push_banner_bg_color:$('#pb-bg-color')?.value,
    push_banner_text_color:$('#pb-text-color')?.value,
    push_banner_btn_color:$('#pb-btn-color')?.value,
    push_banner_btn_text_color:$('#pb-btn-text-color')?.value,
    push_banner_image_url:$('#pb-image-url')?.value.trim(),
    push_banner_icon:$('#pb-icon')?.value,
  };
}
el.querySelectorAll('.section-save').forEach(btn=>{btn.addEventListener('click',async()=>{btn.disabled=true;btn.textContent='Speichern...';const res=await API.patch('/admin/branding',collectBrPayload());btn.disabled=false;btn.textContent='Speichern';if(res)Toast.success('Gespeichert!');});});
}

function brDomainRow(d){const badge=d.verified&&d.ssl_status==='active'?'<span class="badge badge-success">Aktiv</span>':d.verified?'<span class="badge badge-warning">SSL pending</span>':'<span class="badge badge-neutral">Nicht verifiziert</span>';return'<div class="flex justify-between items-center mb-2" style="padding:10px;background:var(--bg-secondary);border-radius:8px;"><div style="min-width:0;flex:1;"><div class="font-semibold text-sm">'+H.esc(d.domain)+'</div><div class="flex gap-2 mt-1">'+badge+'<span class="badge badge-neutral">'+d.slot+'</span></div></div><div class="flex gap-2">'+(!d.verified?'<button class="btn btn-secondary btn-sm br-domain-verify" data-id="'+d.id+'">DNS pruefen</button>':'')+'<button class="btn btn-ghost btn-sm br-domain-del" data-id="'+d.id+'" style="color:#ef4444;">&times;</button></div></div>';}
function brFooterRow(l,i){return'<div class="flex gap-2 mb-2 items-center"><input class="form-input br-link-label" value="'+H.esc(l.label||'')+'" placeholder="Label" data-idx="'+i+'" style="flex:1;font-size:13px;"><input class="form-input br-link-url" value="'+H.esc(l.url||'')+'" placeholder="URL" data-idx="'+i+'" style="flex:2;font-size:13px;"><button class="btn btn-ghost btn-sm br-link-del" data-idx="'+i+'" style="color:#ef4444;">&times;</button></div>';}
function getBrFooterLinks(){const labels=document.querySelectorAll('.br-link-label'),urls=document.querySelectorAll('.br-link-url'),r=[];labels.forEach((el,i)=>{const l=el.value.trim(),u=urls[i]?.value.trim();if(l&&u)r.push({label:l,url:u});});return r;}
