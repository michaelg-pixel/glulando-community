/**
 * admin-tools-pricing-patch.js v1.2
 * v1.2: + Tages-Limit (daily_ai_limit). Fuer KI-Tools kann festgelegt werden,
 *       wie oft ein Member das Tool pro Tag nutzen darf (schuetzt API-Kosten).
 *       Leer/0 = unbegrenzt. Wird in ToolAiController durchgesetzt.
 * v1.1: + Punkte-Preis. Zusaetzlich zum DS24-Verkauf kann pro Tool ein
 *       Punkte-Preis (points_price) gesetzt werden. Member loesen das Tool
 *       dann direkt mit Gamification-Punkten ein (member-tool-paywall-patch.js
 *       v1.2). Kein separater Reward, kein eigener Space pro Tool noetig.
 *       Feld ist unabhaengig vom Gratis/Premium-Toggle (Tool kann gratis,
 *       DS24-bezahlt und/oder punkte-einloesbar sein). Leer/0 = aus.
 * v1.0: Tool kostenpflichtig machen (Digistore24):
 * - "💰 Preis"-Button in der Tool-Vorschau (neben 🎓 Kurs / 🏠 Space)
 * - Modal: Toggle Gratis/Premium, Preis (€), DS24-Produkt-ID
 * - Speichert via PUT /admin/tools/generated/{id}/pricing (ToolSalesController)
 * - Member sehen Gratis/Premium-Badge im Space-Grid (member-space-tools.js),
 *   Kauf laeuft ueber member-tool-paywall-patch.js + DS24-IPN.
 *
 * Additiv: wrappt AdminToolGenerator.showPreview, keine Basis-Datei geaendert.
 */
