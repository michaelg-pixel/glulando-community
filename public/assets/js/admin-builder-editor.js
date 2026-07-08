/**
 * glulando — Admin Builder Editor v2.1 (08.07.2026)
 *
 * Block-Editor (KI Page/Funnel Builder). Route: /admin/builder-editor?id=X
 * v2.1: cards-Block — 2-4 Feature-Karten (Emoji | Titel | Text). Desktop
 *       mehrspaltiges Raster, mobil untereinander. items als Objektliste
 *       {icon,title,text} (analog faq). Renderer v2.8.
 * v2.0: split-Block — zweispaltiges Layout (Media links, Aufzählung rechts,
 *       optional CTA). Desktop 2-spaltig, mobil untereinander. Media = Bild
 *       ODER Video (Feld media_type). hero: preheadline ergänzt.
 * v1.9: VSL Delayed Reveal — Video-Block: Zeitpicker (Min:Sek). Alle Bloecke
 *       UNTER dem Video werden auf der Live-Seite erst eingeblendet, wenn
 *       der Pitch-Zeitpunkt im Video erreicht ist. Neuer Feldtyp 'tm'.
 * v1.8: Video-Block — preview_src (kurzes MP4, laeuft stumm in Schleife mit
 *       Play-Button auf der Live-Seite) + Label fuer alle Provider.
 * v1.7: Countdown mit datetime-Picker + Modus (fixed/evergreen/redirect).
 *       Neue Feldtypen: 'd' (datetime-local), 's' (select, Optionen als 4. Elem).
 * v1.6: Drag & Drop statt ↑/↓-Pfeile (Desktop + Touch, mobil).
 * v1.5.3: RAW-Autoresponder-Code in Seiten-Einstellungen (⚙️).
 * v1.5: 🎨 design-Block + KI-Bilder. v1.4: 👁 Vorschau. v1.2: ✨ Block-KI.
 */

