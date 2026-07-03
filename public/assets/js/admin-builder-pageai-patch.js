/**
 * glulando — Builder Page-KI Patch v1.0 (03.07.2026)
 *
 * Additiv: Fügt im Builder-Editor (/admin/builder-editor) einen ✨-Button
 * in die untere Leiste ein — eine Anweisung ändert die GANZE Seite
 * (z.B. "Alle Texte kürzer und Hintergrund dunkel").
 * Backend: POST /admin/builder/ai/edit-page. Speichert vorher automatisch.
 */
(function () {
    'use strict';
    const BTN_ID = 'gl-bpai-btn';

    function pageId() {
        return parseInt(new URLSearchParams(location.search).get('id') || '0');
    }

    function inject() {
        if (!location.pathname.startsWith('/admin/builder-editor')) return;
        if (document.getElementById(BTN_ID)) return;
        const saveBtn = document.querySelector('.gl-bld-editor [data-act="save"]');
        if (!saveBtn || !saveBtn.parentElement) return;

        const b = document.createElement('button');
        b.id = BTN_ID;
        b.className = 'btn btn-ghost';
        b.style.cssText = 'flex:0 0 auto;padding:10px 12px';
        b.title = 'Ganze Seite mit KI ändern';
        b.textContent = '✨';
        b.onclick = (e) => { e.preventDefault(); openSheet(saveBtn); };
        saveBtn.parentElement.insertBefore(b, saveBtn.nextSibling);
    }

    function openSheet(saveBtn) {
        const m = document.createElement('div');
        m.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:flex-end;justify-content:center;';
        m.innerHTML = '<div style="background:var(--bg);border-radius:16px 16px 0 0;max-width:560px;width:100%;max-height:85vh;overflow-y:auto;padding:20px 20px 28px">'
            + '<h3 style="margin:0 0 6px">✨ Ganze Seite mit KI ändern</h3>'
            + '<p class="text-sm text-muted" style="margin:0 0 10px">Eine Anweisung für alle Blöcke — z.B. Texte, Hintergrund oder Stil. Wird vorher automatisch gespeichert.</p>'
            + '<textarea class="form-textarea" id="gl-bpai-instr" rows="3" maxlength="800" placeholder="z.B. Alle Texte emotionaler und Hintergrund dunkel"></textarea>'
            + '<button class="btn btn-primary" id="gl-bpai-go" style="width:100%;margin-top:10px">✨ Seite ändern</button></div>';
        const close = () => m.remove();
        m.onclick = (e) => { if (e.target === m) close(); };
        document.body.appendChild(m);

        m.querySelector('#gl-bpai-go').onclick = async () => {
            const instr = m.querySelector('#gl-bpai-instr').value.trim();
            if (!instr) { Toast.error('Bitte Anweisung eingeben'); return; }
            const id = pageId();
            if (!id) { close(); return; }
            const btn = m.querySelector('#gl-bpai-go');
            btn.disabled = true; btn.textContent = '🧠 KI arbeitet…';
            try {
                // 1) Lokale Änderungen sichern (Save-Button des Editors)
                saveBtn.click();
                await new Promise(r => setTimeout(r, 800));
                // 2) Aktuelle Blöcke laden
                const pg = await API.get('/admin/builder/pages/' + id);
                const blocks = pg && pg.page && Array.isArray(pg.page.blocks) ? pg.page.blocks : null;
                if (!blocks || !blocks.length) { Toast.error('Keine Blöcke gefunden'); btn.disabled = false; btn.textContent = '✨ Seite ändern'; return; }
                // 3) KI-Edit
                const r = await API.post('/admin/builder/ai/edit-page', { blocks: blocks, instruction: instr });
                if (!r || !Array.isArray(r.blocks)) { btn.disabled = false; btn.textContent = '✨ Seite ändern'; return; }
                // 4) Speichern + Editor neu laden
                const s = await API.patch('/admin/builder/pages/' + id, { blocks: r.blocks });
                if (s) { Toast.success('Seite geändert ✨'); close(); location.reload(); }
                else { btn.disabled = false; btn.textContent = '✨ Seite ändern'; }
            } catch (err) {
                Toast.error('Fehler — bitte erneut versuchen');
                btn.disabled = false; btn.textContent = '✨ Seite ändern';
            }
        };
    }

    setInterval(inject, 800);
})();
