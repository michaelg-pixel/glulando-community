/**
 * glulando.de Lite — Register Bot-Shield v1.0
 * 03.05.2026 — Honeypot-Schutz fuer alle Registrierungs-Formulare.
 *
 * Was es macht:
 *  1) Injiziert ein unsichtbares Feld _hp in jedes Form, das ein
 *     <input name="email"> enthaelt (Auth- und Member-Register-Forms).
 *  2) Wrappt Auth.register() um den _hp-Wert in den JSON-Payload zu mergen.
 *
 * Effekt:
 *  - Echte User sehen das Feld nicht, fuellen es nicht aus -> alles normal.
 *  - Bots fuellen meist alle Felder aus -> Backend liefert silent 200 OK
 *    OHNE Mail zu versenden. Bot glaubt es hat geklappt, Mailjet bleibt sauber.
 *
 * Reihenfolge: Laedt NACH auth-register-doi-patch.js, daher wrappt es
 * dessen bereits gepatchte Auth.register-Version (Wrapper-Chain).
 */
(function () {
    'use strict';

    var HP_NAME = '_hp';

    function injectHoneypot() {
        var forms = document.querySelectorAll('form');
        for (var i = 0; i < forms.length; i++) {
            var form = forms[i];
            if (form.querySelector('input[name="' + HP_NAME + '"]')) continue;
            // Nur Forms mit Email-Input (Auth-Forms)
            if (!form.querySelector('input[name="email"]')) continue;

            var hp = document.createElement('input');
            hp.type = 'text';
            hp.name = HP_NAME;
            hp.value = '';
            hp.tabIndex = -1;
            hp.autocomplete = 'off';
            hp.setAttribute('aria-hidden', 'true');
            hp.setAttribute('data-bot-shield', '1');
            // Visuell komplett unsichtbar, aber im DOM vorhanden
            hp.style.cssText = [
                'position:absolute',
                'left:-9999px',
                'top:auto',
                'width:1px',
                'height:1px',
                'overflow:hidden',
                'opacity:0',
                'pointer-events:none'
            ].join(';!important;') + ';';
            form.appendChild(hp);
        }
    }

    function readHoneypotValue() {
        var hp = document.querySelector('input[name="' + HP_NAME + '"][data-bot-shield="1"]');
        return hp ? (hp.value || '') : '';
    }

    function patchAuthRegister() {
        if (typeof Auth === 'undefined' || !Auth.register) return false;
        if (Auth.__hpPatchApplied) return true;
        Auth.__hpPatchApplied = true;

        var orig = Auth.register;
        Auth.register = function (formData) {
            var payload = Object.assign({}, formData || {});
            var hpVal = readHoneypotValue();
            if (typeof payload._hp === 'undefined') payload._hp = hpVal;
            return orig.call(this, payload);
        };
        return true;
    }

    // DOM-Watcher: faengt SPA-Re-Renders auf
    function startObserver() {
        if (!document.body) return;
        try {
            var obs = new MutationObserver(function () { injectHoneypot(); });
            obs.observe(document.body, { childList: true, subtree: true });
        } catch (e) { /* alte Browser ignorieren */ }
    }

    function boot() {
        injectHoneypot();
        if (!patchAuthRegister()) {
            setTimeout(boot, 150);
            return;
        }
        startObserver();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
