/**
 * glulando.de - Admin Courses Billing Patch v1.3
 *
 * Stellt das Abrechnungs-Modal pro Kurs bereit:
 *   Einmalig / Monatlich / Jaehrlich / Lifetime
 *
 * v1.3 (2026-07-09): + DS24-Webhook-URL-Block im Modal. Zeigt die IPN-/
 *       Webhook-URL, die der Admin im DS24-Produkt hinterlegen muss, damit
 *       Kaeufe automatisch freigeschaltet werden (Account + Enrollment +
 *       Zugangs-Mail). Mit Ein-Klick-Kopieren. URL kommt aus dem Backend
 *       (webhook_url, Plattform-Endpoint /api/webhooks/digistore24 —
 *       subdomain-unabhaengig, findet Kurse global per product_id). Behebt
 *       das Onboarding-Problem: Admins wussten bisher nicht, welche URL bei
 *       DS24 einzutragen ist. Nur additiv, restliche Logik unveraendert.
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

  // v1.3: HTML-Escape fuer sichere Ausgabe der URL im Markup.
  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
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
      /* v1.3: Webhook-URL-Block */
      #gl-cbilling-modal .gl-cb-hook{background:var(--bg-alt,#f0f9ff);
        border:1px solid var(--border,#bae6fd);border-radius:8px;
        padding:12px;margin-bottom:14px}
      #gl-cbilling-modal .gl-cb-hook .gl-cb-hook-t{font-size:12px;font-weight:700;
        margin-bottom:6px;color:var(--fg,#0c4a6e)}
      #gl-cbilling-modal .gl-cb-hook-url{display:flex;gap:6px;align-items:stretch}
      #gl-cbilling-modal .gl-cb-hook-url input{flex:1;font-size:12px;
        font-family:ui-monospace,SFMono-Regular,Menlo,monospace;padding:8px 10px}
      #gl-cbilling-modal .gl-cb-hook-url button{flex:0 0 auto;width:auto;
        padding:8px 14px;background:#0284c7;color:#fff;font-size:13px}
      #gl-cbilling-modal .gl-cb-hook-url button:hover{background:#0369a1}
      #gl-cbilling-modal .gl-cb-hook-note{font-size:11px;color:var(--muted,#0369a1);margin-top:6px;line-height:1.5}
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

  // v1.3: Webhook-URL kopieren (mit Fallback fuer aeltere Browser).
  function copyHook(btn, url) {
    const done = () => {
      const old = btn.textContent;
      btn.textContent = '✓ Kopiert';
      setTimeout(() => { btn.textContent = old; }, 1500);
    };
    try {
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(url).then(done).catch(() => fallbackCopy(url, done));
      } else {
        fallbackCopy(url, done);
      }
    } catch (e) { fallbackCopy(url, done); }
  }

  function fallbackCopy(text, cb) {
    try {
      const ta = document.createElement('textarea');
      ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
      document.body.appendChild(ta); ta.focus(); ta.select();
      document.execCommand('copy');
      document.body.removeChild(ta);
      if (cb) cb();
    } catch (e) { /* still nichts */ }
  }

  // v1.3: Baut den Webhook-URL-Block (nur wenn eine DS24-ID gesetzt ist).
  function hookBlock(d) {
    const ds24 = d.digistore_product_id || '';
    const url  = d.webhook_url || '';
    if (!url) return '';
    if (!ds24) {
      return `<div class="gl-cb-hook">
        <div class="gl-cb-hook-t">🔗 DS24-Verknüpfung</div>
        <div class="gl-cb-hook-note">Trage zuerst oben eine <strong>DS24-Produkt-ID</strong> ein und speichere den Kurs. Danach erscheint hier die Webhook-URL für Digistore24.</div>
      </div>`;
    }
    return `<div class="gl-cb-hook">
      <div class="gl-cb-hook-t">🔗 DS24-Webhook-URL (in Digistore24 eintragen)</div>
      <div class="gl-cb-hook-url">
        <input type="text" id="gl-cb-hook-input" readonly value="${esc(url)}">
        <button type="button" id="gl-cb-hook-copy">Kopieren</button>
      </div>
      <div class="gl-cb-hook-note">
        In DS24: Produkt <strong>${esc(ds24)}</strong> → Einstellungen → <strong>IPN / Webhook</strong> → diese URL als Webhook-URL eintragen, bei „Für Bestell-Ereignisse" <strong>Zahlung</strong> aktivieren. Diese URL funktioniert für alle Kurse — die Zuordnung erfolgt automatisch über die Produkt-ID.
      </div>
    </div>`;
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
          <strong>Preis:</strong> ${esc(price)} &nbsp;·&nbsp;
          <strong>DS24-ID:</strong> ${esc(ds24)}
        </div>
        ${hookBlock(d)}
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

      // v1.3: Copy-Button verdrahten (nur vorhanden wenn DS24-ID gesetzt).
      const copyBtn = document.getElementById('gl-cb-hook-copy');
      if (copyBtn) {
        copyBtn.addEventListener('click', () => copyHook(copyBtn, d.webhook_url || ''));
      }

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
