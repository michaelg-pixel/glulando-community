/**
 * glulando — Admin Courses: Ressourcen-Patch v1.0 (Lite, Option A)
 *
 * Haengt einen Ressourcen-Block (KI-Checklisten/Guides) unter die Kursliste der
 * Kurse-Admin-Seite (/admin/courses). Diese Library ist genau das, woraus
 * KI-Experten im Feed verlinken DUERFEN (AntiHallucinationGuard) — ohne
 * Eintraege bleibt sie leer und Experten posten reinen Wissens-Content.
 *
 * Backend (bereits fertig):
 *   GET  /api/v1/resources                 -> publicList()
 *   POST /api/v1/admin/resources/generate  -> adminGenerate() (ResourceLibraryService)
 *   GET  /resources/{id}                    -> view() (HTML/PDF)
 *
 * Verdrahtung: defensiver Inject (Observer + Intervall), ueberlebt Re-Renders.
 * HINWEIS: Kurse-Seite ist hinter dem video_courses-Add-On — der Block
 * erscheint daher nur wenn das Kurs-Modul aktiv ist (Kursliste #c-list da).
 * Bei Bedarf entkoppeln (eigene Seite / KI-Settings).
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

    function inject() {
        if (!onCoursesPage()) return;
        const list = document.getElementById('c-list');     // nur wenn Kurs-Modul aktiv
        if (!list || !list.parentNode) return;
        if (document.getElementById(SEC_ID)) return;

        const sec = document.createElement('div');
        sec.id = SEC_ID;
        sec.style.cssText = 'margin:24px 0';
        sec.innerHTML = `
            <div class="flex justify-between items-center mb-3" style="flex-wrap:wrap;gap:8px">
                <div>
                    <h2 style="margin:0;font-size:18px">📋 Ressourcen</h2>
                    <p class="text-sm text-muted" style="margin:4px 0 0">Checklisten &amp; Guides — KI-Experten verlinken sie automatisch im Feed</p>
                </div>
                <button class="btn btn-primary" id="res-gen-open" style="padding:9px 14px">🤖 KI erstellen lassen</button>
            </div>
            <div id="res-inline"><div class="skeleton" style="height:80px"></div></div>`;
        list.parentNode.insertBefore(sec, list.nextSibling);

        const btn = document.getElementById('res-gen-open');
        if (btn) btn.onclick = openGenModal;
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
                <p class="text-sm text-muted" style="margin:0">Noch keine Ressourcen. Lass die KI welche erstellen — danach verlinken deine Experten sie automatisch im Feed.</p>
            </div></div>`;
            return;
        }
        host.innerHTML = `<div style="display:grid;gap:8px">${items.map(renderCard).join('')}</div>`;
    }

    function renderCard(r) {
        const icon = r.icon || '📋';
        const ai = r.ai_generated
            ? '<span style="font-size:9px;padding:2px 6px;background:#dbeafe;color:#1e40af;border-radius:4px;font-weight:600">🤖 KI</span>'
            : '';
        const desc = r.description ? String(r.description) : '';
        return `<div class="card"><div class="card-body" style="padding:12px 14px;display:flex;align-items:center;gap:12px;flex-wrap:wrap">
            <div style="font-size:22px;flex-shrink:0;width:38px;height:38px;display:flex;align-items:center;justify-content:center;background:var(--primary-soft,#eef2ff);border-radius:9px">${H.esc(icon)}</div>
            <div style="flex:1;min-width:160px">
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap"><strong style="font-size:14px">${H.esc(r.title)}</strong>${ai}</div>
                ${desc ? `<p class="text-xs text-muted" style="margin:2px 0 0;line-height:1.4">${H.esc(desc.slice(0, 120))}${desc.length > 120 ? '…' : ''}</p>` : ''}
            </div>
            <a href="/resources/${r.id}" target="_blank" rel="noopener" class="btn btn-ghost" style="padding:6px 12px;flex-shrink:0">Ansehen ↗</a>
        </div></div>`;
    }

    function openGenModal() {
        const defNiche = (typeof State !== 'undefined' && State.webapp && State.webapp.niche) || '';
        const m = document.createElement('div');
        m.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:flex-start;justify-content:center;padding:16px;overflow-y:auto';
        m.innerHTML = `<div style="background:var(--bg);border-radius:12px;max-width:480px;width:100%;margin:20px 0;padding:20px">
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
            </div></div>`;
        document.body.appendChild(m);
        m.onclick = e => { if (e.target === m) m.remove(); };
        document.getElementById('resm-cancel').onclick = () => m.remove();

        document.getElementById('resm-go').onclick = async () => {
            const niche = document.getElementById('resm-niche').value.trim();
            const count = parseInt(document.getElementById('resm-count').value, 10) || 3;
            const btn = document.getElementById('resm-go');
            btn.disabled = true;
            btn.innerHTML = '⏳ KI arbeitet… (~20s)';
            let res = null;
            try { res = await API.post('/admin/resources/generate', { niche, count }); }
            catch (e) { /* fällt unten in Fehlerzweig */ }
            if (res && typeof res.count !== 'undefined') {
                Toast.success(res.count + ' Ressourcen erstellt');
                m.remove();
                loadInline();
            } else {
                btn.disabled = false;
                btn.innerHTML = '✨ Erstellen';
                Toast.error('Erstellung fehlgeschlagen');
            }
        };
    }

    function start() {
        inject();
        const obs = new MutationObserver(function () { inject(); });
        obs.observe(document.body, { childList: true, subtree: true });
        setInterval(inject, 1500);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
