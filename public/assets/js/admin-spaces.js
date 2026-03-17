/**
 * admin-spaces.js — Community Spaces Verwaltung v1.0
 * CRUD + Mitglieder-Management
 */
(function(){
const ICONS = ['💬','🔥','⭐','🎯','💎','🏆','📚','🎓','💡','🚀','🎨','💪','🧠','❤️','👑','🌟'];
const COLORS = ['#6366F1','#EC4899','#10B981','#F59E0B','#EF4444','#8B5CF6','#06B6D4','#F97316'];
const ACCESS = {free:'Kostenlos',paid:'Bezahlt',credits:'Credits',drip:'Drip-Zugang',invite:'Nur Einladung'};
const ABADGE = {free:'badge-success',paid:'badge-warning',credits:'badge-info',drip:'badge-neutral',invite:'badge-neutral'};

window.PageAdminSpaces = async function(_,el){
    Layout.setTitle('Community Spaces');
    el.innerHTML = `<div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">Community Spaces</h1>
        <button class="btn btn-primary" id="add-space-btn">${icon('plus')} Neuer Space</button>
    </div><div id="spaces-list"><div class="skeleton" style="height:200px"></div></div>`;
    if(typeof initAdminTutorialBanner==='function') await initAdminTutorialBanner(el);
    document.getElementById('add-space-btn').onclick = ()=> openModal();
    loadList();
};

async function loadList(){
    const data = await API.get('/admin/spaces');
    const list = document.getElementById('spaces-list');
    const spaces = data?.spaces || [];
    if(!spaces.length){
        list.innerHTML = '<div class="empty-state"><div class="icon">🏠</div><h3>Noch keine Spaces</h3><p class="text-muted">Erstelle deinen ersten Community Space!</p></div>';
        return;
    }
    list.innerHTML = spaces.map(s => `
        <div class="card mb-3 space-card" data-id="${s.id}" style="border-left:4px solid ${H.esc(s.color)}">
            <div class="card-body" style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;">
                <div style="font-size:32px;flex-shrink:0;">${H.esc(s.icon)}</div>
                <div style="flex:1;min-width:150px;">
                    <div class="font-semibold" style="font-size:16px;">${H.esc(s.name)}</div>
                    <div class="text-sm text-muted">${H.truncate(s.description,80)}</div>
                    <div class="flex gap-2 mt-2 flex-wrap">
                        <span class="badge ${ABADGE[s.access_type]||'badge-neutral'}">${ACCESS[s.access_type]||s.access_type}</span>
                        ${s.access_type==='paid'?`<span class="badge badge-warning">${H.formatEur(s.price_eur)}/${s.price_interval==='monthly'?'Mo':'Jahr'}</span>`:''}
                        ${s.access_type==='credits'?`<span class="badge badge-info">${s.credit_cost} Cr${s.credit_interval==='monthly'?'/Mo':''}</span>`:''}
                        ${s.access_type==='drip'?`<span class="badge badge-neutral">ab Tag ${s.drip_days}</span>`:''}
                        ${s.is_archived?'<span class="badge badge-danger">Archiviert</span>':''}
                        <span class="text-sm text-muted">${s.member_count||0} Mitgl.</span>
                        <span class="text-sm text-muted">${s.post_count||0} Posts</span>
                    </div>
                </div>
                <div class="flex gap-2 flex-shrink-0">
                    <button class="btn btn-secondary btn-sm edit-space" data-id="${s.id}" title="Bearbeiten">${icon('settings')}</button>
                    <button class="btn btn-ghost btn-sm del-space" data-id="${s.id}" title="Loeschen" style="color:var(--danger);">${icon('close')}</button>
                </div>
            </div>
        </div>`).join('');

    list.querySelectorAll('.edit-space').forEach(b=> b.onclick = ()=> openModal(spaces.find(s=>s.id==b.dataset.id)));
    list.querySelectorAll('.del-space').forEach(b=> b.onclick = async()=>{
        if(!confirm('Space wirklich loeschen? Alle Mitgliedschaften werden entfernt.')) return;
        await API.del('/admin/spaces/'+b.dataset.id);
        Toast.success('Space geloescht');
        loadList();
    });
}

function openModal(space){
    const isEdit = !!space;
    const s = space || {name:'',description:'',icon:'💬',color:'#6366F1',access_type:'free',price_eur:0,price_interval:'monthly',credit_cost:0,credit_interval:'once',drip_days:0,sort_order:0};

    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.innerHTML = `<div class="modal" style="max-width:520px;max-height:90vh;overflow-y:auto;">
        <div class="modal-header"><h3>${isEdit?'Space bearbeiten':'Neuer Space'}</h3><button class="btn btn-ghost btn-sm modal-close">${icon('close')}</button></div>
        <div class="modal-body">
            <div class="form-group"><label class="form-label">Name</label><input class="form-input" id="sp-name" value="${H.esc(s.name)}" placeholder="z.B. Masterclass"></div>
            <div class="form-group"><label class="form-label">Beschreibung</label><textarea class="form-textarea" id="sp-desc" rows="2" placeholder="Worum geht es?">${H.esc(s.description)}</textarea></div>
            <div class="form-group"><label class="form-label">Icon</label><div class="flex gap-2 flex-wrap" id="sp-icons">${ICONS.map(i=>`<button class="btn btn-ghost btn-sm sp-icon-btn ${i===s.icon?'active':''}" data-icon="${i}" style="font-size:20px;padding:6px;${i===s.icon?'outline:2px solid var(--primary);border-radius:8px;':''}">${i}</button>`).join('')}</div></div>
            <div class="form-group"><label class="form-label">Farbe</label><div class="flex gap-2 flex-wrap" id="sp-colors">${COLORS.map(c=>`<button class="btn btn-ghost btn-sm sp-color-btn" data-color="${c}" style="width:32px;height:32px;border-radius:8px;background:${c};${c===s.color?'outline:3px solid var(--text);outline-offset:2px;':''}"></button>`).join('')}</div></div>
            <div class="form-group"><label class="form-label">Zugangstyp</label><select class="form-input" id="sp-access">${Object.entries(ACCESS).map(([k,v])=>`<option value="${k}" ${k===s.access_type?'selected':''}>${v}</option>`).join('')}</select></div>
            <div id="sp-paid-opts" class="${s.access_type==='paid'?'':'hidden'}">
                <div class="form-row"><div class="form-group"><label class="form-label">Preis (EUR)</label><input class="form-input" id="sp-price" type="number" step="0.01" value="${s.price_eur}"></div>
                <div class="form-group"><label class="form-label">Intervall</label><select class="form-input" id="sp-price-int"><option value="monthly" ${s.price_interval==='monthly'?'selected':''}>Monatlich</option><option value="yearly" ${s.price_interval==='yearly'?'selected':''}>Jaehrlich</option><option value="once" ${s.price_interval==='once'?'selected':''}>Einmalig</option></select></div></div>
            </div>
            <div id="sp-credit-opts" class="${s.access_type==='credits'?'':'hidden'}">
                <div class="form-row"><div class="form-group"><label class="form-label">Credit-Kosten</label><input class="form-input" id="sp-credits" type="number" value="${s.credit_cost}"></div>
                <div class="form-group"><label class="form-label">Intervall</label><select class="form-input" id="sp-credit-int"><option value="once" ${s.credit_interval==='once'?'selected':''}>Einmalig</option><option value="monthly" ${s.credit_interval==='monthly'?'selected':''}>Monatlich</option></select></div></div>
            </div>
            <div id="sp-drip-opts" class="${s.access_type==='drip'?'':'hidden'}">
                <div class="form-group"><label class="form-label">Freischaltung nach X Tagen</label><input class="form-input" id="sp-drip" type="number" value="${s.drip_days}" min="0"></div>
            </div>
            ${isEdit&&s.access_type==='invite'?`<div class="form-group"><label class="form-label">Einladungscode</label><div class="flex gap-2"><input class="form-input" id="sp-invite" value="${H.esc(s.invite_code||'')}" readonly><button class="btn btn-secondary btn-sm" id="sp-regen">Neu</button></div></div>`:''}
            <div class="form-group"><label class="form-label">Sortierung</label><input class="form-input" id="sp-sort" type="number" value="${s.sort_order}" min="0"></div>
        </div>
        <div class="modal-footer"><button class="btn btn-ghost modal-close">Abbrechen</button><button class="btn btn-primary" id="sp-save">${isEdit?'Speichern':'Erstellen'}</button></div>
    </div>`;
    document.body.appendChild(overlay);
    setTimeout(()=>overlay.classList.add('visible'),10);

    let selIcon = s.icon, selColor = s.color;
    overlay.querySelectorAll('.sp-icon-btn').forEach(b=> b.onclick = ()=>{
        overlay.querySelectorAll('.sp-icon-btn').forEach(x=>{x.style.outline='';x.classList.remove('active');});
        b.style.outline='2px solid var(--primary)'; b.style.borderRadius='8px'; b.classList.add('active');
        selIcon = b.dataset.icon;
    });
    overlay.querySelectorAll('.sp-color-btn').forEach(b=> b.onclick = ()=>{
        overlay.querySelectorAll('.sp-color-btn').forEach(x=>x.style.outlineWidth='0');
        b.style.outline='3px solid var(--text)'; b.style.outlineOffset='2px';
        selColor = b.dataset.color;
    });

    const access = overlay.querySelector('#sp-access');
    access.onchange = ()=>{
        overlay.querySelector('#sp-paid-opts').classList.toggle('hidden', access.value!=='paid');
        overlay.querySelector('#sp-credit-opts').classList.toggle('hidden', access.value!=='credits');
        overlay.querySelector('#sp-drip-opts').classList.toggle('hidden', access.value!=='drip');
    };

    overlay.querySelectorAll('.modal-close').forEach(b=> b.onclick = close);
    overlay.addEventListener('click', e=>{ if(e.target===overlay) close(); });

    if(isEdit && overlay.querySelector('#sp-regen')){
        overlay.querySelector('#sp-regen').onclick = async()=>{
            const r = await API.post(`/admin/spaces/${s.id}/regen-invite`);
            if(r?.invite_code){ overlay.querySelector('#sp-invite').value = r.invite_code; Toast.success('Neuer Code!'); }
        };
    }

    overlay.querySelector('#sp-save').onclick = async ()=>{
        const body = {
            name: overlay.querySelector('#sp-name').value.trim(),
            description: overlay.querySelector('#sp-desc').value.trim(),
            icon: selIcon, color: selColor,
            access_type: access.value,
            price_eur: parseFloat(overlay.querySelector('#sp-price')?.value||0),
            price_interval: overlay.querySelector('#sp-price-int')?.value||'monthly',
            credit_cost: parseInt(overlay.querySelector('#sp-credits')?.value||0),
            credit_interval: overlay.querySelector('#sp-credit-int')?.value||'once',
            drip_days: parseInt(overlay.querySelector('#sp-drip')?.value||0),
            sort_order: parseInt(overlay.querySelector('#sp-sort')?.value||0),
        };
        if(!body.name){ Toast.error('Name erforderlich'); return; }
        const res = isEdit ? await API.patch(`/admin/spaces/${s.id}`, body) : await API.post('/admin/spaces', body);
        if(res){ Toast.success(isEdit?'Gespeichert':'Erstellt'); close(); loadList(); }
    };

    function close(){ overlay.classList.remove('visible'); setTimeout(()=>overlay.remove(),300); }
}

Router.add('/admin/spaces', window.PageAdminSpaces, {auth:true, admin:true});
})();
