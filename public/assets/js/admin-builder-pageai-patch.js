/**
 * glulando — Builder Page-KI Patch v1.2 (03.07.2026)
 *
 * Additiv: ✨-Button in der unteren Leiste des Builder-Editors —
 * eine Anweisung ändert die GANZE Seite (Text + Hintergrund).
 * Backend: POST /admin/builder/ai/edit-page. Speichert vorher automatisch.
 * v1.2: Mobile-Fix — Bottom-Bar kompakt (≤560px), alles passt in eine Zeile.
 * v1.1: Save-Button wird zum Klickzeitpunkt frisch abgefragt.
 */
(function () {
    'use strict';
    const BTN_ID = 'gl-bpai-btn';

    if (!document.getElementById('gl-bpai-css')) {
        const s = document.createElement('style');
        s.id = 'gl-bpai-css';
        s.textContent = '@media(max-width:560px){'
            + '.gl-bld-editor [data-act="save"],.gl-bld-editor [data-act="preview"],'
            + '.gl-bld-editor [data-act="view"],.gl-bld-editor [data-act="publish"],'
            + '#' + BTN_ID + '{padding:9px 8px!important;font-size:13px!important;white-space:nowrap}'
            + '.gl-bld-editor [data-act="save"]{min-width:0}'
            + '}';
        document.head.appendChild(s);
    }

    function pageId() {
        return parseInt(new URLSearchParams(location.search).get('id') || '0');
    }

    function findSave() {
        return document.querySelector('.gl-bld-editor [data-act="save"]');
    }

    function inject() {
        if (!location.pathname.startsWith('/admin/builder-editor')) return;
        if (document.getElementById(BTN_ID)) return;
        const saveBtn = findSave();
        if (!saveBtn || !saveBtn.parentElement) return;

        const b = document.createElement('button');
        b.id = BTN_ID;
        b.className = 'btn btn-ghost';
        b.style.cssText = 'flex:0 0 auto;padding:10px 12px';
        b.title = 'Ganze Seite mit KI ändern';
        b.textContent = '✨';
        b.onclick = (e) => { e.preventDefault(); openSheet(); };
        saveBtn.parentElement.insertBefore(b, saveBtn.nextSibling);
    }

    function openSheet() {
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

        const reset = (btn) => { btn.disabled = false; btn.textContent = '✨ Seite ändern'; };

        m.querySelector('#gl-bpai-go').onclick = async () => {
            const instr = m.querySelector('#gl-bpai-instr').value.trim();
            if (!instr) { Toast.error('Bitte Anweisung eingeben'); return; }
            const id = pageId();
            if (!id) { close(); return; }
            const btn = m.querySelector('#gl-bpai-go');
            btn.disabled = true; btn.textContent = '🧠 KI arbeitet…';
            try {
                const sv = findSave();
                if (sv) { sv.click(); await new Promise(r => setTimeout(r, 1000)); }
                const pg = await API.get('/admin/builder/pages/' + id);
                const blocks = (pg && pg.page && Array.isArray(pg.page.blocks)) ? pg.page.blocks : null;
                if (!blocks || !blocks.length) { Toast.error('Keine Blöcke gefunden'); reset(btn); return; }
                const r = await API.post('/admin/builder/ai/edit-page', { blocks: blocks, instruction: instr });
                if (!r || !Array.isArray(r.blocks)) { reset(btn); return; }
                const s = await API.patch('/admin/builder/pages/' + id, { blocks: r.blocks });
                if (s) { Toast.success('Seite geändert ✨'); close(); location.reload(); }
                else reset(btn);
            } catch (err) {
                Toast.error('Fehler — bitte erneut versuchen');
                reset(btn);
            }
        };
    }

    setInterval(inject, 800);
})();
