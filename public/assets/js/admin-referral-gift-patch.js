/**
 * admin-referral-gift-patch.js v1.3  (17.08.2026)
 *
 * v1.3 UX: Vollzugang und Einblick desselben Kurses schliessen sich jetzt
 *      gegenseitig aus. Vorher standen beide als eigene Zeile mit IDENTISCHEM
 *      Titel in der Liste — nur die kleine graue Unterzeile unterschied sie.
 *      Wer beide anhakte, bekam im Werber-Dialog und in der Standard-Geschenk-
 *      Auswahl zwei gleich benannte Eintraege und konnte nicht erkennen, welcher
 *      welcher ist. Jetzt: pro Kurs genau EINE Wahl (Vollzugang ODER Einblick),
 *      Einblick-Eintraege tragen zusaetzlich das Suffix "— Einblick" in der
 *      Standard-Geschenk-Auswahl. Bereits gespeicherte Doppel-Auswahlen werden
 *      beim Laden aufgeloest (Vollzugang gewinnt) und der Admin darauf hingewiesen.
 * v1.2 BUGFIX: v1.1 nutzte einen MutationObserver mit subtree:true auf
 *      #page-content. Das ist projektweit verboten (CPU-Freeze, siehe
 *      member-course-share-patch.js v1.1 und
 *      member-course-preview-lessons-patch.js v2.1). Der Observer feuerte
 *      bei JEDER DOM-Aenderung der gesamten Admin-Oberflaeche, obwohl nur
 *      ein einziges Element (#ref-tabs) beobachtet werden sollte. Ersetzt
 *      durch popstate + Link-Klick-Delegation + begrenzte Timeouts und ein
 *      schlankes Interval, das nur etwas tut, wenn #ref-tabs neu gerendert
 *      wurde.
 * v1.1: + Tab "💰 Provision". Das DS24-Partnerprogramm war bis dahin fest
 *       verdrahtet: nur Plattform-Produkte, immer 10 %, generischer Signup-
 *       Link. Ein Community-Admin mit eigenen DS24-Produkten konnte gar
 *       nichts einstellen — der Werber-Tag griff bei seinen Produkten nie.
 *       Jetzt drei Felder je Community: eigene Produkt-IDs, Provisionssatz
 *       (0-50, reiner ANZEIGEWERT) und Affiliate-Anmeldelink.
 * v1.0: Tab "🎁 Geschenk" (Willkommensgeschenk-Pool).
 *
 * Rein additiv: greift NICHT in die Closure von admin-referral.js ein.
 * Der bestehende Tab-Handler kennt 'gift'/'ds24' nicht und macht dafuer
 * nichts — das Rendering uebernehmen die Listener auf den injizierten
 * Buttons.
 *
 * Backend: ReferralGiftController + ReferralDs24Controller
 *   GET   /admin/referral/gift-options | gift-config | ds24
 *   PATCH /admin/referral/gift-config  | ds24
 *
 * Mobil: Karten-Liste mit 56px Tap-Targets.
 */
