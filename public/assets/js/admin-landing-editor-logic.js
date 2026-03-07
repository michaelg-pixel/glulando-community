/**
 * glulando.de — Landing Page Editor Logic v2.0
 * Section Parsing, Rendering, Add/Remove/Reorder, Save
 */

const _lpeSectionTypes = {
    hero: { icon: '🏠', label: 'Hero', default: '<h1>Deine Headline hier</h1><p>Subheadline — beschreibe dein Angebot</p>' },
    benefits: { icon: '✅', label: 'Vorteile', default: '<h2>Deine Vorteile</h2><p>✓ Vorteil 1</p><p>✓ Vorteil 2</p><p>✓ Vorteil 3</p>' },
    testimonials: { icon: '⭐', label: 'Testimonials', default: '<h2>Das sagen unsere Kunden</h2><blockquote>"Tolles Produkt!" — Anna M.</blockquote>' },
    faq: { icon: '❓', label: 'FAQ', default: '<h2>Haeufig gestellte Fragen</h2><p><strong>Frage 1?</strong><br>Antwort hier.</p>' },
    cta: { icon: '🎯', label: 'CTA', default: '<h2>Jetzt starten!</h2><p>Sichere dir noch heute dein Angebot.</p>' },
    text: { icon: '📝', label: 'Text', default: '<p>Dein Text hier...</p>' },
    image: { icon: '🖼', label: 'Bild', default: '<div style="text-align:center"><img src="https://placehold.co/600x300/1E40AF/white?text=Dein+Bild" style="max-width:100%;border-radius:12px;"></div>' },
    columns: { icon: '📊', label: '2 Spalten', default: '<div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;"><div><h3>Links</h3><p>Inhalt</p></div><div><h3>Rechts</h3><p>Inhalt</p></div></div>' },
    optin: { icon: '📧', label: 'Opt-in Formular', default: '<div style="text-align:center;padding:24px;background:#F8FAFC;border-radius:16px;"><h2>Jetzt eintragen</h2><input type="email" placeholder="Deine E-Mail" style="padding:12px;width:80%;max-width:320px;border:1px solid #CBD5E1;border-radius:8px;margin:8px 0;"><br><button style="background:#1E40AF;color:#fff;padding:12px 32px;border:none;border-radius:8px;font-weight:700;cursor:pointer;margin-top:8px;">Kostenlos anmelden</button></div>' },
};

function _lpeParseHtml(html) {
    if (!html || !html.trim()) return [{ type: 'hero', html: _lpeSectionTypes.hero.default, id: _lpeId() }];
    // Style und Script extrahieren
    const styleMatch = html.match(/<style[\s\S]*?<\/style>/gi);
    const scriptMatch = html.match(/<script[\s\S]*?<\/script>/gi);
    let bodyHtml = html;
    if (html.includes('<body')) { const m = html.match(/<body[^>]*>([\s\S]*?)<\/body>/i); if (m) bodyHtml = m[1]; }
    // Style/Script entfernen fuer Section-Parsing
    bodyHtml = bodyHtml.replace(/<style[\s\S]*?<\/style>/gi, '').replace(/<script[\s\S]*?<\/script>/gi, '');

    const div = document.createElement('div'); div.innerHTML = bodyHtml;
    const secs = []; let globalStyles = (styleMatch || []).join('\n');
    let globalScripts = (scriptMatch || []).join('\n');

    // Top-Level Elemente als Sections
    const kids = Array.from(div.children);
    if (kids.length === 0) return [{ type: 'text', html: bodyHtml, id: _lpeId() }];

    for (const kid of kids) {
        const tag = kid.tagName?.toLowerCase();
        const text = kid.textContent?.toLowerCase() || '';
        let type = 'text';
        if (text.includes('faq') || text.includes('fragen')) type = 'faq';
        else if (text.includes('testimonial') || text.includes('sagen') || text.includes('kundenstimmen')) type = 'testimonials';
        else if (text.includes('vorteil') || text.includes('benefit') || text.includes('warum')) type = 'benefits';
        else if (kid.querySelector('form, input[type="email"]')) type = 'optin';
        else if (kid.querySelector('h1') || (tag === 'section' && secs.length === 0)) type = 'hero';
        else if (text.includes('jetzt') || text.includes('starten') || text.includes('sichern')) type = 'cta';
        else if (kid.querySelector('img') && kid.children.length <= 2) type = 'image';
        secs.push({ type, html: kid.outerHTML, id: _lpeId() });
    }
    // Global styles als meta speichern
    if (globalStyles || globalScripts) secs._meta = { styles: globalStyles, scripts: globalScripts };
    return secs.length ? secs : [{ type: 'text', html: bodyHtml, id: _lpeId() }];
}

