/**
 * glulando — Community Earnings Disclaimer v1.0
 * Zeigt dezenten Disclaimer am Ende des Member-Community-Feeds:
 * KI-Strategien & Empfehlungen sind keine Einkommens-/Erfolgsgarantie.
 * Nur fuer Member sichtbar (nicht Admin/SuperAdmin).
 * Mobile-optimiert. Max ~80 Zeilen.
 */
(function () {
    'use strict';

    var ID = 'gl-earnings-disclaimer';
    var ROUTES = ['/feed', '/community', '/c/'];

    function shouldShow() {
        var role = (window.State && State.user && State.user.role) || (window.GL_USER && GL_USER.role) || '';
        if (role === 'superadmin') return false;
        var p = location.pathname;
        return ROUTES.some(function (r) { return p === r || p.indexOf(r + '/') === 0 || p.indexOf(r) === 0; });
    }

    function injectStyles() {
        if (document.getElementById('gl-earn-css')) return;
        var s = document.createElement('style');
        s.id = 'gl-earn-css';
        s.textContent =
            '#' + ID + '{margin:18px 12px 96px;padding:11px 14px;border-radius:10px;' +
            'background:rgba(148,163,184,.08);border:1px solid rgba(148,163,184,.18);' +
            'font-size:11.5px;line-height:1.5;color:var(--text-muted,#94a3b8);' +
            'display:flex;gap:9px;align-items:flex-start}' +
            '#' + ID + ' .ed-ic{flex-shrink:0;font-size:14px;opacity:.8;margin-top:1px}' +
            '#' + ID + ' strong{color:var(--text,#cbd5e1);font-weight:600}' +
            '@media(min-width:768px){#' + ID + '{margin:20px 24px 40px;font-size:12px}}';
        document.head.appendChild(s);
    }

    function build() {
        var d = document.createElement('div');
        d.id = ID;
        d.innerHTML =
            '<span class="ed-ic">\u26A0\uFE0F</span>' +
            '<span><strong>Hinweis:</strong> Beitr\u00e4ge, Strategien und Empfehlungen ' +
            'unserer KI-Experten und des KI-Coaches dienen ausschlie\u00dflich zu Informations- ' +
            'und Bildungszwecken. Sie stellen <strong>keine Garantie f\u00fcr Einkommen, ' +
            'Erfolg oder bestimmte Ergebnisse</strong> dar. Individuelle Resultate h\u00e4ngen ' +
            'von Umsetzung, Markt und weiteren Faktoren ab. Keine Anlage-, Steuer- oder ' +
            'Rechtsberatung.</span>';
        return d;
    }

    function inject() {
        if (!shouldShow()) { remove(); return; }
        if (document.getElementById(ID)) return;
        injectStyles();
        var feed = document.querySelector('.wa-feed') ||
                   document.querySelector('.community-feed') ||
                   document.querySelector('#feed-list') ||
                   document.querySelector('#app-content') ||
                   document.querySelector('main');
        if (!feed) return;
        var sentinel = feed.querySelector('#wa-sentinel') || feed.querySelector('#wa-loader');
        var d = build();
        if (sentinel && sentinel.parentNode === feed) {
            feed.insertBefore(d, sentinel);
        } else {
            feed.appendChild(d);
        }
    }

    function remove() {
        var e = document.getElementById(ID);
        if (e) e.remove();
    }

    function run() { setTimeout(inject, 350); }

    if (window.Router && Router.afterEach) {
        Router.afterEach(function () { run(); });
    }

    var lastPath = location.pathname;
    new MutationObserver(function () {
        if (location.pathname !== lastPath) {
            lastPath = location.pathname;
            run();
        }
    }).observe(document.body, { childList: true, subtree: true });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', run);
    } else {
        run();
    }
    window.addEventListener('popstate', run);
})();
