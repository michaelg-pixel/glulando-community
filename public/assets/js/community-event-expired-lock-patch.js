/**
 * community-event-expired-lock-patch.js v1.0
 * Sperrt RSVP-Buttons, Reactions und Kommentar-Button in Event-Cards,
 * sobald das Event-Ende (+30 Min Buffer) ueberschritten ist.
 *
 * Nicht-invasiv: Wrappt GLEventUI._renderEventBanner und refreshed periodisch.
 * Das Event-Banner selbst (Datum/Uhrzeit/Ort) bleibt sichtbar inkl. "Beendet"-Badge.
 *
 * Triggert auch fuer Cards die nach dem Render durch Live-Refresh aktualisiert werden.
 */
(function(){
'use strict';

var BUFFER_MIN  = 30;     // Buffer nach Event-Ende bevor gesperrt wird
var REFRESH_MS  = 60000;  // jede Minute Status pruefen

function injectCSS(){
    if(document.getElementById('ev-expired-css')) return;
    var s = document.createElement('style'); s.id = 'ev-expired-css';
    s.textContent = [
        '.gl-evt-ended-badge{display:inline-flex;align-items:center;gap:5px;margin-left:8px;padding:2px 8px;background:#94a3b8;color:#fff;border-radius:6px;font-size:10px;font-weight:700;letter-spacing:.3px;text-transform:uppercase;flex-shrink:0;white-space:nowrap}',
        '.gl-evt-ended-note{margin:6px 14px 0;padding:8px 12px;background:#f1f5f9;border:1px dashed #cbd5e1;border-radius:8px;color:#64748b;font-size:12px;text-align:center;line-height:1.4}',
        '.feed-post.gl-evt-locked .gl-evt-rsvp button{opacity:.5;cursor:not-allowed !important;background:#f1f5f9 !important;color:#94a3b8 !important;border:1px solid #e2e8f0 !important;font-weight:500 !important;pointer-events:none}',
        '.feed-post.gl-evt-locked .wfc-actions{opacity:.55;pointer-events:none;filter:grayscale(.4)}',
        '.feed-post.gl-evt-locked .comment-toggle{pointer-events:none;cursor:not-allowed}',
        '.feed-post.gl-evt-locked .wfc-stats .comment-toggle{pointer-events:auto}',
        '@media(max-width:480px){.gl-evt-ended-badge{font-size:9px;padding:2px 6px}}'
    ].join('\n');
    document.head.appendChild(s);
}

function isExpired(ev){
    if(!ev || !ev.starts_at) return false;
    var start = new Date(ev.starts_at).getTime();
    if(isNaN(start)) return false;
    var dur = parseInt(ev.duration_min || 60, 10);
    var endWithBuffer = start + (dur + BUFFER_MIN) * 60000;
    return Date.now() > endWithBuffer;
}

function lockCard(card, ev){
    if(!card || card.classList.contains('gl-evt-locked')) return;
    card.classList.add('gl-evt-locked');

    // "Beendet"-Badge in den Banner-Header (neben Datum) setzen
    var banner = card.querySelector('.gl-evt-banner');
    if(banner && !banner.querySelector('.gl-evt-ended-badge')){
        var info = banner.querySelector('div[style*="flex:1"]');
        var titleRow = info ? info.firstElementChild : null;
        if(titleRow){
            var b = document.createElement('span');
            b.className = 'gl-evt-ended-badge';
            b.textContent = '\u2713 Beendet';
            titleRow.appendChild(b);
        }
    }

    // RSVP-Buttons hart entfernen ist zu invasiv (Counts gehen verloren).
    // Stattdessen disabled via CSS + JS-Guard
    var rsvpWrap = card.querySelector('.gl-evt-rsvp');
    if(rsvpWrap){
        rsvpWrap.querySelectorAll('button').forEach(function(btn){
            btn.disabled = true;
            btn.setAttribute('aria-disabled', 'true');
            btn.setAttribute('title', 'Event ist beendet');
        });
    }

    // Hinweis-Box einfuegen (falls noch nicht vorhanden) - nur wenn RSVP aktiv war
    if(rsvpWrap && !card.querySelector('.gl-evt-ended-note')){
        var note = document.createElement('div');
        note.className = 'gl-evt-ended-note';
        note.innerHTML = '\u{1F512} Dieser Termin ist beendet \u2014 keine R\u00fcckmeldung mehr m\u00f6glich.';
        rsvpWrap.parentNode.insertBefore(note, rsvpWrap.nextSibling);
    }
}

function checkCard(card){
    if(!card) return;
    var post = card.__glEventData;
    var ev = post && post.event;
    if(!ev) return;
    if(isExpired(ev)) lockCard(card, ev);
}

function scanAll(){
    document.querySelectorAll('.feed-post[data-post-id]').forEach(checkCard);
}

function hookEventUI(){
    if(typeof window.GLEventUI === 'undefined' || !window.GLEventUI._renderEventBanner){
        return setTimeout(hookEventUI, 300);
    }
    if(window.GLEventUI.__expiredLockHooked) return;
    window.GLEventUI.__expiredLockHooked = true;

    var orig = window.GLEventUI._renderEventBanner.bind(window.GLEventUI);
    window.GLEventUI._renderEventBanner = function(card, post){
        orig(card, post);
        try {
            // Post-Daten am Card cachen (falls join-button-patch das nicht macht)
            if(post && post.event){ card.__glEventData = post; }
            if(isExpired(post && post.event)) lockCard(card, post.event);
        } catch(e) { /* silent */ }
    };
}

function init(){
    injectCSS();
    hookEventUI();
    // Periodisch: Events die waehrend Browse-Session ablaufen
    setInterval(scanAll, REFRESH_MS);
    // Initial-Scan nach kurzer Verzoegerung (Feed laedt async)
    setTimeout(scanAll, 1500);
    setTimeout(scanAll, 4000);
}

if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
})();
