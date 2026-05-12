/**
 * glulando SuperAdmin — Testimonials DSGVO-Export Patch v1.0
 *
 * 12.05.2026: Fügt einen "📄 DSGVO-Einwilligungen als PDF" Button auf
 *   /superadmin/testimonials hinzu. Lädt alle Consent-Daten via API,
 *   öffnet ein druckbares Fenster (Name, E-Mail, IP, User-Agent,
 *   Einwilligungstext, Zeitpunkt) und triggert window.print() →
 *   User wählt im Druckdialog "Als PDF speichern".
 *
 * Hängt sich an die bestehende #tm-wrap Render-Pipeline ohne den
 * Original-Renderer zu überschreiben (MutationObserver).
 */
(function () {
  'use strict';

  function injectButton() {
    if (!location.pathname.startsWith('/superadmin/testimonials')) return;
    if (document.getElementById('tm-pdf-export-btn')) return;

    // Hänge Button neben "Alle zeigen" oder vor der Liste an
    const allBtn = document.querySelector('[data-filter="all"]');
    if (!allBtn) return;

    const btn = document.createElement('button');
    btn.id = 'tm-pdf-export-btn';
    btn.className = 'btn btn-sm';
    btn.style.cssText = 'background:#1e293b;color:#fff;margin-right:8px';
    btn.innerHTML = '📄 DSGVO-Export (PDF)';
    btn.addEventListener('click', exportConsentPdf);
    allBtn.parentNode.insertBefore(btn, allBtn);
  }

  async function exportConsentPdf() {
    const btn = document.getElementById('tm-pdf-export-btn');
    if (btn) { btn.disabled = true; btn.textContent = 'Lade Daten...'; }
    try {
      const res = await API.get('/admin/testimonials/consent/export');
      const items = res?.items || [];
      if (!items.length) {
        if (typeof Toast !== 'undefined') Toast.info('Keine Einwilligungen vorhanden.');
        return;
      }
      openPrintWindow(items, res.exported_at);
    } catch (e) {
      if (typeof Toast !== 'undefined') Toast.error('Export fehlgeschlagen.');
      console.error('[tm-pdf-export]', e);
    } finally {
      if (btn) { btn.disabled = false; btn.innerHTML = '📄 DSGVO-Export (PDF)'; }
    }
  }

  function openPrintWindow(items, exportedAt) {
    const w = window.open('', '_blank');
    if (!w) {
      if (typeof Toast !== 'undefined') Toast.error('Popup blockiert. Bitte Popups für glulando.de erlauben.');
      return;
    }
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const fmt = s => { if (!s) return '—'; const d = new Date(String(s).replace(' ','T')); return isNaN(d) ? '—' : d.toLocaleString('de-DE'); };

    const rows = items.map((it, idx) => `
      <tr>
        <td class="num">${idx + 1}</td>
        <td><strong>${esc(it.name)}</strong>${it.city ? '<br><span class="muted">'+esc(it.city)+'</span>' : ''}</td>
        <td>${esc(it.email)}${it.phone ? '<br><span class="muted">'+esc(it.phone)+'</span>' : ''}</td>
        <td class="mono">${esc(it.ip_address || '—')}</td>
        <td>${fmt(it.consent_at || it.created_at)}</td>
        <td class="ua">${esc(it.user_agent || '—')}</td>
        <td class="consent">${esc(it.consent_text || '—')}</td>
      </tr>
    `).join('');

    w.document.write(`<!DOCTYPE html>
<html lang="de"><head><meta charset="utf-8">
<title>DSGVO-Einwilligungen Testimonials — Glulando</title>
<style>
  *{box-sizing:border-box}
  body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Arial,sans-serif;color:#0f172a;margin:0;padding:24px;background:#fff;font-size:11px;line-height:1.4}
  h1{margin:0 0 4px;font-size:20px}
  .meta{color:#64748b;font-size:11px;margin-bottom:20px;padding-bottom:14px;border-bottom:2px solid #0f172a}
  .meta strong{color:#0f172a}
  table{width:100%;border-collapse:collapse;font-size:10px}
  th,td{border:1px solid #cbd5e1;padding:6px 8px;text-align:left;vertical-align:top}
  th{background:#f1f5f9;font-weight:700;font-size:10px;text-transform:uppercase;letter-spacing:.3px}
  td.num{text-align:center;color:#64748b;font-weight:600}
  td.mono{font-family:"SF Mono",Monaco,Consolas,monospace;font-size:10px}
  td.ua{font-size:9px;color:#475569;max-width:180px;word-break:break-all}
  td.consent{font-size:9.5px;color:#334155;max-width:220px}
  .muted{color:#94a3b8;font-size:10px}
  .footer{margin-top:20px;padding-top:14px;border-top:1px solid #cbd5e1;color:#64748b;font-size:10px;line-height:1.6}
  .btn-print{position:fixed;top:16px;right:16px;padding:10px 18px;background:#0f172a;color:#fff;border:none;border-radius:6px;font-size:13px;cursor:pointer;font-weight:600}
  .btn-print:hover{background:#1e293b}
  @media print{
    body{padding:12px;font-size:9.5px}
    .btn-print{display:none}
    table{font-size:9px}
    th,td{padding:4px 6px}
    @page{size:A4 landscape;margin:10mm}
  }
</style></head>
<body>
  <button class="btn-print" onclick="window.print()">🖨️ Drucken / Als PDF speichern</button>
  <h1>📋 DSGVO-Einwilligungen — Testimonials</h1>
  <div class="meta">
    <strong>Verantwortlicher:</strong> Glulando (glulando.de)<br>
    <strong>Export erstellt:</strong> ${fmt(exportedAt)} &nbsp;·&nbsp;
    <strong>Anzahl Einwilligungen:</strong> ${items.length} &nbsp;·&nbsp;
    <strong>Rechtsgrundlage:</strong> Art. 6 Abs. 1 lit. a DSGVO (Einwilligung Werbenutzung)
  </div>
  <table>
    <thead><tr>
      <th style="width:32px">#</th>
      <th>Name</th>
      <th>E-Mail / Telefon</th>
      <th>IP-Adresse</th>
      <th>Einwilligung am</th>
      <th>User-Agent</th>
      <th>Einwilligungstext</th>
    </tr></thead>
    <tbody>${rows}</tbody>
  </table>
  <div class="footer">
    Dieses Dokument dient dem Nachweis der erteilten Einwilligungen gem. Art. 7 Abs. 1 DSGVO.
    Alle Daten wurden vom Einwilligenden selbst eingegeben (Self-Service-Formular auf glulando.de/testimonials).
    IP-Adresse und User-Agent werden zum Nachweis der konkreten Einwilligungs-Handlung gespeichert.
  </div>
  <script>setTimeout(()=>window.print(), 400);<\/script>
</body></html>`);
    w.document.close();
  }

  // Initial + bei Re-Render (PageSATestimonials schreibt #tm-wrap neu)
  const obs = new MutationObserver(() => injectButton());
  obs.observe(document.body, { childList: true, subtree: true });
  injectButton();
})();
