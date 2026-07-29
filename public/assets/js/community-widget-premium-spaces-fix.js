/**
 * community-widget-premium-spaces-fix.js v1.0
 *
 * Fixt zwei Bugs im Widget "Premium-Spaces" (paid_spaces_cta),
 * gerendert in community-widgets-extras-patch.js -> renderPaidSpaces().
 *
 * 1) ICON: community_spaces.icon enthaelt bei ueber die Admin-UI angelegten
 *    Spaces oft einen Lucide-NAMEN ("users") statt eines Emojis. Der wurde
 *    als Text in die Icon-Kachel gerendert ("users" ueber der Kachel).
 *    -> Nicht-Emoji-Werte werden durch ein Krone-SVG ersetzt
 *       (gleiche Logik wie member-wa-space-paywall.js v2.1).
 *
 * 2) LINK: Backend liefert url = '/spaces/{slug}'. Die SPA-Route erwartet
 *    aber eine numerische ID (/spaces/:id bzw. :id/preview) -> Klick lief
 *    ins Leere. Jetzt -> /dashboard?openSpace={id} (gleicher Weg wie die
 *    DS24-Danke-Seite; oeffnet den Space bzw. die Paywall in der WA-Shell).
 *
 * Additive Patch-Datei - keine bestehende Datei geaendert.
 * Abhaengig von: community-widgets-extras-patch.js (window.__cwLatestWidgets)
 */
(function(){
'use strict';

var CROWN = '<svg width="17" height="17" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">' +
            '<path d="M2.5 19h19v2h-19zM22 7l-5 5-5-7-5 7-5-5 2.5 12h15z"/></svg>';

/* Reine ASCII-Woerter = Lucide-Name, kein Emoji */
function isIconName(v){
    var t = String(v || '').trim();
    return t.length > 0 && /^[a-z0-9 _-]+$/i.test(t);
}

/* slug -> id aus dem Widget-Cache */
function idForSlug(slug){
    var list = window.__cwLatestWidgets || [];
    for (var i = 0; i < list.length; i++){
        var w = list[i];
        if (!w || w.type !== 'paid_spaces_cta') continue;
        var items = (w.data && w.data.items) || [];
        for (var j = 0; j < items.length; j++){
            if (String(items[j].slug) === String(slug)) return parseInt(items[j].id, 10) || 0;
        }
    }
    return 0;
}

function fixIcons(){
    document.querySelectorAll('.cw-card a[href^="/spaces/"], .cw-card a[href^="/dashboard?openSpace="]').forEach(function(a){
        var box = a.firstElementChild;
        if (!box || box.tagName !== 'DIV') return;
        if (box.querySelector('svg')) return;
        if (!isIconName(box.textContent)) return;
        box.innerHTML = CROWN;
    });
}

function fixLinks(){
    document.querySelectorAll('.cw-card a[href^="/spaces/"]').forEach(function(a){
        var slug = a.getAttribute('href').replace('/spaces/', '').split(/[?#]/)[0];
        if (!slug) return;
        var sid = idForSlug(slug);
        if (!sid) return; // Cache noch nicht da -> naechster Tick
        a.setAttribute('href', '/dashboard?openSpace=' + sid);
        a.removeAttribute('data-link'); // echter Reload, damit openSpace greift
    });
}

function run(){
    try { fixLinks(); fixIcons(); } catch(e){}
}

run();
setInterval(run, 1500);
})();
