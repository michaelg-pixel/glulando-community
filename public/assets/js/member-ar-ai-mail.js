/**
 * member-ar-ai-mail.js v1.3 (27.08.2026)
 *
 * v1.3: NUR DER RUMPF GEHT AN DIE KI. Bisher wanderte der komplette
 *       Feldinhalt mit — bei einer gewaehlten Vorlage also der ganze
 *       HTML-Rahmen mit Tabellen und Farben. Das kostete den groessten
 *       Teil des Antwortbudgets, die Antwort brach mitten im Text ab und
 *       es kam nichts zurueck. Ausserdem haette das Modell den Rahmen
 *       mitgeschrieben, der beim Einsetzen ohnehin wieder aussen herum
 *       gelegt wird — Rahmen im Rahmen.
 *       Zusaetzlich: die Beschriftung bleibt waehrend des Laufs auf
 *       "Schreibt…" stehen. Der 900-ms-Abgleich hat sie vorher sofort
 *       wieder ueberschrieben, sodass der Knopf untaetig wirkte.
 * v1.2: SCHREIBEN STATT NUR UEBERARBEITEN. Bei leerem Textfeld heisst der
 *       Knopf "Mail schreiben" und die KI verfasst die Mail von Grund auf
 *       — Thema ist der Betreff oder der eingetippte Wunsch. Steht schon
 *       Text da, bleibt alles wie bisher ("Neu schreiben"). Der Knopf
 *       wechselt seine Beschriftung beim Tippen, damit nie unklar ist,
 *       was gleich passiert.
 * v1.1: + drittes Feldpaar sqp-* (Sequenz-Schritte, Vollbild-Seite).
 * v1.0: "Neu schreiben" in beiden Mail-Blaettern.
 *
 * Backend: POST /member/autoresponder/flows/ai/rewrite
 *          Leerer body_html schaltet dort in den Schreibmodus
 *          (ArMailAiService) — es gibt bewusst keine zweite Route.
 *
 * WARUM EIN EIGENES BLATT STATT EINGRIFF: die Editoren sind fertig und
 * laufen. Der Waechter findet die Textfelder ueber ihre Kennungen und
 * haengt sich an — faellt er aus, bleiben alle Editoren benutzbar.
 *
 * Kein MutationObserver — Intervall mit Wachflagge am Feld selbst.
 */
