/**
 * admin-wp-plugin-promote.js v1.1 (20.05.2026)
 *
 * v1.1 Bugfix:
 *   - + Sidebar-Link Injection (Page war sonst nur per Direkt-URL erreichbar)
 *
 * Admin-Page: KI-Experte schreibt organischen Post ueber WP-Plugin im Feed.
 * Route: /admin/wp-plugin-promote
 *
 * Flow:
 *   1. Plugin-Karten anzeigen (verfuegbare Plugins)
 *   2. Klick "Post generieren" -> KI erzeugt Draft in scheduled_posts
 *   3. Toast mit Link zum Auto-Post-Kalender wo Admin reviewt/published
 *
 * Mobile-optimiert: Grid bricht auf 1 Spalte unter 640px.
 */

async function PageAdminWpPluginPromote(_, el) {
  if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Plugin-Promo');

  el.innerHTML = `
    <div style="margin-bottom:18px">
      <h1 class="page-title" style="margin:0">\u{1F389} Plugin-Promo durch KI-Experten</h1>
      <p class="text-sm text-muted" style="margin-top:6px;line-height:1.5">
        Lass einen KI-Experten deiner Community einen organischen Post \u00fcber ein WP-Plugin schreiben.
        Der Post landet als <strong>Entwurf</strong> in deinem Auto-Post-Kalender \u2014 du gibst ihn frei.
      </p>
    </div>

    <div style="background:#eff6ff;border-left:3px solid #1E40AF;padding:12px 14px;border-radius:6px;margin-bottom:18px;font-size:13.5px;color:#1e3a8a;line-height:1.5">
      \u{1F4A1} <strong>Tipp:</strong> Generierte Posts enthalten automatisch deinen DS24-Affiliate-Link.
      Du verdienst 30% Provision pro Plugin-Verkauf aus deiner Community.
    </div>

    <div id="wpp-promo-list"><div class="skeleton" style="height:300px;border-radius:12px"></div></div>
  `;

  async function load() {
    const wrap = document.getElementById('wpp-promo-list');
    try {
      const r = await API.get('/admin/wp-plugins/available');
      if (!r || !r.plugins || r.plugins.length === 0) {
        wrap.innerHTML = '<div class="card" style="padding:32px;text-align:center;color:#888">Keine Plugins verf\u00fcgbar.</div>';
        return;
      }
      wrap.innerHTML = renderGrid(r.plugins);
      wrap.querySelectorAll('.wpp-promo-btn').forEach(b => {
        b.onclick = () => generatePost(parseInt(b.dataset.id, 10), b.dataset.name);
      });
    } catch (e) {
      console.error('[wpp-promo]', e);
      wrap.innerHTML = '<div class="text-sm text-muted">Fehler beim Laden.</div>';
    }
  }

  function renderGrid(plugins) {
    return `<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px">
      ${plugins.map(renderCard).join('')}
    </div>`;
  }

  function renderCard(p) {
    const bundleBadge = p.is_bundle
      ? '<span style="background:#8b5cf6;color:#fff;font-size:10px;padding:2px 8px;border-radius:4px;font-weight:600">\u{1F389} Bundle</span>'
      : '';
    const cover = p.cover_url
      ? `<img src="${H.esc(p.cover_url)}" alt="" style="width:64px;height:80px;object-fit:contain;border-radius:8px;background:#f8fafc;padding:3px;flex-shrink:0">`
      : '<div style="width:64px;height:80px;background:linear-gradient(135deg,#dbeafe,#e0e7ff);border-radius:8px;flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:26px">\u{1F50C}</div>';
    const desc = p.description
      ? `<div style="font-size:12px;color:#64748b;line-height:1.5;margin:6px 0;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden">${H.esc(p.description)}</div>`
      : '';
    return `
      <div class="card" style="padding:14px;display:flex;flex-direction:column;gap:10px">
        <div style="display:flex;gap:12px;align-items:flex-start">
          ${cover}
          <div style="flex:1;min-width:0">
            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:4px">
              <div style="font-weight:600;font-size:14px;color:#1e293b">${H.esc(p.name)}</div>
              ${bundleBadge}
            </div>
            <div style="font-size:11px;color:#94a3b8">/${H.esc(p.slug)}</div>
            ${desc}
          </div>
        </div>
        <button class="btn btn-primary wpp-promo-btn" data-id="${p.id}" data-name="${H.esc(p.name)}"
                style="width:100%;background:#8b5cf6;border-color:#8b5cf6;font-size:13px;padding:9px">
          \u2728 KI-Experte schreibt Post
        </button>
      </div>`;
  }

  async function generatePost(pluginId, pluginName) {
    if (!pluginId) return;
    const btn = document.querySelector(`.wpp-promo-btn[data-id="${pluginId}"]`);
    if (!btn) return;
    const orig = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '\u2728 Generiert\u2026 (~15s)';

    try {
      const token = (typeof State !== 'undefined' && State.token) ? State.token : '';
      const base  = (typeof API !== 'undefined' && API.base) ? API.base : '/api/v1';
      const headers = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
      if (token) headers['Authorization'] = 'Bearer ' + token;

      const res = await fetch(base + `/admin/wp-plugins/${pluginId}/generate-post`, {
        method: 'POST', headers, credentials: 'include',
        body: JSON.stringify({}),
      });

      let body = null;
      try { body = await res.json(); } catch (e) {}

      if (!res.ok) {
        Toast.error((body && (body.message || body.error)) || 'Generierung fehlgeschlagen');
        return;
      }

      const data = body?.data || body;
      showPreviewModal(data, pluginName);
    } catch (e) {
      console.error('[wpp-promo-gen]', e);
      Toast.error('Netzwerk-Fehler: ' + (e.message || 'unbekannt'));
    } finally {
      btn.disabled = false;
      btn.innerHTML = orig;
    }
  }

  function showPreviewModal(data, pluginName) {
    const existing = document.getElementById('wpp-promo-modal');
    if (existing) existing.remove();

    const expert = data.expert || {};
    const ctaUrl = data.cta_url || '';
    const hasAff = !!data.has_affiliate_id;

    const modal = document.createElement('div');
    modal.id = 'wpp-promo-modal';
    modal.className = 'modal-backdrop';
    modal.innerHTML = `
      <div class="modal-content" style="max-width:560px">
        <div class="modal-header">
          <h3 style="margin:0">\u2728 KI-Post f\u00fcr ${H.esc(pluginName)}</h3>
          <button class="btn btn-ghost btn-sm" id="wpp-promo-close">\u00d7</button>
        </div>
        <div class="modal-body" style="display:flex;flex-direction:column;gap:14px">
          <div style="display:flex;align-items:center;gap:10px;padding:10px;background:#f8fafc;border-radius:8px">
            ${expert.avatar_url
              ? `<img src="${H.esc(expert.avatar_url)}" style="width:40px;height:40px;border-radius:50%;object-fit:cover">`
              : '<div style="width:40px;height:40px;border-radius:50%;background:#8b5cf6;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:600;font-size:16px">\u2728</div>'}
            <div>
              <div style="font-weight:600;font-size:14px">${H.esc(expert.display_name || 'KI-Experte')}</div>
              <div style="font-size:11px;color:#94a3b8">\u{1F916} KI-generierter Beitrag</div>
            </div>
          </div>

          <div style="background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:14px;font-size:14px;line-height:1.6;color:#1e293b;white-space:pre-wrap;max-height:280px;overflow-y:auto">${H.esc(data.content || '')}</div>

          ${hasAff
            ? `<div style="background:#d1fae5;border-left:3px solid #10b981;padding:8px 12px;border-radius:6px;font-size:12.5px;color:#065f46">\u2713 DS24-Affiliate-Link automatisch eingebettet</div>`
            : `<div style="background:#fef3c7;border-left:3px solid #f59e0b;padding:8px 12px;border-radius:6px;font-size:12.5px;color:#92400e">\u26A0\uFE0F Keine DS24-Affiliate-ID hinterlegt \u2014 Link ist neutral.</div>`}

          ${ctaUrl
            ? `<div style="font-size:11.5px;color:#64748b;word-break:break-all;font-family:monospace;padding:6px 10px;background:#f1f5f9;border-radius:6px">${H.esc(ctaUrl)}</div>`
            : ''}
        </div>
        <div class="modal-footer">
          <button class="btn btn-secondary" id="wpp-promo-cancel">Schlie\u00dfen</button>
          <button class="btn btn-primary" id="wpp-promo-open-cal" style="background:#8b5cf6;border-color:#8b5cf6">
            \u{1F4C5} Im Kalender freigeben
          </button>
        </div>
      </div>
    `;
    document.body.appendChild(modal);

    const close = () => modal.remove();
    document.getElementById('wpp-promo-close').onclick = close;
    document.getElementById('wpp-promo-cancel').onclick = close;
    modal.onclick = (e) => { if (e.target === modal) close(); };

    document.getElementById('wpp-promo-open-cal').onclick = () => {
      close();
      if (typeof Router !== 'undefined' && Router.navigate) {
        Router.navigate('/admin/community-calendar');
      } else {
        location.href = '/admin/community-calendar';
      }
    };
  }

  load();
}

