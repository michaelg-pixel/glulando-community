/**
 * admin-courses-copy-patch.js v1.1  (27.06.2026)
 * Fuegt jeder Kurs-Karte auf /admin/courses einen "Kopieren"-Button (📋) hinzu,
 * der einen Kurs (inkl. Module + Lektionen) in eine andere Community kopiert.
 * Backend: GET /admin/courses/copy-targets, POST /admin/courses/{id}/copy
 * (AdminCourseController v1.9). Rein additiv — greift nicht in die bestehende
 * admin-courses.js Closure ein, sondern haengt sich per Delegation/Observer an
 * die gerenderte Kursliste (#c-list .card mit .c-edit).
 * Mobil-optimiert: Bottom-Sheet-Modal, grosse Tap-Targets.
 *
 * v1.1: API.request (api-resilience-patch) gibt bereits `data.data || data`
 *       zurueck — der Server-Envelope ist also schon ausgepackt. Toast las
 *       faelschlich r.data.lessons (immer undefined) -> jetzt r.lessons.
 */
(function () {
    'use strict';

    var INJECT_FLAG = 'data-glcopy';

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    // Copy-Button in jede Kurs-Karte injizieren, die noch keinen hat.
    function injectButtons() {
        var list = document.getElementById('c-list');
        if (!list) return;
        list.querySelectorAll('.c-edit').forEach(function (editBtn) {
            var actions = editBtn.parentElement;
            if (!actions || actions.hasAttribute(INJECT_FLAG)) return;
            var id = editBtn.dataset.id;
            if (!id) return;
            actions.setAttribute(INJECT_FLAG, '1');
            var btn = document.createElement('button');
            btn.className = 'btn btn-ghost glc-copy';
            btn.dataset.id = id;
            btn.title = 'In andere Community kopieren';
            btn.style.cssText = 'padding:6px 8px;font-size:12px';
            btn.textContent = '📋';
            // vor dem Loeschen-Button (.c-del) einsortieren, sonst ans Ende
            var delBtn = actions.querySelector('.c-del');
            if (delBtn) actions.insertBefore(btn, delBtn);
            else actions.appendChild(btn);
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                openCopyModal(id);
            });
        });
    }

    function makeModal(html) {
        var m = document.createElement('div');
        m.className = 'glc-modal';
        m.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:10000;display:flex;align-items:flex-end;justify-content:center;padding:0';
        m.innerHTML = '<div style="background:var(--bg,#fff);border-radius:16px 16px 0 0;max-width:480px;width:100%;max-height:85vh;overflow-y:auto;padding:20px">' + html + '</div>';
        document.body.appendChild(m);
        m.addEventListener('click', function (e) { if (e.target === m) m.remove(); });
        // ab Tablet zentriert statt Bottom-Sheet
        if (window.matchMedia && window.matchMedia('(min-width:640px)').matches) {
            m.style.alignItems = 'center';
            m.firstChild.style.borderRadius = '16px';
            m.firstChild.style.margin = '16px';
        }
        return m;
    }

    function openCopyModal(courseId) {
        var loading = makeModal(
            '<h3 style="margin:0 0 12px">📋 Kurs kopieren</h3>' +
            '<div style="text-align:center;padding:24px;color:var(--text-muted,#64748b)">Lade Communities…</div>'
        );

        API.get('/admin/courses/copy-targets').then(function (res) {
            var targets = (res && res.targets) || [];
            loading.remove();

            if (!targets.length) {
                var nm = makeModal(
                    '<h3 style="margin:0 0 12px">📋 Kurs kopieren</h3>' +
                    '<p style="color:var(--text-muted,#64748b);font-size:14px;margin:0 0 16px">Es gibt keine andere Community, in die du kopieren kannst. Lege erst eine zweite Community an (mit freigeschaltetem Videokurs-Modul).</p>' +
                    '<button class="btn btn-ghost glc-close" style="width:100%">Schließen</button>'
                );
                nm.querySelector('.glc-close').onclick = function () { nm.remove(); };
                return;
            }

            var opts = targets.map(function (t) {
                var label = (t.emoji ? t.emoji + ' ' : '') + esc(t.name);
                return '<option value="' + t.id + '">' + label + '</option>';
            }).join('');

            var m = makeModal(
                '<h3 style="margin:0 0 4px">📋 Kurs kopieren</h3>' +
                '<p style="color:var(--text-muted,#64748b);font-size:13px;margin:0 0 16px">Der Kurs wird mit allen Modulen & Lektionen als <strong>Entwurf</strong> in die Ziel-Community kopiert. Preis/DS24-IDs werden nicht übernommen.</p>' +
                '<div style="margin-bottom:14px"><label style="font-size:13px;font-weight:600;display:block;margin-bottom:6px">Ziel-Community</label>' +
                '<select class="form-input glc-target" style="width:100%">' + opts + '</select></div>' +
                '<div style="margin-bottom:18px"><label style="font-size:13px;font-weight:600;display:block;margin-bottom:6px">Neuer Titel <span style="font-weight:400;color:var(--text-muted,#94a3b8)">(optional)</span></label>' +
                '<input class="form-input glc-title" placeholder="Leer = „… (Kopie)“" style="width:100%"></div>' +
                '<div style="display:flex;gap:8px">' +
                '<button class="btn btn-primary glc-go" style="flex:1">Kopieren</button>' +
                '<button class="btn btn-ghost glc-cancel" style="flex:1">Abbrechen</button></div>'
            );

            m.querySelector('.glc-cancel').onclick = function () { m.remove(); };
            m.querySelector('.glc-go').onclick = function () {
                var target = parseInt(m.querySelector('.glc-target').value, 10);
                var title = m.querySelector('.glc-title').value.trim();
                if (!target) { Toast.error('Bitte Ziel-Community wählen'); return; }
                var btn = m.querySelector('.glc-go');
                btn.disabled = true; btn.textContent = '⏳ Kopiere…';
                var payload = { target_webapp_id: target };
                if (title) payload.title = title;
                API.post('/admin/courses/' + courseId + '/copy', payload).then(function (r) {
                    if (r) {
                        // v1.1: API.request hat den Envelope schon ausgepackt -> r.lessons
                        var n = (r && r.lessons) || 0;
                        Toast.success('Kurs kopiert' + (n ? ' (' + n + ' Lektionen)' : ''));
                        m.remove();
                    } else {
                        btn.disabled = false; btn.textContent = 'Kopieren';
                    }
                }).catch(function (e) {
                    Toast.error((e && e.message) || 'Kopieren fehlgeschlagen');
                    btn.disabled = false; btn.textContent = 'Kopieren';
                });
            };
        }).catch(function () {
            loading.remove();
            Toast.error('Communities konnten nicht geladen werden');
        });
    }

    // Liste wird per SPA neu gerendert -> beobachten und Buttons nachziehen.
    var obs = new MutationObserver(function () { injectButtons(); });
    function startObserver() {
        var root = document.getElementById('page-content') || document.body;
        obs.observe(root, { childList: true, subtree: true });
        injectButtons();
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', startObserver);
    } else {
        startObserver();
    }
})();
