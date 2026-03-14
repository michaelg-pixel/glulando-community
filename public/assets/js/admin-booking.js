/**
 * glulando — SmartBooking v2.0 (Calendly-Style)
 * Admin: Slots + Fragen-Editor + Meeting-Typ + Farben
 * Public: Mehrstufiger Buchungsflow mit Vorab-Fragen
 */
const BK_MT={google_meet:'🎥 Google Meet',zoom:'📹 Zoom',phone:'📞 Telefon',in_person:'📍 Vor Ort',custom_link:'🔗 Custom'};
const BK_D={mon:'Mo',tue:'Di',wed:'Mi',thu:'Do',fri:'Fr',sat:'Sa',sun:'So'};
function bkFmt(d){if(!d)return'';const p=d.split('-');return p[2]+'.'+p[1]+'.'+p[0];}
function bkDay(d){const dt=new Date(d+'T12:00:00');return['So','Mo','Di','Mi','Do','Fr','Sa'][dt.getDay()]+' '+dt.getDate()+'.'+(dt.getMonth()+1)+'.';}
function bkBadge(s){const m={confirmed:['#DBEAFE','#1E40AF','Bestätigt'],completed:['#DCFCE7','#166534','Erledigt'],cancelled:['#FEE2E2','#991B1B','Storniert'],no_show:['#FEF3C7','#92400E','No-Show']};const[bg,c,l]=m[s]||['#F3F4F6','#6B7280',s];return`<span style="padding:2px 8px;border-radius:20px;font-size:11px;font-weight:600;background:${bg};color:${c}">${l}</span>`;}

