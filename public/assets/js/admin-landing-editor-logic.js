/**
 * glulando.de — Page Builder Logic v4.1
 * FIX: body regex greedy, besseres section splitting
 */

const _LT = {
    hero:         {i:'🏠',l:'Hero'},
    benefits:     {i:'✅',l:'Vorteile'},
    testimonials: {i:'⭐',l:'Testimonials'},
    faq:          {i:'❓',l:'FAQ'},
    cta:          {i:'🎯',l:'CTA'},
    text:         {i:'📝',l:'Text'},
    image:        {i:'🖼',l:'Bild'},
    columns:      {i:'📊',l:'2 Spalten'},
    optin:        {i:'📧',l:'Opt-in'},
};

let _dragI = null;

function _lpeParseHtml(html) {
    if (!html?.trim()) return [_mkSec('hero','<div style="text-align:center;padding:40px 20px"><h1>Deine Headline</h1><p>Subheadline hier</p></div>')];
    try {
        const styles = (html.match(/<style[\s\S]*?<\/style>/gi)||[]).join('\n');
        const scripts = (html.match(/<script[\s\S]*?<\/script>/gi)||[]).join('\n');
        let body = html;
        // Greedy match fuer body
        const bm = html.match(/<body[^>]*>([\s\S]+)<\/body>/i);
        if (bm) body = bm[1];
        body = body.replace(/<style[\s\S]*?<\/style>/gi,'').replace(/<script[\s\S]*?<\/script>/gi,'').trim();
        if (!body) return [_mkSec('hero','<h1>Neue Seite</h1>')];

        const d = document.createElement('div'); d.innerHTML = body;

        // Sammle alle section/header/footer/article-Tags rekursiv
        const sectionTags = d.querySelectorAll('header, section, footer, article');
        
        if (sectionTags.length >= 2) {
            // Nutze die semantischen HTML-Tags als Sektionen
            const secs = [];
            sectionTags.forEach(kid => {
                const tag = kid.tagName.toLowerCase();
                const t = (kid.textContent||'').toLowerCase();
                let type = 'text';
                if (tag==='header') type='hero';
                else if (tag==='footer') type='cta';
                else if (t.includes('faq')||t.includes('fragen')||kid.querySelector('details')) type='faq';
                else if (t.includes('testimonial')||t.includes('sagen')||kid.querySelector('.testimonial,blockquote')) type='testimonials';
                else if (t.includes('vorteil')||t.includes('benefit')||t.includes('warum')) type='benefits';
                else if (kid.querySelector('form,input[type="email"]')) type='optin';
                else if (t.includes('jetzt')||t.includes('starten')||t.includes('herunterladen')) type='cta';
                else if (t.includes('herausforderung')||t.includes('problem')) type='benefits';
                else if (t.includes('transform')) type='text';
                secs.push(_mkSec(type, kid.outerHTML));
            });
            secs._meta = {styles, scripts};
            return secs;
        }

        // Fallback: Drill into wrapper divs
        let r = d, n = 5;
        while (r.children.length === 1 && r.children[0].tagName === 'DIV' && n-- > 0) r = r.children[0];

        const kids = Array.from(r.children);
        if (!kids.length) return [_mkSec('text', body)];

        const secs = [];
        for (const kid of kids) {
            const tag = kid.tagName?.toLowerCase()||'';
            const t = (kid.textContent||'').toLowerCase();
            let type = 'text';
            if (tag==='header' || (secs.length===0 && kid.querySelector('h1'))) type='hero';
            else if (tag==='footer') type='cta';
            else if (t.includes('faq')||t.includes('fragen')||kid.querySelector('details')) type='faq';
            else if (t.includes('testimonial')||t.includes('sagen')||kid.querySelector('.testimonial,blockquote')) type='testimonials';
            else if (t.includes('vorteil')||t.includes('benefit')) type='benefits';
            else if (kid.querySelector('form,input[type="email"]')) type='optin';
            else if (t.includes('jetzt')||t.includes('starten')||t.includes('herunterladen')) type='cta';
            else if (t.includes('herausforderung')||t.includes('problem')) type='benefits';
            secs.push(_mkSec(type, kid.outerHTML));
        }
        secs._meta = {styles, scripts};
        return secs.length ? secs : [_mkSec('text', body)];
    } catch(e) { console.error('Parse error:', e); return [_mkSec('text', html)]; }
}