(function () {
  'use strict';

  var ok = function (m) { if (typeof Toast !== 'undefined') Toast.success(m); };
  var err = function (m) { if (typeof Toast !== 'undefined') Toast.error(m); };

  // Die Blaetter benennen ihre Felder unterschiedlich.
  var SETS = [
    { body: 'f-body',        subject: 'f-subject',   cta: 'f-cta_url' },
    { body: 'sq-body_html',  subject: 'sq-subject',  cta: 'sq-cta_url' },
    { body: 'sqp-body_html', subject: 'sqp-subject', cta: 'sqp-cta_url' }
  ];

  var A = '<!--glbody-->';
  var Z = '<!--/glbody-->';

  /** Das Stueck zwischen den Vorlagen-Markierungen. Ohne sie: alles. */
  function part(v) {
    v = String(v || '');
    var a = v.indexOf(A);
    var z = v.lastIndexOf(Z);
    return (a !== -1 && z !== -1 && z > a) ? v.slice(a + A.length, z) : v;
  }

  /**
   * Nur der Rumpf zaehlt. Eine gewaehlte Vorlage schreibt einen Rahmen in
   * das Feld — ohne diese Bereinigung waere das Feld nie "leer" und der
   * Schreibmodus nie erreichbar.
   */
  function inner(v) {
    return part(v).replace(/<[^>]*>/g, '').replace(/&nbsp;/g, ' ').trim();
  }

  function styles() {
    if (document.getElementById('gl-arai-styles')) return;
    var css =
      '.gl-arai{display:flex;gap:7px;margin-top:8px;align-items:stretch}' +
      '.gl-arai input{flex:1;min-width:0;box-sizing:border-box;padding:9px 11px;font-size:13px;' +
        'border:1px solid #e2e8f0;border-radius:9px;background:#fff;color:#1e293b;' +
        'font-family:inherit}' +
      '.gl-arai button{flex-shrink:0;padding:9px 12px;border-radius:9px;font-size:12.5px;' +
        'font-weight:700;cursor:pointer;font-family:inherit;border:1px solid #e2e8f0;' +
        'background:#111C33;color:#fff;line-height:1.2;white-space:nowrap}' +
      '.gl-arai button:disabled{opacity:.55;cursor:default}' +
      '@media(max-width:480px){.gl-arai{flex-direction:column}.gl-arai button{width:100%}}' +
      'body.gl-ar-dark .gl-arai input{background:#0B1220;border-color:#1e2d4d;color:#e2e8f0}';
    var s = document.createElement('style');
    s.id = 'gl-arai-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  async function run(set, btn, inp) {
    var bodyEl = document.getElementById(set.body);
    var subEl  = document.getElementById(set.subject);
    var ctaEl  = document.getElementById(set.cta);
    if (!bodyEl) return;

    // Nur der Rumpf geht raus — der Vorlagenrahmen bleibt hier und wird
    // beim Einsetzen unveraendert wieder aussen herum gelegt.
    var body = inner(bodyEl.value) === '' ? '' : part(bodyEl.value);
    var sub  = subEl ? (subEl.value || '').trim() : '';
    var wish = (inp.value || '').trim();

    if (!body && !sub && !wish) {
      err('Bitte ein Thema eintippen oder einen Betreff setzen');
      return;
    }

    btn.setAttribute('data-busy', '1');
    btn.disabled = true;
    var old = btn.textContent;
    btn.textContent = 'Schreibt\u2026';

    var res = null, msg = '';
    try {
      res = await API.post('/member/autoresponder/flows/ai/rewrite', {
        subject: sub,
        body_html: body,
        instruction: wish,
        cta_url: ctaEl ? (ctaEl.value || '') : ''
      });
    } catch (e) {
      res = null;
      msg = (e && e.message) ? e.message : '';
    }

    // Das Blatt kann zwischenzeitlich geschlossen worden sein.
    btn = document.getElementById(btn.id) || btn;
    btn.removeAttribute('data-busy');
    btn.disabled = false;
    btn.textContent = old;

    if (!res || !res.body_html) {
      err(msg || 'Die Mail konnte nicht geschrieben werden');
      return;
    }
    var b2 = document.getElementById(set.body);
    var s2 = document.getElementById(set.subject);
    if (!b2) { err('Das Fenster wurde geschlossen \u2014 nichts \u00fcbernommen'); return; }

    // Rahmen der Vorlage erhalten: nur der Rumpf wird ersetzt.
    var cur = String(b2.value || '');
    var a = cur.indexOf(A), z = cur.lastIndexOf(Z);
    b2.value = (a !== -1 && z !== -1 && z > a)
      ? cur.slice(0, a + A.length) + res.body_html + cur.slice(z)
      : res.body_html;

    if (s2 && res.subject) s2.value = res.subject;
    // Editor und Spam-Ampel horchen auf dieses Ereignis.
    try { b2.dispatchEvent(new Event('input', { bubbles: true })); } catch (e) {}
    ok('Fertig \u2014 bitte durchlesen');
  }

  function attach(set) {
    var bodyEl = document.getElementById(set.body);
    if (!bodyEl || bodyEl.getAttribute('data-glai') === '1') return;
    bodyEl.setAttribute('data-glai', '1');
    styles();

    var row = document.createElement('div');
    row.className = 'gl-arai';

    var inp = document.createElement('input');
    inp.type = 'text';
    inp.maxLength = 400;
    inp.setAttribute('aria-label', 'Thema oder Wunsch an die KI');

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.id = 'gl-arai-btn-' + set.body;

    // Leeres Feld = schreiben, gefuelltes Feld = ueberarbeiten. Der Knopf
    // sagt beides selbst, sonst tippt jemand ein Thema ein und bekommt
    // eine Ueberarbeitung seines halben Satzes.
    function label() {
      if (btn.getAttribute('data-busy') === '1') return;   // laeuft gerade
      var empty = inner(bodyEl.value) === '';
      btn.textContent = empty ? '\u2728 Mail schreiben' : '\u2728 Neu schreiben';
      inp.placeholder = empty
        ? 'Worum soll es gehen?'
        : 'Was soll anders sein? (optional)';
    }
    label();

    // Die Blaetter horchen auf Klicks im ganzen Fenster und wuerden den
    // Knopf sonst als "Uebernehmen" oder "Schliessen" deuten.
    btn.onclick = function (e) {
      e.stopPropagation();
      if (btn.disabled) return;
      run(set, btn, inp);
    };
    inp.onclick = function (e) { e.stopPropagation(); };
    bodyEl.addEventListener('input', label);

    row.appendChild(inp);
    row.appendChild(btn);
    if (bodyEl.parentNode) bodyEl.parentNode.insertBefore(row, bodyEl.nextSibling);

    // Vorlagenwechsel setzt den Feldwert ohne Tastendruck.
    var t = setInterval(function () {
      if (!document.body.contains(bodyEl)) { clearInterval(t); return; }
      label();
    }, 900);
  }

  setInterval(function () {
    for (var i = 0; i < SETS.length; i++) attach(SETS[i]);
  }, 800);
})();