(function () {
'use strict';

function esc(s) { if (s == null) return ''; var d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; }
function toast(msg, type) {
  if (window.AdminToolGenerator && AdminToolGenerator.toast) AdminToolGenerator.toast(msg, type || 'success');
}

async function openPricing(id) {
  var self = AdminToolGenerator;
  var isPaid = false, price = '', dsId = '', pts = '', limit = '', isKi = false;
  try {
    var d = await API.get('/admin/tools/generated/' + id);
    var t = d && d.tool ? d.tool : {};
    isPaid = Number(t.is_paid) === 1;
    price = t.price_eur != null ? String(t.price_eur).replace('.', ',') : '';
    dsId = t.digistore_product_id || '';
    pts = (t.points_price != null && Number(t.points_price) > 0) ? String(t.points_price) : '';
    limit = (t.daily_ai_limit != null && Number(t.daily_ai_limit) > 0) ? String(t.daily_ai_limit) : '';
    isKi = (t.tool_type === 'ki_powered');
  } catch (e) {}

  // Tages-Limit-Block nur fuer KI-Tools (statische Tools haben keine API-Kosten).
  var limitBlock = isKi ? (
    '<div style="display:flex;flex-direction:column;gap:.5rem;padding:.85rem;background:linear-gradient(135deg,#fff7ed,#fef2f2);border:1px solid #fed7aa;border-radius:12px;">' +
      '<label style="font-weight:600;font-size:.85rem;display:flex;align-items:center;gap:.4rem;">\u23F1\uFE0F KI-Nutzung pro Tag begrenzen</label>' +
      '<input type="text" inputmode="numeric" id="gl-tp-limit" value="' + esc(limit) + '" placeholder="z.B. 3 (leer = unbegrenzt)" style="width:100%;border:1px solid var(--border,#d1d5db);border-radius:10px;padding:.6rem;box-sizing:border-box;min-height:44px;font-size:16px;">' +
      '<p style="font-size:.72rem;color:var(--text-muted,#6b7280);margin:0;">Wie oft ein Member pro Tag eine KI-Eingabe machen darf. Sch\u00fctzt deine API-Kosten. Leer lassen = unbegrenzt. Empfehlung: 2\u20135.</p>' +
    '</div>'
  ) : '';

  self.showModal('\uD83D\uDCB0 Preis & Verkauf', (
    '<div style="display:flex;flex-direction:column;gap:.9rem;">' +
      '<label style="display:flex;align-items:center;gap:.6rem;font-size:.9rem;cursor:pointer;">' +
        '<input type="checkbox" id="gl-tp-paid" ' + (isPaid ? 'checked' : '') + ' style="width:20px;height:20px;flex-shrink:0;">' +
        '<span><strong>Kostenpflichtig</strong> \u2014 Member kaufen das Tool per Digistore24</span>' +
      '</label>' +
      '<div id="gl-tp-fields" style="display:' + (isPaid ? 'flex' : 'none') + ';flex-direction:column;gap:.75rem;padding:.85rem;background:var(--bg-card,#f9fafb);border-radius:12px;">' +
        '<div><label style="font-weight:600;font-size:.82rem;display:block;margin-bottom:.25rem;">Preis (€)</label>' +
          '<input type="text" inputmode="decimal" id="gl-tp-price" value="' + esc(price) + '" placeholder="z.B. 47,00" style="width:100%;border:1px solid var(--border,#d1d5db);border-radius:10px;padding:.6rem;box-sizing:border-box;min-height:44px;font-size:16px;"></div>' +
        '<div><label style="font-weight:600;font-size:.82rem;display:block;margin-bottom:.25rem;">Digistore24 Produkt-ID</label>' +
          '<input type="text" id="gl-tp-ds24" value="' + esc(dsId) + '" placeholder="z.B. 598945" style="width:100%;border:1px solid var(--border,#d1d5db);border-radius:10px;padding:.6rem;box-sizing:border-box;min-height:44px;font-size:16px;">' +
          '<p style="font-size:.72rem;color:var(--text-muted,#6b7280);margin:.35rem 0 0;">Die Produkt-ID aus deinem Digistore24-Produkt. Der Zugang wird nach dem Kauf automatisch per IPN freigeschaltet.</p></div>' +
      '</div>' +
      // v1.1: Punkte-Preis — unabhaengig vom DS24-Toggle.
      '<div style="display:flex;flex-direction:column;gap:.5rem;padding:.85rem;background:linear-gradient(135deg,#faf5ff,#eff6ff);border:1px solid #e9d5ff;border-radius:12px;">' +
        '<label style="font-weight:600;font-size:.85rem;display:flex;align-items:center;gap:.4rem;">\u2B50 Mit Punkten einl\u00f6sbar</label>' +
        '<input type="text" inputmode="numeric" id="gl-tp-points" value="' + esc(pts) + '" placeholder="z.B. 500 Punkte" style="width:100%;border:1px solid var(--border,#d1d5db);border-radius:10px;padding:.6rem;box-sizing:border-box;min-height:44px;font-size:16px;">' +
        '<p style="font-size:.72rem;color:var(--text-muted,#6b7280);margin:0;">Anzahl der Punkte, die ein Member zum Freischalten braucht. Leer lassen = nicht per Punkte einl\u00f6sbar. Funktioniert auch bei kostenlosen und bei DS24-Tools \u2014 der Member hat dann die Wahl.</p>' +
      '</div>' +
      limitBlock +
      '<button id="gl-tp-save" style="padding:.75rem;border-radius:10px;border:none;background:var(--primary,#6366f1);color:#fff;font-weight:600;cursor:pointer;min-height:48px;font-size:.95rem;">\u2705 Speichern</button>' +
    '</div>'
  ));

  var chk = document.getElementById('gl-tp-paid');
  var fields = document.getElementById('gl-tp-fields');
  chk.addEventListener('change', function () { fields.style.display = chk.checked ? 'flex' : 'none'; });

  document.getElementById('gl-tp-save').addEventListener('click', async function () {
    var btn = this;
    var paid = chk.checked;
    var payload = { is_paid: paid };
    if (paid) {
      var pRaw = (document.getElementById('gl-tp-price').value || '').replace(',', '.').trim();
      var pNum = parseFloat(pRaw);
      var ds = (document.getElementById('gl-tp-ds24').value || '').trim();
      if (!(pNum > 0)) { toast('Bitte einen Preis gr\u00f6\u00dfer 0 eingeben.', 'error'); return; }
      if (!ds) { toast('Bitte die Digistore24 Produkt-ID eingeben.', 'error'); return; }
      payload.price_eur = pNum;
      payload.digistore_product_id = ds;
    }
    // v1.1: Punkte-Preis immer mitschicken (0/leer => Backend setzt NULL).
    var ptsRaw = (document.getElementById('gl-tp-points').value || '').replace(/[^0-9]/g, '').trim();
    payload.points_price = ptsRaw ? parseInt(ptsRaw, 10) : 0;

    // v1.2: Tages-Limit mitschicken, wenn das Feld existiert (nur KI-Tools).
    var limEl = document.getElementById('gl-tp-limit');
    if (limEl) {
      var limRaw = (limEl.value || '').replace(/[^0-9]/g, '').trim();
      payload.daily_ai_limit = limRaw ? parseInt(limRaw, 10) : 0;
    }

    btn.disabled = true; btn.textContent = '\u23F3 Speichere...';
    try {
      await API.request('PUT', '/admin/tools/generated/' + id + '/pricing', payload);
      self.closeModal();
      var msg = paid ? 'Tool ist jetzt kostenpflichtig.' : 'Tool ist jetzt gratis.';
      if (payload.points_price > 0) msg += ' Punkte-Einl\u00f6sung: ' + payload.points_price + ' Punkte.';
      if (payload.daily_ai_limit > 0) msg += ' Limit: ' + payload.daily_ai_limit + '\u00d7/Tag.';
      toast(msg);
      if (self.loadTools) self.loadTools().then(function () { self.render(); });
    } catch (e) {
      btn.disabled = false; btn.textContent = '\u2705 Speichern';
      toast('Fehler beim Speichern.', 'error');
    }
  });
}

function patch() {
  if (typeof window.AdminToolGenerator === 'undefined' || !AdminToolGenerator.showPreview) {
    return setTimeout(patch, 200);
  }
  if (AdminToolGenerator.__glPricingPatched) return;
  AdminToolGenerator.__glPricingPatched = true;

  AdminToolGenerator.openPricing = openPricing;

  var origPreview = AdminToolGenerator.showPreview.bind(AdminToolGenerator);
  AdminToolGenerator.showPreview = function (data) {
    origPreview(data);
    setTimeout(function () {
      var modal = document.getElementById('tg-modal');
      if (!modal || modal.querySelector('.gl-tp-btn')) return;
      // An den Kurs-Button-Grid anhaengen
      var courseBtn = Array.prototype.find.call(
        modal.querySelectorAll('button'),
        function (b) { return (b.getAttribute('onclick') || '').indexOf('openLinkCourse') !== -1; }
      );
      if (!courseBtn) return;
      var b = document.createElement('button');
      b.className = 'gl-tp-btn';
      b.style.cssText = 'padding:.45rem;border-radius:8px;border:1px solid var(--border,#d1d5db);background:var(--bg-card,#fff);cursor:pointer;font-size:.85rem;';
      b.textContent = '\uD83D\uDCB0 Preis';
      b.addEventListener('click', function () { AdminToolGenerator.openPricing(data.id); });
      courseBtn.parentNode.appendChild(b);
    }, 130);
  };
}
patch();

})();
