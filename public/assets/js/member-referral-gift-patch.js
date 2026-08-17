/**
 * member-referral-gift-patch.js v1.2  (17.08.2026)
 *
 * v1.2: KLARERE AUSWAHL. Bisher stand in jeder Zeile nur der Kurstitel —
 *       Vollzugang und Vorschau sahen dadurch identisch aus und der Werber
 *       musste den Kleintext lesen, um den Unterschied zu erkennen. Jetzt
 *       traegt jede Zeile einen farbigen Typ-Chip ("Voller Kurs" /
 *       "Nur Vorschau" / "PDF") plus eine Nutzen-Zeile in Klartext.
 *       Reine Darstellungsaenderung, keine API-Aenderung.
 * v1.1: + WIDGET-VARIANTE (kompakte Zeile in der Karte "Mein Werbelink").
 * v1.0: Karte "Dein Geschenk fuer neue Mitglieder" auf /referral.
 *
 * Der Werber waehlt EINES der vom Admin freigegebenen Geschenke. Die Wahl
 * landet in affiliates.welcome_gift_ref und haengt zusaetzlich als ?g= am
 * Einladungslink.
 *
 * Rein additiv: greift NICHT in die Closure von member-referral.js oder
 * community-widgets-sidebar.js ein.
 *
 * Backend: GET/POST /api/v1/referral/gift-choice (ReferralGiftController)
 */
