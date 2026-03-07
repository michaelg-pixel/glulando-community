/**
 * glulando.de — Landing Page Editor Logic v2.1
 * Besseres HTML-Parsing: erkennt section, header, footer, div-Container
 */

const _lpeSectionTypes = {
    hero: { icon: '🏠', label: 'Hero', default: '<div style="text-align:center;padding:48px 20px;"><h1 style="font-size:2.2em;margin-bottom:12px;">Deine Headline hier</h1><p style="font-size:1.2em;opacity:.7;">Subheadline — beschreibe dein Angebot</p></div>' },
    benefits: { icon: '✅', label: 'Vorteile', default: '<div style="padding:32px 20px;"><h2>Deine Vorteile</h2><ul><li>Vorteil 1</li><li>Vorteil 2</li><li>Vorteil 3</li></ul></div>' },
    testimonials: { icon: '⭐', label: 'Testimonials', default: '<div style="padding:32px 20px;background:#F8FAFC;"><h2>Das sagen unsere Kunden</h2><blockquote style="border-left:4px solid #3B82F6;padding:16px;margin:12px 0;background:#fff;border-radius:8px;">"Tolles Produkt!" — Anna M.</blockquote></div>' },
    faq: { icon: '❓', label: 'FAQ', default: '<div style="padding:32px 20px;"><h2>Haeufig gestellte Fragen</h2><details style="margin:8px 0;"><summary style="cursor:pointer;font-weight:600;">Frage 1?</summary><p style="padding:8px 0;">Antwort hier.</p></details></div>' },
    cta: { icon: '🎯', label: 'CTA', default: '<div style="text-align:center;padding:48px 20px;"><h2>Jetzt starten!</h2><p>Sichere dir noch heute dein Angebot.</p><br><a href="#" style="background:#1E40AF;color:#fff;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:700;">Jetzt sichern →</a></div>' },
    text: { icon: '📝', label: 'Text', default: '<div style="padding:24px 20px;"><p>Dein Text hier...</p></div>' },
    image: { icon: '🖼', label: 'Bild', default: '<div style="text-align:center;padding:24px 20px;"><img src="https://placehold.co/600x300/1E40AF/white?text=Dein+Bild" style="max-width:100%;border-radius:12px;"></div>' },
    columns: { icon: '📊', label: '2 Spalten', default: '<div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;padding:32px 20px;"><div><h3>Links</h3><p>Inhalt</p></div><div><h3>Rechts</h3><p>Inhalt</p></div></div>' },
    optin: { icon: '📧', label: 'Opt-in', default: '<div style="text-align:center;padding:32px 20px;background:#F8FAFC;border-radius:16px;margin:16px;"><h2>Jetzt eintragen</h2><input type="email" placeholder="Deine E-Mail" style="padding:12px;width:80%;max-width:320px;border:1px solid #CBD5E1;border-radius:8px;margin:8px 0;font-size:16px;"><br><button style="background:#1E40AF;color:#fff;padding:12px 32px;border:none;border-radius:8px;font-weight:700;cursor:pointer;margin-top:8px;font-size:16px;">Kostenlos anmelden</button></div>' },
};

function _lpeParseHtml(html) {
    if (!html || !html.trim()) return [{ type: 'hero', html: _lpeSectionTypes.hero.default, id: _lpeId() }];

    // Style + Script extrahieren
    const styleMatch = html.match(/<style[\s\S]*?<\/style>/gi) || [];
    const scriptMatch = html.match(/<script[\s\S]*?<\/script>/gi) || [];

    // Body extrahieren
    let bodyHtml = html;
    if (html.includes('<body')) {
        const m = html.match(/<body[^>]*>([\s\S]*?)<\/body>/i);
        if (m) bodyHtml = m[1];
    }
    bodyHtml = bodyHtml.replace(/<style[\s\S]*?<\/style>/gi, '').replace(/<script[\s\S]*?<\/script>/gi, '').trim();

    const div = document.createElement('div');
    div.innerHTML = bodyHtml;

    // Wenn alles in einem Container-Div steckt, gehe eine Ebene tiefer
    let root = div;
    if (div.children.length === 1 && div.children[0].tagName === 'DIV') {
        root = div.children[0];
    }

    const kids = Array.from(root.children);
    if (kids.length === 0) return [{ type: 'text', html: bodyHtml, id: _lpeId() }];

    const secs = [];
    for (const kid of kids) {
        const tag = kid.tagName?.toLowerCase() || '';
        const text = (kid.textContent || '').toLowerCase();
        const innerHtml = kid.innerHTML || '';

        let type = 'text';
        if (tag === 'header' || (tag === 'section' && secs.length === 0 && kid.querySelector('h1'))) type = 'hero';
        else if (tag === 'footer') type = 'cta';
        else if (text.includes('faq') || text.includes('fragen') || kid.querySelector('details')) type = 'faq';
        else if (text.includes('testimonial') || text.includes('sagen') || text.includes('kundenstimm') || kid.querySelector('blockquote,.testimonial')) type = 'testimonials';
        else if (text.includes('vorteil') || text.includes('benefit') || text.includes('warum')) type = 'benefits';
        else if (kid.querySelector('form,input[type="email"]')) type = 'optin';
        else if (text.includes('jetzt') || text.includes('starten') || text.includes('sichern') || text.includes('herunterladen')) type = 'cta';
        else if (text.includes('herausforderung') || text.includes('problem') || text.includes('pain')) type = 'benefits';
        else if (text.includes('transform')) type = 'text';
        else if (kid.querySelector('img') && kids.length > 3) type = 'image';
        else if (tag === 'section') type = 'text';

        secs.push({ type, html: kid.outerHTML, id: _lpeId() });
    }

    // Meta speichern
    secs._meta = { styles: styleMatch.join('\n'), scripts: scriptMatch.join('\n') };
    return secs.length ? secs : [{ type: 'text', html: bodyHtml, id: _lpeId() }];
}

