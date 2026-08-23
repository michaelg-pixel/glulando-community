/**
 * member-composer-points-hint.js v1.3
 * Live-Hinweis im Composer: "Noch X Zeichen fuer +N Punkte".
 *
 * Hintergrund: MemberActivityHooks::MIN_POST_CHARS (Backend, v2.8 = 40)
 * vergibt Post-Punkte erst ab 40 bereinigten Zeichen (Anti-Farming).
 * Kurze Posts bekamen wortlos nichts -> wirkte wie ein Bug.
 * Dieser Patch macht die Regel im UI sichtbar, BEVOR gepostet wird.
 *
 * v1.3 (23.08.2026): ERSTER-POST-AUSNAHME sichtbar gemacht.
 *  Backend (MemberActivityHooks::onPostCreated v2.7): der ERSTE echte Post
 *  eines Members gibt IMMER Punkte, unabhaengig von MIN_CHARS. Der Composer
 *  zeigte diese Ausnahme bisher NICHT an -> ein neuer Member sah beim
 *  allerersten Post eine Zeichen-Huerde ("Noch 23 Zeichen..."), die fuer
 *  genau diesen Post gar nicht galt, und brach ab statt zu posten.
 *  Status kommt aus der ohnehin schon geladenen Onboarding-Checkliste
 *  (Task 'community_post'.done). null = noch nicht geladen -> altes
 *  Verhalten (kein Regress), true = erster Post -> immer "zaehlt"-Hinweis,
 *  false = normale 40-Zeichen-Regel wie bisher.
 *
 * v1.2 Kontrast-Fix:
 *  - Die Farben (#92400e warn / #059669 ok) waren fuer den hellen
 *    Composer gebaut. Auf dunklen Tenants (#1a2332 o.ae.) ergibt das
 *    ~2.5:1 — unter jedem lesbaren Minimum.
 *  - Statt eines Theme-Flags (body.dark ist nicht in allen Tenants
 *    gesetzt) wird die Helligkeit des tatsaechlichen Hintergrunds
 *    zur Laufzeit gemessen und die Palette danach gewaehlt.
 *
 * v1.1 Bugfixes (Pre-Deploy-Check):
 *  - API.request() liefert bei Fehlern null ZURUECK (kein reject) -> .catch()
 *    feuert nie. Ohne Null-Guard wirft data.rules einen TypeError.
 *  - API kann beim Init noch undefined sein (app.js laedt zuerst, aber
 *    Boot ist async) -> Warte-Loop mit hartem Limit statt einmaligem Check.
 *  - setInterval(scan) lief unbegrenzt -> jetzt Stop, sobald alle
 *    bekannten Composer gebunden sind bzw. nach Limit.
 *
 * Bewusst KEIN MutationObserver auf document.body/subtree (CPU-Freeze-Regel).
 * Stattdessen: leichtes Polling nach Textarea-IDs + Listener am Element.
 *
 * Laedt nach: member-wa-composer-extras.js
 */
