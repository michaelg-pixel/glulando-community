/**
 * admin-courses-webhook-btn.js v1.0 (09.07.2026)
 *
 * Fuegt jeder Kurs-Karte auf /admin/courses einen 🔗-Button hinzu, der die
 * DS24-Webhook-URL zeigt (mit Ein-Klick-Kopieren + Kurzanleitung). So sieht
 * jeder Admin beim Kurs-Anlegen sofort, welche URL er in Digistore24
 * eintragen muss — ohne erst das Abrechnungs-Modal zu oeffnen.
 *
 * Die URL ist bewusst der PLATTFORM-Webhook-Endpoint
 * (/api/webhooks/digistore24), NICHT der tenant-/subdomain-gebundene
 * Member-Endpoint. Der Plattform-Endpoint findet Kurse GLOBAL ueber die
 * digistore_product_id (CoursePaymentService) und ist damit unabhaengig
 * davon, welche Subdomain im DS24-Produkt hinterlegt ist — genau wie der
 * robuste WP-Plugin-Flow. Verhindert die Subdomain-Falle (Kurs auf
 * Community A, Webhook-URL zeigt auf Community B -> nichts wird
 * freigeschaltet).
 *
 * Rein additiv (analog admin-courses-copy-patch.js): haengt sich per
 * MutationObserver an die gerenderte Kursliste (#c-list .card mit .c-edit),
 * greift NICHT in bestehende Closures ein. Mobil-optimiert (Bottom-Sheet).
 */
(function () {
    'use strict';
    if (window.__glCourseWebhookBtn) return;
    window.__glCourseWebhookBtn = true;

    var INJECT_FLAG = 'data-glhook';

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    // Plattform-Webhook-URL aus dem aktuellen Host bauen. location.origin ist
    // z.B. https://community.glulando.de -> immer die Domain, ueber die der
    // Admin gerade arbeitet.
    function webhookUrl() {
        var origin = (window.location && window.location.origin) || 'https://community.glulando.de';
        return origin + '/api/webhooks/digistore24';
    }

    function copy(btn, text) {
        var done = function () {
            var old = btn.textContent;
            btn.textContent = '✓ Kopiert';
            setTimeout(function () { btn.textContent = old; }, 1500);
        };
        var fallback = function () {
            try {
                var ta = document.createElement('textarea');
                ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
                document.body.appendChild(ta); ta.focus(); ta.select();
                document.execCommand('copy');
                document.body.removeChild(ta);
                done();
            } catch (e) { /* still nichts */ }
        };
        try {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(done).catch(fallback);
            } else { fallback(); }
        } catch (e) { fallback(); }
    }

    function makeModal(html) {
        var m = document.createElement('div');
        m.className = 'glhook-modal';
        m.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:10000;display:flex;align-items:flex-end;justify-content:center;padding:0';
        m.innerHTML = '<div style="background:var(--bg,#fff);color:var(--fg,#111);border-radius:16px 16px 0 0;max-width:480px;width:100%;max-height:85vh;overflow-y:auto;padding:20px" onclick="event.stopPropagation()">' + html + '</div>';
        document.body.appendChild(m);
        m.addEventListener('click', function (e) { if (e.target === m) m.remove(); });
        if (window.matchMedia && window.matchMedia('(min-width:640px)').matches) {
            m.style.alignItems = 'center';
            m.firstChild.style.borderRadius = '16px';
            m.firstChild.style.margin = '16px';
        }
        return m;
    }

    function openModal(courseTitle) {
        var url = webhookUrl();
        var m = makeModal(
            '<h3 style="margin:0 0 4px;font-size:18px;font-weight:700">🔗 DS24-Verknüpfung</h3>' +
            '<p style="color:var(--text-muted,#64748b);font-size:13px;margin:0 0 16px">' +
                'Diese URL in Digistore24 als <strong>Webhook-URL</strong> eintragen, damit Käufe von <strong>' + esc(courseTitle || 'diesem Kurs') + '</strong> automatisch freigeschaltet werden (Account + Zugang + E-Mail).' +
            '</p>' +
            '<div style="display:flex;gap:6px;align-items:stretch;margin-bottom:12px">' +
                '<input type="text" readonly value="' + esc(url) + '" style="flex:1;font-size:12px;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;padding:9px 10px;border:1px solid var(--border,#ddd);border-radius:8px;background:var(--bg,#fff);color:var(--fg,#111);box-sizing:border-box" onclick="this.select()">' +
                '<button class="glhook-copy" style="flex:0 0 auto;padding:9px 16px;border:none;border-radius:8px;background:#0284c7;color:#fff;font-weight:600;font-size:13px;cursor:pointer">Kopieren</button>' +
            '</div>' +
            '<div style="background:var(--bg-alt,#f0f9ff);border:1px solid var(--border,#bae6fd);border-radius:8px;padding:12px;font-size:12px;line-height:1.6;color:var(--text-muted,#0369a1);margin-bottom:16px">' +
                '<strong>So geht\'s in Digistore24:</strong><br>' +
                '1. Produkt öffnen → <strong>Einstellungen</strong> → <strong>IPN / Webhook</strong><br>' +
                '2. Diese URL als <strong>Webhook-URL</strong> eintragen<br>' +
                '3. Bei „Für Bestell-Ereignisse" <strong>Zahlung</strong> aktivieren<br>' +
                '4. Speichern.<br>' +
                '<span style="display:block;margin-top:8px">Diese eine URL gilt für <strong>alle</strong> Kurse — die Zuordnung erfolgt automatisch über die DS24-Produkt-ID. Wichtig: Im Kurs muss dieselbe <strong>DS24-Produkt-ID</strong> hinterlegt sein wie im DS24-Produkt.</span>' +
            '</div>' +
            '<button class="glhook-close" style="width:100%;padding:11px;border:none;border-radius:8px;background:var(--bg-alt,#eee);color:var(--fg,#333);font-weight:600;font-size:14px;cursor:pointer">Schließen</button>'
        );

        var copyBtn = m.querySelector('.glhook-copy');
        if (copyBtn) copyBtn.addEventListener('click', function () { copy(copyBtn, url); });
        var closeBtn = m.querySelector('.glhook-close');
        if (closeBtn) closeBtn.addEventListener('click', function () { m.remove(); });
    }

    function injectButtons() {
        var list = document.getElementById('c-list');
        if (!list) return;
        list.querySelectorAll('.c-edit').forEach(function (editBtn) {
            var actions = editBtn.parentElement;
            if (!actions || actions.hasAttribute(INJECT_FLAG)) return;
            var id = editBtn.dataset.id;
            if (!id) return;
            actions.setAttribute(INJECT_FLAG, '1');

            // Kurs-Titel aus der Karte lesen (fuer die Anleitung im Modal).
            var card = actions.closest('.card') || actions.parentElement;
            var titleEl = card ? card.querySelector('h3, .c-title, .card-title') : null;
            var title = titleEl ? titleEl.textContent.trim() : '';

            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn btn-ghost glhook-btn';
            btn.dataset.id = id;
            btn.title = 'DS24-Webhook-URL anzeigen';
            btn.style.cssText = 'padding:6px 8px;font-size:12px';
            btn.textContent = '🔗';
            var delBtn = actions.querySelector('.c-del');
            if (delBtn) actions.insertBefore(btn, delBtn);
            else actions.appendChild(btn);

            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                openModal(title);
            });
        });
    }

    var obs = new MutationObserver(function () { injectButtons(); });
    function start() {
        var root = document.getElementById('page-content') || document.body;
        obs.observe(root, { childList: true, subtree: true });
        injectButtons();
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
