/**
 * glulando — Admin Builder Editor v1.5.2 (03.07.2026)
 *
 * Block-Editor (KI Page/Funnel Builder). Route: /admin/builder-editor?id=X
 * v1.5.2: optin-Block: Feld "raw_html" (Autoresponder RAW-Code). Wenn gefuellt,
 *         ersetzt das externe Formular das Standard-Optin (Quentn/KlickTipp/etc).
 * v1.5.1: FIX — genBusy-Flag: Bilder-Button bleibt ueber Re-Renders hinweg
 *         gesperrt (verhindert Doppel-Generierung/-Kosten waehrend API-Call).
 * v1.5: 🎨 design-Block (Hintergrund light/gradient/dark/warm/cool, KI-BG-Bild,
 *       Animationen) + Bild-Prompts (image.prompt, hero.image_prompt) +
 *       🖼-Button: generiert alle offenen KI-Bilder via
 *       POST /admin/builder/ai/generate-images/{id} (max 4 pro Aufruf).
 * v1.4.1: FIX — iframe-sandbox entfernt (blockierte Countdown-JS in Vorschau).
 * v1.4: 👁 Live-Vorschau via POST /admin/builder/preview (srcdoc, 📱/🖥).
 * v1.3: FIX "Ansehen" via window.open; Event-Delegation. ✨ speichert auto.
 * v1.2: ✨ Block-KI. v1.1: location.href-Navigation.
 */

