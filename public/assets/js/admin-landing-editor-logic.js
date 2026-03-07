/**
 * glulando.de — Page Builder Logic v3.1
 * FIX: secs-Referenz im map(), Parsing-Crash
 */

const _lpeTypes = {
    hero:    {icon:'🏠',label:'Hero',    html:'<div style="text-align:center;padding:48px 20px"><h1 style="font-size:2.2em;margin-bottom:12px">Deine Headline hier</h1><p style="font-size:1.1em;opacity:.7">Beschreibe dein Angebot in einem Satz</p></div>'},
    benefits:{icon:'✅',label:'Vorteile',html:'<div style="padding:32px 20px"><h2>Deine Vorteile</h2><ul><li>Vorteil 1 — Beschreibung</li><li>Vorteil 2 — Beschreibung</li><li>Vorteil 3 — Beschreibung</li></ul></div>'},
    testimonials:{icon:'⭐',label:'Testimonials',html:'<div style="padding:32px 20px;background:#F8FAFC"><h2>Kundenstimmen</h2><blockquote style="border-left:4px solid #3B82F6;padding:16px;margin:12px 0;background:#fff;border-radius:8px">"Absolut empfehlenswert!" — Anna M.</blockquote></div>'},
    faq:     {icon:'❓',label:'FAQ',     html:'<div style="padding:32px 20px"><h2>Haeufig gestellte Fragen</h2><details style="margin:8px 0"><summary style="cursor:pointer;font-weight:600">Frage 1?</summary><p style="padding:8px 0">Antwort.</p></details><details style="margin:8px 0"><summary style="cursor:pointer;font-weight:600">Frage 2?</summary><p style="padding:8px 0">Antwort.</p></details></div>'},
    cta:     {icon:'🎯',label:'CTA',     html:'<div style="text-align:center;padding:48px 20px"><h2>Jetzt starten!</h2><p>Sichere dir dein Angebot.</p><br><a href="#" style="display:inline-block;background:#1E40AF;color:#fff;padding:14px 36px;border-radius:8px;text-decoration:none;font-weight:700;font-size:16px">Jetzt sichern →</a></div>'},
    text:    {icon:'📝',label:'Text',    html:'<div style="padding:24px 20px"><p>Dein Text hier...</p></div>'},
    image:   {icon:'🖼',label:'Bild',    html:'<div style="text-align:center;padding:24px 20px"><img src="https://placehold.co/600x300/1E40AF/white?text=Bild" style="max-width:100%;border-radius:12px"></div>'},
    columns: {icon:'📊',label:'2 Spalten',html:'<div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;padding:32px 20px"><div><h3>Links</h3><p>Inhalt</p></div><div><h3>Rechts</h3><p>Inhalt</p></div></div>'},
    optin:   {icon:'📧',label:'Opt-in',  html:'<div style="text-align:center;padding:32px 20px;background:#F8FAFC;border-radius:16px;margin:16px"><h2>Jetzt eintragen</h2><input type="email" placeholder="Deine E-Mail" style="padding:12px;width:80%;max-width:320px;border:1px solid #CBD5E1;border-radius:8px;margin:8px 0;font-size:16px"><br><button style="background:#1E40AF;color:#fff;padding:12px 32px;border:none;border-radius:8px;font-weight:700;cursor:pointer;margin-top:8px;font-size:16px">Kostenlos anmelden</button></div>'},
};

let _lpeDragIdx = null;

function _lpeParseHtml(html) {
    if (!html?.trim()) return [{type:'hero',html:_lpeTypes.hero.html,id:_lpeId()}];
    try {
        const styles = (html.match(/<style[\s\S]*?<\/style>/gi)||[]).join('\n');
        const scripts = (html.match(/<script[\s\S]*?<\/script>/gi)||[]).join('\n');
        let body = html;
        const bm = html.match(/<body[^>]*>([\s\S]*?)<\/body>/i);
        if (bm) body = bm[1];
        body = body.replace(/<style[\s\S]*?<\/style>/gi,'').replace(/<script[\s\S]*?<\/script>/gi,'').trim();
        if (!body) return [{type:'hero',html:_lpeTypes.hero.html,id:_lpeId()}];

        const wrap = document.createElement('div'); wrap.innerHTML = body;
        let root = wrap;
        // Drill into single wrapper divs
        let safety = 5;
        while (root.children.length === 1 && root.children[0].tagName === 'DIV' && safety-- > 0) root = root.children[0];

        const kids = Array.from(root.children);
        if (!kids.length) return [{type:'text',html:body,id:_lpeId()}];

        const secs = [];
        for (let i = 0; i < kids.length; i++) {
            const kid = kids[i];
            const tag = kid.tagName?.toLowerCase()||'';
            const txt = (kid.textContent||'').toLowerCase();
            let type = 'text';

            if (tag === 'header' || (secs.length === 0 && kid.querySelector('h1'))) type = 'hero';
            else if (tag === 'footer') type = 'cta';
            else if (txt.includes('faq') || txt.includes('fragen') || kid.querySelector('details')) type = 'faq';
            else if (txt.includes('testimonial') || txt.includes('sagen') || kid.querySelector('blockquote,.testimonial')) type = 'testimonials';
            else if (txt.includes('vorteil') || txt.includes('benefit')) type = 'benefits';
            else if (kid.querySelector('form,input[type="email"]')) type = 'optin';
            else if (txt.includes('jetzt') || txt.includes('starten') || txt.includes('herunterladen')) type = 'cta';
            else if (txt.includes('herausforderung') || txt.includes('problem')) type = 'benefits';
            else if (kid.querySelector('img') && !kid.querySelector('h1,h2,h3,p')) type = 'image';

            secs.push({type, html: kid.outerHTML, id: _lpeId()});
        }
        secs._meta = {styles, scripts};
        return secs.length ? secs : [{type:'text',html:body,id:_lpeId()}];
    } catch(e) {
        console.error('_lpeParseHtml error:', e);
        return [{type:'text',html:html,id:_lpeId()}];
    }
}

