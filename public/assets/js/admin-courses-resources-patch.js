/**
 * glulando — Admin Courses: Ressourcen-Patch v1.5 (Lite, Option A + B + Delete)
 *
 * Haengt einen Ressourcen-Block (KI-Checklisten/Guides) ans Ende der
 * Kurse-Admin-Seite (/admin/courses). Diese Library ist genau das, woraus
 * KI-Experten im Feed verlinken DUERFEN (AntiHallucinationGuard).
 *
 * v1.5 (2026-05-22): FIX Generieren-Modal blieb haengen. Die KI-Generierung
 *      laeuft 1 Call/Resource und kann das Cloudflare-100s-Limit ueberschreiten
 *      -> res.json() im API-Client failt -> Modal blieb offen + Fehler-Toast,
 *      obwohl das Backend die Resources fertig erstellte. Loesung: Modal SOFORT
 *      schliessen, Generierung im Hintergrund, neue Resources via Polling
 *      nachladen (Sicherheitsnetz ~90s). Backend laeuft dank ignore_user_abort
 *      auch bei Client-Timeout sauber durch.
 * v1.4 (2026-05-22): FIX Block erschien nicht — admin-courses.js rendert in 2
 *      Schritten (Skeleton -> Feature-Check -> render()) und ersetzt el.innerHTML
 *      bei jedem render()/Loeschen komplett. Anker daher robust am Seiten-
 *      Container (max-width:980px) statt #c-list; Block wird ans Ende gehaengt
 *      und nach jedem Re-Render erneut injiziert (Observer + Intervall).
 * v1.3: + Loeschen, FIX Upload-Auth (API.base + Bearer).
 *
 * Backend (fertig):
 *   GET    /api/v1/resources                 -> publicList()
 *   POST   /api/v1/admin/resources/generate  -> adminGenerate()
 *   POST   /api/v1/admin/resources/upload    -> upload() (PDF, max 20 MB)
 *   DELETE /api/v1/admin/resources/{id}       -> deleteResource()
 *   GET    /resources/{id}                     -> view() (HTML/PDF)
 *
 * HINWEIS: Kurse-Seite ist hinter dem video_courses-Add-On — der Block
 * erscheint nur wenn das Kurs-Modul aktiv ist (Seiten-Container vorhanden).
 * Mobile-optimiert.
 */
