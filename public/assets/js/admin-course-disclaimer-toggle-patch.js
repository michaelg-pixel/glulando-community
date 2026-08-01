/**
 * glulando — Admin Course Disclaimer Toggle v1.0 (01.08.2026)
 *
 * Schaltet den Aufklaerungs-Hinweis vor Kursstart pro Kurs an/aus und laesst
 * optional einen eigenen Text hinterlegen. Bis dahin war courses
 * .disclaimer_required nur per SQL setzbar — neue Kurse liefen ohne Popup.
 *
 * Endpoints:
 *   GET /admin/courses/{id}/disclaimer
 *   PUT /admin/courses/{id}/disclaimer   { required, text }
 *
 * Additiv: haengt sich als Button neben "💳 Abrechnung" in den Kurs-Editor
 * (#ce-billing als Anker), admin-course-editor.js bleibt unveraendert.
 * Nach jedem render() des Editors wird der Button per MutationObserver neu
 * gesetzt.
 *
 * Hinweis zur Versionierung: aendert sich der Text, zaehlt das Backend
 * disclaimer_version hoch -> bereits bestaetigende Mitglieder muessen erneut
 * bestaetigen. Das Modal weist darauf hin, bevor gespeichert wird.
 *
 * Mobile-optimiert.
 */
(function () {
    'use strict';
    if (window.__glCourseDisclaimerToggle) return;
    window.__glCourseDisclaimerToggle = true;

    var FLAG = 'data-gl-disc-added';

    function esc(s) {
        if (window.H && H.esc) return H.esc(s);
        var d = document.createElement('div');
        d.textContent = String(s == null ? '' : s);
        return d.innerHTML;
    }

    function toastOk(m) { if (window.Toast && Toast.success) Toast.success(m); }
    function toastErr(m) { if (window.Toast && Toast.error) Toast.error(m); }

    function openModal(courseId) {
        var m = document.createElement('div');
        m.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;' +
            'display:flex;align-items:flex-start;justify-content:center;padding:16px;overflow-y:auto';
        m.innerHTML = '<div style="background:var(--bg);border-radius:12px;max-width:560px;width:100%;' +
            'margin:20px 0;padding:20px"><div class="skeleton" style="height:60px"></div></div>';
        document.body.appendChild(m);
        m.onclick = function (e) { if (e.target === m) m.remove(); };

        API.get('/admin/courses/' + courseId + '/disclaimer').then(function (res) {
            var d = res || {};
            var on = parseInt(d.required, 10) === 1;
            var already = parseInt(d.accept_count, 10) || 0;

            m.firstChild.innerHTML =
                '<h3 style="margin:0 0 6px">\u2695\uFE0F Hinweis vor Kursstart</h3>' +
                '<p class="text-xs text-muted" style="margin:0 0 14px;line-height:1.5">' +
                    'Einmaliges Pop-up beim ersten Aufruf des Kurses. Die Kenntnisnahme wird ' +
                    'mit Zeitpunkt, Textversion und IP protokolliert (SuperAdmin \u2192 Consents).</p>' +
                '<div class="form-group" style="display:flex;align-items:center;gap:10px;' +
                    'background:rgba(99,102,241,.06);padding:12px;border-radius:8px;margin-bottom:14px">' +
                    '<label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:600;font-size:14px">' +
                        '<input type="checkbox" id="disc-on"' + (on ? ' checked' : '') +
                            ' style="width:18px;height:18px">' +
                        'Hinweis f\u00fcr diesen Kurs anzeigen' +
                    '</label>' +
                '</div>' +
                '<div class="form-group">' +
                    '<label class="form-label">Eigener Text <span class="text-xs text-muted">' +
                        '(optional \u2014 leer = Standardtext)</span></label>' +
                    '<textarea class="form-textarea" id="disc-text" rows="8" maxlength="5000" ' +
                        'placeholder="' + esc((d.default_text || '').slice(0, 160)) + ' \u2026">' +
                        esc(d.text || '') + '</textarea>' +
                    '<p class="text-xs text-muted" style="margin:4px 0 0">' +
                        'Zeilen mit "- " werden als Aufz\u00e4hlung dargestellt.</p>' +
                '</div>' +
                '<div class="form-group" style="background:#f8fafc;border:1px solid #e2e8f0;' +
                    'border-radius:8px;padding:10px;font-size:12px;line-height:1.5;color:#64748b">' +
                    'Aktuelle Textversion: <strong>' + esc(d.version || '1.0') + '</strong>' +
                    (already > 0
                        ? ' \u00b7 bereits ' + already + ' Best\u00e4tigung' + (already === 1 ? '' : 'en') +
                          '<br>\u26a0\uFE0F Textänderung setzt eine neue Version \u2014 alle Mitglieder ' +
                          'best\u00e4tigen dann erneut.'
                        : '') +
                '</div>' +
                '<div style="display:flex;gap:8px;margin-top:14px;flex-wrap:wrap">' +
                    '<button class="btn btn-primary" id="disc-save" style="flex:1;min-width:140px">' +
                        '\uD83D\uDCBE Speichern</button>' +
                    '<button class="btn btn-ghost" id="disc-cancel" style="flex:1;min-width:100px">' +
                        'Abbrechen</button>' +
                '</div>';

            var $ = function (id) { return document.getElementById(id); };
            var origText = String(d.text || '').trim();

            $('disc-cancel').onclick = function () { m.remove(); };

            $('disc-save').onclick = async function () {
                var txt = $('disc-text').value.trim();
                if (already > 0 && txt !== origText) {
                    if (!confirm('Der Text wurde ge\u00e4ndert. Alle ' + already +
                        ' bisherigen Best\u00e4tigungen verlieren ihre G\u00fcltigkeit und ' +
                        'Mitglieder m\u00fcssen erneut best\u00e4tigen. Fortfahren?')) return;
                }
                var btn = this;
                btn.disabled = true;
                btn.textContent = '\u23F3 Speichern \u2026';
                try {
                    var r = await API.put('/admin/courses/' + courseId + '/disclaimer', {
                        required: $('disc-on').checked ? 1 : 0,
                        text: txt
                    });
                    if (r) {
                        toastOk($('disc-on').checked
                            ? 'Hinweis aktiviert'
                            : 'Hinweis deaktiviert');
                        m.remove();
                    } else {
                        btn.disabled = false;
                        btn.textContent = '\uD83D\uDCBE Speichern';
                    }
                } catch (e) {
                    toastErr('Speichern fehlgeschlagen');
                    btn.disabled = false;
                    btn.textContent = '\uD83D\uDCBE Speichern';
                }
            };
        }).catch(function () {
            toastErr('Einstellungen konnten nicht geladen werden');
            m.remove();
        });
    }

    /* Kurs-ID aus der Editor-Route /admin/courses/{id}/edit */
    function editorCourseId() {
        var mm = /^\/admin\/courses\/(\d+)\/edit$/.exec(location.pathname || '');
        return mm ? parseInt(mm[1], 10) : 0;
    }

    function scan() {
        var id = editorCourseId();
        if (!id) return;
        var anchor = document.getElementById('ce-billing');
        if (!anchor || !anchor.parentElement) return;
        var host = anchor.parentElement;
        if (host.hasAttribute(FLAG)) return;

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-ghost gl-disc-btn';
        btn.style.cssText = 'padding:10px 14px';
        btn.title = 'Hinweis vor Kursstart konfigurieren';
        btn.textContent = '\u2695\uFE0F Hinweis';
        btn.onclick = function (e) {
            e.preventDefault();
            e.stopPropagation();
            openModal(id);
        };
        host.insertBefore(btn, anchor);
        host.setAttribute(FLAG, '1');
    }

    function init() {
        scan();
        new MutationObserver(function () { scan(); })
            .observe(document.body, { childList: true, subtree: true });
        console.log('[admin-course-disclaimer-toggle v1.0] active');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
