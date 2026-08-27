/**
 * member-ar-forms-list-patch.js v1.0 (27.08.2026)
 *
 * Ergaenzt die Liste unter /autoresponder/formulare um die Angaben und
 * Handgriffe, die dort bisher fehlten:
 *   - Anmeldequote je Formular (Anmeldungen / Aufrufe)
 *   - Datum der letzten Aenderung
 *   - Vorschau, Einbettcode und Duplizieren direkt in der Zeile
 *
 * WARUM DIREKT IN DER LISTE: der Einbettcode war nur ueber Formular
 * oeffnen -> scrollen -> "Einbetten" erreichbar. Das ist der haeufigste
 * Handgriff auf dem haertesten Weg. Vorschau und Kopie ebenso.
 *
 * WARUM ADDITIV: member-ar-form-builder.js zeichnet die Liste bei jeder
 * Aenderung neu (paint()). Ein Eingriff dort waere fuer eine reine
 * Ergaenzung zu viel Risiko. Abgleich per setInterval mit Waechter-
 * Merkmal (data-glx) — KEIN MutationObserver (CPU-Freeze).
 *
 * DUPLIZIEREN OHNE BACKEND: GET des Formulars, POST mit id 0. Die neue
 * Kopie steht bewusst auf Entwurf — sonst laegen zwei Live-Formulare
 * unter fast gleichem Namen auf der Seite des Kunden.
 *
 * OEFFNEN DER KOPIE: ein unsichtbarer Knopf mit data-open wird in den
 * Wurzelknoten gehaengt und geklickt. So uebernimmt der vorhandene
 * Handler des Builders — kein zweiter Ladeweg, keine doppelte Logik.
 *
 * VORSCHAU UND CODE NUR BEI "LIVE": /api/v1/ar/f/{id} liefert Entwuerfe
 * nicht aus (ArFormService::live). Ein Knopf, der eine leere Seite oeffnet,
 * ist schlimmer als ein abgeschalteter.
 *
 * ZEITEN: updated kommt als UTC aus MySQL. Ohne angehaengtes Z liest der
 * Browser Ortszeit und zeigt bis zu zwei Stunden daneben.
 *
 * Praefix gl-fxl- fuer alle eigenen Klassen.
 */
