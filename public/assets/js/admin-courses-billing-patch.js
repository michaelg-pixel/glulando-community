/**
 * glulando.de - Admin Courses Billing Patch v1.2
 *
 * Stellt das Abrechnungs-Modal pro Kurs bereit:
 *   Einmalig / Monatlich / Jaehrlich / Lifetime
 *
 * v1.2 (2026-06-02): FIX "Nicht autorisiert". AuthMiddleware akzeptiert nur
 *       Authorization: Bearer-Token (kein Cookie). Modal sendete vorher nur
 *       credentials:'include' -> 401. Jetzt authHeaders() mit State.token
 *       (Projekt-Standard wie admin-courses-resources-patch.js).
 * v1.1: Schwebenden FAB ENTFERNT. Aufruf jetzt ueber Header-Button im
 *       Kurs-Editor (admin-course-editor.js) via window.glOpenCourseBilling(id).
 *       Modal-Logik + Public-API unveraendert.
 *
 * API:
 *  GET  /api/v1/admin/courses/{id}/billing
 *  POST /api/v1/admin/courses/{id}/billing
 *  GET  /api/v1/admin/courses/bundles/{id}/billing
 *  POST /api/v1/admin/courses/bundles/{id}/billing
 *
 * Mobile-optimiert. Dark-Mode-kompatibel ueber CSS vars (--bg, --fg, --border).
 */