function _mkSec(type, html) { return {type, html, id:'s'+Math.random().toString(36).substr(2,6)}; }

function _lpeRender(secs) {
    const cv = document.getElementById('lpe-cv'); if(!cv) return;
    cv._s = secs;
    cv.innerHTML = '';

    const topAdd = document.createElement('div');
    topAdd.className = 'ladd';
    topAdd.textContent = '⊕ Sektion oben einfuegen';
    topAdd.onclick = () => _lpePick(0, secs);
    cv.appendChild(topAdd);

    _mkDrop(cv, 0, secs);

    secs.forEach((sec, i) => {
        const info = _LT[sec.type]||_LT.text;
        const el = document.createElement('div');
        el.className = 'ls';
        el.draggable = true;

        el.innerHTML = `<div class="lsb">
            <div style="display:flex;align-items:center;gap:6px">
                <span class="ldg">☰</span>
                <span>${info.i} <strong>${info.l}</strong></span>
                <span style="color:#94A3B8;font-size:10px">Seite: Beide</span>
            </div>
            <div class="lbr">
                <button data-a="dupe" title="Duplizieren">📋</button>
                <button data-a="del" title="Loeschen">🗑</button>
            </div>
        </div>
        <div class="lsc" contenteditable="true">${sec.html}</div>
        <div class="lsf"><button data-a="addel">+ Element</button></div>`;

        const body = el.querySelector('.lsc');
        body.onfocus = () => el.classList.add('active');
        body.onblur = () => { el.classList.remove('active'); secs[i].html = body.innerHTML; };

        el.querySelectorAll('[data-a]').forEach(b => b.onclick = () => {
            const a = b.dataset.a;
            if (a==='dupe') { secs.splice(i+1,0,_mkSec(sec.type,body.innerHTML)); _lpeRender(secs); }
            else if (a==='del') { if(secs.length<=1){Toast.error('Min. 1 Sektion');return;} if(!confirm('Loeschen?'))return; secs.splice(i,1); _lpeRender(secs); }
            else if (a==='addel') { body.innerHTML+='<p><br></p>'; body.focus(); }
        });

        el.ondragstart = e => { _dragI=i; el.classList.add('dragging'); e.dataTransfer.effectAllowed='move'; e.dataTransfer.setData('text/plain',String(i)); };
        el.ondragend = () => { el.classList.remove('dragging'); _dragI=null; cv.querySelectorAll('.ldz').forEach(z=>z.classList.remove('over')); };

        cv.appendChild(el);
        _mkDrop(cv, i+1, secs);
    });

    const add = document.createElement('div');
    add.className = 'ladd';
    add.innerHTML = '+ Neue Sektion hinzufuegen';
    add.onclick = () => _lpePick(secs.length, secs);
    cv.appendChild(add);

    const ft = document.createElement('div');
    ft.style.cssText = 'max-width:780px;margin:16px auto;display:flex;gap:12px;justify-content:center';
    ft.innerHTML = `<button onclick="document.getElementById('lpe-close').click()" style="background:#334155;color:#E2E8F0;border:none;border-radius:8px;padding:10px 24px;cursor:pointer;font-size:13px">← Zurueck zur Seitenuebersicht</button>
        <button onclick="document.getElementById('lpe-save').click()" style="background:#EF4444;color:#fff;border:none;border-radius:8px;padding:10px 24px;cursor:pointer;font-weight:700;font-size:13px">💾 Speichern & Zurueck</button>`;
    cv.appendChild(ft);
}

function _mkDrop(cv, idx, secs) {
    const dz = document.createElement('div');
    dz.className = 'ldz';
    dz.ondragover = e => { e.preventDefault(); e.dataTransfer.dropEffect='move'; dz.classList.add('over'); };
    dz.ondragleave = () => dz.classList.remove('over');
    dz.ondrop = e => {
        e.preventDefault(); dz.classList.remove('over');
        if (_dragI===null) return;
        let from=_dragI, to=idx;
        if (from===to||from+1===to) return;
        cv.querySelectorAll('.lsc').forEach((b,i)=>{if(secs[i])secs[i].html=b.innerHTML;});
        const [m]=secs.splice(from,1);
        if(to>from)to--;
        secs.splice(to,0,m);
        _lpeRender(secs);
    };
    cv.appendChild(dz);
}

