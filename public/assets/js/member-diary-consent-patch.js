/**
 * member-diary-consent-patch.js v1.7 (09.08.2026)
 * Einwilligung fuer das Tagebuch. Der Hinweistext richtet sich jetzt nach dem
 * Tagebuch-Modus (GET /diary/status -> mode):
 *   - "weight": Gesundheitsdaten, Art. 9 Abs. 2 lit. a DSGVO (Gewicht, Fotos)
 *   - "money" : Momentum-Tagebuch, KEINE Gesundheitsdaten. Gespeichert werden
 *               Einnahmen, Fokus-Minuten, Aktionen, Stimmung, Energie, Notizen.
 *               Rechtsgrundlage: Art. 6 Abs. 1 lit. a DSGVO.
 *
 * Additiv: member-diary.js bleibt unveraendert. Der Patch
 *  1) prueft beim Oeffnen von /diary GET /health-consent/status,
 *  2) zeigt ohne Einwilligung ein Sheet, das NICHT weggeklickt werden kann,
 *  3) sperrt den Check-in-Button, solange nicht eingewilligt wurde,
 *  4) faengt 403 CONSENT_REQUIRED aus dem Backend ab und oeffnet das Sheet.
 *
 * v1.7: Texte pro Modus. Modus kommt aus /diary/status, Fallback ist der von
 *       member-diary-money-patch.js gesetzte localStorage-Key 'gl_diary_mode'.
 * v1.6: Live-Sync (Art. 7 Abs. 3 DSGVO — Widerruf wirkt sofort, ohne Reload).
 * v1.5: Overlay-Cleanup erst nach 3 Ticks ohne Tagebuch-DOM.
 * v1.4: "Abbrechen und Tagebuch verlassen" entfernt (fuehrte zum Logout).
 * v1.3: Backdrop-Tap und ESC schliessen nicht mehr.
 *
 * Die eigentliche Absicherung ist serverseitig (HealthConsentMiddleware);
 * dieser Patch ist die Benutzerfuehrung dazu, kein Schutzmechanismus.
 */
