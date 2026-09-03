/**
 * member-ar-style-patch.js v1.0 (03.09.2026)
 *
 * "Schreibstil"-Karte im Autoresponder: Copywriting-Framework (AIDA, PAS,
 * BAB, Story/HSO, 4U) + eigene Tonalitaet waehlen. Einmal gespeichert,
 * nutzen ALLE KI-Texter (Mail schreiben/Neu schreiben in Kampagnen,
 * Sequenz-Schritte, ganze KI-Serien, Betreff-Vorschlaege) den Stil
 * automatisch — Backend: GET/POST /member/autoresponder/style.
 *
 * Sichtbar als schwebender Knopf auf den Kampagnen- und Sequenz-Seiten;
 * oeffnet ein Vollbild-Blatt (mobile-first, Touch-Ziele >= 44px).
 * Additiv per Intervall-Waechter, gl-Prefix, fail-silent.
 */
(function () {
  'use strict';
  if (window.__glArStylePatch) return;
  window.__glArStylePatch = true;

  var loaded = null; // { style, frameworks } nach erstem Laden

  function onArPage() {
    var p = location.pathname;
    return p.indexOf('/autoresponder/kampagnen') === 0
        || p.indexOf('/autoresponder/sequenzen') === 0;
  }

  function toast(m, isErr) {
    try {
      if (typeof Toast !== 'undefined') { isErr ? Toast.error(m) : Toast.success(m); return; }
    } catch (e) {}
    alert(m);
  }

  function esc(s) {
    var d = document.createElement('span');
    d.textContent = s == null ? '' : String(s);
    return d.innerHTML.replace(/"/g, '&quot;');
  }

  // ── Einstiegs-Knopf ───────────────────────────────────────────────
  function mountEntry() {
    var b = document.getElementById('glArStyleEntry');
    if (!onArPage()) { if (b) b.remove(); return; }
    if (b) return;

    b = document.createElement('button');
    b.id = 'glArStyleEntry';
    b.type = 'button';
    b.textContent = '\u270D\uFE0F Schreibstil';
    b.style.cssText = 'position:fixed;left:16px;bottom:calc(78px + env(safe-area-inset-bottom));' +
      'z-index:8900;background:#111C33;color:#fff;border:0;border-radius:50px;' +
      'padding:12px 18px;font-size:14px;font-weight:800;cursor:pointer;min-height:44px;' +
      'box-shadow:0 8px 22px -8px rgba(17,28,51,.6)';
    b.addEventListener('click', openSheet);
    document.body.appendChild(b);
  }

  // ── Blatt ─────────────────────────────────────────────────────────
  function openSheet() {
    if (document.getElementById('glArStyleSheet')) return;
    var w = document.createElement('div');
    w.id = 'glArStyleSheet';
    w.style.cssText = 'position:fixed;inset:0;z-index:9400;background:#f4f4f5;overflow-y:auto;' +
      '-webkit-overflow-scrolling:touch;font-family:-apple-system,BlinkMacSystemFont,sans-serif';
    w.innerHTML =
      '<div style="position:sticky;top:0;background:#fff;border-bottom:1px solid #e5e7eb;' +
      'padding:14px 16px;display:flex;align-items:center;gap:12px;z-index:2">' +
        '<strong style="flex:1;font-size:16px;color:#111827">Schreibstil deiner Mails</strong>' +
        '<button id="glArStyleClose" style="border:0;background:#f3f4f6;border-radius:8px;' +
        'width:44px;height:44px;font-size:20px;cursor:pointer;color:#374151">&times;</button>' +
      '</div>' +
      '<div id="glArStyleBody" style="padding:16px;max-width:560px;margin:0 auto">' +
      '<p style="color:#9ca3af">L\u00e4dt \u2026</p></div>';
    document.body.appendChild(w);
    document.getElementById('glArStyleClose').addEventListener('click', function () { w.remove(); });

    load();
  }

  function load() {
    API.get('/member/autoresponder/style').then(function (res) {
      // API.request liefert data direkt zurueck.
      var d = res && res.frameworks ? res : (res && res.data ? res.data : null);
      if (!d || !d.frameworks) {
        body().innerHTML = '<p style="color:#991b1b">Der Stil konnte nicht geladen werden.</p>';
        return;
      }
      loaded = d;
      render();
    }).catch(function (e) {
      body().innerHTML = '<p style="color:#991b1b">' +
        esc((e && e.message) || 'Der Stil konnte nicht geladen werden.') + '</p>';
    });
  }

  function body() { return document.getElementById('glArStyleBody'); }

  function render() {
    var cur = (loaded.style && loaded.style.framework) || '';
    var tone = (loaded.style && loaded.style.tone) || '';

    var chips = '<button type="button" data-glfw="" style="' + chipCss(cur === '') + '">' +
      'Kein Framework<br><span style="font-weight:400;font-size:11.5px">Nur Tonalit\u00e4t</span></button>';
    (loaded.frameworks || []).forEach(function (f) {
      chips += '<button type="button" data-glfw="' + esc(f.key) + '" style="' + chipCss(cur === f.key) + '">' +
        esc(f.label) + '<br><span style="font-weight:400;font-size:11.5px">' + esc(f.desc) + '</span></button>';
    });

    body().innerHTML =
      '<div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:14px;margin-bottom:12px">' +
        '<label style="display:block;font-size:12px;font-weight:700;color:#374151;margin:0 0 8px">' +
        'Copywriting-Methode</label>' +
        '<div id="glArStyleChips" style="display:grid;grid-template-columns:1fr 1fr;gap:8px">' + chips + '</div>' +
      '</div>' +
      '<div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:14px;margin-bottom:12px">' +
        '<label style="display:block;font-size:12px;font-weight:700;color:#374151;margin:0 0 5px">' +
        'Eigene Tonalit\u00e4t (optional)</label>' +
        '<textarea id="glArStyleTone" rows="4" maxlength="400" placeholder="z.\u202FB. locker, duzen, ' +
        'kurze S\u00e4tze, keine Emojis, direkt auf den Punkt" style="width:100%;padding:11px;' +
        'border:1px solid #d1d5db;border-radius:9px;font-size:15px;box-sizing:border-box;' +
        'font-family:inherit;resize:vertical">' + esc(tone) + '</textarea>' +
        '<p style="font-size:12px;color:#6b7280;line-height:1.5;margin:8px 0 0">' +
        'Gilt automatisch f\u00fcr alle KI-Texter: Kampagnen-Mails, Sequenz-Schritte, ' +
        'ganze KI-Serien und Betreff-Vorschl\u00e4ge. Einmal speichern gen\u00fcgt.</p>' +
      '</div>' +
      '<button id="glArStyleSave" style="width:100%;background:#4f46e5;color:#fff;border:0;' +
      'border-radius:10px;padding:14px;font-size:15px;font-weight:700;cursor:pointer;min-height:48px">' +
      'Stil speichern</button>';

    var chipsEl = document.getElementById('glArStyleChips');
    chipsEl.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('[data-glfw]') : null;
      if (!b) return;
      loaded.style = loaded.style || {};
      loaded.style.framework = b.getAttribute('data-glfw') || '';
      // Tonalitaet aus dem Feld sichern, bevor neu gerendert wird.
      var ta = document.getElementById('glArStyleTone');
      if (ta) loaded.style.tone = ta.value;
      render();
    });

    document.getElementById('glArStyleSave').addEventListener('click', save);
  }

  function chipCss(active) {
    return 'min-height:52px;padding:9px 10px;border-radius:10px;font-size:13.5px;font-weight:700;' +
      'cursor:pointer;text-align:left;line-height:1.35;' +
      (active
        ? 'border:2px solid #4f46e5;background:#eef2ff;color:#3730a3'
        : 'border:1px solid #d1d5db;background:#fff;color:#374151');
  }

  function save() {
    var btn = document.getElementById('glArStyleSave');
    var ta = document.getElementById('glArStyleTone');
    if (!btn) return;
    btn.disabled = true;
    btn.textContent = 'Speichert \u2026';

    API.post('/member/autoresponder/style', {
      framework: (loaded.style && loaded.style.framework) || '',
      tone: ta ? ta.value : ''
    }).then(function () {
      toast('Schreibstil gespeichert \u2014 gilt ab jetzt f\u00fcr alle KI-Texte');
      var s = document.getElementById('glArStyleSheet');
      if (s) s.remove();
    }).catch(function (e) {
      toast((e && e.message) || 'Speichern fehlgeschlagen', true);
      btn.disabled = false;
      btn.textContent = 'Stil speichern';
    });
  }

  // SPA: Route wechselt ohne Reload -> beobachten (kein MutationObserver).
  setInterval(mountEntry, 1000);
  mountEntry();
})();
