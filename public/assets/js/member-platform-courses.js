/**
 * glulando.de - Member Platform Courses v1.0
 *
 * Zeigt globale Plattform-Kurse (von Glulando selbst verkauft) im
 * Member-Kurs-Bereich als eigene Section oben - mit Kauf-Button
 * (DS24-Checkout) oder "Anschauen" falls bereits gekauft.
 *
 * Mobile-optimiert.
 */

(function () {
  'use strict';
  if (window.__GL_PLATFORM_COURSES__) return;
  window.__GL_PLATFORM_COURSES__ = true;

  function injectStyle() {
    if (document.getElementById('gl-pc-style')) return;
    const s = document.createElement('style');
    s.id = 'gl-pc-style';
    s.textContent = `
      .gl-pc-section{margin:16px 0 24px;padding:0}
      .gl-pc-header{display:flex;align-items:center;gap:8px;margin-bottom:12px;
        padding:0 4px}
      .gl-pc-header h2{margin:0;font-size:16px;font-weight:700;color:var(--fg,#111)}
      .gl-pc-badge{background:#7c3aed;color:#fff;font-size:10px;font-weight:600;
        padding:2px 8px;border-radius:10px;letter-spacing:.5px}
      .gl-pc-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));
        gap:12px}
      @media(max-width:640px){.gl-pc-grid{grid-template-columns:1fr}}
      .gl-pc-card{background:var(--bg,#fff);border:1px solid var(--border,#e5e7eb);
        border-radius:12px;overflow:hidden;display:flex;flex-direction:column;
        transition:transform .15s, box-shadow .15s}
      .gl-pc-card:hover{transform:translateY(-2px);box-shadow:0 6px 20px rgba(0,0,0,.08)}
      .gl-pc-thumb{aspect-ratio:16/9;background:linear-gradient(135deg,#7c3aed,#a855f7);
        display:flex;align-items:center;justify-content:center;color:#fff;font-size:32px;
        position:relative}
      .gl-pc-thumb img{width:100%;height:100%;object-fit:cover}
      .gl-pc-thumb-badge{position:absolute;top:8px;right:8px;background:rgba(0,0,0,.7);
        color:#fff;font-size:11px;font-weight:600;padding:3px 8px;border-radius:6px}
      .gl-pc-body{padding:12px 14px;display:flex;flex-direction:column;gap:6px;flex:1}
      .gl-pc-cat{font-size:11px;font-weight:600;color:#7c3aed;text-transform:uppercase;
        letter-spacing:.5px}
      .gl-pc-title{font-size:15px;font-weight:700;color:var(--fg,#111);line-height:1.3;
        margin:0}
      .gl-pc-headline{font-size:13px;color:var(--muted,#666);margin:0;line-height:1.4;
        display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
      .gl-pc-price{font-size:14px;color:var(--fg,#111);margin-top:4px}
      .gl-pc-price strong{font-size:18px;font-weight:700}
      .gl-pc-price-suffix{font-size:12px;color:var(--muted,#888)}
      .gl-pc-actions{padding:0 14px 14px}
      .gl-pc-btn{display:block;width:100%;padding:10px;border-radius:8px;border:none;
        font-size:14px;font-weight:600;text-align:center;cursor:pointer;
        text-decoration:none;box-sizing:border-box}
      .gl-pc-btn-buy{background:#7c3aed;color:#fff}
      .gl-pc-btn-buy:hover{background:#6d28d9}
      .gl-pc-btn-watch{background:#10b981;color:#fff}
      .gl-pc-btn-watch:hover{background:#059669}
      .gl-pc-status{font-size:11px;color:var(--muted,#666);text-align:center;
        margin-top:6px}
      .gl-pc-empty{padding:24px;text-align:center;color:var(--muted,#888);
        font-size:14px}
      @media (prefers-color-scheme: dark){
        .gl-pc-card{background:#1f2937;border-color:#374151}
        .gl-pc-title{color:#f9fafb}
        .gl-pc-headline{color:#9ca3af}
      }
    `;
    document.head.appendChild(s);
  }

  const BILLING_LABEL = {
    one_time: '',
    monthly:  '/Monat',
    yearly:   '/Jahr',
    lifetime: 'Lifetime'
  };

  function fmtDate(iso) {
    if (!iso) return '';
    const d = new Date(iso);
    return isNaN(d.getTime()) ? '' : d.toLocaleDateString('de-DE', { day:'2-digit', month:'2-digit', year:'numeric' });
  }

  function renderCard(c) {
    const cat = c.category ? `<div class="gl-pc-cat">${escapeHtml(c.category)}</div>` : '';
    const headline = c.sales_headline || c.description || '';
    const billingSuffix = BILLING_LABEL[c.billing_type] || '';
    const isRecurring = ['monthly', 'yearly'].includes(c.billing_type);
    const price = c.price !== null && c.price !== undefined
      ? `<div class="gl-pc-price"><strong>${c.price.toFixed(2)} €</strong><span class="gl-pc-price-suffix">${billingSuffix}</span></div>`
      : '';

    const thumb = c.thumbnail_url
      ? `<img src="${escapeHtml(c.thumbnail_url)}" alt="" onerror="this.style.display='none'">`
      : '📚';

    let action = '';
    let statusText = '';

    if (c.has_access) {
      // Hat Zugang
      action = `<button class="gl-pc-btn gl-pc-btn-watch" data-action="watch" data-id="${c.id}">▶ Kurs öffnen</button>`;
      if (c.subscription_status === 'cancelled' && c.next_billing_at) {
        statusText = `<div class="gl-pc-status">⏸ Gekündigt - läuft bis ${fmtDate(c.next_billing_at)}</div>`;
      } else if (isRecurring && c.next_billing_at) {
        statusText = `<div class="gl-pc-status">✓ Aktiv - nächste Abbuchung ${fmtDate(c.next_billing_at)}</div>`;
      } else if (c.billing_type === 'lifetime') {
        statusText = `<div class="gl-pc-status">∞ Lifetime-Zugang</div>`;
      }
    } else if (c.checkout_url) {
      action = `<a class="gl-pc-btn gl-pc-btn-buy" href="${escapeHtml(c.checkout_url)}" target="_blank" rel="noopener">Jetzt kaufen</a>`;
    } else {
      action = `<button class="gl-pc-btn" disabled style="background:#eee;color:#999">Bald verfügbar</button>`;
    }

    const accessBadge = c.has_access ? '<span class="gl-pc-thumb-badge">✓ Freigeschaltet</span>' : '';

    return `
      <div class="gl-pc-card" data-course-id="${c.id}">
        <div class="gl-pc-thumb">${thumb}${accessBadge}</div>
        <div class="gl-pc-body">
          ${cat}
          <h3 class="gl-pc-title">${escapeHtml(c.title)}</h3>
          ${headline ? `<p class="gl-pc-headline">${escapeHtml(headline)}</p>` : ''}
          ${price}
        </div>
        <div class="gl-pc-actions">${action}${statusText}</div>
      </div>`;
  }

  function escapeHtml(s) {
    return String(s || '').replace(/[&<>"']/g, c => ({
      '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'
    }[c]));
  }

  function buildSection(courses) {
    const section = document.createElement('div');
    section.className = 'gl-pc-section';
    section.id = 'gl-platform-courses-section';
    section.innerHTML = `
      <div class="gl-pc-header">
        <h2>🌍 Plattform-Kurse</h2>
        <span class="gl-pc-badge">EXKLUSIV</span>
      </div>
      <div class="gl-pc-grid">
        ${courses.map(renderCard).join('')}
      </div>
    `;
    return section;
  }

  function findCoursesContainer() {
    // Bevorzugte Selektoren fuer die Kurs-Listing-Seite
    const candidates = [
      '[data-page="courses"]',
      '#courses-list',
      '.courses-container',
      '.member-courses-list',
      'main [class*="course"]',
    ];
    for (const sel of candidates) {
      const el = document.querySelector(sel);
      if (el) return el;
    }
    return null;
  }

  function isCoursesPage() {
    const path = (location.hash + location.pathname).toLowerCase();
    return /courses?(?!\/)|courses$|kurse/.test(path);
  }

  let lastRender = 0;
  let inFlight = false;

  async function render() {
    if (!isCoursesPage()) {
      const existing = document.getElementById('gl-platform-courses-section');
      if (existing) existing.remove();
      return;
    }
    if (document.getElementById('gl-platform-courses-section')) return;
    if (inFlight) return;
    const now = Date.now();
    if (now - lastRender < 2000) return;
    lastRender = now;
    inFlight = true;

    try {
      const r = await fetch('/api/v1/courses/platform', { credentials: 'include' });
      if (!r.ok) return;
      const j = await r.json();
      if (!j.success || !j.data?.courses?.length) return;

      injectStyle();
      const container = findCoursesContainer();
      if (!container) return;

      const section = buildSection(j.data.courses);
      container.insertBefore(section, container.firstChild);

      // Click-Handler fuer "watch"
      section.querySelectorAll('[data-action="watch"]').forEach(btn => {
        btn.addEventListener('click', () => {
          const id = btn.dataset.id;
          // Falls external_player_url konfiguriert: oeffnen, sonst Detail-Page
          window.location.hash = `#/platform-course/${id}`;
          // Fallback: einfach API-Detail laden um external_player_url zu bekommen
          openPlatformCoursePlayer(id);
        });
      });
    } catch (e) {
      // silent
    } finally {
      inFlight = false;
    }
  }

  async function openPlatformCoursePlayer(courseId) {
    try {
      const r = await fetch(`/api/v1/courses/platform/${courseId}`, { credentials: 'include' });
      const j = await r.json();
      if (!j.success || !j.data?.course) return;
      const url = j.data.course.external_player_url;
      if (url) {
        window.open(url, '_blank', 'noopener');
      } else {
        alert('Dieser Kurs hat noch keinen Player-Link hinterlegt. Bitte SuperAdmin kontaktieren.');
      }
    } catch (e) {
      // silent
    }
  }

  function init() {
    render();
    window.addEventListener('hashchange', render);
    window.addEventListener('popstate', render);
    let t;
    const mo = new MutationObserver(() => {
      clearTimeout(t);
      t = setTimeout(render, 400);
    });
    mo.observe(document.body, { childList: true, subtree: true });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
