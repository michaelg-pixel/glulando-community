/**
 * member-course-share-patch.js v1.1  (15.08.2026)
 *
 * v1.1 BUGFIX: v1.0 nutzte einen MutationObserver mit subtree auf dem
 *      Eltern-Element von #page-content (faktisch document.body). Das ist
 *      projektweit verboten (CPU-Freeze, siehe
 *      member-course-preview-lessons-patch.js v2.1). Ersetzt durch
 *      popstate + Link-Klick-Delegation + begrenzte Timeouts und ein
 *      schlankes Interval, das nur auf /courses/{slug} etwas tut.
 * v1.0: Karte "Kurs weiterempfehlen" auf der Kurs-Uebersicht.
 *
 * Wer gerade lernt, ist im Moment hoechster Ueberzeugung — dort wirkt eine
 * Empfehlung staerker als im Dashboard. BEWUSST NICHT im Player
 * (/courses/{slug}/learn): waehrend des Lernens soll nichts ablenken.
 *
 * ZWEI VARIANTEN, vom Backend entschieden:
 *  - Kurs steht im Geschenk-Pool  -> "Diesen Kurs verschenken"
 *  - Kurs steht nicht im Pool     -> "Kurs empfehlen" (ohne Geschenk-Versprechen)
 *
 * Backend: GET /api/v1/referral/share-context?slug=...
 *          POST /api/v1/referral/share-gift { slug }
 */
