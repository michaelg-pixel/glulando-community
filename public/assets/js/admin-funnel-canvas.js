/**
 * admin-funnel-canvas.js v1.3
 * v1.3: FIX crash nach Navigation, API response format, null-checks
 */
(function () {
    let funnel = null, steps = [], conns = [];
    let dragStep = null, dragOff = { x: 0, y: 0 };
    let connectFrom = null;
    const GRID = 20, NODE_W = 180, NODE_H = 70;
    const snap = v => Math.round(v / GRID) * GRID;

    const NODE_COLORS = {
        optin:'#8B5CF6',vsl:'#8B5CF6',salespage:'#8B5CF6',thankyou:'#8B5CF6',downsell:'#8B5CF6',
        webinar:'#F97316',course:'#F97316',podcast:'#F97316',
        email_sequence:'#10B981',push:'#10B981',wait:'#10B981',condition:'#10B981',
        checkout:'#EAB308',upsell:'#EAB308',
        phone_call:'#EC4899',call_booking:'#EC4899',sms:'#EC4899',
        note:'#6B7280',tag:'#6B7280',
    };
    const NODE_ICONS = {
        optin:'\uD83D\uDCE7',vsl:'\uD83C\uDFAC',salespage:'\uD83D\uDE80',thankyou:'\uD83C\uDF89',downsell:'\u2198\uFE0F',
        webinar:'\uD83D\uDCFA',course:'\uD83C\uDF93',podcast:'\uD83C\uDF99\uFE0F',
        email_sequence:'\u2709\uFE0F',push:'\uD83D\uDD14',wait:'\u23F1\uFE0F',condition:'\uD83D\uDD00',
        checkout:'\uD83D\uDCB3',upsell:'\uD83D\uDCE6',
        phone_call:'\uD83D\uDCDE',call_booking:'\uD83D\uDCC5',sms:'\uD83D\uDCF1',
        note:'\uD83D\uDCDD',tag:'\uD83C\uDFF7\uFE0F',
    };

    function getMain() { return document.getElementById('page-content') || document.querySelector('.page-content'); }
    function $(id) { return document.getElementById(id); }

    function enterFullscreen() {
        const s=document.querySelector('.sidebar'),t=document.querySelector('.topbar'),m=document.querySelector('.main-content'),p=document.querySelector('.page-content');
        if(s)s.style.display='none';if(t)t.style.display='none';
        if(m){m.style.marginLeft='0';m.style.width='100%';}
        if(p){p.style.padding='0';p.style.maxWidth='none';}
    }
    function exitFullscreen() {
        const s=document.querySelector('.sidebar'),t=document.querySelector('.topbar'),m=document.querySelector('.main-content'),p=document.querySelector('.page-content');
        if(s)s.style.display='';if(t)t.style.display='';
        if(m){m.style.marginLeft='';m.style.width='';}
        if(p){p.style.padding='';p.style.maxWidth='';}
    }

    Router.add('/admin/funnels/:id', async (params) => {
        Layout.setTitle('Funnel Editor');
        enterFullscreen();
        if (Router._funnelCleanup) Router._funnelCleanup();
        Router._funnelCleanup = exitFullscreen;
        window.addEventListener('popstate', function onPop() { exitFullscreen(); window.removeEventListener('popstate', onPop); Router._funnelCleanup = null; }, { once: true });

        const main = getMain();
        if (!main) return;
        main.innerHTML = `<div class="flex flex-col" style="height:100dvh" id="funnel-editor">
            <div id="funnel-toolbar" style="display:flex;align-items:center;gap:8px;padding:8px 12px;border-bottom:1px solid #e2e8f0;background:#fff;flex-shrink:0;flex-wrap:wrap">
                <button id="btn-funnel-back" style="background:none;border:none;color:#64748b;cursor:pointer;font-size:13px">\u2190 Zur\u00fcck</button>
                <h2 id="funnel-title" style="font-size:14px;font-weight:600;flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"></h2>
                <button id="btn-add-step" style="background:#6366f1;color:#fff;border:none;padding:6px 14px;border-radius:8px;font-size:12px;cursor:pointer">+ Node</button>
                <button id="btn-save-pos" style="border:1px solid #e2e8f0;background:#fff;padding:6px 14px;border-radius:8px;font-size:12px;cursor:pointer">Speichern</button>
                <select id="funnel-status" style="border:1px solid #e2e8f0;border-radius:8px;font-size:12px;padding:6px 8px"></select>
            </div>
            <div id="canvas-wrap" style="flex:1;position:relative;overflow:auto;background:#f8fafc;min-height:0">
                <svg id="conn-svg" style="position:absolute;inset:0;width:100%;height:100%;pointer-events:none;z-index:1"></svg>
                <div id="canvas-nodes" style="position:absolute;inset:0;z-index:2"></div>
            </div>
            <div id="mobile-steps" style="display:none"></div>
        </div>`;

        // Bind events BEFORE async load (elements exist now)
        $('btn-funnel-back').onclick = () => { exitFullscreen(); Router._funnelCleanup = null; Router.navigate('/admin/funnels'); };
        $('btn-add-step').onclick = showAddNodeModal;
        $('btn-save-pos').onclick = savePositions;
        $('funnel-status').onchange = updateStatus;

        // Now load data
        const ok = await loadFunnel(params.id);
        if (!ok) { exitFullscreen(); Router._funnelCleanup = null; Router.navigate('/admin/funnels'); }
    });

    async function loadFunnel(id) {
        try {
            const res = await API.get('/admin/funnels/' + id);
            const data = res?.funnel || res?.data?.funnel || res;
            if (!data || !data.id) { Toast.error('Funnel nicht gefunden.'); return false; }
            funnel = data;
            steps = data.steps || [];
            conns = data.connections || [];
            const titleEl = $('funnel-title');
            if (titleEl) titleEl.textContent = funnel.title;
            renderStatusSelect();
            if (window.innerWidth <= 768) renderMobileList(); else renderCanvas();
            return true;
        } catch (e) { Toast.error('Funnel konnte nicht geladen werden.'); return false; }
    }

    function renderStatusSelect() {
        const sel = $('funnel-status'); if (!sel) return;
        sel.innerHTML = '';
        ['draft','active','paused','archived'].forEach(s => {
            const o = document.createElement('option'); o.value = s;
            o.textContent = {draft:'Entwurf',active:'Aktiv',paused:'Pausiert',archived:'Archiviert'}[s];
            if (s === funnel.status) o.selected = true;
            sel.appendChild(o);
        });
    }

    async function updateStatus() {
        const s = $('funnel-status')?.value; if (!s || !funnel) return;
        try { await API.patch('/admin/funnels/' + funnel.id, { status: s }); funnel.status = s; Toast.success('Status aktualisiert.'); }
        catch (e) { Toast.error('Fehler.'); }
    }

    function renderCanvas() {
        const cw=$('canvas-wrap'),ms=$('mobile-steps'),cn=$('canvas-nodes');
        if(cw)cw.style.display='';if(ms)ms.style.display='none';if(!cn)return;
        cn.innerHTML='';
        steps.forEach(s => {
            const col=NODE_COLORS[s.step_type]||'#9CA3AF';
            const node=document.createElement('div');
            node.style.cssText=`position:absolute;left:${s.canvas_x}px;top:${s.canvas_y}px;width:${NODE_W}px;min-height:${NODE_H}px;border:2px solid ${col};border-radius:12px;background:#fff;box-shadow:0 2px 8px rgba(0,0,0,.08);cursor:grab;user-select:none`;
            node.dataset.stepId=s.id;
            node.innerHTML=`<div style="display:flex;align-items:center;gap:6px;padding:8px 10px;border-radius:10px 10px 0 0;background:${col};color:#fff;font-size:12px;font-weight:500">
                <span>${NODE_ICONS[s.step_type]||''}</span><span style="flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${s.step_type}</span>
                <button class="conn-btn" style="background:none;border:none;color:rgba(255,255,255,.7);cursor:pointer;font-size:11px" title="Verbinden">\u27A1\uFE0F</button>
            </div><div style="padding:8px 10px;font-size:12px;font-weight:500;color:#334155;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${H.esc(s.title)}</div>`;

            node.addEventListener('mousedown',e=>startDrag(e,s,node));
            node.addEventListener('touchstart',e=>startDrag(e,s,node),{passive:false});
            node.querySelector('.conn-btn').addEventListener('click',e=>{
                e.stopPropagation();
                if(connectFrom===s.id){connectFrom=null;Toast.info('Abgebrochen.');return;}
                connectFrom=s.id;Toast.info('Klicke auf Ziel-Node...');
            });
            node.addEventListener('click',e=>{
                if(e.target.closest('.conn-btn'))return;
                if(connectFrom&&connectFrom!==s.id){createConnection(connectFrom,s.id);connectFrom=null;return;}
                showStepPanel(s);
            });
            cn.appendChild(node);
        });
        drawConnections();
    }

    function startDrag(e,step,node){
        if(e.target.closest('.conn-btn'))return;e.preventDefault();
        const pt=e.touches?e.touches[0]:e,wrap=$('canvas-wrap');if(!wrap)return;
        const rect=wrap.getBoundingClientRect();
        dragOff={x:pt.clientX-step.canvas_x+wrap.scrollLeft-rect.left,y:pt.clientY-step.canvas_y+wrap.scrollTop-rect.top};
        node.style.zIndex=10;node.style.cursor='grabbing';
        const onMove=ev=>{const p=ev.touches?ev.touches[0]:ev;step.canvas_x=snap(p.clientX-rect.left+wrap.scrollLeft-dragOff.x);step.canvas_y=snap(Math.max(0,p.clientY-rect.top+wrap.scrollTop-dragOff.y));node.style.left=step.canvas_x+'px';node.style.top=step.canvas_y+'px';drawConnections();};
        const onUp=()=>{node.style.zIndex='';node.style.cursor='grab';document.removeEventListener('mousemove',onMove);document.removeEventListener('mouseup',onUp);document.removeEventListener('touchmove',onMove);document.removeEventListener('touchend',onUp);};
        document.addEventListener('mousemove',onMove);document.addEventListener('mouseup',onUp);
        document.addEventListener('touchmove',onMove,{passive:false});document.addEventListener('touchend',onUp);
    }

    function drawConnections(){
        const svg=$('conn-svg');if(!svg)return;
        if(!svg.querySelector('defs')){const d=document.createElementNS('http://www.w3.org/2000/svg','defs');d.innerHTML='<marker id="arrow" viewBox="0 0 10 10" refX="10" refY="5" markerWidth="6" markerHeight="6" orient="auto"><path d="M0,0 L10,5 L0,10 Z" fill="#94A3B8"/></marker>';svg.appendChild(d);}
        svg.querySelectorAll('path,text').forEach(el=>el.remove());
        conns.forEach(c=>{
            const from=steps.find(s=>s.id===c.from_step_id),to=steps.find(s=>s.id===c.to_step_id);
            if(!from||!to)return;
            const x1=from.canvas_x+NODE_W/2,y1=from.canvas_y+NODE_H,x2=to.canvas_x+NODE_W/2,y2=to.canvas_y,midY=(y1+y2)/2;
            const path=document.createElementNS('http://www.w3.org/2000/svg','path');
            path.setAttribute('d',`M${x1},${y1} C${x1},${midY} ${x2},${midY} ${x2},${y2}`);
            path.setAttribute('stroke','#94A3B8');path.setAttribute('stroke-width','2');path.setAttribute('fill','none');path.setAttribute('marker-end','url(#arrow)');
            svg.appendChild(path);
        });
    }

    function renderMobileList(){
        const el=$('mobile-steps'),cw=$('canvas-wrap');if(!el)return;
        el.style.display='block';el.style.cssText='flex:1;overflow-y:auto;padding:16px;display:flex;flex-direction:column;gap:8px';
        if(cw)cw.style.display='none';
        el.innerHTML=steps.length?steps.map(s=>`<div data-sid="${s.id}" style="background:#fff;border-radius:12px;border:1px solid #e2e8f0;padding:12px;display:flex;align-items:center;gap:10px;cursor:pointer">
            <span style="font-size:18px">${NODE_ICONS[s.step_type]||''}</span>
            <div style="flex:1;min-width:0"><div style="font-size:13px;font-weight:500">${H.esc(s.title)}</div><div style="font-size:11px;color:#94a3b8">${s.step_type}</div></div>
        </div>`).join(''):'<p style="text-align:center;color:#94a3b8;padding:32px">Noch keine Steps</p>';
        el.querySelectorAll('[data-sid]').forEach(c=>{c.onclick=()=>{const s=steps.find(x=>x.id==c.dataset.sid);if(s)showStepPanel(s);};});
    }

    function showStepPanel(step){
        $('step-panel')?.remove();
        const p=document.createElement('div');p.id='step-panel';
        p.style.cssText='position:fixed;right:0;top:0;height:100%;width:320px;max-width:100%;background:#fff;box-shadow:-4px 0 20px rgba(0,0,0,.1);z-index:50;overflow-y:auto;border-left:1px solid #e2e8f0';
        p.innerHTML=`<div style="padding:16px;border-bottom:1px solid #e2e8f0;display:flex;align-items:center;justify-content:space-between">
            <h3 style="font-size:14px;font-weight:600">${NODE_ICONS[step.step_type]||''} ${H.esc(step.title)}</h3>
            <button id="close-panel" style="background:none;border:none;font-size:18px;cursor:pointer;color:#94a3b8">\u00d7</button>
        </div>
        <div style="padding:16px;display:flex;flex-direction:column;gap:12px">
            <div><label style="display:block;font-size:12px;font-weight:500;color:#64748b;margin-bottom:4px">Titel</label>
            <input id="panel-title" style="width:100%;border:1px solid #e2e8f0;border-radius:8px;padding:8px 10px;font-size:13px;outline:none" value="${H.esc(step.title)}" /></div>
            <div><label style="display:block;font-size:12px;font-weight:500;color:#64748b;margin-bottom:4px">Typ</label>
            <input style="width:100%;border:1px solid #e2e8f0;border-radius:8px;padding:8px 10px;font-size:13px;background:#f8fafc" value="${step.step_type}" disabled /></div>
            ${step.linked_page_id ? `<a href="/admin/page-builder/${step.linked_page_id}" data-link style="display:block;text-align:center;padding:10px;border-radius:8px;background:#f0f9ff;color:#2563eb;font-size:13px;font-weight:500;text-decoration:none">\u270F\uFE0F Im Page Builder bearbeiten</a>` : ''}
            <button id="btn-save-step" style="width:100%;padding:10px;border-radius:8px;background:#6366f1;color:#fff;border:none;font-size:13px;font-weight:600;cursor:pointer">Speichern</button>
            <button id="btn-delete-step" style="width:100%;padding:10px;border-radius:8px;background:#fff;color:#ef4444;border:1px solid #fecaca;font-size:13px;cursor:pointer">Step l\u00f6schen</button>
        </div>`;
        document.body.appendChild(p);
        p.querySelector('#close-panel').onclick=()=>p.remove();
        p.querySelector('#btn-save-step').onclick=async()=>{
            const t=p.querySelector('#panel-title').value.trim();if(!t)return;
            try{await API.patch('/admin/funnels/'+funnel.id+'/steps/'+step.id,{title:t});step.title=t;renderCanvas();p.remove();Toast.success('Gespeichert.');}catch(e){Toast.error('Fehler.');}
        };
        p.querySelector('#btn-delete-step').onclick=async()=>{
            try{await API.del('/admin/funnels/'+funnel.id+'/steps/'+step.id);steps=steps.filter(s=>s.id!==step.id);conns=conns.filter(c=>c.from_step_id!==step.id&&c.to_step_id!==step.id);renderCanvas();p.remove();Toast.success('Gel\u00f6scht.');}catch(e){Toast.error('Fehler.');}
        };
    }

    function showAddNodeModal(){
        if(!funnel)return;
        const types=[{cat:'Seiten',items:['optin','vsl','salespage','thankyou','downsell']},{cat:'Media',items:['webinar','course']},{cat:'Automation',items:['email_sequence','push','wait','condition']},{cat:'Zahlung',items:['checkout','upsell']},{cat:'Telefonie',items:['phone_call','call_booking','sms']},{cat:'Extras',items:['note','tag']}];
        const ov=document.createElement('div');
        ov.style.cssText='position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:50;display:flex;align-items:center;justify-content:center;padding:16px';
        ov.innerHTML=`<div style="background:#fff;border-radius:16px;max-width:420px;width:100%;max-height:80vh;overflow-y:auto;box-shadow:0 20px 40px rgba(0,0,0,.15)">
            <div style="padding:16px 20px;border-bottom:1px solid #e2e8f0;font-size:14px;font-weight:600">Node hinzuf\u00fcgen</div>
            <div style="padding:16px 20px">${types.map(g=>`<div style="margin-bottom:16px"><div style="font-size:11px;font-weight:600;color:#94a3b8;text-transform:uppercase;letter-spacing:.5px;margin-bottom:8px">${g.cat}</div>
            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px">${g.items.map(t=>`<button data-type="${t}" style="border:1px solid #e2e8f0;border-radius:10px;padding:10px 6px;text-align:center;cursor:pointer;background:#fff;transition:all .15s" onmouseover="this.style.borderColor='#6366f1';this.style.background='#f5f3ff'" onmouseout="this.style.borderColor='#e2e8f0';this.style.background='#fff'">
                <div style="font-size:18px">${NODE_ICONS[t]||''}</div>
                <div style="font-size:10px;color:#475569;margin-top:4px">${t.replace(/_/g,' ')}</div>
            </button>`).join('')}</div></div>`).join('')}</div></div>`;
        ov.addEventListener('click',e=>{if(e.target===ov)ov.remove();});
        ov.querySelectorAll('[data-type]').forEach(btn=>{
            btn.onclick=async()=>{
                const type=btn.dataset.type;
                try{
                    const maxX=steps.reduce((m,s)=>Math.max(m,s.canvas_x),0);
                    const res=await API.post('/admin/funnels/'+funnel.id+'/steps',{title:type.replace(/_/g,' '),step_type:type,canvas_x:maxX+NODE_W+40,canvas_y:80});
                    const id=res?.id||res?.data?.id;
                    if(id){steps.push({id,title:type.replace(/_/g,' '),step_type:type,canvas_x:maxX+NODE_W+40,canvas_y:80,config:{},step_order:steps.length+1,linked_page_id:res?.linked_page_id||res?.data?.linked_page_id||null});renderCanvas();ov.remove();Toast.success('Node hinzugef\u00fcgt.');}
                }catch(e){Toast.error('Fehler.');}
            };
        });
        document.body.appendChild(ov);
    }

    async function createConnection(fromId,toId){
        try{const res=await API.post('/admin/funnels/'+funnel.id+'/connections',{from_step_id:fromId,to_step_id:toId});const id=res?.id||res?.data?.id;conns.push({id,from_step_id:fromId,to_step_id:toId,label:null,condition_type:'default'});drawConnections();Toast.success('Verbunden.');}
        catch(e){Toast.error('Verbindung fehlgeschlagen.');}
    }

    async function savePositions(){
        const positions=steps.map(s=>({id:s.id,x:s.canvas_x,y:s.canvas_y}));
        try{await API.post('/admin/funnels/'+funnel.id+'/steps/positions',{positions});Toast.success('Positionen gespeichert.');}catch(e){Toast.error('Fehler.');}
    }
})();
