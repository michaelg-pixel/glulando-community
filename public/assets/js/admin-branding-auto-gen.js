/**
 * glulando — Admin Branding Auto-Gen Patch v1.1
 * v1.1: + Thumbnail-Refresh nach apply (Frontend-Bug-Fix).
 *       + logo_error-Toast wenn fal.ai fehlschlaegt.
 * v1.0: Initial.
 * Triggert POST /admin/branding/auto-generate (BrandingController v1.8).
 * 20260503-v2086
 */
(function(){
  if (window.__brAutoGenPatchLoaded) return;
  window.__brAutoGenPatchLoaded = true;

  function injectCard(designTab) {
    if (!designTab || designTab.querySelector('.br-auto-gen-card')) return;
    const grid = designTab.querySelector('.br-grid > div:first-child');
    if (!grid) return;

    const card = document.createElement('div');
    card.className = 'card mb-4 br-auto-gen-card';
    card.innerHTML =
      '<div class="card-body" style="background:linear-gradient(135deg,#6366F1 0%,#8B5CF6 50%,#EC4899 100%);color:#fff;border-radius:12px;">' +
        '<div style="display:flex;align-items:center;gap:10px;margin-bottom:8px;">' +
          '<span style="font-size:24px;">&#10024;</span>' +
          '<div style="font-weight:700;font-size:16px;">KI-Branding in 30 Sekunden</div>' +
        '</div>' +
        '<p style="font-size:13px;opacity:.92;margin-bottom:14px;line-height:1.5;">' +
          'Logo, Farben und Slogan automatisch generieren. ' +
          'Du kannst alles danach noch anpassen.' +
        '</p>' +
        '<div class="br-auto-gen-row" style="display:flex;flex-direction:column;gap:8px;">' +
          '<input class="form-input br-niche-input" placeholder="Nische (z.B. Fitness, Yoga, Online-Marketing)" maxlength="100" style="background:rgba(255,255,255,.95);color:#111;font-size:14px;">' +
          '<input class="form-input br-cn-input" placeholder="Community-Name (optional)" maxlength="100" style="background:rgba(255,255,255,.95);color:#111;font-size:14px;">' +
          '<button class="btn br-auto-gen-btn" style="background:#fff;color:#6366F1;font-weight:700;padding:12px;border-radius:8px;border:none;cursor:pointer;font-size:14px;">' +
            '&#10024; Branding generieren' +
          '</button>' +
        '</div>' +
        '<div class="br-auto-gen-status" style="display:none;font-size:12px;margin-top:10px;opacity:.9;"></div>' +
      '</div>';

    grid.insertBefore(card, grid.firstChild);

    const btn    = card.querySelector('.br-auto-gen-btn');
    const status = card.querySelector('.br-auto-gen-status');
    const niche  = card.querySelector('.br-niche-input');
    const cn     = card.querySelector('.br-cn-input');

    btn.addEventListener('click', async () => {
      const n = niche.value.trim();
      if (!n) {
        if (typeof Toast !== 'undefined') Toast.error('Bitte Nische eingeben');
        else alert('Bitte Nische eingeben');
        niche.focus();
        return;
      }
      btn.disabled = true;
      btn.innerHTML = '&#9203; KI generiert... (~20 Sek)';
      status.style.display = 'block';
      status.textContent = 'Logo wird gemalt, Farben werden gemischt...';

      try {
        const res = await API.post('/admin/branding/auto-generate', {
          niche: n,
          community_name: cn.value.trim()
        });
        if (res && res.branding) {
          applyBranding(res.branding);
          if (res.branding.logo_error) {
            if (typeof Toast !== 'undefined') {
              Toast.error('Logo fehlgeschlagen: ' + res.branding.logo_error + ' (Farben + Slogan wurden gespeichert)');
            }
            status.textContent = 'Logo-Fehler: ' + res.branding.logo_error;
          } else {
            if (typeof Toast !== 'undefined') {
              Toast.success('Branding generiert! Felder wurden gefuellt und gespeichert.');
            }
            status.textContent = 'Fertig! Du kannst Felder noch anpassen.';
            setTimeout(() => { status.style.display = 'none'; }, 5000);
          }
        } else {
          throw new Error('Leere Antwort');
        }
      } catch (e) {
        const msg = (e && e.message) ? e.message : 'Generierung fehlgeschlagen';
        if (typeof Toast !== 'undefined') Toast.error(msg);
        status.textContent = 'Fehler: ' + msg;
      } finally {
        btn.disabled = false;
        btn.innerHTML = '&#10024; Branding generieren';
      }
    });
  }

  function applyBranding(b) {
    const set = (id, val) => {
      const e = document.querySelector('#' + id);
      if (e && val) {
        e.value = val;
        e.dispatchEvent(new Event('input', { bubbles: true }));
      }
    };
    if (b.primary_color)   { set('br-primary', b.primary_color);   set('br-primary-hex', b.primary_color); }
    if (b.secondary_color) { set('br-secondary', b.secondary_color); set('br-secondary-hex', b.secondary_color); }
    if (b.accent_color)    { set('br-accent', b.accent_color);    set('br-accent-hex', b.accent_color); }
    if (b.slogan)          set('br-welcome', b.slogan);

    // v1.1: Logo-Input + Thumbnail aktualisieren
    if (b.logo_url) {
      set('br-logo', b.logo_url);
      refreshLogoThumb(b.logo_url);
    }
  }

  /** v1.1: Logo-Thumbnail im "Logo & Favicon"-Block neu rendern (Frontend-Bug-Fix). */
  function refreshLogoThumb(url) {
    const logoInput = document.querySelector('#br-logo');
    if (!logoInput) return;
    const formGroup = logoInput.closest('.form-group');
    if (!formGroup) return;
    let img = formGroup.querySelector('.br-logo-thumb');
    if (img) {
      // Cache-Bust durch Query-Param (falls Browser die alte URL cached)
      img.src = url + (url.indexOf('?') === -1 ? '?t=' + Date.now() : '');
    } else {
      img = document.createElement('img');
      img.src = url;
      img.className = 'br-logo-thumb';
      img.style.cssText = 'max-height:40px;border-radius:6px;margin-top:6px;';
      formGroup.appendChild(img);
    }
  }

  // MutationObserver: feuert wenn Branding-Page-DOM gerendert wurde.
  const observer = new MutationObserver(() => {
    const designTab = document.querySelector('.br-tab-content[data-tab="design"]');
    if (designTab && !designTab.querySelector('.br-auto-gen-card')) {
      injectCard(designTab);
    }
  });
  observer.observe(document.body, { childList: true, subtree: true });

  // Mobile-CSS: Buttons stretchen, Inputs full-width
  const style = document.createElement('style');
  style.textContent =
    '@media(max-width:600px){' +
      '.br-auto-gen-card .br-auto-gen-row input,' +
      '.br-auto-gen-card .br-auto-gen-row button{font-size:15px!important;padding:12px!important;}' +
    '}';
  document.head.appendChild(style);
})();
