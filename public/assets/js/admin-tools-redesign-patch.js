/**
 * admin-tools-redesign-patch.js v1.2.1
 * v1.2.1: FIX openPricing laedt Tool-Detail frisch (GET .../generated/{id} =>
 *       gt.*), da die Tool-Liste (index) points_price/daily_ai_limit NICHT
 *       mitliefert — sonst waeren die Felder im Modal immer leer.
 * v1.2: + Punkte-Einloesung (points_price) + Tages-Limit (daily_ai_limit) im
 *       Verkaufen-Modal. Dieses Modal ist die tatsaechlich sichtbare Version
 *       (ueberschreibt openPricing); die Felder muessen daher HIER liegen, nicht
 *       nur in admin-tools-pricing-patch.js. Punkte-Feld immer sichtbar
 *       (unabhaengig vom Verkauf-Toggle), Limit-Feld nur bei ki_powered.
 * v1.1: + Thank-You-URL (Danke-Seite /danke/tool/{id}) im Verkaufen-Modal
 *       mit Copy-Button — zum Eintragen als DS24 Thank-You-URL.
 * v1.0: Premium-Redesign fuer /admin/tools (AdminToolGenerator):
 * - Gradient-Hero mit Live-Stats
 * - Template-Cards mit Gradient-Icons
 * - Tool-Cards mit Sale-Badge, Aufrufe/Leads inline
 * - "Verkaufen"-Modal (Preis + DS24-Produkt-ID) -> PUT .../pricing
 * Additiver Patch: ueberschreibt nur Render-Methoden, Logik bleibt im Original.
 */