(function () {
    'use strict';

    var FLAG = 'data-glshare';
    var busy = false;

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    // /courses/{slug} — aber NICHT /courses/{slug}/learn o.ae.
    function slug() {
        var m = (location.pathname || '').match(/^\/courses\/([a-z0-9][a-z0-9\-]*)\/?$/i);
        return m ? m[1] : null;
    }

    function host() {
        return document.getElementById('page-content') || document.getElementById('app');
    }

    function inject() {
        var s = slug();
        if (!s) return;
        var h = host();
        if (!h || h.hasAttribute(FLAG)) return;
        if (document.getElementById('glshare-card')) return;
        // Erst wenn die Seite wirklich Inhalt hat (sonst haengt die Karte im Skeleton)
        if (h.querySelector('.skeleton') || h.children.length === 0) return;
        h.setAttribute(FLAG, '1');

        var card = document.createElement('div');
        card.id = 'glshare-card';
        card.className = 'card';
        card.style.cssText = 'margin:16px 0 24px';
        card.innerHTML = '<div class="card-body" style="padding:16px"><div class="skeleton" style="height:64px"></div></div>';
        h.appendChild(card);

        API.get('/referral/share-context?slug=' + encodeURIComponent(s)).then(function (r) {
            if (!r || !r.available) { card.remove(); return; }
            render(card, r, s);
        }).catch(function () { card.remove(); });
    }

    function render(card, d, s) {
        var title = d.in_pool ? '&#x1F381; Diesen Kurs verschenken' : '&#x1F517; Kurs weiterempfehlen';
        var sub = d.in_pool
            ? 'Wer &uuml;ber deinen Link beitritt, bekommt <strong>' + esc(d.gift_label || d.course.title) + '</strong> geschenkt.'
            : 'Teile den Kurs mit deinem Link. Dein Willkommensgeschenk bleibt unver&auml;ndert.';

        card.innerHTML = '<div class="card-body" style="padding:16px">' +
            '<h3 style="margin:0 0 6px;font-size:16px">' + title + '</h3>' +
            '<p class="text-sm text-muted" style="margin:0 0 12px">' + sub + '</p>' +
            '<div style="display:flex;gap:8px;align-items:center;margin-bottom:12px">' +
            '<input id="glshare-link" readonly value="' + esc(d.link) + '" ' +
            'style="flex:1;min-width:0;padding:10px 12px;border:1px solid var(--border,#e2e8f0);border-radius:10px;font-size:13px">' +
            '<button class="btn btn-primary" id="glshare-copy" style="white-space:nowrap">Kopieren</button>' +
            '</div>' +
            '<div style="display:flex;gap:8px;flex-wrap:wrap" id="glshare-actions">' +
            '<a class="btn btn-sm" id="glshare-wa" target="_blank" rel="noopener" ' +
            'style="background:#25D366;color:#fff;border:none;text-decoration:none">&#x1F4F1; WhatsApp</a>' +
            '<button class="btn btn-sm btn-outline" id="glshare-texts">&#x270D;&#xFE0F; Fertige Texte</button>' +
            '</div>' +
            '<div id="glshare-textbox" style="display:none;margin-top:12px"></div>' +
            '</div>';

        var waText = (d.texts && d.texts[0]) ? d.texts[0].text : d.link;
        card.querySelector('#glshare-wa').href = 'https://wa.me/?text=' + encodeURIComponent(waText);

        card.querySelector('#glshare-copy').addEventListener('click', function () {
            var v = card.querySelector('#glshare-link').value;
            navigator.clipboard.writeText(v).then(function () {
                Toast.success('Link kopiert!');
            }).catch(function () {
                card.querySelector('#glshare-link').select();
                document.execCommand('copy');
                Toast.success('Link kopiert!');
            });
        });

        card.querySelector('#glshare-texts').addEventListener('click', function () {
            var box = card.querySelector('#glshare-textbox');
            if (box.style.display !== 'none') { box.style.display = 'none'; return; }
            box.style.display = 'block';
            box.innerHTML = (d.texts || []).map(function (t, i) {
                var id = 'glshare-t' + i;
                return '<div style="background:var(--bg-secondary,#f1f5f9);border-radius:10px;padding:10px 12px;margin-bottom:8px">' +
                    '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">' +
                    '<span class="badge badge-neutral" style="font-size:11px">' + esc(t.kanal) + '</span>' +
                    '<button class="btn btn-xs btn-outline glshare-copytext" data-t="' + id + '">Kopieren</button>' +
                    '</div>' +
                    '<textarea id="' + id + '" class="form-textarea" rows="3" style="font-size:13px;width:100%;resize:vertical">' + esc(t.text) + '</textarea>' +
                    '</div>';
            }).join('');

            box.querySelectorAll('.glshare-copytext').forEach(function (b) {
                b.addEventListener('click', function () {
                    var ta = document.getElementById(b.getAttribute('data-t'));
                    if (!ta) return;
                    navigator.clipboard.writeText(ta.value).then(function () {
                        Toast.success('Text kopiert!');
                    }).catch(function () {});
                });
            });
        });

        // Nur wenn der Kurs freigegeben ist: als aktuelles Geschenk setzen.
        if (d.in_pool) {
            var set = document.createElement('button');
            set.className = 'btn btn-sm btn-outline';
            set.id = 'glshare-setgift';
            set.innerHTML = '&#x2B50; Als mein Geschenk setzen';
            card.querySelector('#glshare-actions').appendChild(set);
            set.addEventListener('click', function () {
                if (busy) return;
                busy = true;
                var old = set.innerHTML;
                set.disabled = true; set.innerHTML = '<span class="spinner-sm"></span>';
                API.post('/referral/share-gift', { slug: s }).then(function (r) {
                    busy = false; set.disabled = false; set.innerHTML = old;
                    if (r) {
                        Toast.success('Neue Mitglieder bekommen ab jetzt diesen Kurs geschenkt.');
                        if (r.link) card.querySelector('#glshare-link').value = r.link;
                    }
                }).catch(function (e) {
                    busy = false; set.disabled = false; set.innerHTML = old;
                    Toast.error((e && e.message) || 'Konnte nicht gespeichert werden');
                });
            });
        }
    }

    /* v1.1: Kein Observer auf document.body. */
    function boot() {
        inject();
        [400, 900, 1800, 2800].forEach(function (ms) { setTimeout(inject, ms); });
        window.addEventListener('popstate', function () { setTimeout(inject, 250); });
        document.addEventListener('click', function (e) {
            if (e.target && e.target.closest && e.target.closest('a[data-link]')) {
                setTimeout(inject, 300);
            }
        }, true);
        setInterval(function () {
            if (slug() && !document.getElementById('glshare-card')) inject();
        }, 1500);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
