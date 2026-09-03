/**
 * member-ar-year-style-patch.js v1.0 (03.09.2026)
 *
 * Ergaenzt das Formular der Dauer-Kampagne um zwei Auswahlfelder:
 * Stilrichtung (Aufbau der Mail) und Stimme (Klang).
 *
 * WARUM ADDITIV UND NICHT IN member-ar-year-funnel.js: die Datei baut ihr
 * Formular als ein Stueck HTML und liest beim Anlegen die Felder direkt aus
 * dem DOM. Ein Eingriff dort haette bedeutet, die ganze Datei neu zu
 * schreiben — bei ueber vierhundert Zeilen ist das das groessere Risiko als
 * ein eigenes, kleines Blatt.
 *
 * WARUM DIE WERTE UEBER API.post EINGEHAENGT WERDEN: create() baut sein
 * Datenpaket selbst zusammen und kennt die neuen Felder nicht. Statt die
 * Funktion zu ersetzen, wird genau EIN Pfad abgefangen und um zwei Werte
 * ergaenzt. Alles andere laeuft unveraendert durch. Der Wrapper ist gegen
 * doppeltes Anlegen gesichert; ein zweiter Durchlauf wuerde sonst eine
 * Kette von Umleitungen bauen.
 *
 * WARUM DIE BESCHRIFTUNGEN HIER STEHEN UND NICHT VOM SERVER KOMMEN: es
 * waere eine zusaetzliche Abfrage und eine zusaetzliche Route fuer eine
 * Liste, die sich selten aendert. Der Server prueft die Schluessel ohnehin
 * (ArYearStyleCatalog::normalize) und faellt bei Unbekanntem auf die
 * Vorgabe zurueck — eine Abweichung kostet also nichts.
 *
 * Kein MutationObserver — Intervall mit Wachflagge.
 */
(function () {
  'use strict';

  var PATH = '/member/autoresponder/flows/year';

  var STYLES = [
    ['value',       'Ratgeber \u2014 Nutzwert, dann Angebot'],
    ['story',       'Storytelling \u2014 Szene, Wendung, Lehre'],
    ['aida',        'AIDA \u2014 Aufmerksamkeit bis Handlung'],
    ['pas',         'Problem \u2192 L\u00f6sung (PAS)'],
    ['bab',         'Vorher \u2192 Nachher \u2192 Br\u00fccke'],
    ['cliffhanger', 'Cliffhanger \u2014 endet mit offener Frage']
  ];

  var VOICES = [
    ['mentor',  'Ruhiger Fachmann'],
    ['kumpel',  'Freund am K\u00fcchentisch'],
    ['direct',  'Direkt und knapp'],
    ['analyst', 'N\u00fcchterner Analyst'],
    ['rebell',  'Gegen den Strom']
  ];

  var HINTS = {
    value:       'Jede Mail bringt erst echten Nutzwert, das Angebot folgt daraus.',
    story:       'Kurze Szene, eine Wendung, daraus die Lehre \u2014 und dann das Angebot.',
    aida:        'Klassischer Verkaufsbogen, aber ohne Druck und ohne Fristen.',
    pas:         'Problem benennen, zuspitzen, aufl\u00f6sen. Wirkt bei klarem Schmerzpunkt.',
    bab:         'Zeigt den Zustand danach und die Br\u00fccke dorthin.',
    cliffhanger: 'Jede Mail schlie\u00dft ab und \u00f6ffnet eine neue Frage. H\u00e4lt die \u00d6ffnungsrate hoch.'
  };

  function styles() {
    if (document.getElementById('gl-aryfs-styles')) return;
    var css =
      '.gl-aryfs-hint{font-size:11.5px;color:var(--text-muted,#94a3b8);margin-top:5px;' +
        'line-height:1.45}';
    var s = document.createElement('style');
    s.id = 'gl-aryfs-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function sel(id, list) {
    return '<select class="gl-aryf-sel" id="' + id + '">' +
      list.map(function (o) {
        return '<option value="' + o[0] + '">' + o[1] + '</option>';
      }).join('') + '</select>';
  }

  /** Baut die beiden Felder oberhalb der Versandtage ein. */
  function inject() {
    var box = document.getElementById('gl-aryf-box');
    var days = document.getElementById('gl-aryf-days');
    if (!box || !days) return;
    if (document.getElementById('gl-aryfs-style')) return;

    styles();

    var block = document.createElement('div');
    block.id = 'gl-aryfs-block';
    block.innerHTML =
      '<div class="gl-aryf-lbl">Stilrichtung der Mails</div>' +
      sel('gl-aryfs-style', STYLES) +
      '<div class="gl-aryfs-hint" id="gl-aryfs-hint"></div>' +
      '<div class="gl-aryf-lbl">Stimme</div>' +
      sel('gl-aryfs-voice', VOICES) +
      '<div class="gl-aryfs-hint">Der Stil bestimmt den Aufbau, die Stimme den Klang. ' +
        'Beides gilt f\u00fcr alle Mails dieser Kampagne.</div>';

    // Die Beschriftung der Versandtage ist das Element davor.
    var anchor = days.previousElementSibling || days;
    box.insertBefore(block, anchor);

    var s = document.getElementById('gl-aryfs-style');
    var h = document.getElementById('gl-aryfs-hint');
    var show = function () { if (h && s) h.textContent = HINTS[s.value] || ''; };
    if (s) s.onchange = show;
    show();
  }

  /**
   * Genau einen Pfad abfangen und um Stil und Stimme ergaenzen. Sind die
   * Felder nicht da (anderes Formular), bleibt das Paket unveraendert.
   */
  function hook() {
    if (typeof API === 'undefined' || !API || typeof API.post !== 'function') return false;
    if (API.__glAryfsWrapped) return true;

    var orig = API.post.bind(API);
    API.post = function (path, body) {
      try {
        if (String(path) === PATH && body && typeof body === 'object') {
          var s = document.getElementById('gl-aryfs-style');
          var v = document.getElementById('gl-aryfs-voice');
          if (s && s.value) body.style = s.value;
          if (v && v.value) body.voice = v.value;
        }
      } catch (e) { /* Paket bleibt wie es war */ }
      return orig(path, body);
    };
    API.__glAryfsWrapped = true;
    return true;
  }

  setInterval(function () {
    hook();
    inject();
  }, 900);
})();
