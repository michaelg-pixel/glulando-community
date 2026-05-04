/**
 * admin-spaces-autopost-patch.js v1.1
 * v1.1: Bugfixes
 *   - Space-Name im Modal: "Premium"-Badge-Text wird abgeschnitten
 *   - Toggle-Slider: Knopf wird einmal gerendert, nur left-Position animiert
 * v1.0: Initial
 *
 * Erweitert /admin/spaces um einen "KI-AutoPost"-Button pro Space-Card.
 * Klick oeffnet ein eigenes kleines Modal das die Auto-Post-Konfig
 * via /admin/spaces/{id}/ai-config persistiert.
 *
 * Greift NICHT in admin-spaces.js ein. Reagiert per MutationObserver
 * auf die geladene Liste.
 *
 * Backend: SpaceAutoPostService::cronRun() (stuendlich).
 */
(function(){
  if(window.__AUTOPOST_SPACES_PATCH__) return;
  window.__AUTOPOST_SPACES_PATCH__ = true;

  const ICON = '\u{1F916}';
  const LABEL_DEFAULTS = {
    autopost_enabled: 0,
    autopost_frequency: 3,
    autopost_topics: '',
    autopost_as: 'mix'
  };

  function isSpacesPage(){
    return location.hash.startsWith('#/admin/spaces') || location.pathname.endsWith('/admin/spaces');
  }

  function injectButtons(){
    if(!isSpacesPage()) return;
    const cards = document.querySelectorAll('.space-card');
    cards.forEach(card => {
      if(card.querySelector('.autopost-btn')) return;
      const id = card.dataset.id;
      if(!id) return;
      const btnGroup = card.querySelector('.btn-secondary.btn-sm.edit-space')?.parentElement;
      if(!btnGroup) return;
      const btn = document.createElement('button');
      btn.className = 'btn btn-ghost btn-sm autopost-btn';
      btn.title = 'KI Auto-Posts';
      btn.style.cssText = 'font-size:14px;';
      btn.innerHTML = ICON;
      btn.onclick = (e) => { e.stopPropagation(); openAutoPostModal(id, card); };
      btnGroup.insertBefore(btn, btnGroup.firstChild);
    });
  }

  /**
   * v1.1: liest sauberen Namen ohne Premium-Badge.
   * Im DOM steht: <div class="font-semibold">Name <span>Premium</span></div>
   * → wir nehmen NUR die direkten Text-Nodes des Containers.
   */
  function readCleanName(card){
    const el = card.querySelector('.font-semibold');
    if(!el) return 'Space';
    let txt = '';
    el.childNodes.forEach(n => { if(n.nodeType === Node.TEXT_NODE) txt += n.textContent; });
    return txt.trim() || 'Space';
  }

  async function openAutoPostModal(spaceId, card){
    const spaceName = readCleanName(card);
    let cfg = { ...LABEL_DEFAULTS };
    try {
      const res = await API.get(`/admin/spaces/${spaceId}/ai-config`);
      if(res?.config) cfg = { ...cfg, ...res.config };
    } catch(e) {}

    const enabled  = parseInt(cfg.autopost_enabled || 0) === 1;
    const freq     = parseInt(cfg.autopost_frequency || 3);
    const topics   = cfg.autopost_topics || '';
    const asMode   = cfg.autopost_as || 'mix';
    const lastRun  = cfg.autopost_last_run || null;

    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.innerHTML = `
      <div class="modal" style="max-width:480px;max-height:90vh;overflow-y:auto;">
        <div class="modal-header">
          <h3 style="display:flex;align-items:center;gap:8px;margin:0;">${ICON} KI Auto-Posts</h3>
          <button class="btn btn-ghost btn-sm modal-close">&times;</button>
        </div>
        <div class="modal-body">
          <div class="text-sm text-muted" style="margin-bottom:14px;">
            Space: <strong>${esc(spaceName)}</strong><br>
            Die KI postet automatisch passende Beitr&auml;ge \u2014 sichtbar nur f&uuml;r Mitglieder dieses Spaces.
          </div>

          <div class="form-group" style="display:flex;align-items:center;justify-content:space-between;gap:12px;background:var(--bg-hover);padding:12px;border-radius:10px;">
            <div>
              <div class="form-label" style="margin:0;font-weight:600;">Auto-Posts aktiv</div>
              <div class="text-sm text-muted">Cron pr&uuml;ft st&uuml;ndlich.</div>
            </div>
            <label class="ap-switch" style="position:relative;display:inline-block;width:48px;height:26px;flex-shrink:0;cursor:pointer;">
              <input type="checkbox" id="ap-enabled" ${enabled?'checked':''} style="opacity:0;width:0;height:0;position:absolute;">
              <span class="ap-slider" style="position:absolute;inset:0;background:var(--border);border-radius:26px;transition:background .2s;"></span>
              <span class="ap-knob" style="position:absolute;height:20px;width:20px;top:3px;background:#fff;border-radius:50%;transition:left .2s;box-shadow:0 1px 3px rgba(0,0,0,.2);"></span>
            </label>
          </div>

          <div id="ap-options" style="${enabled?'':'opacity:.5;pointer-events:none;'}">
            <div class="form-group">
              <label class="form-label">Posts pro Woche: <strong id="ap-freq-val">${freq}</strong></label>
              <input type="range" id="ap-freq" min="1" max="7" step="1" value="${freq}" style="width:100%;">
              <div class="text-sm text-muted" style="display:flex;justify-content:space-between;">
                <span>1/Woche</span><span>t&auml;glich</span>
              </div>
            </div>

            <div class="form-group">
              <label class="form-label">Wer postet?</label>
              <select class="form-input" id="ap-as">
                <option value="mix"    ${asMode==='mix'?'selected':''}>Mix (Coach + KI-Experten)</option>
                <option value="coach"  ${asMode==='coach'?'selected':''}>Nur Coach</option>
                <option value="expert" ${asMode==='expert'?'selected':''}>Nur KI-Experten</option>
              </select>
            </div>

            <div class="form-group">
              <label class="form-label">Themen-Hinweis (optional)</label>
              <textarea class="form-textarea" id="ap-topics" rows="3" placeholder="z.B. Sales-Closing, Einwand-Behandlung, Pricing-Strategien">${esc(topics)}</textarea>
              <div class="text-sm text-muted" style="margin-top:4px;">Bleibt leer \u2192 KI nutzt die Space-Beschreibung.</div>
            </div>

            ${lastRun?`<div class="text-sm text-muted">Letzter Auto-Post: ${formatDate(lastRun)}</div>`:''}
          </div>
        </div>
        <div class="modal-footer">
          <button class="btn btn-ghost modal-close">Abbrechen</button>
          <button class="btn btn-primary" id="ap-save">Speichern</button>
        </div>
      </div>
    `;
    document.body.appendChild(overlay);
    setTimeout(()=>overlay.classList.add('visible'),10);

    // v1.1: Toggle ohne innerHTML-Replace — Knob bleibt stabil, nur left + slider-bg wechseln
    const enabledInput = overlay.querySelector('#ap-enabled');
    const slider = overlay.querySelector('.ap-slider');
    const knob = overlay.querySelector('.ap-knob');
    const opts = overlay.querySelector('#ap-options');
    function repaintToggle(){
      const on = enabledInput.checked;
      slider.style.background = on ? 'var(--primary, #6366F1)' : 'var(--border)';
      knob.style.left = on ? '24px' : '3px';
      opts.style.opacity = on ? '1' : '.5';
      opts.style.pointerEvents = on ? '' : 'none';
    }
    repaintToggle();
    enabledInput.addEventListener('change', repaintToggle);

    // Frequency Live-Update
    const freqInput = overlay.querySelector('#ap-freq');
    const freqVal = overlay.querySelector('#ap-freq-val');
    freqInput.addEventListener('input', ()=> freqVal.textContent = freqInput.value);

    // Close
    function close(){ overlay.classList.remove('visible'); setTimeout(()=>overlay.remove(),300); }
    overlay.querySelectorAll('.modal-close').forEach(b=>b.onclick=close);
    overlay.addEventListener('click', e=>{ if(e.target===overlay) close(); });

    // Save
    overlay.querySelector('#ap-save').onclick = async ()=>{
      const body = {
        autopost_enabled: enabledInput.checked ? 1 : 0,
        autopost_frequency: parseInt(freqInput.value || 3),
        autopost_as: overlay.querySelector('#ap-as').value,
        autopost_topics: overlay.querySelector('#ap-topics').value.trim() || null
      };
      try {
        await API.post(`/admin/spaces/${spaceId}/ai-config`, body);
        Toast.success('Auto-Post-Einstellungen gespeichert');
        close();
      } catch(e) {
        Toast.error('Fehler beim Speichern');
      }
    };
  }

  function esc(s){ return String(s||'').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }
  function formatDate(iso){
    try { const d = new Date(iso); return d.toLocaleString('de-DE',{day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'}); }
    catch { return iso; }
  }

  // Observer fuer dynamische Liste
  const obs = new MutationObserver(()=> { if(isSpacesPage()) injectButtons(); });
  obs.observe(document.body, { childList: true, subtree: true });

  // Initial
  if(document.readyState === 'complete') injectButtons();
  else window.addEventListener('load', injectButtons);

  // Auch bei Hash-Wechsel
  window.addEventListener('hashchange', ()=> setTimeout(injectButtons, 300));
})();