(function () {
    'use strict';

    var FLAG = 'data-glgift';
    var MAX = 5;

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function money(v) {
        var n = parseFloat(v);
        if (!isFinite(n) || n <= 0) return null;
        return n.toFixed(2).replace('.', ',') + ' €';
    }

    /**
     * v1.3: Gruppenschluessel eines Refs. course_12 und preview_12 gehoeren
     * zum selben Kurs und duerfen nie gleichzeitig gewaehlt sein.
     * PDFs haben keinen Partner -> null (keine Einschraenkung).
     */
    function groupKey(ref) {
        var m = /^(course|preview)_(\d+)$/.exec(String(ref || ''));
        return m ? m[2] : null;
    }

    // ── Tabs injizieren ────────────────────────────────────────
    function injectTabs() {
        var tabs = document.getElementById('ref-tabs');
        if (!tabs || tabs.hasAttribute(FLAG)) return;
        tabs.setAttribute(FLAG, '1');

        var gift = document.createElement('button');
        gift.className = 'tab';
        gift.setAttribute('data-tab', 'gift');
        gift.innerHTML = '&#x1F381; Geschenk';
        tabs.appendChild(gift);
        gift.addEventListener('click', function () { renderGift(); });

        var ds24 = document.createElement('button');
        ds24.className = 'tab';
        ds24.setAttribute('data-tab', 'ds24');
        ds24.innerHTML = '&#x1F4B0; Provision';
        tabs.appendChild(ds24);
        ds24.addEventListener('click', function () { renderDs24(); });
    }

    // ══════════════════════════════════════════════════════════
    // TAB 1 — Willkommensgeschenk
    // ══════════════════════════════════════════════════════════
    function renderGift() {
        var area = document.getElementById('ref-content');
        if (!area) return;
        area.innerHTML = '<div class="skeleton" style="height:260px"></div>';

        Promise.all([
            API.get('/admin/referral/gift-config').catch(function () { return null; }),
            API.get('/admin/referral/gift-options').catch(function () { return null; })
        ]).then(function (r) {
            var cfg = r[0] || {};
            var opt = r[1] || {};
            MAX = opt.max_pool || cfg.max_pool || 5;
            var selected = (cfg.pool || []).map(function (p) { return p.ref; });
            drawGift(area, opt.options || [], selected, cfg.default || null, !!cfg.enabled);
        }).catch(function () {
            area.innerHTML = '<div class="empty-state"><div class="icon">&#x26A0;&#xFE0F;</div><h3>Konnte nicht geladen werden</h3></div>';
        });
    }

    function drawGift(area, options, selected, def, enabled) {
        if (!options.length) {
            area.innerHTML =
                '<div class="card"><div class="card-body" style="text-align:center;padding:32px 20px">' +
                '<div style="font-size:40px;margin-bottom:10px">&#x1F381;</div>' +
                '<h3 style="margin:0 0 8px">Noch nichts zum Verschenken</h3>' +
                '<p class="text-sm text-muted" style="max-width:420px;margin:0 auto 18px">' +
                'Es gibt keinen <strong>ver&ouml;ffentlichten</strong> Kurs und keine aktive PDF-Resource. ' +
                'Ver&ouml;ffentliche zuerst einen Kurs &mdash; am besten mit hinterlegtem Preis, damit im ' +
                'Einladungstext ein konkreter Wert genannt werden kann.</p>' +
                '<button class="btn btn-primary" id="glg-tocourses">Zu den Kursen &rarr;</button>' +
                '</div></div>';
            var t = document.getElementById('glg-tocourses');
            if (t) t.addEventListener('click', function () { Router.navigate('/admin/courses'); });
            return;
        }

        // v1.3: Alt-Konfigurationen bereinigen — pro Kurs bleibt nur EINE Wahl.
        // Vollzugang gewinnt, weil er das groessere Geschenk ist.
        var cleaned = [];
        var dropped = 0;
        selected.forEach(function (ref) {
            var g = groupKey(ref);
            if (g === null) { cleaned.push(ref); return; }
            var rival = /^course_/.test(ref) ? ('preview_' + g) : ('course_' + g);
            if (selected.indexOf(rival) !== -1 && /^preview_/.test(ref)) { dropped++; return; }
            cleaned.push(ref);
        });
        selected = cleaned;
        if (def && selected.indexOf(def) === -1) def = selected[0] || null;

        var rows = options.map(function (o) {
            var isSel = selected.indexOf(o.ref) !== -1;
            var val = money(o.value_eur);
            var kind = o.type === 'course' ? 'Kurs'
                     : (o.type === 'preview' ? 'Einblick' : 'PDF');
            var sub = (o.type === 'course' && val) ? (kind + ' &middot; Wert ' + esc(val))
                    : (o.type === 'preview'
                        ? ('Einblick &middot; ' + (o.preview_count || 0) + ' Gratis-Lektionen')
                        : kind);
            var warn = (o.type === 'course' && !val)
                ? '<span style="display:block;font-size:11px;color:var(--warning,#d97706);margin-top:2px">Kein Preis hinterlegt &mdash; im Text erscheint kein Wert</span>'
                : '';
            return '<label class="glg-item" style="display:flex;align-items:center;gap:12px;padding:12px;border:1px solid var(--border,#e2e8f0);border-radius:12px;margin-bottom:8px;cursor:pointer;min-height:56px">' +
                '<input type="checkbox" class="glg-cb" data-ref="' + esc(o.ref) + '"' + (isSel ? ' checked' : '') +
                ' style="width:20px;height:20px;flex-shrink:0">' +
                '<span style="font-size:20px;flex-shrink:0">' + esc(o.icon || '🎁') + '</span>' +
                '<span style="flex:1;min-width:0">' +
                '<span style="display:block;font-weight:600;font-size:14px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + esc(o.title) + '</span>' +
                '<span style="display:block;font-size:12px;color:var(--text-muted,#64748b)">' + sub + '</span>' + warn +
                '</span></label>';
        }).join('');

        area.innerHTML =
            '<div class="card"><div class="card-body" style="max-width:680px">' +
            '<div class="flex items-center gap-3 mb-3">' +
            '<label class="switch"><input type="checkbox" id="glg-enabled"' + (enabled ? ' checked' : '') + '><span class="slider"></span></label>' +
            '<span class="font-semibold">Willkommensgeschenk aktivieren</span></div>' +
            '<p class="text-sm text-muted mb-4">Der Werber w&auml;hlt beim Teilen <strong>eines</strong> dieser Geschenke aus. ' +
            'Der Geworbene erh&auml;lt es nach der E-Mail-Best&auml;tigung. Die Punkte des Werbers bleiben davon unber&uuml;hrt. ' +
            'Pro Kurs ist <strong>entweder</strong> der Vollzugang <strong>oder</strong> der Einblick m&ouml;glich.</p>' +
            '<div id="glg-list">' + rows + '</div>' +
            '<div id="glg-count" class="text-xs text-muted" style="margin-top:6px"></div>' +
            '<div class="form-group" style="margin-top:18px"><label class="form-label">Standard-Geschenk</label>' +
            '<select class="form-input" id="glg-default" style="width:100%"></select>' +
            '<span class="text-xs text-muted">Gilt, wenn der Werber nichts ausw&auml;hlt.</span></div>' +
            '<button class="btn btn-primary" id="glg-save" style="margin-top:8px">Speichern</button>' +
            '</div></div>';

        var listEl = document.getElementById('glg-list');
        var defEl = document.getElementById('glg-default');
        var cntEl = document.getElementById('glg-count');

        function checked() {
            return [].slice.call(listEl.querySelectorAll('.glg-cb:checked'))
                .map(function (c) { return c.getAttribute('data-ref'); });
        }

        /** v1.3: Titel fuer die Standard-Geschenk-Auswahl eindeutig machen. */
        function optLabel(o, ref) {
            if (!o) return ref;
            return o.title + (o.type === 'preview' ? ' \u2014 Einblick' : '');
        }

        function sync(keepDef) {
            var sel = checked();
            cntEl.textContent = sel.length + ' von ' + MAX + ' ausgew\u00e4hlt';
            var prev = keepDef || defEl.value;
            defEl.innerHTML = sel.length
                ? sel.map(function (ref) {
                    var o = options.filter(function (x) { return x.ref === ref; })[0];
                    return '<option value="' + esc(ref) + '">' + esc(optLabel(o, ref)) + '</option>';
                }).join('')
                : '<option value="">&mdash; noch nichts ausgew&auml;hlt &mdash;</option>';
            if (prev && sel.indexOf(prev) !== -1) defEl.value = prev;
        }

        listEl.addEventListener('change', function (e) {
            var cb = e.target;
            if (!cb.classList || !cb.classList.contains('glg-cb')) return;

            // v1.3: Gegenstueck desselben Kurses abwaehlen (Vollzugang <-> Einblick)
            if (cb.checked) {
                var ref = cb.getAttribute('data-ref');
                var g = groupKey(ref);
                if (g !== null) {
                    var rival = /^course_/.test(ref) ? ('preview_' + g) : ('course_' + g);
                    var other = listEl.querySelector('.glg-cb[data-ref="' + rival + '"]');
                    if (other && other.checked) {
                        other.checked = false;
                        Toast.success(/^course_/.test(ref)
                            ? 'Vollzugang gew\u00e4hlt \u2014 der Einblick wurde abgew\u00e4hlt.'
                            : 'Einblick gew\u00e4hlt \u2014 der Vollzugang wurde abgew\u00e4hlt.');
                    }
                }
            }

            if (cb.checked && checked().length > MAX) {
                cb.checked = false;
                Toast.error('Maximal ' + MAX + ' Geschenke');
            }
            sync();
        });

        sync(def);

        if (dropped > 0) {
            Toast.success('Pro Kurs ist nur ein Geschenk m\u00f6glich \u2014 ' + dropped +
                ' Einblick wurde abgew\u00e4hlt. Zum \u00dcbernehmen speichern.');
        }

        document.getElementById('glg-save').addEventListener('click', function () {
            var btn = this;
            var on = document.getElementById('glg-enabled').checked;
            var pool = checked();
            if (on && !pool.length) { Toast.error('Bitte mindestens ein Geschenk ausw\u00e4hlen'); return; }

            btn.disabled = true;
            var old = btn.innerHTML;
            btn.innerHTML = '<span class="spinner-sm"></span>';

            API.patch('/admin/referral/gift-config', {
                enabled: on,
                pool: pool,
                default: defEl.value || null
            }).then(function (res) {
                if (res) {
                    var skipped = (res.skipped || []).length;
                    if (skipped) Toast.error(skipped + ' Eintrag/Eintr\u00e4ge verworfen (nicht mehr verf\u00fcgbar)');
                    else Toast.success('Willkommensgeschenke gespeichert!');
                }
                btn.disabled = false; btn.innerHTML = old;
            }).catch(function (e) {
                Toast.error((e && e.message) || 'Speichern fehlgeschlagen');
                btn.disabled = false; btn.innerHTML = old;
            });
        });
    }

    // ══════════════════════════════════════════════════════════
    // TAB 2 — DS24-Provision
    // ══════════════════════════════════════════════════════════
    function renderDs24() {
        var area = document.getElementById('ref-content');
        if (!area) return;
        area.innerHTML = '<div class="skeleton" style="height:240px"></div>';

        API.get('/admin/referral/ds24').then(function (d) {
            drawDs24(area, d || {});
        }).catch(function () {
            area.innerHTML = '<div class="empty-state"><div class="icon">&#x26A0;&#xFE0F;</div><h3>Konnte nicht geladen werden</h3></div>';
        });
    }

    function drawDs24(area, d) {
        var max = d.max_percent || 50;

        area.innerHTML =
            '<div class="card"><div class="card-body" style="max-width:680px">' +
            '<h3 style="margin:0 0 6px">&#x1F4B0; Partnerprogramm f&uuml;r deine Mitglieder</h3>' +
            '<p class="text-sm text-muted" style="margin:0 0 16px">Wer &uuml;ber den Empfehlungslink eines Mitglieds ' +
            'beitritt und danach eines deiner Digistore24-Produkte kauft, bringt dem Werber Provision &mdash; ' +
            'ausgezahlt direkt von Digistore24, nicht von dir.</p>' +

            '<div class="form-group"><label class="form-label">Deine Digistore24-Produkt-IDs</label>' +
            '<input class="form-input" id="gld-ids" type="text" inputmode="numeric" ' +
            'placeholder="z.B. 685858, 690165" value="' + esc(d.product_ids || '') + '" style="width:100%">' +
            '<span class="text-xs text-muted">Kommagetrennt. <strong>Nur bei diesen Produkten</strong> wird der Werber ' +
            'als Partner eingesetzt. Ohne Eintrag passiert nichts.</span></div>' +

            '<div class="form-group"><label class="form-label">Provision in % (Anzeige)</label>' +
            '<input class="form-input" id="gld-pct" type="number" min="0" max="' + max + '" ' +
            'value="' + (parseInt(d.commission_percent, 10) || 0) + '" style="max-width:140px"></div>' +

            '<div style="display:flex;gap:9px;padding:11px 13px;border-radius:10px;margin:0 0 16px;' +
            'background:rgba(217,119,6,.09);border:1px solid rgba(217,119,6,.28)">' +
            '<span style="flex-shrink:0">&#x26A0;&#xFE0F;</span>' +
            '<span style="font-size:12.5px;line-height:1.5">Dieser Wert wird deinen Mitgliedern nur <strong>angezeigt</strong>. ' +
            'Die tats&auml;chliche Provision stellst du <strong>im Digistore24-Produkt</strong> ein. ' +
            'Trag hier denselben Satz ein &mdash; sonst versprichst du etwas, das nicht ausgezahlt wird.</span></div>' +

            '<div class="form-group"><label class="form-label">Affiliate-Anmeldelink (Digistore24)</label>' +
            '<input class="form-input" id="gld-url" type="url" placeholder="https://www.digistore24.com/signup/..." ' +
            'value="' + esc(d.signup_url || '') + '" style="width:100%">' +
            '<span class="text-xs text-muted">Wird dem Mitglied als Button gezeigt. Nur https-Adressen.</span></div>' +

            '<button class="btn btn-primary" id="gld-save">Speichern</button>' +
            '</div></div>';

        document.getElementById('gld-save').addEventListener('click', function () {
            var btn = this, old = btn.innerHTML;
            var pct = parseInt(document.getElementById('gld-pct').value, 10);
            if (isNaN(pct) || pct < 0 || pct > max) {
                Toast.error('Provision muss zwischen 0 und ' + max + ' % liegen');
                return;
            }
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';

            API.patch('/admin/referral/ds24', {
                product_ids: document.getElementById('gld-ids').value,
                commission_percent: pct,
                signup_url: document.getElementById('gld-url').value.trim()
            }).then(function (r) {
                if (r) {
                    var sk = (r.skipped || []).length;
                    if (sk) Toast.error(sk + ' Produkt-ID verworfen (nur Ziffern erlaubt)');
                    else Toast.success('Partnerprogramm gespeichert!');
                    if (r.product_ids !== undefined) document.getElementById('gld-ids').value = r.product_ids;
                }
                btn.disabled = false; btn.innerHTML = old;
            }).catch(function (e) {
                Toast.error((e && e.message) || 'Speichern fehlgeschlagen');
                btn.disabled = false; btn.innerHTML = old;
            });
        });
    }

    // ── SPA: Seite wird neu gerendert -> Tabs nachziehen ────────
    // v1.2: KEIN MutationObserver. injectTabs() ist durch das FLAG-Attribut
    // idempotent, ein Aufruf kostet nur ein getElementById.
    function boot() {
        injectTabs();
        [300, 800, 1600, 2600].forEach(function (ms) { setTimeout(injectTabs, ms); });
        window.addEventListener('popstate', function () { setTimeout(injectTabs, 250); });
        document.addEventListener('click', function (e) {
            if (e.target && e.target.closest && e.target.closest('a[data-link]')) {
                setTimeout(injectTabs, 300);
            }
        }, true);
        setInterval(function () {
            var t = document.getElementById('ref-tabs');
            if (t && !t.hasAttribute(FLAG)) injectTabs();
        }, 1500);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
