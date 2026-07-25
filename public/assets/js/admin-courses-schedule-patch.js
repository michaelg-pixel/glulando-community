/**
 * admin-courses-schedule-patch.js v1.2  (25.07.2026)
 *
 * Zeitgesteuertes Veroeffentlichen von KURSEN und BUNDLES auf /admin/courses.
 * Fuegt jeder Karte einen 🕒-Button hinzu. Im Bottom-Sheet setzt der Admin
 * Datum + Uhrzeit — Kurs/Bundle bleibt bis dahin Entwurf und geht dann
 * automatisch live (Cron, minutely).
 *
 * Backend: GET  /admin/courses/schedule
 *          POST /admin/courses/{id}/schedule          {publish_at|null}
 *          POST /admin/courses/bundles/{id}/schedule  {publish_at|null}
 *
 * Rein additiv (kein Eingriff in admin-courses.js). Mobil-optimiert:
 * Bottom-Sheet, grosse Tap-Targets, Schnellwahl-Chips.
 *
 * v1.2: + Bundle-Support (.b-edit / .b-del als Anker).
 * v1.1: MutationObserver haengt sich NIE an document.body mit subtree
 *       (CPU-Freeze-Risiko). Stattdessen Retry, bis #page-content existiert.
 */
(function () {
    'use strict';

    var FLAG = 'data-glsched';
    var schedules = { course: {}, bundle: {} };   // kind -> id -> "YYYY-MM-DD HH:MM:SS"
    var loaded = false;

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function isCoursesPage() {
        var p = location.pathname || '';
        return p.indexOf('/admin/courses') === 0;
    }

    /* --- Datums-Helfer ------------------------------------------------- */

    function pad(n) { return (n < 10 ? '0' : '') + n; }

    /** Date -> "YYYY-MM-DDTHH:MM" fuer <input type="datetime-local"> */
    function toInput(d) {
        return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate())
            + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
    }

    /** "YYYY-MM-DD HH:MM:SS" (Server) -> Date */
    function parseServer(s) {
        if (!s) return null;
        var m = String(s).replace('T', ' ').match(/^(\d{4})-(\d{2})-(\d{2})[ ](\d{2}):(\d{2})/);
        if (!m) return null;
        return new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], 0);
    }

    /** kurzes Label fuer den Button, z.B. "01.08. 10:00" */
    function shortLabel(s) {
        var d = parseServer(s);
        if (!d) return '';
        return pad(d.getDate()) + '.' + pad(d.getMonth() + 1) + '. ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
    }

    function longLabel(s) {
        var d = parseServer(s);
        if (!d) return '';
        return pad(d.getDate()) + '.' + pad(d.getMonth() + 1) + '.' + d.getFullYear()
            + ' um ' + pad(d.getHours()) + ':' + pad(d.getMinutes()) + ' Uhr';
    }

    /* --- Daten --------------------------------------------------------- */

    function loadSchedules() {
        if (typeof API === 'undefined' || !API.get) return;
        API.get('/admin/courses/schedule').then(function (res) {
            schedules = { course: {}, bundle: {} };
            ((res && res.schedules) || []).forEach(function (s) {
                schedules.course[String(s.id)] = s.publish_at;
            });
            ((res && res.bundle_schedules) || []).forEach(function (s) {
                schedules.bundle[String(s.id)] = s.publish_at;
            });
            loaded = true;
            paintButtons();
        }).catch(function () { loaded = true; });
    }

    /* --- Buttons ------------------------------------------------------- */

    function makeBtn(kind, id) {
        var btn = document.createElement('button');
        btn.className = 'btn btn-ghost gls-btn';
        btn.type = 'button';
        btn.dataset.id = String(id);
        btn.dataset.kind = kind;
        btn.title = 'Zeitgesteuert veröffentlichen';
        btn.style.cssText = 'padding:6px 8px;font-size:12px;white-space:nowrap';
        btn.textContent = '🕒';
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            openModal(kind, String(id));
        });
        return btn;
    }

    function injectFor(editSel, delSel, kind) {
        document.querySelectorAll(editSel).forEach(function (editBtn) {
            var actions = editBtn.parentElement;
            if (!actions || actions.hasAttribute(FLAG)) return;
            var id = editBtn.dataset.id;
            if (!id) return;
            actions.setAttribute(FLAG, '1');

            var btn = makeBtn(kind, id);
            var delBtn = actions.querySelector(delSel);
            if (delBtn) actions.insertBefore(btn, delBtn);
            else actions.appendChild(btn);
        });
    }

    function injectButtons() {
        injectFor('.c-edit[data-id]', '.c-del[data-id]', 'course');
        injectFor('.b-edit[data-id]', '.b-del[data-id]', 'bundle');
        paintButtons();
    }

    /** Button-Label je nach Planungsstatus aktualisieren */
    function paintButtons() {
        document.querySelectorAll('.gls-btn').forEach(function (btn) {
            var kind = btn.dataset.kind || 'course';
            var at = (schedules[kind] || {})[String(btn.dataset.id)];
            if (at) {
                btn.textContent = '🕒 ' + shortLabel(at);
                btn.style.background = 'rgba(245,158,11,.14)';
                btn.style.color = '#b45309';
                btn.style.fontWeight = '600';
                btn.title = 'Geplant für ' + longLabel(at);
            } else {
                btn.textContent = '🕒';
                btn.style.background = '';
                btn.style.color = '';
                btn.style.fontWeight = '';
                btn.title = 'Zeitgesteuert veröffentlichen';
            }
        });
    }

    /* --- Modal --------------------------------------------------------- */

    function makeModal(html) {
        var m = document.createElement('div');
        m.className = 'gls-modal';
        m.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:10000;display:flex;align-items:flex-end;justify-content:center';
        m.innerHTML = '<div style="background:var(--bg,#fff);border-radius:16px 16px 0 0;max-width:480px;width:100%;max-height:88vh;overflow-y:auto;padding:20px">' + html + '</div>';
        document.body.appendChild(m);
        m.addEventListener('click', function (e) { if (e.target === m) m.remove(); });
        if (window.matchMedia && window.matchMedia('(min-width:640px)').matches) {
            m.style.alignItems = 'center';
            m.firstChild.style.borderRadius = '16px';
            m.firstChild.style.margin = '16px';
        }
        return m;
    }

    function quickDate(days, hour) {
        var d = new Date();
        d.setDate(d.getDate() + days);
        d.setHours(hour, 0, 0, 0);
        return toInput(d);
    }

    function openModal(kind, id) {
        var isBundle = kind === 'bundle';
        var label = isBundle ? 'Bundle' : 'Kurs';
        var current = (schedules[kind] || {})[String(id)] || '';
        var curDate = parseServer(current);
        var now = new Date();
        now.setMinutes(now.getMinutes() + 5);

        var chips = [
            { l: 'Morgen 9:00', v: quickDate(1, 9) },
            { l: 'In 3 Tagen', v: quickDate(3, 9) },
            { l: 'Nächste Woche', v: quickDate(7, 9) }
        ].map(function (c) {
            return '<button type="button" class="gls-chip" data-v="' + c.v + '" '
                + 'style="padding:8px 12px;border:1px solid var(--border,#e2e8f0);border-radius:999px;'
                + 'background:transparent;font-size:13px;cursor:pointer">' + esc(c.l) + '</button>';
        }).join('');

        var note = isBundle
            ? 'Das Bundle bleibt bis zum Termin ein <strong>Entwurf</strong> und wird dann automatisch live geschaltet.'
            : 'Der Kurs bleibt bis zum Termin ein <strong>Entwurf</strong> und geht dann automatisch live. '
              + 'Deine Mitglieder bekommen zum Start die „Neuer Kurs“-Benachrichtigung.';

        var m = makeModal(
            '<h3 style="margin:0 0 4px">🕒 ' + label + ' zeitgesteuert veröffentlichen</h3>' +
            '<p style="color:var(--text-muted,#64748b);font-size:13px;margin:0 0 16px">' + note + '</p>' +
            (current
                ? '<div style="background:rgba(245,158,11,.12);color:#b45309;border-radius:10px;padding:10px 12px;font-size:13px;margin-bottom:14px">'
                    + 'Aktuell geplant für <strong>' + esc(longLabel(current)) + '</strong></div>'
                : '') +
            '<label style="font-size:13px;font-weight:600;display:block;margin-bottom:6px">Datum &amp; Uhrzeit</label>' +
            '<input type="datetime-local" class="form-input gls-input" style="width:100%;font-size:16px" ' +
            'min="' + toInput(now) + '" value="' + (curDate ? toInput(curDate) : '') + '">' +
            '<div style="display:flex;gap:8px;flex-wrap:wrap;margin:12px 0 18px">' + chips + '</div>' +
            '<div style="display:flex;gap:8px">' +
            '<button class="btn btn-primary gls-save" style="flex:1;min-height:44px">Planen</button>' +
            '<button class="btn btn-ghost gls-cancel" style="flex:1;min-height:44px">Abbrechen</button></div>' +
            (current
                ? '<button class="btn btn-ghost gls-clear" style="width:100%;margin-top:10px;min-height:44px;color:#dc2626">Planung entfernen</button>'
                : '')
        );

        var input = m.querySelector('.gls-input');

        m.querySelectorAll('.gls-chip').forEach(function (c) {
            c.addEventListener('click', function () {
                input.value = c.dataset.v;
                m.querySelectorAll('.gls-chip').forEach(function (x) { x.style.background = 'transparent'; });
                c.style.background = 'rgba(99,102,241,.12)';
            });
        });

        m.querySelector('.gls-cancel').onclick = function () { m.remove(); };

        m.querySelector('.gls-save').onclick = function () {
            var v = (input.value || '').trim();
            if (!v) { Toast.error('Bitte Datum und Uhrzeit wählen'); return; }
            if (new Date(v).getTime() <= Date.now()) {
                Toast.error('Der Termin muss in der Zukunft liegen');
                return;
            }
            var b = m.querySelector('.gls-save');
            b.disabled = true; b.textContent = '⏳ Speichere…';
            save(kind, id, v, m, b, 'Planen');
        };

        var clr = m.querySelector('.gls-clear');
        if (clr) {
            clr.onclick = function () {
                clr.disabled = true; clr.textContent = '⏳ Entferne…';
                save(kind, id, null, m, clr, 'Planung entfernen');
            };
        }
    }

    function save(kind, id, value, modal, btn, btnLabel) {
        var path = kind === 'bundle'
            ? '/admin/courses/bundles/' + id + '/schedule'
            : '/admin/courses/' + id + '/schedule';

        API.post(path, { publish_at: value })
            .then(function (r) {
                if (!schedules[kind]) schedules[kind] = {};
                if (value) {
                    schedules[kind][String(id)] = (r && r.publish_at) || value;
                    Toast.success('Veröffentlichung geplant');
                } else {
                    delete schedules[kind][String(id)];
                    Toast.success('Planung entfernt');
                }
                paintButtons();
                modal.remove();
            })
            .catch(function (e) {
                Toast.error((e && e.message) || 'Speichern fehlgeschlagen');
                btn.disabled = false; btn.textContent = btnLabel;
            });
    }

    /* --- Boot ---------------------------------------------------------- */

    var t = null;
    function onMutate() {
        clearTimeout(t);
        t = setTimeout(function () {
            if (!isCoursesPage()) return;
            injectButtons();
            if (!loaded) loadSchedules();
        }, 200);
    }

    // v1.1: NIE document.body beobachten (subtree:true auf body friert die CPU ein).
    function attachObserver(tries) {
        var root = document.getElementById('page-content');
        if (!root) {
            if ((tries || 0) < 30) setTimeout(function () { attachObserver((tries || 0) + 1); }, 400);
            return;
        }
        new MutationObserver(onMutate).observe(root, { childList: true, subtree: true });
        if (isCoursesPage()) injectButtons();
    }

    function boot() {
        attachObserver(0);
        if (isCoursesPage()) {
            loadSchedules();
            setTimeout(injectButtons, 600);
            setTimeout(injectButtons, 1600);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