function _lpeRenderCanvas(sections) {
    const canvas = document.getElementById('lpe-canvas');
    if (!canvas) return;
    canvas.innerHTML = '';

    // + oben
    canvas.appendChild(_lpeAddBtn(0, sections));

    sections.forEach((sec, i) => {
        const t = _lpeSectionTypes[sec.type] || _lpeSectionTypes.text;
        const wrap = document.createElement('div');
        wrap.className = 'lpe-section'; wrap.dataset.idx = i;
        wrap.innerHTML = `
            <div class="lpe-section-bar">
                <div style="display:flex;align-items:center;gap:6px;">
                    <span style="cursor:grab;">☰</span>
                    <span>${t.icon} <strong>${t.label}</strong></span>
                    <span style="color:#94A3B8;font-size:10px;">Seite: Beide</span>
                </div>
                <div style="display:flex;gap:2px;">
                    <button onclick="_lpeMoveSection(${i},-1,this)" title="Hoch">▲</button>
                    <button onclick="_lpeMoveSection(${i},1,this)" title="Runter">▼</button>
                    <button onclick="_lpeDupeSection(${i},this)" title="Duplizieren">📋</button>
                    <button onclick="_lpeDelSection(${i},this)" title="Loeschen">🗑</button>
                </div>
            </div>
            <div class="lpe-section-content" contenteditable="true" data-idx="${i}">${sec.html}</div>
            <div style="padding:4px 12px;border-top:1px solid #E2E8F0;text-align:center;">
                <button onclick="_lpeAddElement(${i},this)" style="background:none;border:none;color:#64748B;font-size:11px;cursor:pointer;">+ Element hinzufuegen</button>
            </div>`;
        wrap.querySelector('.lpe-section-content').addEventListener('focus', () => wrap.classList.add('active'));
        wrap.querySelector('.lpe-section-content').addEventListener('blur', function() {
            wrap.classList.remove('active');
            sections[i].html = this.innerHTML;
        });
        canvas.appendChild(wrap);
        canvas.appendChild(_lpeAddBtn(i + 1, sections));
    });

    // "Zurueck zur Seitenuebersicht" am Ende
    const footer = document.createElement('div');
    footer.style.cssText = 'max-width:780px;margin:16px auto;display:flex;gap:12px;justify-content:center;';
    footer.innerHTML = `<button onclick="document.getElementById('lpe-close').click()" style="background:#334155;color:#E2E8F0;border:none;border-radius:8px;padding:10px 24px;cursor:pointer;font-size:13px;">← Zurueck zur Seitenuebersicht</button>`;
    canvas.appendChild(footer);
}

function _lpeAddBtn(insertIdx, sections) {
    const btn = document.createElement('div');
    btn.className = 'lpe-add-section';
    btn.innerHTML = '+ Neue Sektion hinzufuegen';
    btn.onclick = () => _lpeShowSectionPicker(insertIdx, sections);
    return btn;
}

function _lpeShowSectionPicker(insertIdx, sections) {
    document.getElementById('lpe-picker')?.remove();
    const picker = document.createElement('div');
    picker.id = 'lpe-picker';
    picker.style.cssText = 'position:fixed;inset:0;z-index:10001;background:rgba(0,0,0,.6);display:flex;align-items:center;justify-content:center;';
    const types = Object.entries(_lpeSectionTypes);
    picker.innerHTML = `<div style="background:#1E293B;border-radius:16px;padding:24px;max-width:520px;width:90%;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
            <h3 style="margin:0;color:#E2E8F0;">Sektion hinzufuegen</h3>
            <button onclick="document.getElementById('lpe-picker').remove()" style="background:none;border:none;color:#94A3B8;font-size:20px;cursor:pointer;">&times;</button>
        </div>
        <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;">
            ${types.map(([k,v]) => `<button class="lpe-pick-btn" data-type="${k}" style="background:#0F172A;border:1px solid #334155;border-radius:10px;padding:16px 8px;cursor:pointer;text-align:center;color:#E2E8F0;transition:border-color .15s;">
                <div style="font-size:24px;margin-bottom:4px;">${v.icon}</div>
                <div style="font-size:12px;">${v.label}</div>
            </button>`).join('')}
        </div></div>`;
    picker.querySelectorAll('.lpe-pick-btn').forEach(b => {
        b.onmouseenter = () => b.style.borderColor = '#3B82F6';
        b.onmouseleave = () => b.style.borderColor = '#334155';
        b.onclick = () => {
            const type = b.dataset.type;
            const def = _lpeSectionTypes[type]?.default || '<p>Neuer Inhalt</p>';
            sections.splice(insertIdx, 0, { type, html: def, id: _lpeId() });
            _lpeRenderCanvas(sections);
            picker.remove();
        };
    });
    document.body.appendChild(picker);
}