// ── Route registrieren ─────────────────────────────────────────────
if (typeof Router !== 'undefined' && Router.add) {
  Router.add('/admin/wp-plugin-promote', PageAdminWpPluginPromote, { auth: true, admin: true });
  console.log('[admin-wp-plugin-promote v1.1] Route registered');
}

// ── Sidebar-Link injizieren (v1.1) ─────────────────────────────────
(function ensureSidebarLink() {
  const SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px"><path d="M12 2l2.4 7.4H22l-6.2 4.5L18.2 22 12 17.5 5.8 22l2.4-8.1L2 9.4h7.6z"/></svg>';
  const SELF_HREF = '/admin/wp-plugin-promote';
  let observer = null;

  function updateActiveState() {
    const link = document.getElementById('admin-link-wp-plugin-promote');
    if (!link) return;
    link.classList.toggle('active', location.pathname === SELF_HREF);
  }

  function inject() {
    if (typeof State === 'undefined' || State.user?.role !== 'admin') return false;
    if (document.getElementById('admin-link-wp-plugin-promote')) {
      updateActiveState();
      return true;
    }
    // Anker: bevorzugt unter "Affiliate-Produkte", sonst Calendar, sonst beliebiger Admin-Link
    const refLink = document.querySelector('nav.sidebar a[href="/admin/affiliate-products"][data-link]')
                 || document.querySelector('nav.sidebar a[href="/admin/community-calendar"][data-link]')
                 || document.querySelector('nav.sidebar a[href*="/admin/"][data-link]');
    if (!refLink) return false;

    const link = document.createElement('a');
    link.id = 'admin-link-wp-plugin-promote';
    link.href = SELF_HREF;
    link.setAttribute('data-link', '');
    link.innerHTML = '<span class="icon">' + SVG + '</span> Plugin-Promo';
    refLink.parentNode.insertBefore(link, refLink.nextSibling);
    updateActiveState();
    return true;
  }

  function tryInject() {
    if (inject()) {
      if (observer) { observer.disconnect(); observer = null; }
      return;
    }
    if (observer) return;
    const target = document.getElementById('app') || document.body;
    observer = new MutationObserver(() => {
      if (inject()) { observer.disconnect(); observer = null; }
    });
    observer.observe(target, { childList: true, subtree: true });
    setTimeout(() => { if (observer) { observer.disconnect(); observer = null; } }, 10000);
  }

  tryInject();
  window.addEventListener('popstate', () => setTimeout(tryInject, 50));
  document.addEventListener('click', (e) => {
    if (e.target.closest && e.target.closest('a[data-link]')) setTimeout(tryInject, 50);
  }, true);
})();
