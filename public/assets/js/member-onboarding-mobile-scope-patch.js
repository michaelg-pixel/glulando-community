/**
 * member-onboarding-mobile-scope-patch.js v1.1 (08.08.2026)
 *
 * Behebt zwei Ursachen dafuer, dass neue Mitglieder auf dem Handy WEDER die
 * Willkommens-Tour NOCH die "Erste Schritte"-Karte sehen:
 *
 * (A) GERAETEWEITE MARKER: member-onboarding-tour.js speichert
 *     'gl_obtour_done', member-onboarding-checklist.js 'gl_obcl_dismissed' —
 *     beide OHNE User-Bezug. Meldet sich auf demselben Handy ein zweiter
 *     Account an (Testkonten, Familie, geteiltes Geraet), gilt die Tour sofort
 *     als gesehen und die Karte als ausgeblendet. Der Tour-Boot-Loop bricht
 *     bereits im ersten Tick ab (lsDone() -> clearInterval), es wird also auch
 *     keine Zeile in member_tour_status geschrieben.
 *     Fix: User-ID aus dem JWT lesen; wechselt sie, werden beide Marker
 *     zurueckgesetzt.
 *     v1.1: Beim ERSTEN Lauf (noch keine gespeicherte User-ID) entscheidet der
 *     Server: nur wenn /engagement/tour-status KEIN completed meldet, werden
 *     die Marker geloescht. Bestandsmitglieder sehen die Tour nicht erneut,
 *     ein aktuell betroffenes Testkonto aber sofort.
 *
 * (B) MOBILE SICHTBARKEIT: Die Karte haengt in .wa-list. Sobald der Feed offen
 *     ist (#wa-shell.wa-show-ct), blendet member-wa-mobile.css .wa-list per
 *     display:none aus — die Karte ist im DOM, aber unsichtbar. Fix: ein
 *     kompakter Chip ueber der Tab-Leiste, der zurueck zur Liste fuehrt.
 *
 * Bewusst additiv: keine Aenderung an den beiden Originaldateien.
 * Muss VOR member-onboarding-checklist.js geladen werden.
 */
