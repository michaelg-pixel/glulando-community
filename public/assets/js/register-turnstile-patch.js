/**
 * glulando.de Lite — Register Turnstile Patch v1.0
 * 03.05.2026 — Cloudflare Turnstile Bot-Challenge fuer Register-Forms.
 *
 * Aktiviert sich nur wenn window.__GLULANDO__.turnstileSiteKey gesetzt ist
 * (vom Backend in app.php aus TURNSTILE_SITE_KEY env-Var). Wenn leer ->
 * Patch ist no-op, Honeypot bleibt einzige Schutzschicht.
 *
 * Was es macht:
 *  1) Laedt das Cloudflare Turnstile-Script lazy.
 *  2) Injiziert ein <div class="cf-turnstile"> in jedes Register-Form.
 *  3) Wrappt Auth.register() um den Token in den Payload zu mergen.
 *  4) Resetet das Widget bei Auth-Fehler, damit User nochmal probieren kann.
 *
 * Reihenfolge: Laedt NACH register-bot-shield.js, daher kommt der
 * Honeypot-Wrapper VOR dem Turnstile-Wrapper in der Wrapper-Chain.
 */
(function () {
    'use strict';

    var SITE_KEY = (window.__GLULANDO__ && window.__GLULANDO__.turnstileSiteKey) || '';
    if (!SITE_KEY) return;

    var SCRIPT_URL = 'https://challenges.cloudflare.com/turnstile/v0/api.js?onload=__glTurnstileLoaded&render=explicit';
    var WIDGET_CLASS = 'gl-turnstile-widget';
    var renderedForms = new WeakSet();
    var widgetIds = new WeakMap();

    function loadScriptOnce() {
        if (window.__glTurnstileScriptLoaded) return;
        window.__glTurnstileScriptLoaded = true;
        window.__glTurnstileLoaded = function () {
            window.__glTurnstileReady = true;
            renderAllForms();
        };
        var s = document.createElement('script');
        s.src = SCRIPT_URL;
        s.async = true;
        s.defer = true;
        document.head.appendChild(s);
    }

    function renderInForm(form) {
        if (!window.turnstile || !form || renderedForms.has(form)) return;
        if (!form.querySelector('input[name="email"]')) return;

        var slot = form.querySelector('.' + WIDGET_CLASS);
        if (!slot) {
            slot = document.createElement('div');
            slot.className = WIDGET_CLASS;
            slot.style.cssText = 'margin:14px 0;display:flex;justify-content:center;';
            // Vor Submit-Button einfuegen, sonst ans Ende
            var submitBtn = form.querySelector('button[type="submit"], button.btn-primary, .btn-block');
            if (submitBtn && submitBtn.parentNode === form) {
                form.insertBefore(slot, submitBtn);
            } else {
                form.appendChild(slot);
            }
        }

        try {
            var id = window.turnstile.render(slot, {
                sitekey: SITE_KEY,
                theme: 'auto',
                size: 'flexible'
            });
            widgetIds.set(form, id);
            renderedForms.add(form);
        } catch (e) {
            console.warn('[Turnstile] render failed:', e);
        }
    }

    function renderAllForms() {
        var forms = document.querySelectorAll('form');
        for (var i = 0; i < forms.length; i++) {
            renderInForm(forms[i]);
        }
    }

    function getCurrentToken() {
        var input = document.querySelector('input[name="cf-turnstile-response"]');
        return input ? (input.value || '') : '';
    }

    function resetCurrentWidget() {
        var forms = document.querySelectorAll('form');
        for (var i = 0; i < forms.length; i++) {
            var id = widgetIds.get(forms[i]);
            if (id && window.turnstile) {
                try { window.turnstile.reset(id); } catch (e) {}
            }
        }
    }

    function patchAuthRegister() {
        if (typeof Auth === 'undefined' || !Auth.register) return false;
        if (Auth.__turnstilePatchApplied) return true;
        Auth.__turnstilePatchApplied = true;

        var orig = Auth.register;
        Auth.register = async function (formData) {
            var payload = Object.assign({}, formData || {});
            var token = getCurrentToken();
            if (token && !payload.turnstile_token) payload.turnstile_token = token;
            try {
                var result = await orig.call(this, payload);
                // Nach Fehler Widget zuruecksetzen, damit User nochmal challengen kann
                if (result === false) resetCurrentWidget();
                return result;
            } catch (e) {
                resetCurrentWidget();
                throw e;
            }
        };
        return true;
    }

    function startObserver() {
        if (!document.body) return;
        try {
            var obs = new MutationObserver(function () {
                if (window.__glTurnstileReady) renderAllForms();
            });
            obs.observe(document.body, { childList: true, subtree: true });
        } catch (e) {}
    }

    function boot() {
        loadScriptOnce();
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
