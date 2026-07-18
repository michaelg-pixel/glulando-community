/**
 * glulando.de — Admin Community AI: Anzeigenamen v1.0
 * v1.0 (2026-07-18): Fuegt der Seite /admin/community-ai eine Karte "Namen im
 *      Chat" hinzu. Zwei frei waehlbare, webapp-weite Anzeigenamen:
 *        - Admin-Name  -> unter dem manuelle Admin-Posts erscheinen
 *        - KI-Coach     -> unter dem die KI (Coach) postet/kommentiert
 *      Beide werden ueber /admin/settings/ai geladen/gespeichert
 *      (agent_name + community_admin_name). Leer = Klarname/Standard wie bisher.
 *      Standalone-Patch, mobil-optimiert, keine Aenderung an admin-community-ai.js.
 */
(function () {
    'use strict';

    const CARD_ID = 'gl-cai-names-card';

    let injecting = false;

    // SPA-Injection nach Projekt-Muster: leichtes Intervall mit pathname-Guard
    // (kein MutationObserver auf document.body — CPU-sicher).
    function tick() {
        const path = location.pathname || '';
        if (!/\/admin\/community-ai\/?$/.test(path)) return;
        const saveBtn = document.getElementById('cai-save');
        if (!saveBtn) return;                         // Basisseite noch nicht gerendert
        if (document.getElementById(CARD_ID)) return; // schon injiziert
        if (injecting) return;
        injecting = true;
        injectCard(saveBtn).finally(() => { injecting = false; });
    }

    async function injectCard(saveBtn) {
        // Container = das max-width-Wrapper-DIV der Seite.
        const wrap = saveBtn.closest('div[style*="max-width"]') || saveBtn.parentElement;
        if (!wrap) return;

        const esc = (s) => (window.H && H.esc) ? H.esc(s) : String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

        // Aktuelle Werte laden (agent_name + community_admin_name).
        let adminName = '', coachName = '';
        try {
            const res = await API.get('/admin/settings/ai');
            const s = res?.ai_settings || {};
            adminName = s.community_admin_name || '';
            coachName = s.agent_name || '';
        } catch (e) { /* fail-safe: leere Felder */ }

        const card = document.createElement('div');
        card.className = 'card mb-4';
        card.id = CARD_ID;
        card.innerHTML = `
            <div class="card-header"><h3>Namen im Chat</h3></div>
            <div class="card-body">
                <p class="text-sm text-muted mb-3">Lege fest, unter welchem Namen im Community-Chat gepostet wird. Leer lassen = Standard (dein Klarname bzw. „KI-Coach").</p>
                <div class="form-group">
                    <label class="form-label">Dein Admin-Name</label>
                    <input class="form-input" id="gl-cai-admin-name" maxlength="100" value="${esc(adminName)}" placeholder="z.B. Team Glulando" style="width:100%">
                    <p class="text-xs text-muted" style="margin-top:4px">Wird unter deinen eigenen Beiträgen angezeigt.</p>
                </div>
                <div class="form-group" style="margin-bottom:0">
                    <label class="form-label">Name des KI-Coachs</label>
                    <input class="form-input" id="gl-cai-coach-name" maxlength="100" value="${esc(coachName)}" placeholder="z.B. KI-Coach" style="width:100%">
                    <p class="text-xs text-muted" style="margin-top:4px">Wird unter automatischen KI-Beiträgen und -Kommentaren angezeigt.</p>
                </div>
                <button class="btn btn-primary" id="gl-cai-names-save" style="width:100%;padding:12px;font-size:15px;margin-top:14px">Namen speichern</button>
            </div>`;

        // Ganz oben einfügen (erste Karte nach der Titelzeile).
        const firstCard = wrap.querySelector('.card');
        if (firstCard) wrap.insertBefore(card, firstCard);
        else wrap.appendChild(card);

        document.getElementById('gl-cai-names-save').addEventListener('click', onSave);
    }

    async function onSave() {
        const btn = document.getElementById('gl-cai-names-save');
        const admin = (document.getElementById('gl-cai-admin-name')?.value || '').trim();
        const coach = (document.getElementById('gl-cai-coach-name')?.value || '').trim();
        btn.disabled = true;
        const orig = btn.textContent;
        btn.innerHTML = '<span class="spinner-sm"></span> Speichern...';
        try {
            // PATCH /admin/settings/ai — agent_name (KI-Coach) + community_admin_name.
            const method = (API.patch ? 'patch' : 'post');
            await API[method]('/admin/settings/ai', {
                agent_name: coach,
                community_admin_name: admin
            });
            if (typeof Toast !== 'undefined' && Toast.success) Toast.success('Namen gespeichert!');
        } catch (e) {
            if (typeof Toast !== 'undefined' && Toast.error) Toast.error('Speichern fehlgeschlagen.');
        } finally {
            btn.disabled = false;
            btn.textContent = orig;
        }
    }

    setInterval(tick, 700);
})();