(function () {
  'use strict';

  var S = { consent: null, loaded: false, open: false, gone: 0, suppress: false, mode: null };

  function cachedMode() {
    try { return localStorage.getItem('gl_diary_mode'); } catch (e) { return null; }
  }

  function css() {
    if (document.getElementById('gl-dyc-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-dyc-css';
    s.textContent =
      '.gl-dyc-ov{position:fixed;inset:0;z-index:100070;background:rgba(15,23,42,.6);display:flex;align-items:flex-end;justify-content:center}' +
      '.gl-dyc-sheet{background:#fff;border-radius:20px 20px 0 0;width:100%;max-width:560px;max-height:88vh;overflow-y:auto;' +
        'padding:22px 18px calc(18px + env(safe-area-inset-bottom));animation:gl-dyc-up .28s ease}' +
      '@keyframes gl-dyc-up{from{transform:translateY(100%)}to{transform:translateY(0)}}' +
      '.gl-dyc-sheet h3{font-size:17px;font-weight:900;color:#0f172a;margin:0 0 8px}' +
      '.gl-dyc-sheet p{font-size:13px;line-height:1.6;color:#475569;margin:0 0 10px}' +
      '.gl-dyc-sheet ul{margin:0 0 12px;padding-left:18px}' +
      '.gl-dyc-sheet li{font-size:12.5px;line-height:1.6;color:#475569;margin-bottom:6px}' +
      '.gl-dyc-btn{display:block;width:100%;min-height:48px;border:0;border-radius:12px;background:#00a884;color:#fff;' +
        'font-weight:800;font-size:15.5px;cursor:pointer;font-family:inherit;margin-top:12px}' +
      '.gl-dyc-btn:disabled{opacity:.55}' +
      '.gl-dyc-lock{background:#fffbeb;border:1px solid #fde68a;border-radius:12px;padding:11px 13px;margin-top:10px;' +
        'font-size:12.5px;line-height:1.5;color:#92400e}' +
      '.gl-dyc-lock button{background:none;border:0;color:#00a884;font-weight:800;cursor:pointer;font-family:inherit;padding:0;font-size:12.5px}' +
      '@media(min-width:560px){.gl-dyc-ov{align-items:center}.gl-dyc-sheet{border-radius:20px}}';
    document.head.appendChild(s);
  }

  /* ── Texte pro Modus ────────────────────────────────────────────────── */
  function sheetHtml() {
    var money = (S.mode || cachedMode()) === 'money';
    var privacy = '<p style="font-size:11.5px;color:#94a3b8">Details in der ' +
      '<a href="/legal/datenschutz" target="_blank" rel="noopener" style="color:#00a884">Datenschutzerkl\u00e4rung</a>.</p>' +
      '<button class="gl-dyc-btn" id="gl-dyc-ok">Einverstanden \u2014 Tagebuch starten</button>';

    if (money) {
      return '<div class="gl-dyc-sheet" id="gl-dyc-sheet">' +
        '<h3>\uD83D\uDCD3 Bevor du startest</h3>' +
        '<p>Dein Momentum-Tagebuch h\u00e4lt fest, was du t\u00e4glich umsetzt \u2014 damit du deinen ' +
          'Fortschritt schwarz auf wei\u00df siehst. Daf\u00fcr brauchen wir deine Einwilligung ' +
          '(Art.\u00a06 Abs.\u00a01 lit.\u00a0a DSGVO).</p>' +
        '<ul>' +
          '<li><b>Was gespeichert wird:</b> deine Einnahmen, Fokus-Minuten, die Aktionen des Tages, ' +
            'Stimmung, Energie, deine Notizen und optional dein Umsatzziel.</li>' +
          '<li><b>Wof\u00fcr:</b> deine eigene Verlaufs\u00fcbersicht und eine KI-gest\u00fctzte Auswertung, ' +
            'die Muster zwischen Fokus, Umsetzung und Ergebnis sichtbar macht.</li>' +
          '<li><b>Sichtbarkeit:</b> deine Eintr\u00e4ge sind privat. Ver\u00f6ffentlicht wird nur, ' +
            'was du selbst aktiv teilst \u2014 Umsatzzahlen nie.</li>' +
          '<li><b>Freiwillig:</b> ohne Einwilligung kannst du die Community normal nutzen, ' +
            'nur das Tagebuch bleibt gesperrt.</li>' +
          '<li><b>Widerruf:</b> jederzeit m\u00f6glich, mit Wirkung f\u00fcr die Zukunft. ' +
            'Deine Eintr\u00e4ge kannst du im Tagebuch l\u00f6schen.</li>' +
        '</ul>' +
        '<p style="font-size:11.5px;color:#94a3b8">Das Tagebuch ist ein Reflexions-Werkzeug \u2014 ' +
          'keine Garantie oder Prognose f\u00fcr Einnahmen.</p>' +
        privacy +
      '</div>';
    }

    return '<div class="gl-dyc-sheet" id="gl-dyc-sheet">' +
      '<h3>\uD83D\uDCD3 Bevor du startest</h3>' +
      '<p>Dein Erfolgs-Tagebuch speichert Angaben zu deinem K\u00f6rper und Befinden. ' +
        'Solche Angaben gelten rechtlich als <b>Gesundheitsdaten</b> \u2014 daf\u00fcr brauchen wir ' +
        'deine ausdr\u00fcckliche Einwilligung (Art.\u00a09 Abs.\u00a02 lit.\u00a0a DSGVO).</p>' +
      '<ul>' +
        '<li><b>Was gespeichert wird:</b> Gewicht, Stimmung, Energie, Hunger, Schlaf, deine Notizen ' +
          'und optional Zielgewicht, K\u00f6rpergr\u00f6\u00dfe und Fortschrittsfotos.</li>' +
        '<li><b>Wof\u00fcr:</b> deine eigene Verlaufs\u00fcbersicht und eine KI-gest\u00fctzte Auswertung, ' +
          'die Muster zwischen Schlaf, Energie und Stimmung sichtbar macht.</li>' +
        '<li><b>Sichtbarkeit:</b> deine Eintr\u00e4ge sind privat. Ver\u00f6ffentlicht wird nur, ' +
          'was du selbst aktiv teilst \u2014 Gewichtszahlen nie.</li>' +
        '<li><b>Freiwillig:</b> ohne Einwilligung kannst du die Community normal nutzen, ' +
          'nur das Tagebuch bleibt gesperrt.</li>' +
        '<li><b>Widerruf:</b> jederzeit m\u00f6glich, mit Wirkung f\u00fcr die Zukunft.</li>' +
      '</ul>' +
      privacy +
    '</div>';
  }

  function openSheet() {
    if (S.open || document.getElementById('gl-dyc-ov')) return;
    css();
    S.open = true;
    var ov = document.createElement('div');
    ov.className = 'gl-dyc-ov';
    ov.id = 'gl-dyc-ov';
    ov.innerHTML = sheetHtml();
    document.body.appendChild(ov);

    var close = function () { ov.remove(); S.open = false; };

    /* Kein Wegklicken: Backdrop-Tap und ESC schliessen NICHT. */
    ov.addEventListener('click', function (e) {
      if (e.target === ov) { e.preventDefault(); e.stopPropagation(); }
    });
    ov.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); }
    });

    document.getElementById('gl-dyc-ok').onclick = async function () {
      var b = this; b.disabled = true; b.textContent = 'Speichert \u2026';
      try {
        await API.post('/health-consent', { accept: true });
        S.consent = true; S.suppress = false;
        close(); unlock();
        if (typeof Toast !== 'undefined') Toast.success('Los geht\u2019s!');
      } catch (e) {
        b.disabled = false; b.textContent = 'Einverstanden \u2014 Tagebuch starten';
        if (typeof Toast !== 'undefined') Toast.error('Konnte nicht gespeichert werden.');
      }
    };
  }

  /* Check-in sperren, solange keine Einwilligung vorliegt */
  function lock() {
    var btn = document.getElementById('gl-dy-save');
    if (!btn || S.consent) return;
    btn.disabled = true;
    if (document.getElementById('gl-dyc-lock')) return;
    css();
    btn.insertAdjacentHTML('afterend',
      '<div class="gl-dyc-lock" id="gl-dyc-lock">Das Tagebuch ist noch gesperrt. ' +
      '<button id="gl-dyc-reopen">Einwilligung erteilen</button></div>');
    var re = document.getElementById('gl-dyc-reopen');
    if (re) re.onclick = function () { S.suppress = false; openSheet(); };
  }

  function unlock() {
    var btn = document.getElementById('gl-dy-save');
    if (btn) btn.disabled = false;
    var box = document.getElementById('gl-dyc-lock');
    if (box) box.remove();
    var ov = document.getElementById('gl-dyc-ov');
    if (ov && S.consent) { ov.remove(); S.open = false; }
  }

  function emit() {
    try { window.dispatchEvent(new CustomEvent('gl:consent-changed')); } catch (e) {}
  }

  /* Nach jeder Consent-Aenderung: Status neu laden und sofort anwenden. */
  async function syncNow(isDiary) {
    if (isDiary) {
      var was = S.consent;
      try {
        var r = await API.get('/health-consent/status');
        S.consent = !!(r && r.diary);
      } catch (e) { return emit(); }
      if (S.consent) { S.suppress = false; unlock(); }
      else {
        /* bewusster Widerruf -> sperren, aber Sheet nicht aufzwingen */
        if (was) S.suppress = true;
        lock();
      }
    }
    emit();
  }

  /* 403 CONSENT_REQUIRED abfangen -> Sheet oeffnen statt roter Fehler */
  function patchApi() {
    if (window.__glDycApi) return;
    if (typeof API === 'undefined' || typeof API.post !== 'function') return;
    window.__glDycApi = true;
    var orig = API.post;
    API.post = function (url, data) {
      var p = orig.apply(API, arguments);
      var u = String(url || '');
      var isDiary = u.indexOf('/health-consent') !== -1 && u.indexOf('delete-diary') === -1;
      var isNutri = u.indexOf('/nutrition/consent') !== -1;
      try {
        return p.then(function (res) {
          if (isDiary || isNutri) { setTimeout(function () { syncNow(isDiary); }, 0); }
          return res;
        }).catch(function (err) {
          var msg = (err && err.message) || '';
          if (msg.indexOf('CONSENT_REQUIRED') !== -1) {
            S.consent = false; S.suppress = false;
            openSheet();
          }
          throw err;
        });
      } catch (e) { return p; }
    };
  }

  /* Modus ermitteln (Cache zuerst, dann Server) */
  async function loadMode() {
    S.mode = cachedMode();
    try {
      var st = await API.get('/diary/status');
      if (st && st.mode) {
        S.mode = st.mode;
        try { localStorage.setItem('gl_diary_mode', st.mode); } catch (e) {}
      }
    } catch (e) { /* Cache bleibt */ }
  }

  async function loadStatus() {
    await loadMode();
    try {
      var r = await API.get('/health-consent/status');
      S.consent = !!(r && r.diary);
    } catch (e) { S.consent = true; } // fail-open: Backend blockt ohnehin
    if (!S.consent) { lock(); openSheet(); } else unlock();
  }

  function boot() {
    setInterval(function () {
      if (typeof State === 'undefined' || !State.user) return;
      if (typeof API === 'undefined' || !API.get) return;
      patchApi();
      if (!document.getElementById('gl-dy-body')) {
        S.gone++;
        if (S.gone >= 3) {
          var stale = document.getElementById('gl-dyc-ov');
          if (stale) { stale.remove(); S.open = false; }
        }
        return;
      }
      S.gone = 0;
      if (!S.loaded) { S.loaded = true; loadStatus(); return; }
      if (S.consent === false) { lock(); if (!S.suppress) openSheet(); }
    }, 800);
    console.log('[member-diary-consent v1.7] active');
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else { boot(); }
})();