(function () {
  'use strict';

  var API_BASE = '/member/autoresponder/forms';

  function B() { return window.GLArFormBuilder || null; }
  function ok(m) { if (window.Toast && Toast.success) Toast.success(m); }
  function err(m) { if (window.Toast && Toast.error) Toast.error(m); }

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function styles() {
    if (document.getElementById('gl-fxl-styles')) return;
    var css =
      '.gl-fxl-act{display:flex;gap:7px;margin-top:11px;padding-top:10px;' +
        'border-top:1px solid var(--border,#eef2f7)}' +
      '.gl-fxl-b{flex:1;min-width:0;font-size:12px;font-weight:650;padding:9px 6px;' +
        'border-radius:9px;border:1px solid var(--border,#e2e8f0);background:var(--card-bg,#fff);' +
        'color:#0E7490;cursor:pointer;font-family:inherit;white-space:nowrap;' +
        'overflow:hidden;text-overflow:ellipsis}' +
      '.gl-fxl-b:disabled{opacity:.42;cursor:default;color:#94a3b8}' +
      '.gl-fxl-rate{font-weight:700;color:#0E7490}' +
      'body.gl-ar-dark .gl-fxl-act{border-top-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-fxl-b{background:#0B1220;border-color:#1e2d4d;color:#67E8F9}' +
      'body.gl-ar-dark .gl-fxl-rate{color:#67E8F9}';
    var s = document.createElement('style');
    s.id = 'gl-fxl-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function snippet(id) {
    var o = location.origin;
    return '<div id="glf-' + id + '"></div>\n' +
      '<' + 'script src="' + o + '/api/v1/ar/f/' + id + '" async><' + '/script>';
  }

  function when(raw) {
    if (!raw) return '';
    var d = new Date(String(raw).replace(' ', 'T') + 'Z');
    if (isNaN(d.getTime())) return '';
    return d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: '2-digit' });
  }

  function copy(btn, text) {
    var old = btn.textContent;
    function done() {
      btn.textContent = 'Kopiert';
      setTimeout(function () { btn.textContent = old; }, 1400);
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done).catch(function () { manual(text, done); });
    } else manual(text, done);
  }

  function manual(text, done) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.style.cssText = 'position:fixed;top:-2000px;opacity:0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); done(); } catch (e) { /* still */ }
    ta.remove();
  }

  /** Oeffnen ueber den vorhandenen Handler des Builders. */
  function openForm(id) {
    var root = document.getElementById('gl-fb-root');
    if (!root) return;
    var b = document.createElement('button');
    b.type = 'button';
    b.setAttribute('data-open', String(id));
    b.style.display = 'none';
    root.appendChild(b);
    b.click();
    b.remove();
  }

  async function dup(id) {
    try {
      var r = await API.get(API_BASE + '/' + id);
      var f = r && r.form;
      if (!f) throw new Error('leer');
      var s = await API.post(API_BASE, {
        id: 0,
        name: ((f.name || 'Formular') + ' (Kopie)').slice(0, 120),
        status: 'draft',
        fields: f.fields,
        design: f.design,
        settings: f.settings
      });
      var nid = s && s.form && s.form.id;
      ok('Kopie angelegt.');
      if (nid) openForm(nid);
    } catch (e) {
      err('Kopieren fehlgeschlagen.');
    }
  }

  function bind(root) {
    if (!root || root.__glFxlBound) return;
    root.__glFxlBound = true;
    root.addEventListener('click', function (e) {
      var b = e.target && e.target.closest && e.target.closest('[data-fxl]');
      if (!b) return;
      e.stopPropagation();
      e.preventDefault();
      var id = +b.getAttribute('data-fid');
      var a = b.getAttribute('data-fxl');
      if (a === 'prev') window.open(location.origin + '/api/v1/ar/form/' + id, '_blank');
      else if (a === 'emb') copy(b, snippet(id));
      else if (a === 'dup') dup(id);
    });
  }

  function bar(f) {
    var live = f.status === 'live';
    var t = live ? '' : ' title="Erst nach dem Veröffentlichen"';
    var d = live ? '' : ' disabled';
    return '<div class="gl-fxl-act">' +
      '<button class="gl-fxl-b" type="button" data-fxl="prev" data-fid="' + f.id + '"' + t + d +
        '>Vorschau</button>' +
      '<button class="gl-fxl-b" type="button" data-fxl="emb" data-fid="' + f.id + '"' + t + d +
        '>Code</button>' +
      '<button class="gl-fxl-b" type="button" data-fxl="dup" data-fid="' + f.id +
        '">Duplizieren</button>' +
      '</div>';
  }

  function meta(f) {
    var out = f.submits + ' Anmeldungen · ' + f.views + ' Aufrufe';
    if (f.views > 0) {
      out += ' · <span class="gl-fxl-rate">' +
        Math.round((f.submits / f.views) * 100) + ' %</span>';
    }
    var w = when(f.updated);
    if (w) out += ' · ' + esc(w);
    return out;
  }

  function sync() {
    var b = B();
    if (!b || !b.catalog || !b.current) return;
    if (b.current()) return;                 // Editor offen — nichts tun
    var root = document.getElementById('gl-fb-root');
    if (!root) return;

    var c = b.catalog();
    var forms = (c && c.forms) || [];
    if (!forms.length) return;

    styles();
    bind(root);

    var rows = root.querySelectorAll('.gl-fb-row[data-open]:not([data-glx])');
    for (var i = 0; i < rows.length; i++) {
      var row = rows[i];
      row.setAttribute('data-glx', '1');
      var id = +row.getAttribute('data-open');
      var f = null;
      for (var j = 0; j < forms.length; j++) {
        if (+forms[j].id === id) { f = forms[j]; break; }
      }
      if (!f) continue;

      var mt = row.querySelector('.gl-fb-mt');
      if (mt) mt.innerHTML = meta(f);

      var card = row.parentNode;
      if (card && !card.querySelector('.gl-fxl-act')) {
        row.insertAdjacentHTML('afterend', bar(f));
      }
    }
  }

  setInterval(sync, 500);
  sync();
})();