(function () {
    'use strict';

    var FLAG = 'data-glgiftpick';
    var WFLAG = 'data-glgiftwidget';
    var cache = null;      // gemeinsame Daten fuer Seite + Widget
    var loading = false;

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function load() {
        if (cache) return Promise.resolve(cache);
        if (loading) return Promise.resolve(null);
        loading = true;
        return API.get('/referral/gift-choice').then(function (r) {
            loading = false;
            cache = r || { enabled: false };
            return cache;
        }).catch(function () { loading = false; return null; });
    }

    // ── Link ueberall synchron halten (nur auf /referral) ───────────────
    function syncLink(url) {
        if (!url) return;
        var inp = document.getElementById('ref-link');
        if (inp) inp.value = url;

        var wa = document.querySelector('a[href^="https://wa.me/"]');
        if (wa) wa.href = 'https://wa.me/?text=' + encodeURIComponent('Hey! Schau mal rein: ' + url);

        var copy = document.getElementById('ref-copy');
        if (copy && !copy.getAttribute('data-glgiftbound')) {
            copy.setAttribute('data-glgiftbound', '1');
            copy.addEventListener('click', function () {
                var v = document.getElementById('ref-link');
                if (v && v.value) navigator.clipboard.writeText(v.value).catch(function () {});
            }, true);
        }

        var qr = document.querySelector('#ref-qr-panel img');
        if (qr) {
            var src = 'https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=' + encodeURIComponent(url);
            qr.src = src;
            var dl = document.querySelector('#ref-qr-panel a[download]');
            if (dl) dl.href = src;
        }
    }

    // ── A) Vollstaendige Auswahl auf /referral ──────────────────────────
    function injectPage() {
        var linkInput = document.getElementById('ref-link');
        if (!linkInput) return;
        var host = linkInput.closest('.card');
        if (!host || host.hasAttribute(FLAG)) return;
        host.setAttribute(FLAG, '1');

        var card = document.createElement('div');
        card.className = 'card mb-4';
        card.id = 'glgift-card';
        card.style.display = 'none';
        host.parentNode.insertBefore(card, host.nextSibling);

        load().then(function (res) {
            if (!res || !res.enabled || !res.items || !res.items.length) return;
            renderPage(card, res);
            card.style.display = '';
            syncLink(res.link);
        });
    }

    /** Typ-Chip + Klartext-Nutzen. Nimmt dem Werber die Rate-Arbeit ab. */
    function meta(item) {
        var t = item.type || '';
        if (t === 'preview') {
            return {
                chip: 'Nur Vorschau',
                bg: 'rgba(59,130,246,.16)',
                fg: '#60a5fa',
                desc: 'Die kostenlosen Lektionen des Kurses'
            };
        }
        if (t === 'course') {
            var v = Number(item.value_eur);
            var val = (isFinite(v) && v > 0)
                ? ' \u00b7 Wert ' + v.toFixed(2).replace('.', ',') + ' \u20AC'
                : '';
            return {
                chip: 'Voller Kurs',
                bg: 'rgba(16,185,129,.16)',
                fg: '#34d399',
                desc: 'Kompletter Zugang zu allen Lektionen' + val
            };
        }
        return {
            chip: 'PDF',
            bg: 'rgba(148,163,184,.18)',
            fg: '#94a3b8',
            desc: 'Sofort-Download nach dem Beitritt'
        };
    }

    function renderPage(card, data) {
        var rows = data.items.map(function (i) {
            var m = meta(i);
            var checked = (i.ref === data.current) ? ' checked' : '';
            return '<label class="glgift-row" style="display:flex;align-items:flex-start;gap:12px;padding:12px;' +
                'border:1px solid var(--border,#e2e8f0);border-radius:12px;margin-bottom:8px;cursor:pointer">' +
                '<input type="radio" name="glgift" class="glgift-rb" value="' + esc(i.ref) + '"' + checked +
                ' style="width:20px;height:20px;flex-shrink:0;margin-top:2px">' +
                '<span style="font-size:20px;flex-shrink:0;line-height:1.2">' + esc(i.icon || '\uD83C\uDF81') + '</span>' +
                '<span style="flex:1;min-width:0">' +
                '<span style="display:flex;align-items:center;gap:7px;flex-wrap:wrap">' +
                '<span style="font-weight:600;font-size:14px;word-break:break-word">' + esc(i.title) + '</span>' +
                '<span style="flex-shrink:0;font-size:10.5px;font-weight:700;letter-spacing:.02em;' +
                'padding:2px 7px;border-radius:999px;background:' + m.bg + ';color:' + m.fg + '">' +
                esc(m.chip) + '</span>' +
                '</span>' +
                '<span style="display:block;margin-top:3px;font-size:12px;line-height:1.4;' +
                'color:var(--text-muted,#64748b)">' + esc(m.desc) + '</span>' +
                '</span></label>';
        }).join('');

        card.innerHTML = '<div class="card-body">' +
            '<h3 style="margin:0 0 6px">&#x1F381; Dein Geschenk f&uuml;r neue Mitglieder</h3>' +
            '<p class="text-sm text-muted" style="margin:0 0 14px">W&auml;hle EIN Geschenk. Wer &uuml;ber deinen Link ' +
            'beitritt, bekommt genau das &mdash; sobald die E-Mail best&auml;tigt ist. Deine Punkte bleiben unber&uuml;hrt.</p>' +
            rows +
            '<button class="btn btn-primary" id="glgift-save" style="margin-top:6px">Auswahl speichern</button>' +
            '</div>';

        card.querySelector('#glgift-save').addEventListener('click', function () {
            var sel = card.querySelector('.glgift-rb:checked');
            if (!sel) { Toast.error('Bitte ein Geschenk ausw\u00e4hlen'); return; }
            var btn = this, old = btn.innerHTML;
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';

            API.post('/referral/gift-choice', { ref: sel.value }).then(function (r) {
                if (r) {
                    Toast.success('Geschenk gespeichert!');
                    if (cache) { cache.current = r.current; cache.link = r.link; }
                    syncLink(r.link);
                    // Widget-Zeile beim naechsten Tick neu zeichnen
                    document.querySelectorAll('[' + WFLAG + ']').forEach(function (el) {
                        el.removeAttribute(WFLAG);
                        var line = el.querySelector('.glgift-wline');
                        if (line) line.remove();
                    });
                }
                btn.disabled = false; btn.innerHTML = old;
            }).catch(function (e) {
                Toast.error((e && e.message) || 'Speichern fehlgeschlagen');
                btn.disabled = false; btn.innerHTML = old;
            });
        });
    }

    // ── B) Kompakte Zeile im Widget "Mein Werbelink" ────────────────────
    function referralCards() {
        var out = [];
        ['cw-wrap', 'cw-dash-col', 'cw-drawer'].forEach(function (id) {
            var root = document.getElementById(id);
            if (!root) return;
            root.querySelectorAll('.cw-card').forEach(function (c) {
                if (c.hasAttribute(WFLAG)) return;
                // Erkennung ueber den Link-Text — unabhaengig von Klassennamen.
                if ((c.textContent || '').indexOf('/ref/') === -1) return;
                out.push(c);
            });
        });
        return out;
    }

    function injectWidget() {
        var cards = referralCards();
        if (!cards.length) return;

        load().then(function (res) {
            if (!res || !res.enabled) return;
            var label = null;
            (res.items || []).forEach(function (i) {
                if (i.ref === res.current) label = i.label || i.title;
            });
            if (!label) return;

            cards.forEach(function (c) {
                if (c.hasAttribute(WFLAG)) return;
                c.setAttribute(WFLAG, '1');

                var line = document.createElement('div');
                line.className = 'glgift-wline';
                line.style.cssText = 'display:flex;align-items:flex-start;gap:7px;margin-top:10px;' +
                    'padding:9px 10px;border-radius:9px;background:rgba(16,185,129,.10);' +
                    'border:1px solid rgba(16,185,129,.25);font-size:12px;line-height:1.45';
                line.innerHTML =
                    '<span style="flex-shrink:0">&#x1F381;</span>' +
                    '<span style="flex:1;min-width:0">' +
                    '<span style="display:block;opacity:.75">Dein Gast bekommt</span>' +
                    '<strong style="display:block">' + esc(label) + '</strong>' +
                    '</span>' +
                    '<button class="glgift-wedit" style="flex-shrink:0;background:transparent;border:0;' +
                    'color:inherit;opacity:.7;font-size:12px;text-decoration:underline;cursor:pointer;' +
                    'padding:2px 4px;min-height:32px;font-family:inherit">&Auml;ndern</button>';

                c.appendChild(line);
                line.querySelector('.glgift-wedit').addEventListener('click', function (e) {
                    e.preventDefault(); e.stopPropagation();
                    if (typeof Router !== 'undefined' && Router.navigate) Router.navigate('/referral');
                    else location.href = '/referral';
                });
            });
        });
    }

    function tick() {
        injectPage();
        injectWidget();
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', tick);
    else tick();
    // Gleiches Muster wie community-widget-referral-lock-patch.js:
    // schlankes Interval statt Observer auf document.body.
    setInterval(tick, 1200);
})();