(function () {
'use strict';

/* Muss mit MemberActivityHooks::MIN_POST_CHARS uebereinstimmen. */
var MIN_CHARS = 40;

/* Punkte aus earn-rules; null = noch unbekannt -> generischer Text. */
var POST_POINTS = null;

/* v1.3: Ist der naechste Post der ERSTE echte Post des Users?
   null = noch nicht geladen (altes Verhalten), true = ja (Backend vergibt
   immer Punkte, MemberActivityHooks v2.7), false = normale MIN_CHARS-Regel. */
var IS_FIRST_POST = null;

/* Post-Composer-Textareas (aus member-wa-composer-extras.js).
   NICHT 'wa-input' — das ist die einzeilige Chat-Leiste, kein Post-Composer. */
var TA_IDS = ['wfc-ta', 'wa-post-ta', 'cf-post-ta', 'post-content'];

var HINT_CLASS = 'gl-cph-hint';

/* ── Farbpaletten ──
   LIGHT: Amber-800 / Emerald-700  — >4.5:1 auf #fff
   DARK : Amber-400 / Emerald-400  — >7:1 auf #1a2332
   Eine einzelne Farbe kann beides nicht bedienen, daher zwei Sets. */
var PAL_LIGHT = { warn: '#92400e', ok: '#047857' };
var PAL_DARK  = { warn: '#fbbf24', ok: '#34d399' };

/* ── Punkte-Regel einmalig laden (mit Null-Guard) ── */
function loadPoints() {
    if (typeof API === 'undefined' || !API.get) return;
    var p;
    try { p = API.get('/gamification/earn-rules'); } catch (e) { return; }
    if (!p || typeof p.then !== 'function') return;

    p.then(function (data) {
        /* API.request gibt bei Fehler/401 null zurueck -> hart abfangen. */
        if (!data) return;
        var rules = data.rules || data.data || data;
        if (!Array.isArray(rules)) return;
        for (var i = 0; i < rules.length; i++) {
            if (rules[i] && rules[i].action_key === 'community_post') {
                var pts = parseInt(rules[i].points, 10);
                if (pts > 0) { POST_POINTS = pts; refreshAll(); }
                return;
            }
        }
    }).catch(function () { /* still */ });
}

/* ── v1.3: Erster-Post-Status laden (mit Null-Guard, analog loadPoints).
   Nutzt die ohnehin vorhandene Onboarding-Checkliste (kein neuer Endpoint). ── */
function loadFirstPostStatus() {
    if (typeof API === 'undefined' || !API.get) return;
    var p;
    try { p = API.get('/gamification/onboarding-checklist'); } catch (e) { return; }
    if (!p || typeof p.then !== 'function') return;

    p.then(function (data) {
        if (!data) return;
        var tasks = data.tasks || (data.data && data.data.tasks);
        if (!Array.isArray(tasks)) return;
        for (var i = 0; i < tasks.length; i++) {
            if (tasks[i] && tasks[i].key === 'community_post') {
                IS_FIRST_POST = !tasks[i].done;
                refreshAll();
                return;
            }
        }
    }).catch(function () { /* still: bleibt null -> altes Verhalten */ });
}

/* ── Bereinigte Laenge wie im Backend (strip_tags + trim) ── */
function cleanLen(val) {
    return (val || '').replace(/<[^>]*>/g, '').trim().length;
}

/* ── Relative Helligkeit des ersten deckenden Hintergrunds oberhalb ──
   Laeuft max. 12 Ebenen hoch; findet er nichts, wird "hell" angenommen
   (bisheriges Verhalten, also kein Regress fuer helle Tenants). */
function bgLuminance(el) {
    var node = el, hops = 0;
    while (node && node.nodeType === 1 && hops++ < 12) {
        var bg = '';
        try { bg = window.getComputedStyle(node).backgroundColor || ''; } catch (e) {}
        var m = bg.match(/rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*(?:,\s*([\d.]+)\s*)?\)/);
        if (m && (m[4] === undefined || parseFloat(m[4]) > 0.5)) {
            return (0.2126 * (+m[1]) + 0.7152 * (+m[2]) + 0.0722 * (+m[3])) / 255;
        }
        node = node.parentElement;
    }
    return 1;
}

function paletteFor(el) {
    return bgLuminance(el) < 0.45 ? PAL_DARK : PAL_LIGHT;
}

/* ── Hint-Element zu einer Textarea holen/erzeugen ── */
function getHint(ta) {
    if (!ta.parentNode) return null;
    var existing = ta.parentNode.querySelector('.' + HINT_CLASS);
    if (existing) return existing;

    var el = document.createElement('div');
    el.className = HINT_CLASS;
    el.style.cssText =
        'font-size:12px;line-height:1.35;margin:6px 2px 0;' +
        'display:flex;align-items:center;gap:6px;font-weight:500;' +
        'font-family:inherit;transition:color .15s;';
    ta.parentNode.insertBefore(el, ta.nextSibling);
    return el;
}

/* ── Hint-Text setzen ── */
function render(ta) {
    var el = getHint(ta);
    if (!el) return;

    var len = cleanLen(ta.value);
    var pts = POST_POINTS;

    /* Leeres Feld -> ausblenden (kein visuelles Rauschen) */
    if (len === 0) { el.style.display = 'none'; return; }
    el.style.display = 'flex';

    var pal = paletteFor(el);

    /* v1.3: Backend-Ausnahme (MemberActivityHooks v2.7) — der erste echte
       Post eines Members gibt IMMER Punkte, egal wie kurz. Ohne diesen Fall
       zeigte der Composer beim ersten Post eine Zeichen-Huerde, die fuer
       diesen Post technisch gar nicht existierte. */
    if (IS_FIRST_POST === true) {
        el.style.color = pal.ok;
        el.innerHTML = '\u2713 <span>Dein erster Beitrag z\u00e4hlt immer' +
            (pts ? ' \u2014 <b>+' + pts + ' Punkte</b>' : ' f\u00fcr Punkte') +
            '</span>';
        return;
    }

    if (len >= MIN_CHARS) {
        el.style.color = pal.ok;
        el.innerHTML = '\u2713 <span>Dieser Beitrag z\u00e4hlt' +
            (pts ? ' \u2014 <b>+' + pts + ' Punkte</b>' : ' f\u00fcr Punkte') +
            '</span>';
    } else {
        el.style.color = pal.warn;
        el.innerHTML = '\u270D\uFE0F <span>Noch <b>' + (MIN_CHARS - len) +
            '</b> Zeichen' +
            (pts ? ' f\u00fcr <b>+' + pts + ' Punkte</b>' : ' f\u00fcr Punkte') +
            '</span>';
    }
}

function refreshAll() {
    for (var i = 0; i < TA_IDS.length; i++) {
        var ta = document.getElementById(TA_IDS[i]);
        if (ta && ta.dataset.cphBound === '1') render(ta);
    }
}

/* ── Textarea anbinden (idempotent) ── */
function bind(ta) {
    if (!ta || ta.dataset.cphBound === '1') return;
    ta.dataset.cphBound = '1';
    ta.addEventListener('input', function () { render(ta); });
    ta.addEventListener('focus', function () { render(ta); });
    render(ta);
}

/* ── Leichtes Polling statt body-MutationObserver ── */
var _scanTicks = 0;
var _scanTimer = null;
var SCAN_MAX_TICKS = 400; /* ~8 Min bei 1200ms, dann Ruhe */

function scan() {
    for (var i = 0; i < TA_IDS.length; i++) {
        var ta = document.getElementById(TA_IDS[i]);
        if (ta && ta.offsetParent !== null) bind(ta);
    }
    if (++_scanTicks > SCAN_MAX_TICKS && _scanTimer) {
        clearInterval(_scanTimer);
        _scanTimer = null;
    }
}

/* ── Auf API warten (Boot ist async) ── */
var _apiWaits = 0;
function whenApiReady(cb) {
    if (typeof API !== 'undefined' && API.get) { cb(); return; }
    if (++_apiWaits > 40) return; /* max ~12s, dann aufgeben */
    setTimeout(function () { whenApiReady(cb); }, 300);
}

/* ── Init ── */
function init() {
    whenApiReady(loadPoints);
    whenApiReady(loadFirstPostStatus);
    scan();
    _scanTimer = setInterval(scan, 1200);

    /* Nach erfolgreichem Post: Hint neu bewerten (Textarea wurde geleert) */
    document.addEventListener('glPointsRefresh', function () {
        setTimeout(refreshAll, 300);
        /* v1.3: Nach dem ersten Post ist community_post erledigt -> Status
           neu laden, damit ab dem 2. Post wieder die normale 40-Zeichen-
           Regel angezeigt wird. */
        IS_FIRST_POST = null;
        setTimeout(loadFirstPostStatus, 600);
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    setTimeout(init, 400);
}

})();
