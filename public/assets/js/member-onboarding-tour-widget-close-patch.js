/**
 * member-onboarding-tour-widget-close-patch.js v1.0 (08.08.2026)
 *
 * Problem (nur Mobile/Tablet, < 1280px):
 *  Der vorletzte Tour-Step oeffnet ueber openWidgets() den Widget-Drawer,
 *  um die Karte "Mein Werbelink" zu zeigen. Der Drawer startet aber immer
 *  auf Tab "Community" (_activeTab='community'), die Referral-Karte ist ein
 *  USER-Widget und liegt unter Tab "Meine".
 *  -> findReferralWidget() findet nichts, der Step zeigt nur den Ersatztext,
 *     und die Tour endet im offenen, leer wirkenden Drawer.
 *  Auf Desktop (>=1280px) faellt das nicht auf, weil dort die gepinnte
 *  Spalte beide Bereiche untereinander rendert.
 *
 * Fix (rein additiv, Basisdateien unangetastet):
 *  1) Solange die Tour laeuft und der Drawer offen ist: Tab "Meine"
 *     aktivieren (max. 3 Klicks, idempotent ueber .active-Pruefung).
 *  2) Sobald der Spotlight kein Ziel mehr hat (= Steps nach dem Werbelink),
 *     Drawer wieder schliessen. Grace-Zeit 2,5s, damit der Referral-Step
 *     nicht abgeschossen wird, bevor er gerendert hat.
 *  3) Beim Tour-Ende (Overlay weg) Drawer schliessen und zurueck in den Feed
 *     scrollen. Hat die Basis-Tour den Composer fokussiert (Abschluss mit
 *     "Los geht's"), wird nicht gescrollt - sonst springt die Ansicht.
 *
 * Laedt NACH member-onboarding-tour.js und community-widgets-sidebar.js.
 */
(function () {
'use strict';

var OV_ID = 'gl-onbtour-overlay';
var GRACE_MS = 2500;
var TICK_MS = 400;
var MAX_TAB_CLICKS = 3;

var _openedAt = 0;
var _tabClicks = 0;
var _wasTour = false;

function tourActive() { return !!document.getElementById(OV_ID); }

function drawerEl() { return document.getElementById('cw-drawer'); }

function drawerOpen() {
    var d = drawerEl();
    return !!(d && d.classList.contains('cw-d-open'));
}

/** Spotlight ohne Ziel -> Step zeigt nur die Sprechblase (sel:null). */
function spotHidden() {
    var s = document.getElementById('gl-obt-spot');
    return !!(s && s.style.display === 'none');
}

function closeDrawer() {
    var btn = document.getElementById('cw-d-close');
    if (btn) { try { btn.click(); return; } catch (e) {} }
    var d = drawerEl();
    if (d) d.classList.remove('cw-d-open');
    var bd = document.getElementById('cw-backdrop');
    if (bd) bd.classList.remove('cw-d-open');
}

/** Tab "Meine" aktivieren, damit my_referral ueberhaupt im DOM ist. */
function ensureUserTab() {
    if (_tabClicks >= MAX_TAB_CLICKS) return;
    var d = drawerEl();
    if (!d) return;
    var tab = d.querySelector('.cw-tab[data-tab="user"]');
    if (!tab || tab.classList.contains('active')) return;
    _tabClicks++;
    try { tab.click(); } catch (e) {}
}

/** Zurueck in den Feed - aber nur, wenn kein Eingabefeld den Fokus hat. */
function backToFeed() {
    var ae = document.activeElement;
    if (ae && (ae.tagName === 'TEXTAREA' || ae.tagName === 'INPUT')) return;
    var ct = document.querySelector('#wa-ct, .wa-ct');
    try {
        if (ct && ct.scrollHeight > ct.clientHeight + 10) {
            ct.scrollTo({ top: 0, behavior: 'smooth' });
        } else {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    } catch (e) {}
}

setInterval(function () {
    var open = drawerOpen();
    if (open && !_openedAt) _openedAt = Date.now();
    if (!open) _openedAt = 0;

    if (tourActive()) {
        _wasTour = true;
        if (!open) return;
        ensureUserTab();
        if (spotHidden() && _openedAt && (Date.now() - _openedAt) > GRACE_MS) {
            closeDrawer();
        }
        return;
    }

    if (_wasTour) {
        _wasTour = false;
        _tabClicks = 0;
        if (open) closeDrawer();
        setTimeout(backToFeed, 800);
    }
}, TICK_MS);

window.__glObtourWidgetClose = '1.0';
})();
