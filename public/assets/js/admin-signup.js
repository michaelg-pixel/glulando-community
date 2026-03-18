/**
 * glulando — Admin Signup Page v1.0
 * Registrierungsseite fuer neue Coaches/Admins auf glulando.de/signup
 * Live Subdomain-Check, Community-Name, Nische
 * 20260318-v001
 */
(function(){

let subdomainTimer = null;
let subdomainOk = false;

async function PageAdminSignup(_, el){
  el.innerHTML = `
  <div class="auth-page" style="min-height:100vh;min-height:100dvh;">
    <div class="auth-card" style="max-width:520px;width:100%;">
      <div class="logo"><span>glu</span>lando</div>
      <h1 style="font-size:22px;margin-bottom:4px;">Deine Community starten</h1>
      <p style="color:var(--text-muted,#6B7280);margin-bottom:24px;font-size:14px;">Erstelle in 60 Sekunden deine eigene KI-Community — kostenlos.</p>

      <form id="admin-signup-form" autocomplete="off">
        <div class="form-row" style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
          <div class="form-group">
            <label class="form-label">Vorname</label>
            <input class="form-input" name="first_name" required placeholder="Max" autocomplete="given-name">
          </div>
          <div class="form-group">
            <label class="form-label">Nachname</label>
            <input class="form-input" name="last_name" required placeholder="Mustermann" autocomplete="family-name">
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">E-Mail</label>
          <input class="form-input" type="email" name="email" required placeholder="max@example.de" autocomplete="email">
        </div>

        <div class="form-group">
          <label class="form-label">Passwort</label>
          <div style="position:relative;">
            <input class="form-input" type="password" name="password" id="signup-pw" required minlength="8" placeholder="Mind. 8 Zeichen" style="padding-right:44px;" autocomplete="new-password">
            <button type="button" id="toggle-signup-pw" title="Passwort anzeigen" style="position:absolute;right:8px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--text-muted);padding:4px;display:flex;align-items:center;">${icon('eye')}</button>
          </div>
        </div>

        <hr style="border:none;border-top:1px solid var(--border,#E5E7EB);margin:20px 0;">

        <div class="form-group">
          <label class="form-label">Community-Name</label>
          <input class="form-input" name="community_name" id="signup-community" required placeholder="z.B. FitLife Academy">
        </div>

        <div class="form-group">
          <label class="form-label">Subdomain</label>
          <div style="position:relative;">
            <input class="form-input" name="subdomain" id="signup-subdomain" required placeholder="meine-community" style="padding-right:160px;" pattern="[a-z0-9][a-z0-9-]*[a-z0-9]" minlength="3" maxlength="30">
            <span style="position:absolute;right:12px;top:50%;transform:translateY(-50%);color:var(--text-muted,#6B7280);font-size:13px;pointer-events:none;">.glulando.de</span>
          </div>
          <div id="subdomain-status" style="font-size:12px;margin-top:4px;min-height:18px;"></div>
        </div>

        <div class="form-group">
          <label class="form-label">Nische</label>
          <select class="form-input" name="niche" id="signup-nische" style="appearance:auto;">
            <option value="">Waehle deine Nische...</option>
            <option value="fitness">Fitness & Gesundheit</option>
            <option value="coaching">Life & Business Coaching</option>
            <option value="online-marketing">Online Marketing</option>
            <option value="ecommerce">E-Commerce</option>
            <option value="social-media">Social Media</option>
            <option value="mindset">Mindset & Persoenlichkeit</option>
            <option value="finanzen">Finanzen & Investieren</option>
            <option value="education">Bildung & Kurse</option>
            <option value="kreativ">Kreativ & Design</option>
            <option value="other">Sonstiges</option>
          </select>
        </div>

        <label style="display:flex;align-items:flex-start;gap:8px;margin:16px 0;cursor:pointer;font-size:13px;color:var(--text-secondary,#4B5563);">
          <input type="checkbox" name="tos_accepted" required style="width:18px;height:18px;margin-top:1px;accent-color:#1E40AF;flex-shrink:0;">
          <span>Ich akzeptiere die <a href="/api/v1/legal/agb" target="_blank" style="color:var(--primary,#1E40AF);">AGB</a> und <a href="/api/v1/legal/datenschutz" target="_blank" style="color:var(--primary,#1E40AF);">Datenschutzerklaerung</a>.</span>
        </label>

        <button class="btn btn-primary btn-block btn-lg" type="submit" id="signup-submit">
          Community erstellen — kostenlos
        </button>
      </form>

      <p style="text-align:center;margin-top:16px;font-size:14px;">
        <a href="/login" data-link>Bereits ein Konto? Anmelden</a>
      </p>
    </div>
  </div>`;

  setupPasswordToggle('signup-pw', 'toggle-signup-pw');

  // Auto-generate subdomain from community name
  var communityInput = document.getElementById('signup-community');
  var subdomainInput = document.getElementById('signup-subdomain');

  communityInput.addEventListener('input', function(){
    var val = communityInput.value.trim().toLowerCase()
      .replace(/[äÄ]/g,'ae').replace(/[öÖ]/g,'oe').replace(/[üÜ]/g,'ue').replace(/[ß]/g,'ss')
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

  // Form submit
  document.getElementById('admin-signup-form').addEventListener('submit', async function(e){
    e.preventDefault();
    if(!subdomainOk){
      Toast.error('Bitte waehle eine verfuegbare Subdomain');
      return;
    }
    var fd = new FormData(e.target);
    var data = Object.fromEntries(fd);
    data.tos_accepted = !!data.tos_accepted;
    data.plan = 'starter';

    var btn = document.getElementById('signup-submit');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-sm"></span> Wird erstellt...';

    try {
      var res = await fetch(API.base + '/auth/signup-admin', {
        method:'POST',
        headers:{'Content-Type':'application/json'},
        body: JSON.stringify(data)
      });
      var result = await res.json();

      if(!res.ok){
        Toast.error(result.message || 'Registrierung fehlgeschlagen');
        btn.disabled = false;
        btn.textContent = 'Community erstellen — kostenlos';
        return;
      }

      // Login-State setzen
      State.token = result.data.access_token;
      State.user = result.data.user;
      localStorage.setItem('gl_token', State.token);
      if(result.data.refresh_token) localStorage.setItem('gl_refresh', result.data.refresh_token);

      Toast.success('Community erstellt! Willkommen 🎉');

      // Redirect zur neuen Subdomain
      var subdomain = result.data.subdomain || data.subdomain;
      setTimeout(function(){
        window.location.href = 'https://' + subdomain + '.glulando.de/admin';
      }, 1500);

    } catch(err){
      Toast.error('Netzwerkfehler — bitte erneut versuchen');
      btn.disabled = false;
      btn.textContent = 'Community erstellen — kostenlos';
    }
  });
}

function checkSubdomain(val){
  var el = document.getElementById('subdomain-status');
  subdomainOk = false;

  if(!val || val.length < 3){
    el.innerHTML = '<span style="color:var(--text-muted,#6B7280);">Mind. 3 Zeichen</span>';
    return;
  }
  if(!/^[a-z0-9][a-z0-9-]*[a-z0-9]$/.test(val)){
    el.innerHTML = '<span style="color:#EF4444;">Nur Kleinbuchstaben, Zahlen, Bindestriche</span>';
    return;
  }

  el.innerHTML = '<span style="color:var(--text-muted);">Pruefe...</span>';

  clearTimeout(subdomainTimer);
  subdomainTimer = setTimeout(async function(){
    try {
      var res = await fetch(API.base + '/auth/check-subdomain?subdomain=' + encodeURIComponent(val));
      var data = await res.json();
      if(data.data && data.data.available){
        subdomainOk = true;
        el.innerHTML = '<span style="color:#10B981;">✓ ' + val + '.glulando.de ist verfuegbar</span>';
      } else {
        el.innerHTML = '<span style="color:#EF4444;">✕ ' + (data.data?.reason || 'Nicht verfuegbar') + '</span>';
      }
    } catch(e){
      el.innerHTML = '<span style="color:#EF4444;">Fehler bei der Pruefung</span>';
    }
  }, 400);
}

// Route registrieren
Router.add('/signup', PageAdminSignup, { auth: false });

})();
