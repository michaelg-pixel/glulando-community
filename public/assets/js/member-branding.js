/**
 * glulando -- Member Branding Patch v2.5
 * v2.5: Footer-Links auch in WA-Shell (.wa-list) injizieren (Dashboard-Layout)
 * v2.4: Footer-Fallback auf /legal/impressum + /legal/datenschutz + /legal/agb
 * v2.3: Auto-Kontrast: --primary-text + --accent-text (weiss/schwarz je nach Helligkeit)
 * v2.2: secondary_color -> --text-secondary + --text-muted CSS vars
 * v2.1: Dark Mode respektiert User-Toggle (localStorage gl_dark)
 * v2.0: Vollstaendiges Branding: CSS-Variablen + Font + Logo + Footer + Social
 */
(function(){

var DEFAULT_FOOTER_LINKS = [
  { label: 'Impressum',   url: '/legal/impressum' },
  { label: 'Datenschutz', url: '/legal/datenschutz' },
  { label: 'AGB',         url: '/legal/agb' },
];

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
    console.warn('[Branding] Fehler:', e);
  }
}

function applyBranding(b){
  if(!b) return;
  if(State.user?.role === 'superadmin') return;
  const root = document.documentElement;

  if(b.primary_color){
    var pc = b.primary_color;
    root.style.setProperty('--primary', pc);
    root.style.setProperty('--primary-light', lighten(pc, 20));
    root.style.setProperty('--primary-dark', darken(pc, 15));
    root.style.setProperty('--primary-hover', darken(pc, 10));
    root.style.setProperty('--primary-50', hexToRgba(pc, 0.06));
    root.style.setProperty('--primary-100', hexToRgba(pc, 0.12));
    root.style.setProperty('--primary-200', hexToRgba(pc, 0.2));
    root.style.setProperty('--border-focus', lighten(pc, 15));
    root.style.setProperty('--bg-sidebar', darken(pc, 35));
    root.style.setProperty('--primary-text', contrastText(pc));
  }

  if(b.accent_color){
    root.style.setProperty('--accent', b.accent_color);
    root.style.setProperty('--accent-light', lighten(b.accent_color, 25));
    root.style.setProperty('--accent-text', contrastText(b.accent_color));
  }

  if(b.secondary_color){
    var sc = b.secondary_color;
    root.style.setProperty('--text-secondary', sc);
    root.style.setProperty('--text-muted', lighten(sc, 20));
  }

  if(b.font_family && b.font_family !== 'Inter'){
    if(!document.getElementById('gl-branding-font')){
      var link = document.createElement('link');
      link.id = 'gl-branding-font';
      link.rel = 'stylesheet';
      link.href = 'https://fonts.googleapis.com/css2?family='
        + encodeURIComponent(b.font_family)
        + ':wght@400;500;600;700&display=swap';
      document.head.appendChild(link);
    }
    document.body.style.fontFamily = "'" + b.font_family + "', sans-serif";
  }

  var userPref = localStorage.getItem('gl_dark');
  if(b.dark_mode && userPref === null){
    document.body.classList.add('dark');
    root.classList.add('dark');
    State.darkMode = true;
    localStorage.setItem('gl_dark', '1');
  }

  var sidebarLogo = document.querySelector('.sidebar-logo');
  if(sidebarLogo){
    if(b.logo_url){
      sidebarLogo.innerHTML = '<img src="' + esc(b.logo_url)
        + '" alt="' + esc(b.name||'') + '" style="max-height:36px;border-radius:4px;">';
    } else if(b.name){
      sidebarLogo.textContent = b.name;
    }
  }

  if(b.favicon_url){
    var fav = document.querySelector('link[rel="icon"]');
    if(!fav){ fav = document.createElement('link'); fav.rel='icon'; document.head.appendChild(fav); }
    fav.href = b.favicon_url;
  }

  if(b.custom_css){
    if(!_brandingStyleEl){
      _brandingStyleEl = document.createElement('style');
      _brandingStyleEl.id = 'gl-branding-css';
      document.head.appendChild(_brandingStyleEl);
    }
    _brandingStyleEl.textContent = b.custom_css;
  }

  if(b.name) document.title = b.name;

  if(b.powered_by_visible === false){
    root.style.setProperty('--powered-by-display', 'none');
  }

  renderFooterLinks(b);
  renderSocialLinks(b);
}