Router.add('/admin/builder-editor', async function PageAdminBuilderEditor(_, el) {
    Layout.setTitle('Seite bearbeiten');

    const go = (url) => { location.href = url; };
    const id = parseInt(new URLSearchParams(location.search).get('id') || '0');
    if (!id) { go('/admin/builder'); return; }

    const DEFS = {
        design:      { l: 'Design', i: '🎨', f: [['bg','Hintergrund (light / gradient / dark / warm / cool)','t'],['bg_prompt','KI-Hintergrundbild (Beschreibung, optional)','t'],['bg_image','Hintergrund-Bild-URL (wird von KI gefüllt)','t'],['animate','Animationen (ja/nein)','t']] },
        hero:        { l: 'Hero', i: '🏆', f: [['headline','Headline','t'],['subheadline','Unterzeile','t'],['cta_text','Button-Text','t'],['cta_url','Button-Link','t'],['image_prompt','KI-Hintergrundbild (Beschreibung, optional)','t'],['image','Hintergrund-Bild-URL (wird von KI gefüllt)','t']] },
        text:        { l: 'Text', i: '📝', f: [['content','Inhalt','a']] },
        bullets:     { l: 'Vorteile', i: '✅', f: [['items','Punkte (einer pro Zeile)','l']] },
        image:       { l: 'Bild', i: '🖼️', f: [['prompt','KI-Bildbeschreibung (Bild wird generiert)','t'],['src','Bild-URL (wird von KI gefüllt)','t'],['alt','Beschreibung','t']] },
        video:       { l: 'Video', i: '🎬', f: [['src','Video-URL (YouTube-Embed oder MP4)','t']] },
        cta:         { l: 'Call-to-Action', i: '👆', f: [['headline','Überschrift','t'],['text','Button-Text','t'],['url','Link','t'],['note','Hinweis (klein)','t']] },
        countdown:   { l: 'Countdown', i: '⏰', f: [['label','Label','t'],['until','Endet am (JJJJ-MM-TT HH:MM)','t']] },
        testimonial: { l: 'Testimonial', i: '💬', f: [['quote','Zitat','a'],['author','Name','t']] },
        pricing:     { l: 'Preis', i: '💶', f: [['old_price','Alter Preis','t'],['price','Preis','t'],['note','Hinweis','t'],['cta_text','Button-Text','t'],['cta_url','Button-Link','t']] },
        faq:         { l: 'FAQ', i: '❓', f: [['items','Fragen (Frage | Antwort, eine pro Zeile)','l']] },
        optin:       { l: 'E-Mail-Formular', i: '📧', f: [['headline','Überschrift','t'],['button','Button-Text (Standard-Formular)','t'],['raw_html','Autoresponder RAW-Code (optional)\nHTML-Formular deines Anbieters (Quentn, KlickTipp, ActiveCampaign …). Wenn gefüllt, ersetzt es das Standard-Formular.','a']] },
        divider:     { l: 'Trennlinie', i: '➖', f: [] },
    };

    let page = null, blocks = [], dirty = false, genBusy = false;

    const load = async () => {
        const res = await API.get(`/admin/builder/pages/${id}`);
        if (!res?.page) { Toast.error('Seite nicht gefunden'); go('/admin/builder'); return false; }
        page = res.page;
        blocks = Array.isArray(page.blocks) ? page.blocks : [];
        return true;
    };

    // Offene KI-Bild-Prompts zaehlen (analog Backend collectJobs)
    const pendingImages = () => blocks.filter(b => {
        const p = b.props || {};
        if (b.type === 'image')  return (p.prompt || '').trim() && !(p.src || '').trim();
        if (b.type === 'hero')   return (p.image_prompt || '').trim() && !(p.image || '').trim();
        if (b.type === 'design') return (p.bg_prompt || '').trim() && !(p.bg_image || '').trim();
        return false;
    }).length;

    const preview = (b) => {
        const p = b.props || {};
        const t = p.headline || p.content || p.quote || p.price || p.label || p.bg || p.prompt || p.src ||
            (Array.isArray(p.items) ? p.items.slice(0, 2).map(x => typeof x === 'string' ? x : (x.q || '')).join(' · ') : '');
        return H.esc(String(t || '').slice(0, 80));
    };

    const render = () => {
        const pend = pendingImages();
        el.innerHTML = `
        <div class="gl-bld-editor" style="max-width:680px;margin:0 auto;padding:0 16px 100px;">
            <div class="flex justify-between items-center mb-3" style="flex-wrap:wrap;gap:8px;">
                <div style="min-width:0">
                    <h1 class="page-title" style="margin:0;font-size:20px">✏️ ${H.esc(page.title)}</h1>
                    <div class="text-xs text-muted" style="word-break:break-all">${H.esc(page.url)} · ${page.status === 'published' ? '🟢 Live' : '⚪ Entwurf'}</div>
                </div>
                <button class="btn btn-ghost" data-act="back" style="padding:8px 12px">← Zurück</button>
            </div>

            ${pend > 0 || genBusy ? `<div class="card mb-2"><div class="card-body" style="padding:12px 14px;display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                <div style="flex:1;min-width:180px;font-size:14px">🖼 <b>${pend}</b> KI-Bild${pend === 1 ? '' : 'er'} bereit zur Generierung</div>
                <button class="btn btn-primary" data-act="genimg" ${genBusy ? 'disabled' : ''} style="padding:8px 14px">${genBusy ? '🧠 Bilder werden generiert…' : '✨ Bilder generieren'}</button>
            </div></div>` : ''}

            <div id="be-blocks">${blocks.map((b, i) => blockCard(b, i)).join('') ||
                '<div class="card"><div class="card-body" style="text-align:center;padding:30px">Noch keine Blöcke — füge unten den ersten hinzu.</div></div>'}</div>

            <button class="btn btn-ghost" data-act="add" style="width:100%;margin-top:12px;padding:14px;border:2px dashed var(--border,#cbd5e1)">＋ Block hinzufügen</button>

            <div style="position:fixed;bottom:0;left:0;right:0;background:var(--bg);border-top:1px solid var(--border,#e2e8f0);padding:10px 16px;display:flex;gap:8px;z-index:100;">
                <button class="btn btn-primary" data-act="save" style="flex:1">💾 Speichern${dirty ? ' •' : ''}</button>
                <button class="btn btn-ghost" data-act="preview" style="flex:0 0 auto">👁 Vorschau</button>
                ${page.status === 'published'
                    ? `<button class="btn btn-ghost" data-act="view" style="flex:0 0 auto">🔗 Live</button>`
                    : `<button class="btn btn-ghost" data-act="publish" style="flex:0 0 auto">🚀 Live</button>`}
            </div>
        </div>`;
    };

    const blockCard = (b, i) => {
        const d = DEFS[b.type] || { l: b.type, i: '▫️' };
        return `
        <div class="card mb-2"><div class="card-body" style="padding:12px 14px;display:flex;align-items:center;gap:10px">
            <div style="flex:1;min-width:0;cursor:pointer" data-act="edit" data-i="${i}">
                <div style="font-weight:700;font-size:14px;pointer-events:none">${d.i} ${d.l}</div>
                <div class="text-xs text-muted" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;pointer-events:none">${preview(b) || '&nbsp;'}</div>
            </div>
            <div style="display:flex;gap:4px;flex-shrink:0">
                <button class="btn btn-ghost" data-act="ai" data-i="${i}" style="padding:8px 10px" title="Mit KI ändern">✨</button>
                <button class="btn btn-ghost" data-act="up" data-i="${i}" style="padding:8px 10px" ${i === 0 ? 'disabled' : ''}>↑</button>
                <button class="btn btn-ghost" data-act="down" data-i="${i}" style="padding:8px 10px" ${i === blocks.length - 1 ? 'disabled' : ''}>↓</button>
                <button class="btn btn-ghost" data-act="del" data-i="${i}" style="padding:8px 10px">🗑️</button>
            </div>
        </div></div>`;
    };

    // v1.3: EIN delegierter Handler — ueberlebt Re-Renders und Patch-Konflikte
    el.addEventListener('click', async (e) => {
        const t = e.target.closest('[data-act]');
        if (!t || !el.contains(t)) return;
        e.preventDefault(); e.stopPropagation();
        const act = t.dataset.act, i = +(t.dataset.i ?? -1);

        if (act === 'back') {
            if (dirty && !confirm('Ungespeicherte Änderungen verwerfen?')) return;
            go('/admin/builder');
        }
        else if (act === 'add') pickBlock();
        else if (act === 'save') save(true);
        else if (act === 'preview') openPreview();
        else if (act === 'genimg') generateImages();
        else if (act === 'publish') {
            await save(false);
            const r = await API.patch(`/admin/builder/pages/${id}`, { status: 'published' });
            if (r) { Toast.success('Seite ist live! 🚀'); page.status = 'published'; render(); }
        }
        else if (act === 'view') window.open(location.origin + page.url, '_blank');
        else if (act === 'edit') editBlock(i);
        else if (act === 'ai') aiEditBlock(i);
        else if (act === 'up' || act === 'down') {
            const j = i + (act === 'up' ? -1 : 1);
            if (j < 0 || j >= blocks.length) return;
            [blocks[i], blocks[j]] = [blocks[j], blocks[i]];
            dirty = true; render();
        }
        else if (act === 'del') {
            if (!confirm('Block löschen?')) return;
            blocks.splice(i, 1); dirty = true; render();
        }
    });

    const save = async (toast = true) => {
        const r = await API.patch(`/admin/builder/pages/${id}`, { blocks });
        if (r) { dirty = false; if (toast) Toast.success('Gespeichert'); render(); }
        return r;
    };

    // --- 🖼 KI-Bilder generieren (v1.5) — max 4 pro Aufruf (Backend-Limit) ---
    async function generateImages() {
        if (genBusy) return;
        genBusy = true; render();
        try {
            const s = await save(false);       // aktuellen Stand speichern (Backend liest DB)
            if (!s) return;
            const r = await API.post(`/admin/builder/ai/generate-images/${id}`, {});
            if (r && Array.isArray(r.blocks)) {
                blocks = r.blocks; dirty = false;
                if (r.generated > 0) Toast.success(`🖼 ${r.generated} Bild${r.generated > 1 ? 'er' : ''} generiert`);
                if (r.pending > 0) Toast.info(`Noch ${r.pending} offen — nochmal auf ✨ Bilder generieren tippen`);
                else if (r.failed > 0) Toast.error(`${r.failed} Bild(er) fehlgeschlagen`);
            }
        } finally {
            genBusy = false; render();
        }
    }

    // --- 👁 Live-Vorschau (v1.4) — rendert aktuellen Zustand, ungespeichert ---
    async function openPreview() {
        const ov = document.createElement('div');
        ov.style.cssText = 'position:fixed;inset:0;background:#0f172a;z-index:10000;display:flex;flex-direction:column;';
        ov.innerHTML = `
            <div style="display:flex;align-items:center;gap:6px;padding:10px 12px;background:#1e293b;flex-shrink:0">
                <strong style="flex:1;font-size:14px;color:#fff;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">👁 ${H.esc(page.title)}</strong>
                <button id="bp-mob" style="background:none;border:0;font-size:18px;padding:6px 8px;cursor:pointer">📱</button>
                <button id="bp-desk" style="background:none;border:0;font-size:18px;padding:6px 8px;cursor:pointer">🖥️</button>
                <button id="bp-x" style="background:none;border:0;font-size:18px;color:#fff;padding:6px 10px;cursor:pointer">✕</button>
            </div>
            <div id="bp-wrap" style="flex:1;display:flex;justify-content:center;overflow:hidden">
                <div style="color:#94a3b8;align-self:center;font-size:14px">🧠 Vorschau wird gerendert…</div>
            </div>`;
        document.body.appendChild(ov);
        ov.querySelector('#bp-x').onclick = () => ov.remove();

        const r = await API.post('/admin/builder/preview', { title: page.title, blocks });
        if (!ov.isConnected) return;
        if (!r?.html) { ov.remove(); return; }

        const wrap = ov.querySelector('#bp-wrap');
        wrap.innerHTML = '';
        const frame = document.createElement('iframe');
        frame.style.cssText = 'border:0;width:100%;height:100%;background:#fff;transition:width .25s ease;';
        frame.srcdoc = r.html;
        wrap.appendChild(frame);

        const mob = ov.querySelector('#bp-mob'), desk = ov.querySelector('#bp-desk');
        const setMode = (mobile) => {
            frame.style.width = mobile ? 'min(400px,100%)' : '100%';
            mob.style.opacity = mobile ? '1' : '.4';
            desk.style.opacity = mobile ? '.4' : '1';
        };
        mob.onclick = () => setMode(true);
        desk.onclick = () => setMode(false);
        setMode(window.innerWidth < 720);
    }

    // --- ✨ Block per KI aendern ---
    function aiEditBlock(i) {
        const b = blocks[i];
        if (!b) return;
        const d = DEFS[b.type] || { l: b.type, i: '▫️' };
        sheet(`<h3 style="margin:0 0 6px">✨ ${d.i} ${d.l} mit KI ändern</h3>
            <p class="text-sm text-muted" style="margin:0 0 10px">Sag der KI was sie ändern soll — auch Hintergrund, Stil oder Animationen.</p>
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
                    close();
                    await save(false);
                    Toast.success('Block geändert ✨');
                } else {
                    btn.disabled = false; btn.textContent = '✨ Ändern';
                }
            };
        });
    }

    // --- Block-Typ waehlen ---
    function pickBlock() {
        sheet(`<h3 style="margin:0 0 12px">Block hinzufügen</h3>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:8px">
            ${Object.entries(DEFS).map(([k, d]) =>
                `<button class="btn btn-ghost be-pick" data-t="${k}" style="padding:14px 8px;text-align:center"><div style="font-size:22px">${d.i}</div><div style="font-size:13px">${d.l}</div></button>`
            ).join('')}</div>`,
        (s, close) => {
            s.querySelectorAll('.be-pick').forEach(b => b.onclick = e => {
                const t = e.currentTarget.dataset.t;
                if (t === 'design' && blocks.some(x => x.type === 'design')) {
                    Toast.error('Es gibt bereits einen Design-Block'); return;
                }
                if (t === 'design') blocks.unshift({ type: t, props: { bg: 'gradient', animate: 'ja' } });
                else blocks.push({ type: t, props: {} });
                dirty = true; close(); render();
                if ((DEFS[t].f || []).length) editBlock(t === 'design' ? 0 : blocks.length - 1);
            });
        });
    }

    // --- Block manuell bearbeiten ---
    function editBlock(i) {
        const b = blocks[i], d = b && DEFS[b.type];
        if (!d || !d.f.length) return;
        const p = b.props || {};
        const val = (k, ty) => {
            if (ty !== 'l') return H.esc(String(p[k] ?? ''));
            const items = Array.isArray(p[k]) ? p[k] : [];
            return H.esc(items.map(x => typeof x === 'string' ? x : `${x.q || ''} | ${x.a || ''}`).join('\n'));
        };
        sheet(`<h3 style="margin:0 0 12px">${d.i} ${d.l} bearbeiten</h3>
            ${d.f.map(([k, label, ty]) => `
                <div class="form-group"><label class="form-label" style="white-space:pre-line">${label}</label>
                ${ty === 't'
                    ? `<input class="form-input be-f" data-k="${k}" value="${val(k, ty)}" maxlength="500">`
                    : `<textarea class="form-textarea be-f" data-k="${k}" data-ty="${ty}" rows="${ty === 'l' ? 5 : 4}" maxlength="8000">${val(k, ty)}</textarea>`}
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

    // --- Bottom-Sheet ---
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
