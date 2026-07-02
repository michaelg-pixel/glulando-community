/**
 * glulando — Community Cookie-Banner Renderer v1.1 (02.07.2026)
 *
 * Laedt die Tenant-Config von /api/v1/legal/cookie-banner und rendert:
 *   - builtin: eigener Banner (Position bottom | bottom-left | bottom-right | popup)
 *   - custom:  vom Admin hinterlegter HTML/Script-Code (z.B. PrivacyBee)
 * Consent wird in localStorage gemerkt (pro Host). Mobil-optimiert.
 * Nutzt ID gl-cookie-banner -> legal-footer.js hebt den Footer bei Bedarf an.
 *
 * v1.1: Retry-Boot (SPA rendert nach Login, init evtl. zu frueh) + fetch mit
 *       vollem /api/v1-Prefix (kein Abhaengen vom API-Helper-Verhalten).
 */
(function () {
    'use strict';

    var BANNER_ID = 'gl-cookie-banner';
    var LS_KEY = 'gl_cookie_ok';

    function alreadyConsented() {
        try { return localStorage.getItem(LS_KEY) === '1'; } catch (e) { return false; }
    }
    function setConsented() {
        try { localStorage.setItem(LS_KEY, '1'); } catch (e) {}
    }
    function esc(s) {
        var d = document.createElement('span'); d.textContent = s == null ? '' : String(s); return d.innerHTML;
    }
    function primaryColor() {
        var c = getComputedStyle(document.documentElement).getPropertyValue('--primary');
        return (c && c.trim()) || '#1E40AF';
    }

    function positionStyle(pos) {
        var base = 'position:fixed;z-index:99998;';
        if (pos === 'popup') {
            return base + 'left:50%;bottom:auto;top:50%;transform:translate(-50%,-50%);max-width:420px;width:calc(100% - 32px);border-radius:16px;';
        }
        if (pos === 'bottom-left') {
            return base + 'left:16px;bottom:16px;max-width:360px;width:calc(100% - 32px);border-radius:14px;';
        }
        if (pos === 'bottom-right') {
            return base + 'right:16px;bottom:16px;max-width:360px;width:calc(100% - 32px);border-radius:14px;';
        }
        // bottom (Leiste)
        return base + 'left:0;right:0;bottom:0;width:100%;border-radius:0;';
    }

    function renderBuiltin(cfg) {
        var pos = cfg.position || 'bottom';
        var color = primaryColor();
        var isBar = (pos === 'bottom');

        var wrap = document.createElement('div');
        wrap.id = BANNER_ID;
        wrap.setAttribute('role', 'dialog');
        wrap.setAttribute('aria-label', 'Cookie-Hinweis');
        wrap.style.cssText = positionStyle(pos) +
            'background:#1E293B;color:#E2E8F0;box-shadow:0 8px 40px rgba(0,0,0,.35);' +
            'padding:16px 18px;font-size:14px;line-height:1.5;' +
            'display:flex;gap:14px;align-items:center;flex-wrap:wrap;' +
            (isBar ? 'justify-content:center;' : 'flex-direction:column;align-items:flex-start;');

        var textHtml = '<div style="flex:1;min-width:200px;">' + esc(cfg.text || '') + '</div>';
        var btnHtml = '<button id="gl-cookie-accept" style="background:' + color + ';color:#fff;border:none;' +
            'padding:10px 20px;border-radius:8px;font-weight:600;font-size:14px;cursor:pointer;white-space:nowrap;">' +
            esc(cfg.accept_text || 'Akzeptieren') + '</button>';

        // Mobil: Button volle Breite unter Text (ausser Leiste zentriert)
        wrap.innerHTML = textHtml + btnHtml;
        document.body.appendChild(wrap);

        var btn = document.getElementById('gl-cookie-accept');
        if (window.innerWidth < 640 && !isBar) btn.style.width = '100%';
        btn.addEventListener('click', function () {
            setConsented();
            if (wrap.parentNode) wrap.parentNode.removeChild(wrap);
            if (window.GLFooter && GLFooter.refresh) try { GLFooter.refresh(); } catch (e) {}
        });

        // legal-footer.js: Footer bei Bottom-Leiste nach oben schieben
        if (window.GLFooter && GLFooter.refresh) try { GLFooter.refresh(); } catch (e) {}
    }

    function renderCustom(cfg) {
        var html = cfg.custom_html || '';
        if (!html.trim()) return;
        var holder = document.createElement('div');
        holder.id = BANNER_ID;
        holder.setAttribute('data-cookie-custom', '1');
        document.body.appendChild(holder);

        // Scripts aus custom-HTML manuell ausfuehren (innerHTML fuehrt <script> nicht aus)
        var tmp = document.createElement('div');
        tmp.innerHTML = html;
        var scripts = tmp.querySelectorAll('script');
        scripts.forEach(function (old) {
            var s = document.createElement('script');
            for (var i = 0; i < old.attributes.length; i++) {
                s.setAttribute(old.attributes[i].name, old.attributes[i].value);
            }
            s.text = old.textContent;
            old.parentNode.replaceChild(s, old);
        });
        while (tmp.firstChild) holder.appendChild(tmp.firstChild);
    }

    var LOADED = false;

    function init() {
        if (LOADED) return;
        if (document.getElementById(BANNER_ID)) { LOADED = true; return; }

        fetch('/api/v1/legal/cookie-banner', { credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (j) {
                if (!j) return;
                var cfg = (j.data && j.data.config) || j.config || j.data || {};
                if (!cfg.mode || cfg.mode === 'off') { LOADED = true; return; }

                if (cfg.mode === 'custom') {
                    LOADED = true;
                    renderCustom(cfg); // Custom-Tool verwaltet eigenes Consent
                    return;
                }
                LOADED = true;
                if (alreadyConsented()) return; // builtin: nur ohne Consent
                renderBuiltin(cfg);
            })
            .catch(function () {});
    }

    // Mehrfach versuchen: SPA rendert nach Login, Session evtl. spaet bereit.
    // init() ist idempotent (LOADED-Flag + BANNER_ID-Check).
    function boot() {
        setTimeout(init, 600);
        setTimeout(init, 2000);
        setTimeout(init, 4000);
        if (window.Router && Router.afterEach) {
            Router.afterEach(function () { setTimeout(init, 400); });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
