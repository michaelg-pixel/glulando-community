/**
 * glulando.de — KI-Content Creator v1.0
 * Zusammenfuehrung von Strategie-Berater + Auto-Pilot in einen Flow.
 * Schritt 1: Setup → Schritt 2: Plan → Schritt 3: Ausfuehren → Schritt 4: Ergebnis
 */

window.KiContentCreator = {
    plan: [], results: [], totalCr: 0,

    pmeta: {
        instagram:{icon:'📸',color:'#E1306C',l:'Instagram'},facebook:{icon:'📘',color:'#1877F2',l:'Facebook'},
        tiktok:{icon:'🎵',color:'#000',l:'TikTok'},youtube:{icon:'▶️',color:'#FF0000',l:'YouTube'},
        linkedin:{icon:'💼',color:'#0A66C2',l:'LinkedIn'},twitter:{icon:'𝕏',color:'#1DA1F2',l:'Twitter/X'},
    },

    open() {
        this.plan=[]; this.results=[]; this.totalCr=0;
        const ov=document.createElement('div'); ov.className='modal-overlay'; ov.id='kic-ov';
        ov.innerHTML=`<div class="modal" style="max-width:580px;width:calc(100% - 24px);margin:12px auto;max-height:92vh;overflow-y:auto;">
            <div class="modal-header flex justify-between items-center">
                <div class="flex items-center gap-2"><div style="width:34px;height:34px;border-radius:50%;background:linear-gradient(135deg,#8B5CF6,#EC4899);display:flex;align-items:center;justify-content:center;font-size:16px;">🚀</div>
                <div><div class="font-semibold" style="font-size:15px;">KI-Content Creator</div><div class="text-xs text-muted" id="kic-step">Schritt 1 von 3</div></div></div>
                <button class="btn btn-ghost" onclick="document.getElementById('kic-ov')?.remove()">\u2715</button>
            </div>
            <div class="modal-body" style="padding:16px;" id="kic-body"></div>
        </div>`;
        document.body.appendChild(ov);
        ov.addEventListener('click',e=>{if(e.target===ov)ov.remove();});
        this.step1();
    },

    step1() {
        document.getElementById('kic-step').textContent='Schritt 1 \u2014 Was soll erstellt werden?';
        const chips=Object.entries(this.pmeta).map(([k,v])=>
            `<button type="button" class="kic-plat" data-p="${k}" data-on="${k==='instagram'?1:0}"
            style="display:inline-flex;align-items:center;gap:5px;padding:7px 12px;border-radius:20px;border:2px solid ${k==='instagram'?v.color:'var(--border)'};
            background:${k==='instagram'?v.color+'14':'transparent'};cursor:pointer;font-size:12px;font-weight:500;color:${k==='instagram'?v.color:'var(--text-secondary)'};">
            ${v.icon} ${v.l}</button>`).join('');

        document.getElementById('kic-body').innerHTML=`
        <div class="form-group"><label class="form-label">Nische / Thema *</label><input class="form-input" id="kic-niche" value="${H.esc(State.webapp?.niche||'')}" placeholder="z.B. Fitness-Coaching f\u00fcr Berufst\u00e4tige"></div>
        <div class="form-group"><label class="form-label">Plattformen</label><div class="flex gap-2 flex-wrap" id="kic-plats">${chips}</div></div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
            <div class="form-group"><label class="form-label">Zeitraum</label><select class="form-select" id="kic-days"><option value="7">1 Woche</option><option value="14" selected>2 Wochen</option><option value="30">1 Monat</option></select></div>
            <div class="form-group"><label class="form-label">Posts/Woche</label><select class="form-select" id="kic-ppw"><option value="3">3</option><option value="5" selected>5</option><option value="7">7 (t\u00e4glich)</option></select></div>
        </div>
        <div class="form-group"><label class="form-label">Ziel</label><select class="form-select" id="kic-goal"><option>Reichweite steigern</option><option>Leads generieren</option><option>Produkt verkaufen</option><option>Community aufbauen</option><option>Expertise zeigen</option></select></div>
        <div class="form-group"><label class="form-label">Stil</label><select class="form-select" id="kic-tone"><option>Professionell & motivierend</option><option>Locker & unterhaltsam</option><option>Pers\u00f6nlich & authentisch</option><option>Energetisch & inspirierend</option></select></div>
        <button class="btn btn-primary w-full" id="kic-go">\uD83E\uDDE0 KI-Plan erstellen lassen</button>`;

        document.querySelectorAll('.kic-plat').forEach(c=>c.onclick=()=>{
            const on=c.dataset.on!=='1';c.dataset.on=on?1:0;const m=this.pmeta[c.dataset.p];
            c.style.borderColor=on?m.color:'var(--border)';c.style.background=on?m.color+'14':'transparent';c.style.color=on?m.color:'var(--text-secondary)';
        });
        document.getElementById('kic-go').onclick=()=>this.createPlan();
    },

    async createPlan() {
        const plats=[...document.querySelectorAll('.kic-plat[data-on="1"]')].map(c=>c.dataset.p);
        if(!plats.length){Toast.error('Mind. 1 Plattform');return;}
        const btn=document.getElementById('kic-go');
        btn.disabled=true;btn.innerHTML='<span class="spinner-sm"></span> KI plant... (15-30s)';

        const res=await API.post('/content-calendar/autopilot/plan',{
            niche:document.getElementById('kic-niche').value||'Online-Business',
            platforms:plats, days:parseInt(document.getElementById('kic-days').value),
            posts_per_week:parseInt(document.getElementById('kic-ppw').value),
            tone:document.getElementById('kic-tone').value,
            goals:document.getElementById('kic-goal').value
        });

        if(!res?.plan?.length){btn.disabled=false;btn.innerHTML='\uD83E\uDDE0 KI-Plan erstellen lassen';Toast.error('Fehler');return;}
        this.plan=res.plan; this.summary=res.summary;
        this.step2();
    },

    async step2() {
        document.getElementById('kic-step').textContent='Schritt 2 \u2014 Plan pr\u00fcfen & starten';
        const s=this.summary;
        const pc=Object.fromEntries(Object.entries(this.pmeta).map(([k,v])=>[k,v.color]));
        const bal=(await API.get('/credits/balance'))?.balance??0;
        const enough=bal>=s.estimated_credits;

        document.getElementById('kic-body').innerHTML=`
        <div style="background:linear-gradient(135deg,rgba(139,92,246,.06),rgba(236,72,153,.06));padding:12px;border-radius:10px;margin-bottom:12px;">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:4px;font-size:13px;">
                <div>\uD83D\uDCC5 ${s.total_posts} Posts</div><div>\uD83D\uDDBC\uFE0F ${s.images} Bilder + \uD83C\uDFAC ${s.videos} Videos</div>
                <div>\uD83D\uDCC6 ${s.date_range}</div><div>\uD83D\uDC8E ~${s.estimated_credits} Credits</div>
            </div>
            <div style="margin-top:8px;padding:6px 10px;border-radius:6px;font-size:13px;background:${enough?'rgba(16,185,129,.08)':'rgba(239,68,68,.08)'};">
                \uD83D\uDCB0 Guthaben: <strong>${bal}</strong> ${enough?'\u2705':'\u274C'}</div>
            ${!enough?`<div style="font-size:12px;color:var(--danger);margin-top:4px;">Credits reichen nicht. <a href="#" onclick="Router.navigate('/admin/credits');document.getElementById('kic-ov')?.remove();" style="color:var(--primary);">Kaufen \u2192</a></div>`:''}
        </div>
        <div style="max-height:260px;overflow-y:auto;border:1px solid var(--border);border-radius:8px;padding:8px;" id="kic-plan">
            ${this.plan.map((item,i)=>`
            <div class="flex gap-2 items-start mb-2 pb-2" style="border-bottom:1px solid var(--border);font-size:13px;">
                <input type="checkbox" checked data-i="${i}" class="kic-chk" style="margin-top:3px;">
                <div style="flex:1;min-width:0;">
                    <div class="font-semibold">${H.esc(item.title)}</div>
                    <div class="flex gap-1 flex-wrap mt-1">
                        <span class="badge" style="background:${pc[item.platform]||'#666'};color:#fff;font-size:10px;">${item.platform}</span>
                        <span class="text-xs text-muted">${item.date}</span>
                        <span class="text-xs">${item.media_type==='video'?'\uD83C\uDFAC 3Cr':'\uD83D\uDDBC\uFE0F 1Cr'}</span>
                    </div>
                </div></div>`).join('')}
        </div>
        <div class="flex gap-2 mt-3">
            <button class="btn btn-ghost flex-1" id="kic-back">\u2190 Zur\u00fcck</button>
            <button class="btn btn-primary flex-1" id="kic-exec" ${!enough?'disabled':''}>\u26A1 Generieren (~${s.estimated_credits} Cr)</button>
        </div>`;
        document.getElementById('kic-back').onclick=()=>this.step1();
        document.getElementById('kic-exec').onclick=()=>this.execute();
    },

    async execute() {
        const sel=[...document.querySelectorAll('.kic-chk:checked')].map(c=>this.plan[+c.dataset.i]).filter(Boolean);
        if(!sel.length){Toast.error('Keine Posts');return;}
        document.getElementById('kic-step').textContent='Schritt 3 \u2014 KI generiert...';
        const total=sel.length; this.results=[];this.totalCr=0;
        const b=document.getElementById('kic-body');
        b.innerHTML=`
        <div class="text-center mb-3"><div style="font-size:32px;">\u26A1</div><p class="text-muted">KI generiert ${total} Posts mit Medien...</p></div>
        <div style="background:var(--bg-secondary);border-radius:8px;padding:10px;">
            <div style="height:6px;background:var(--border);border-radius:3px;overflow:hidden;">
                <div id="kic-bar" style="height:100%;background:linear-gradient(90deg,#8B5CF6,#EC4899);width:0%;transition:width .3s;"></div></div>
            <div class="flex justify-between mt-2" style="font-size:12px;"><span id="kic-stat">0/${total}</span><span id="kic-cr">\uD83D\uDC8E 0 Cr</span></div>
        </div>
        <div id="kic-log" style="max-height:200px;overflow-y:auto;margin-top:8px;font-size:12px;"></div>`;

        for(let i=0;i<sel.length;i++){
            const item=sel[i];
            document.getElementById('kic-bar').style.width=Math.round((i/total)*100)+'%';
            document.getElementById('kic-stat').innerHTML=`${i+1}/${total} \u2014 ${item.media_type==='video'?'\uD83C\uDFAC':'\uD83D\uDDBC\uFE0F'} ${H.esc(H.truncate(item.title,25))}`;
            const res=await API.post('/content-calendar/autopilot/execute-item',{item});
            const log=document.getElementById('kic-log');
            if(res?.id){
                this.totalCr+=(res.credits_used||0);
                this.results.push({...item,id:res.id,media_urls:res.media_urls||[],credits:res.credits_used||0});
                const th=res.media_urls?.length?`<img src="${H.esc(res.media_urls[0])}" style="width:32px;height:32px;border-radius:4px;object-fit:cover;">`:'\u2705';
                log.insertAdjacentHTML('afterbegin',`<div class="flex gap-2 items-center mb-1">${th} <span style="flex:1;">${H.esc(H.truncate(item.title,25))}</span><span class="text-muted">${res.credits_used}Cr</span></div>`);
            } else {
                log.insertAdjacentHTML('afterbegin',`<div class="mb-1">\u274C ${H.esc(H.truncate(item.title,30))}</div>`);
            }
            document.getElementById('kic-cr').innerHTML=`\uD83D\uDC8E ${this.totalCr} Cr`;
        }
        document.getElementById('kic-bar').style.width='100%';
        document.getElementById('kic-stat').innerHTML=`\u2705 ${this.results.length}/${total} fertig`;
        this.step4();
    },

    step4() {
        document.getElementById('kic-step').textContent='\u2705 Fertig!';
        const b=document.getElementById('kic-body');
        const pc=Object.fromEntries(Object.entries(this.pmeta).map(([k,v])=>[k,v.color]));
        const gallery=this.results.map(r=>{
            const url=r.media_urls?.[0]||'';
            const media=url?(r.media_type==='video'?`<video src="${H.esc(url)}" style="width:100%;border-radius:8px;" controls muted playsinline></video>`:`<img src="${H.esc(url)}" style="width:100%;border-radius:8px;">`):'';
            return `<div style="break-inside:avoid;margin-bottom:10px;">${media}
                <div style="padding:3px;"><div class="font-semibold" style="font-size:11px;">${H.esc(H.truncate(r.title,30))}</div>
                <span class="badge" style="background:${pc[r.platform]||'#666'};color:#fff;font-size:9px;">${r.platform}</span>
                ${url?`<a href="${H.esc(url)}" download style="font-size:10px;margin-left:4px;">\u2B07\uFE0F</a>`:''}</div></div>`;
        }).join('');

        b.innerHTML=`
        <div style="background:linear-gradient(135deg,rgba(16,185,129,.08),rgba(37,99,235,.06));padding:12px;border-radius:10px;margin-bottom:12px;">
            <div style="font-size:18px;font-weight:700;">\uD83C\uDF89 ${this.results.length} Posts erstellt!</div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:4px;font-size:13px;margin-top:6px;">
                <div>\uD83D\uDDBC\uFE0F ${this.results.filter(r=>r.media_type!=='video').length} Bilder</div>
                <div>\uD83C\uDFAC ${this.results.filter(r=>r.media_type==='video').length} Videos</div>
                <div>\uD83D\uDC8E ${this.totalCr} Credits</div>
                <div>\uD83D\uDCC5 Im Kalender geplant</div>
            </div>
        </div>
        <div class="flex gap-2 mb-3">
            <button class="btn btn-sm flex-1" id="kic-cal" style="background:var(--primary);color:#fff;">\uD83D\uDCC5 Kalender</button>
            <button class="btn btn-secondary btn-sm flex-1" id="kic-dl">\u2B07\uFE0F Alle laden</button>
        </div>
        <div style="column-count:2;column-gap:8px;max-height:300px;overflow-y:auto;">${gallery}</div>
        <button class="btn btn-ghost w-full mt-3" onclick="document.getElementById('kic-ov')?.remove();window._acfRefresh?.();">Schlie\u00dfen</button>`;

        document.getElementById('kic-cal').onclick=()=>{document.getElementById('kic-ov')?.remove();document.querySelector('.acf-view[data-view="calendar"]')?.click();window._acfRefresh?.();};
        document.getElementById('kic-dl').onclick=()=>{
            const urls=this.results.flatMap(r=>r.media_urls||[]).filter(Boolean);
            urls.forEach((u,i)=>{setTimeout(()=>{const a=document.createElement('a');a.href=u;a.download=u.split('/').pop();document.body.appendChild(a);a.click();a.remove();},i*300);});
            Toast.success(urls.length+' Dateien');
        };
    }
};
