/**
 * admin-referral-gift-patch.js v1.0  (15.08.2026)
 *
 * Fuegt auf /admin/referral einen 4. Tab "🎁 Geschenk" hinzu.
 * Dort gibt der Admin frei, WELCHE Kurse/PDFs ein Werber als
 * Willkommensgeschenk fuer den Geworbenen verschenken darf (max. 5)
 * und welches davon Standard ist.
 *
 * Rein additiv: greift NICHT in die Closure von admin-referral.js ein.
 * Der bestehende Tab-Handler kennt 'gift' nicht und macht dafuer nichts —
 * das Rendering uebernimmt der Listener auf dem injizierten Button.
 *
 * Backend: ReferralGiftController
 *   GET   /admin/referral/gift-options
 *   GET   /admin/referral/gift-config
 *   PATCH /admin/referral/gift-config
 *
 * Mobil: Karten-Liste mit 56px Tap-Targets, Standard-Auswahl als Select
 * (kein verschachteltes Interaktiv-Element im Label).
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

    // ── Tab injizieren ─────────────────────────────────────────
    function injectTab() {
        var tabs = document.getElementById('ref-tabs');
        if (!tabs || tabs.hasAttribute(FLAG)) return;
        tabs.setAttribute(FLAG, '1');

        var b = document.createElement('button');
        b.className = 'tab';
        b.setAttribute('data-tab', 'gift');
        b.innerHTML = '&#x1F381; Geschenk';
        tabs.appendChild(b);
        b.addEventListener('click', function () { renderGift(); });
    }

    // ── Daten laden ────────────────────────────────────────────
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
            draw(area, opt.options || [], selected, cfg.default || null, !!cfg.enabled);
        }).catch(function () {
            area.innerHTML = '<div class="empty-state"><div class="icon">&#x26A0;&#xFE0F;</div><h3>Konnte nicht geladen werden</h3></div>';
        });
    }

    // ── Rendering ──────────────────────────────────────────────
    function draw(area, options, selected, def, enabled) {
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

        var rows = options.map(function (o) {
            var isSel = selected.indexOf(o.ref) !== -1;
            var val = money(o.value_eur);
            var kind = o.type === 'course' ? 'Kurs' : 'PDF';
            var sub = val ? (kind + ' &middot; Wert ' + esc(val)) : kind;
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
            'Der Geworbene erh&auml;lt es nach der E-Mail-Best&auml;tigung. Die Punkte des Werbers bleiben davon unber&uuml;hrt.</p>' +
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

        function sync(keepDef) {
            var sel = checked();
            cntEl.textContent = sel.length + ' von ' + MAX + ' ausgew\u00e4hlt';
            var prev = keepDef || defEl.value;
            defEl.innerHTML = sel.length
                ? sel.map(function (ref) {
                    var o = options.filter(function (x) { return x.ref === ref; })[0];
                    return '<option value="' + esc(ref) + '">' + esc(o ? o.title : ref) + '</option>';
                }).join('')
                : '<option value="">&mdash; noch nichts ausgew&auml;hlt &mdash;</option>';
            if (prev && sel.indexOf(prev) !== -1) defEl.value = prev;
        }

        listEl.addEventListener('change', function (e) {
            var cb = e.target;
            if (!cb.classList || !cb.classList.contains('glg-cb')) return;
            if (cb.checked && checked().length > MAX) {
                cb.checked = false;
                Toast.error('Maximal ' + MAX + ' Geschenke');
            }
            sync();
        });

        sync(def);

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

    // ── SPA: Seite wird neu gerendert -> Tab nachziehen ────────
    var obs = new MutationObserver(function () { injectTab(); });
    function start() {
        var root = document.getElementById('page-content') || document.body;
        obs.observe(root, { childList: true, subtree: true });
        injectTab();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