// ══════════════════════════════════════════
// ADMIN: SmartBooking Dashboard
// ══════════════════════════════════════════
Router.add('/admin/booking', async(_,el)=>{
    Layout.setTitle('SmartBooking');
    el.innerHTML=`<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px">
        <div><h1 style="font-size:22px;font-weight:700;margin:0">📅 SmartBooking</h1><p style="color:var(--text-muted);margin:4px 0 0;font-size:13px">Calendly-ähnliche Terminbuchung</p></div>
        <button class="btn btn-primary" id="bk-new">+ Neuer Slot</button></div>
    <div id="bk-stats" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:10px;margin-bottom:20px"></div>
    <div style="display:flex;gap:0;margin-bottom:16px;border-bottom:2px solid var(--border)">
        <button class="bk-tab" data-t="slots" style="padding:8px 20px;border:none;background:none;cursor:pointer;font-weight:600;font-size:14px;border-bottom:2px solid var(--primary,#1E40AF);margin-bottom:-2px;color:var(--primary,#1E40AF)">Buchungsslots</button>
        <button class="bk-tab" data-t="appts" style="padding:8px 20px;border:none;background:none;cursor:pointer;font-weight:500;font-size:14px;border-bottom:2px solid transparent;margin-bottom:-2px;color:var(--text-muted)">Termine</button></div>
    <div id="bk-slots"></div><div id="bk-appts" style="display:none"></div>`;
    el.querySelectorAll('.bk-tab').forEach(t=>t.addEventListener('click',()=>{
        el.querySelectorAll('.bk-tab').forEach(b=>{b.style.fontWeight='500';b.style.color='var(--text-muted)';b.style.borderBottomColor='transparent';});
        t.style.fontWeight='600';t.style.color='var(--primary,#1E40AF)';t.style.borderBottomColor='var(--primary,#1E40AF)';
        document.getElementById('bk-slots').style.display=t.dataset.t==='slots'?'':'none';
        document.getElementById('bk-appts').style.display=t.dataset.t==='appts'?'':'none';
        if(t.dataset.t==='appts')loadAppts();
    }));
    el.querySelector('#bk-new').onclick=()=>showModal();
    API.get('/admin/booking/stats').then(r=>{const d=r?.overview||{};
        document.getElementById('bk-stats').innerHTML=['📊 Gesamt|'+d.total,'📅 Anstehend|'+d.upcoming,'✅ Erledigt|'+d.completed,'❌ Storniert|'+d.cancelled].map((s,i)=>{const[l,v]=s.split('|');const c=['','#2563EB','#059669','#DC2626'][i];
        return`<div style="background:var(--bg-card);border:1px solid var(--border);border-radius:10px;padding:14px;text-align:center"><div style="font-size:22px;font-weight:700;${c?'color:'+c:''}">${v||0}</div><div style="font-size:12px;color:var(--text-muted)">${l}</div></div>`;}).join('');
    });
    let slots=[];
    async function loadSlots(){
        const r=await API.get('/admin/booking/slots');slots=r?.slots||[];const c=document.getElementById('bk-slots');
        if(!slots.length){c.innerHTML='<div style="text-align:center;padding:48px;color:var(--text-muted)"><div style="font-size:48px;margin-bottom:12px">📅</div><h3 style="color:var(--text)">Keine Buchungsslots</h3><p style="margin:8px 0 16px">Erstelle deinen ersten Slot-Typ</p><button class="btn btn-primary" onclick="document.getElementById(\'bk-new\').click()">Ersten Slot erstellen</button></div>';return;}
        c.innerHTML=`<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:14px">${slots.map(s=>{
            const q=s.questions?(typeof s.questions==='string'?JSON.parse(s.questions):s.questions):[];
            const days=(s.available_days||'').split(',').map(d=>BK_D[d]||d).join(' ');
            return`<div style="background:var(--bg-card);border:1px solid var(--border);border-radius:12px;overflow:hidden">
                <div style="height:4px;background:${s.color||'#1E40AF'}"></div><div style="padding:16px">
                <div style="display:flex;justify-content:space-between;align-items:start;margin-bottom:8px">
                    <div><h3 style="font-size:15px;font-weight:600;margin:0;color:var(--text)">${H.esc(s.title)}</h3>
                    ${s.description?`<p style="font-size:12px;color:var(--text-muted);margin:2px 0 0">${H.esc(H.truncate(s.description,50))}</p>`:''}</div>
                    <span style="padding:2px 8px;border-radius:20px;font-size:11px;font-weight:600;background:${s.active?'#DCFCE7;color:#166534':'#FEE2E2;color:#991B1B'}">${s.active?'Aktiv':'Aus'}</span></div>
                <div style="display:flex;flex-wrap:wrap;gap:5px;margin-bottom:10px;font-size:11px;color:var(--text-secondary)">
                    <span style="padding:2px 8px;border-radius:6px;background:var(--bg-input)">⏱ ${s.duration_minutes}m</span>
                    <span style="padding:2px 8px;border-radius:6px;background:var(--bg-input)">${BK_MT[s.meeting_type]||'🎥 Online'}</span>
                    <span style="padding:2px 8px;border-radius:6px;background:var(--bg-input)">${s.is_free?'Kostenlos':parseFloat(s.price_eur||0).toFixed(2)+'€'}</span>
                    ${q.length?`<span style="padding:2px 8px;border-radius:6px;background:#EDE9FE;color:#6D28D9">${q.length} Fragen</span>`:''}</div>
                <div style="font-size:11px;color:var(--text-muted);margin-bottom:10px">🕐 ${(s.available_hours_start||'').slice(0,5)}–${(s.available_hours_end||'').slice(0,5)} · 📆 ${days} · 👥 Max ${s.max_bookings_per_day}/Tag</div>
                <div style="display:flex;gap:6px"><button class="btn btn-sm sc" data-slug="${H.esc(s.booking_page_slug||'')}">🔗 Link</button>
                    <button class="btn btn-sm se" data-id="${s.id}">✏️</button>
                    <button class="btn btn-sm sd" data-id="${s.id}" style="color:#DC2626">🗑️</button></div></div></div>`;}).join('')}</div>`;
        c.querySelectorAll('.sc').forEach(b=>b.onclick=()=>{navigator.clipboard.writeText(location.origin+'/booking/'+b.dataset.slug).then(()=>Toast.success('Buchungslink kopiert!'));});
        c.querySelectorAll('.se').forEach(b=>b.onclick=()=>showModal(slots.find(s=>s.id==b.dataset.id)));
        c.querySelectorAll('.sd').forEach(b=>b.onclick=async()=>{if(!confirm('Slot löschen?'))return;await API.del('/admin/booking/slots/'+b.dataset.id);loadSlots();});
    }
    async function loadAppts(){
        const r=await API.get('/admin/booking/appointments');const appts=r?.appointments||[];const c=document.getElementById('bk-appts');
        if(!appts.length){c.innerHTML='<p style="text-align:center;padding:32px;color:var(--text-muted)">Keine Termine</p>';return;}
        c.innerHTML=`<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;font-size:13px;color:var(--text)">
            <thead><tr style="border-bottom:2px solid var(--border);text-align:left">${['Datum','Zeit','Name','Thema','Meeting','Status',''].map(h=>'<th style="padding:8px 10px;color:var(--text-secondary)">'+h+'</th>').join('')}</tr></thead>
            <tbody>${appts.map(a=>`<tr style="border-bottom:1px solid var(--border)">
                <td style="padding:8px 10px;white-space:nowrap">${bkFmt(a.booked_date)}</td>
                <td style="padding:8px 10px">${(a.booked_time_start||'').slice(0,5)}–${(a.booked_time_end||'').slice(0,5)}</td>
                <td style="padding:8px 10px;font-weight:500">${H.esc(a.booker_name)}</td>
                <td style="padding:8px 10px;color:var(--text-muted);max-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${H.esc(a.topic||'—')}</td>
                <td style="padding:8px 10px">${a.meeting_link?`<a href="${H.esc(a.meeting_link)}" target="_blank" style="color:var(--primary-light);text-decoration:none;font-size:12px">${BK_MT[a.meeting_type]||'🔗 Link'}</a>`:'—'}</td>
                <td style="padding:8px 10px">${bkBadge(a.status)}</td>
                <td style="padding:8px 10px">${a.status==='confirmed'?`<select class="aa" data-id="${a.id}" style="padding:3px 6px;border-radius:6px;border:1px solid var(--border);font-size:12px;background:var(--bg-card);color:var(--text)"><option value="">—</option><option value="completed">✅</option><option value="no_show">👻</option><option value="cancelled">❌</option></select>`:'—'}</td>
            </tr>`).join('')}</tbody></table></div>`;
        c.querySelectorAll('.aa').forEach(s=>s.onchange=async()=>{if(!s.value)return;await API.patch('/admin/booking/appointments/'+s.dataset.id,{status:s.value});Toast.success('Aktualisiert');loadAppts();});
    }
    function showModal(slot=null){
        const ed=!!slot;const q=slot?.questions?(typeof slot.questions==='string'?JSON.parse(slot.questions):slot.questions):[];
        const days=(slot?.available_days||'mon,tue,wed,thu,fri').split(',');let qs=[...q];
        const o=document.createElement('div');o.className='modal-overlay';
        o.innerHTML=`<div class="modal" style="max-width:560px;max-height:90vh;overflow-y:auto">
            <div class="modal-header"><h3>${ed?'Slot bearbeiten':'Neuer Buchungsslot'}</h3><button class="btn btn-ghost btn-sm" id="mc">✕</button></div>
            <div class="modal-body" style="display:flex;flex-direction:column;gap:10px">
                <div style="display:grid;grid-template-columns:1fr 50px;gap:10px;align-items:end">
                    <div><label style="font-size:12px;font-weight:500;display:block;margin-bottom:3px">Titel</label><input id="sf-t" class="form-input" value="${H.esc(slot?.title||'Erstgespräch')}"></div>
                    <div><label style="font-size:12px;font-weight:500;display:block;margin-bottom:3px">Farbe</label><input id="sf-c" type="color" value="${slot?.color||'#1E40AF'}" style="width:100%;height:36px;border:none;cursor:pointer;border-radius:6px"></div></div>
                <div><label style="font-size:12px;font-weight:500;display:block;margin-bottom:3px">Beschreibung</label><textarea id="sf-desc" class="form-textarea" rows="2" placeholder="Worum geht es?">${H.esc(slot?.description||'')}</textarea></div>
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px">${[['Dauer (Min)','sf-dur',slot?.duration_minutes||30],['Puffer (Min)','sf-buf',slot?.buffer_minutes||15],['Max/Tag','sf-max',slot?.max_bookings_per_day||5]].map(([l,id,v])=>`<div><label style="font-size:12px;font-weight:500;display:block;margin-bottom:3px">${l}</label><input id="${id}" type="number" class="form-input" value="${v}" min="1"></div>`).join('')}</div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
                    <div><label style="font-size:12px;font-weight:500;display:block;margin-bottom:3px">Von</label><input id="sf-hs" type="time" class="form-input" value="${(slot?.available_hours_start||'09:00:00').slice(0,5)}"></div>
                    <div><label style="font-size:12px;font-weight:500;display:block;margin-bottom:3px">Bis</label><input id="sf-he" type="time" class="form-input" value="${(slot?.available_hours_end||'18:00:00').slice(0,5)}"></div></div>
                <div><label style="font-size:12px;font-weight:500;display:block;margin-bottom:4px">Tage</label><div style="display:flex;gap:4px;flex-wrap:wrap">${Object.entries(BK_D).map(([k,v])=>`<label style="display:flex;align-items:center;gap:3px;padding:4px 8px;border-radius:6px;border:1px solid var(--border);cursor:pointer;font-size:12px;color:var(--text)"><input type="checkbox" class="sf-d" value="${k}" ${days.includes(k)?'checked':''}> ${v}</label>`).join('')}</div></div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
                    <div><label style="font-size:12px;font-weight:500;display:block;margin-bottom:3px">Meeting-Typ</label><select id="sf-mt" class="form-select">${Object.entries(BK_MT).map(([k,v])=>`<option value="${k}" ${(slot?.meeting_type||'google_meet')===k?'selected':''}>${v}</option>`).join('')}</select></div>
                    <div><label style="font-size:12px;font-weight:500;display:block;margin-bottom:3px">Slug</label><input id="sf-sl" class="form-input" value="${H.esc(slot?.booking_page_slug||'')}" placeholder="auto"></div></div>
                <div id="sf-mw" style="${['google_meet','zoom','custom_link'].includes(slot?.meeting_type||'google_meet')?'':'display:none'}"><label style="font-size:12px;font-weight:500;display:block;margin-bottom:3px">Meeting-URL / Link</label><input id="sf-mu" class="form-input" value="${H.esc(slot?.meeting_url||'')}" placeholder="https://meet.google.com/... oder Zoom"></div>
                <div><label style="font-size:12px;font-weight:500;display:block;margin-bottom:3px">Bild-URL</label><input id="sf-img" class="form-input" value="${H.esc(slot?.cover_image_url||'')}" placeholder="https://... (optional)"></div>
                <div style="display:flex;align-items:center;gap:8px;color:var(--text)"><input type="checkbox" id="sf-fr" ${(slot?.is_free??1)?'checked':''}><label style="font-size:13px">Kostenlos</label>
                    <div id="sf-pw" style="${(slot?.is_free??1)?'display:none':'display:flex;align-items:center;gap:6px;margin-left:auto'}"><input id="sf-pr" type="number" class="form-input" value="${slot?.price_eur||0}" min="0" step="0.01" style="width:90px"> €</div></div>
                <div style="border:1px solid var(--border);border-radius:10px;padding:10px">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px"><label style="font-size:13px;font-weight:600;color:var(--text)">📋 Vorab-Fragen</label><button class="btn btn-sm" id="sf-aq" style="font-size:12px">+ Frage</button></div>
                    <div id="sf-ql">${qs.length?qs.map((f,i)=>`<div class="qrow" style="display:flex;gap:6px;align-items:center;margin-bottom:6px"><input class="form-input qt" value="${H.esc(f.text)}" placeholder="Frage..." style="flex:1;font-size:13px"><select class="form-select qtp" style="width:90px;font-size:12px"><option value="text" ${f.type==='text'?'selected':''}>Text</option><option value="textarea" ${f.type==='textarea'?'selected':''}>Lang</option><option value="select" ${f.type==='select'?'selected':''}>Auswahl</option></select><label style="font-size:11px;white-space:nowrap;display:flex;align-items:center;gap:2px;color:var(--text)"><input type="checkbox" class="qrq" ${f.required?'checked':''}> Pflicht</label><button class="btn btn-sm qr" data-i="${i}" style="color:#DC2626;padding:2px 6px">✕</button></div>`).join(''):'<p style="font-size:12px;color:var(--text-muted);text-align:center;padding:6px">Keine Fragen</p>'}</div></div>
            </div>
            <div class="modal-footer"><button class="btn btn-secondary" id="mx">Abbrechen</button><button class="btn btn-primary" id="ms">${ed?'Speichern':'Erstellen'}</button></div></div>`;
        document.body.appendChild(o);const ql=o.querySelector('#sf-ql');
        o.querySelector('#sf-fr').onchange=e=>o.querySelector('#sf-pw').style.display=e.target.checked?'none':'flex';
        o.querySelector('#sf-mt').onchange=e=>o.querySelector('#sf-mw').style.display=['google_meet','zoom','custom_link'].includes(e.target.value)?'':'none';
        o.querySelector('#sf-aq').onclick=()=>{qs.push({text:'',type:'text',required:false});ql.innerHTML=qs.map((f,i)=>`<div class="qrow" style="display:flex;gap:6px;align-items:center;margin-bottom:6px"><input class="form-input qt" value="${H.esc(f.text)}" placeholder="Frage..." style="flex:1;font-size:13px"><select class="form-select qtp" style="width:90px;font-size:12px"><option value="text" ${f.type==='text'?'selected':''}>Text</option><option value="textarea" ${f.type==='textarea'?'selected':''}>Lang</option><option value="select" ${f.type==='select'?'selected':''}>Auswahl</option></select><label style="font-size:11px;white-space:nowrap;display:flex;align-items:center;gap:2px;color:var(--text)"><input type="checkbox" class="qrq" ${f.required?'checked':''}> Pflicht</label><button class="btn btn-sm qr" data-i="${i}" style="color:#DC2626;padding:2px 6px">✕</button></div>`).join('');};
        ql.addEventListener('click',e=>{if(!e.target.classList.contains('qr'))return;syncQs();qs.splice(+e.target.dataset.i,1);o.querySelector('#sf-aq').click();if(!qs.length)ql.innerHTML='<p style="font-size:12px;color:var(--text-muted);text-align:center;padding:6px">Keine Fragen</p>';});
        function syncQs(){ql.querySelectorAll('.qrow').forEach((r,i)=>{if(qs[i]){qs[i].text=r.querySelector('.qt').value;qs[i].type=r.querySelector('.qtp').value;qs[i].required=r.querySelector('.qrq').checked;}});}
        o.querySelector('#mc').onclick=()=>o.remove();o.querySelector('#mx').onclick=()=>o.remove();o.onclick=e=>{if(e.target===o)o.remove();};
        o.querySelector('#ms').onclick=async()=>{syncQs();
            const body={title:o.querySelector('#sf-t').value,description:o.querySelector('#sf-desc').value,duration_minutes:+o.querySelector('#sf-dur').value,buffer_minutes:+o.querySelector('#sf-buf').value,
                available_hours_start:o.querySelector('#sf-hs').value,available_hours_end:o.querySelector('#sf-he').value,available_days:[...o.querySelectorAll('.sf-d:checked')].map(c=>c.value).join(','),
                max_bookings_per_day:+o.querySelector('#sf-max').value,meeting_type:o.querySelector('#sf-mt').value,meeting_url:o.querySelector('#sf-mu').value,
                color:o.querySelector('#sf-c').value,cover_image_url:o.querySelector('#sf-img').value,is_free:o.querySelector('#sf-fr').checked?1:0,
                price_eur:o.querySelector('#sf-fr').checked?0:+o.querySelector('#sf-pr').value,booking_page_slug:o.querySelector('#sf-sl').value||undefined,
                questions:JSON.stringify(qs.filter(q=>q.text.trim()))};
            if(ed)await API.patch('/admin/booking/slots/'+slot.id,body);else await API.post('/admin/booking/slots',body);
            Toast.success(ed?'Gespeichert':'Slot erstellt');o.remove();loadSlots();};
    }
    loadSlots();
},{auth:true,admin:true});