(function () {
'use strict';

var K_UID = 'gl_ob_uid';
var K_TOUR = 'gl_obtour_done';
var K_CL = 'gl_obcl_dismissed';
var CHIP_ID = 'gl-obmc-chip';

function ls(fn) { try { return fn(); } catch (e) { return null; } }

// ── (A) User-Scope ───────────────────────────────────────────
function uidFromToken() {
    return ls(function () {
        var t = localStorage.getItem('gl_token');
        if (!t) return 0;
        var parts = String(t).split('.');
        if (parts.length < 2) return 0;
        var b = parts[1].replace(/-/g, '+').replace(/_/g, '/');
        while (b.length % 4) b += '=';
        var payload = JSON.parse(atob(b));
        return parseInt(payload.sub || 0, 10) || 0;
    }) || 0;
}

var scoped = false;
var userChanged = false;

function applyScope() {
    if (scoped) return;
    var uid = uidFromToken();
    if (!uid) return;
    scoped = true;
    var last = ls(function () { return localStorage.getItem(K_UID); });
    if (last === String(uid)) return;
    ls(function () { localStorage.setItem(K_UID, String(uid)); });
    if (last === null || last === undefined) {
        // Erstlauf nach Deploy: der Marker kann von einem FREMDEN Account auf
        // diesem Geraet stammen. Server entscheidet (member_tour_status).
        verifyOnServer();
        return;
    }
    resetMarkers();
}

function resetMarkers() {
    ls(function () { localStorage.removeItem(K_TOUR); });
    ls(function () { localStorage.removeItem(K_CL); });
    userChanged = true;
}

// Einmalige Server-Gegenpruefung beim Erstlauf: nur wenn die Tour laut
// Backend NICHT abgeschlossen ist, werden die Geraete-Marker geloescht.
// Bestandsmitglieder sehen die Tour dadurch nicht erneut.
function verifyOnServer() {
    var done = ls(function () { return localStorage.getItem(K_TOUR) === '1'; });
    if (!done) return;
    var tries = 0;
    var iv = setInterval(function () {
        tries++;
        if (tries > 40) { clearInterval(iv); return; }
        if (typeof API === 'undefined' || typeof API.get !== 'function') return;
        clearInterval(iv);
        API.get('/engagement/tour-status').then(function (r) {
            if (!(r && r.completed)) resetMarkers();
        }).catch(function () {});
    }, 500);
}

applyScope();

var scopeTries = 0;
var scopeInt = setInterval(function () {
    scopeTries++;
    applyScope();
    if (scoped || scopeTries > 60) clearInterval(scopeInt);
}, 600);

// Hat der Tour-Loop wegen des alten Markers schon aufgegeben, starten wir
// die Tour einmalig selbst — aber erst wenn Dashboard steht und das
// Welcome-Popup zu ist. startTour() hat eigene Guards gegen Doppelstart.
var kicked = false;
var kickTries = 0;
var kickInt = setInterval(function () {
    kickTries++;
    if (kicked || kickTries > 300) { clearInterval(kickInt); return; }
    if (!userChanged) return;
    if (location.pathname !== '/dashboard') return;
    if (document.getElementById('member-welcome-modal')) return;
    if (document.getElementById('gl-onbtour-overlay')) { kicked = true; clearInterval(kickInt); return; }
    if (typeof State === 'undefined' || !State.user) return;
    var role = State.user.role;
    if (role !== 'member' && role !== 'free') { kicked = true; clearInterval(kickInt); return; }
    kicked = true;
    clearInterval(kickInt);
    setTimeout(function () {
        try { window.dispatchEvent(new CustomEvent('gl:start-onbtour')); } catch (e) {}
    }, 1500);
}, 1000);

// ── (B) Mobile-Chip zur Checkliste ───────────────────────────
function injectCSS() {
    if (document.getElementById('gl-obmc-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-obmc-css';
    s.textContent = [
        '#' + CHIP_ID + '{position:fixed;left:12px;bottom:76px;z-index:75;display:flex;',
        'align-items:center;gap:7px;padding:9px 14px;border:none;border-radius:22px;',
        'background:linear-gradient(135deg,#00a884,#22d3ee);color:#fff;font-size:13px;',
        'font-weight:700;font-family:inherit;line-height:1;cursor:pointer;',
        'box-shadow:0 4px 14px rgba(0,168,132,.35);-webkit-tap-highlight-color:transparent;',
        'max-width:calc(100vw - 96px);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
        '#' + CHIP_ID + ':active{transform:scale(.96)}',
        '#' + CHIP_ID + ' .gl-obmc-n{background:rgba(255,255,255,.28);border-radius:10px;',
        'padding:2px 7px;font-size:11.5px}'
    ].join('');
    document.head.appendChild(s);
}

function removeChip() {
    var c = document.getElementById(CHIP_ID);
    if (c) c.remove();
}

function openList() {
    var shell = document.getElementById('wa-shell');
    if (shell) shell.classList.remove('wa-show-ct');
    removeChip();
    setTimeout(function () {
        var card = document.getElementById('gl-obcl-card');
        if (card) { try { card.scrollIntoView({ block: 'center' }); } catch (e) {} }
    }, 250);
}

function tickChip() {
    if (window.innerWidth > 768) { removeChip(); return; }
    if (location.pathname !== '/dashboard') { removeChip(); return; }
    var shell = document.getElementById('wa-shell');
    if (!shell || !shell.classList.contains('wa-show-ct')) { removeChip(); return; }
    var card = document.getElementById('gl-obcl-card');
    if (!card) { removeChip(); return; }
    var open = card.querySelectorAll('.gl-obcl-task:not(.done)').length;
    if (!open) { removeChip(); return; }

    var chip = document.getElementById(CHIP_ID);
    if (!chip) {
        injectCSS();
        chip = document.createElement('button');
        chip.id = CHIP_ID;
        chip.type = 'button';
        chip.setAttribute('aria-label', 'Erste Schritte anzeigen');
        chip.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            openList();
        });
        document.body.appendChild(chip);
    }
    var label = '\uD83D\uDE80 Erste Schritte <span class="gl-obmc-n">' + open + '</span>';
    if (chip.getAttribute('data-n') !== String(open)) {
        chip.setAttribute('data-n', String(open));
        chip.innerHTML = label;
    }
}

setInterval(tickChip, 900);

window.__glObmcLoaded = '1.1';
})();