function _lpePick(idx, secs) {
    document.getElementById('lpe-pk')?.remove();
    const pk = document.createElement('div');
    pk.id = 'lpe-pk';
    pk.style.cssText = 'position:fixed;inset:0;z-index:10001;background:rgba(0,0,0,.6);display:flex;align-items:center;justify-content:center';
    const defs = {
        hero:'<div style="text-align:center;padding:40px 20px"><h1>Deine Headline hier</h1><p style="opacity:.7">Subheadline</p></div>',
        benefits:'<div style="padding:32px 20px"><h2>Deine Schritte zum Erfolg</h2><div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:16px"><div style="padding:16px;background:#F8FAFC;border-radius:12px"><p>✓ <strong>Klare Zielsetzung</strong> — Lerne praezise Ziele zu setzen.</p></div><div style="padding:16px;background:#F8FAFC;border-radius:12px"><p>✓ <strong>Schnelle Umsetzung</strong> — Sofort loslegen.</p></div><div style="padding:16px;background:#F8FAFC;border-radius:12px"><p>✓ <strong>Nachhaltiger Erfolg</strong> — Langfristige Strategien.</p></div><div style="padding:16px;background:#F8FAFC;border-radius:12px"><p>✓ <strong>Community</strong> — Austausch mit Gleichgesinnten.</p></div></div></div>',
        testimonials:'<div style="padding:32px 20px"><h2>Kundenstimmen</h2><div style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-top:16px"><div style="background:#fff;border:1px solid #E2E8F0;border-radius:12px;padding:20px"><div style="color:#F59E0B;margin-bottom:8px">★★★★★</div><p style="font-style:italic">"Empfehlenswert!"</p><p style="margin-top:12px;font-weight:600;font-size:13px">— Anna M.</p></div><div style="background:#fff;border:1px solid #E2E8F0;border-radius:12px;padding:20px"><div style="color:#F59E0B;margin-bottom:8px">★★★★★</div><p style="font-style:italic">"Top Ergebnis."</p><p style="margin-top:12px;font-weight:600;font-size:13px">— Max K.</p></div><div style="background:#fff;border:1px solid #E2E8F0;border-radius:12px;padding:20px"><div style="color:#F59E0B;margin-bottom:8px">★★★★★</div><p style="font-style:italic">"Klare Empfehlung!"</p><p style="margin-top:12px;font-weight:600;font-size:13px">— Lisa S.</p></div></div></div>',
        faq:'<div style="padding:32px 20px"><h2 style="text-align:center;margin-bottom:24px">Haeufig gestellte Fragen</h2><details style="border:1px solid #E2E8F0;border-radius:8px;padding:14px 18px;margin:6px 0"><summary style="cursor:pointer;font-weight:600">Frage 1?</summary><p style="margin-top:8px;color:#475569">Antwort.</p></details><details style="border:1px solid #E2E8F0;border-radius:8px;padding:14px 18px;margin:6px 0"><summary style="cursor:pointer;font-weight:600">Frage 2?</summary><p style="margin-top:8px;color:#475569">Antwort.</p></details></div>',
        cta:'<div style="text-align:center;padding:40px 20px"><h2>Jetzt starten!</h2><p style="margin:12px 0">Sichere dir dein Angebot.</p><a href="#" style="display:inline-block;background:#1E40AF;color:#fff;padding:14px 36px;border-radius:8px;text-decoration:none;font-weight:700;font-size:16px;margin-top:12px">Jetzt sichern →</a><div style="display:flex;gap:12px;justify-content:center;margin-top:16px;flex-wrap:wrap"><span style="background:#DCFCE7;color:#166534;padding:4px 12px;border-radius:20px;font-size:12px">🔒 DSGVO</span><span style="background:#DBEAFE;color:#1E40AF;padding:4px 12px;border-radius:20px;font-size:12px">⚡ Kein Spam</span></div></div>',
        text:'<div style="padding:24px 20px"><p>Text hier...</p></div>',
        image:'<div style="text-align:center;padding:24px 20px"><img src="https://placehold.co/600x300/1E40AF/white?text=Bild" style="max-width:100%;border-radius:12px"></div>',
        columns:'<div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;padding:32px 20px"><div style="padding:20px;background:#F8FAFC;border-radius:12px"><h3>Links</h3><p>Inhalt</p></div><div style="padding:20px;background:#F8FAFC;border-radius:12px"><h3>Rechts</h3><p>Inhalt</p></div></div>',
        optin:'<div style="text-align:center;padding:32px 20px;background:#F8FAFC;border-radius:16px;margin:16px"><h2>Jetzt eintragen</h2><input type="email" placeholder="Deine E-Mail" style="padding:12px;width:80%;max-width:320px;border:1px solid #CBD5E1;border-radius:8px;margin:8px 0;font-size:16px"><br><button style="background:#1E40AF;color:#fff;padding:12px 32px;border:none;border-radius:8px;font-weight:700;cursor:pointer;margin-top:8px;font-size:16px">Anmelden</button></div>',
    };
    pk.innerHTML = `<div style="background:#1E293B;border-radius:16px;padding:24px;max-width:520px;width:90%">
        <div style="display:flex;justify-content:space-between;margin-bottom:16px"><h3 style="margin:0;color:#E2E8F0">Sektion hinzufuegen</h3>
        <button onclick="this.closest('#lpe-pk').remove()" style="background:none;border:none;color:#94A3B8;font-size:20px;cursor:pointer">&times;</button></div>
        <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px">
        ${Object.entries(_LT).map(([k,v])=>`<button data-t="${k}" style="background:#0F172A;border:1px solid #334155;border-radius:10px;padding:16px 8px;cursor:pointer;text-align:center;color:#E2E8F0;transition:border-color .15s">
            <div style="font-size:24px;margin-bottom:4px">${v.i}</div><div style="font-size:12px">${v.l}</div></button>`).join('')}
        </div></div>`;
    pk.querySelectorAll('[data-t]').forEach(b => {
        b.onmouseenter=()=>b.style.borderColor='#3B82F6'; b.onmouseleave=()=>b.style.borderColor='#334155';
        b.onclick=()=>{secs.splice(idx,0,_mkSec(b.dataset.t,defs[b.dataset.t]||defs.text));_lpeRender(secs);pk.remove();};
    });
    document.body.appendChild(pk);
}