Router.add('/admin/builder-editor', async function PageAdminBuilderEditor(_, el) {
    Layout.setTitle('Seite bearbeiten');

    const go = (url) => { location.href = url; };
    const id = parseInt(new URLSearchParams(location.search).get('id') || '0');
    if (!id) { go('/admin/builder'); return; }

    const CD_MODES = [['fixed','Fester Endtermin (danach vorbei)'],['evergreen','Läuft je Besucher (startet neu bei gelöschten Cookies)'],['redirect','Weiterleiten auf URL bei Ablauf']];
    const MEDIA_TYPES = [['image','Bild'],['video','Video']];

    const DEFS = {
        design:      { l: 'Design', i: '🎨', f: [['bg','Hintergrund (light / gradient / dark / warm / cool)','t'],['bg_prompt','KI-Hintergrundbild (Beschreibung, optional)','t'],['bg_image','Hintergrund-Bild-URL (wird von KI gefüllt)','t'],['animate','Animationen (ja/nein)','t']] },
        hero:        { l: 'Hero', i: '🏆', f: [['preheadline','Pre-Headline (kleine Zeile über der Headline, optional)','t'],['headline','Headline','t'],['subheadline','Unterzeile','t'],['cta_text','Button-Text','t'],['cta_url','Button-Link','t'],['image_prompt','KI-Hintergrundbild (Beschreibung, optional)','t'],['image','Hintergrund-Bild-URL (wird von KI gefüllt)','t']] },
        text:        { l: 'Text', i: '📝', f: [['content','Inhalt','a']] },
        bullets:     { l: 'Vorteile', i: '✅', f: [['items','Punkte (einer pro Zeile)','l']] },
        cards:       { l: 'Karten', i: '🗂️', f: [['headline','Überschrift (optional)','t'],['columns','Spalten (2, 3 oder 4)','t'],['items','Karten — je Zeile: Emoji | Titel | Text','l']] },
        split:       { l: 'Bild/Video + Liste', i: '↔️', f: [['media_type','Medium links','s',MEDIA_TYPES],['image_src','Bild-URL (bei Medium „Bild“ — von KI gefüllt oder eigene URL)','t'],['image_prompt','KI-Bildbeschreibung (bei Medium „Bild“, Bild wird generiert)','t'],['image_alt','Bild-Beschreibung (alt, optional)','t'],['video_src','Video-URL (bei Medium „Video“ — YouTube / Vimeo / Bunny / Wistia / MP4)','t'],['preview_src','Video-Vorschau-Loop (kurzes MP4, optional)','t'],['headline','Überschrift rechts (optional)','t'],['items','Aufzählung rechts (einer pro Zeile)','l'],['cta_text','Button-Text (optional)','t'],['cta_url','Button-Link','t'],['reverse','Medium rechts statt links? (ja/nein)','t']] },
        image:       { l: 'Bild', i: '🖼️', f: [['prompt','KI-Bildbeschreibung (Bild wird generiert)','t'],['src','Bild-URL (wird von KI gefüllt)','t'],['alt','Beschreibung','t']] },
        video:       { l: 'Video', i: '🎬', f: [['src','Video-URL (YouTube / Vimeo / Bunny / Wistia / MP4)','t'],['preview_src','Vorschau-Loop (kurzes MP4, läuft stumm in Schleife mit Play-Button — optional)','t'],['reveal_at','⏱ Delayed Reveal — Blöcke unter dem Video erst einblenden ab Video-Zeitpunkt (Min : Sek, leer = sofort sichtbar)','tm']] },
        cta:         { l: 'Call-to-Action', i: '👆', f: [['headline','Überschrift','t'],['text','Button-Text','t'],['url','Link','t'],['note','Hinweis (klein)','t']] },
        countdown:   { l: 'Countdown', i: '⏰', f: [['label','Label (optional)','t'],['mode','Modus','s',CD_MODES],['until','Endet am (bei "Fester Endtermin" & "Weiterleiten")','d'],['duration_min','Dauer in Minuten (nur bei "Läuft je Besucher")','t'],['redirect_url','Weiterleitungs-URL (nur bei "Weiterleiten")','t']] },
        testimonial: { l: 'Testimonial', i: '💬', f: [['quote','Zitat','a'],['author','Name','t']] },
        pricing:     { l: 'Preis', i: '💶', f: [['old_price','Alter Preis','t'],['price','Preis','t'],['note','Hinweis','t'],['cta_text','Button-Text','t'],['cta_url','Button-Link','t']] },
        faq:         { l: 'FAQ', i: '❓', f: [['items','Fragen (Frage | Antwort, eine pro Zeile)','l']] },
        optin:       { l: 'E-Mail-Formular', i: '📧', f: [['headline','Überschrift','t'],['button','Button-Text','t']] },
        divider:     { l: 'Trennlinie', i: '➖', f: [] },
    };

    const GRIP = '<svg width="15" height="15" viewBox="0 0 16 16" fill="none" aria-hidden="true"><circle cx="5" cy="3" r="1.4" fill="currentColor"/><circle cx="11" cy="3" r="1.4" fill="currentColor"/><circle cx="5" cy="8" r="1.4" fill="currentColor"/><circle cx="11" cy="8" r="1.4" fill="currentColor"/><circle cx="5" cy="13" r="1.4" fill="currentColor"/><circle cx="11" cy="13" r="1.4" fill="currentColor"/></svg>';

    let page = null, blocks = [], dirty = false, genBusy = false;

    if (!document.getElementById('gl-be-dnd-css')) {
        const s = document.createElement('style');
        s.id = 'gl-be-dnd-css';
        s.textContent = '.gl-be-grip{flex-shrink:0;display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;cursor:grab;color:var(--text-muted,#94a3b8);border-radius:6px;touch-action:none;-webkit-user-select:none;user-select:none}.gl-be-grip:active{cursor:grabbing}.gl-be-dragging{opacity:.4}.gl-be-over{outline:2px dashed var(--primary,#6366F1);outline-offset:1px;border-radius:10px}.gl-be-ghost{position:fixed;left:0;top:0;z-index:99999;pointer-events:none;opacity:.92;box-shadow:0 8px 24px rgba(0,0,0,.22);border-radius:10px}';
        document.head.appendChild(s);
    }

    const load = async () => {
        const res = await API.get(`/admin/builder/pages/${id}`);
        if (!res?.page) { Toast.error('Seite nicht gefunden'); go('/admin/builder'); return false; }
        page = res.page;
        blocks = Array.isArray(page.blocks) ? page.blocks : [];
        return true;
    };

    const pendingImages = () => blocks.filter(b => {
        const p = b.props || {};
        if (b.type === 'image')  return (p.prompt || '').trim() && !(p.src || '').trim();
        if (b.type === 'hero')   return (p.image_prompt || '').trim() && !(p.image || '').trim();
        if (b.type === 'design') return (p.bg_prompt || '').trim() && !(p.bg_image || '').trim();
        if (b.type === 'split')  return (p.media_type || 'image') !== 'video' && (p.image_prompt || '').trim() && !(p.image_src || '').trim();
        return false;
    }).length;

    const preview = (b) => {
        const p = b.props || {};
        const t = p.headline || p.content || p.quote || p.price || p.label || p.bg || p.prompt || p.src ||
            (Array.isArray(p.items) ? p.items.slice(0, 2).map(x => typeof x === 'string' ? x : (x.title || x.q || '')).join(' · ') : '');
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
        wireDnD();
    };

    const blockCard = (b, i) => {
        const d = DEFS[b.type] || { l: b.type, i: '▫️' };
        const rv = (b.type === 'video' && (b.props?.reveal_at || '').trim())
            ? ` <span style="font-size:11px;background:var(--primary,#6366F1);color:#fff;border-radius:6px;padding:1px 6px;vertical-align:middle">⏱ ${H.esc(b.props.reveal_at)}</span>` : '';
        return `
        <div class="card mb-2 be-card" data-i="${i}"><div class="card-body" style="padding:12px 14px;display:flex;align-items:center;gap:8px">
            <span class="gl-be-grip be-grip" data-i="${i}" title="Ziehen zum Sortieren">${GRIP}</span>
            <div style="flex:1;min-width:0;cursor:pointer" data-act="edit" data-i="${i}">
                <div style="font-weight:700;font-size:14px;pointer-events:none">${d.i} ${d.l}${rv}</div>
                <div class="text-xs text-muted" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;pointer-events:none">${preview(b) || '&nbsp;'}</div>
            </div>
            <div style="display:flex;gap:4px;flex-shrink:0">
                <button class="btn btn-ghost" data-act="ai" data-i="${i}" style="padding:8px 10px" title="Mit KI ändern">✨</button>
                <button class="btn btn-ghost" data-act="del" data-i="${i}" style="padding:8px 10px">🗑️</button>
            </div>
        </div></div>`;
    };

    // --- Drag & Drop (Desktop HTML5 + Touch-Pointer, mobil-optimiert) ---
    function wireDnD() {
        const list = el.querySelector('#be-blocks');
        if (!list) return;
        const cards = Array.from(list.querySelectorAll('.be-card'));

        const reorder = (from, to) => {
            if (from === to || from < 0 || to < 0) return;
            const [m] = blocks.splice(from, 1);
            blocks.splice(to, 0, m);
            dirty = true; render();
        };

        cards.forEach(card => {
            const grip = card.querySelector('.be-grip');
            if (!grip) return;

            grip.setAttribute('draggable', 'true');
            grip.addEventListener('dragstart', e => {
                list._from = +card.dataset.i;
                card.classList.add('gl-be-dragging');
                try { e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', ''); } catch (_) {}
            });
            grip.addEventListener('dragend', () => {
                card.classList.remove('gl-be-dragging');
                cards.forEach(c => c.classList.remove('gl-be-over'));
            });
            card.addEventListener('dragover', e => {
                if (list._from == null) return;
                e.preventDefault();
                card.classList.add('gl-be-over');
            });
            card.addEventListener('dragleave', () => card.classList.remove('gl-be-over'));
            card.addEventListener('drop', e => {
                e.preventDefault();
                const to = +card.dataset.i, from = list._from;
                list._from = null;
                reorder(from, to);
            });

            grip.addEventListener('pointerdown', e => {
                if (e.pointerType === 'mouse') return;
                e.preventDefault();
                const ghost = card.cloneNode(true);
                ghost.classList.add('gl-be-ghost');
                ghost.style.width = card.offsetWidth + 'px';
                const cr = card.getBoundingClientRect();
                const offY = e.clientY - cr.top;
                ghost.style.transform = `translate(${cr.left}px,${cr.top}px)`;
                document.body.appendChild(ghost);
                card.classList.add('gl-be-dragging');
                let targetIdx = +card.dataset.i;

                const move = ev => {
                    ghost.style.transform = `translate(${cr.left}px,${ev.clientY - offY}px)`;
                    cards.forEach(c => c.classList.remove('gl-be-over'));
                    for (const c of cards) {
                        if (c === card) continue;
                        const r = c.getBoundingClientRect();
                        if (ev.clientY > r.top && ev.clientY < r.bottom) {
                            c.classList.add('gl-be-over');
                            targetIdx = +c.dataset.i;
                            break;
                        }
                    }
                };
                const up = () => {
                    window.removeEventListener('pointermove', move);
                    window.removeEventListener('pointerup', up);
                    window.removeEventListener('pointercancel', up);
                    ghost.remove();
                    card.classList.remove('gl-be-dragging');
                    cards.forEach(c => c.classList.remove('gl-be-over'));
                    reorder(+card.dataset.i, targetIdx);
                };
                window.addEventListener('pointermove', move);
                window.addEventListener('pointerup', up);
                window.addEventListener('pointercancel', up);
            });
        });
    }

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

    async function generateImages() {
        if (genBusy) return;
        genBusy = true; render();
        try {
            const s = await save(false);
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
                else if (t === 'countdown') blocks.push({ type: t, props: { mode: 'fixed' } });
                else if (t === 'split') blocks.push({ type: t, props: { media_type: 'image' } });
                else if (t === 'cards') blocks.push({ type: t, props: { columns: '3' } });
                else blocks.push({ type: t, props: {} });
                dirty = true; close(); render();
                if ((DEFS[t].f || []).length) editBlock(t === 'design' ? 0 : blocks.length - 1);
            });
        });
    }

    function editBlock(i) {
        const b = blocks[i], d = b && DEFS[b.type];
        if (!d || !d.f.length) return;
        const p = b.props || {};
        const val = (k, ty) => {
            if (ty !== 'l') return H.esc(String(p[k] ?? ''));
            const items = Array.isArray(p[k]) ? p[k] : [];
            if (b.type === 'cards') return H.esc(items.map(x => typeof x === 'string' ? x : `${x.icon || ''} | ${x.title || ''} | ${x.text || ''}`).join('\n'));
            return H.esc(items.map(x => typeof x === 'string' ? x : `${x.q || ''} | ${x.a || ''}`).join('\n'));
        };
        const field = ([k, label, ty, opts]) => {
            if (ty === 's') {
                const cur = String(p[k] ?? '');
                const os = (opts || []).map(([ov, ol]) =>
                    `<option value="${H.esc(ov)}"${ov === cur ? ' selected' : ''}>${H.esc(ol)}</option>`).join('');
                return `<select class="form-input be-f" data-k="${k}">${os}</select>`;
            }
            if (ty === 'd') {
                return `<input type="datetime-local" class="form-input be-f" data-k="${k}" value="${val(k, ty)}">`;
            }
            if (ty === 'tm') {
                // v1.9: Zeitpicker Min:Sek (mobil: Nummern-Tastatur), gespeichert als "m:ss"
                const m = String(p[k] ?? '').trim().match(/^(\d{1,3}):([0-5]?\d)$/);
                const mi = m ? parseInt(m[1], 10) : '', se = m ? parseInt(m[2], 10) : '';
                return `<div style="display:flex;gap:8px;align-items:center">
                    <input type="number" min="0" max="999" step="1" inputmode="numeric" class="form-input be-ftm" data-k="${k}" data-part="m" value="${mi}" placeholder="Min" style="width:96px;text-align:center">
                    <span style="font-weight:700">:</span>
                    <input type="number" min="0" max="59" step="1" inputmode="numeric" class="form-input be-ftm" data-k="${k}" data-part="s" value="${se}" placeholder="Sek" style="width:96px;text-align:center">
                </div>`;
            }
            if (ty === 't') {
                return `<input class="form-input be-f" data-k="${k}" value="${val(k, ty)}" maxlength="500">`;
            }
            return `<textarea class="form-textarea be-f" data-k="${k}" data-ty="${ty}" rows="${ty === 'l' ? 5 : 4}" maxlength="4000">${val(k, ty)}</textarea>`;
        };
        sheet(`<h3 style="margin:0 0 12px">${d.i} ${d.l} bearbeiten</h3>
            ${d.f.map(f => `<div class="form-group"><label class="form-label" style="white-space:pre-line">${f[1]}</label>${field(f)}</div>`).join('')}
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
                            : b.type === 'cards'
                            ? lines.map(x => { const [ic, ti, ...tx] = x.split('|'); return { icon: (ic || '').trim(), title: (ti || '').trim(), text: tx.join('|').trim() }; })
                            : lines;
                    } else np[k] = v;
                });
                // v1.9: Zeitpicker-Felder (Min:Sek) einsammeln -> "m:ss" oder ''
                const tm = {};
                s.querySelectorAll('.be-ftm').forEach(f => {
                    const k = f.dataset.k;
                    (tm[k] = tm[k] || {})[f.dataset.part] = f.value.trim();
                });
                Object.entries(tm).forEach(([k, v]) => {
                    const mi = parseInt(v.m || '', 10), se = parseInt(v.s || '', 10);
                    if (isNaN(mi) && isNaN(se)) { np[k] = ''; return; }
                    const M = isNaN(mi) ? 0 : Math.max(0, Math.min(999, mi));
                    const S = isNaN(se) ? 0 : Math.max(0, Math.min(59, se));
                    np[k] = (M === 0 && S === 0) ? '' : `${M}:${String(S).padStart(2, '0')}`;
                });
                blocks[i] = { type: b.type, props: np };
                dirty = true; close(); render();
            };
        });
    }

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