function _lpeRenderCanvas(sections) {
    const canvas = document.getElementById('lpe-canvas');
    if (!canvas) return;
    // Store sections ref on canvas for later retrieval
    canvas._sections = sections;
    canvas.innerHTML = '';

    canvas.appendChild(_lpeAddBtn(0, sections));

    sections.forEach((sec, i) => {
        const t = _lpeSectionTypes[sec.type] || _lpeSectionTypes.text;
        const wrap = document.createElement('div');
        wrap.className = 'lpe-section';
        wrap.innerHTML = `
            <div class="lpe-section-bar">
                <div style="display:flex;align-items:center;gap:6px;">
                    <span style="cursor:grab;font-size:14px;">☰</span>
                    <span>${t.icon} <strong>${t.label}</strong></span>
                    <span style="color:#94A3B8;font-size:10px;">Seite: Beide</span>
                </div>
                <div style="display:flex;gap:2px;">
                    <button class="lpe-bar-btn" data-act="up" title="Hoch">▲</button>
                    <button class="lpe-bar-btn" data-act="down" title="Runter">▼</button>
                    <button class="lpe-bar-btn" data-act="dupe" title="Duplizieren">📋</button>
                    <button class="lpe-bar-btn" data-act="del" title="Loeschen">🗑</button>
                </div>
            </div>
            <div class="lpe-section-content" contenteditable="true">${sec.html}</div>
            <div class="lpe-section-footer">
                <button class="lpe-add-el">+ Element</button>
            </div>`;

        // Content sync on blur
        const content = wrap.querySelector('.lpe-section-content');
        content.addEventListener('blur', () => { sections[i].html = content.innerHTML; });
        content.addEventListener('focus', () => wrap.classList.add('active'));
        content.addEventListener('blur', () => wrap.classList.remove('active'));

        // Bar actions
        wrap.querySelectorAll('.lpe-bar-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const act = btn.dataset.act;
                if (act === 'up' && i > 0) { [sections[i-1], sections[i]] = [sections[i], sections[i-1]]; _lpeRenderCanvas(sections); }
                else if (act === 'down' && i < sections.length-1) { [sections[i], sections[i+1]] = [sections[i+1], sections[i]]; _lpeRenderCanvas(sections); }
                else if (act === 'dupe') { sections.splice(i+1, 0, {...sec, id: _lpeId()}); _lpeRenderCanvas(sections); }
                else if (act === 'del') { if (sections.length <= 1) { Toast.error('Mindestens 1 Sektion'); return; } if (!confirm('Sektion loeschen?')) return; sections.splice(i,1); _lpeRenderCanvas(sections); }
            });
        });

        // Add element
        wrap.querySelector('.lpe-add-el').addEventListener('click', () => { content.innerHTML += '<p><br></p>'; content.focus(); });

        canvas.appendChild(wrap);
        canvas.appendChild(_lpeAddBtn(i + 1, sections));
    });

    // Footer
    const ft = document.createElement('div');
    ft.style.cssText = 'max-width:780px;margin:20px auto;display:flex;gap:12px;justify-content:center;';
    ft.innerHTML = `<button onclick="document.getElementById('lpe-close').click()" style="background:#334155;color:#E2E8F0;border:none;border-radius:8px;padding:10px 24px;cursor:pointer;font-size:13px;">← Zurueck zur Seitenuebersicht</button>
        <button onclick="document.getElementById('lpe-save').click()" style="background:#EF4444;color:#fff;border:none;border-radius:8px;padding:10px 24px;cursor:pointer;font-weight:700;font-size:13px;">💾 Speichern & Zurueck</button>`;
    canvas.appendChild(ft);
}

