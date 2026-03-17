/**
 * glulando — Member Branding Patch v1.0
 * Laedt Branding-Daten vom Backend und wendet sie auf den Member-Bereich an:
 * - CSS Custom Properties (Farben, Font)
 * - Logo in Sidebar
 * - Favicon
 * - Custom CSS
 * - Community-Name in Sidebar
 * - Powered-by Footer
 * 20260317-v001
 */
(function(){

let _brandingData = null;
let _brandingStyleEl = null;

async function loadAndApplyBranding(){
  if(!State.token) return;
  // Admins sehen Standard-Branding (sie konfigurieren es ja selbst)
  if(State.user?.role === 'superadmin') return;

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
  const root = document.documentElement;

  // ── 1. Farben als CSS Custom Properties ──
  if(b.primary_color) root.style.setProperty('--primary', b.primary_color);
  if(b.secondary_color) root.style.setProperty('--text-muted', b.secondary_color);
  if(b.accent_color) root.style.setProperty('--accent', b.accent_color);

  // Hover-Variante (10% dunkler)
  if(b.primary_color){
    root.style.setProperty('--primary-hover', darken(b.primary_color, 15));
    // Sidebar background auf Primary-Farbe
    root.style.setProperty('--sidebar-bg', b.primary_color);
  }

  // ── 2. Schriftart ──
  if(b.font_family && b.font_family !== 'Inter'){
    // Google Font laden falls nicht Inter
    const fontLink = document.getElementById('gl-branding-font');
    if(!fontLink){
      const link = document.createElement('link');
      link.id = 'gl-branding-font';
      link.rel = 'stylesheet';
      link.href = 'https://fonts.googleapis.com/css2?family=' + encodeURIComponent(b.font_family) + ':wght@400;500;600;700&display=swap';
      document.head.appendChild(link);
    }
    root.style.setProperty('--font-family', "'" + b.font_family + "', sans-serif");
  }

  // ── 3. Dark Mode vom Admin ──
  if(b.dark_mode){
    document.body.classList.add('dark');
    root.classList.add('dark');
  }

  // ── 4. Logo in Sidebar ──
  if(b.logo_url){
    const sidebarLogo = document.querySelector('.sidebar-logo');
    if(sidebarLogo){
      sidebarLogo.innerHTML = '<img src="' + escAttr(b.logo_url) + '" alt="' + escAttr(b.name||'') + '" style="max-height:32px;border-radius:4px;">';
    }
  } else if(b.name){
    const sidebarLogo = document.querySelector('.sidebar-logo');
    if(sidebarLogo) sidebarLogo.textContent = b.name;
  }

  // ── 5. Favicon ──
  if(b.favicon_url){
    let fav = document.querySelector('link[rel="icon"]');
    if(!fav){ fav = document.createElement('link'); fav.rel = 'icon'; document.head.appendChild(fav); }
    fav.href = b.favicon_url;
  }

  // ── 6. Custom CSS ──
  if(b.custom_css){
    if(!_brandingStyleEl){
      _brandingStyleEl = document.createElement('style');
      _brandingStyleEl.id = 'gl-branding-css';
      document.head.appendChild(_brandingStyleEl);
    }
    _brandingStyleEl.textContent = b.custom_css;
  }

  // ── 7. Page Title ──
  if(b.name) document.title = b.name;

  // ── 8. Powered-by im Footer (verstecken wenn deaktiviert) ──
  if(b.powered_by_visible === false){
    root.style.setProperty('--powered-by-display', 'none');
  }
}

/** Farbe um % abdunkeln */
function darken(hex, pct){
  let r = parseInt(hex.slice(1,3),16);
  let g = parseInt(hex.slice(3,5),16);
  let b = parseInt(hex.slice(5,7),16);
  r = Math.max(0, Math.round(r * (1 - pct/100)));
  g = Math.max(0, Math.round(g * (1 - pct/100)));
  b = Math.max(0, Math.round(b * (1 - pct/100)));
  return '#' + [r,g,b].map(x => x.toString(16).padStart(2,'0')).join('');
}

function escAttr(s){ return (s||'').replace(/"/g, '&quot;').replace(/</g, '&lt;'); }

// ── Hook: Nach jedem Page-Render Branding erneut anwenden ──
// (weil Layout.shell() die Sidebar neu rendert)
const origResolve = Router.resolve.bind(Router);
Router.resolve = async function(){
  await origResolve();
  if(_brandingData && State.token) applyBranding(_brandingData);
};

// ── Boot: Branding laden nach Auth ──
const origAuthInit = Auth.init.bind(Auth);
Auth.init = async function(){
  const result = await origAuthInit();
  if(result) await loadAndApplyBranding();
  return result;
};

})();
