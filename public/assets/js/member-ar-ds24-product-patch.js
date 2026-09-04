/**
 * member-ar-ds24-product-patch.js v1.0 (04.09.2026)
 *
 * Startelement "Kauf ueber Digistore24": statt einer blind zu tippenden
 * Produkt-ID eine AUSWAHL der eigenen Digistore24-Produkte — geladen ueber
 * die Digistore24-API des Kunden. Dazu im selben Blatt: Digistore24
 * verbinden (API-Schluessel + IPN-Passphrase) und die IPN-Adresse, die in
 * Digistore24 beim Produkt einzutragen ist. Ohne diese Adresse erfaehrt
 * die Kampagne nie von einem Kauf.
 *
 * WARUM EIN PATCH: member-ar-node-editor.js traegt alle Typen; hier wird
 * nur GLArNodeEditor.open fuer start_purchase umhuellt (Muster wie
 * member-ar-offer-node-patch.js). Eigene Stilklassen, weil die des
 * Editors erst beim ersten Oeffnen dort entstehen.
 *
 * SPEICHERFORMAT BLEIBT: config.product_id ('' = jeder Kauf). Zusaetzlich
 * config.product_name nur zur Anzeige — ArFlowRunnerService liest es nicht.
 *
 * Backend: MemberArDs24OwnController (/member/autoresponder/ds24-own).
 * Kein MutationObserver.
 */
