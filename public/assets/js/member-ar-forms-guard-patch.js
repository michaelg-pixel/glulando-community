/**
 * member-ar-forms-guard-patch.js v1.0 (27.08.2026)
 *
 * Schuetzt ungespeicherte Arbeit im Formular-Editor.
 *
 * DAS PROBLEM: der Editor fragt beim Zurueck-Knopf nach, aber nur dort.
 * Die Zurueck-Geste des Telefons, ein Wechsel ueber die Navigationsschiene,
 * ein geschlossener Tab oder ein Anruf, der die Seite verdraengt — alles
 * verwirft die Arbeit ohne Nachfrage. Auf dem Handy ist das der Regelfall,
 * nicht die Ausnahme.
 *
 * VIER SICHERUNGEN, ABGESTUFT:
 *   1. Der Speichern-Knopf zeigt an, dass etwas offen ist ("Speichern •").
 *      Ohne Anzeige weiss niemand, ob er speichern muss.
 *   2. Wechsel ueber die Navigationsschiene fragt nach.
 *   3. Verlaesst der Besucher die Seite, warnt der Browser (beforeunload).
 *   4. Wird die Seite in den Hintergrund geschoben, wird still gespeichert
 *      — aber NUR bei einem bereits angelegten Formular. Ein ungespeichertes
 *      neues Formular wuerde sonst bei jedem Wegwischen erneut angelegt.
 *
 * WIE "GEAENDERT" ERKANNT WIRD: der Editor haelt seinen Zustand privat.
 * Statt ihn anzufassen wird der Stand als Text verglichen (Momentaufnahme
 * beim Oeffnen, Abgleich im Takt). Das ist unabhaengig von Interna und
 * kann nichts kaputt machen.
 *
 * NACH DEM SPEICHERN wird die Momentaufnahme neu gesetzt — erkannt am
 * Klick auf Speichern/Veroeffentlichen, mit kurzem Nachlauf fuer die
 * Antwort des Servers.
 *
 * KEIN MutationObserver (CPU-Freeze) — Takt per setInterval.
 */
(function () {
  'use strict';

  var _snap = null;     // Momentaufnahme des gespeicherten Stands
  var _key = null;      // welches Formular gehoert zur Aufnahme
  var _dirty = false;
  var _bound = false;

  function B() { return window.GLArFormBuilder || null; }

  function shot(f) {
    if (!f) return null;
    try {
      return JSON.stringify({
        n: f.name || '', s: f.status || '',
        f: f.fields || [], d: f.design || {}, g: f.settings || {}
      });
    } catch (e) { return null; }
  }

  /** Der Name steht im Eingabefeld, nicht im Zustand — beides zaehlt. */
  function current() {
    var b = B();
    var f = b && b.current ? b.current() : null;
    if (!f) return null;
    var nin = document.getElementById('gl-fb-name');
    return {
      name: nin ? nin.value : (f.name || ''),
      status: f.status, fields: f.fields, design: f.design, settings: f.settings
    };
  }

  function mark() {
    var btn = document.getElementById('gl-fb-save');
    if (!btn) return;
    var want = _dirty ? 'Speichern \u2022' : 'Speichern';
    if (btn.textContent !== want) btn.textContent = want;
  }

  function bind() {
    if (_bound) return;
    _bound = true;

    window.addEventListener('beforeunload', function (e) {
      if (!_dirty) return;
      e.preventDefault();
      e.returnValue = '';
      return '';
    });

    // Hintergrund: still sichern, damit ein Anruf keine Arbeit kostet.
    ['visibilitychange', 'pagehide'].forEach(function (ev) {
      document.addEventListener(ev, function () {
        if (ev === 'visibilitychange' && !document.hidden) return;
        if (!_dirty) return;
        var b = B();
        var f = b && b.current ? b.current() : null;
        if (!f || !f.id) return;                    // nie ungefragt neu anlegen
        var s = document.getElementById('gl-fb-save');
        if (s) s.click();
      });
    });

    // Wechsel ueber die Navigationsschiene: der Editor bekommt davon nichts
    // mit, seine eigene Rueckfrage haengt allein am Zurueck-Knopf. In der
    // Erfassungsphase abgefangen, damit die Frage VOR dem Wechsel kommt.
    document.addEventListener('click', function (e) {
      if (!_dirty) return;
      var t = e.target;
      if (!t || !t.closest) return;
      var go = t.closest('#gl-ar-rail [data-go]');
      if (!go) return;
      if (confirm('Nicht gespeicherte \u00c4nderungen am Formular verwerfen?')) return;
      e.preventDefault();
      e.stopPropagation();
      if (e.stopImmediatePropagation) e.stopImmediatePropagation();
    }, true);

    // Nach dem Speichern gilt der neue Stand als sauber.
    document.addEventListener('click', function (e) {
      var t = e.target;
      if (!t || !t.closest) return;
      if (!t.closest('#gl-fb-save') && !t.closest('#gl-fb-pub')) return;
      setTimeout(function () {
        _snap = shot(current());
        _dirty = false;
        mark();
      }, 900);
    }, true);
  }

  function sync() {
    var b = B();
    if (!b || !b.current) return;
    var f = b.current();

    if (!f) {                                   // Liste: nichts offen
      _snap = null; _key = null; _dirty = false;
      return;
    }
    bind();

    var key = String(f.id || 0);
    if (_snap === null || _key !== key) {
      _key = key;
      _snap = shot(current());
      _dirty = false;
      mark();
      return;
    }

    var now = shot(current());
    if (now !== null) _dirty = (now !== _snap);
    mark();
  }

  setInterval(sync, 900);
  sync();

  window.GLArFormGuard = { dirty: function () { return _dirty; } };
})();
