/**
 * member-bundle-points-patch.js v1.2
 *
 * Bundle mit Gamification-Punkten freischalten.
 * Ergaenzt die Bundle-Verkaufsseite (/bundles/:slug, gerendert von
 * member-bundle-sales-shell-patch.js) um einen Punkte-CTA — ohne die
 * bestehende Seite zu veraendern (rein additive DOM-Injection).
 *
 * Backend: GET /bundles/{slug}/points-info + POST /bundles/{slug}/redeem-points
 *          (MemberBundleEnrollController) -> schaltet ALLE Kurse des Bundles frei.
 *
 * v1.2: Nach erfolgreichem Einloesen wird 'gulu:points-changed' gefeuert,
 *       damit der Punkte-Chip im Header sofort den neuen Stand zeigt
 *       (member-points-redeem-refresh-patch.js hoert nur auf
 *       /gamification/redeem, daher hier selbst dispatchen).
 * v1.1: render() liefert true, wenn die Box schon existiert -> verhindert
 *       wiederholtes Nachladen (API-Loop) im Intervall.
 *
 * Kein MutationObserver (CPU-Guard): leichtgewichtiges Intervall mit Guards.
 * Mobile-optimiert.
 */
(function () {
    'use strict';

    var BOX_ID = 'gl-bp-box';
    var _slugDone = null;   // Slug, fuer den bereits geladen/injiziert wurde
    var _busy = false;

    function currentSlug() {
        var m = (location.pathname || '').match(/^\/bundles\/([^\/?#]+)/);
        return m ? decodeURIComponent(m[1]) : '';
    }

    function toast(type, msg) {
        try { Toast[type](msg); } catch (e) {}
    }

    function ctaContainer() {
        // Sales-Shell: DS24-Kaufbutton -> dessen Container ist die CTA-Box.
        var a = document.querySelector('a[href*="digistore24.com/product/"]');
        if (a && a.parentNode) return a.parentNode;
        // Fallback: Card der Bundle-Seite
        var back = document.getElementById('gl-bs-back');
        if (back && back.nextElementSibling) return back.nextElementSibling;
        return null;
    }

    function render(info, slug) {
        if (document.getElementById(BOX_ID)) return true; // bereits vorhanden
        var host = ctaContainer();
        if (!host) return false;

        var cost = parseInt(info.points_unlock_cost, 10) || 0;
        var bal = parseInt(info.balance, 10) || 0;
        var count = parseInt(info.course_count, 10) || 0;
        var box = document.createElement('div');
        box.id = BOX_ID;
        box.style.cssText = 'margin-top:14px;padding:14px;border:1px solid #ddd6fe;background:#f5f3ff;border-radius:12px';

        if (info.has_all) {
            box.innerHTML = '<div style="font-size:14px;color:#5b21b6;font-weight:600;text-align:center">✓ Alle Kurse dieses Bundles sind freigeschaltet</div>';
            host.appendChild(box);
            return true;
        }

        var enough = bal >= cost;
        box.innerHTML =
            '<div style="display:flex;justify-content:space-between;align-items:baseline;gap:8px;flex-wrap:wrap;margin-bottom:8px">' +
                '<strong style="font-size:15px;color:#5b21b6">⭐ Mit Punkten freischalten</strong>' +
                '<span style="font-size:13px;color:#6d28d9;font-weight:700">' + cost + ' Punkte</span>' +
            '</div>' +
            '<div style="font-size:12px;color:#6b7280;margin-bottom:10px">' +
                'Dein Punktestand: <strong style="color:#374151">' + bal + '</strong>' +
                (enough ? ' · schaltet alle ' + count + ' Kurse dauerhaft frei'
                        : ' · dir fehlen noch <strong style="color:#374151">' + (cost - bal) + '</strong> Punkte') +
            '</div>' +
            '<button id="gl-bp-btn"' + (enough ? '' : ' disabled') +
                ' style="width:100%;padding:13px;border:0;border-radius:10px;font-size:15px;font-weight:700;font-family:inherit;' +
                (enough
                    ? 'background:#7c3aed;color:#fff;cursor:pointer;box-shadow:0 4px 14px rgba(124,58,237,.3)'
                    : 'background:#e5e7eb;color:#9ca3af;cursor:not-allowed') + '">' +
                (enough ? '⭐ Für ' + cost + ' Punkte freischalten' : 'Nicht genug Punkte') +
            '</button>';

        host.appendChild(box);

        var btn = document.getElementById('gl-bp-btn');
        if (btn && enough) btn.onclick = function () { redeem(slug, cost, count, btn); };
        return true;
    }

    async function redeem(slug, cost, count, btn) {
        if (_busy) return;
        if (!confirm('Bundle für ' + cost + ' Punkte freischalten?\n\n' + count + ' Kurse werden dauerhaft freigeschaltet. Die Punkte werden abgezogen.')) return;

        _busy = true;
        btn.disabled = true;
        btn.textContent = '⏳ Wird freigeschaltet…';
        try {
            var res = await API.post('/bundles/' + encodeURIComponent(slug) + '/redeem-points', {});
            if (res) {
                toast('success', (res.courses_unlocked || count) + ' Kurse freigeschaltet');

                // v1.2: Punkte-Chip im Header sofort aktualisieren
                setTimeout(function () {
                    try { window.dispatchEvent(new CustomEvent('gulu:points-changed')); } catch (e) {}
                }, 400);

                var rest = (res.remaining === undefined || res.remaining === null) ? null : parseInt(res.remaining, 10);
                var box = document.getElementById(BOX_ID);
                if (box) {
                    box.innerHTML =
                        '<div style="text-align:center">' +
                            '<div style="font-size:14px;color:#5b21b6;font-weight:600;margin-bottom:4px">✓ Freigeschaltet — viel Erfolg!</div>' +
                            (rest === null ? '' : '<div style="font-size:12px;color:#6b7280;margin-bottom:10px">−' + cost + ' Punkte · neuer Stand: <strong style="color:#374151">' + rest + '</strong></div>') +
                            '<button id="gl-bp-go" style="width:100%;padding:12px;border:0;border-radius:10px;background:#10b981;color:#fff;font-weight:700;font-size:15px;font-family:inherit;cursor:pointer">▶ Zu meinen Kursen</button>' +
                        '</div>';
                    var go = document.getElementById('gl-bp-go');
                    if (go) go.onclick = function () {
                        try { Router.go('/courses'); } catch (e) { location.href = '/courses'; }
                    };
                }
            } else {
                btn.disabled = false;
                btn.textContent = '⭐ Für ' + cost + ' Punkte freischalten';
            }
        } catch (e) {
            toast('error', 'Freischalten fehlgeschlagen');
            btn.disabled = false;
            btn.textContent = '⭐ Für ' + cost + ' Punkte freischalten';
        }
        _busy = false;
    }

    async function load(slug) {
        _slugDone = slug; // nur 1x pro Slug laden
        var info = null;
        try { info = await API.get('/bundles/' + encodeURIComponent(slug) + '/points-info'); } catch (e) {}
        if (!info) return;
        if ((parseInt(info.points_unlock_cost, 10) || 0) <= 0) return; // kein Punkte-Bundle
        if (!render(info, slug)) _slugDone = null; // Seite noch nicht bereit -> erneut versuchen
    }

    function tick() {
        var slug = currentSlug();
        if (!slug) { _slugDone = null; return; }
        if (_slugDone === slug) return;
        if (!document.getElementById('gl-bs-back')) return; // Seite noch nicht gerendert
        load(slug);
    }

    function boot() {
        if (typeof API === 'undefined' || !API.get) return setTimeout(boot, 300);
        setInterval(tick, 800);
    }
    boot();
})();