function _lpeBuild(secs, ov) {
    ov.querySelectorAll('.lsc').forEach((c,i)=>{if(secs[i])secs[i].html=c.innerHTML;});
    const bg=ov.querySelector('#lpe-c2')?.value||'#fff',fg=ov.querySelector('#lpe-c3')?.value||'#111',pri=ov.querySelector('#lpe-c1')?.value||'#1E40AF';
    const m=secs._meta||{};
    let h='<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">';
    h+=`<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">`;
    h+=m.styles||`<style>*{box-sizing:border-box;margin:0;padding:0}body{font-family:'Inter',sans-serif;background:${bg};color:${fg};line-height:1.6}a{color:${pri}}img{max-width:100%}h1,h2,h3{color:${fg}}</style>`;
    h+='</head><body><div style="max-width:960px;margin:0 auto">';
    secs.forEach(s=>{h+=s.html;});
    h+='</div>'+(m.scripts||'')+'</body></html>';
    return h;
}

async function _lpeSave(pid,isNew,secs,ov,cb) {
    const btn=ov.querySelector('#lpe-save');btn.disabled=true;btn.textContent='⏳...';
    const html=_lpeBuild(secs,ov);
    const p={title:ov.querySelector('#lpe-title').value,slug:ov.querySelector('#lpe-slug').value,page_type:ov.querySelector('#lpe-type').value,status:ov.querySelector('#lpe-status').value,primary_color:ov.querySelector('#lpe-c1').value,background_color:ov.querySelector('#lpe-c2').value,text_color:ov.querySelector('#lpe-c3').value,cta_color:ov.querySelector('#lpe-c4').value,meta_title:ov.querySelector('#lpe-mt').value,meta_description:ov.querySelector('#lpe-md').value,headline:ov.querySelector('.lsc h1')?.textContent||'',body_html:html};
    try{if(isNew)await API.post('/admin/landing-pages',p);else await API.patch(`/admin/landing-pages/${pid}`,p);Toast.success('Gespeichert!');ov.remove();document.body.style.overflow='';if(cb)cb();}catch(e){Toast.error(e.message||'Fehler');}
    finally{btn.disabled=false;btn.textContent='💾 Speichern & Zurueck';}
}

function _mkSec(type, html) { return {type, html, id:'s'+Math.random().toString(36).substr(2,6)}; }
