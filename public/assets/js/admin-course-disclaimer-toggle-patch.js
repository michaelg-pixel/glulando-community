/**
 * glulando — Admin Course Disclaimer Toggle v1.3 (07.08.2026)
 *
 * v1.3: + ⚕️-Icon direkt in der Kurs-Karte auf /admin/courses. Bisher war
 *       der Hinweis nur IM Editor erreichbar — auf der Uebersicht sah der
 *       Admin nichts und fand das Feature nicht. Anker ist .c-edit[data-id]
 *       (gleiches Muster wie admin-course-cert-settings.js), eingefuegt vor
 *       .c-del. Oeffnet dasselbe Modal.
 *
 * v1.2: FIX mobil unsichtbar. Das Banner wurde als Sibling der Button-Leiste
 *       (#ce-billing) eingehaengt — deren Container ist aber eine Flex-Row
 *       (justify-between). Das Banner wurde damit selbst zum Flex-Item und
 *       auf schmalen Screens auf wenige Pixel zusammengedrueckt. Anker jetzt
 *       #mod-list (voller Content-Breite), + flex-basis:100% als Netz.
 *       Ausserdem: render() des Editors ersetzt das gesamte innerHTML ->
 *       Banner verschwand nach jeder Aktion. Ergebnis wird jetzt gecacht und
 *       ohne erneute API-Calls neu gezeichnet.
 *
 * v1.1: + Auto-Vorschlag. Oeffnet ein Admin den Editor eines Kurses mit
 *       Gesundheitsbezug (Titel/Kategorie/Beschreibung) und der Hinweis ist
 *       noch AUS, erscheint ein Hinweis-Banner mit 1-Klick-Aktivierung.
 *       Bisher musste der Admin von dem Feature wissen -> neue Abnehm-/
 *       Ernaehrungs-Kurse liefen ohne Aufklaerungs-Popup (HWG/UWG-Risiko).
 *       Bewusst Vorschlag statt Auto-Aktivierung: eine rechtliche
 *       Einstellung wird nicht still im Hintergrund gesetzt.
 *       "Spaeter" merkt sich die Ablehnung pro Kurs in der Session.
 *
 * v1.0: Schaltet den Aufklaerungs-Hinweis vor Kursstart pro Kurs an/aus und
 *       laesst optional einen eigenen Text hinterlegen.
 *
 * Endpoints:
 *   GET /admin/courses/{id}/disclaimer
 *   PUT /admin/courses/{id}/disclaimer   { required, text }
 *   GET /admin/courses/{id}/detail       (nur fuer die Keyword-Erkennung)
 *
 * Additiv: haengt sich als Button neben "💳 Abrechnung" in den Kurs-Editor
 * (#ce-billing als Anker), admin-course-editor.js bleibt unveraendert.
 *
 * Versionierung: aendert sich der Text, zaehlt das Backend disclaimer_version
 * hoch -> bereits bestaetigende Mitglieder muessen erneut bestaetigen.
 *
 * Mobile-optimiert.
 */
