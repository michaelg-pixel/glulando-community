/**
 * gl-vlink-shorts-patch.js v1.0
 * Fix: YouTube-Shorts / -Live / -Embed-Links wurden im "Video-Link einfuegen"-
 * Dialog nicht als YouTube erkannt (toEmbed() in member-wa-composer-extras.js
 * kennt nur watch?v= und youtu.be/). Folge: generischer https-Fallback ->
 * iframe laedt die YouTube-Seite selbst -> X-Frame-Options blockt -> leere
 * Vorschau und kaputter Post-Embed.
 *
 * Loesung (additiv, ohne Aenderung der grossen Basisdatei):
 * Der eingegebene Link wird im Input direkt zu einer watch?v=-URL normalisiert.
 * Damit greifen alle bestehenden toEmbed()-Implementierungen unveraendert.
 *
 * Regeln: gl-Prefix, kein MutationObserver auf body, setInterval mit Guard.
 */
(function () {
'use strict';

/* Inputs aller Video-Link-Dialoge (Feed, Gruppen-Feed, Space, Admin-Kalender) */
var IDS = ['wce-vurl', 'gl-gvl-u', 'gl-vl-u', 'acv-url'];

/* shorts/ | live/ | embed/ + optionale Query-Params (?si=, ?is=, ?feature=) */
var RX = /youtube\.com\/(?:shorts|live|embed|v)\/([a-zA-Z0-9_-]{11})/i;

function normalize(v) {
    var m = (v || '').match(RX);
    return m ? 'https://www.youtube.com/watch?v=' + m[1] : null;
}

function apply(inp) {
    var n = normalize(inp.value);
    if (!n || n === inp.value) return;
    inp.value = n;
    try { inp.setSelectionRange(n.length, n.length); } catch (e) {}
    /* re-dispatch: greift Debounce-Preview-Handler der Basisdatei ab.
       Kein Loop-Risiko, da normalize() auf watch?v= null liefert. */
    try { inp.dispatchEvent(new Event('input', { bubbles: true })); } catch (e2) {}
}

function bind(inp) {
    if (inp.getAttribute('data-gl-shorts') === '1') return;
    inp.setAttribute('data-gl-shorts', '1');
    inp.addEventListener('input', function () { apply(inp); });
    inp.addEventListener('paste', function () { setTimeout(function () { apply(inp); }, 0); });
    inp.addEventListener('blur', function () { apply(inp); });
    apply(inp);
}

function tick() {
    for (var i = 0; i < IDS.length; i++) {
        var el = document.getElementById(IDS[i]);
        if (el && el.tagName === 'INPUT') bind(el);
    }
}

setInterval(tick, 700);
setTimeout(tick, 300);

console.log('[gl-vlink-shorts] v1.0 ready');
})();
