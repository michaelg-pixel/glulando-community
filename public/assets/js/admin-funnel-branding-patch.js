/**
 * admin-funnel-branding-patch.js v1.0
 * Bringt Admin-Branding (Farben, Logo, Font) in Funnel Canvas + LP-Erstellung.
 * - Canvas Toolbar zeigt Admin-Logo
 * - Akzentfarbe aus Branding statt hardcoded
 * - Neue Funnel-Seiten erben Admin-Farben
 * - LP Builder Start bekommt "Mein Branding" Style-Preset
 */
(function(){

let brandCache = null;
let brandLoading = null;

async function loadBranding(){
  if(brandCache) return brandCache;
  if(brandLoading) return brandLoading;
  brandLoading = API.get('/admin/branding').then(r => {
    brandCache = r?.branding || r?.data?.branding || r || {};
    brandLoading = null;
    return brandCache;
  }).catch(() => { brandLoading = null; return {}; });
  return brandLoading;
}

// ─── 1) Canvas Toolbar: Logo + Akzentfarbe ──────────────────────────────────
const origResolve = Router.resolve;
function patchCanvas(){
  const tb = document.querySelector('.fc2-tb');
  if(!tb || tb.dataset.branded) return;
  tb.dataset.branded = '1';

  loadBranding().then(b => {
    if(!b) return;

    // Logo in Toolbar
    if(b.logo_url){
      const title = tb.querySelector('.fc2-tb h2, #fc2-title');
      if(title && !tb.querySelector('.fc2-brand-logo')){
        const img = document.createElement('img');
        img.className = 'fc2-brand-logo';
        img.src = b.logo_url;
        img.style.cssText = 'height:24px;border-radius:4px;margin-right:4px;flex-shrink:0;object-fit:contain;max-width:80px';
        title.parentNode.insertBefore(img, title);
      }
    }

    // Akzentfarbe auf Buttons
    const accent = b.primary_color || b.accent_color;
    if(accent){
      const priBtn = tb.querySelector('.pri');
      if(priBtn) priBtn.style.cssText = `background:${accent};border-color:${accent};color:#fff`;
    }

    // Font
    if(b.font_family){
      const fc2 = document.getElementById('fc2');
      if(fc2) fc2.style.fontFamily = `'${b.font_family}', -apple-system, BlinkMacSystemFont, sans-serif`;
    }

    // KI-Button Gradient mit Branding
    if(accent){
      const kiBtn = document.querySelector('.fc2-kibtn');
      if(kiBtn) kiBtn.style.background = `linear-gradient(135deg, ${accent}, ${shiftHue(accent, 40)})`;
    }
  });
}

// Beobachte Canvas-Oeffnung
const canvasObs = new MutationObserver(() => {
  if(document.getElementById('fc2')) patchCanvas();
});
canvasObs.observe(document.body, { childList: true });

// ─── 2) Neue Seiten aus Funnel-Steps erben Branding ─────────────────────────
const origAPIPost = API.post;
if(origAPIPost && !API._brandPatched){
  API._brandPatched = true;
  API.post = async function(url, data, ...rest){
    // Wenn Landing Page erstellt wird, Branding-Farben einschleusen
    if(url && url.match(/\/admin\/landing-pages$/) && data && !data._brandApplied){
      const b = await loadBranding();
      if(b){
        if(!data.primary_color && b.primary_color) data.primary_color = b.primary_color;
        if(!data.background_color) data.background_color = b.dark_mode ? '#0f172a' : '#ffffff';
        if(!data.text_color) data.text_color = b.dark_mode ? '#f1f5f9' : '#1e293b';
        if(!data.font_family && b.font_family) data.font_family = b.font_family;
        if(!data.logo_url && b.logo_url) data.logo_url = b.logo_url;
        data._brandApplied = true;
      }
    }
    return origAPIPost.call(this, url, data, ...rest);
  };
}

// ─── 3) LP Builder Start: "Mein Branding" als erstes Style-Preset ───────────
function patchLPStyles(){
  const styleGrid = document.querySelector('.pbs-styles');
  if(!styleGrid || styleGrid.dataset.brandPatched) return;
  styleGrid.dataset.brandPatched = '1';

  loadBranding().then(b => {
    if(!b || !b.primary_color) return;
    const accent = b.primary_color;
    const isDark = b.dark_mode;
    const bg = isDark ? '#0f172a' : '#ffffff';
    const text = isDark ? '#f1f5f9' : '#1e293b';
    const hero = isDark ? '#1e293b' : '#f8fafc';

    const btn = document.createElement('button');
    btn.className = 'pbs-style sel';
    btn.dataset.id = 'brand';
    btn.innerHTML = `<div class="pbs-style-mock" style="background:${bg};color:${text}">
      <div class="pbs-mock-hero" style="background:${hero}">
        ${b.logo_url ? `<img src="${H.esc(b.logo_url)}" style="height:12px;object-fit:contain;margin-bottom:2px">` : `<div class="pbs-mock-h" style="background:${text}"></div>`}
        <div class="pbs-mock-btn" style="background:${accent}"></div>
      </div>
      <div class="pbs-mock-body">
        <div class="pbs-mock-dots"><span style="background:${accent}"></span><span style="background:${accent}80"></span><span style="background:${accent}50"></span></div>
        <div class="pbs-mock-line" style="background:${text}18"></div>
      </div>
    </div>
    <span class="pbs-style-name">\u2728 Mein Branding</span>`;

    btn.addEventListener('click', () => {
      styleGrid.querySelectorAll('.pbs-style').forEach(s => s.classList.remove('sel'));
      btn.classList.add('sel');
      if(window.PBStart) PBStart.pickStyle('brand');
      // Style in Session speichern fuer Builder
      sessionStorage.setItem('pb-brand-colors', JSON.stringify({
        primary: accent, bg, text, hero, font: b.font_family || 'Inter', logo: b.logo_url || ''
      }));
    });

    // Alle anderen deselektieren, Branding als Standard
    styleGrid.querySelectorAll('.pbs-style').forEach(s => s.classList.remove('sel'));
    styleGrid.insertBefore(btn, styleGrid.firstChild);
  });
}

// LP Builder Start beobachten
const lpObs = new MutationObserver(() => {
  if(document.querySelector('.pbs-styles')) patchLPStyles();
});
lpObs.observe(document.body, { childList: true, subtree: true });

// ─── 4) Funnel Template-Cards: Farben aus Branding ──────────────────────────
function patchTemplateCards(){
  const cards = document.querySelectorAll('.fc-tpl-card:not([data-brand-patched])');
  if(!cards.length) return;
  loadBranding().then(b => {
    if(!b || !b.primary_color) return;
    cards.forEach(card => {
      card.dataset.brandPatched = '1';
      // "Erstellen"-Button (falls vorhanden) in Admin-Farbe
      const badge = card.querySelector('.fc-tpl-badge');
      if(badge){
        badge.style.borderColor = b.primary_color + '40';
      }
    });
  });
}
const tplObs = new MutationObserver(patchTemplateCards);
tplObs.observe(document.body, { childList: true, subtree: true });

// ─── Helpers ─────────────────────────────────────────────────────────────────
function shiftHue(hex, deg){
  try{
    let r=parseInt(hex.slice(1,3),16)/255, g=parseInt(hex.slice(3,5),16)/255, b=parseInt(hex.slice(5,7),16)/255;
    let max=Math.max(r,g,b),min=Math.min(r,g,b),h,s,l=(max+min)/2;
    if(max===min){h=s=0;}else{
      let d=max-min;s=l>.5?d/(2-max-min):d/(max+min);
      if(max===r)h=((g-b)/d+(g<b?6:0))/6;
      else if(max===g)h=((b-r)/d+2)/6;
      else h=((r-g)/d+4)/6;
    }
    h=((h*360+deg)%360)/360;s=Math.min(s+.1,1);
    function hue2rgb(p,q,t){if(t<0)t+=1;if(t>1)t-=1;if(t<1/6)return p+(q-p)*6*t;if(t<1/2)return q;if(t<2/3)return p+(q-p)*(2/3-t)*6;return p;}
    let q=l<.5?l*(1+s):l+s-l*s,p=2*l-q;
    let rr=Math.round(hue2rgb(p,q,h+1/3)*255),gg=Math.round(hue2rgb(p,q,h)*255),bb=Math.round(hue2rgb(p,q,h-1/3)*255);
    return '#'+[rr,gg,bb].map(x=>x.toString(16).padStart(2,'0')).join('');
  }catch(e){return hex;}
}

})();