(function () {
    'use strict';
    if (window.__glCourseDisclaimerToggle) return;
    window.__glCourseDisclaimerToggle = true;

    var FLAG = 'data-gl-disc-added';
    var CARD_FLAG = 'data-gl-disc-card';
    var HINT_ID = 'gl-disc-hint';
    var state = {};     // courseId -> true = Banner zeigen, false = nein, 'busy' = laeuft

    /* Gesundheitsbezug: Titel + Kategorie + Beschreibung. Bewusst grosszuegig —
       ein Fehlalarm kostet einen Klick, ein verpasster Kurs kostet Abmahnung. */
    var HEALTH_RE = new RegExp(
        'abnehm|di(\u00e4|ae)t|ern(\u00e4|ae)hrung|gesund|fitness|training|workout|' +
        'keto|low.?carb|fasten|stoffwechsel|kalorien|zucker|darm|schlaf|' +
        'r(\u00fc|ue)cken|gelenk|hormon|wechseljahre|schilddr(\u00fc|ue)se|' +
        'detox|entgift|immun|psych|depress|angst|burnout|stress|sucht|rauchen|' +
        'alkohol|medikament|supplement|protein|muskel|jojo|k(\u00f6|oe)rperfett|' +
        'cholesterin|blutdruck|migr(\u00e4|ae)ne|schmerz|therapie|heilung|' +
        'nahrungserg(\u00e4|ae)nzung|vegan|body|figur|gewicht',
        'i'
    );

    function esc(s) {
        if (window.H && H.esc) return H.esc(s);
        var d = document.createElement('div');
        d.textContent = String(s == null ? '' : s);
        return d.innerHTML;
    }

    function toastOk(m) { if (window.Toast && Toast.success) Toast.success(m); }
    function toastErr(m) { if (window.Toast && Toast.error) Toast.error(m); }

    function dismissed(id) {
        try { return sessionStorage.getItem('glDiscHint' + id) === '1'; }
        catch (e) { return false; }
    }
    function dismiss(id) {
        try { sessionStorage.setItem('glDiscHint' + id, '1'); } catch (e) { /* egal */ }
    }

    // ── MODAL ──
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
                          '<br>\u26a0\uFE0F Text\u00e4nderung setzt eine neue Version \u2014 alle Mitglieder ' +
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
                        toastOk($('disc-on').checked ? 'Hinweis aktiviert' : 'Hinweis deaktiviert');
                        if ($('disc-on').checked) { state[courseId] = false; removeHint(); }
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

    // ── AUTO-VORSCHLAG (v1.1) ──
    function removeHint() {
        var el = document.getElementById(HINT_ID);
        if (el) el.remove();
    }

    function renderHint(courseId, host) {
        if (document.getElementById(HINT_ID)) return;
        var box = document.createElement('div');
        box.id = HINT_ID;
        /* width/flex-basis: falls der Anker doch mal in einer Flex-Row sitzt,
           bleibt das Banner volle Breite statt zusammengedrueckt (v1.2-Bug). */
        box.style.cssText = 'margin:12px 0;padding:14px;border-radius:12px;' +
            'background:rgba(245,158,11,.08);border:1px solid rgba(245,158,11,.35);' +
            'font-size:14px;line-height:1.5;width:100%;flex:1 0 100%;box-sizing:border-box';
        box.innerHTML =
            '<div style="font-weight:700;margin-bottom:6px">\u2695\uFE0F Gesundheits-Hinweis empfohlen</div>' +
            '<div class="text-muted" style="font-size:13px;margin-bottom:12px">' +
                'Dieser Kurs hat Gesundheitsbezug. Ein einmaliges Pop-up vor Kursstart stellt klar, ' +
                'dass du Erfahrungswissen weitergibst und keine \u00e4rztliche Beratung \u2014 und wird ' +
                'nachweisbar protokolliert.</div>' +
            '<div style="display:flex;gap:8px;flex-wrap:wrap">' +
                '<button class="btn btn-primary" id="gl-disc-hint-on" style="flex:1;min-width:150px">' +
                    'Hinweis aktivieren</button>' +
                '<button class="btn btn-ghost" id="gl-disc-hint-cfg" style="flex:1;min-width:120px">' +
                    'Text ansehen</button>' +
                '<button class="btn btn-ghost" id="gl-disc-hint-no" style="flex:1;min-width:100px">' +
                    'Sp\u00e4ter</button>' +
            '</div>';
        /* Anker: Modul-Liste = volle Content-Breite. Fallback = Button-Leiste. */
        var list = document.getElementById('mod-list');
        if (list && list.parentElement) list.parentElement.insertBefore(box, list);
        else if (host && host.parentElement) host.parentElement.insertBefore(box, host.nextSibling);
        else return;

        document.getElementById('gl-disc-hint-no').onclick = function () {
            state[courseId] = false;
            dismiss(courseId);
            removeHint();
        };
        document.getElementById('gl-disc-hint-cfg').onclick = function () {
            openModal(courseId);
        };
        document.getElementById('gl-disc-hint-on').onclick = async function () {
            var b = this;
            b.disabled = true;
            b.textContent = '\u23F3 \u2026';
            try {
                await API.put('/admin/courses/' + courseId + '/disclaimer', { required: 1, text: '' });
                toastOk('Hinweis aktiviert \u2014 Standardtext wird verwendet');
                state[courseId] = false;
                dismiss(courseId);
                removeHint();
            } catch (e) {
                toastErr('Aktivieren fehlgeschlagen');
                b.disabled = false;
                b.textContent = 'Hinweis aktivieren';
            }
        };
    }

    /* Fail-silent: der Vorschlag darf den Editor nie blockieren.
       Ergebnis wird gecacht — der Editor rendert sein innerHTML komplett neu,
       das Banner muss dann ohne weitere API-Calls zurueckkommen. */
    function maybeSuggest(courseId, host) {
        if (dismissed(courseId)) { state[courseId] = false; return; }
        if (state[courseId] === false || state[courseId] === 'busy') return;
        if (state[courseId] === true) { renderHint(courseId, host); return; }

        state[courseId] = 'busy';
        API.get('/admin/courses/' + courseId + '/disclaimer').then(function (d) {
            if (!d || parseInt(d.required, 10) === 1) return null;
            return API.get('/admin/courses/' + courseId + '/detail');
        }).then(function (r) {
            if (!r || !r.course) { state[courseId] = false; return; }
            var c = r.course;
            var hay = [c.title, c.category, c.description].join(' ');
            if (!HEALTH_RE.test(hay)) { state[courseId] = false; return; }
            state[courseId] = true;
            renderHint(courseId, host);
        }).catch(function () { state[courseId] = false; });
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

        maybeSuggest(id, host);
    }

    /* v1.3: ⚕️-Icon in der Kurs-Karte der Uebersicht (/admin/courses).
       Anker .c-edit[data-id], eingefuegt vor .c-del — gleiches Muster wie
       admin-course-cert-settings.js, kein Eingriff in admin-courses.js. */
    function scanCards(root) {
        var scope = root && root.querySelectorAll ? root : document;
        scope.querySelectorAll('.c-edit[data-id]').forEach(function (editBtn) {
            var actions = editBtn.parentElement;
            if (!actions || actions.hasAttribute(CARD_FLAG)) return;
            var id = parseInt(editBtn.dataset.id, 10);
            if (!id) return;

            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'btn btn-ghost gl-disc-card-btn';
            b.title = 'Hinweis vor Kursstart (Gesundheit)';
            b.style.cssText = 'padding:6px 8px;font-size:12px';
            b.textContent = '\u2695\uFE0F';
            b.onclick = function (e) {
                e.preventDefault();
                e.stopPropagation();
                openModal(id);
            };

            var delBtn = actions.querySelector('.c-del[data-id]');
            if (delBtn) actions.insertBefore(b, delBtn);
            else actions.appendChild(b);
            actions.setAttribute(CARD_FLAG, '1');
        });
    }

    function init() {
        scan();
        scanCards();
        /* Global statt pro addedNode: robuster, wenn die Karte selbst der
           hinzugefuegte Knoten ist. CARD_FLAG verhindert Doppelarbeit. */
        new MutationObserver(function () {
            scan();
            scanCards();
        }).observe(document.body, { childList: true, subtree: true });
        console.log('[admin-course-disclaimer-toggle v1.3] active');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
