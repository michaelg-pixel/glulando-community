/**
 * glulando — Admin Signup Page v1.4
 * v1.4: Passwort wiederholen Feld
 * 20260318-v005
 */
(function(){

let subdomainTimer = null;
let subdomainOk = false;

async function PageAdminSignup(_, el){
  el.innerHTML = '<div class="auth-page" style="min-height:100vh;min-height:100dvh;">'
    + '<div class="auth-card" style="max-width:520px;width:100%;">'
    + '<div class="logo"><span>glu</span>lando</div>'
    + '<h1 style="font-size:22px;margin-bottom:4px;">Dein KI-Business &mdash; in 60 Sekunden live.</h1>'
    + '<p style="color:var(--text-muted,#6B7280);margin-bottom:24px;font-size:14px;">Kurse, Community, Webinare, Landing Pages, CRM &amp; KI-Coaching &mdash; alles in einer Plattform. Kostenlos starten.</p>'
    + '<form id="admin-signup-form" autocomplete="off">'
    + '<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">'
    + '<div class="form-group"><label class="form-label">Vorname</label><input class="form-input" name="first_name" required placeholder="Max" autocomplete="given-name"></div>'
    + '<div class="form-group"><label class="form-label">Nachname</label><input class="form-input" name="last_name" required placeholder="Mustermann" autocomplete="family-name"></div>'
    + '</div>'
    + '<div class="form-group"><label class="form-label">E-Mail</label><input class="form-input" type="email" name="email" required placeholder="max@example.de" autocomplete="email"></div>'
    + '<div class="form-group"><label class="form-label">Passwort</label><div style="position:relative;"><input class="form-input" type="password" name="password" id="signup-pw" required minlength="8" placeholder="Mind. 8 Zeichen" style="padding-right:44px;" autocomplete="new-password"><button type="button" id="toggle-signup-pw" title="Passwort anzeigen" style="position:absolute;right:8px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--text-muted);padding:4px;display:flex;align-items:center;">' + icon('eye') + '</button></div></div>'
    + '<div class="form-group"><label class="form-label">Passwort wiederholen</label><div style="position:relative;"><input class="form-input" type="password" id="signup-pw2" required minlength="8" placeholder="Passwort best&auml;tigen" style="padding-right:44px;" autocomplete="new-password"><button type="button" id="toggle-signup-pw2" title="Passwort anzeigen" style="position:absolute;right:8px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--text-muted);padding:4px;display:flex;align-items:center;">' + icon('eye') + '</button></div></div>'
    + '<hr style="border:none;border-top:1px solid var(--border,#E5E7EB);margin:20px 0;">'
    + '<div class="form-group"><label class="form-label">Community-Name</label><input class="form-input" name="community_name" id="signup-community" required placeholder="z.B. FitLife Academy"></div>'
    + '<div class="form-group"><label class="form-label">Subdomain</label><div style="position:relative;"><input class="form-input" name="subdomain" id="signup-subdomain" required placeholder="meine-community" style="padding-right:160px;" minlength="3" maxlength="30"><span style="position:absolute;right:12px;top:50%;transform:translateY(-50%);color:var(--text-muted,#6B7280);font-size:13px;pointer-events:none;">.glulando.de</span></div><div id="subdomain-status" style="font-size:12px;margin-top:4px;min-height:18px;"></div></div>'
    + '<div class="form-group"><label class="form-label">Nische</label><select class="form-input" name="niche" style="appearance:auto;"><option value="">W&auml;hle deine Nische...</option><option value="fitness">Fitness &amp; Gesundheit</option><option value="coaching">Life &amp; Business Coaching</option><option value="online-marketing">Online Marketing</option><option value="ecommerce">E-Commerce</option><option value="social-media">Social Media</option><option value="mindset">Mindset &amp; Pers&ouml;nlichkeit</option><option value="finanzen">Finanzen &amp; Investieren</option><option value="education">Bildung &amp; Kurse</option><option value="kreativ">Kreativ &amp; Design</option><option value="other">Sonstiges</option></select></div>'
    + '<div style="display:flex;flex-direction:column;gap:10px;margin:16px 0;">'
    + '<label style="display:flex;align-items:flex-start;gap:8px;cursor:pointer;font-size:13px;color:var(--text-secondary,#4B5563);"><input type="checkbox" name="tos_accepted" required style="width:18px;height:18px;margin-top:1px;accent-color:#1E40AF;flex-shrink:0;"><span>Ich akzeptiere die <a href="/api/v1/legal/agb" target="_blank" style="color:var(--primary,#1E40AF);">AGB</a> und <a href="/api/v1/legal/datenschutz" target="_blank" style="color:var(--primary,#1E40AF);">Datenschutzerkl&auml;rung</a>. *</span></label>'
    + '<label style="display:flex;align-items:flex-start;gap:8px;cursor:pointer;font-size:13px;color:var(--text-secondary,#4B5563);"><input type="checkbox" name="av_accepted" required style="width:18px;height:18px;margin-top:1px;accent-color:#1E40AF;flex-shrink:0;"><span>Ich stimme dem <a href="/api/v1/legal/av-vertrag" target="_blank" style="color:var(--primary,#1E40AF);">Auftragsverarbeitungsvertrag (AV-Vertrag)</a> zu. *</span></label>'
    + '<label style="display:flex;align-items:flex-start;gap:8px;cursor:pointer;font-size:13px;color:var(--text-secondary,#4B5563);"><input type="checkbox" name="newsletter" style="width:18px;height:18px;margin-top:1px;accent-color:#1E40AF;flex-shrink:0;"><span>Ich m&ouml;chte Produkt-Updates, Tipps &amp; Angebote per E-Mail erhalten. <span style="color:var(--text-muted,#9CA3AF);">(optional)</span></span></label>'
    + '</div>'
    + '<button class="btn btn-primary btn-block btn-lg" type="submit" id="signup-submit">Jetzt kostenlos starten</button>'
    + '</form>'
    + '<p style="text-align:center;margin-top:16px;font-size:14px;"><a href="/login" data-link>Bereits ein Konto? Anmelden</a></p>'
    + '</div></div>';

  setupPasswordToggle('signup-pw', 'toggle-signup-pw');
  setupPasswordToggle('signup-pw2', 'toggle-signup-pw2');

  var communityInput = document.getElementById('signup-community');
  var subdomainInput = document.getElementById('signup-subdomain');

  communityInput.addEventListener('input', function(){
    var val = communityInput.value.trim().toLowerCase()
      .replace(/[\u00e4\u00c4]/g,'ae').replace(/[\u00f6\u00d6]/g,'oe').replace(/[\u00fc\u00dc]/g,'ue').replace(/[\u00df]/g,'ss')
      .replace(/[^a-z0-9]+/g,'-').replace(/^-|-$/g,'');
    if(val.length > 30) val = val.substring(0,30).replace(/-$/,'');
    subdomainInput.value = val;
    checkSubdomain(val);
  });

  subdomainInput.addEventListener('input', function(){
    var val = subdomainInput.value.toLowerCase().replace(/[^a-z0-9-]/g,'');
    subdomainInput.value = val;
    checkSubdomain(val);
  });

  document.getElementById('admin-signup-form').addEventListener('submit', async function(e){
    e.preventDefault();
    var pw = document.getElementById('signup-pw').value;
    var pw2 = document.getElementById('signup-pw2').value;
    if(pw !== pw2){ Toast.error('Passw\u00f6rter stimmen nicht \u00fcberein'); return; }
    if(pw.length < 8){ Toast.error('Passwort muss mindestens 8 Zeichen lang sein'); return; }
    if(!subdomainOk){ Toast.error('Bitte w\u00e4hle eine verf\u00fcgbare Subdomain'); return; }
    var fd = new FormData(e.target);
    var data = Object.fromEntries(fd);
    data.tos_accepted = !!data.tos_accepted;
    data.av_accepted = !!data.av_accepted;
    data.newsletter = !!data.newsletter;
    data.plan = 'starter';

    var btn = document.getElementById('signup-submit');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-sm"></span> Wird erstellt...';

    try {
      var res = await fetch(API.base + '/auth/signup-admin', {
        method:'POST', headers:{'Content-Type':'application/json'},
        body: JSON.stringify(data)
      });
      var result = await res.json();
      if(!res.ok){
        Toast.error(result.message || 'Registrierung fehlgeschlagen');
        btn.disabled = false; btn.textContent = 'Jetzt kostenlos starten'; return;
      }
      State.token = result.data.access_token;
      State.user = result.data.user;
      localStorage.setItem('gl_token', State.token);
      if(result.data.refresh_token) localStorage.setItem('gl_refresh', result.data.refresh_token);
      Toast.success('Community erstellt! Willkommen!');
      var sub = result.data.subdomain || data.subdomain;
      setTimeout(function(){ window.location.href = 'https://' + sub + '.glulando.de/admin'; }, 1500);
    } catch(err){
      Toast.error('Netzwerkfehler');
      btn.disabled = false; btn.textContent = 'Jetzt kostenlos starten';
    }
  });
}

function checkSubdomain(val){
  var el = document.getElementById('subdomain-status');
  subdomainOk = false;
  if(!val || val.length < 3){ el.innerHTML = '<span style="color:var(--text-muted,#6B7280);">Mind. 3 Zeichen</span>'; return; }
  if(!/^[a-z0-9][a-z0-9-]*[a-z0-9]$/.test(val)){ el.innerHTML = '<span style="color:#EF4444;">Nur Kleinbuchstaben, Zahlen, Bindestriche</span>'; return; }
  el.innerHTML = '<span style="color:var(--text-muted);">Pr&uuml;fe...</span>';
  clearTimeout(subdomainTimer);
  subdomainTimer = setTimeout(async function(){
    try {
      var res = await fetch(API.base + '/auth/check-subdomain?subdomain=' + encodeURIComponent(val));
      var data = await res.json();
      if(data.data && data.data.available){
        subdomainOk = true;
        el.innerHTML = '<span style="color:#10B981;">&#10003; ' + val + '.glulando.de ist verf&uuml;gbar</span>';
      } else {
        el.innerHTML = '<span style="color:#EF4444;">&#10007; ' + (data.data && data.data.reason ? data.data.reason : 'Nicht verf&uuml;gbar') + '</span>';
      }
    } catch(e){ el.innerHTML = '<span style="color:#EF4444;">Fehler bei der Pr&uuml;fung</span>'; }
  }, 400);
}

Router.add('/signup', PageAdminSignup, { auth: false });

if(location.pathname === '/signup' && !State.token){
  Router.resolve();
}

})();
