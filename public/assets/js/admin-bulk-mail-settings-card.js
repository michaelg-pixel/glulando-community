/**
 * admin-bulk-mail-settings-card.js v1.0 (13.06.2026)
 *
 * Bindet die Rundmail-Oberflaeche direkt in die LITE-Einstellungsseite
 * (/admin/settings, PageAdminSettingsLite) ein — denn dorthin navigiert
 * der Admin ueber Zahnrad/Menue. Die separate Seite /admin/settings/email
 * ist im LITE-Menue nicht verlinkt.
 *
 * Vorgehen: globale Render-Funktion PageAdminSettingsLite umschliessen.
 * Nach jedem Render haengen wir unten eine "Rundmail"-Card mit Container an
 * und lassen window.GlulandoBulkMail.render() (aus admin-bulk-mail.js) die
 * volle Oberflaeche dort hineinzeichnen.
 *
 * MUSS nach admin-settings-lite-patch.js UND admin-bulk-mail.js laden.
 */
(function () {
    'use strict';

    var MOUNT_ID = 'bulkmail-settings-mount';

    function mountCard() {
        var area = document.getElementById('settings-area');
        if (!area) return;
        if (document.getElementById(MOUNT_ID)) return; // schon da

        var wrap = document.createElement('div');
        wrap.className = 'card mt-4';
        wrap.style.cssText = 'margin-top:16px';
        wrap.innerHTML =
            '<div class="card-header" style="background:linear-gradient(135deg,#7C3AED,#3B82F6);color:#fff;border-radius:12px 12px 0 0">' +
                '<h3 style="color:#fff;margin:0">\uD83D\uDCE3 Rundmail an Mitglieder</h3>' +
            '</div>' +
            '<div class="card-body">' +
                '<div id="' + MOUNT_ID + '"><div class="skeleton" style="height:320px"></div></div>' +
            '</div>';
        area.appendChild(wrap);

        if (window.GlulandoBulkMail && typeof window.GlulandoBulkMail.render === 'function') {
            window.GlulandoBulkMail.render(MOUNT_ID);
        } else {
            // admin-bulk-mail.js noch nicht bereit -> kurz warten.
            var tries = 0;
            var iv = setInterval(function () {
                if (window.GlulandoBulkMail && window.GlulandoBulkMail.render) {
                    clearInterval(iv);
                    window.GlulandoBulkMail.render(MOUNT_ID);
                } else if (++tries > 40) {
                    clearInterval(iv);
                    var m = document.getElementById(MOUNT_ID);
                    if (m) m.innerHTML = '<div class="text-sm text-muted">Rundmail konnte nicht geladen werden. Bitte Seite neu laden.</div>';
                }
            }, 150);
        }
    }

    // Mehrfach kurz nacheinander versuchen (deckt async Render der Settings-Seite ab).
    function mountBurst() {
        mountCard();
        [80, 250, 500, 1000, 1800].forEach(function (ms) { setTimeout(mountCard, ms); });
    }

    function patchPageFn() {
        if (typeof window.PageAdminSettingsLite !== 'function') return false;
        if (window.PageAdminSettingsLite.__bmCardPatched) return true;
        var orig = window.PageAdminSettingsLite;
        var wrapped = function () {
            var r = orig.apply(this, arguments);
            if (r && typeof r.then === 'function') { r.then(mountBurst); }
            mountBurst();
            return r;
        };
        wrapped.__bmCardPatched = true;
        window.PageAdminSettingsLite = wrapped;
        return true;
    }

    if (!patchPageFn()) {
        var tries = 0;
        var iv = setInterval(function () {
            if (patchPageFn() || ++tries > 60) clearInterval(iv);
        }, 150);
    }

    // Falls die Settings-Seite beim Laden schon offen ist.
    if (document.getElementById('settings-area')) mountBurst();
})();