(function () {
'use strict';

function waitFor(cb) {
  if (typeof AdminToolGenerator === 'undefined') return setTimeout(function(){ waitFor(cb); }, 150);
  cb();
}

waitFor(function () {
  var TG = AdminToolGenerator;

  // ---------- Styles (gl- Prefix) ----------
  if (!document.getElementById('gl-tgr-style')) {
    var st = document.createElement('style');
    st.id = 'gl-tgr-style';
    st.textContent =
      '.gl-tgr{max-width:960px;margin:0 auto;padding:1rem;}' +
      '.gl-tgr-hero{background:linear-gradient(135deg,#0f172a,#312e81);border-radius:20px;padding:1.4rem 1.25rem;color:#fff;margin-bottom:1.1rem;position:relative;overflow:hidden;}' +
      '.gl-tgr-hero::after{content:"";position:absolute;top:-40px;right:-40px;width:180px;height:180px;border-radius:50%;background:radial-gradient(circle,rgba(139,92,246,.35),transparent 70%);}' +
      '.gl-tgr-hero h2{margin:0;font-size:1.3rem;color:#fff;}' +
      '.gl-tgr-hero p{margin:.3rem 0 0;font-size:.85rem;color:#c7d2fe;}' +
      '.gl-tgr-stats{display:flex;gap:.6rem;margin-top:1rem;flex-wrap:wrap;position:relative;z-index:1;}' +
      '.gl-tgr-stat{flex:1;min-width:88px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.14);border-radius:12px;padding:.6rem .5rem;text-align:center;backdrop-filter:blur(4px);}' +
      '.gl-tgr-stat b{display:block;font-size:1.15rem;}' +
      '.gl-tgr-stat span{font-size:.7rem;color:#c7d2fe;}' +
      '.gl-tgr-new{position:relative;z-index:1;margin-top:1rem;width:100%;padding:.75rem;border:none;border-radius:12px;background:linear-gradient(90deg,#8b5cf6,#6366f1);color:#fff;font-weight:700;font-size:.95rem;cursor:pointer;box-shadow:0 6px 18px rgba(99,102,241,.45);transition:transform .15s;}' +
      '.gl-tgr-new:active{transform:scale(.98);}' +
      '.gl-tgr-card{background:var(--bg-card,#fff);border:1px solid var(--border,#e5e7eb);border-radius:16px;padding:.9rem;margin-bottom:.6rem;transition:box-shadow .2s,transform .2s;}' +
      '.gl-tgr-card:hover{box-shadow:0 6px 20px rgba(0,0,0,.08);transform:translateY(-1px);}' +
      '.gl-tgr-badges{display:flex;gap:.35rem;flex-wrap:wrap;align-items:center;font-size:.72rem;color:var(--text-muted,#6b7280);}' +
      '.gl-tgr-badge{padding:2px 8px;border-radius:20px;font-weight:600;font-size:.7rem;}' +
      '.gl-tgr-sale{background:linear-gradient(90deg,#059669,#10b981);color:#fff;}' +
      '.gl-tgr-free{background:#f3f4f6;color:#6b7280;}' +
      '.gl-tgr-acts{display:flex;gap:.3rem;flex-shrink:0;}' +
      '.gl-tgr-ico{width:38px;height:38px;border-radius:10px;border:1px solid var(--border,#e5e7eb);background:var(--bg-card,#fff);cursor:pointer;font-size:.95rem;display:flex;align-items:center;justify-content:center;transition:background .15s;}' +
      '.gl-tgr-ico:hover{background:#f3f4f6;}' +
      '.gl-tgr-tpl{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:.6rem;}' +
      '.gl-tgr-tplc{background:var(--bg-card,#fff);border:1px solid var(--border,#e5e7eb);border-radius:14px;padding:.85rem;cursor:pointer;transition:box-shadow .2s,transform .2s;}' +
      '.gl-tgr-tplc:hover{box-shadow:0 6px 18px rgba(99,102,241,.15);transform:translateY(-2px);border-color:#c7d2fe;}' +
      '.gl-tgr-tplic{width:42px;height:42px;border-radius:11px;display:flex;align-items:center;justify-content:center;font-size:1.35rem;margin-bottom:.5rem;background:linear-gradient(135deg,#eef2ff,#e0e7ff);}' +
      '@media(max-width:640px){.gl-tgr{padding:.75rem;}.gl-tgr-tpl{grid-template-columns:repeat(2,1fr);}}';
    document.head.appendChild(st);
  }

  // ---------- Render Overrides ----------
  TG.render = function (app) {
    if (!app) app = document.getElementById('page-content');
    if (!app) return;
    var s = { total: this.tools.length, views: 0, leads: 0, sales: 0 };
    this.tools.forEach(function (t) {
      s.views += (t.views || 0); s.leads += (t.leads_captured || 0);
      if (t.is_paid == 1) s.sales++;
    });
    app.innerHTML =
      '<div class="gl-tgr">' +
        '<div class="gl-tgr-hero">' +
          '<h2>\uD83D\uDEE0\uFE0F Software-Tools</h2>' +
          '<p>KI-generierte Mini-Apps \u2014 erstellen, teilen &amp; \u00fcber Digistore24 verkaufen</p>' +
          '<div class="gl-tgr-stats">' +
            '<div class="gl-tgr-stat"><b>' + s.total + '</b><span>Tools</span></div>' +
            '<div class="gl-tgr-stat"><b>' + s.views + '</b><span>Aufrufe</span></div>' +
            '<div class="gl-tgr-stat"><b>' + s.leads + '</b><span>Leads</span></div>' +
            '<div class="gl-tgr-stat"><b>' + s.sales + '</b><span>Im Verkauf</span></div>' +
          '</div>' +
          '<button class="gl-tgr-new" onclick="AdminToolGenerator.openCreate()">\u2728 Neues Tool mit KI erstellen</button>' +
        '</div>' +
        '<div id="tg-list">' + (this.tools.length ? this.renderList() : this.renderEmptyHint()) + '</div>' +
        this.renderTemplates() +
      '</div>';
  };

  TG.renderEmptyHint = function () {
    return '<div style="text-align:center;padding:2rem 1rem;background:var(--bg-card,#f9fafb);border:1px dashed var(--border,#d1d5db);border-radius:16px;margin-bottom:1rem;">' +
      '<div style="font-size:2.4rem;margin-bottom:.6rem;">\uD83D\uDE80</div>' +
      '<h3 style="margin:0 0 .4rem;font-size:1rem;">Erstelle dein erstes Tool</h3>' +
      '<p style="color:var(--text-muted,#6b7280);margin:0;font-size:.85rem;">W\u00e4hle unten eine Vorlage oder beschreibe dein Tool frei \u2014 die KI baut es in Sekunden.</p></div>';
  };

  TG.renderTemplates = function () {
    return '<div style="margin-top:1.4rem;">' +
      '<h3 style="font-size:.95rem;margin:0 0 .7rem;">\uD83D\uDCA1 Vorlagen zum Starten</h3>' +
      '<div class="gl-tgr-tpl">' +
      this.templates.map(function (t, i) {
        return '<div class="gl-tgr-tplc" onclick="AdminToolGenerator.useTemplate(' + i + ')">' +
          '<div class="gl-tgr-tplic">' + t.icon + '</div>' +
          '<div style="font-weight:600;font-size:.85rem;line-height:1.25;">' + TG.esc(t.title) + '</div>' +
          '<div style="font-size:.72rem;color:var(--text-muted,#6b7280);margin-top:.2rem;text-transform:capitalize;">' + TG.esc(t.cat) + '</div></div>';
      }).join('') + '</div></div>';
  };

  TG.renderList = function () {
    var self = this;
    return this.tools.map(function (t) {
      var course = t.course_title ? '<span class="gl-tgr-badge" style="background:#dbeafe;color:#1d4ed8;">\uD83C\uDF93 ' + self.esc(t.course_title) + '</span>' : '';
      var space = t.space_name ? '<span class="gl-tgr-badge" style="background:#ede9fe;color:#6d28d9;">\uD83D\uDCC2 ' + self.esc(t.space_name) + '</span>' : '';
      var ki = t.tool_type === 'ki_powered' ? '<span class="gl-tgr-badge" style="background:#fef3c7;color:#92400e;">\uD83E\uDDE0 KI</span>' : '';
      var sale = (t.is_paid == 1)
        ? '<span class="gl-tgr-badge gl-tgr-sale">\uD83D\uDCB6 ' + Number(t.price_eur || 0).toFixed(2).replace('.', ',') + ' \u20AC</span>'
        : '<span class="gl-tgr-badge gl-tgr-free">Gratis</span>';
      var ptsBadge = (t.points_price && Number(t.points_price) > 0)
        ? '<span class="gl-tgr-badge" style="background:#f3e8ff;color:#7c3aed;">\u2B50 ' + Number(t.points_price) + ' Pkt</span>' : '';
      return '<div class="gl-tgr-card">' +
        '<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:.5rem;">' +
          '<div style="flex:1;min-width:0;">' +
            '<h4 style="margin:0 0 .35rem;font-size:.92rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">' + self.esc((t.title || '').substring(0, 60)) + '</h4>' +
            '<div class="gl-tgr-badges">' + sale + ptsBadge + course + space + ki +
              '<span>\u00B7 ' + new Date(t.created_at).toLocaleDateString('de-DE') + '</span>' +
              (t.views ? '<span>\u00B7 \uD83D\uDC41\uFE0F ' + t.views + '</span>' : '') +
              (t.leads_captured ? '<span>\u00B7 \uD83C\uDFAF ' + t.leads_captured + '</span>' : '') +
            '</div>' +
          '</div>' +
          '<div class="gl-tgr-acts">' +
            '<button class="gl-tgr-ico" title="Vorschau" onclick="AdminToolGenerator.preview(' + t.id + ')">\uD83D\uDC41\uFE0F</button>' +
            '<button class="gl-tgr-ico" title="Verkaufen" onclick="AdminToolGenerator.openPricing(' + t.id + ')">\uD83D\uDCB6</button>' +
            '<button class="gl-tgr-ico" title="Einbetten" onclick="AdminToolGenerator.showEmbed(' + t.id + ')">\uD83D\uDD17</button>' +
            '<button class="gl-tgr-ico" title="L\u00f6schen" style="color:#ef4444;border-color:#fecaca;" onclick="AdminToolGenerator.deleteTool(' + t.id + ')">\uD83D\uDDD1\uFE0F</button>' +
          '</div>' +
        '</div>' +
      '</div>';
    }).join('');
  };

  // ---------- Verkaufen-Modal ----------
  // v1.2.1: Detaildaten frisch laden — die Tool-Liste (index) liefert
  // points_price/daily_ai_limit NICHT mit, der Detail-Endpoint (gt.*) schon.
  TG.openPricing = async function (id) {
    var t = this.tools.find(function (x) { return x.id == id; }) || {};
    try {
      var d = await API.get('/admin/tools/generated/' + id);
      if (d && d.tool) t = d.tool;
    } catch (e) { /* Fallback: Listen-Daten */ }
    var paid = t.is_paid == 1;
    var isKi = t.tool_type === 'ki_powered';
    var pts = (t.points_price != null && Number(t.points_price) > 0) ? String(t.points_price) : '';
    var lim = (t.daily_ai_limit != null && Number(t.daily_ai_limit) > 0) ? String(t.daily_ai_limit) : '';
    var thanksUrl = location.origin + '/danke/tool/' + id;

    var limitBlock = isKi ? (
      '<div style="display:flex;flex-direction:column;gap:.4rem;padding:.8rem;background:linear-gradient(135deg,#fff7ed,#fef2f2);border:1px solid #fed7aa;border-radius:12px;">' +
        '<label style="font-weight:600;font-size:.85rem;">\u23F1\uFE0F KI-Nutzung pro Tag begrenzen</label>' +
        '<input id="tg-daily-limit" type="text" inputmode="numeric" value="' + this.esc(lim) + '" placeholder="z.B. 3 (leer = unbegrenzt)" style="width:100%;border:1px solid var(--border,#d1d5db);border-radius:10px;padding:.6rem;box-sizing:border-box;min-height:44px;font-size:16px;">' +
        '<p style="font-size:.72rem;color:var(--text-muted,#6b7280);margin:0;">Wie oft ein Member pro Tag eine KI-Eingabe machen darf. Sch\u00fctzt deine API-Kosten. Empfehlung: 2\u20135.</p>' +
      '</div>'
    ) : '';

    this.showModal('\uD83D\uDCB6 Tool verkaufen', 
      '<div style="display:flex;flex-direction:column;gap:.85rem;">' +
        '<p style="margin:0;font-size:.82rem;color:var(--text-muted,#6b7280);">Kostenpflichtige Tools zeigen Membern eine Paywall und werden \u00fcber Digistore24 abgerechnet. Als IPN-URL in DS24: <code style="font-size:.75rem;">https://glulando.de/api/webhooks/digistore</code></p>' +
        '<label style="display:flex;align-items:center;gap:.5rem;font-weight:600;font-size:.9rem;cursor:pointer;">' +
          '<input type="checkbox" id="tg-price-on" ' + (paid ? 'checked' : '') + ' style="width:18px;height:18px;"> Tool kostenpflichtig anbieten (Digistore24)</label>' +
        '<div id="tg-price-fields" style="display:' + (paid ? 'flex' : 'none') + ';flex-direction:column;gap:.75rem;">' +
          '<div><label style="font-weight:600;font-size:.85rem;display:block;margin-bottom:.25rem;">Preis (EUR)</label>' +
          '<input id="tg-price-eur" type="number" step="0.01" min="1" value="' + (t.price_eur || '') + '" placeholder="z.B. 27.00" style="width:100%;border:1px solid var(--border,#d1d5db);border-radius:10px;padding:.6rem;box-sizing:border-box;"></div>' +
          '<div><label style="font-weight:600;font-size:.85rem;display:block;margin-bottom:.25rem;">Digistore24 Produkt-ID</label>' +
          '<input id="tg-price-ds24" value="' + this.esc(t.digistore_product_id || '') + '" placeholder="z.B. 598945" style="width:100%;border:1px solid var(--border,#d1d5db);border-radius:10px;padding:.6rem;box-sizing:border-box;">' +
          '<p style="font-size:.75rem;color:var(--text-muted,#6b7280);margin:.3rem 0 0;">Produkt in DS24 mit demselben Preis anlegen.</p></div>' +
          '<div><label style="font-weight:600;font-size:.85rem;display:block;margin-bottom:.25rem;">Danke-Seite (als Thank-You-URL in DS24 eintragen)</label>' +
          '<div style="display:flex;gap:.3rem;"><input id="tg-thanks-url" value="' + this.esc(thanksUrl) + '" readonly style="flex:1;border:1px solid var(--border,#d1d5db);border-radius:8px;padding:.5rem .6rem;font-size:.78rem;box-sizing:border-box;">' +
          '<button type="button" onclick="AdminToolGenerator.copyField(\'tg-thanks-url\',\'Danke-URL kopiert!\')" style="padding:.4rem .8rem;border-radius:8px;border:1px solid var(--border,#d1d5db);background:var(--bg-card,#fff);cursor:pointer;min-height:44px;">\uD83D\uDCCB</button></div>' +
          '<p style="font-size:.75rem;color:var(--text-muted,#6b7280);margin:.3rem 0 0;">Mit DS24-Abbuchungshinweis + direktem Community-Zugang zum Tool.</p></div>' +
        '</div>' +
        // v1.2: Punkte-Einloesung — immer sichtbar, unabhaengig vom DS24-Toggle.
        '<div style="display:flex;flex-direction:column;gap:.4rem;padding:.8rem;background:linear-gradient(135deg,#faf5ff,#eff6ff);border:1px solid #e9d5ff;border-radius:12px;">' +
          '<label style="font-weight:600;font-size:.85rem;">\u2B50 Mit Punkten einl\u00f6sbar</label>' +
          '<input id="tg-points-price" type="text" inputmode="numeric" value="' + this.esc(pts) + '" placeholder="z.B. 500 (leer = aus)" style="width:100%;border:1px solid var(--border,#d1d5db);border-radius:10px;padding:.6rem;box-sizing:border-box;min-height:44px;font-size:16px;">' +
          '<p style="font-size:.72rem;color:var(--text-muted,#6b7280);margin:0;">Punkte, die ein Member zum Freischalten braucht. Funktioniert auch bei gratis &amp; DS24-Tools \u2014 der Member hat dann die Wahl. Leer = nicht per Punkte einl\u00f6sbar.</p>' +
        '</div>' +
        limitBlock +
        '<button id="tg-price-save" onclick="AdminToolGenerator.submitPricing(' + id + ')" style="padding:.7rem;border-radius:10px;border:none;background:linear-gradient(90deg,#059669,#10b981);color:#fff;font-weight:700;cursor:pointer;font-size:.95rem;">\u2705 Speichern</button>' +
      '</div>');
    var chk = document.getElementById('tg-price-on');
    if (chk) chk.addEventListener('change', function () {
      var f = document.getElementById('tg-price-fields');
      if (f) f.style.display = chk.checked ? 'flex' : 'none';
    });
  };

  TG.submitPricing = function (id) {
    var self = this;
    var on = document.getElementById('tg-price-on');
    var isPaid = !!(on && on.checked);
    var price = parseFloat(document.getElementById('tg-price-eur')?.value || '0');
    var ds24 = (document.getElementById('tg-price-ds24')?.value || '').trim();
    if (isPaid && (!price || price <= 0)) return this.toast('Bitte Preis angeben.', 'error');
    if (isPaid && !ds24) return this.toast('Bitte DS24 Produkt-ID angeben.', 'error');

    // v1.2: Punkte-Preis + Tages-Limit einsammeln (leer/0 => Backend NULL).
    var ptsRaw = (document.getElementById('tg-points-price')?.value || '').replace(/[^0-9]/g, '').trim();
    var pointsPrice = ptsRaw ? parseInt(ptsRaw, 10) : 0;
    var payload = {
      is_paid: isPaid ? 1 : 0,
      price_eur: isPaid ? price : null,
      digistore_product_id: isPaid ? ds24 : '',
      points_price: pointsPrice
    };
    var limEl = document.getElementById('tg-daily-limit');
    if (limEl) {
      var limRaw = (limEl.value || '').replace(/[^0-9]/g, '').trim();
      payload.daily_ai_limit = limRaw ? parseInt(limRaw, 10) : 0;
    }

    var btn = document.getElementById('tg-price-save');
    if (btn) { btn.disabled = true; btn.textContent = '\u23F3 Speichert...'; }
    API.request('PUT', '/admin/tools/generated/' + id + '/pricing', payload).then(function (r) {
      if (r && r.error) { self.toast(r.message || 'Fehler.', 'error'); if (btn) { btn.disabled = false; btn.textContent = '\u2705 Speichern'; } return; }
      self.closeModal();
      var msg = isPaid ? 'Tool ist jetzt im Verkauf! \uD83D\uDCB6' : 'Gespeichert.';
      if (pointsPrice > 0) msg += ' \u2B50 ' + pointsPrice + ' Punkte.';
      if (payload.daily_ai_limit > 0) msg += ' \u23F1\uFE0F ' + payload.daily_ai_limit + '\u00d7/Tag.';
      self.toast(msg);
      self.loadTools().then(function () { self.render(); });
    }).catch(function () {
      self.toast('Netzwerkfehler.', 'error');
      if (btn) { btn.disabled = false; btn.textContent = '\u2705 Speichern'; }
    });
  };
});
})();