(function () {
  'use strict';

  var EP = '/member/autoresponder/ds24-own';
  var esc = function (s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  };
  var toast = function (ok, m) {
    if (typeof Toast === 'undefined') return;
    ok ? Toast.success(m) : Toast.error(m);
  };

  function styles() {
    if (document.getElementById('gl-ards-styles')) return;
    var css =
      '.gl-ards-bg{position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:10070;' +
        'display:flex;align-items:center;justify-content:center;padding:20px 16px}' +
      '.gl-ards{background:#fff;width:100%;max-width:560px;border-radius:16px;max-height:84vh;' +
        'overflow-y:auto;box-shadow:0 18px 50px rgba(15,23,42,.28)}' +
      '.gl-ards-h{display:flex;align-items:center;justify-content:space-between;gap:8px;' +
        'padding:15px 18px 9px;position:sticky;top:0;background:#fff;z-index:2}' +
      '.gl-ards-h b{font-size:15px;color:#0f172a}' +
      '.gl-ards-x{background:none;border:0;font-size:22px;line-height:1;cursor:pointer;' +
        'color:#94a3b8;padding:0 4px;font-family:inherit}' +
      '.gl-ards-b{padding:0 18px 22px}' +
      '.gl-ards-lbl{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;' +
        'color:#94a3b8;margin:15px 0 7px}' +
      '.gl-ards-in,.gl-ards-sel{width:100%;box-sizing:border-box;padding:11px 12px;font-size:16px;' +
        'border:1px solid #e2e8f0;border-radius:9px;background:#fff;color:#1e293b;font-family:inherit}' +
      '.gl-ards-st{display:flex;align-items:center;justify-content:space-between;gap:10px;' +
        'padding:11px 12px;border-radius:11px;background:#F1F5F9;font-size:13px;color:#334155}' +
      '.gl-ards-st.on{background:#ECFDF5;color:#065F46}' +
      '.gl-ards-st button{border:0;background:#0f172a;color:#fff;border-radius:8px;padding:8px 12px;' +
        'font-size:12px;font-weight:700;cursor:pointer;font-family:inherit;min-height:36px;white-space:nowrap}' +
      '.gl-ards-form{display:none;margin-top:10px;padding:12px;border:1px dashed #cbd5e1;border-radius:11px}' +
      '.gl-ards-form.open{display:block}' +
      '.gl-ards-form .gl-ards-in{margin-bottom:8px}' +
      '.gl-ards-url{display:flex;gap:8px}.gl-ards-url .gl-ards-in{flex:1;min-width:0;font-size:12.5px}' +
      '.gl-ards-url button{flex:0 0 auto;border:1px solid #e2e8f0;background:#fff;border-radius:9px;' +
        'padding:0 14px;font-size:12.5px;font-weight:700;cursor:pointer;font-family:inherit;color:#0f172a}' +
      '.gl-ards-note{font-size:11.5px;color:#94a3b8;margin-top:9px;line-height:1.55}' +
      '.gl-ards-row{display:flex;gap:8px;margin-top:16px}' +
      '.gl-ards-row button{flex:1;padding:12px;border-radius:9px;font-size:13px;font-weight:700;' +
        'cursor:pointer;font-family:inherit;border:1px solid #e2e8f0;background:#fff;color:#64748b;min-height:44px}' +
      '.gl-ards-row button.pri{background:#0891B2;color:#fff;border-color:#0891B2}' +
      '.gl-ards-row button:disabled{opacity:.55;cursor:default}' +
      '@media(max-width:760px){.gl-ards-bg{align-items:flex-end;padding:0}' +
        '.gl-ards{border-radius:18px 18px 0 0;max-height:88vh}}' +
      'body.gl-ar-dark .gl-ards,body.gl-ar-dark .gl-ards-h{background:#111C33}' +
      'body.gl-ar-dark .gl-ards-h b{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-ards-in,body.gl-ar-dark .gl-ards-sel,body.gl-ar-dark .gl-ards-url button,' +
        'body.gl-ar-dark .gl-ards-row button{background:#0B1220;border-color:#1e2d4d;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-ards-st{background:#0B1220;color:#cbd5e1}' +
      'body.gl-ar-dark .gl-ards-row button.pri{background:#0891B2;border-color:#0891B2;color:#fff}';
    var s = document.createElement('style');
    s.id = 'gl-ards-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  var MAN = '__manual';

  function options(list, cur, curName) {
    var h = '<option value=""' + (cur ? '' : ' selected') + '>Jeder Kauf (alle Produkte)</option>';
    var known = false;
    (list || []).forEach(function (p) {
      if (p.product_id === cur) known = true;
      var price = (p.price != null) ? ' \u2013 ' + Number(p.price).toFixed(2).replace('.', ',') +
        '\u00a0' + esc(p.currency || 'EUR') + (p.is_subscription ? '/Abo' : '') : '';
      h += '<option value="' + esc(p.product_id) + '"' + (p.product_id === cur ? ' selected' : '') +
        '>' + esc(p.name) + price + ' (#' + esc(p.product_id) + ')</option>';
    });
    if (cur && !known) {
      h += '<option value="' + esc(cur) + '" selected>' + esc(curName || ('Produkt #' + cur)) +
        ' (#' + esc(cur) + ')</option>';
    }
    h += '<option value="' + MAN + '">Produkt-ID von Hand eingeben\u2026</option>';
    return h;
  }

  function statusHtml(st) {
    var on = !!(st && st.has_api_key);
    var pw = !!(st && st.has_ipn_password);
    var txt = on ? '\u25CF Digistore24 verbunden' + (pw ? '' : ' \u2013 IPN-Passphrase fehlt')
                 : '\u25CB Digistore24 nicht verbunden';
    return '<div class="gl-ards-st' + (on ? ' on' : '') + '"><span>' + txt + '</span>' +
      '<button type="button" id="gl-ards-tog">' + (on ? 'Zugang \u00e4ndern' : 'Verbinden') +
      '</button></div>';
  }

  function lastHtml(st) {
    if (!st || !st.last_ipn || !st.last_ipn.at) return 'Noch kein Kauf eingegangen.';
    return 'Letzter Eingang: ' + esc(st.last_ipn.at) + ' (' + esc(st.last_ipn.event || '') +
      (st.last_ipn.product_id ? ', #' + esc(st.last_ipn.product_id) : '') + ')';
  }

  function open(S, key) {
    styles();
    var n = S.node(key);
    if (!n) return;
    var c = n.config || {};
    var cur = String(c.product_id || '').trim();
    var hasEdge = !!S.edgeAt(n.key, 'out');

    var bg = document.createElement('div');
    bg.className = 'gl-ards-bg';
    bg.innerHTML = '<div class="gl-ards">' +
      '<div class="gl-ards-h"><b>Kauf \u00fcber Digistore24</b>' +
        '<button class="gl-ards-x" type="button">\u00d7</button></div>' +
      '<div class="gl-ards-b">' +
        '<div id="gl-ards-status" style="margin-top:6px">' +
          '<div class="gl-ards-st"><span>Verbindung wird gepr\u00fcft\u2026</span></div></div>' +
        '<div class="gl-ards-form" id="gl-ards-form">' +
          '<input class="gl-ards-in" id="gl-ards-key" placeholder="Digistore24 API-Schl\u00fcssel" ' +
            'autocomplete="off">' +
          '<input class="gl-ards-in" id="gl-ards-pw" placeholder="IPN-Passphrase (frei w\u00e4hlbar)" ' +
            'autocomplete="off">' +
          '<div class="gl-ards-note" style="margin-top:0">API-Schl\u00fcssel: Digistore24 \u2192 ' +
            'Einstellungen \u2192 Konto-Zugang \u2192 API-Schl\u00fcssel. Die Passphrase tr\u00e4gst du ' +
            'in Digistore24 bei der IPN-Verbindung ein \u2013 dieselbe wie hier.</div>' +
          '<div class="gl-ards-row" style="margin-top:10px">' +
            '<button type="button" class="pri" id="gl-ards-save">Speichern</button></div>' +
        '</div>' +
        '<div class="gl-ards-lbl">Produkt</div>' +
        '<select class="gl-ards-sel" id="gl-ards-sel">' + options([], cur, c.product_name) + '</select>' +
        '<input class="gl-ards-in" id="gl-ards-man" maxlength="40" placeholder="Produkt-ID, z.\u00a0B. 528000" ' +
          'style="display:none;margin-top:8px" value="' + esc(cur) + '">' +
        '<div class="gl-ards-note">Die Kampagne startet, sobald Digistore24 einen Kauf dieses ' +
          'Produkts meldet. Bei "Jeder Kauf" z\u00e4hlt jedes Produkt.</div>' +
        '<div class="gl-ards-lbl">IPN-Adresse (in Digistore24 eintragen)</div>' +
        '<div class="gl-ards-url"><input class="gl-ards-in" id="gl-ards-url" readonly value="">' +
          '<button type="button" id="gl-ards-copy">Kopieren</button></div>' +
        '<div class="gl-ards-note" id="gl-ards-last">Digistore24 \u2192 Einstellungen \u2192 ' +
          'Integrationen \u2192 IPN \u2192 "Generisches IPN": diese Adresse + Passphrase, ' +
          'Ereignisse "Zahlung" und "R\u00fcckerstattung".</div>' +
        '<div class="gl-ards-row">' +
          '<button type="button" data-x="1">Abbrechen</button>' +
          '<button type="button" class="pri" id="gl-ards-ok">\u00dcbernehmen</button></div>' +
        (hasEdge ? '<div class="gl-ards-row"><button type="button" id="gl-ards-cut">' +
          'Verbindung l\u00f6sen</button></div>' : '') +
      '</div></div>';
    document.body.appendChild(bg);

    var born = Date.now();
    bg.addEventListener('click', function (e) {
      if (Date.now() - born < 350) { e.stopImmediatePropagation(); e.preventDefault(); }
    }, true);

    var sel = bg.querySelector('#gl-ards-sel');
    var man = bg.querySelector('#gl-ards-man');
    var products = [];

    function syncManual() {
      man.style.display = (sel.value === MAN) ? '' : 'none';
      if (sel.value === MAN) man.focus();
    }
    sel.addEventListener('change', syncManual);

    async function loadStatus() {
      var st = null;
      try { st = await API.get(EP); } catch (e) { st = null; }
      if (!bg.parentNode) return;
      bg.querySelector('#gl-ards-status').innerHTML = statusHtml(st);
      bg.querySelector('#gl-ards-url').value = (st && st.ipn_url) || '';
      var last = bg.querySelector('#gl-ards-last');
      if (st && st.has_api_key) last.textContent = lastHtml(st);
      if (st && st.has_api_key) loadProducts();
      else if (cur) { sel.value = cur; }
      else { sel.value = MAN; syncManual(); }
      bg.querySelector('#gl-ards-form').classList.toggle('open', !(st && st.has_api_key));
    }

    async function loadProducts() {
      var r = null;
      try { r = await API.get(EP + '/products'); } catch (e) { r = null; }
      if (!bg.parentNode) return;
      products = (r && r.products) || [];
      var curV = sel.value === MAN ? MAN : (sel.value || cur);
      sel.innerHTML = options(products, curV === MAN ? cur : curV, c.product_name);
      if (curV === MAN) sel.value = MAN;
      syncManual();
      if (!products.length && !cur) toast(false, 'Keine Produkte gefunden \u2013 API-Schl\u00fcssel pr\u00fcfen.');
    }

    async function saveAccess() {
      var btn = bg.querySelector('#gl-ards-save');
      var body = { api_key: bg.querySelector('#gl-ards-key').value.trim(),
                   ipn_password: bg.querySelector('#gl-ards-pw').value.trim() };
      if (!body.api_key && !body.ipn_password) { toast(false, 'Bitte mindestens ein Feld ausf\u00fcllen.'); return; }
      btn.disabled = true;
      var r = null;
      try { r = await API.post(EP, body); } catch (e) { r = null; }
      btn.disabled = false;
      if (!r) return;
      toast(true, 'Digistore24-Zugang gespeichert.');
      bg.querySelector('#gl-ards-key').value = '';
      bg.querySelector('#gl-ards-pw').value = '';
      loadStatus();
    }

    bg.addEventListener('click', function (e) {
      var el = e.target;
      if (el === bg || (el.classList && el.classList.contains('gl-ards-x'))) { bg.remove(); return; }
      if (el.getAttribute && el.getAttribute('data-x')) { bg.remove(); return; }
      if (el.id === 'gl-ards-tog') { bg.querySelector('#gl-ards-form').classList.toggle('open'); return; }
      if (el.id === 'gl-ards-save') { saveAccess(); return; }
      if (el.id === 'gl-ards-copy') {
        var u = bg.querySelector('#gl-ards-url').value;
        if (!u) return;
        var done = function () { toast(true, 'IPN-Adresse kopiert.'); };
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(u).then(done).catch(function () { prompt('IPN-Adresse:', u); });
        } else { prompt('IPN-Adresse:', u); }
        return;
      }
      if (el.id === 'gl-ards-cut') { S.disconnect(n.key, 'out'); bg.remove(); S.draw(); return; }
      if (el.id === 'gl-ards-ok') {
        var pid = sel.value === MAN ? man.value.trim() : sel.value;
        pid = pid.replace(/[^0-9A-Za-z_-]/g, '').slice(0, 40);
        var name = '';
        products.forEach(function (p) { if (p.product_id === pid) name = p.name; });
        n.config = { product_id: pid, product_name: name || (pid === cur ? (c.product_name || '') : '') };
        S.markDirty();
        bg.remove();
        S.draw();
      }
    });

    loadStatus();
  }

  var wrapped = false;
  setInterval(function () {
    if (wrapped || !window.GLArNodeEditor || !window.GLArNodeEditor.open) return;
    wrapped = true;
    var orig = window.GLArNodeEditor.open;
    window.GLArNodeEditor.open = function (S, key) {
      try {
        var n = S && S.node ? S.node(key) : null;
        if (n && n.type === 'start_purchase' && typeof API !== 'undefined') { open(S, key); return; }
      } catch (e) { /* im Zweifel das Original */ }
      return orig.apply(this, arguments);
    };
  }, 700);
})();
