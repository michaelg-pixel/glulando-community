/**
 * community-image-lightbox.js v1.0
 *
 * Bilder in Community-Posts (Card-Feed, Detail-Ansicht, geplante Posts
 * via Admin-Calendar) sind klickbar und oeffnen ein Lightbox-Popup zum
 * Vergroessern.
 *
 * Hintergrund:
 *   - community-feed-cards.js  -> .cf-card-media img  (cursor:zoom-in
 *     ist gesetzt, aber KEIN Click-Handler -> Bug, Bilder lassen sich
 *     nicht vergroessern)
 *   - community-post-detail.js -> .post-detail-media img / .post-media img
 *   - member-wa-feed-cards-patch.js -> .wfc-media img hat bereits einen
 *     eigenen Lightbox-Handler (wird hier nicht ueberschrieben)
 *
 * Event-Delegation auf document, damit auch dynamisch nachgeladene
 * Cards (Infinite Scroll, Detail-Ansicht etc.) abgedeckt sind.
 *
 * Mobile-optimiert: viewport-basierte max-Werte, native Pinch-Zoom durch
 * touch-action:pinch-zoom, sicheres Padding fuer Safe-Area.
 */
(function(){
    'use strict';

    var STYLE_ID = 'cil-style';
    var OVERLAY_ID = 'cil-overlay';
    var SELECTOR = '.cf-card-media img, .post-detail-media img, .post-media img';

    function injectStyle(){
        if (document.getElementById(STYLE_ID)) return;
        var s = document.createElement('style');
        s.id = STYLE_ID;
        s.textContent = [
            '#' + OVERLAY_ID + '{',
            '  position:fixed;inset:0;background:rgba(0,0,0,.92);',
            '  display:flex;align-items:center;justify-content:center;',
            '  z-index:99999;cursor:zoom-out;',
            '  padding:env(safe-area-inset-top,12px) 12px env(safe-area-inset-bottom,12px);',
            '  animation:cilFade .15s ease-out;',
            '  touch-action:pinch-zoom;',
            '}',
            '#' + OVERLAY_ID + ' img{',
            '  max-width:100%;max-height:100%;',
            '  object-fit:contain;border-radius:8px;',
            '  box-shadow:0 8px 40px rgba(0,0,0,.4);',
            '  user-select:none;-webkit-user-drag:none;',
            '}',
            '#' + OVERLAY_ID + ' .cil-close{',
            '  position:absolute;top:max(12px,env(safe-area-inset-top));',
            '  right:12px;width:40px;height:40px;border-radius:50%;',
            '  background:rgba(0,0,0,.6);color:#fff;border:none;',
            '  font-size:20px;cursor:pointer;display:flex;',
            '  align-items:center;justify-content:center;',
            '  -webkit-tap-highlight-color:transparent;',
            '}',
            '#' + OVERLAY_ID + ' .cil-close:hover{background:rgba(0,0,0,.85)}',
            '.cf-card-media img,.post-detail-media img,.post-media img{cursor:zoom-in}',
            '@keyframes cilFade{from{opacity:0}to{opacity:1}}'
        ].join('\n');
        (document.head || document.documentElement).appendChild(s);
    }

    function close(){
        var ov = document.getElementById(OVERLAY_ID);
        if (ov) ov.remove();
        document.removeEventListener('keydown', onKey);
        document.body.style.overflow = '';
    }

    function onKey(e){
        if (e.key === 'Escape') close();
    }

    function open(src, alt){
        // Wenn ueber dem Overlay erneut geklickt wird, vorhandenes
        // Overlay schliessen statt zu stapeln.
        if (document.getElementById(OVERLAY_ID)) close();

        injectStyle();

        var ov = document.createElement('div');
        ov.id = OVERLAY_ID;
        ov.setAttribute('role', 'dialog');
        ov.setAttribute('aria-modal', 'true');

        var img = document.createElement('img');
        img.src = src;
        if (alt) img.alt = alt;
        img.draggable = false;

        var btn = document.createElement('button');
        btn.className = 'cil-close';
        btn.setAttribute('aria-label', 'Schliessen');
        btn.innerHTML = '&#10005;';

        ov.appendChild(img);
        ov.appendChild(btn);

        // Klick auf Bild stoppt Schliessen (User will Bild evtl. zoomen)
        img.addEventListener('click', function(e){ e.stopPropagation(); });
        // Klick aufs Overlay (nicht aufs Bild) schliesst
        ov.addEventListener('click', close);
        btn.addEventListener('click', function(e){
            e.stopPropagation();
            close();
        });

        document.body.appendChild(ov);
        document.body.style.overflow = 'hidden';
        document.addEventListener('keydown', onKey);
    }

    // Globale Event-Delegation: faengt auch dynamisch nachgeladene
    // Bilder (Infinite Scroll, Lazy-Cards, geplante Posts).
    document.addEventListener('click', function(e){
        var t = e.target;
        if (!(t instanceof HTMLElement) || t.tagName !== 'IMG') return;
        // Nur Treffer im Feed/Detail-Kontext
        if (!t.matches(SELECTOR)) return;
        // wfc-media wird durch member-wa-feed-cards-patch.js bereits
        // separat behandelt -> nicht doppelt oeffnen
        if (t.closest('.wfc-media')) return;
        // Innerhalb eines Links nicht abfangen (Bild als Link verwendet)
        if (t.closest('a[href]')) return;
        e.preventDefault();
        e.stopPropagation();
        open(t.currentSrc || t.src, t.alt || '');
    }, true);

    // CSS sofort injizieren, damit der zoom-in Cursor sicher ist.
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', injectStyle);
    } else {
        injectStyle();
    }
})();
