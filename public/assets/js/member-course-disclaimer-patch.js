/**
 * member-course-disclaimer-patch.js v1.0 (31.07.2026)
 *
 * Aufklaerung + dokumentierte Kenntnisnahme vor dem Start eines Kurses.
 * Greift genau einmal pro Kurs und Textversion (Backend entscheidet), nicht
 * pro Modul oder Lektion — ein wiederkehrendes Pop-up wuerde die
 * Abschlussquote zerstoeren. Nach der Bestaetigung bleibt nur noch eine
 * dezente Zeile ueber dem Player sichtbar.
 *
 * Additiv: member-course-player.js bleibt unveraendert.
 *   1) auf /courses/{slug}/learn Status laden,
 *   2) ohne Bestaetigung blockierendes Sheet (kein Klick daneben zum Schliessen),
 *   3) laufende Videos werden pausiert, solange das Sheet offen ist,
 *   4) nach Bestaetigung dauerhafter Kurz-Hinweis ueber dem Kursinhalt.
 *
 * Der Nachweis entsteht serverseitig (consent_log). Dieser Patch ist die
 * Benutzerfuehrung dazu, kein Schutzmechanismus.
 */
(function () {
  'use strict';

  var RE = /^\/courses\/([^\/]+)\/learn$/;
  var S = { slug: null, open: false, data: null };

  function esc(s) {
    var d = document.createElement('div');
    d.textContent = String(s == null ? '' : s);
    return d.innerHTML;
  }

  function slugOf() {
    var m = RE.exec(location.pathname || '');
    return m ? decodeURIComponent(m[1]) : null;
  }

  function css() {
    if (document.getElementById('gl-cdc-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-cdc-css';
    s.textContent =
      '.gl-cdc-ov{position:fixed;inset:0;z-index:100080;background:rgba(15,23,42,.72);' +
        'display:flex;align-items:flex-end;justify-content:center}' +
      '.gl-cdc-sheet{background:#fff;border-radius:20px 20px 0 0;width:100%;max-width:560px;max-height:90vh;' +
        'overflow-y:auto;padding:22px 18px calc(18px + env(safe-area-inset-bottom));' +
        'animation:gl-cdc-up .28s ease;box-sizing:border-box}' +
      '@keyframes gl-cdc-up{from{transform:translateY(100%)}to{transform:translateY(0)}}' +
      '.gl-cdc-sheet h3{font-size:17px;font-weight:900;color:#0f172a;margin:0 0 10px}' +
      '.gl-cdc-sheet p{font-size:13px;line-height:1.65;color:#475569;margin:0 0 10px}' +
      '.gl-cdc-sheet ul{margin:0 0 12px;padding-left:18px}' +
      '.gl-cdc-sheet li{font-size:12.5px;line-height:1.6;color:#475569;margin-bottom:6px}' +
      '.gl-cdc-course{font-size:11.5px;font-weight:800;color:#00a884;text-transform:uppercase;' +
        'letter-spacing:.4px;margin-bottom:4px}' +
      '.gl-cdc-btn{display:block;width:100%;min-height:48px;border:0;border-radius:12px;background:#00a884;' +
        'color:#fff;font-weight:800;font-size:15.5px;cursor:pointer;font-family:inherit;margin-top:12px}' +
      '.gl-cdc-btn:disabled{opacity:.55}' +
      '.gl-cdc-ghost{background:transparent;color:#475569;border:1px solid #e2e8f0;font-weight:600;' +
        'min-height:44px;font-size:13.5px;margin-top:8px}' +
      '.gl-cdc-note{display:flex;gap:8px;align-items:flex-start;background:#f8fafc;border:1px solid #e2e8f0;' +
        'border-radius:12px;padding:9px 12px;margin:10px 12px 0;font-size:11.5px;line-height:1.5;color:#64748b}' +
      '@media(min-width:560px){.gl-cdc-ov{align-items:center}.gl-cdc-sheet{border-radius:20px}}';
    document.head.appendChild(s);
  }

  /* Freitext aus dem Backend: Zeilen mit "- " werden zu Listenpunkten. */
  function bodyHtml(txt) {
    var lines = String(txt || '').split('\n');
    var out = '', ul = false;
    for (var i = 0; i < lines.length; i++) {
      var l = lines[i].trim();
      if (!l) continue;
      if (l.indexOf('- ') === 0) {
        if (!ul) { out += '<ul>'; ul = true; }
        out += '<li>' + esc(l.substring(2)) + '</li>';
      } else {
        if (ul) { out += '</ul>'; ul = false; }
        out += '<p>' + esc(l) + '</p>';
      }
    }
    if (ul) out += '</ul>';
    return out;
  }

  function pauseMedia() {
    try {
      var v = document.querySelectorAll('video');
      for (var i = 0; i < v.length; i++) { try { v[i].pause(); } catch (e) {} }
    } catch (e) {}
  }

  function noteHtml() {
    return '<div class="gl-cdc-note" id="gl-cdc-note"><span>\u2139\uFE0F</span>' +
      '<span>Erfahrungswissen \u2014 kein medizinischer Rat. ' +
      'Bei Vorerkrankungen, Medikamenten, Schwangerschaft oder Beschwerden bitte \u00e4rztlich abkl\u00e4ren.</span></div>';
  }

  function showNote() {
    if (document.getElementById('gl-cdc-note')) return;
    css();
    var host = document.getElementById('page-content') || document.getElementById('app');
    if (!host || !host.firstElementChild) return;
    host.firstElementChild.insertAdjacentHTML('afterbegin', noteHtml());
  }

  function removeNote() {
    var n = document.getElementById('gl-cdc-note');
    if (n) n.remove();
  }

  function leave() {
    try {
      if (typeof Router !== 'undefined' && Router.navigate) Router.navigate('/courses');
      else location.href = '/courses';
    } catch (e) { location.href = '/courses'; }
  }

  function openSheet(d, slug) {
    if (S.open || document.getElementById('gl-cdc-ov')) return;
    css();
    S.open = true;
    pauseMedia();

    var ov = document.createElement('div');
    ov.className = 'gl-cdc-ov';
    ov.id = 'gl-cdc-ov';
    ov.innerHTML =
      '<div class="gl-cdc-sheet" role="dialog" aria-modal="true">' +
        (d.course_title ? '<div class="gl-cdc-course">' + esc(d.course_title) + '</div>' : '') +
        '<h3>' + esc(d.title || 'Kurz vorab') + '</h3>' +
        bodyHtml(d.body) +
        '<button class="gl-cdc-btn" id="gl-cdc-ok">Verstanden \u2014 Kurs starten</button>' +
        '<button class="gl-cdc-btn gl-cdc-ghost" id="gl-cdc-no">Zur\u00fcck zur \u00dcbersicht</button>' +
      '</div>';
    document.body.appendChild(ov);

    document.getElementById('gl-cdc-no').onclick = function () {
      ov.remove(); S.open = false; leave();
    };

    document.getElementById('gl-cdc-ok').onclick = async function () {
      var b = this;
      b.disabled = true;
      b.textContent = 'Speichert \u2026';
      try {
        await API.post('/courses/' + encodeURIComponent(slug) + '/disclaimer/accept', {});
        ov.remove();
        S.open = false;
        if (S.data) S.data.accepted = true;
        showNote();
      } catch (e) {
        b.disabled = false;
        b.textContent = 'Verstanden \u2014 Kurs starten';
        if (typeof Toast !== 'undefined' && Toast.error) {
          Toast.error('Konnte nicht gespeichert werden.');
        }
      }
    };
  }

  async function check(slug) {
    var r;
    try {
      r = await API.get('/courses/' + encodeURIComponent(slug) + '/disclaimer');
    } catch (e) {
      return; // fail-silent: kein Gate bei Netzfehler, Kurs bleibt nutzbar
    }
    if (!r || !r.required) return;
    S.data = r;
    if (r.accepted) showNote();
    else openSheet(r, slug);
  }

  function tick() {
    if (typeof API === 'undefined' || !API.get) return;
    if (typeof State !== 'undefined' && !State.user) return;

    var slug = slugOf();

    if (!slug) {
      if (S.slug) {
        S.slug = null;
        S.data = null;
        removeNote();
        var ov = document.getElementById('gl-cdc-ov');
        if (ov) { ov.remove(); S.open = false; }
      }
      return;
    }

    if (slug !== S.slug) {
      S.slug = slug;
      S.data = null;
      S.open = false;
      removeNote();
      check(slug);
      return;
    }

    // Nach Re-Render des Players Hinweiszeile wieder setzen
    if (S.data && S.data.required && S.data.accepted) showNote();
  }

  function boot() {
    setInterval(tick, 800);
    console.log('[member-course-disclaimer v1.0] active');
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else { boot(); }
})();
