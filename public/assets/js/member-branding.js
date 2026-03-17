/**
 * glulando — Member Branding Patch v1.2
 * FIX v1.2: Nur State.token pruefen (aus localStorage sofort verfuegbar).
 *   State.user ist noch null wenn dieses Script laedt (Auth.init async).
 * Laedt Branding-Daten vom Backend und wendet sie auf den Member-Bereich an.
 * 20260317-v003
 */
(function(){

let _brandingData = null;
let _brandingStyleEl = null;

async function loadAndApplyBranding(){
  if(!State.token) return;

  try {
    const res = await API.get('/webapp/branding');
    if(!res) return;
    _brandingData = res;
    applyBranding(res);
  } catch(e){
    console.warn('[Branding] Fehler beim Laden:', e);
  }
}

function applyBranding(b){
  if(!b) return;
  // Superadmin sieht Standard-Branding
  if(State.user?.role === 'superadmin') return;

  const root = document.documentElement;

  // 1. Farben
  if(b.primary_color){
    root.style.setProperty('--primary', b.primary_color);
    root.style.setProperty('--primary-hover', darken(b.primary_color, 15));
    root.style.setProperty('--sidebar-bg', b.primary_color);
  }
  if(b.secondary_color) root.style.setProperty('--text-muted', b.secondary_color);
  if(b.accent_color) root.style.setProperty('--accent', b.accent_color);

  // 2. Schriftart
  if(b.font_family && b.font_family !== 'Inter'){
    if(!document.getElementById('gl-branding-font')){
      const link = document.createElement('link');
      link.id = 'gl-branding-font';
      link.rel = 'stylesheet';
      link.href = 'https://fonts.googleapis.com/css2?family=' + encodeURIComponent(b.font_family) + ':wght@400;500;600;700&display=swap';
      document.head.appendChild(link);
    }
    root.style.setProperty('--font-family', "'" + b.font_family + "', sans-serif");
  }

  // 3. Dark Mode vom Admin
  if(b.dark_mode){
    document.body.classList.add('dark');
    root.classList.add('dark');
  }

  // 4. Logo in Sidebar
  const sidebarLogo = document.querySelector('.sidebar-logo');
  if(sidebarLogo){
    if(b.logo_url){
      sidebarLogo.innerHTML = '<img src="' + escAttr(b.logo_url) + '" alt="' + escAttr(b.name||'') + '" style="max-height:36px;border-radius:4px;">';
    } else if(b.name){
      sidebarLogo.textContent = b.name;
    }
  }

  // 5. Favicon
  if(b.favicon_url){
    let fav = document.querySelector('link[rel="icon"]');
    if(!fav){ fav = document.createElement('link'); fav.rel = 'icon'; document.head.appendChild(fav); }
    fav.href = b.favicon_url;
  }

  // 6. Custom CSS
  if(b.custom_css){
    if(!_brandingStyleEl){
      _brandingStyleEl = document.createElement('style');
      _brandingStyleEl.id = 'gl-branding-css';
      document.head.appendChild(_brandingStyleEl);
    }
    _brandingStyleEl.textContent = b.custom_css;
  }

  // 7. Page Title
  if(b.name) document.title = b.name;

  // 8. Powered-by
  if(b.powered_by_visible === false){
    root.style.setProperty('--powered-by-display', 'none');
  }

  // 9. Footer Links (Impressum, Datenschutz etc.)
  applyFooterLinks(b);

  // 10. Social Links
  applySocialLinks(b);
}

function applyFooterLinks(b){
  if(!b.footer_links || !b.footer_links.length) return;
  let footer = document.getElementById('gl-branding-footer');
  if(!footer){
    footer = document.createElement('div');
    footer.id = 'gl-branding-footer';
    footer.style.cssText = 'padding:12px 16px;text-align:center;font-size:12px;border-top:1px solid var(--border,#E5E7EB);margin-top:auto;';
    const sidebarNav = document.querySelector('.sidebar-nav');
    if(sidebarNav) sidebarNav.parentNode.insertBefore(footer, document.querySelector('.sidebar-footer'));
  }
  footer.innerHTML = b.footer_links.map(function(l){
    return '<a href="' + escAttr(l.url||'#') + '" target="_blank" rel="noopener" style="color:rgba(255,255,255,0.6);margin:0 8px;text-decoration:none;font-size:11px;">' + escAttr(l.label||l.title||'') + '</a>';
  }).join('');
}

function applySocialLinks(b){
  if(!b.social_links) return;
  var links = b.social_links;
  var items = [];
  if(links.instagram) items.push({url:links.instagram, label:'Instagram'});
  if(links.youtube) items.push({url:links.youtube, label:'YouTube'});
  if(links.facebook) items.push({url:links.facebook, label:'Facebook'});
  if(links.tiktok) items.push({url:links.tiktok, label:'TikTok'});
  if(links.twitter) items.push({url:links.twitter, label:'Twitter'});
  if(links.linkedin) items.push({url:links.linkedin, label:'LinkedIn'});
  if(links.website) items.push({url:links.website, label:'Website'});
  if(!items.length) return;

  let el = document.getElementById('gl-branding-social');
  if(!el){
    el = document.createElement('div');
    el.id = 'gl-branding-social';
    el.style.cssText = 'padding:8px 16px;text-align:center;';
    var sf = document.querySelector('.sidebar-footer');
    if(sf) sf.parentNode.insertBefore(el, sf);
  }
  el.innerHTML = items.map(function(i){
    return '<a href="' + escAttr(i.url) + '" target="_blank" rel="noopener" style="color:rgba(255,255,255,0.5);margin:0 6px;text-decoration:none;font-size:11px;">' + escAttr(i.label) + '</a>';
  }).join('');
}

function darken(hex, pct){
  var r = parseInt(hex.slice(1,3),16);
  var g = parseInt(hex.slice(3,5),16);
  var b = parseInt(hex.slice(5,7),16);
  r = Math.max(0, Math.round(r * (1 - pct/100)));
  g = Math.max(0, Math.round(g * (1 - pct/100)));
  b = Math.max(0, Math.round(b * (1 - pct/100)));
  return '#' + [r,g,b].map(function(x){ return x.toString(16).padStart(2,'0'); }).join('');
}

function escAttr(s){ return (s||'').replace(/"/g, '&quot;').replace(/</g, '&lt;'); }

// Patch Router.resolve — nach jedem Render Branding erneut anwenden
var origResolve = Router.resolve.bind(Router);
Router.resolve = async function(){
  await origResolve();
  if(_brandingData && State.token) applyBranding(_brandingData);
};

// Sofort laden wenn Token vorhanden (aus localStorage, vor Auth.init)
if(State.token){
  loadAndApplyBranding();
}

})();
