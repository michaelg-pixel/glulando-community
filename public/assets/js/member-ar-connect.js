/**
 * member-ar-connect.js v2.0 (04.09.2026)
 *
 * v2.0: EIGENE VERBINDE-LOGIK ENTFERNT. Diese Datei hatte ein zweites
 *       Ziehen-zum-Verbinden auf dieselbe Buehne gehaengt — member-ar-canvas.js
 *       bringt seit v1.6 ein eigenes mit. Beide lauschten auf demselben
 *       Element, mit unterschiedlicher Wackel-Toleranz (6px hier, 12px auf
 *       Touch im Canvas). Bei einer Fingerbewegung von 8px hielt die eine
 *       Seite es fuer einen Tipp und oeffnete die Elementauswahl, die andere
 *       fuer einen Zug und legte die Verbindung an. Zusaetzlich verschluckte
 *       diese Datei per stopImmediatePropagation den naechsten Klick —
 *       danach liessen sich Kaesten und Kanten-Kreuze nicht mehr bedienen.
 *       Genau das war "das Verbinden funktioniert nicht richtig".
 *       Es bleibt nur noch, was ohne Doppelung wirkt: Darstellung.
 *
 *       ABGESCHNITTENE AUSGAENGE. Die Kaesten (.gl-arcv-n) haben
 *       overflow:hidden, die "+"-Knoepfe sitzen aber auf top = Hoehe - 6px.
 *       Von 22px waren also nur 6px sichtbar UND antippbar — overflow:hidden
 *       beschneidet auch die Trefferflaeche. Mit dem Finger war der Knopf
 *       praktisch nicht zu treffen. Aus demselben Grund waren die
 *       "Ja"/"Nein"-Beschriftungen (auf y+22) nie zu sehen. Jetzt ist der
 *       Ueberlauf am Kasten frei, dafuer beschneiden die Innenteile selbst.
 *
 *       TOUCH-ZIELE. Ausgaenge und Kanten-Kreuze bekommen eine unsichtbare
 *       Trefferflaeche von 44px; am Finger sind sie zusaetzlich optisch
 *       groesser (der Versatz gleicht die auf 22px berechnete Position aus).
 *
 * v1.1: Sichtbarer Zeiger auf der hellen Buehne; Bearbeitungsblatt am
 *       Rechner mittig statt am unteren Rand (bleibt erhalten).
 *
 * Nur noch Darstellung — keine Ereignisse, kein MutationObserver.
 */
(function () {
  'use strict';
  if (document.getElementById('gl-arlk-styles')) return;

  /* Helle System-Zeiger verschwinden auf der hellen Flaeche. Eigener
     Zeiger: dunkle Fuellung, weisser Rand. Nur fuer Geraete mit echtem
     Zeiger — am Finger waere die Regel wirkungslos. */
  var ARROW = "url(\"data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' " +
    "width='24' height='24'><path d='M5 2 L5 20 L9.5 15.4 L12.6 22 L15.6 20.6 L12.5 14.4 " +
    "L19 14.4 Z' fill='%230f172a' stroke='%23ffffff' stroke-width='1.6' " +
    "stroke-linejoin='round'/></svg>\") 4 2, default";

  /* Hoehere Spezifitaet (.gl-arcv davor) als die Grundregeln in
     member-ar-canvas.js: die werden erst beim Zeichnen eingehaengt und
     stuenden im Kopf sonst hinter dieser Datei. */
  var css =
    /* ── Ausgaenge und Beschriftungen nicht mehr abschneiden ── */
    '.gl-arcv .gl-arcv-n{overflow:visible !important}' +
    /* Dafuer beschneiden die Innenteile selbst — nichts laeuft ueber. */
    '.gl-arcv .gl-arcv-n .gl-arcv-t{min-width:0}' +
    '.gl-arcv .gl-arcv-n .gl-arcv-t>span:last-child{min-width:0;overflow:hidden;' +
      'text-overflow:ellipsis;white-space:nowrap}' +
    '.gl-arcv .gl-arcv-n .gl-arcv-sq{overflow:hidden}' +

    /* Ausgaenge ueber die Nachbarkaesten legen, sonst verdeckt ein
       darunterliegender Kasten genau den Knopf, den man treffen will. */
    '.gl-arcv .gl-arcv-p,.gl-arcv .gl-arcv-pl{z-index:4}' +
    '.gl-arcv .gl-arcv-cut{z-index:3}' +

    /* Unsichtbare Trefferflaeche: 44px breit, 40px hoch. Nach unten und zur
       Seite grosszuegig (dort ist freie Flaeche), nach oben knapp — sonst
       frisst der Knopf die untere Zeile des Kastens, und ein Tipp auf den
       Kasten oeffnet die Elementauswahl statt des Editors. */
    '.gl-arcv .gl-arcv-p::after{content:"";position:absolute;top:-4px;left:-11px;' +
      'right:-11px;bottom:-14px}' +
    '.gl-arcv .gl-arcv-cut::after{content:"";position:absolute;inset:-11px;border-radius:50%}' +

    /* Am Finger darf der Knopf auch optisch groesser sein. Der Versatz
       gleicht aus, dass der Canvas die Position fuer 22px berechnet. */
    '@media (pointer:coarse){' +
      '.gl-arcv .gl-arcv-p{width:28px;height:28px;font-size:16px;margin:-3px 0 0 -3px}' +
      '.gl-arcv .gl-arcv-p::after{top:-8px;left:-8px;right:-8px;bottom:-8px}' +
      '.gl-arcv .gl-arcv-cut{width:26px;height:26px;font-size:15px;margin:-3px 0 0 -3px}' +
      /* Der Knopf ist 6px hoeher — sonst laege die Beschriftung darunter. */
      '.gl-arcv .gl-arcv-pl{margin-top:6px}' +
    '}' +

    /* Kein versehentliches Markieren beim Ziehen. touch-action bleibt
       bewusst unangetastet: Knoepfe und Kaesten setzen es bereits selbst,
       auf der ganzen Flaeche wuerde es das Scrollen der Seite blockieren. */
    '.gl-arcv{-webkit-user-select:none;user-select:none}' +

    '@media (hover:hover) and (pointer:fine){' +
      '.gl-arcv,.gl-arcv.pan,.gl-arcv-pane,.gl-arcv-n,.gl-arcv-p,' +
      '#gl-arp,#gl-arp *{cursor:' + ARROW + ' !important}' +
    '}' +

    /* Am Rechner mittig — unten am Rand wirkt das Blatt wie eine
       Statusleiste und verdeckt den Kasten, den man gerade bearbeitet.
       Auf dem Telefon bleibt es unten (Daumenreichweite). */
    '@media(min-width:761px){' +
      '.gl-arne-bg{align-items:center}' +
      '.gl-arne{border-radius:16px;max-height:82vh}}';

  try {
    var s = document.createElement('style');
    s.id = 'gl-arlk-styles';
    s.textContent = css;
    document.head.appendChild(s);
  } catch (e) { /* Buehne muss trotzdem stehen */ }
})();
