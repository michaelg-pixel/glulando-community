/**
 * member-diary-nutrition-patch.js v1.1 (31.07.2026)
 * Ernaehrungs-Journal im Erfolgs-Tagebuch. Additiv: haengt eine eigene Karte
 * unter die Check-in-Karte, member-diary.js bleibt unveraendert.
 *
 * Ablauf:
 *  1) Ohne Einwilligung -> Teaser-Karte + Bottom-Sheet mit Art.9-Aufklaerung.
 *  2) Mit Einwilligung  -> 4 Mahlzeiten-Felder + Wasser-Stepper, Speichern
 *     ueber POST /nutrition/entry (schreibt in den heutigen Tagebuch-Eintrag).
 *  3) KI-Wochenanalyse (GET /nutrition/week) mit KI-Badge (EU AI Act Art. 50).
 *  4) Widerruf + Loeschen (Art. 17) ueber POST /nutrition/consent {accept:false}.
 *
 * v1.1: hoert auf 'gl:consent-changed' (member-diary-consent-patch v1.6) und
 *       rendert die Karte sofort neu — ein Widerruf ueber die Datenschutz-Karte
 *       wirkt damit ohne Reload (Art. 7 Abs. 3 DSGVO).
 *
 * Backend: NutritionController v1.0. Fail-silent — bricht das Tagebuch nie.
 */
