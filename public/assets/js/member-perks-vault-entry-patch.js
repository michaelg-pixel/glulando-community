/**
 * member-perks-vault-entry-patch.js v1.0
 *
 * Problem: "Mein Tresor" (member-perks-vault.js) hatte nur einen Floating-Button
 *   (#m-pv-fab), der NUR erschien wenn gerade ungenutzte Items da sind. Sobald
 *   der Post-Boost-Voucher eingesetzt war, verschwand das Geschenk-Symbol wieder
 *   -> Member findet seine eingeloesten Sachen nicht.
 *
 * Fix: Dauerhafter 🎁-Button in der Header-Icon-Zeile (#gl-hdr-icons, neben
 *   Glocke / DM / Punkte-Chip). Immer sichtbar, oranger Punkt wenn ungenutzte
 *   Items vorliegen (spiegelt data-vault vom Punkte-Chip, kein Extra-API-Call).
 *   Der alte Floating-Button wird ausgeblendet -> nur ein Einstiegspunkt.
 *
 * Non-invasiv: kein Eingriff in member-perks-vault.js, nutzt window.OpenMyVault().
 * Laedt NACH member-perks-vault*.js und member-header-icons-row-patch.js.
 */
(function () {
    'use strict';
    if (window.__mPvEntryBooted) return;
    window.__mPvEntryBooted = true;

    var BTN_ID = 'm-pv-hdr';

    function isMember() {
        return typeof State !== 'undefined' && State.user && State.user.role === 'member';
    }

    function injectCSS() {
        if (document.getElementById('m-pv-entry-css')) return;
        var s = document.createElement('style');
        s.id = 'm-pv-entry-css';
        s.textContent = [
            '#m-pv-fab{display:none !important}',
            '#' + BTN_ID + '{position:relative;width:38px;height:38px;border-radius:50%;',
            'border:none;cursor:pointer;display:flex;align-items:center;justify-content:center;',
            'font-size:18px;line-height:1;flex-shrink:0;',
            'background:linear-gradient(135deg,#FFD700,#FF6B35);color:#fff;',
            'box-shadow:0 2px 8px rgba(255,107,53,.35)}',
            '#' + BTN_ID + ':active{transform:scale(.94)}',
            '#' + BTN_ID + '[data-new="1"]::after{content:"";position:absolute;top:1px;right:1px;',
            'width:10px;height:10px;border-radius:50%;background:#FF3B30;',
            'border:2px solid rgba(0,0,0,.25)}',
            '@media(max-width:768px){',
            '#' + BTN_ID + '{width:36px;height:36px;font-size:17px}}',
        ].join('');
        document.head.appendChild(s);
    }

    function openVault() {
        if (typeof window.OpenMyVault === 'function') { window.OpenMyVault(); return; }
        if (typeof Toast !== 'undefined') Toast.info('Tresor wird geladen \u2026');
        setTimeout(function () {
            if (typeof window.OpenMyVault === 'function') window.OpenMyVault();
            else if (typeof Toast !== 'undefined') Toast.error('Tresor nicht verfuegbar');
        }, 1200);
    }

    function ensureButton() {
        if (!isMember()) return;
        var host = document.getElementById('gl-hdr-icons');
        if (!host) return;
        var btn = document.getElementById(BTN_ID);
        if (!btn) {
            btn = document.createElement('button');
            btn.id = BTN_ID;
            btn.type = 'button';
            btn.title = 'Mein Tresor';
            btn.setAttribute('aria-label', 'Mein Tresor');
            btn.innerHTML = '\u{1F381}';
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                openVault();
            });
        }
        if (btn.parentNode !== host) host.appendChild(btn);

        // Neu-Punkt spiegelt den Vault-Status vom Punkte-Chip
        var chip = document.getElementById('m-rew-chip');
        if (chip && chip.getAttribute('data-vault') === '1') btn.setAttribute('data-new', '1');
        else btn.removeAttribute('data-new');
    }

    function init() {
        injectCSS();
        ensureButton();
        setInterval(ensureButton, 1000);
    }

    var tries = 0;
    var bootInt = setInterval(function () {
        tries++;
        if (typeof State !== 'undefined' && State.user && State.user.role) {
            clearInterval(bootInt);
            if (isMember()) init();
            return;
        }
        if (tries > 120) clearInterval(bootInt);
    }, 500);
})();
