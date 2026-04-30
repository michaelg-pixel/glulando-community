/**
 * admin-fake-members-route.js v1.0 (LITE)
 * 30.04.2026: Neue Route /admin/fake-members fuer KI-Experten-Verwaltung.
 * Ruft window._loadFakeMembers(parentEl) auf, das in admin-fake-members.js definiert ist.
 *
 * Hintergrund: admin-fake-members.js stellt nur die Helper-Funktion bereit,
 * registriert aber keine eigene Page. Diese Route fuellt die Luecke fuer Lite.
 */
(function () {
    'use strict';

    function waitForRouter(cb, tries) {
        tries = tries || 0;
        if (typeof Router !== 'undefined' && Router.add) return cb();
        if (tries > 60) return;
        setTimeout(function () { waitForRouter(cb, tries + 1); }, 50);
    }

    waitForRouter(function () {
        Router.add('/admin/fake-members', async function PageFakeMembers(_, el) {
            if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('KI-Experten');
            el.innerHTML = '<div style="padding:16px"><h1 style="margin:0 0 8px;font-size:24px">&#129302; KI-Experten</h1><p class="text-muted" style="margin:0 0 20px;font-size:14px">Hier verwaltest du dein KI-Experten-Team und die Fake-Member-Konfiguration f&uuml;r deine Community.</p><div id="fm-host"></div></div>';
            var host = el.querySelector('#fm-host');
            if (typeof window._loadFakeMembers === 'function') {
                try {
                    window._loadFakeMembers(host);
                } catch (e) {
                    console.error('[FM-Route] _loadFakeMembers error:', e);
                    host.innerHTML = '<div class="card"><div class="card-body"><p class="text-danger">Fehler beim Laden: ' + (e.message || e) + '</p></div></div>';
                }
            } else {
                host.innerHTML = '<div class="card"><div class="card-body"><p class="text-muted">KI-Experten-Modul wird geladen...</p></div></div>';
                // Fallback: 1s spaeter nochmal versuchen
                setTimeout(function () {
                    if (typeof window._loadFakeMembers === 'function') {
                        host.innerHTML = '';
                        window._loadFakeMembers(host);
                    } else {
                        host.innerHTML = '<div class="card"><div class="card-body"><p class="text-danger">KI-Experten-Modul nicht verf&uuml;gbar. Bitte Seite neu laden.</p></div></div>';
                    }
                }, 1000);
            }
        }, { auth: true, role: 'admin' });

        console.log('[FM-Route] /admin/fake-members registriert');
    });
})();