(function () {
  'use strict';

  var S = { consent: null, meals: null, water: null, loaded: false, busy: false };

  function esc(s) {
    var d = document.createElement('div');
    d.textContent = String(s == null ? '' : s);
    return d.innerHTML;
  }

  function css() {
    if (document.getElementById('gl-dyn-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-dyn-css';
    s.textContent =
      '.gl-dyn-card{background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:16px;margin-bottom:12px}' +
      '.gl-dyn-h{font-size:14px;font-weight:800;color:#1e293b;display:flex;align-items:center;gap:7px;margin-bottom:4px}' +
      '.gl-dyn-sub{font-size:12px;color:#64748b;line-height:1.5;margin-bottom:10px}' +
      '.gl-dyn-lbl{display:block;font-size:12.5px;font-weight:700;color:#334155;margin:10px 0 5px}' +
      '.gl-dyn-in{width:100%;min-height:44px;padding:10px 12px;border:1px solid #e2e8f0;border-radius:12px;' +
        'font-size:15px;box-sizing:border-box;font-family:inherit;background:#fff;color:#1e293b}' +
      '.gl-dyn-in:focus{outline:none;border-color:#00a884}' +
      '.gl-dyn-water{display:flex;align-items:center;gap:10px;margin-top:6px}' +
      '.gl-dyn-wbtn{min-width:44px;min-height:44px;border:1px solid #e2e8f0;background:#fff;border-radius:12px;' +
        'font-size:19px;font-weight:800;color:#0369a1;cursor:pointer;font-family:inherit}' +
      '.gl-dyn-wval{flex:1;text-align:center;font-size:15px;font-weight:800;color:#0369a1}' +
      '.gl-dyn-btn{display:block;width:100%;min-height:48px;border:0;border-radius:12px;background:#00a884;color:#fff;' +
        'font-weight:800;font-size:15.5px;cursor:pointer;font-family:inherit;margin-top:14px}' +
      '.gl-dyn-btn:disabled{opacity:.55}' +
      '.gl-dyn-ghost{background:transparent;color:#475569;border:1px solid #e2e8f0;font-weight:600;min-height:44px;font-size:13.5px}' +
      '.gl-dyn-link{background:none;border:0;color:#94a3b8;font-size:11.5px;font-weight:600;cursor:pointer;' +
        'font-family:inherit;padding:8px 4px;min-height:36px}' +
      '.gl-dyn-ai{background:#f0fdf6;border:1px solid #bbf7d0;border-radius:14px;padding:14px;margin-top:12px;' +
        'font-size:13.5px;line-height:1.55;color:#166534;white-space:pre-wrap}' +
      '.gl-dyn-badge{display:inline-block;font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.4px;' +
        'background:#dcfce7;color:#15803d;padding:2px 8px;border-radius:6px;margin-bottom:6px}' +
      '.gl-dyn-foot{display:flex;justify-content:space-between;align-items:center;margin-top:6px}' +
      /* Bottom-Sheet */
      '.gl-dyn-ov{position:fixed;inset:0;z-index:100060;background:rgba(15,23,42,.55);display:flex;align-items:flex-end;justify-content:center}' +
      '.gl-dyn-sheet{background:#fff;border-radius:20px 20px 0 0;padding:22px 18px calc(18px + env(safe-area-inset-bottom));' +
        'width:100%;max-width:560px;max-height:88vh;overflow-y:auto;animation:gl-dyn-up .28s ease}' +
      '@keyframes gl-dyn-up{from{transform:translateY(100%)}to{transform:translateY(0)}}' +
      '.gl-dyn-sheet h3{font-size:17px;font-weight:900;color:#0f172a;margin:0 0 8px}' +
      '.gl-dyn-sheet p{font-size:13px;line-height:1.6;color:#475569;margin:0 0 10px}' +
      '.gl-dyn-sheet ul{margin:0 0 12px;padding-left:18px}' +
      '.gl-dyn-sheet li{font-size:12.5px;line-height:1.6;color:#475569;margin-bottom:6px}' +
      '@media(min-width:560px){.gl-dyn-ov{align-items:center}.gl-dyn-sheet{border-radius:20px}}';
    document.head.appendChild(s);
  }

  /* ── Einwilligungs-Sheet ── */
  function openConsent() {
    css();
    var ov = document.createElement('div');
    ov.className = 'gl-dyn-ov';
    ov.innerHTML =
      '<div class="gl-dyn-sheet">' +
        '<h3>\uD83E\uDD57 Dein Ern\u00e4hrungs-Journal</h3>' +
        '<p>Notiere kurz, was du gegessen hast. Zusammen mit Energie, Schlaf und Stimmung ' +
          'erkennen wir Muster \u2014 zum Beispiel, wie sich dein Fr\u00fchst\u00fcck auf deinen Tag auswirkt.</p>' +
        '<ul>' +
          '<li>Angaben zur Ern\u00e4hrung z\u00e4hlen rechtlich zu den <b>Gesundheitsdaten</b> (Art.\u00a09 DSGVO). ' +
            'Wir verarbeiten sie nur mit deiner ausdr\u00fccklichen Einwilligung.</li>' +
          '<li>Deine Eintr\u00e4ge sind <b>privat</b> und f\u00fcr andere Mitglieder nicht sichtbar.</li>' +
          '<li>F\u00fcr die Wochenanalyse werden deine Eintr\u00e4ge an unseren KI-Dienstleister \u00fcbermittelt.</li>' +
          '<li>Du kannst <b>jederzeit widerrufen</b> \u2014 deine Ern\u00e4hrungsdaten werden dann sofort gel\u00f6scht.</li>' +
          '<li>Es gibt <b>keine Kalorienz\u00e4hlung</b> und keine Bewertung deines Essens.</li>' +
        '</ul>' +
        '<p style="font-size:11.5px;color:#94a3b8">Mehr dazu in der ' +
          '<a href="/legal/datenschutz" target="_blank" rel="noopener" style="color:#00a884">Datenschutzerkl\u00e4rung</a>.</p>' +
        '<button class="gl-dyn-btn" id="gl-dyn-ok">Einverstanden \u2014 Journal aktivieren</button>' +
        '<button class="gl-dyn-btn gl-dyn-ghost" id="gl-dyn-no">Jetzt nicht</button>' +
      '</div>';
    document.body.appendChild(ov);

    var close = function () { ov.remove(); };
    ov.querySelector('#gl-dyn-no').onclick = close;
    ov.addEventListener('click', function (e) { if (e.target === ov) close(); });
    ov.querySelector('#gl-dyn-ok').onclick = async function () {
      var b = this; b.disabled = true; b.textContent = 'Speichert \u2026';
      try {
        await API.post('/nutrition/consent', { accept: true });
        S.consent = true;
        close();
        render(true);
        if (typeof Toast !== 'undefined') Toast.success('Ern\u00e4hrungs-Journal aktiviert.');
      } catch (e) {
        b.disabled = false; b.textContent = 'Einverstanden \u2014 Journal aktivieren';
        if (typeof Toast !== 'undefined') Toast.error('Konnte nicht gespeichert werden.');
      }
    };
  }

  /* ── Karten-Inhalt ── */
  function lockedHtml() {
    return '<div class="gl-dyn-h">\uD83E\uDD57 Ern\u00e4hrungs-Journal</div>' +
      '<div class="gl-dyn-sub">Halte fest, was du isst \u2014 wir zeigen dir w\u00f6chentlich, ' +
        'welche Muster zwischen Essen, Energie und Schlaf sichtbar werden. Keine Kalorien, keine Bewertung.</div>' +
      '<button class="gl-dyn-btn gl-dyn-ghost" id="gl-dyn-start">Journal aktivieren</button>';
  }

  function field(id, label, val, ph) {
    return '<label class="gl-dyn-lbl">' + label + '</label>' +
      '<input class="gl-dyn-in" id="' + id + '" maxlength="500" placeholder="' + esc(ph) + '" value="' + esc(val || '') + '">';
  }

  function openHtml() {
    var m = S.meals || {};
    var w = S.water != null ? S.water : 0;
    return '<div class="gl-dyn-h">\uD83E\uDD57 Ern\u00e4hrungs-Journal</div>' +
      '<div class="gl-dyn-sub">Stichworte reichen v\u00f6llig \u2014 niemand sieht das au\u00dfer dir.</div>' +
      field('gl-dyn-b', '\uD83C\uDF05 Fr\u00fchst\u00fcck', m.b, 'z.B. Haferflocken mit Beeren') +
      field('gl-dyn-l', '\u2600\uFE0F Mittag', m.l, 'z.B. Salat mit H\u00e4hnchen') +
      field('gl-dyn-d', '\uD83C\uDF19 Abend', m.d, 'z.B. Brot mit K\u00e4se') +
      field('gl-dyn-s', '\uD83C\uDF6A Zwischendurch', m.s, 'Snacks, Getr\u00e4nke, Naschen \u2026') +
      '<label class="gl-dyn-lbl">\uD83D\uDCA7 Wasser heute</label>' +
      '<div class="gl-dyn-water">' +
        '<button class="gl-dyn-wbtn" id="gl-dyn-wm" aria-label="weniger">\u2212</button>' +
        '<span class="gl-dyn-wval" id="gl-dyn-wv">' + w + ' ml</span>' +
        '<button class="gl-dyn-wbtn" id="gl-dyn-wp" aria-label="mehr">+</button>' +
      '</div>' +
      '<button class="gl-dyn-btn" id="gl-dyn-save">Eintrag speichern</button>' +
      '<div id="gl-dyn-ai"></div>' +
      '<div class="gl-dyn-foot">' +
        '<button class="gl-dyn-link" id="gl-dyn-week">\uD83D\uDCCA Wochenanalyse</button>' +
        '<button class="gl-dyn-link" id="gl-dyn-del">Daten l\u00f6schen</button>' +
      '</div>';
  }

  function bind() {
    var el = function (id) { return document.getElementById(id); };

    if (el('gl-dyn-start')) { el('gl-dyn-start').onclick = openConsent; return; }
    if (!el('gl-dyn-save')) return;

    var setW = function (v) {
      S.water = Math.max(0, Math.min(10000, v));
      el('gl-dyn-wv').textContent = S.water + ' ml';
    };
    el('gl-dyn-wm').onclick = function () { setW((S.water || 0) - 250); };
    el('gl-dyn-wp').onclick = function () { setW((S.water || 0) + 250); };

    el('gl-dyn-save').onclick = async function () {
      if (S.busy) return;
      S.busy = true;
      var b = this; b.disabled = true; b.textContent = 'Speichert \u2026';
      try {
        await API.post('/nutrition/entry', {
          meals: {
            b: el('gl-dyn-b').value, l: el('gl-dyn-l').value,
            d: el('gl-dyn-d').value, s: el('gl-dyn-s').value
          },
          water_ml: S.water || 0
        });
        if (typeof Toast !== 'undefined') Toast.success('Gespeichert.');
        b.textContent = 'Eintrag aktualisieren';
      } catch (e) {
        if (typeof Toast !== 'undefined') Toast.error((e && e.message) || 'Speichern fehlgeschlagen');
        b.textContent = 'Eintrag speichern';
      }
      b.disabled = false; S.busy = false;
    };

    el('gl-dyn-week').onclick = async function () {
      var box = el('gl-dyn-ai');
      box.innerHTML = '<div class="gl-dyn-ai"><span class="gl-dyn-badge">\uD83E\uDD16 KI</span>Analyse wird erstellt \u2026</div>';
      try {
        var r = await API.get('/nutrition/week');
        box.innerHTML = '<div class="gl-dyn-ai"><span class="gl-dyn-badge">\uD83E\uDD16 KI-Analyse</span>' +
          esc((r && r.analysis) || (r && r.message) || 'Noch nicht genug Eintr\u00e4ge.') + '</div>';
      } catch (e) {
        box.innerHTML = '<div class="gl-dyn-ai">Analyse konnte nicht geladen werden.</div>';
      }
    };

    el('gl-dyn-del').onclick = async function () {
      if (!confirm('Alle deine Ern\u00e4hrungsdaten l\u00f6schen und die Einwilligung widerrufen?\n\nDein Erfolgs-Tagebuch bleibt vollst\u00e4ndig erhalten.')) return;
      try {
        await API.post('/nutrition/consent', { accept: false });
        S.consent = false; S.meals = null; S.water = null;
        render(true);
        if (typeof Toast !== 'undefined') Toast.success('Ern\u00e4hrungsdaten gel\u00f6scht.');
      } catch (e) {
        if (typeof Toast !== 'undefined') Toast.error('L\u00f6schen fehlgeschlagen.');
      }
    };
  }

  /* ── Karte einsetzen ── */
  function render(force) {
    var save = document.getElementById('gl-dy-save');
    if (!save) return;                       // Check-in-Tab nicht aktiv
    var card = document.getElementById('gl-dyn-card');
    if (card && !force) return;
    if (S.consent === null) return;          // Status noch nicht geladen

    css();
    var host = save.closest('.gl-dy-card');
    if (!host) return;
    if (card) card.remove();

    var div = document.createElement('div');
    div.className = 'gl-dyn-card';
    div.id = 'gl-dyn-card';
    div.innerHTML = S.consent ? openHtml() : lockedHtml();
    host.insertAdjacentElement('afterend', div);
    bind();
  }

  async function loadStatus() {
    try {
      var r = await API.get('/nutrition/status');
      S.consent = !!(r && r.consent);
      if (r && r.today) {
        S.meals = r.today.meals || null;
        S.water = r.today.water_ml != null ? r.today.water_ml : 0;
      } else { S.meals = null; S.water = 0; }
      render(true);
    } catch (e) { S.consent = false; render(true); }
  }

  /* Consent-Wechsel an anderer Stelle (Datenschutz-Karte) -> sofort neu laden */
  window.addEventListener('gl:consent-changed', function () {
    if (!document.getElementById('gl-dy-body')) return;
    if (typeof API === 'undefined' || !API.get) return;
    S.loaded = true;
    loadStatus();
  });

  function boot() {
    setInterval(function () {
      if (typeof State === 'undefined' || !State.user) return;
      if (typeof API === 'undefined' || !API.get) return;
      if (!document.getElementById('gl-dy-body')) return;
      if (!S.loaded) { S.loaded = true; loadStatus(); return; }
      render(false);
    }, 800);
    console.log('[member-diary-nutrition v1.1] active');
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else { boot(); }
})();