// ══════════════════════════════════════════
// PUBLIC: Calendly-Style Buchungsseite
// ══════════════════════════════════════════
Router.add('/booking/:slug',async(params,el)=>{
    el.innerHTML='<div style="min-height:100vh;display:flex;align-items:center;justify-content:center;padding:16px"><div style="width:32px;height:32px;border:3px solid #ddd;border-top-color:#1E40AF;border-radius:50%;animation:spin .6s linear infinite"></div></div>';
    try{
        const r=await API.get('/booking/'+params.slug+'/available');const info=r.slot_info;const avail=r.available||[];
        const questions=info.questions||[];const color=info.color||'#1E40AF';
        let selDate=null,selTime=null;
        el.innerHTML=`<div style="max-width:800px;margin:0 auto;padding:20px">
            <div style="display:grid;grid-template-columns:280px 1fr;gap:0;border:1px solid var(--border);border-radius:16px;overflow:hidden;background:var(--bg-card);box-shadow:0 4px 24px rgba(0,0,0,.08)" id="bk-wrap">
                <div style="padding:28px 24px;border-right:1px solid var(--border);background:var(--bg)">
                    ${info.cover_image_url?`<img src="${H.esc(info.cover_image_url)}" style="width:64px;height:64px;border-radius:50%;object-fit:cover;margin-bottom:12px;border:3px solid ${color}">`:`<div style="width:64px;height:64px;border-radius:50%;background:${color};display:flex;align-items:center;justify-content:center;color:#fff;font-size:24px;margin-bottom:12px">📅</div>`}
                    <h1 style="font-size:20px;font-weight:700;margin:0 0 6px;color:var(--text)">${H.esc(info.title)}</h1>
                    ${info.description?`<p style="font-size:13px;color:var(--text-muted);margin:0 0 16px;line-height:1.5">${H.esc(info.description)}</p>`:''}
                    <div style="display:flex;flex-direction:column;gap:8px;font-size:13px;color:var(--text-secondary)">
                        <div style="display:flex;align-items:center;gap:8px"><span>⏱</span> ${info.duration} Minuten</div>
                        <div style="display:flex;align-items:center;gap:8px"><span>${{google_meet:'🎥',zoom:'📹',phone:'📞',in_person:'📍',custom_link:'🔗'}[info.meeting_type]||'🎥'}</span> ${BK_MT[info.meeting_type]||'Online-Meeting'}</div>
                        <div style="display:flex;align-items:center;gap:8px"><span>💰</span> ${info.is_free?'Kostenlos':info.price.toFixed(2)+' €'}</div>
                        <div style="display:flex;align-items:center;gap:8px"><span>🌍</span> ${info.timezone}</div>
                        ${questions.length?`<div style="display:flex;align-items:center;gap:8px"><span>📋</span> ${questions.length} Vorab-Frage${questions.length>1?'n':''}</div>`:''}</div>
                </div>
                <div style="padding:24px;color:var(--text)" id="bk-right">
                    <div id="bk-step1">
                        <h2 style="font-size:16px;font-weight:600;margin:0 0 14px;color:var(--text)">Wähle einen Termin</h2>
                        ${!avail.length?'<p style="color:var(--text-muted);padding:24px 0;text-align:center">Aktuell keine freien Termine verfügbar.</p>':`
                        <div id="bk-dates" style="display:flex;gap:6px;overflow-x:auto;padding-bottom:8px;margin-bottom:14px;-webkit-overflow-scrolling:touch">
                            ${avail.map(d=>`<button class="bk-date" data-date="${d.date}" style="padding:10px 14px;border:2px solid var(--border);border-radius:10px;background:var(--bg-card);cursor:pointer;white-space:nowrap;flex-shrink:0;font-size:13px;font-weight:500;transition:all .15s;color:var(--text)">
                                <div style="font-weight:600">${bkDay(d.date)}</div></button>`).join('')}
                        </div>
                        <div id="bk-times"></div>`}
                    </div>
                    <div id="bk-step2" style="display:none">
                        <button id="bk-back1" style="background:none;border:none;cursor:pointer;font-size:13px;color:var(--primary,#1E40AF);margin-bottom:12px;display:flex;align-items:center;gap:4px">← Zurück</button>
                        <h2 style="font-size:16px;font-weight:600;margin:0 0 4px;color:var(--text)">Deine Details</h2>
                        <p style="font-size:12px;color:var(--text-muted);margin:0 0 14px" id="bk-sel-info"></p>
                        <div style="display:flex;flex-direction:column;gap:10px" id="bk-form">
                            <div><label style="font-size:12px;font-weight:500;display:block;margin-bottom:3px">Name *</label><input id="bk-name" class="form-input" placeholder="Max Mustermann" required></div>
                            <div><label style="font-size:12px;font-weight:500;display:block;margin-bottom:3px">E-Mail *</label><input id="bk-email" type="email" class="form-input" placeholder="max@example.de" required></div>
                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
                                <div><label style="font-size:12px;font-weight:500;display:block;margin-bottom:3px">Telefon</label><input id="bk-phone" type="tel" class="form-input" placeholder="Optional"></div>
                                <div><label style="font-size:12px;font-weight:500;display:block;margin-bottom:3px">Thema</label><input id="bk-topic" class="form-input" placeholder="Worum geht es?"></div></div>
                            <div id="bk-questions"></div>
                            <div><label style="font-size:12px;font-weight:500;display:block;margin-bottom:3px">Nachricht</label><textarea id="bk-notes" class="form-textarea" placeholder="Optional" rows="2"></textarea></div>
                            <button class="btn btn-primary" id="bk-submit" style="width:100%;padding:12px;font-size:15px;border-radius:10px">Termin buchen</button>
                        </div>
                    </div>
                    <div id="bk-step3" style="display:none;text-align:center;padding:24px 0">
                        <div style="width:56px;height:56px;border-radius:50%;background:#DCFCE7;display:flex;align-items:center;justify-content:center;margin:0 auto 14px;font-size:28px">✅</div>
                        <h2 style="font-size:20px;font-weight:700;margin:0 0 6px;color:var(--text)">Termin gebucht!</h2>
                        <p id="bk-confirm" style="color:var(--text-muted);font-size:14px;margin:0 0 16px"></p>
                        <div id="bk-meet-info"></div>
                    </div>
                </div>
            </div>
            <style>#bk-wrap{container-type:inline-size}@container (max-width:500px){#bk-wrap{grid-template-columns:1fr!important}#bk-wrap>div:first-child{border-right:none!important;border-bottom:1px solid var(--border)}}@media(max-width:640px){#bk-wrap{grid-template-columns:1fr!important}#bk-wrap>div:first-child{border-right:none!important;border-bottom:1px solid var(--border)}}</style>
        </div>`;
        // Date click
        el.querySelectorAll('.bk-date').forEach(btn=>btn.addEventListener('click',()=>{
            el.querySelectorAll('.bk-date').forEach(b=>{b.style.borderColor='var(--border)';b.style.background='var(--bg-card)';b.style.color='var(--text)';});
            btn.style.borderColor=color;btn.style.background=color+'15';btn.style.color=color;
            selDate=btn.dataset.date;selTime=null;
            const day=avail.find(d=>d.date===selDate);
            document.getElementById('bk-times').innerHTML=`<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(100px,1fr));gap:6px">${(day?.slots||[]).map(s=>`<button class="bk-time" data-time="${s.start}" style="padding:8px;border:1px solid var(--border);border-radius:8px;background:var(--bg-card);cursor:pointer;font-size:13px;font-weight:500;transition:all .15s;color:var(--text)">${s.start}–${s.end}</button>`).join('')}</div>`;
            document.getElementById('bk-times').querySelectorAll('.bk-time').forEach(tb=>tb.addEventListener('click',()=>{
                document.querySelectorAll('.bk-time').forEach(t=>{t.style.borderColor='var(--border)';t.style.background='var(--bg-card)';t.style.color='var(--text)';});
                tb.style.borderColor=color;tb.style.background=color;tb.style.color='#fff';
                selTime=tb.dataset.time;
                document.getElementById('bk-step1').style.display='none';document.getElementById('bk-step2').style.display='';
                document.getElementById('bk-sel-info').textContent=bkDay(selDate)+' · '+selTime+' Uhr · '+info.duration+' Min.';
                // Render questions
                if(questions.length){document.getElementById('bk-questions').innerHTML=questions.map((q,i)=>`<div><label style="font-size:12px;font-weight:500;display:block;margin-bottom:3px">${H.esc(q.text)} ${q.required?'*':''}</label>${q.type==='textarea'?`<textarea class="form-textarea bk-q" data-i="${i}" rows="2"></textarea>`:`<input class="form-input bk-q" data-i="${i}">`}</div>`).join('');}
            }));
        }));
        // Back button
        el.querySelector('#bk-back1')?.addEventListener('click',()=>{document.getElementById('bk-step1').style.display='';document.getElementById('bk-step2').style.display='none';});
        // Submit
        el.querySelector('#bk-submit')?.addEventListener('click',async()=>{
            const name=el.querySelector('#bk-name').value.trim();const email=el.querySelector('#bk-email').value.trim();
            if(!name||!email){Toast.error('Name und E-Mail sind Pflichtfelder');return;}
            // Collect answers
            const answers={};el.querySelectorAll('.bk-q').forEach(q=>{const qi=questions[+q.dataset.i];if(qi)answers[qi.text]=q.value;if(qi?.required&&!q.value.trim()){Toast.error('Bitte beantworte: '+qi.text);return;}});
            const btn=el.querySelector('#bk-submit');btn.disabled=true;btn.innerHTML='<span style="display:inline-block;width:16px;height:16px;border:2px solid rgba(255,255,255,.3);border-top-color:#fff;border-radius:50%;animation:spin .6s linear infinite;vertical-align:middle"></span> Wird gebucht...';
            const res=await API.post('/booking/'+params.slug+'/book',{name,email,date:selDate,time:selTime,
                phone:el.querySelector('#bk-phone').value.trim()||null,topic:el.querySelector('#bk-topic').value.trim()||null,
                notes:el.querySelector('#bk-notes').value.trim()||null,answers:Object.keys(answers).length?answers:null});
            if(res){
                document.getElementById('bk-step2').style.display='none';document.getElementById('bk-step3').style.display='';
                document.getElementById('bk-confirm').innerHTML=`<strong>${bkDay(selDate)}</strong> um <strong>${res.time||selTime}</strong><br>Bestätigung an <strong>${H.esc(email)}</strong>`;
                if(res.meeting_link){document.getElementById('bk-meet-info').innerHTML=`<a href="${H.esc(res.meeting_link)}" target="_blank" class="btn btn-primary" style="display:inline-flex;align-items:center;gap:8px;padding:10px 24px;border-radius:10px;text-decoration:none">${BK_MT[res.meeting_type]||'🔗 Meeting'} beitreten</a>`;}
            }else{btn.disabled=false;btn.textContent='Termin buchen';}
        });
    }catch(e){el.innerHTML='<div style="text-align:center;padding:48px;color:var(--text-secondary)"><h3 style="color:var(--text)">Buchungsseite nicht gefunden</h3></div>';}
},{auth:false});