function _lpeAddBtn(insertIdx, sections) {
    const btn = document.createElement('div');
    btn.className = 'lpe-add-section';
    btn.textContent = '+ Neue Sektion hinzufuegen';
    btn.onclick = () => _lpeShowPicker(insertIdx, sections);
    return btn;
}

function _lpeShowPicker(insertIdx, sections) {
    document.getElementById('lpe-picker')?.remove();
    const pk = document.createElement('div');
    pk.id = 'lpe-picker';
    pk.style.cssText = 'position:fixed;inset:0;z-index:10001;background:rgba(0,0,0,.6);display:flex;align-items:center;justify-content:center;';
    pk.innerHTML = `<div style="background:#1E293B;border-radius:16px;padding:24px;max-width:520px;width:90%;">
        <div style="display:flex;justify-content:space-between;margin-bottom:16px;">
            <h3 style="margin:0;color:#E2E8F0;">Sektion hinzufuegen</h3>
            <button onclick="this.closest('#lpe-picker').remove()" style="background:none;border:none;color:#94A3B8;font-size:20px;cursor:pointer;">&times;</button>
        </div>
        <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;">
            ${Object.entries(_lpeSectionTypes).map(([k,v]) => `<button data-t="${k}" style="background:#0F172A;border:1px solid #334155;border-radius:10px;padding:16px 8px;cursor:pointer;text-align:center;color:#E2E8F0;">
                <div style="font-size:24px;margin-bottom:4px;">${v.icon}</div><div style="font-size:12px;">${v.label}</div>
            </button>`).join('')}
        </div></div>`;
    pk.querySelectorAll('[data-t]').forEach(b => {
        b.onmouseenter = () => b.style.borderColor = '#3B82F6';
        b.onmouseleave = () => b.style.borderColor = '#334155';
        b.onclick = () => {
            sections.splice(insertIdx, 0, { type: b.dataset.t, html: _lpeSectionTypes[b.dataset.t].default, id: _lpeId() });
            _lpeRenderCanvas(sections);
            pk.remove();
        };
    });
    document.body.appendChild(pk);
}

function _lpeBuildHtml(sections, ov) {
    // Sync from DOM
    ov.querySelectorAll('.lpe-section-content').forEach((c, i) => { if (sections[i]) sections[i].html = c.innerHTML; });
    const bg = ov.querySelector('#lpe-c2')?.value || '#fff';
    const fg = ov.querySelector('#lpe-c3')?.value || '#111';
    const pri = ov.querySelector('#lpe-c1')?.value || '#1E40AF';
    const meta = sections._meta || {};

    let html = '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">';
    html += `<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">`;
    html += meta.styles || `<style>*{box-sizing:border-box;margin:0;padding:0}body{font-family:'Inter',sans-serif;background:${bg};color:${fg};line-height:1.6}a{color:${pri}}img{max-width:100%}</style>`;
    html += '</head><body><div style="max-width:960px;margin:0 auto;">';
    sections.forEach(s => { html += s.html; });
    html += '</div>';
    html += meta.scripts || '';
    html += '</body></html>';
    return html;
}

async function _lpeSave(pageId, isNew, sections, ov, onSaved) {
    const btn = ov.querySelector('#lpe-save');
    btn.disabled = true; btn.textContent = '⏳...';
    const bodyHtml = _lpeBuildHtml(sections, ov);
    const firstH1 = ov.querySelector('.lpe-section-content h1');
    const payload = {
        title: ov.querySelector('#lpe-title').value, slug: ov.querySelector('#lpe-slug').value,
        page_type: ov.querySelector('#lpe-type').value, status: ov.querySelector('#lpe-status').value,
        primary_color: ov.querySelector('#lpe-c1').value, background_color: ov.querySelector('#lpe-c2').value,
        text_color: ov.querySelector('#lpe-c3').value, cta_color: ov.querySelector('#lpe-c4').value,
        meta_title: ov.querySelector('#lpe-meta-t').value, meta_description: ov.querySelector('#lpe-meta-d').value,
        headline: firstH1?.textContent || '', body_html: bodyHtml,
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