function renderFooterLinks(b){
  var links = (b.footer_links && b.footer_links.length) ? b.footer_links : DEFAULT_FOOTER_LINKS;
  var linkHtml = links.map(function(l){
    return '<a href="'+esc(l.url||'#')+'" target="_blank" rel="noopener" '
      + 'style="color:rgba(255,255,255,.55);margin:0 6px;text-decoration:none;font-size:11px;white-space:nowrap;">'
      + esc(l.label||l.title||'') + '</a>';
  }).join('');

  // Standard-Sidebar (nicht WA-Layout)
  var el = document.getElementById('gl-branding-footer');
  if(!el){
    el = document.createElement('div');
    el.id = 'gl-branding-footer';
    el.style.cssText = 'padding:8px 16px;text-align:center;border-top:1px solid rgba(255,255,255,.08);flex-shrink:0;';
    var sf = document.querySelector('.sidebar-footer');
    if(sf) sf.parentNode.insertBefore(el, sf);
  }
  el.innerHTML = linkHtml;

  // WA-Shell-Layout (Dashboard) -- unten in .wa-list
  injectWaFooter(links, linkHtml);
}

function injectWaFooter(links, linkHtml){
  var waList = document.getElementById('wa-list');
  if(!waList) return;
  var existing = document.getElementById('gl-wa-footer');
  if(existing){ existing.innerHTML = linkHtml; return; }
  var wf = document.createElement('div');
  wf.id = 'gl-wa-footer';
  wf.style.cssText = 'padding:8px 12px;text-align:center;border-top:1px solid rgba(0,0,0,.08);'
    + 'flex-shrink:0;background:var(--bg,#f0f2f5);';
  wf.innerHTML = linkHtml.replace(/rgba\(255,255,255,.55\)/g, '#9aa3ac');
  waList.appendChild(wf);
}

function renderSocialLinks(b){
  if(!b.social_links) return;
  var sl = b.social_links;
  var items = [];
  var names = ['instagram','youtube','facebook','tiktok','twitter','linkedin','website'];
  names.forEach(function(n){
    if(sl[n]) items.push({url:sl[n], label:n.charAt(0).toUpperCase()+n.slice(1)});
  });
  if(!items.length) return;
  var el = document.getElementById('gl-branding-social');
  if(!el){
    el = document.createElement('div');
    el.id = 'gl-branding-social';
    el.style.cssText = 'padding:6px 16px;text-align:center;';
    var sf = document.querySelector('.sidebar-footer');
    if(sf) sf.parentNode.insertBefore(el, sf);
  }
  el.innerHTML = items.map(function(i){
    return '<a href="'+esc(i.url)+'" target="_blank" rel="noopener" '
      + 'style="color:rgba(255,255,255,.45);margin:0 5px;text-decoration:none;font-size:11px;">'
      + esc(i.label) + '</a>';
  }).join('');
}

// --- Farb-Hilfsfunktionen ---
function hexToRgb(hex){
  var r=parseInt(hex.slice(1,3),16), g=parseInt(hex.slice(3,5),16), b=parseInt(hex.slice(5,7),16);
  return {r:r,g:g,b:b};
}
function rgbToHex(r,g,b){
  return '#'+[r,g,b].map(function(x){return Math.max(0,Math.min(255,Math.round(x))).toString(16).padStart(2,'0');}).join('');
}
function darken(hex, pct){
  var c=hexToRgb(hex);
  return rgbToHex(c.r*(1-pct/100), c.g*(1-pct/100), c.b*(1-pct/100));
}
function lighten(hex, pct){
  var c=hexToRgb(hex);
  return rgbToHex(c.r+(255-c.r)*pct/100, c.g+(255-c.g)*pct/100, c.b+(255-c.b)*pct/100);
}
function hexToRgba(hex, alpha){
  var c=hexToRgb(hex);
  return 'rgba('+c.r+','+c.g+','+c.b+','+alpha+')';
}
function luminance(hex){
  var c=hexToRgb(hex);
  var sR=c.r/255, sG=c.g/255, sB=c.b/255;
  var R = sR<=0.03928 ? sR/12.92 : Math.pow((sR+0.055)/1.055, 2.4);
  var G = sG<=0.03928 ? sG/12.92 : Math.pow((sG+0.055)/1.055, 2.4);
  var B = sB<=0.03928 ? sB/12.92 : Math.pow((sB+0.055)/1.055, 2.4);
  return 0.2126*R + 0.7152*G + 0.0722*B;
}
function contrastText(hex){
  return luminance(hex) > 0.35 ? '#1e293b' : '#ffffff';
}
function esc(s){
  return (s||'').replace(/["]/g,'\x26quot;').replace(/</g,'\x26lt;');
}

// WA-Footer nachinizieren wenn WA-Shell spaeter gerendert wird
var _waObs = new MutationObserver(function(){
  if(document.getElementById('wa-list') && !document.getElementById('gl-wa-footer') && _brandingData){
    renderFooterLinks(_brandingData);
  }
});
_waObs.observe(document.body, { childList: true, subtree: false });

var origResolve = Router.resolve.bind(Router);
Router.resolve = async function(){
  await origResolve();
  if(_brandingData && State.token) applyBranding(_brandingData);
};

if(State.token) loadAndApplyBranding();

})();
