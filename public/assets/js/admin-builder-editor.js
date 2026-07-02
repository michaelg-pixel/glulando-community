/**
 * glulando — Admin Builder Editor v1.2 (02.07.2026)
 *
 * Block-Editor (KI Page/Funnel Builder).
 * Route: /admin/builder-editor?id=X
 * Mobil-first: Block-Karten + Bottom-Sheet, Pfeile statt Drag&Drop.
 * v1.2: ✨ Block-KI — Anweisung eingeben, KI aendert nur diesen Block
 *       (POST /admin/builder/ai/edit-block).
 * v1.1: Navigation via location.href.
 */

Router.add('/admin/builder-editor', async function PageAdminBuilderEditor(_, el) {
    Layout.setTitle('Seite bearbeiten');

    const go = (url) => { location.href = url; };
    const id = parseInt(new URLSearchParams(location.search).get('id') || '0');
    if (!id) { go('/admin/builder'); return; }

    // Block-Definitionen: Label, Icon, Felder (t=text, a=textarea, l=Zeilen-Liste)
    const DEFS = {
        hero:        { l: 'Hero', i: '🏆', f: [['headline','Headline','t'],['subheadline','Unterzeile','t'],['cta_text','Button-Text','t'],['cta_url','Button-Link','t']] },
        text:        { l: 'Text', i: '📝', f: [['content','Inhalt','a']] },
        bullets:     { l: 'Vorteile', i: '✅', f: [['items','Punkte (einer pro Zeile)','l']] },
        image:       { l: 'Bild', i: '🖼️', f: [['src','Bild-URL','t'],['alt','Beschreibung','t']] },
        video:       { l: 'Video', i: '🎬', f: [['src','Video-URL (YouTube-Embed oder MP4)','t']] },
        cta:         { l: 'Call-to-Action', i: '👆', f: [['headline','Überschrift','t'],['text','Button-Text','t'],['url','Link','t'],['note','Hinweis (klein)','t']] },
        countdown:   { l: 'Countdown', i: '⏰', f: [['label','Label','t'],['until','Endet am (JJJJ-MM-TT HH:MM)','t']] },
        testimonial: { l: 'Testimonial', i: '💬', f: [['quote','Zitat','a'],['author','Name','t']] },
        pricing:     { l: 'Preis', i: '💶', f: [['old_price','Alter Preis','t'],['price','Preis','t'],['note','Hinweis','t'],['cta_text','Button-Text','t'],['cta_url','Button-Link','t']] },
        faq:         { l: 'FAQ', i: '❓', f: [['items','Fragen (Frage | Antwort, eine pro Zeile)','l']] },
        optin:       { l: 'E-Mail-Formular', i: '📧', f: [['headline','Überschrift','t'],['button','Button-Text','t']] },
        divider:     { l: 'Trennlinie', i: '➖', f: [] },
    };

    let page = null, blocks = [], dirty = false;

    const load = async () => {
        const res = await API.get(`/admin/builder/pages/${id}`);
        if (!res?.page) { Toast.error('Seite nicht gefunden'); go('/admin/builder'); return false; }
        page = res.page;
        blocks = Array.isArray(page.blocks) ? page.blocks : [];
        return true;
    };

    const preview = (b) => {
        const p = b.props || {};
        const t = p.headline || p.content || p.quote || p.price || p.label || p.src ||
            (Array.isArray(p.items) ? p.items.slice(0, 2).map(x => typeof x === 'string' ? x : (x.q || '')).join(' · ') : '');
        return H.esc(String(t || '').slice(0, 80));
    };

    const render = () => {
        el.innerHTML = `
        <div class="gl-bld-editor" style="max-width:680px;margin:0 auto;padding:0 16px 100px;">
            <div class="flex justify-between items-center mb-3" style="flex-wrap:wrap;gap:8px;">
                <div style="min-width:0">
                    <h1 class="page-title" style="margin:0;font-size:20px">✏️ ${H.esc(page.title)}</h1>
                    <div class="text-xs text-muted" style="word-break:break-all">${H.esc(page.url)} · ${page.status === 'published' ? '🟢 Live' : '⚪ Entwurf'}</div>
                </div>
                <button class="btn btn-ghost" id="be-back" style="padding:8px 12px">← Zurück</button>
            </div>

            <div id="be-blocks">${blocks.map((b, i) => blockCard(b, i)).join('') ||
                '<div class="card"><div class="card-body" style="text-align:center;padding:30px">Noch keine Blöcke — füge unten den ersten hinzu.</div></div>'}</div>

            <button class="btn btn-ghost" id="be-add" style="width:100%;margin-top:12px;padding:14px;border:2px dashed var(--border,#cbd5e1)">＋ Block hinzufügen</button>

            <div style="position:fixed;bottom:0;left:0;right:0;background:var(--bg);border-top:1px solid var(--border,#e2e8f0);padding:10px 16px;display:flex;gap:8px;z-index:100;">
                <button class="btn btn-primary" id="be-save" style="flex:1">💾 Speichern${dirty ? ' •' : ''}</button>
                ${page.status === 'published'
                    ? `<a class="btn btn-ghost" href="${H.esc(page.url)}" target="_blank" style="flex:0 0 auto">👁 Ansehen</a>`
                    : `<button class="btn btn-ghost" id="be-publish" style="flex:0 0 auto">🚀 Live</button>`}
            </div>
        </div>`;
        bind();
    };

    const blockCard = (b, i) => {
        const d = DEFS[b.type] || { l: b.type, i: '▫️' };
        return `
        <div class="card mb-2"><div class="card-body" style="padding:12px 14px;display:flex;align-items:center;gap:10px">
            <div style="flex:1;min-width:0;cursor:pointer" class="be-edit" data-i="${i}">
                <div style="font-weight:700;font-size:14px">${d.i} ${d.l}</div>
                <div class="text-xs text-muted" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${preview(b) || '&nbsp;'}</div>
            </div>
            <div style="display:flex;gap:4px;flex-shrink:0">
                <button class="btn btn-ghost be-ai" data-i="${i}" style="padding:6px 9px" title="Mit KI ändern">✨</button>
                <button class="btn btn-ghost be-up" data-i="${i}" style="padding:6px 9px" ${i === 0 ? 'disabled' : ''}>↑</button>
                <button class="btn btn-ghost be-down" data-i="${i}" style="padding:6px 9px" ${i === blocks.length - 1 ? 'disabled' : ''}>↓</button>
                <button class="btn btn-ghost be-del" data-i="${i}" style="padding:6px 9px">🗑️</button>
            </div>
        </div></div>`;
    };

    const bind = () => {
        document.getElementById('be-back').onclick = () => {
            if (dirty && !confirm('Ungespeicherte Änderungen verwerfen?')) return;
            go('/admin/builder');
        };
        document.getElementById('be-add').onclick = pickBlock;
        document.getElementById('be-save').onclick = () => save(true);
        const pub = document.getElementById('be-publish');
        if (pub) pub.onclick = async () => {
            await save(false);
            const r = await API.patch(`/admin/builder/pages/${id}`, { status: 'published' });
            if (r) { Toast.success('Seite ist live! 🚀'); page.status = 'published'; render(); }
        };
        el.querySelectorAll('.be-edit').forEach(x => x.onclick = e => editBlock(+e.currentTarget.dataset.i));
        el.querySelectorAll('.be-ai').forEach(x => x.onclick = e => aiEditBlock(+e.currentTarget.dataset.i));
        el.querySelectorAll('.be-up').forEach(x => x.onclick = e => move(+e.currentTarget.dataset.i, -1));
        el.querySelectorAll('.be-down').forEach(x => x.onclick = e => move(+e.currentTarget.dataset.i, 1));
        el.querySelectorAll('.be-del').forEach(x => x.onclick = e => {
            const i = +e.currentTarget.dataset.i;
            if (!confirm('Block löschen?')) return;
            blocks.splice(i, 1); dirty = true; render();
        });
    };

    const move = (i, dir) => {
        const j = i + dir;
        if (j < 0 || j >= blocks.length) return;
        [blocks[i], blocks[j]] = [blocks[j], blocks[i]];
        dirty = true; render();
    };

    const save = async (toast = true) => {
        const r = await API.patch(`/admin/builder/pages/${id}`, { blocks });
        if (r) { dirty = false; if (toast) Toast.success('Gespeichert'); render(); }
        return r;
    };

    // --- ✨ Block per KI aendern (v1.2) ---
    function aiEditBlock(i) {
        const b = blocks[i], d = DEFS[b.type] || { l: b.type, i: '▫️' };
        sheet(`<h3 style="margin:0 0 6px">✨ ${d.i} ${d.l} mit KI ändern</h3>
            <p class="text-sm text-muted" style="margin:0 0 10px">Sag der KI was sie ändern soll.</p>
            <textarea class="form-textarea" id="be-ai-instr" rows="3" maxlength="500"
                placeholder="z.B. Headline emotionaler und kürzer, Fokus auf Zeitersparnis"></textarea>
            <button class="btn btn-primary" id="be-ai-go" style="width:100%;margin-top:10px">✨ Ändern</button>`,
        (s, close) => {
            s.querySelector('#be-ai-go').onclick = async () => {
                const instr = s.querySelector('#be-ai-instr').value.trim();
                if (!instr) { Toast.error('Bitte Anweisung eingeben'); return; }
                const btn = s.querySelector('#be-ai-go');
                btn.disabled = true; btn.textContent = '🧠 KI arbeitet…';
                const r = await API.post('/admin/builder/ai/edit-block', { block: b, instruction: instr });
                if (r?.block) {
                    blocks[i] = r.block;
                    dirty = true; close(); render();
                    Toast.success('Block geändert ✨');
                } else {
                    btn.disabled = false; btn.textContent = '✨ Ändern';
                }
            };
        });
    }

    // --- Bottom-Sheet: Block-Typ wählen ---
    function pickBlock() {
        sheet(`<h3 style="margin:0 0 12px">Block hinzufügen</h3>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:8px">
            ${Object.entries(DEFS).map(([k, d]) =>
                `<button class="btn btn-ghost be-pick" data-t="${k}" style="padding:14px 8px;text-align:center"><div style="font-size:22px">${d.i}</div><div style="font-size:13px">${d.l}</div></button>`
            ).join('')}</div>`,
        (s, close) => {
            s.querySelectorAll('.be-pick').forEach(b => b.onclick = e => {
                const t = e.currentTarget.dataset.t;
                blocks.push({ type: t, props: {} });
                dirty = true; close(); render();
                if ((DEFS[t].f || []).length) editBlock(blocks.length - 1);
            });
        });
    }

    // --- Bottom-Sheet: Block bearbeiten ---
    function editBlock(i) {
        const b = blocks[i], d = DEFS[b.type];
        if (!d || !d.f.length) return;
        const p = b.props || {};
        const val = (k, ty) => {
            if (ty !== 'l') return H.esc(String(p[k] ?? ''));
            const items = Array.isArray(p[k]) ? p[k] : [];
            return H.esc(items.map(x => typeof x === 'string' ? x : `${x.q || ''} | ${x.a || ''}`).join('\n'));
        };
        sheet(`<h3 style="margin:0 0 12px">${d.i} ${d.l} bearbeiten</h3>
            ${d.f.map(([k, label, ty]) => `
                <div class="form-group"><label class="form-label">${label}</label>
                ${ty === 't'
                    ? `<input class="form-input be-f" data-k="${k}" value="${val(k, ty)}" maxlength="500">`
                    : `<textarea class="form-textarea be-f" data-k="${k}" data-ty="${ty}" rows="${ty === 'l' ? 5 : 4}" maxlength="4000">${val(k, ty)}</textarea>`}
                </div>`).join('')}
            <button class="btn btn-primary" id="be-sheet-ok" style="width:100%;margin-top:8px">Übernehmen</button>`,
        (s, close) => {
            s.querySelector('#be-sheet-ok').onclick = () => {
                const np = {};
                s.querySelectorAll('.be-f').forEach(f => {
                    const k = f.dataset.k, v = f.value.trim();
                    if (f.dataset.ty === 'l') {
                        const lines = v.split('\n').map(x => x.trim()).filter(Boolean);
                        np[k] = b.type === 'faq'
                            ? lines.map(x => { const [q, ...a] = x.split('|'); return { q: (q || '').trim(), a: a.join('|').trim() }; })
                            : lines;
                    } else np[k] = v;
                });
                blocks[i] = { type: b.type, props: np };
                dirty = true; close(); render();
            };
        });
    }

    // --- Generisches Bottom-Sheet (mobil-first) ---
    function sheet(html, onMount) {
        const m = document.createElement('div');
        m.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:flex-end;justify-content:center;';
        m.innerHTML = `<div style="background:var(--bg);border-radius:16px 16px 0 0;max-width:560px;width:100%;max-height:85vh;overflow-y:auto;padding:20px 20px 28px"></div>`;
        const inner = m.firstElementChild;
        inner.innerHTML = html;
        const close = () => m.remove();
        m.onclick = e => { if (e.target === m) close(); };
        document.body.appendChild(m);
        onMount(inner, close);
    }

    if (await load()) render();
}, { auth: true, admin: true });