(function () {
  'use strict';
  if (window.__GL_COURSE_BILLING_PATCH__) return;
  window.__GL_COURSE_BILLING_PATCH__ = true;

  const LABELS = {
    one_time: 'Einmalig',
    monthly:  'Monatlich',
    yearly:   'Jährlich',
    lifetime: 'Lifetime'
  };

  // Projekt-Standard: Admin-API braucht Bearer-Token (AuthMiddleware liest
  // KEIN Cookie). Token-Quellen robust abklopfen.
  function getToken() {
    try {
      if (window.State && State.token) return State.token;
      if (window.API && API.token) return API.token;
      return localStorage.getItem('gl_access_token')
          || localStorage.getItem('access_token')
          || localStorage.getItem('token')
          || '';
    } catch (e) { return ''; }
  }

  function authHeaders(extra) {
    const h = Object.assign({}, extra || {});
    const t = getToken();
    if (t) h['Authorization'] = 'Bearer ' + t;
    return h;
  }

  function injectStyle() {
    if (document.getElementById('gl-cbilling-style')) return;
    const s = document.createElement('style');
    s.id = 'gl-cbilling-style';
    s.textContent = `
      #gl-cbilling-overlay{position:fixed;inset:0;z-index:10000;
        background:rgba(0,0,0,.5);display:none;align-items:flex-end;
        justify-content:center;padding:0}
      @media(min-width:640px){#gl-cbilling-overlay{align-items:center;padding:24px}}
      #gl-cbilling-modal{background:var(--bg,#fff);color:var(--fg,#111);
        border-radius:16px 16px 0 0;width:100%;max-width:480px;padding:20px;
        max-height:90vh;overflow-y:auto;box-shadow:0 -8px 32px rgba(0,0,0,.2)}
      @media(min-width:640px){#gl-cbilling-modal{border-radius:16px}}
      #gl-cbilling-modal h3{margin:0 0 4px;font-size:18px;font-weight:700}
      #gl-cbilling-modal .gl-cb-sub{font-size:13px;color:var(--muted,#666);margin-bottom:16px}
      #gl-cbilling-modal .gl-cb-row{margin-bottom:14px}
      #gl-cbilling-modal label{display:block;font-size:13px;font-weight:600;margin-bottom:6px}
      #gl-cbilling-modal select,#gl-cbilling-modal input{width:100%;padding:10px 12px;
        border:1px solid var(--border,#ddd);border-radius:8px;font-size:15px;
        background:var(--bg,#fff);color:var(--fg,#111);box-sizing:border-box}
      #gl-cbilling-modal .gl-cb-info{background:var(--bg-alt,#f5f5f5);
        padding:10px 12px;border-radius:8px;font-size:12px;color:var(--muted,#555);margin-bottom:14px}
      #gl-cbilling-modal .gl-cb-btns{display:flex;gap:8px;margin-top:8px}
      #gl-cbilling-modal button{flex:1;padding:11px;border-radius:8px;border:none;
        font-weight:600;font-size:14px;cursor:pointer}
      #gl-cbilling-modal .gl-cb-save{background:#7c3aed;color:#fff}
      #gl-cbilling-modal .gl-cb-save:hover{background:#6d28d9}
      #gl-cbilling-modal .gl-cb-cancel{background:var(--bg-alt,#eee);color:var(--fg,#333)}
      #gl-cbilling-modal .gl-cb-loading{text-align:center;padding:24px;color:var(--muted,#888)}
    `;
    document.head.appendChild(s);
  }

  function buildModal() {
    if (document.getElementById('gl-cbilling-overlay')) return;
    const o = document.createElement('div');
    o.id = 'gl-cbilling-overlay';
    o.innerHTML = `
      <div id="gl-cbilling-modal" onclick="event.stopPropagation()">
        <h3>💳 Abrechnung</h3>
        <div class="gl-cb-sub" id="gl-cb-title">Lädt...</div>
        <div id="gl-cb-body"><div class="gl-cb-loading">Lädt...</div></div>
      </div>`;
    o.addEventListener('click', closeModal);
    document.body.appendChild(o);
  }

  function closeModal() {
    const o = document.getElementById('gl-cbilling-overlay');
    if (o) o.style.display = 'none';
  }

  async function openModal(kind, id) {
    injectStyle();
    buildModal();
    const overlay = document.getElementById('gl-cbilling-overlay');
    const body    = document.getElementById('gl-cb-body');
    const title   = document.getElementById('gl-cb-title');
    overlay.style.display = 'flex';
    body.innerHTML = '<div class="gl-cb-loading">Lädt...</div>';

    const url = kind === 'bundle'
      ? `/api/v1/admin/courses/bundles/${id}/billing`
      : `/api/v1/admin/courses/${id}/billing`;

    try {
      const r = await fetch(url, { credentials: 'include', headers: authHeaders() });
      const j = await r.json();
      if (!r.ok || !j.success) { body.innerHTML = `<div class="gl-cb-loading">${j.message||'Fehler'}</div>`; return; }
      const d = j.data;
      title.textContent = d.title || '';
      const days = d.billing_period_days || '';
      const ds24 = d.digistore_product_id || '—';
      const price = d.price !== null ? d.price + ' €' : '—';

      body.innerHTML = `
        <div class="gl-cb-info">
          <strong>Preis:</strong> ${price} &nbsp;·&nbsp;
          <strong>DS24-ID:</strong> ${ds24}
        </div>
        <div class="gl-cb-row">
          <label for="gl-cb-type">Abrechnungs-Modell</label>
          <select id="gl-cb-type">
            ${Object.keys(LABELS).map(k =>
              `<option value="${k}" ${k===d.billing_type?'selected':''}>${LABELS[k]}</option>`
            ).join('')}
          </select>
        </div>
        ${kind === 'course' ? `
        <div class="gl-cb-row" id="gl-cb-days-row">
          <label for="gl-cb-days">Periode (Tage)</label>
          <input type="number" id="gl-cb-days" min="1" placeholder="z.B. 30" value="${days}">
          <div class="gl-cb-sub" style="margin-top:4px">Optional. Default: 30 (monatlich), 365 (jährlich).</div>
        </div>` : ''}
        <div class="gl-cb-info">
          <strong>Wichtig:</strong> Das DS24-Produkt muss als Abo konfiguriert sein,
          damit Folge-Zahlungen automatisch eingehen. Glulando registriert dann
          <code>subscription_payment</code>-IPNs und verlängert den Zugang.
        </div>
        <div class="gl-cb-btns">
          <button class="gl-cb-cancel" id="gl-cb-cancel">Abbrechen</button>
          <button class="gl-cb-save" id="gl-cb-save">Speichern</button>
        </div>`;

      const sel = document.getElementById('gl-cb-type');
      const daysRow = document.getElementById('gl-cb-days-row');
      if (daysRow) {
        const toggle = () => { daysRow.style.display = (sel.value === 'one_time' || sel.value === 'lifetime') ? 'none' : 'block'; };
        sel.addEventListener('change', toggle);
        toggle();
      }
      document.getElementById('gl-cb-cancel').onclick = closeModal;
      document.getElementById('gl-cb-save').onclick = () => saveBilling(kind, id, url);
    } catch (e) {
      body.innerHTML = `<div class="gl-cb-loading">Fehler: ${e.message}</div>`;
    }
  }

  async function saveBilling(kind, id, url) {
    const type = document.getElementById('gl-cb-type').value;
    const daysEl = document.getElementById('gl-cb-days');
    const days = daysEl && daysEl.value ? parseInt(daysEl.value, 10) : null;
    const btn = document.getElementById('gl-cb-save');
    btn.disabled = true; btn.textContent = 'Speichert...';
    try {
      const r = await fetch(url, {
        method: 'POST',
        headers: authHeaders({ 'Content-Type': 'application/json' }),
        credentials: 'include',
        body: JSON.stringify({ billing_type: type, billing_period_days: days })
      });
      const j = await r.json();
      if (!r.ok || !j.success) throw new Error(j.message || 'Fehler');
      if (window.glToast) window.glToast('Abrechnung gespeichert', 'success');
      else alert('Abrechnung gespeichert: ' + LABELS[type]);
      closeModal();
    } catch (e) {
      btn.disabled = false; btn.textContent = 'Speichern';
      alert('Fehler: ' + e.message);
    }
  }

  // Public API — wird vom Kurs-Editor-Header-Button aufgerufen
  window.glOpenCourseBilling = (id) => openModal('course', id);
  window.glOpenBundleBilling = (id) => openModal('bundle', id);
})();
