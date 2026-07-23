/**
 * member-composer-points-hint.js v1.0
 * Live-Hinweis im Composer: "Noch X Zeichen fuer +N Punkte".
 *
 * Hintergrund: MemberActivityHooks::MIN_POST_CHARS (Backend, v2.8 = 40)
 * vergibt Post-Punkte erst ab 40 bereinigten Zeichen (Anti-Farming).
 * Kurze Posts bekamen wortlos nichts -> wirkte wie ein Bug.
 * Dieser Patch macht die Regel im UI sichtbar, bevor gepostet wird.
 *
 * Bewusst KEIN MutationObserver auf document.body/subtree (CPU-Freeze-Regel).
 * Stattdessen: leichtes Polling nur nach Textarea-IDs + Listener am Element.
 *
 * Laedt nach: member-wa-composer-extras.js
 */
(function () {
'use strict';

/* Muss mit MemberActivityHooks::MIN_POST_CHARS uebereinstimmen. */
var MIN_CHARS = 40;

/* Fallback-Punkte, bis /gamification/earn-rules geladen ist. */
var POST_POINTS = null;

/* Composer-Textareas (aus member-wa-composer-extras.js) */
var TA_IDS = ['wfc-ta', 'wa-post-ta', 'cf-post-ta', 'post-content'];

var HINT_CLASS = 'gl-cph-hint';

/* ── Punkte-Regel einmalig laden ── */
function loadPoints() {
    if (typeof API === 'undefined' || !API.get) return;
    API.get('/gamification/earn-rules').then(function (data) {
        var rules = (data && (data.rules || data.data || data)) || [];
        if (!Array.isArray(rules)) return;
        for (var i = 0; i < rules.length; i++) {
            if (rules[i] && rules[i].action_key === 'community_post') {
                var p = parseInt(rules[i].points, 10);
                if (p > 0) POST_POINTS = p;
                refreshAll();
                return;
            }
        }
    }).catch(function () {});
}

/* ── Bereinigte Laenge wie im Backend (strip_tags + trim) ── */
function cleanLen(val) {
    var s = (val || '').replace(/<[^>]*>/g, '').trim();
    return s.length;
}

/* ── Hint-Element zu einer Textarea holen/erzeugen ── */
function getHint(ta) {
    var existing = ta.parentNode && ta.parentNode.querySelector('.' + HINT_CLASS);
    if (existing) return existing;
    if (!ta.parentNode) return null;

    var el = document.createElement('div');
    el.className = HINT_CLASS;
    el.style.cssText =
        'font-size:12px;line-height:1.35;margin:6px 2px 0;' +
        'display:flex;align-items:center;gap:6px;' +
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

    /* Leeres Feld -> Hinweis ausblenden (kein Rauschen) */
    if (len === 0) {
        el.style.display = 'none';
        return;
    }
    el.style.display = 'flex';

    if (len >= MIN_CHARS) {
        el.style.color = '#059669';
        el.innerHTML = '\u2713 <span>Dieser Beitrag z\u00e4hlt' +
            (pts ? ' \u2014 <b>+' + pts + ' Punkte</b>' : ' f\u00fcr Punkte') +
            '</span>';
    } else {
        var missing = MIN_CHARS - len;
        el.style.color = '#92400e';
        el.innerHTML = '\u270D\uFE0F <span>Noch <b>' + missing + '</b> Zeichen' +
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
function scan() {
    for (var i = 0; i < TA_IDS.length; i++) {
        var ta = document.getElementById(TA_IDS[i]);
        if (ta && ta.offsetParent !== null) bind(ta);
    }
}

/* ── Init ── */
function init() {
    loadPoints();
    scan();
    setInterval(scan, 1200);

    /* Nach erfolgreichem Post: Hint zuruecksetzen */
    document.addEventListener('glPointsRefresh', function () {
        setTimeout(refreshAll, 300);
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    setTimeout(init, 400);
}

})();
