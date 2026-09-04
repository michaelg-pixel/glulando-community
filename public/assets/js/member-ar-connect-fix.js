/**
 * member-ar-connect-fix.js v1.0 (04.09.2026)
 *
 * Das Verbinden auf der Kampagnen-Buehne war aus zwei Gruenden unzuverlaessig
 * — auf dem Telefon fast unbenutzbar:
 *
 * 1) ABGESCHNITTENE AUSGAENGE. Die Kaesten (.gl-arcv-n) haben overflow:hidden,
 *    die "+"-Knoepfe sitzen aber auf top = Hoehe - 6px. Von 22px waren also
 *    nur 6px sichtbar UND antippbar — overflow:hidden beschneidet auch die
 *    Trefferflaeche. Mit dem Finger war der Knopf praktisch nicht zu treffen.
 *    Aus demselben Grund waren die "Ja"/"Nein"-Beschriftungen (auf y+22)
 *    nie zu sehen. Jetzt: overflow sichtbar am Kasten, dafuer beschneiden
 *    die Innenteile selbst (Titel, Sequenzliste) — nichts laeuft ueber.
 *
 * 2) ZWEI VERBINDE-LOGIKEN GLEICHZEITIG. member-ar-canvas.js v1.6+ bringt
 *    das Ziehen-zum-Verbinden bereits mit. member-ar-connect.js v1.1 haengt
 *    eine zweite auf dasselbe Element — mit anderer Wackel-Toleranz
 *    (6px gegen 12px auf Touch). Folge: bei einer Fingerbewegung von 8px
 *    hielt die eine es fuer einen Tipp und oeffnete die Auswahl, die andere
 *    fuer einen Zug und legte die Verbindung an. Zusaetzlich verschluckte
 *    connect.js per stopImmediatePropagation den naechsten Klick — danach
 *    liessen sich Kaesten und Kreuze nicht mehr bedienen. Diese Datei
 *    laeuft VOR connect.js und legt dessen Logik stumm; die eingebaute im
 *    Canvas bleibt die einzige.
 *
 * Dazu Touch-Ziele nach Vorgabe: Ausgaenge und Kanten-Kreuze bekommen eine
 * unsichtbare Trefferflaeche von 44px, ohne optisch groesser zu werden.
 *
 * ADDITIV: keine bestehende Datei geaendert. Kein MutationObserver.
 */
(function () {
  'use strict';
  if (window.__glArConnectFix) return;
  window.__glArConnectFix = true;

  /* ── 1) Doppelte Verbinde-Logik stilllegen ──────────────────────────
     connect.js prueft beim Start GLArCanvas._linkPatched und steigt aus,
     wenn die Marke schon steht. Diese Datei ist in scripts.json direkt
     hinter member-ar-canvas.js einsortiert, also existiert GLArCanvas
     bereits — der Waechter ist nur die Rueckfallebene, falls die
     Ladereihenfolge irgendwann wechselt. */
  function block() {
    if (!window.GLArCanvas) return false;
    window.GLArCanvas._linkPatched = true;
    return true;
  }
  if (!block()) {
    var t = setInterval(function () { if (block()) clearInterval(t); }, 100);
    setTimeout(function () { clearInterval(t); }, 10000);
  }

  /* ── 2) Sichtbarer Zeiger am Rechner ────────────────────────────────
     Uebernommen aus connect.js, das jetzt stillgelegt ist: helle
     System-Zeiger verschwinden auf der hellen Buehne. Nur fuer Geraete
     mit echtem Zeiger — auf dem Telefon waere die Regel wirkungslos. */
  var ARROW = "url(\"data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' " +
    "width='24' height='24'><path d='M5 2 L5 20 L9.5 15.4 L12.6 22 L15.6 20.6 L12.5 14.4 " +
    "L19 14.4 Z' fill='%230f172a' stroke='%23ffffff' stroke-width='1.6' " +
    "stroke-linejoin='round'/></svg>\") 4 2, default";

  function styles() {
    if (document.getElementById('gl-arcvfix-styles')) return;

    /* Hoehere Spezifitaet (.gl-arcv davor) als die Grundregeln in
       member-ar-canvas.js — die werden erst beim Zeichnen eingehaengt und
       stuenden im Kopf sonst hinter dieser Datei. */
    var css =
      /* Ausgaenge und Beschriftungen nicht mehr abschneiden. */
      '.gl-arcv .gl-arcv-n{overflow:visible !important}' +
      /* Dafuer beschneiden die Innenteile selbst. */
      '.gl-arcv .gl-arcv-n .gl-arcv-t{min-width:0}' +
      '.gl-arcv .gl-arcv-n .gl-arcv-t>span:last-child{min-width:0;overflow:hidden;' +
        'text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-arcv .gl-arcv-n .gl-arcv-sq{overflow:hidden}' +

      /* Ausgaenge ueber die Nachbarkaesten legen, sonst verdeckt ein
         darunterliegender Kasten den Knopf, den man treffen will. */
      '.gl-arcv .gl-arcv-p{z-index:4}' +
      '.gl-arcv .gl-arcv-pl{z-index:4}' +
      '.gl-arcv .gl-arcv-cut{z-index:3}' +

      /* Unsichtbare Trefferflaeche: 44px breit, 40px hoch. Nach unten und
         zur Seite grosszuegig (dort ist freie Flaeche), nach oben knapp —
         sonst frisst der Knopf die untere Zeile des Kastens und ein Tipp
         auf den Kasten oeffnet die Elementauswahl statt des Editors. */
      '.gl-arcv .gl-arcv-p::after{content:"";position:absolute;top:-4px;left:-11px;' +
        'right:-11px;bottom:-14px}' +
      '.gl-arcv .gl-arcv-cut::after{content:"";position:absolute;inset:-11px;border-radius:50%}' +

      /* Am Finger darf der Knopf auch optisch groesser sein. Der Versatz
         gleicht aus, dass der Canvas die Position fuer 22px berechnet. */
      '@media (pointer:coarse){' +
        '.gl-arcv .gl-arcv-p{width:28px;height:28px;font-size:16px;margin:-3px 0 0 -3px}' +
        '.gl-arcv .gl-arcv-p::after{top:-8px;left:-8px;right:-8px;bottom:-8px}' +
        '.gl-arcv .gl-arcv-cut{width:26px;height:26px;font-size:15px;margin:-3px 0 0 -3px}' +
        /* Der Knopf ist jetzt 6px hoeher — sonst laege die Beschriftung darunter. */
        '.gl-arcv .gl-arcv-pl{margin-top:6px}' +
      '}' +

      /* Kein versehentliches Markieren beim Ziehen. touch-action bleibt
         bewusst unangetastet: die Knoepfe und Kaesten setzen es bereits
         selbst, und auf der ganzen Flaeche wuerde es das Seiten-Scrollen
         auf dem Telefon blockieren. */
      '.gl-arcv{-webkit-user-select:none;user-select:none}' +

      '@media (hover:hover) and (pointer:fine){' +
        '.gl-arcv,.gl-arcv.pan,.gl-arcv-pane,.gl-arcv-n,.gl-arcv-p,' +
        '#gl-arp,#gl-arp *{cursor:' + ARROW + ' !important}' +
      '}';

    var s = document.createElement('style');
    s.id = 'gl-arcvfix-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  try { styles(); } catch (e) { /* Buehne muss trotzdem stehen */ }
})();
