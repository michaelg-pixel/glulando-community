/**
 * glulando.de - Member Course Subscription Badge v1.0
 *
 * Zeigt im Member-Course-Player / Detail einen Banner mit Abo-Status:
 *   - "Aktiv - naechste Abbuchung 17.06.2026"
 *   - "Gekuendigt - laeuft bis 17.06.2026"
 *   - "Lifetime" (kein Banner)
 *   - "Zahlung ausstehend" (Warn-Style)
 *
 * Plus: Klick auf "Abo kuendigen" -> Modal mit DS24-Link.
 *
 * Mobile-optimiert. Dark-Mode kompatibel.
 */

(function () {
  'use strict';
  if (window.__GL_SUB_BADGE__) return;
  window.__GL_SUB_BADGE__ = true;

  function injectStyle() {
    if (document.getElementById('gl-sub-badge-style')) return;
    const s = document.createElement('style');
    s.id = 'gl-sub-badge-style';
    s.textContent = `
      .gl-sub-banner{display:flex;align-items:center;gap:10px;padding:10px 14px;
        margin:12px 0;border-radius:10px;font-size:13px;line-height:1.4;
        box-shadow:0 1px 3px rgba(0,0,0,.05)}
      .gl-sub-banner.gl-sub-active{background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0}
      .gl-sub-banner.gl-sub-cancelled{background:#fffbeb;color:#92400e;border:1px solid #fde68a}
      .gl-sub-banner.gl-sub-pastdue{background:#fef2f2;color:#991b1b;border:1px solid #fecaca}
      .gl-sub-banner.gl-sub-lifetime{background:#eef2ff;color:#3730a3;border:1px solid #c7d2fe}
      .gl-sub-icon{font-size:18px;flex-shrink:0}
      .gl-sub-text{flex:1;min-width:0}
      .gl-sub-text strong{font-weight:600}
      .gl-sub-cancel-btn{background:rgba(0,0,0,.06);color:inherit;border:none;
        padding:6px 10px;border-radius:6px;font-size:12px;cursor:pointer;
        font-weight:600;white-space:nowrap;flex-shrink:0}
      .gl-sub-cancel-btn:hover{background:rgba(0,0,0,.12)}
      @media (prefers-color-scheme: dark){
        .gl-sub-banner.gl-sub-active{background:#022c22;color:#a7f3d0;border-color:#065f46}
        .gl-sub-banner.gl-sub-cancelled{background:#2c1c00;color:#fde68a;border-color:#92400e}
        .gl-sub-banner.gl-sub-pastdue{background:#2c0d0d;color:#fecaca;border-color:#991b1b}
        .gl-sub-banner.gl-sub-lifetime{background:#1e1b4b;color:#c7d2fe;border-color:#3730a3}
      }
      #gl-sub-modal-overlay{position:fixed;inset:0;z-index:10000;
        background:rgba(0,0,0,.5);display:none;align-items:center;
        justify-content:center;padding:16px}
      #gl-sub-modal{background:#fff;color:#111;border-radius:12px;padding:20px;
        max-width:420px;width:100%;box-shadow:0 8px 32px rgba(0,0,0,.2)}
      #gl-sub-modal h3{margin:0 0 8px;font-size:17px}
      #gl-sub-modal p{margin:0 0 12px;font-size:14px;line-height:1.5;color:#444}
      #gl-sub-modal .gl-sub-modal-btns{display:flex;gap:8px;margin-top:14px}
      #gl-sub-modal button,#gl-sub-modal a{flex:1;padding:10px;border-radius:8px;
        border:none;font-weight:600;font-size:14px;cursor:pointer;text-align:center;
        text-decoration:none;display:inline-block}
      #gl-sub-modal .gl-sub-modal-primary{background:#7c3aed;color:#fff}
      #gl-sub-modal .gl-sub-modal-secondary{background:#eee;color:#333}
    `;
    document.head.appendChild(s);
  }

  function fmtDate(iso) {
    if (!iso) return '—';
    const d = new Date(iso);
    if (isNaN(d.getTime())) return '—';
    return d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric' });
  }

  function renderBanner(sub) {
    if (!sub || !sub.is_recurring && sub.billing_type !== 'lifetime') return null;
    if (sub.status === 'revoked') return null;

    let cls = 'gl-sub-active';
    let icon = '✓';
    let text = '';
    let showCancel = false;

    if (sub.billing_type === 'lifetime') {
      cls = 'gl-sub-lifetime'; icon = '∞';
      text = `<strong>Lifetime-Zugang</strong> · Du behältst diesen Kurs für immer.`;
    } else if (sub.subscription_status === 'cancelled') {
      cls = 'gl-sub-cancelled'; icon = '⏸';
      text = `<strong>Abo gekündigt</strong> · Zugang läuft bis <strong>${fmtDate(sub.next_billing_at)}</strong>`;
    } else if (sub.subscription_status === 'past_due') {
      cls = 'gl-sub-pastdue'; icon = '⚠';
      text = `<strong>Zahlung ausstehend</strong> · Bitte prüfe deine Zahlungsmethode bei Digistore24.`;
    } else if (sub.subscription_status === 'active') {
      cls = 'gl-sub-active'; icon = '✓';
      text = `<strong>Abo aktiv</strong> · Nächste Abbuchung am <strong>${fmtDate(sub.next_billing_at)}</strong>`;
      showCancel = !!sub.cancel_info;
    } else {
      return null;
    }

    const wrap = document.createElement('div');
    wrap.className = 'gl-sub-banner ' + cls;
    wrap.dataset.courseId = sub.course_id;
    wrap.innerHTML = `
      <span class="gl-sub-icon">${icon}</span>
      <span class="gl-sub-text">${text}</span>
      ${showCancel ? '<button class="gl-sub-cancel-btn">Abo kündigen</button>' : ''}
    `;
    if (showCancel) {
      const btn = wrap.querySelector('.gl-sub-cancel-btn');
      btn.onclick = () => openCancelModal(sub);
    }
    return wrap;
  }

  function openCancelModal(sub) {
    let o = document.getElementById('gl-sub-modal-overlay');
    if (!o) {
      o = document.createElement('div');
      o.id = 'gl-sub-modal-overlay';
      o.innerHTML = `<div id="gl-sub-modal"></div>`;
      o.onclick = (e) => { if (e.target === o) o.style.display = 'none'; };
      document.body.appendChild(o);
    }
    const m = o.querySelector('#gl-sub-modal');
    const url = sub.cancel_info?.support_url || 'https://www.digistore24.com/buyer/orders';
    m.innerHTML = `
      <h3>Abo kündigen</h3>
      <p>${sub.cancel_info?.help_text || 'Dein Abo wurde über Digistore24 abgeschlossen.'}</p>
      <p><strong>So funktioniert es:</strong></p>
      <p>1. Öffne deine Bestellbestätigungs-Mail von Digistore24<br>
         2. Klicke auf "Bestellung verwalten"<br>
         3. Wähle "Abo kündigen"</p>
      <p style="font-size:12px;color:#666">Dein Zugang bleibt bis zum nächsten Abbuchungstermin (${fmtDate(sub.next_billing_at)}) erhalten.</p>
      <div class="gl-sub-modal-btns">
        <button class="gl-sub-modal-secondary" onclick="document.getElementById('gl-sub-modal-overlay').style.display='none'">Schließen</button>
        <a class="gl-sub-modal-primary" href="${url}" target="_blank" rel="noopener">Zu Digistore24</a>
      </div>
    `;
    o.style.display = 'flex';
  }

  // Course-ID aus URL extrahieren
  function detectCourseId() {
    const h = (location.hash + location.pathname).toLowerCase();
    let m = h.match(/cours[e]?[s]?\/(?:player\/|detail\/|learn\/)?(\d+)/);
    if (m) return parseInt(m[1], 10);
    // Slug-basiert: data-attribute checken
    const el = document.querySelector('[data-course-id]');
    if (el) return parseInt(el.getAttribute('data-course-id'), 10);
    return null;
  }

  function findInsertTarget() {
    // Bevorzugt: bekannte Container-Selektoren
    const candidates = [
      '.course-player-header',
      '.course-detail-header',
      '.course-meta',
      '[data-course-player-top]',
      '.course-player',
      'main h1',
    ];
    for (const sel of candidates) {
      const el = document.querySelector(sel);
      if (el) return el;
    }
    return null;
  }

  let lastCourseId = null;
  let inFlight = false;

  async function loadAndRender() {
    const cid = detectCourseId();
    if (!cid) {
      // Cleanup wenn nicht mehr auf Kurs-Seite
      document.querySelectorAll('.gl-sub-banner').forEach(b => b.remove());
      lastCourseId = null;
      return;
    }
    if (cid === lastCourseId) return;
    if (inFlight) return;
    inFlight = true;
    try {
      const r = await fetch(`/api/v1/courses/my/subscriptions/${cid}`, { credentials: 'include' });
      if (!r.ok) return;
      const j = await r.json();
      if (!j.success || !j.data?.subscription) return;
      const sub = j.data.subscription;
      const banner = renderBanner(sub);
      if (!banner) return;

      // Alte Banner mit anderer Course-ID entfernen
      document.querySelectorAll('.gl-sub-banner').forEach(b => {
        if (b.dataset.courseId !== String(cid)) b.remove();
      });
      // Bereits gerendert?
      if (document.querySelector(`.gl-sub-banner[data-course-id="${cid}"]`)) return;

      injectStyle();
      const target = findInsertTarget();
      if (target) {
        target.parentNode.insertBefore(banner, target.nextSibling);
      } else {
        // Fallback: an Body
        document.body.insertBefore(banner, document.body.firstChild.nextSibling);
      }
      lastCourseId = cid;
    } catch (e) {
      // silent
    } finally {
      inFlight = false;
    }
  }

  function init() {
    loadAndRender();
    window.addEventListener('hashchange', () => { lastCourseId = null; loadAndRender(); });
    window.addEventListener('popstate', () => { lastCourseId = null; loadAndRender(); });
    let t;
    const mo = new MutationObserver(() => {
      clearTimeout(t);
      t = setTimeout(loadAndRender, 300);
    });
    mo.observe(document.body, { childList: true, subtree: true });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
