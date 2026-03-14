/**
 * glulando — SmartCRM v2.0 — Kanban + KI-Wizard + Telefonie
 * Drag&Drop Pipeline, Lead-Detail, KI-Empfehlungen, Score-Badges
 */

(function(){
if(typeof Router==='undefined')return;

// Override PageCRM
window.PageCRM = async function(_, el) {
    Layout.setTitle('SmartCRM');
    el.innerHTML = '<div id="crm-root"><div class="skeleton" style="height:500px"></div></div>';

    const [pipeData, statsData, telData] = await Promise.all([
        API.get('/crm/pipeline'),
        API.get('/crm/stats'),
        API.get('/crm/telephony-status').catch(()=>null)
    ]);

    const root = document.getElementById('crm-root');
    if (!pipeData?.pipeline) { root.innerHTML = emptyState(); return; }

    const S = statsData || {};
    const tel = telData || {active:false};
    let activeTab = 0, selectedLead = null, wizOpen = false;
    const allLeads = [];
    Object.values(pipeData.pipeline).forEach(s => s.leads.forEach(l => allLeads.push(l)));

    function render() {
        root.innerHTML = `
        <style>
        .crm-stats{display:flex;gap:8px;margin-bottom:12px;flex-wrap:wrap}
        .crm-stat{flex:1;min-width:100px;background:var(--card-bg,#f8f9fa);border:1px solid var(--border,#e2e8f0);border-radius:10px;padding:10px 14px}
        .crm-stat small{font-size:10px;color:var(--text-muted);text-transform:uppercase;letter-spacing:.5px}
        .crm-stat b{font-size:20px;display:block;margin-top:2px}
        .crm-toolbar{display:flex;gap:6px;margin-bottom:10px;flex-wrap:wrap;align-items:center}
        .crm-btn{padding:7px 14px;font-size:12px;border-radius:8px;border:1px solid var(--border,#e2e8f0);background:var(--card-bg,#fff);cursor:pointer;display:flex;align-items:center;gap:5px;color:var(--text,#1a1a2e);transition:all .15s}
        .crm-btn:hover{background:var(--hover-bg,#f1f5f9);border-color:var(--primary,#3b82f6)}
        .crm-btn-active{background:var(--primary,#3b82f6)!important;color:#fff!important;border-color:var(--primary,#3b82f6)!important}
        .crm-tabs{display:flex;gap:0;border-bottom:1px solid var(--border,#e2e8f0);margin-bottom:12px}
        .crm-tab{padding:8px 16px;font-size:13px;cursor:pointer;border-bottom:2px solid transparent;color:var(--text-muted);background:none;border-top:0;border-left:0;border-right:0}
        .crm-tab.on{color:var(--primary,#3b82f6);border-bottom-color:var(--primary,#3b82f6);font-weight:600}
        .crm-kb{display:flex;gap:10px;overflow-x:auto;padding-bottom:8px;min-height:320px}
        .crm-col{min-width:190px;flex:1;background:var(--card-bg,#f8f9fa);border-radius:12px;padding:8px;display:flex;flex-direction:column}
        .crm-col-h{font-size:11px;font-weight:600;color:var(--text-muted);padding:4px 6px 8px;display:flex;justify-content:space-between;text-transform:uppercase;letter-spacing:.5px}
        .crm-col-h em{font-style:normal;font-weight:500;font-size:10px;background:var(--hover-bg,#e2e8f0);border-radius:10px;padding:1px 8px}
        .crm-cards{display:flex;flex-direction:column;gap:6px;flex:1;min-height:50px;border-radius:8px;transition:background .15s}
        .crm-cards.drag-over{background:rgba(59,130,246,.08)}
        .crm-cd{background:var(--bg,#fff);border:1px solid var(--border,#e2e8f0);border-radius:10px;padding:10px 12px;cursor:grab;transition:all .15s;position:relative}
        .crm-cd:hover{border-color:var(--primary,#3b82f6);box-shadow:0 2px 8px rgba(59,130,246,.1)}
        .crm-cd:active{cursor:grabbing;transform:scale(1.03)}
        .crm-cd.dragging{opacity:.3}
        .crm-cd-top{display:flex;justify-content:space-between;align-items:center}
        .crm-cd-name{font-size:13px;font-weight:600}
        .crm-score{font-size:10px;font-weight:600;padding:2px 7px;border-radius:10px}
        .score-hot{background:#fee2e2;color:#dc2626}.score-warm{background:#fef3c7;color:#d97706}.score-cold{background:#dbeafe;color:#2563eb}
        .crm-cd-meta{font-size:11px;color:var(--text-muted);margin-top:3px}
        .crm-cd-tags{margin-top:5px;display:flex;gap:3px;flex-wrap:wrap}
        .crm-tag{font-size:9px;padding:2px 7px;border-radius:6px;font-weight:600}
        .crm-cd-val{font-size:11px;font-weight:600;color:var(--primary,#3b82f6);margin-top:4px}
        .crm-cd-actions{display:none;margin-top:6px;gap:4px}
        .crm-cd:hover .crm-cd-actions{display:flex}
        .crm-act{font-size:10px;padding:3px 8px;border-radius:6px;border:1px solid var(--border,#e2e8f0);background:var(--bg,#fff);cursor:pointer}
        .crm-act:hover{background:var(--primary,#3b82f6);color:#fff;border-color:var(--primary,#3b82f6)}
        .crm-wiz{background:linear-gradient(135deg,#eff6ff,#f0fdf4);border:1px solid #93c5fd;border-radius:12px;padding:16px;margin-bottom:12px}
        .crm-wiz h3{font-size:14px;font-weight:600;margin-bottom:8px;display:flex;align-items:center;gap:6px}
        .crm-wiz-msg{font-size:12px;line-height:1.6;color:#475569;margin-bottom:10px}
        .crm-wiz-btns{display:flex;gap:6px;flex-wrap:wrap}
        .crm-wiz-btn{padding:5px 11px;font-size:11px;border-radius:8px;border:1px solid #93c5fd;color:#2563eb;background:#eff6ff;cursor:pointer;font-weight:500}
        .crm-wiz-btn:hover{background:#2563eb;color:#fff}
        .crm-detail{background:var(--bg,#fff);border:1px solid var(--border,#e2e8f0);border-radius:12px;padding:16px;margin-bottom:12px}
        .crm-detail h3{font-size:16px;font-weight:600;margin-bottom:12px;display:flex;justify-content:space-between}
        .crm-d-row{display:flex;justify-content:space-between;padding:6px 0;font-size:13px;border-bottom:1px solid var(--border,#e2e8f0)}
        .crm-d-row:last-child{border:0}
        .crm-d-label{color:var(--text-muted)}
        .crm-tl{margin-top:12px;border-top:1px solid var(--border,#e2e8f0);padding-top:10px}
        .crm-tl-i{padding:5px 0 5px 14px;border-left:2px solid var(--border,#e2e8f0);font-size:12px;margin-bottom:4px}
        .crm-tl-d{font-size:10px;color:var(--text-muted)}
        .crm-contact{display:flex;align-items:center;gap:10px;padding:10px 12px;border-bottom:1px solid var(--border,#e2e8f0);cursor:pointer;transition:background .1s}
        .crm-contact:hover{background:var(--hover-bg,#f1f5f9)}
        .crm-avatar{width:36px;height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:600;flex-shrink:0}
        .crm-tel-card{background:var(--card-bg,#f8f9fa);border:1px solid var(--border,#e2e8f0);border-radius:10px;padding:12px;margin-bottom:8px}
        @media(max-width:768px){.crm-kb{flex-direction:column}.crm-col{min-width:100%}.crm-stats{flex-direction:column}}
        </style>
        <div class="crm-stats">
            <div class="crm-stat"><small>Leads</small><b>${S.total||0}</b></div>
            <div class="crm-stat"><small>Pipeline-Wert</small><b>${H.formatEur(S.pipeline_value||0)}</b></div>
            <div class="crm-stat"><small>Conversion</small><b>${S.conversion_rate||0}%</b></div>
            <div class="crm-stat"><small>Gewonnen</small><b style="color:#16a34a">${H.formatEur(S.won_value||0)}</b></div>
        </div>
        <div class="crm-toolbar">
            <button class="crm-btn ${wizOpen?'crm-btn-active':''}" onclick="CRM.toggleWiz()">✦ KI-Wizard</button>
            <button class="crm-btn" onclick="CRM.aiAnalyse()">📊 Pipeline-Analyse</button>
            <button class="crm-btn" onclick="CRM.addLead()">+ Neuer Lead</button>
            <span style="margin-left:auto;font-size:12px;display:flex;align-items:center;gap:5px">
                <span style="width:7px;height:7px;border-radius:50%;background:${tel.active?'#16a34a':'#94a3b8'}"></span>
                KI-Telefonie ${tel.active?'aktiv':'inaktiv'}
            </span>
        </div>
        ${wizOpen ? renderWizard() : ''}
        ${selectedLead ? '' : ''}
        <div class="crm-tabs">
            ${['Pipeline','Kontakte','Telefonie'].map((t,i)=>`<button class="crm-tab ${i===activeTab?'on':''}" onclick="CRM.tab(${i})">${t}</button>`).join('')}
        </div>
        <div id="crm-view"></div>`;
        renderView();
        if(selectedLead) renderDetail();
    }

    function renderView() {
        const v = document.getElementById('crm-view');
        if(!v) return;
        if(activeTab===0) renderPipeline(v);
        else if(activeTab===1) renderContacts(v);
        else renderTelefonie(v);
    }

    function renderPipeline(v) {
        const stages = [
            {k:'new',l:'Neu',color:'#3b82f6'},
            {k:'contacted',l:'Kontaktiert',color:'#8b5cf6'},
            {k:'qualified',l:'Qualifiziert',color:'#f59e0b'},
            {k:'proposal',l:'Angebot',color:'#ec4899'},
            {k:'won',l:'Gewonnen',color:'#16a34a'}
        ];
        v.innerHTML = `<div class="crm-kb">${stages.map(s => {
            const p = pipeData.pipeline[s.k] || {leads:[],count:0,value:0};
            return `<div class="crm-col">
                <div class="crm-col-h"><span style="color:${s.color}">${s.l}</span> <em>${p.count} · ${H.formatEur(p.value)}</em></div>
                <div class="crm-cards" data-stage="${s.k}" ondragover="event.preventDefault();this.classList.add('drag-over')" ondragleave="this.classList.remove('drag-over')" ondrop="CRM.drop(event,'${s.k}')">
                ${p.leads.map(l => renderCard(l)).join('')}
                </div></div>`;
        }).join('')}</div>`;
    }

    function renderCard(l) {
        const sc = l.score>=75?'score-hot':l.score>=45?'score-warm':'score-cold';
        const colors = ['#dbeafe','#dcfce7','#fef3c7','#fce7f3','#f3e8ff','#e0e7ff'];
        const tcolors = ['#1e40af','#166534','#92400e','#9d174d','#6b21a8','#3730a3'];
        return `<div class="crm-cd" draggable="true" ondragstart="CRM.dragStart(event,${l.id})" ondragend="CRM.dragEnd(event)" onclick="CRM.select(${l.id})">
            <div class="crm-cd-top">
                <span class="crm-cd-name">${H.esc(l.name||l.first_name)}</span>
                <span class="crm-score ${sc}">${l.score}</span>
            </div>
            <div class="crm-cd-meta">${H.esc(l.company||l.email)} ${l.next_followup_at?'· ⏰ '+H.ago(l.next_followup_at):''}</div>
            <div class="crm-cd-tags">${(l.tags||[]).map((t,i) => `<span class="crm-tag" style="background:${colors[i%6]};color:${tcolors[i%6]}">${t}</span>`).join('')}</div>
            ${l.value_eur>0?`<div class="crm-cd-val">${H.formatEur(l.value_eur)}</div>`:''}
            <div class="crm-cd-actions">
                <span class="crm-act" onclick="event.stopPropagation();CRM.aiScore(${l.id})">✦ Score</span>
                <span class="crm-act" onclick="event.stopPropagation();CRM.aiEmail(${l.id})">✉ Email</span>
                ${l.phone?`<span class="crm-act" onclick="event.stopPropagation();CRM.scheduleCall(${l.id})">📞 Anruf</span>`:''}
            </div>
        </div>`;
    }

    function renderWizard() {
        const hot = allLeads.filter(l=>l.score>=75&&l.stage!=='won');
        const stale = allLeads.filter(l=>l.stage==='contacted'&&l.score<50);
        const overdue = allLeads.filter(l=>l.next_followup_at&&new Date(l.next_followup_at)<new Date());
        let msg = '';
        if(hot.length) msg += `<b>${hot[0].name}</b> (Score ${hot[0].score}) ist kaufbereit — sofort kontaktieren! `;
        if(stale.length) msg += `${stale.length} Leads stagnieren in "Kontaktiert". `;
        if(overdue.length) msg += `${overdue.length} Follow-ups sind überfällig. `;
        if(!msg) msg = 'Deine Pipeline sieht gut aus! Alle Leads sind auf Kurs.';
        return `<div class="crm-wiz"><h3>✦ KI-Wizard empfiehlt</h3><div class="crm-wiz-msg">${msg}</div><div class="crm-wiz-btns">
            ${hot.length?`<button class="crm-wiz-btn" onclick="CRM.aiEmail(${hot[0].id})">✉ ${hot[0].name} anschreiben</button>`:''}
            ${stale.length?`<button class="crm-wiz-btn" onclick="CRM.aiAnalyse()">📊 Pipeline analysieren</button>`:''}
            ${overdue.length?`<button class="crm-wiz-btn" onclick="CRM.batchFollowup()">⚡ ${overdue.length} Follow-ups</button>`:''}
            <button class="crm-wiz-btn" onclick="CRM.aiAnalyse()">🔄 Scoring aktualisieren</button>
        </div></div>`;
    }

    function renderContacts(v) {
        v.innerHTML = `<input class="form-input" placeholder="Suche nach Name, Email, Firma..." style="margin-bottom:10px" oninput="CRM.filter(this.value)">
        <div id="crm-clist" style="background:var(--bg,#fff);border:1px solid var(--border,#e2e8f0);border-radius:12px;overflow:hidden">
        ${allLeads.map((l,i) => {
            const bg = ['#dbeafe','#dcfce7','#fef3c7','#fce7f3','#f3e8ff'][i%5];
            const tc = ['#1e40af','#166534','#92400e','#9d174d','#6b21a8'][i%5];
            const sc = l.score>=75?'score-hot':l.score>=45?'score-warm':'score-cold';
            return `<div class="crm-contact" onclick="CRM.select(${l.id})" data-s="${(l.name+l.email+(l.company||'')).toLowerCase()}">
                <div class="crm-avatar" style="background:${bg};color:${tc}">${(l.first_name||'?')[0]}${(l.last_name||'')[0]||''}</div>
                <div style="flex:1;min-width:0"><div style="font-weight:600;font-size:13px">${H.esc(l.name)}</div><div style="font-size:11px;color:var(--text-muted)">${H.esc(l.email)} ${l.company?'· '+H.esc(l.company):''}</div></div>
                <div style="text-align:right"><span class="crm-score ${sc}">${l.score}</span><div style="font-size:11px;color:var(--text-muted);margin-top:2px">${H.formatEur(l.value_eur)}</div></div>
            </div>`;
        }).join('')}</div>`;
    }

    function renderTelefonie(v) {
        const callable = allLeads.filter(l=>l.phone&&l.stage!=='won'&&l.stage!=='lost').sort((a,b)=>b.score-a.score);
        v.innerHTML = `<div style="display:flex;gap:8px;margin-bottom:12px;flex-wrap:wrap">
            <button class="crm-btn crm-btn-active" style="font-size:11px"><span style="width:7px;height:7px;border-radius:50%;background:${tel.active?'#16a34a':'#94a3b8'};display:inline-block"></span> ${tel.active?'Aktiv — '+tel.provider:'Nicht konfiguriert'}</button>
            <button class="crm-btn" onclick="Router.navigate('/admin/telephony')">⚙ Telefonie-Einstellungen</button>
        </div>
        ${callable.map(l => {
            const sc = l.score>=75?'score-hot':l.score>=45?'score-warm':'score-cold';
            return `<div class="crm-tel-card"><div style="display:flex;justify-content:space-between;align-items:center">
                <div><b style="font-size:13px">${H.esc(l.name)}</b> <span class="crm-score ${sc}">${l.score}</span></div>
                <span style="font-size:12px;color:var(--text-muted)">${H.esc(l.phone)}</span>
            </div>
            <div style="display:flex;gap:6px;margin-top:8px">
                <span class="crm-act" onclick="CRM.scheduleCall(${l.id})">📞 Anruf planen</span>
                <span class="crm-act" onclick="CRM.aiEmail(${l.id})">✉ Email statt Anruf</span>
            </div></div>`;
        }).join('')}`;
    }

    async function renderDetail() {
        const data = await API.get(`/crm/leads/${selectedLead}`);
        if(!data?.lead) return;
        const l = data.lead; const acts = data.activities||[];
        const icons = {email:'✉',call:'📞',ai_analysis:'✦',note:'📝',meeting:'🤝',task:'☑'};
        const sc = l.score>=75?'score-hot':l.score>=45?'score-warm':'score-cold';
        const detailHtml = `<div class="crm-detail"><h3>${H.esc(l.name)} <span class="crm-score ${sc}" style="font-size:14px">${l.score}</span> <button class="crm-btn" style="font-size:11px" onclick="CRM.closeDetail()">✕</button></h3>
        <div class="crm-d-row"><span class="crm-d-label">Email</span><span style="color:var(--primary)">${H.esc(l.email)}</span></div>
        <div class="crm-d-row"><span class="crm-d-label">Telefon</span><span>${H.esc(l.phone||'-')}</span></div>
        <div class="crm-d-row"><span class="crm-d-label">Firma</span><span>${H.esc(l.company||'-')}</span></div>
        <div class="crm-d-row"><span class="crm-d-label">Quelle</span><span>${l.source}</span></div>
        <div class="crm-d-row"><span class="crm-d-label">Wert</span><span style="font-weight:600">${H.formatEur(l.value_eur)}</span></div>
        <div class="crm-d-row"><span class="crm-d-label">Notizen</span><span>${H.esc(l.notes||'-')}</span></div>
        <div style="display:flex;gap:6px;margin-top:10px;flex-wrap:wrap">
            <button class="crm-btn" onclick="CRM.aiScore(${l.id})">✦ KI-Score</button>
            <button class="crm-btn" onclick="CRM.aiEmail(${l.id})">✉ Email generieren</button>
            ${l.phone?`<button class="crm-btn" onclick="CRM.scheduleCall(${l.id})">📞 Anruf</button>`:''}
            <button class="crm-btn" style="color:#dc2626" onclick="CRM.deleteLead(${l.id})">Löschen</button>
        </div>
        ${acts.length?`<div class="crm-tl"><div style="font-size:12px;font-weight:600;margin-bottom:6px">Aktivitäten</div>${acts.map(a=>`<div class="crm-tl-i"><div class="crm-tl-d">${icons[a.type]||'•'} ${H.ago(a.created_at)} · ${H.esc(a.subject)}</div><div style="font-size:12px;color:var(--text-secondary);margin-top:1px">${H.esc(a.content||'')}</div></div>`).join('')}</div>`:''}
        </div>`;
        const existing = root.querySelector('.crm-detail');
        if(existing) existing.outerHTML = detailHtml;
        else { const tabs = root.querySelector('.crm-tabs'); tabs.insertAdjacentHTML('beforebegin', detailHtml); }
    }

    // Drag & Drop
    let dragId = null;
    window.CRM = {
        dragStart(e, id) { dragId = id; e.target.classList.add('dragging'); e.dataTransfer.effectAllowed='move'; },
        dragEnd(e) { e.target.classList.remove('dragging'); document.querySelectorAll('.drag-over').forEach(el=>el.classList.remove('drag-over')); },
        async drop(e, stage) {
            e.preventDefault();
            e.currentTarget.classList.remove('drag-over');
            if(!dragId) return;
            Toast.info('Lead wird verschoben...');
            const res = await API.patch(`/crm/leads/${dragId}/stage`, {stage});
            if(res) { Toast.success(`Lead nach "${stage}" verschoben`);
                // Update local data
                const lead = allLeads.find(l=>l.id===dragId);
                if(lead) {
                    const oldStage = lead.stage;
                    pipeData.pipeline[oldStage].leads = pipeData.pipeline[oldStage].leads.filter(l=>l.id!==dragId);
                    pipeData.pipeline[oldStage].count--;
                    lead.stage = stage;
                    if(!pipeData.pipeline[stage]) pipeData.pipeline[stage]={leads:[],count:0,value:0};
                    pipeData.pipeline[stage].leads.push(lead);
                    pipeData.pipeline[stage].count++;
                }
                render();
            }
            dragId = null;
        },
        tab(i) { activeTab = i; render(); },
        toggleWiz() { wizOpen = !wizOpen; render(); },
        select(id) { selectedLead = id; renderDetail(); },
        closeDetail() { selectedLead = null; const d = root.querySelector('.crm-detail'); if(d) d.remove(); },
        filter(q) { q = q.toLowerCase(); document.querySelectorAll('.crm-contact').forEach(r => { r.style.display = r.dataset.s.includes(q)?'flex':'none'; }); },
        async aiScore(id) {
            Toast.info('KI berechnet Score...');
            const res = await API.post(`/crm/leads/${id}/ai-score`);
            if(res) { Toast.success(`Score: ${res.score} — ${res.reason||''}`); Router.navigate('/crm'); }
        },
        async aiEmail(id) {
            Toast.info('KI generiert Email...');
            const res = await API.post(`/crm/leads/${id}/ai-email`, {tone:'professionell-freundlich', goal:'Follow-up'});
            if(res?.email) {
                const e = res.email;
                alert(`Betreff: ${e.subject}\n\n${e.body}`);
            }
        },
        async aiAnalyse() {
            Toast.info('KI analysiert Pipeline...');
            const res = await API.post('/crm/ai-analyse');
            if(res?.analysis) {
                const a = res.analysis;
                let msg = a.pipeline_health||'';
                if(a.recommendations) msg += '\n\n' + a.recommendations.join('\n');
                alert('Pipeline-Analyse:\n\n' + msg);
            }
        },
        async addLead() {
            const email = prompt('Lead E-Mail:'); if(!email) return;
            const name = prompt('Name (Vor- Nachname):') || '';
            const parts = name.split(' ');
            const res = await API.post('/crm/leads', {email, first_name: parts[0]||'', last_name: parts.slice(1).join(' ')||'', source:'manual'});
            if(res) { Toast.success('Lead erstellt!'); Router.navigate('/crm'); }
        },
        async deleteLead(id) {
            if(!confirm('Lead wirklich löschen?')) return;
            await API.del(`/crm/leads/${id}`);
            Toast.success('Lead gelöscht'); Router.navigate('/crm');
        },
        async scheduleCall(id) {
            Toast.info('Anruf wird geplant...');
            const res = await API.post(`/crm/leads/${id}/telephony-schedule`, {script_type:'qualification'});
            if(res) Toast.success('KI-Anruf geplant!');
        },
        async batchFollowup() {
            Toast.info('KI generiert Follow-ups...');
            const overdue = allLeads.filter(l=>l.next_followup_at&&new Date(l.next_followup_at)<new Date());
            for(const l of overdue.slice(0,3)) { await API.post(`/crm/leads/${l.id}/ai-email`, {tone:'freundlich',goal:'Follow-up nach Inaktivität'}); }
            Toast.success(`${Math.min(3,overdue.length)} Follow-up Emails generiert!`);
        }
    };

    render();
};

function emptyState() {
    return `<div style="text-align:center;padding:60px 20px"><div style="font-size:48px;margin-bottom:16px">🎯</div><h3 style="font-size:18px;margin-bottom:8px">Dein SmartCRM ist bereit</h3><p style="color:var(--text-muted);margin-bottom:20px">Erstelle deinen ersten Lead und lass die KI deine Pipeline optimieren.</p><button class="btn btn-primary" onclick="CRM.addLead()">+ Ersten Lead erstellen</button></div>`;
}

// Register route if not already there
if(Router.routes['/crm']) Router.routes['/crm'].handler = window.PageCRM;

})();
