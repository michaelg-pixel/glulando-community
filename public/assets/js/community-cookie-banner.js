/**
 * glulando — Community Cookie-Banner Renderer v1.3 (02.07.2026)
 *
 * Laedt die Tenant-Config von /api/v1/legal/cookie-banner und rendert:
 *   - builtin: Glulando-Banner (Position bottom | bottom-left | bottom-right | popup)
 *   - custom:  vom Admin hinterlegter HTML/Script-Code (z.B. PrivacyBee)
 * Consent in localStorage (pro Host). Mobil-optimiert.
 * Nutzt ID gl-cookie-banner -> legal-footer.js hebt den Footer bei Bedarf an.
 *
 * v1.3: Kompakteres Layout (weniger Bottom-Freiraum): padding 16px, gap 12px.
 * v1.2: Stylischeres Design + 3 Buttons (Akzeptieren / Ablehnen / Einstellungen).
 * v1.1: Retry-Boot + fetch mit vollem /api/v1-Prefix.
 */
(function () {
    'use strict';

    var BANNER_ID = 'gl-cookie-banner';
    var LS_KEY = 'gl_cookie_ok';

    function alreadyConsented() {
        try { return localStorage.getItem(LS_KEY) !== null; } catch (e) { return false; }
    }
    function setConsent(v) {
        try { localStorage.setItem(LS_KEY, v ? '1' : '0'); } catch (e) {}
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
        if (pos === 'popup') return base + 'left:50%;top:50%;transform:translate(-50%,-50%);max-width:400px;width:calc(100% - 32px);border-radius:18px;';
        if (pos === 'bottom-left') return base + 'left:16px;bottom:16px;max-width:370px;width:calc(100% - 32px);border-radius:16px;';
        if (pos === 'bottom-right') return base + 'right:16px;bottom:16px;max-width:370px;width:calc(100% - 32px);border-radius:16px;';
        return base + 'left:0;right:0;bottom:0;width:100%;border-radius:16px 16px 0 0;'; // bottom-Leiste
    }

    function close(wrap) {
        if (wrap && wrap.parentNode) wrap.parentNode.removeChild(wrap);
        if (window.GLFooter && GLFooter.refresh) try { GLFooter.refresh(); } catch (e) {}
    }

    function renderBuiltin(cfg) {
        var pos = cfg.position || 'bottom';
        var color = primaryColor();
        var isBar = (pos === 'bottom');
        var acceptTxt = esc(cfg.accept_text || 'Akzeptieren');

        var wrap = document.createElement('div');
        wrap.id = BANNER_ID;
        wrap.setAttribute('role', 'dialog');
        wrap.setAttribute('aria-label', 'Cookie-Hinweis');
        wrap.style.cssText = positionStyle(pos) +
            'background:linear-gradient(160deg,#1e293b,#0f172a);color:#e2e8f0;' +
            'box-shadow:0 12px 48px rgba(0,0,0,.45);border:1px solid rgba(255,255,255,.08);' +
            'padding:16px;font-size:14px;line-height:1.45;box-sizing:border-box;' +
            'display:flex;flex-direction:column;gap:12px;' +
            (isBar ? 'max-width:920px;margin:0 auto;' : '');

        var head = '<div style="display:flex;align-items:center;gap:10px;">' +
            '<span style="font-size:22px;line-height:1;">🍪</span>' +
            '<strong style="font-size:15px;color:#fff;">Cookie-Einstellungen</strong></div>';
        var text = '<div style="color:#cbd5e1;">' + esc(cfg.text || '') + '</div>';

        var btnBase = 'padding:10px 18px;border-radius:10px;font-weight:600;font-size:14px;cursor:pointer;white-space:nowrap;border:none;transition:opacity .15s;';
        var accept = '<button data-cb="accept" style="' + btnBase + 'background:' + color + ';color:#fff;flex:1;">' + acceptTxt + '</button>';
        var reject = '<button data-cb="reject" style="' + btnBase + 'background:rgba(255,255,255,.08);color:#e2e8f0;flex:1;">Ablehnen</button>';
        var settings = '<button data-cb="settings" style="' + btnBase + 'background:transparent;color:#94a3b8;text-decoration:underline;padding:10px 4px;">Einstellungen</button>';

        wrap.innerHTML = head + text +
            '<div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">' + accept + reject + settings + '</div>';
        document.body.appendChild(wrap);

        wrap.querySelector('[data-cb="accept"]').addEventListener('click', function () { setConsent(true); close(wrap); });
        wrap.querySelector('[data-cb="reject"]').addEventListener('click', function () { setConsent(false); close(wrap); });
        wrap.querySelector('[data-cb="settings"]').addEventListener('click', function () { openSettings(cfg, wrap, color); });

        if (window.GLFooter && GLFooter.refresh) try { GLFooter.refresh(); } catch (e) {}
    }

    function openSettings(cfg, banner, color) {
        var ov = document.createElement('div');
        ov.style.cssText = 'position:fixed;inset:0;z-index:99999;background:rgba(0,0,0,.6);display:flex;align-items:center;justify-content:center;padding:16px;';
        var btnBase = 'padding:10px 18px;border-radius:10px;font-weight:600;font-size:14px;cursor:pointer;border:none;';
        ov.innerHTML =
            '<div style="background:#1e293b;color:#e2e8f0;max-width:420px;width:100%;border-radius:16px;padding:22px;box-sizing:border-box;box-shadow:0 12px 48px rgba(0,0,0,.5);">' +
            '<div style="display:flex;align-items:center;gap:10px;margin-bottom:14px;"><span style="font-size:22px;">🍪</span><strong style="font-size:16px;color:#fff;">Cookie-Einstellungen</strong></div>' +
            '<div style="display:flex;justify-content:space-between;align-items:center;padding:10px 0;border-bottom:1px solid rgba(255,255,255,.08);">' +
                '<div><div style="font-weight:600;">Notwendig</div><div style="font-size:12px;color:#94a3b8;">Fuer den Betrieb erforderlich.</div></div>' +
                '<span style="font-size:12px;color:#94a3b8;">Immer aktiv</span></div>' +
            '<div style="display:flex;justify-content:space-between;align-items:center;padding:10px 0;">' +
                '<div><div style="font-weight:600;">Statistik &amp; Marketing</div><div style="font-size:12px;color:#94a3b8;">Optional, hilft uns besser zu werden.</div></div>' +
                '<label style="position:relative;display:inline-block;width:42px;height:24px;"><input type="checkbox" id="gl-cb-opt" style="opacity:0;width:0;height:0;">' +
                '<span id="gl-cb-track" style="position:absolute;inset:0;background:#475569;border-radius:24px;transition:.2s;"></span></label></div>' +
            '<div style="display:flex;gap:10px;margin-top:18px;">' +
                '<button data-cb="save" style="' + btnBase + 'background:' + color + ';color:#fff;flex:1;">Auswahl speichern</button>' +
                '<button data-cb="all" style="' + btnBase + 'background:rgba(255,255,255,.08);color:#e2e8f0;flex:1;">Alle akzeptieren</button>' +
            '</div></div>';
        document.body.appendChild(ov);

        var opt = ov.querySelector('#gl-cb-opt');
        var track = ov.querySelector('#gl-cb-track');
        opt.addEventListener('change', function () {
            track.style.background = opt.checked ? color : '#475569';
            track.innerHTML = opt.checked ? '<span style="position:absolute;top:3px;left:21px;width:18px;height:18px;background:#fff;border-radius:50%;transition:.2s;"></span>'
                                          : '<span style="position:absolute;top:3px;left:3px;width:18px;height:18px;background:#fff;border-radius:50%;transition:.2s;"></span>';
        });
        track.innerHTML = '<span style="position:absolute;top:3px;left:3px;width:18px;height:18px;background:#fff;border-radius:50%;transition:.2s;"></span>';

        function done(v) { setConsent(v); if (ov.parentNode) ov.parentNode.removeChild(ov); close(banner); }
        ov.querySelector('[data-cb="save"]').addEventListener('click', function () { done(opt.checked); });
        ov.querySelector('[data-cb="all"]').addEventListener('click', function () { done(true); });
        ov.addEventListener('click', function (e) { if (e.target === ov) { if (ov.parentNode) ov.parentNode.removeChild(ov); } });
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
            for (var i = 0; i < old.attributes.length; i++) s.setAttribute(old.attributes[i].name, old.attributes[i].value);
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

                if (cfg.mode === 'custom') { LOADED = true; renderCustom(cfg); return; }
                LOADED = true;
                if (alreadyConsented()) return; // builtin: nur ohne Consent
                renderBuiltin(cfg);
            })
            .catch(function () {});
    }

    // Mehrfach versuchen: SPA rendert nach Login, Session evtl. spaet bereit.
    function boot() {
        setTimeout(init, 600);
        setTimeout(init, 2000);
        setTimeout(init, 4000);
        if (window.Router && Router.afterEach) Router.afterEach(function () { setTimeout(init, 400); });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