function _lpeMoveSection(idx, dir, btn) {
    const ov = btn.closest('#lpe-overlay');
    const sections = _lpeGetSections(ov);
    const ni = idx + dir;
    if (ni < 0 || ni >= sections.length) return;
    [sections[idx], sections[ni]] = [sections[ni], sections[idx]];
    _lpeRenderCanvas(sections);
}

function _lpeDupeSection(idx, btn) {
    const ov = btn.closest('#lpe-overlay');
    const sections = _lpeGetSections(ov);
    const clone = { ...sections[idx], id: _lpeId() };
    sections.splice(idx + 1, 0, clone);
    _lpeRenderCanvas(sections);
}

function _lpeDelSection(idx, btn) {
    if (!confirm('Sektion loeschen?')) return;
    const ov = btn.closest('#lpe-overlay');
    const sections = _lpeGetSections(ov);
    if (sections.length <= 1) { Toast.error('Mindestens eine Sektion noetig'); return; }
    sections.splice(idx, 1);
    _lpeRenderCanvas(sections);
}

function _lpeAddElement(idx, btn) {
    const content = btn.closest('.lpe-section').querySelector('.lpe-section-content');
    if (!content) return;
    content.innerHTML += '<p><br></p>';
    content.focus();
}

function _lpeGetSections(ov) {
    // Sections sind im Closure — wir muessen sie aus dem Canvas lesen
    const contents = ov.querySelectorAll('.lpe-section-content');
    const secs = [];
    contents.forEach(c => { secs.push({ type: 'text', html: c.innerHTML, id: _lpeId() }); });
    return secs;
}

function _lpeBuildHtml(sections, ov) {
    // Sync content from DOM
    const contents = ov.querySelectorAll('.lpe-section-content');
    contents.forEach((c, i) => { if (sections[i]) sections[i].html = c.innerHTML; });
    const bg = ov.querySelector('#lpe-c2')?.value || '#fff';
    const fg = ov.querySelector('#lpe-c3')?.value || '#111';
    const font = 'Inter';
    const meta = sections._meta || {};
    let html = `<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">`;
    html += `<link href="https://fonts.googleapis.com/css2?family=${font}:wght@400;600;700;800&display=swap" rel="stylesheet">`;
    html += meta.styles || '';
    html += `<style>*{box-sizing:border-box;margin:0;padding:0}body{font-family:'${font}',sans-serif;background:${bg};color:${fg};}</style>`;
    html += `</head><body>`;
    sections.forEach(s => { html += s.html; });
    html += meta.scripts || '';
    html += `</body></html>`;
    return html;
}

async function _lpeSave(pageId, isNew, sections, ov, onSaved) {
    const btn = ov.querySelector('#lpe-save');
    btn.disabled = true; btn.textContent = '⏳ Speichern...';
    const bodyHtml = _lpeBuildHtml(sections, ov);
    const payload = {
        title: ov.querySelector('#lpe-title').value, slug: ov.querySelector('#lpe-slug').value,
        page_type: ov.querySelector('#lpe-type').value, status: ov.querySelector('#lpe-status').value,
        primary_color: ov.querySelector('#lpe-c1').value, background_color: ov.querySelector('#lpe-c2').value,
        text_color: ov.querySelector('#lpe-c3').value, cta_color: ov.querySelector('#lpe-c4').value,
        meta_title: ov.querySelector('#lpe-meta-t').value, meta_description: ov.querySelector('#lpe-meta-d').value,
        headline: sections[0]?.html?.match(/<h1[^>]*>(.*?)<\/h1>/i)?.[1] || '',
        body_html: bodyHtml,
    };
    try {
        if (isNew) await API.post('/admin/landing-pages', payload);
        else await API.patch(`/admin/landing-pages/${pageId}`, payload);
        Toast.success('Gespeichert!');
        ov.remove(); document.body.style.overflow = '';
        if (onSaved) onSaved();
    } catch (e) { Toast.error(e.message || 'Fehler'); }
    finally { btn.disabled = false; btn.textContent = '💾 Speichern & Zurueck'; }
}

function _lpeId() { return 's' + Math.random().toString(36).substr(2, 6); }