function _lpeRenderCanvas(sections) {
    const cv = document.getElementById('lpe-canvas'); if(!cv) return;
    cv._sections = sections;
    cv.innerHTML = '';

    _addDrop(cv, 0, sections);

    sections.forEach((sec, i) => {
        const t = _lpeTypes[sec.type]||_lpeTypes.text;
        const el = document.createElement('div');
        el.className = 'lpe-sec';
        el.draggable = true;
        el.dataset.idx = i;

        el.innerHTML = `<div class="lpe-sec-bar">
            <div style="display:flex;align-items:center;gap:6px">
                <span class="lpe-drag">☰</span>
                <span>${t.icon} <strong>${t.label}</strong></span>
                <span style="color:#94A3B8;font-size:10px">Seite: Beide</span>
            </div>
            <div class="lpe-bar-r">
                <button data-a="dupe" title="Duplizieren">📋</button>
                <button data-a="del" title="Loeschen">🗑</button>
            </div>
        </div>
        <div class="lpe-sec-body" contenteditable="true">${sec.html}</div>
        <div class="lpe-sec-ft"><button data-a="addel">+ Element</button></div>`;

        const body = el.querySelector('.lpe-sec-body');
        body.addEventListener('focus', () => el.classList.add('active'));
        body.addEventListener('blur', () => { el.classList.remove('active'); sections[i].html = body.innerHTML; });

        el.querySelectorAll('[data-a]').forEach(btn => btn.addEventListener('click', () => {
            const a = btn.dataset.a;
            if (a==='dupe') { sections.splice(i+1,0,{type:sec.type,html:sec.html,id:_lpeId()}); _lpeRenderCanvas(sections); }
            else if (a==='del') { if(sections.length<=1){Toast.error('Min. 1 Sektion');return;} if(!confirm('Loeschen?'))return; sections.splice(i,1); _lpeRenderCanvas(sections); }
            else if (a==='addel') { body.innerHTML+='<p><br></p>'; body.focus(); }
        }));

        // Drag & Drop
        el.addEventListener('dragstart', e => {
            _lpeDragIdx = i;
            el.classList.add('dragging');
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', String(i));
        });
        el.addEventListener('dragend', () => {
            el.classList.remove('dragging');
            _lpeDragIdx = null;
            cv.querySelectorAll('.lpe-drop-zone').forEach(dz => dz.classList.remove('over'));
        });

        cv.appendChild(el);
        _addDrop(cv, i + 1, sections);
    });

    // Add section button
    const add = document.createElement('div');
    add.className = 'lpe-add';
    add.innerHTML = '+ Neue Sektion hinzufuegen';
    add.onclick = () => _lpeShowPicker(sections.length, sections);
    cv.appendChild(add);

    // Footer
    const ft = document.createElement('div');
    ft.style.cssText = 'max-width:780px;margin:20px auto;display:flex;gap:12px;justify-content:center;';
    ft.innerHTML = `<button onclick="document.getElementById('lpe-close').click()" style="background:#334155;color:#E2E8F0;border:none;border-radius:8px;padding:10px 24px;cursor:pointer;font-size:13px">← Zurueck</button>
        <button onclick="document.getElementById('lpe-save').click()" class="lpe-btn-red" style="padding:10px 24px;font-size:13px">💾 Speichern & Zurueck</button>`;
    cv.appendChild(ft);
}