(function () {
    'use strict';
    if (window.__glCoursesResources) return;
    window.__glCoursesResources = true;

    const SEC_ID = 'res-section';

    function onCoursesPage() {
        const cur = (window.Router && Router.current) || location.pathname;
        return cur === '/admin/courses';
    }

    // Stabiler Anker: der Seiten-Container der Kurse-Seite (enthaelt h1 "Videokurse").
    function findContainer() {
        // 1) ueber die Kursliste (sicherster Treffer, wenn Feature aktiv)
        const cl = document.getElementById('c-list');
        if (cl && cl.parentNode) return cl.parentNode;
        // 2) Fallback: Container mit dem +Neuer-Kurs-Button
        const add = document.getElementById('c-add');
        if (add) {
            const box = add.closest('div[style*="max-width"]');
            if (box) return box;
        }
        return null;
    }

    function inject() {
        if (!onCoursesPage()) return;
        if (document.getElementById(SEC_ID)) return;     // schon da -> nichts tun
        const container = findContainer();
        if (!container) return;                          // Feature evtl. nicht aktiv / noch Skeleton

        const sec = document.createElement('div');
        sec.id = SEC_ID;
        sec.style.cssText = 'margin:24px 0';
        sec.innerHTML = `
            <div class="flex justify-between items-center mb-3" style="flex-wrap:wrap;gap:8px">
                <div>
                    <h2 style="margin:0;font-size:18px">📋 Ressourcen</h2>
                    <p class="text-sm text-muted" style="margin:4px 0 0">Checklisten &amp; Guides — KI-Experten verlinken sie automatisch im Feed</p>
                </div>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <button class="btn btn-ghost" id="res-up-open" style="padding:9px 14px">📤 Hochladen</button>
                    <button class="btn btn-primary" id="res-gen-open" style="padding:9px 14px">🤖 KI erstellen lassen</button>
                </div>
            </div>
            <div id="res-inline"><div class="skeleton" style="height:80px"></div></div>`;
        container.appendChild(sec);

        const gen = document.getElementById('res-gen-open');
        if (gen) gen.onclick = openGenModal;
        const up = document.getElementById('res-up-open');
        if (up) up.onclick = openUploadModal;
        loadInline();
    }

    async function loadInline() {
        const host = document.getElementById('res-inline');
        if (!host) return;
        let items = [];
        try { const r = await API.get('/resources'); items = (r && r.resources) || []; }
        catch (e) { /* leise */ }

        if (!items.length) {
            host.innerHTML = `<div class="card"><div class="card-body" style="text-align:center;padding:24px 16px">
                <div style="font-size:32px;margin-bottom:6px">📋</div>
                <p class="text-sm text-muted" style="margin:0">Noch keine Ressourcen. Lade eine PDF hoch oder lass die KI welche erstellen — danach verlinken deine Experten sie automatisch im Feed.</p>
            </div></div>`;
            return;
        }
        host.innerHTML = `<div style="display:grid;gap:8px">${items.map(renderCard).join('')}</div>`;
        host.querySelectorAll('.res-del').forEach(b => {
            b.onclick = () => deleteResource(parseInt(b.dataset.id, 10));
        });
    }

    function renderCard(r) {
        const icon = r.icon || '📋';
        const ai = r.ai_generated
            ? '<span style="font-size:9px;padding:2px 6px;background:#dbeafe;color:#1e40af;border-radius:4px;font-weight:600">🤖 KI</span>'
            : '';
        const desc = r.description ? String(r.description) : '';
        return `<div class="card"><div class="card-body" style="padding:12px 14px;display:flex;align-items:center;gap:12px;flex-wrap:wrap">
            <div style="font-size:22px;flex-shrink:0;width:38px;height:38px;display:flex;align-items:center;justify-content:center;background:var(--primary-soft,#eef2ff);border-radius:9px">${H.esc(icon)}</div>
            <div style="flex:1;min-width:140px">
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap"><strong style="font-size:14px">${H.esc(r.title)}</strong>${ai}</div>
                ${desc ? `<p class="text-xs text-muted" style="margin:2px 0 0;line-height:1.4">${H.esc(desc.slice(0, 120))}${desc.length > 120 ? '…' : ''}</p>` : ''}
            </div>
            <div style="display:flex;gap:6px;flex-shrink:0">
                <a href="/resources/${r.id}" target="_blank" rel="noopener" class="btn btn-ghost" style="padding:6px 12px">Ansehen ↗</a>
                <button class="btn btn-ghost res-del" data-id="${r.id}" style="padding:6px 10px" title="Löschen">🗑️</button>
            </div>
        </div></div>`;
    }

    async function deleteResource(id) {
        if (!id) return;
        if (!confirm('Diese Ressource wirklich löschen?')) return;
        try {
            await API.delete('/admin/resources/' + id);
            Toast.success('Gelöscht');
            loadInline();
        } catch (e) {
            Toast.error('Löschen fehlgeschlagen');
        }
    }

    function modalShell(innerHtml) {
        const m = document.createElement('div');
        m.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:flex-start;justify-content:center;padding:16px;overflow-y:auto';
        m.innerHTML = `<div style="background:var(--bg);border-radius:12px;max-width:480px;width:100%;margin:20px 0;padding:20px">${innerHtml}</div>`;
        document.body.appendChild(m);
        m.onclick = e => { if (e.target === m) m.remove(); };
        return m;
    }

    function openGenModal() {
        const defNiche = (typeof State !== 'undefined' && State.webapp && State.webapp.niche) || '';
        const m = modalShell(`
            <h3 style="margin:0 0 6px">🤖 KI-Ressourcen erstellen</h3>
            <p class="text-sm text-muted" style="margin:0 0 14px">Die KI erstellt fertige Checklisten/Guides als druckbare Seiten. Sie erscheinen sofort hier in der Liste.</p>
            <div class="form-group"><label class="form-label">Thema / Nische</label>
                <input class="form-input" id="resm-niche" value="${H.esc(defNiche)}" placeholder="z.B. Keto-Ernährung für Einsteiger" maxlength="120"></div>
            <div class="form-group"><label class="form-label">Anzahl</label>
                <select class="form-input" id="resm-count">
                    <option value="1">1 Ressource</option>
                    <option value="3" selected>3 Ressourcen</option>
                    <option value="5">5 Ressourcen</option>
                    <option value="10">10 Ressourcen</option>
                </select></div>
            <div style="display:flex;gap:8px;margin-top:16px;flex-wrap:wrap">
                <button class="btn btn-primary" id="resm-go" style="flex:1;min-width:140px">✨ Erstellen</button>
                <button class="btn btn-ghost" id="resm-cancel" style="flex:1;min-width:100px">Abbrechen</button>
            </div>`);
        document.getElementById('resm-cancel').onclick = () => m.remove();

        document.getElementById('resm-go').onclick = () => {
            const niche = document.getElementById('resm-niche').value.trim();
            const count = parseInt(document.getElementById('resm-count').value, 10) || 3;

            // v1.5: Generierung dauert lange (1 KI-Call je Resource) und kann das
            // Cloudflare-100s-Limit reissen. Modal SOFORT schliessen, im Hintergrund
            // laufen lassen, neue Resources per Polling nachladen. So haengt nichts.
            m.remove();
            Toast.info('🤖 KI erstellt ' + count + ' Ressource(n) im Hintergrund… (~' + (count * 15) + 's)');

            let done = false;
            API.post('/admin/resources/generate', { niche, count }).then(res => {
                done = true;
                if (res && typeof res.count !== 'undefined') Toast.success(res.count + ' Ressourcen erstellt');
                loadInline();
            }).catch(() => { /* Polling unten faengt das Ergebnis ab */ });

            // Sicherheitsnetz: alle 6s nachladen, bis fertig oder ~90s vorbei
            let polls = 0;
            const iv = setInterval(() => {
                loadInline();
                if (done || ++polls >= 15) clearInterval(iv);
            }, 6000);
        };
    }

    function openUploadModal() {
        const m = modalShell(`
            <h3 style="margin:0 0 6px">📤 PDF hochladen</h3>
            <p class="text-sm text-muted" style="margin:0 0 14px">Lade eine eigene Checkliste/PDF hoch (max. 20 MB). Sie erscheint sofort in der Liste und KI-Experten dürfen sie im Feed verlinken.</p>
            <div class="form-group"><label class="form-label">Titel</label>
                <input class="form-input" id="resu-title" placeholder="z.B. Keto-Einkaufsliste" maxlength="255"></div>
            <div class="form-group"><label class="form-label">Beschreibung <span class="text-xs text-muted">(optional)</span></label>
                <textarea class="form-textarea" id="resu-desc" rows="2" placeholder="Worum geht's? 1 Satz." maxlength="1000"></textarea></div>
            <div class="form-group"><label class="form-label">PDF-Datei *</label>
                <input class="form-input" type="file" id="resu-file" accept="application/pdf,.pdf"></div>
            <div style="display:flex;gap:8px;margin-top:16px;flex-wrap:wrap">
                <button class="btn btn-primary" id="resu-go" style="flex:1;min-width:140px">⬆️ Hochladen</button>
                <button class="btn btn-ghost" id="resu-cancel" style="flex:1;min-width:100px">Abbrechen</button>
            </div>`);
        document.getElementById('resu-cancel').onclick = () => m.remove();

        document.getElementById('resu-go').onclick = async () => {
            const fileInput = document.getElementById('resu-file');
            const f = fileInput.files && fileInput.files[0];
            if (!f) { Toast.error('Bitte PDF auswählen'); return; }
            if (!/\.pdf$/i.test(f.name)) { Toast.error('Nur PDF-Dateien erlaubt'); return; }
            if (f.size > 20 * 1024 * 1024) { Toast.error('Datei zu groß (max. 20 MB)'); return; }

            const fd = new FormData();
            fd.append('file', f);
            fd.append('title', document.getElementById('resu-title').value.trim());
            fd.append('description', document.getElementById('resu-desc').value.trim());

            const btn = document.getElementById('resu-go');
            btn.disabled = true;
            btn.innerHTML = '⏳ Lädt hoch…';
            let ok = false;
            try {
                // Projekt-Standard für Multipart-Uploads: API.base + Bearer-Token
                // (KEIN Content-Type setzen — Browser setzt multipart-boundary)
                const r = await fetch(API.base + '/admin/resources/upload', {
                    method: 'POST',
                    headers: { 'Authorization': 'Bearer ' + State.token },
                    body: fd
                });
                let d = {};
                try { d = await r.json(); } catch (_) { d = {}; }
                ok = r.ok && d && d.data && typeof d.data.id !== 'undefined';
            } catch (e) { /* Fehlerzweig unten */ }

            if (ok) {
                Toast.success('Hochgeladen');
                m.remove();
                loadInline();
            } else {
                btn.disabled = false;
                btn.innerHTML = '⬆️ Hochladen';
                Toast.error('Upload fehlgeschlagen');
            }
        };
    }

    function start() {
        inject();
        const obs = new MutationObserver(function () { inject(); });
        obs.observe(document.body, { childList: true, subtree: true });
        setInterval(inject, 1200);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
