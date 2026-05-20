/**
 * affiliate-public-pages.js v1.0 (20.05.2026)
 *
 * Public-Pages fuer One-Click Affiliate-Onboarding (kein Login noetig).
 *
 * Routen:
 *   /affiliate-signup?t={token}    -> Form: DS24-ID eintragen
 *   /affiliate-dashboard?t={token} -> Liste aller Affiliate-Links zum Kopieren
 *
 * Token kommt aus der Tag-14-Mail.
 */

(function () {
  'use strict';

  const API_BASE = '/api/v1';

  function getToken() {
    const url = new URL(location.href);
    return (url.searchParams.get('t') || '').trim();
  }

  async function fetchJson(path, opts) {
    const r = await fetch(API_BASE + path, opts || {});
    let body = null;
    try { body = await r.json(); } catch (e) {}
    return { ok: r.ok, status: r.status, body };
  }

  function esc(s) {
    return String(s || '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]);
  }

  // ── /affiliate-signup ───────────────────────────────────────────
  async function PageAffiliateSignup(_, el) {
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Affiliate werden');
    const token = getToken();

    el.innerHTML = `<div style="max-width:520px;margin:40px auto;padding:0 16px"><div class="skeleton" style="height:300px;border-radius:12px"></div></div>`;

    if (!token) {
      renderError(el, 'Ung\u00fcltiger Link. Bitte aus deiner E-Mail klicken.');
      return;
    }

    const { ok, body } = await fetchJson('/public/wp-plugin-affiliate?t=' + encodeURIComponent(token));
    if (!ok) {
      renderError(el, (body && (body.message || body.error)) || 'Token ung\u00fcltig oder abgelaufen.');
      return;
    }

    const data = body.data || body;
    if (data.has_ds24_id) {
      // Schon aktiviert -> direkt zum Dashboard
      location.href = '/affiliate-dashboard?t=' + encodeURIComponent(token);
      return;
    }

    el.innerHTML = `
      <div style="max-width:520px;margin:40px auto;padding:0 16px">
        <div style="background:#fff;border-radius:12px;box-shadow:0 4px 20px rgba(0,0,0,.06);padding:28px;text-align:center">
          <div style="font-size:42px;margin-bottom:12px">\u{1F4B0}</div>
          <h1 style="margin:0 0 8px;font-size:22px;color:#1e293b">Werde Affiliate</h1>
          <p style="color:#64748b;font-size:14px;line-height:1.5;margin-bottom:24px">
            Verdiene <strong>30% Provision</strong> auf alle Plugin-Verk\u00e4ufe \u00fcber deinen Link.<br>
            Hinterlege einmalig deine Digistore24-ID.
          </p>
          <div style="background:#fef3c7;border-left:3px solid #f59e0b;padding:10px 14px;border-radius:6px;font-size:13px;color:#92400e;text-align:left;margin-bottom:20px;line-height:1.5">
            \u{1F4A1} Noch keine DS24-ID? <a href="https://www.digistore24.com" target="_blank" rel="noopener" style="color:#1E40AF;font-weight:600">Hier kostenlos anmelden</a>, dann hier eintragen.
          </div>
          <div style="text-align:left">
            <label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px">Deine Digistore24-ID</label>
            <input id="ds24-input" type="text" autocomplete="off" placeholder="z.B. deinname"
              style="width:100%;padding:11px 14px;border:1px solid #cbd5e1;border-radius:8px;font-size:15px;box-sizing:border-box">
            <div id="ds24-error" style="display:none;color:#dc2626;font-size:12.5px;margin-top:6px"></div>
          </div>
          <button id="ds24-submit"
            style="margin-top:18px;width:100%;background:#a855f7;color:#fff;border:0;border-radius:8px;font-size:15px;font-weight:600;padding:13px;cursor:pointer">
            \u26A1 Aktivieren \u2192 Links erhalten
          </button>
          <div style="font-size:12px;color:#94a3b8;margin-top:14px">F\u00fcr: ${esc(data.email)}</div>
        </div>
      </div>
    `;

    document.getElementById('ds24-submit').onclick = async () => {
      const input = document.getElementById('ds24-input');
      const errBox = document.getElementById('ds24-error');
      const btn = document.getElementById('ds24-submit');
      const ds24Id = (input.value || '').trim();

      errBox.style.display = 'none';
      if (!ds24Id) { input.focus(); return; }

      btn.disabled = true;
      btn.textContent = 'Wird aktiviert\u2026';

      const r = await fetchJson('/public/wp-plugin-affiliate/activate', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ token, ds24_affiliate_id: ds24Id }),
      });

      if (!r.ok) {
        errBox.textContent = (r.body && (r.body.message || r.body.error)) || 'Aktivierung fehlgeschlagen';
        errBox.style.display = 'block';
        btn.disabled = false;
        btn.innerHTML = '\u26A1 Aktivieren \u2192 Links erhalten';
        return;
      }

      // Erfolg -> Dashboard
      location.href = '/affiliate-dashboard?t=' + encodeURIComponent(token);
    };

    document.getElementById('ds24-input').addEventListener('keydown', (e) => {
      if (e.key === 'Enter') document.getElementById('ds24-submit').click();
    });
  }

  // ── /affiliate-dashboard ────────────────────────────────────────
  async function PageAffiliateDashboard(_, el) {
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Deine Affiliate-Links');
    const token = getToken();

    el.innerHTML = `<div style="max-width:720px;margin:32px auto;padding:0 16px"><div class="skeleton" style="height:300px;border-radius:12px"></div></div>`;

    if (!token) {
      renderError(el, 'Ung\u00fcltiger Link.');
      return;
    }

    const profile = await fetchJson('/public/wp-plugin-affiliate?t=' + encodeURIComponent(token));
    if (!profile.ok) {
      renderError(el, 'Token ung\u00fcltig.');
      return;
    }
    if (!profile.body?.data?.has_ds24_id && !profile.body?.has_ds24_id) {
      location.href = '/affiliate-signup?t=' + encodeURIComponent(token);
      return;
    }

    const links = await fetchJson('/public/wp-plugin-affiliate/links?t=' + encodeURIComponent(token));
    if (!links.ok) {
      renderError(el, 'Affiliate-Links konnten nicht geladen werden.');
      return;
    }

    const data = links.body.data || links.body;
    const plugins = data.plugins || [];

    el.innerHTML = `
      <div style="max-width:720px;margin:32px auto;padding:0 16px">
        <div style="background:#fff;border-radius:12px;box-shadow:0 4px 20px rgba(0,0,0,.06);padding:24px;margin-bottom:18px">
          <h1 style="margin:0 0 8px;font-size:22px;color:#1e293b">\u{1F517} Deine Affiliate-Links</h1>
          <p style="color:#64748b;font-size:14px;margin:0">DS24-ID: <code style="background:#f1f5f9;padding:2px 6px;border-radius:4px">${esc(data.ds24_affiliate_id)}</code> \u2022 30% Provision auf jeden Verkauf</p>
        </div>
        <div id="aff-list" style="display:flex;flex-direction:column;gap:10px"></div>
        <div style="margin-top:24px;padding:16px;background:#eef2ff;border-left:3px solid #6366f1;border-radius:6px;font-size:13px;color:#3730a3;line-height:1.5">
          \u{1F4A1} <strong>So nutzt du die Links:</strong> Teile sie in deinem Blog, auf Social Media oder per E-Mail. Jeder Verkauf wird in deinem Digistore24-Konto automatisch verbucht.
        </div>
      </div>
    `;

    const list = document.getElementById('aff-list');
    if (plugins.length === 0) {
      list.innerHTML = '<div style="background:#fff;border-radius:8px;padding:24px;text-align:center;color:#94a3b8">Keine Plugins mit DS24-Produkt-IDs verf\u00fcgbar.</div>';
      return;
    }

    list.innerHTML = plugins.map(renderPluginCard).join('');
    list.querySelectorAll('.copy-btn').forEach(b => {
      b.onclick = () => copyToClipboard(b.dataset.link, b);
    });
  }

  function renderPluginCard(p) {
    const linkEsc = esc(p.affiliate_link);
    const nameEsc = esc(p.name);
    return `
      <div style="background:#fff;border-radius:10px;padding:16px;box-shadow:0 1px 3px rgba(0,0,0,.04);display:flex;gap:14px;align-items:center;flex-wrap:wrap">
        ${p.cover_url
          ? `<img src="${esc(p.cover_url)}" style="width:48px;height:60px;object-fit:contain;border-radius:6px;background:#f8fafc;padding:3px;flex-shrink:0">`
          : '<div style="width:48px;height:60px;background:#dbeafe;border-radius:6px;display:flex;align-items:center;justify-content:center;font-size:22px;flex-shrink:0">\u{1F50C}</div>'}
        <div style="flex:1;min-width:200px">
          <div style="font-weight:600;font-size:14px;color:#1e293b;margin-bottom:4px">${nameEsc}</div>
          <div style="font-size:11.5px;color:#64748b;font-family:monospace;word-break:break-all">${linkEsc}</div>
        </div>
        <button class="copy-btn" data-link="${linkEsc}"
          style="background:#1E40AF;color:#fff;border:0;border-radius:6px;font-size:13px;font-weight:600;padding:8px 14px;cursor:pointer;flex-shrink:0">
          \u{1F4CB} Kopieren
        </button>
      </div>`;
  }

  function copyToClipboard(text, btn) {
    if (!navigator.clipboard) {
      // Fallback
      const ta = document.createElement('textarea');
      ta.value = text;
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy'); } catch (e) {}
      document.body.removeChild(ta);
    } else {
      navigator.clipboard.writeText(text).catch(() => {});
    }
    const orig = btn.innerHTML;
    btn.innerHTML = '\u2713 Kopiert';
    btn.style.background = '#10b981';
    setTimeout(() => { btn.innerHTML = orig; btn.style.background = '#1E40AF'; }, 2000);
  }

  function renderError(el, msg) {
    el.innerHTML = `
      <div style="max-width:480px;margin:60px auto;padding:0 16px">
        <div style="background:#fff;border-radius:12px;box-shadow:0 4px 20px rgba(0,0,0,.06);padding:32px;text-align:center">
          <div style="font-size:40px;margin-bottom:12px">\u26A0\uFE0F</div>
          <h2 style="margin:0 0 10px;font-size:18px;color:#1e293b">${esc(msg)}</h2>
          <p style="color:#64748b;font-size:13px">Bei Problemen: <a href="mailto:support@glulando.de">support@glulando.de</a></p>
        </div>
      </div>`;
  }

  // ── Routes registrieren ─────────────────────────────────────────
  if (typeof Router !== 'undefined' && Router.add) {
    Router.add('/affiliate-signup', PageAffiliateSignup, { auth: false });
    Router.add('/affiliate-dashboard', PageAffiliateDashboard, { auth: false });
    console.log('[affiliate-public-pages v1.0] Routes registered');
  }
})();