function _addDrop(cv, targetIdx, sections) {
    const dz = document.createElement('div');
    dz.className = 'lpe-drop-zone';
    dz.addEventListener('dragover', e => { e.preventDefault(); e.dataTransfer.dropEffect='move'; dz.classList.add('over'); });
    dz.addEventListener('dragleave', () => dz.classList.remove('over'));
    dz.addEventListener('drop', e => {
        e.preventDefault(); dz.classList.remove('over');
        if (_lpeDragIdx === null) return;
        const from = _lpeDragIdx;
        let to = targetIdx;
        if (from === to || from + 1 === to) return;
        // Sync content before move
        cv.querySelectorAll('.lpe-sec-body').forEach((b, i) => { if(sections[i]) sections[i].html = b.innerHTML; });
        const [moved] = sections.splice(from, 1);
        if (to > from) to--;
        sections.splice(to, 0, moved);
        _lpeRenderCanvas(sections);
    });
    dz.addEventListener('dblclick', () => _lpeShowPicker(targetIdx, sections));
    cv.appendChild(dz);
}

function _lpeShowPicker(insertIdx, sections) {
    document.getElementById('lpe-picker')?.remove();
    const pk = document.createElement('div');
    pk.id = 'lpe-picker';
    pk.style.cssText = 'position:fixed;inset:0;z-index:10001;background:rgba(0,0,0,.6);display:flex;align-items:center;justify-content:center;';
    pk.innerHTML = `<div style="background:#1E293B;border-radius:16px;padding:24px;max-width:520px;width:90%">
        <div style="display:flex;justify-content:space-between;margin-bottom:16px"><h3 style="margin:0;color:#E2E8F0">Sektion hinzufuegen</h3>
        <button onclick="this.closest('#lpe-picker').remove()" style="background:none;border:none;color:#94A3B8;font-size:20px;cursor:pointer">&times;</button></div>
        <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px">
        ${Object.entries(_lpeTypes).map(([k,v])=>`<button data-t="${k}" style="background:#0F172A;border:1px solid #334155;border-radius:10px;padding:16px 8px;cursor:pointer;text-align:center;color:#E2E8F0;transition:border-color .15s">
            <div style="font-size:24px;margin-bottom:4px">${v.icon}</div><div style="font-size:12px">${v.label}</div></button>`).join('')}
        </div></div>`;
    pk.querySelectorAll('[data-t]').forEach(b => {
        b.onmouseenter = () => b.style.borderColor='#3B82F6';
        b.onmouseleave = () => b.style.borderColor='#334155';
        b.onclick = () => { sections.splice(insertIdx,0,{type:b.dataset.t,html:_lpeTypes[b.dataset.t].html,id:_lpeId()}); _lpeRenderCanvas(sections); pk.remove(); };
    });
    document.body.appendChild(pk);
}

function _lpeBuildHtml(sections, ov) {
    ov.querySelectorAll('.lpe-sec-body').forEach((c,i)=>{if(sections[i])sections[i].html=c.innerHTML;});
    const bg=ov.querySelector('#lpe-c2')?.value||'#fff';
    const fg=ov.querySelector('#lpe-c3')?.value||'#111';
    const pri=ov.querySelector('#lpe-c1')?.value||'#1E40AF';
    const meta = sections._meta||{};

    let h='<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">';
    h+=`<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">`;
    h+=meta.styles||`<style>*{box-sizing:border-box;margin:0;padding:0}body{font-family:'Inter',sans-serif;background:${bg};color:${fg};line-height:1.6}a{color:${pri}}img{max-width:100%}h1,h2,h3{color:${fg}}</style>`;
    h+='</head><body><div style="max-width:960px;margin:0 auto">';
    sections.forEach(s=>{h+=s.html;});
    h+='</div>'+(meta.scripts||'')+'</body></html>';
    return h;
}

async function _lpeSave(pageId,isNew,sections,ov,onSaved) {
    const btn=ov.querySelector('#lpe-save'); btn.disabled=true; btn.textContent='⏳...';
    const bodyHtml=_lpeBuildHtml(sections,ov);
    const payload = {
        title:ov.querySelector('#lpe-title').value, slug:ov.querySelector('#lpe-slug').value,
        page_type:ov.querySelector('#lpe-type').value, status:ov.querySelector('#lpe-status').value,
        primary_color:ov.querySelector('#lpe-c1').value, background_color:ov.querySelector('#lpe-c2').value,
        text_color:ov.querySelector('#lpe-c3').value, cta_color:ov.querySelector('#lpe-c4').value,
        meta_title:ov.querySelector('#lpe-mt').value, meta_description:ov.querySelector('#lpe-md').value,
        headline:ov.querySelector('.lpe-sec-body h1')?.textContent||'',
        body_html:bodyHtml,
    };
    try {
        if(isNew) await API.post('/admin/landing-pages',payload);
        else await API.patch(`/admin/landing-pages/${pageId}`,payload);
        Toast.success('Gespeichert!'); ov.remove(); document.body.style.overflow='';
        if(onSaved)onSaved();
    } catch(e){Toast.error(e.message||'Fehler');}
    finally{btn.disabled=false;btn.textContent='💾 Speichern & Zurueck';}
}

function _lpeId(){return 's'+Math.random().toString(36).substr(2,6);}
