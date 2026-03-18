/**
 * glulando — Login Branding Patch v1.0
 * Laedt das Admin-Branding (Logo, HG-Bild, Name, Farbe) auf der Login-Seite
 * Funktioniert auf Subdomains via /api/v1/webapp/login-branding (kein Auth noetig)
 * 20260318-v001
 */
(function(){

// Cache um Mehrfach-Fetch zu vermeiden
let _loginBranding = null;
let _loginBrandingLoaded = false;

async function fetchLoginBranding(){
  if(_loginBrandingLoaded) return _loginBranding;
  try {
    const res = await fetch('/api/v1/webapp/login-branding');
    const data = await res.json();
    _loginBrandingLoaded = true;
    if(data?.data?.has_branding) _loginBranding = data.data;
    return _loginBranding;
  } catch(e){
    _loginBrandingLoaded = true;
    return null;
  }
}

// Patch: Nach dem originalen PageLogin rendern, Branding anwenden
const _origPageLogin = typeof PageLogin === 'function' ? PageLogin : null;
const _origPageRegister = typeof PageRegister === 'function' ? PageRegister : null;

async function applyLoginBranding(el){
  const b = await fetchLoginBranding();
  if(!b) return;

  // Favicon
  if(b.favicon_url){
    let fav = document.querySelector('link[rel="icon"]');
    if(!fav){ fav = document.createElement('link'); fav.rel='icon'; document.head.appendChild(fav); }
    fav.href = b.favicon_url;
  }

  // Page title
  if(b.name) document.title = b.name + ' — Login';

  const authPage = el.querySelector('.auth-page');
  if(!authPage) return;

  // Hintergrundbild
  if(b.login_bg_url){
    authPage.style.backgroundImage = 'url(' + b.login_bg_url + ')';
    authPage.style.backgroundSize = 'cover';
    authPage.style.backgroundPosition = 'center';
    authPage.style.backgroundRepeat = 'no-repeat';
    // Overlay fuer Lesbarkeit
    if(!authPage.querySelector('.login-bg-overlay')){
      const overlay = document.createElement('div');
      overlay.className = 'login-bg-overlay';
      overlay.style.cssText = 'position:absolute;inset:0;background:rgba(0,0,0,.4);z-index:0;';
      authPage.style.position = 'relative';
      authPage.insertBefore(overlay, authPage.firstChild);
      // Auth-Card ueber Overlay
      const card = authPage.querySelector('.auth-card');
      if(card) card.style.position = 'relative'; card.style.zIndex = '1';
    }
  }

  // Logo + Community-Name in Auth-Card
  const card = authPage.querySelector('.auth-card');
  if(!card) return;
  const logoEl = card.querySelector('.logo');
  if(logoEl){
    if(b.logo_url){
      logoEl.innerHTML = '<img src="' + escAttr(b.logo_url) + '" alt="' + escAttr(b.name||'') + '" style="max-height:48px;border-radius:6px;display:block;margin:0 auto;">';
    } else if(b.name){
      logoEl.textContent = b.name;
    }
  }

  // Primaerfarbe auf Button
  if(b.primary_color){
    const btn = card.querySelector('.btn-primary');
    if(btn){
      btn.style.background = b.primary_color;
      btn.style.borderColor = b.primary_color;
    }
  }
}

function escAttr(s){return (s||'').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;');}

// Ueberschreibe PageLogin
if(_origPageLogin){
  window.PageLogin = async function(params, el){
    await _origPageLogin(params, el);
    await applyLoginBranding(el);
  };
  // Route re-registrieren (spaetere Router.add gewinnt)
  if(typeof Router !== 'undefined'){
    Router.add('/login', window.PageLogin, {auth: false});
  }
}

// Auch Register-Seite mit Branding versehen
if(_origPageRegister){
  window.PageRegister = async function(params, el){
    await _origPageRegister(params, el);
    const b = await fetchLoginBranding();
    if(!b) return;
    if(b.name) document.title = b.name + ' — Registrierung';
    const authPage = el.querySelector('.auth-page');
    if(!authPage) return;
    if(b.login_bg_url){
      authPage.style.backgroundImage = 'url(' + b.login_bg_url + ')';
      authPage.style.backgroundSize = 'cover';
      authPage.style.backgroundPosition = 'center';
      authPage.style.position = 'relative';
      if(!authPage.querySelector('.login-bg-overlay')){
        const ov = document.createElement('div');
        ov.className = 'login-bg-overlay';
        ov.style.cssText = 'position:absolute;inset:0;background:rgba(0,0,0,.4);z-index:0;';
        authPage.insertBefore(ov, authPage.firstChild);
        const card = authPage.querySelector('.auth-card');
        if(card){ card.style.position='relative'; card.style.zIndex='1'; }
      }
    }
    const card = authPage.querySelector('.auth-card');
    if(card){
      const logoEl = card.querySelector('.logo');
      if(logoEl && b.logo_url){
        logoEl.innerHTML = '<img src="'+escAttr(b.logo_url)+'" alt="'+escAttr(b.name||'')+'" style="max-height:48px;border-radius:6px;display:block;margin:0 auto;">';
      } else if(logoEl && b.name){
        logoEl.textContent = b.name;
      }
      if(b.primary_color){
        const btn = card.querySelector('.btn-primary');
        if(btn){ btn.style.background=b.primary_color; btn.style.borderColor=b.primary_color; }
      }
    }
  };
  if(typeof Router !== 'undefined'){
    Router.add('/register', window.PageRegister, {auth: false});
  }
}

})();
