/**
 * glulando — Community Post Scheduler v3.1
 * v3.1: Mobile-Optimierung + Drag & Drop + Bild+Video gleichzeitig
 */

Router.add('/admin/community-calendar', async function PageCommunityCalendar(_, el) {
    Layout.setTitle('Post-Kalender');
    const today = new Date();
    let year = today.getFullYear(), month = today.getMonth();
    const hasSR = !!(window.SpeechRecognition || window.webkitSpeechRecognition);
    const userName = State.user?.name||'Admin';
    const userInit = userName[0].toUpperCase();

    if (!document.getElementById('cal-dnd-style')) {
        const st = document.createElement('style'); st.id = 'cal-dnd-style';
        st.textContent = `
.voice-rec-bar{display:flex;align-items:center;gap:10px;padding:10px 14px;border-radius:12px;background:linear-gradient(135deg,rgba(239,68,68,.06),rgba(239,68,68,.12));border:1px solid rgba(239,68,68,.2);margin-top:8px;animation:fadeIn .2s}
.voice-rec-dot{width:10px;height:10px;border-radius:50%;background:#ef4444;animation:voice-blink 1s infinite}
.voice-rec-waves{display:flex;align-items:center;gap:2px;height:20px}
.voice-rec-waves span{width:3px;border-radius:2px;background:rgba(239,68,68,.5);animation:voice-wave .6s ease-in-out infinite}
.voice-rec-waves span:nth-child(1){height:8px}.voice-rec-waves span:nth-child(2){height:14px;animation-delay:.1s}.voice-rec-waves span:nth-child(3){height:20px;animation-delay:.2s}.voice-rec-waves span:nth-child(4){height:12px;animation-delay:.3s}.voice-rec-waves span:nth-child(5){height:16px;animation-delay:.15s}
@keyframes voice-blink{0%,100%{opacity:1}50%{opacity:.3}}
@keyframes voice-wave{0%,100%{transform:scaleY(.4)}50%{transform:scaleY(1)}}
@keyframes fadeIn{from{opacity:0;transform:translateY(-4px)}to{opacity:1;transform:none}}
.cal-day.drag-over{background:rgba(59,130,246,.15)!important;border-color:var(--primary)!important;box-shadow:inset 0 0 0 2px rgba(59,130,246,.3)}
.cal-post[draggable=true]{cursor:grab}.cal-post[draggable=true]:active{cursor:grabbing;opacity:.6}.cal-post.dragging{opacity:.3}
.cal-grid-wrap{display:grid;grid-template-columns:repeat(7,1fr);gap:2px;font-size:13px}
.cal-header-bar{display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;flex-wrap:wrap;gap:8px}
.cal-header-bar h1{margin:0;font-size:24px;font-weight:700}
.cal-header-btns{display:flex;gap:8px;flex-wrap:wrap}
.cal-modal-inner{max-width:520px;width:100%;max-height:90vh;max-height:90dvh;overflow-y:auto;background:var(--bg-card,#fff);border-radius:16px;box-shadow:0 20px 60px rgba(0,0,0,.2)}
.cal-modal-footer{display:flex;justify-content:space-between;align-items:center;margin-top:20px;padding-top:16px;border-top:1px solid var(--border);flex-wrap:wrap;gap:8px}
.cal-modal-footer-right{display:flex;gap:8px;flex-wrap:wrap}
@media(max-width:768px){
  .cal-grid-wrap{gap:1px;font-size:11px}
  .cal-day{min-height:52px!important;padding:3px!important;border-radius:6px!important}
  .cal-day>div:first-child{font-size:11px!important}
  .cal-post{font-size:10px!important;padding:1px 3px!important}
  .cal-header-bar h1{font-size:18px}
  .cal-header-btns .btn{font-size:12px;padding:5px 10px;min-height:32px}
  .cal-header-btns #cal-best-time,.cal-header-btns #cal-ai-settings{display:none}
  #cal-modal-overlay{padding:0!important;align-items:flex-end!important}
  .cal-modal-inner{max-width:100%;max-height:95dvh;border-radius:16px 16px 0 0;box-shadow:0 -10px 40px rgba(0,0,0,.2)}
  .cal-modal-footer{flex-direction:column;gap:10px}
  .cal-modal-footer>div{width:100%;display:flex}
  .cal-modal-footer-right{width:100%}
  .cal-modal-footer-right .btn{flex:1;min-width:0;justify-content:center;font-size:12px;padding:8px 6px}
  .cal-legend{gap:6px!important;font-size:10px!important}
}
@media(max-width:480px){
  .cal-grid-wrap{gap:1px}
  .cal-day{min-height:44px!important;padding:2px!important}
  .cal-post{font-size:9px!important;padding:1px 2px!important;margin-top:1px!important;border-left-width:2px!important}
  .cal-header-btns{width:100%}
  .cal-header-btns #cal-new-post{flex:1}
}`;
        document.head.appendChild(st);
    }

    el.innerHTML = `
    <div class="cal-header-bar">
        <h1>📅 Post-Kalender</h1>
        <div class="cal-header-btns">
            <button class="btn btn-ghost btn-sm" id="cal-best-time">⏰ Beste Zeit</button>
            <button class="btn btn-ghost btn-sm" id="cal-ai-settings">🤖 KI</button>
            <button class="btn btn-primary btn-sm" id="cal-new-post">${icon('plus')} Post planen</button>
        </div>
    </div>
    <div class="card"><div class="card-body" style="padding:12px">
        <div class="flex justify-between items-center mb-3">
            <button class="btn btn-ghost btn-sm" id="cal-prev">←</button>
            <h3 id="cal-title" style="margin:0;font-size:16px"></h3>
            <button class="btn btn-ghost btn-sm" id="cal-next">→</button>
        </div>
        <div id="cal-grid"></div>
        <div class="flex gap-3 mt-3 flex-wrap cal-legend" style="font-size:11px">
            <span>🔵 Geplant</span><span>🟢 Veröffentlicht</span><span>⚪ Entwurf</span><span>🔴 Fehler</span><span>🔁 Wiederkehrend</span>
        </div>
    </div></div>

    <div id="cal-modal-overlay" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:999;align-items:center;justify-content:center;padding:16px;backdrop-filter:blur(4px)">
        <div class="cal-modal-inner">
            <div style="padding:20px 24px 0"><div class="flex justify-between items-center">
                <h3 id="modal-title" style="margin:0;font-size:18px">Post planen</h3>
                <button class="btn btn-ghost btn-sm" id="modal-close-x" style="font-size:18px;width:32px;height:32px;padding:0;border-radius:50%">✕</button>
            </div></div>
            <div style="padding:16px 24px 24px">
                <textarea class="form-textarea" id="modal-content" rows="3" placeholder="Was möchtest du teilen..." style="resize:vertical;border-radius:12px"></textarea>
                <div id="voice-rec-indicator" style="display:none"></div>
                <div class="flex gap-2 mt-3 flex-wrap" style="font-size:13px">
                    ${hasSR?'<button class="btn btn-ghost btn-sm" id="modal-voice-btn" style="border-radius:10px">🎤 Diktieren</button>':''}
                    <label class="btn btn-ghost btn-sm" style="cursor:pointer;border-radius:10px">🖼️ Bild<input type="file" id="modal-image-input" accept="image/*" style="display:none"></label>
                    <label class="btn btn-ghost btn-sm" style="cursor:pointer;border-radius:10px">🎬 Video<input type="file" id="modal-video-input" accept="video/mp4,video/webm,video/quicktime" style="display:none"></label>
                    <button class="btn btn-ghost btn-sm" id="modal-link-content" style="border-radius:10px">📚 Verknüpfen</button>
                </div>
                <div id="modal-image-preview" style="display:none;margin-top:8px;position:relative">
                    <img id="modal-image-el" style="max-height:120px;border-radius:10px;width:100%;object-fit:cover">
                    <button class="btn btn-ghost btn-sm" id="modal-image-remove" style="position:absolute;top:4px;right:4px;background:rgba(0,0,0,.6);color:#fff;border-radius:50%;width:26px;height:26px;padding:0;font-size:13px">✕</button>
                </div>
                <div id="modal-video-preview" style="display:none;margin-top:8px;position:relative">
                    <video id="modal-video-el" style="max-height:120px;border-radius:10px;width:100%;object-fit:cover" controls preload="metadata"></video>
                    <button class="btn btn-ghost btn-sm" id="modal-video-remove" style="position:absolute;top:4px;right:4px;background:rgba(0,0,0,.6);color:#fff;border-radius:50%;width:26px;height:26px;padding:0;font-size:13px">✕</button>
                </div>
                <div id="content-picker" style="display:none;margin-top:10px;border:1px solid var(--border);border-radius:12px;padding:12px;background:var(--bg-hover,#fafafa)">
                    <div class="flex justify-between items-center mb-2"><span class="text-sm font-semibold">Inhalt auswählen</span>
                        <button class="btn btn-ghost btn-sm" id="content-picker-close" style="width:24px;height:24px;padding:0;font-size:14px;border-radius:50%">✕</button></div>
                    <div id="content-picker-list" style="max-height:200px;overflow-y:auto"><div class="text-sm text-muted">Lade...</div></div>
                </div>
                <div id="linked-badge" style="display:none;margin-top:10px;padding:10px 14px;border-radius:10px;background:linear-gradient(135deg,rgba(59,130,246,.08),rgba(139,92,246,.08));border:1px solid rgba(59,130,246,.2);font-size:13px">
                    <div class="flex justify-between items-center"><div><span id="linked-icon"></span> <strong id="linked-name"></strong> <span class="text-muted" id="linked-type-label"></span></div>
                        <button class="btn btn-ghost btn-sm" id="linked-remove" style="width:24px;height:24px;padding:0;font-size:12px;border-radius:50%">✕</button></div>
                </div>
                <div class="flex gap-3 mt-4 flex-wrap">
                    <div style="flex:1;min-width:130px"><label class="text-sm text-muted" style="font-size:12px">Datum</label><input type="date" class="form-input" id="modal-date" style="border-radius:10px"></div>
                    <div style="flex:1;min-width:100px"><label class="text-sm text-muted" style="font-size:12px">Uhrzeit</label><input type="time" class="form-input" id="modal-time" value="09:00" style="border-radius:10px"></div>
                </div>
                <div class="flex gap-3 mt-3 flex-wrap">
                    <div style="flex:1;min-width:130px"><label class="text-sm text-muted" style="font-size:12px">Status</label>
                        <select class="form-input" id="modal-status" style="border-radius:10px"><option value="scheduled">Geplant</option><option value="draft">Entwurf</option></select></div>
                    <div style="flex:1;min-width:130px"><label class="text-sm text-muted" style="font-size:12px">Wiederholung</label>
                        <select class="form-input" id="modal-recurrence" style="border-radius:10px"><option value="none">Einmalig</option><option value="daily">Täglich</option><option value="weekly">Wöchentlich</option><option value="biweekly">Alle 2 Wochen</option><option value="monthly">Monatlich</option></select></div>
                </div>
                <div id="recurrence-end-wrap" style="display:none" class="mt-2"><label class="text-sm text-muted" style="font-size:12px">Wiederholung endet am</label><input type="date" class="form-input" id="modal-recurrence-end" style="border-radius:10px"></div>

                <div id="modal-preview" style="display:none;margin-top:16px">
                    <div class="flex items-center gap-2 mb-2">
                        <span style="font-size:13px;font-weight:600;color:var(--text-muted)">👁️ Feed-Vorschau:</span>
                        <button class="btn btn-ghost btn-sm" id="preview-close" style="width:22px;height:22px;padding:0;font-size:12px;border-radius:50%;margin-left:auto">✕</button>
                    </div>
                    <div style="border:1px solid var(--border);border-radius:12px;overflow:hidden;background:var(--bg-card,#fff);box-shadow:0 1px 3px rgba(0,0,0,.06)">
                        <div style="padding:14px"><div class="flex items-center gap-3 mb-3"><div class="avatar" style="width:36px;height:36px;font-size:14px;flex-shrink:0">${userInit}</div><div><div class="font-semibold" style="font-size:13px">${H.esc(userName)} <span class="badge badge-info" style="font-size:9px">Coach</span></div><div class="text-sm text-muted" style="font-size:11px">Gerade eben</div></div></div>
                            <div id="preview-text" style="white-space:pre-wrap;word-break:break-word;line-height:1.5;font-size:13px"></div></div>
                        <div id="preview-media-wrap" style="display:none"></div>
                        <div style="padding:10px 14px;border-top:1px solid var(--border);display:flex;gap:6px">
                            <span style="font-size:13px;padding:2px 7px;background:var(--bg-hover,#f3f4f6);border-radius:16px">❤️</span>
                            <span style="font-size:13px;padding:2px 7px;background:var(--bg-hover,#f3f4f6);border-radius:16px">🔥</span>
                            <span style="font-size:13px;padding:2px 7px;background:var(--bg-hover,#f3f4f6);border-radius:16px">💡</span>
                            <span style="font-size:13px;padding:2px 7px;background:var(--bg-hover,#f3f4f6);border-radius:16px">👏</span>
                            <span style="font-size:13px;padding:2px 7px;background:var(--bg-hover,#f3f4f6);border-radius:16px">🎯</span>
                        </div>
                    </div>
                </div>

                <div class="cal-modal-footer">
                    <div class="flex gap-2"><button class="btn btn-ghost btn-sm" id="modal-cancel" style="border-radius:10px">Abbrechen</button>
                        <button class="btn btn-ghost btn-sm text-danger" id="modal-delete" style="display:none;border-radius:10px">🗑️</button></div>
                    <div class="cal-modal-footer-right">
                        <button class="btn btn-ghost btn-sm" id="modal-preview-toggle" style="border-radius:10px">👁️</button>
                        <button class="btn btn-ghost btn-sm" id="modal-publish-now" style="display:none;border-radius:10px">🚀</button>
                        <button class="btn btn-ghost btn-sm" id="modal-ai" style="border-radius:10px">✨ KI</button>
                        <button class="btn btn-sm" id="modal-post-now" style="border-radius:10px;background:#22c55e;color:#fff">📤 Posten</button>
                        <button class="btn btn-primary btn-sm" id="modal-save" style="border-radius:10px;min-width:80px">📅 Planen</button>
                    </div>
                </div>
            </div>
        </div>
    </div>`;

    let calData={},editId=null,videoUrl=null,imageUrl=null,linkedContent=null,contentItems=null,dragPostId=null,dragFromDate=null;
    const MONTHS=['Januar','Februar','März','April','Mai','Juni','Juli','August','September','Oktober','November','Dezember'];
    const DAYS=['Mo','Di','Mi','Do','Fr','Sa','So'];
    const sC={scheduled:'var(--primary)',published:'#22c55e',draft:'#9ca3af',failed:'#ef4444'};
    const typeIcons={course:'🎓',webinar:'🎙️',vsl:'🎬',coaching:'👥'};
    const typeLabels={course:'Videokurs',webinar:'Webinar',vsl:'VSL',coaching:'Group Coaching'};

    function renderPreviewText(text){
        if(!text)return'<span class="text-muted" style="font-style:italic">Noch kein Text...</span>';
        let s=H.esc(text);s=s.replace(/#(\w{2,30})/g,'<span style="color:var(--primary);font-weight:600">#$1</span>');s=s.replace(/@(\w{2,30})/g,'<span style="color:var(--primary);font-weight:600">@$1</span>');return s;
    }
    function updatePreview(){
        const p=el.querySelector('#modal-preview');if(p.style.display==='none')return;
        el.querySelector('#preview-text').innerHTML=renderPreviewText(el.querySelector('#modal-content').value);
        const mw=el.querySelector('#preview-media-wrap');let html='';
        if(imageUrl)html+=`<img src="${imageUrl}" style="width:100%;max-height:220px;object-fit:contain">`;
        if(videoUrl)html+=`<video src="${videoUrl}" style="width:100%;max-height:220px;object-fit:contain;background:#000" controls playsinline preload="metadata"></video>`;
        if(html){mw.style.display='block';mw.innerHTML=html;}else{mw.style.display='none';mw.innerHTML='';}
    }

    function toArr(res, key){const a=res?.[key];return Array.isArray(a)?a:Array.isArray(res?.data)?res.data:Array.isArray(res)?res:[];}
    async function loadContentItems(){
        if(contentItems)return contentItems;
        const [cRes,wRes,vRes,gRes]=await Promise.all([API.get('/admin/courses').catch(()=>null),API.get('/admin/webinars').catch(()=>null),API.get('/admin/vsls').catch(()=>null),API.get('/admin/group-coaching').catch(()=>null)]);
        contentItems=[];
        toArr(cRes,'courses').forEach(c=>contentItems.push({id:c.id,type:'course',name:c.title||'Kurs'}));
        toArr(wRes,'webinars').forEach(w=>contentItems.push({id:w.id,type:'webinar',name:w.title||'Webinar'}));
        toArr(vRes,'vsls').forEach(v=>contentItems.push({id:v.id,type:'vsl',name:v.title||'VSL'}));
        toArr(gRes,'rooms').forEach(g=>contentItems.push({id:g.id,type:'coaching',name:g.title||'Coaching'}));
        return contentItems;
    }
    function renderLinkedBadge(){const b=el.querySelector('#linked-badge');if(!linkedContent){b.style.display='none';return;}b.style.display='block';el.querySelector('#linked-icon').textContent=typeIcons[linkedContent.type]||'📄';el.querySelector('#linked-name').textContent=linkedContent.name;el.querySelector('#linked-type-label').textContent=`(${typeLabels[linkedContent.type]||linkedContent.type})`;}
    el.querySelector('#linked-remove').onclick=()=>{linkedContent=null;renderLinkedBadge();};
    el.querySelector('#modal-link-content').onclick=async()=>{
        const picker=el.querySelector('#content-picker');if(picker.style.display!=='none'){picker.style.display='none';return;}
        picker.style.display='block';const list=el.querySelector('#content-picker-list');list.innerHTML='<div class="text-sm text-muted">Lade...</div>';
        contentItems=null;const items=await loadContentItems();
        if(!items.length){list.innerHTML='<div class="text-sm text-muted">Noch keine Inhalte.</div>';return;}
        list.innerHTML=items.map((it,i)=>`<div class="content-pick-item" data-idx="${i}" style="padding:8px 10px;border-radius:8px;cursor:pointer;display:flex;align-items:center;gap:8px;margin-bottom:2px" onmouseover="this.style.background='var(--bg-hover,#f3f4f6)'" onmouseout="this.style.background=''"><span style="font-size:18px">${typeIcons[it.type]||'📄'}</span><div><div style="font-size:13px;font-weight:600">${H.esc(it.name)}</div><div class="text-muted" style="font-size:11px">${typeLabels[it.type]}</div></div></div>`).join('');
        list.querySelectorAll('.content-pick-item').forEach(item=>item.onclick=()=>{linkedContent=items[+item.dataset.idx];renderLinkedBadge();picker.style.display='none';});
    };
    el.querySelector('#content-picker-close').onclick=()=>el.querySelector('#content-picker').style.display='none';

    if(hasSR){
        const SRClass=window.SpeechRecognition||window.webkitSpeechRecognition;let vrec=null,vListening=false,vTimer=null,vSeconds=0,vInterval=null;
        const vBtn=el.querySelector('#modal-voice-btn'),vTa=el.querySelector('#modal-content'),vInd=el.querySelector('#voice-rec-indicator');
        function showRecBar(){vSeconds=0;vInd.innerHTML=`<div class="voice-rec-bar"><div class="voice-rec-dot"></div><div class="voice-rec-waves"><span></span><span></span><span></span><span></span><span></span></div><span class="text-sm" id="voice-timer" style="font-variant-numeric:tabular-nums;min-width:36px">0:00</span><span class="text-sm text-muted" style="flex:1">Aufnahme...</span><button class="btn btn-sm" id="voice-stop-btn" style="background:rgba(239,68,68,.15);color:#ef4444;border-radius:10px;font-size:12px">⏹ Stopp</button></div>`;vInd.style.display='block';el.querySelector('#voice-stop-btn').onclick=stopVoice;vInterval=setInterval(()=>{vSeconds++;el.querySelector('#voice-timer').textContent=`${Math.floor(vSeconds/60)}:${String(vSeconds%60).padStart(2,'0')}`;},1000);}
        function hideRecBar(){clearInterval(vInterval);vInd.style.display='none';}
        vBtn.onclick=()=>{if(vListening){stopVoice();return;}vrec=new SRClass();vrec.lang='de-DE';vrec.continuous=true;vrec.interimResults=true;vListening=true;vBtn.textContent='⏹ Stopp';vBtn.style.background='rgba(239,68,68,.1)';vBtn.style.color='#ef4444';showRecBar();let final=vTa.value||'';if(final&&!final.endsWith(' '))final+=' ';const resetT=()=>{clearTimeout(vTimer);vTimer=setTimeout(stopVoice,3500);};vrec.onresult=e=>{let interim='';for(let i=e.resultIndex;i<e.results.length;i++){if(e.results[i].isFinal)final+=e.results[i][0].transcript;else interim=e.results[i][0].transcript;}vTa.value=final+interim;resetT();};vrec.onerror=e=>{if(e.error==='no-speech'){resetT();return;}stopVoice();};vrec.onend=()=>{if(vListening)try{vrec.start();}catch(_){stopVoice();}};try{vrec.start();resetT();Toast.info('🎤 Sprich jetzt...');}catch(_){Toast.error('Mikrofon nicht verfügbar');stopVoice();}};
        function stopVoice(){vListening=false;clearTimeout(vTimer);try{vrec?.stop();}catch(_){}vrec=null;vBtn.textContent='🎤 Diktieren';vBtn.style.background='';vBtn.style.color='';hideRecBar();}
    }
    el.querySelector('#modal-recurrence').onchange=e=>el.querySelector('#recurrence-end-wrap').style.display=e.target.value==='none'?'none':'block';

    el.querySelector('#modal-image-input').onchange=async e=>{const file=e.target.files[0];if(!file)return;if(file.size>5*1024*1024){Toast.error('Max 5 MB');return;}Toast.info('Bild wird hochgeladen...');const fd=new FormData();fd.append('file',file);fd.append('purpose','post');try{const res=await fetch(API.base+'/admin/upload/image',{method:'POST',headers:{'Authorization':`Bearer ${State.token}`},credentials:'include',body:fd});const d=await res.json();if(res.ok&&d.data?.url){imageUrl=d.data.url;el.querySelector('#modal-image-el').src=imageUrl;el.querySelector('#modal-image-preview').style.display='block';Toast.success('Bild bereit!');updatePreview();}else Toast.error(d.message||'Upload fehlgeschlagen');}catch{Toast.error('Upload-Fehler');}e.target.value='';};
    el.querySelector('#modal-image-remove').onclick=()=>{imageUrl=null;el.querySelector('#modal-image-preview').style.display='none';updatePreview();};

    el.querySelector('#modal-video-input').onchange=async e=>{const file=e.target.files[0];if(!file)return;if(file.size>50*1024*1024){Toast.error('Max 50 MB');return;}Toast.info('Video wird hochgeladen...');const fd=new FormData();fd.append('file',file);fd.append('purpose','post_video');try{const res=await fetch(API.base+'/admin/upload/media',{method:'POST',headers:{'Authorization':`Bearer ${State.token}`},credentials:'include',body:fd});const d=await res.json();if(res.ok&&d.data?.url){videoUrl=d.data.url;el.querySelector('#modal-video-el').src=videoUrl;el.querySelector('#modal-video-preview').style.display='block';Toast.success('Video bereit!');updatePreview();}else Toast.error(d.message||'Upload fehlgeschlagen');}catch{Toast.error('Upload-Fehler');}e.target.value='';};
    el.querySelector('#modal-video-remove').onclick=()=>{videoUrl=null;el.querySelector('#modal-video-preview').style.display='none';updatePreview();};

    el.querySelector('#modal-preview-toggle').onclick=()=>{const p=el.querySelector('#modal-preview');const show=p.style.display==='none';p.style.display=show?'block':'none';if(show)updatePreview();};
    el.querySelector('#preview-close').onclick=()=>el.querySelector('#modal-preview').style.display='none';
    el.querySelector('#modal-content').addEventListener('input',updatePreview);
    el.querySelector('#cal-best-time').onclick=async()=>{const data=await API.get('/admin/scheduled-posts/best-time');if(!data?.suggestions?.length){Toast.info('Noch keine Daten');return;}Toast.success('Beste Zeiten:\n'+data.suggestions.map(s=>`${s.day} ${s.hour} (${s.engagement})`).join('\n'));};
    el.querySelector('#cal-ai-settings').onclick=()=>Router.navigate('/admin/community-ai');

    async function loadMonth(){const key=`${year}-${String(month+1).padStart(2,'0')}`;el.querySelector('#cal-title').textContent=`${MONTHS[month]} ${year}`;const data=await API.get(`/admin/scheduled-posts?month=${key}`);calData=data?.calendar||{};renderGrid();}

    async function movePost(postId, fromDate, toDate){
        if(fromDate===toDate)return;
        const post=(calData[fromDate]||[]).find(p=>String(p.id)===String(postId));
        if(!post||post.status==='published')return;
        const oldTime=post.scheduled_at.substring(11,16)||'09:00';
        const newAt=`${toDate} ${oldTime}:00`;
        try{
            await API.patch(`/admin/scheduled-posts/${postId}`,{scheduled_at:newAt});
            Toast.success(`📅 Verschoben → ${toDate.split('-').reverse().join('.')}`);
            await loadMonth();
        }catch{Toast.error('Verschieben fehlgeschlagen');}
    }

    function renderGrid(){
        const first=new Date(year,month,1),lastDay=new Date(year,month+1,0).getDate();let startDow=first.getDay();startDow=startDow===0?6:startDow-1;
        const todayStr=`${today.getFullYear()}-${String(today.getMonth()+1).padStart(2,'0')}-${String(today.getDate()).padStart(2,'0')}`;
        const isMobile=window.innerWidth<=768;const maxChars=isMobile?12:26;
        let html='<div class="cal-grid-wrap">';
        DAYS.forEach(d=>html+=`<div style="text-align:center;font-weight:600;padding:4px 0;color:var(--text-muted)">${d}</div>`);
        for(let i=0;i<startDow;i++)html+='<div></div>';
        for(let d=1;d<=lastDay;d++){const ds=`${year}-${String(month+1).padStart(2,'0')}-${String(d).padStart(2,'0')}`;const isT=ds===todayStr,posts=calData[ds]||[];
        html+=`<div class="cal-day" data-date="${ds}" style="${isT?'background:rgba(59,130,246,.08);':''}${isT?'border:2px solid var(--primary);':'border:1px solid var(--border);'}border-radius:8px;min-height:70px;padding:4px;cursor:pointer;transition:background .15s,box-shadow .15s"><div style="font-weight:${isT?'700':'500'};font-size:12px;${isT?'color:var(--primary)':''}">${d}</div>`;
        posts.forEach(p=>{const c=sC[p.status]||'#9ca3af',rec=p.recurrence&&p.recurrence!=='none'?'🔁':'',lk=p.linked_type?(typeIcons[p.linked_type]||''):'',canDrag=p.status!=='published';
        html+=`<div class="cal-post" data-id="${p.id}" ${canDrag?'draggable="true"':''} style="background:${c}20;border-left:3px solid ${c};border-radius:4px;padding:2px 4px;margin-top:2px;font-size:11px;line-height:1.3;overflow:hidden;white-space:nowrap;text-overflow:ellipsis;transition:opacity .15s" title="${H.esc(p.content)}">${rec}${lk}${H.esc(p.content.substring(0,maxChars))}</div>`;});
        html+='</div>';}html+='</div>';
        el.querySelector('#cal-grid').innerHTML=html;

        el.querySelectorAll('.cal-day').forEach(d=>d.addEventListener('click',e=>{if(e.target.closest('.cal-post'))return;openModal(null,d.dataset.date);}));
        el.querySelectorAll('.cal-post').forEach(p=>p.addEventListener('click',e=>{e.stopPropagation();const date=p.closest('.cal-day').dataset.date;const post=(calData[date]||[]).find(x=>String(x.id)===String(p.dataset.id));if(post)openModal(post,date);}));

        el.querySelectorAll('.cal-post[draggable=true]').forEach(p=>{
            p.addEventListener('dragstart',e=>{dragPostId=p.dataset.id;dragFromDate=p.closest('.cal-day').dataset.date;p.classList.add('dragging');e.dataTransfer.effectAllowed='move';e.dataTransfer.setData('text/plain',dragPostId);});
            p.addEventListener('dragend',()=>{p.classList.remove('dragging');el.querySelectorAll('.cal-day.drag-over').forEach(d=>d.classList.remove('drag-over'));});
        });
        el.querySelectorAll('.cal-day').forEach(d=>{
            d.addEventListener('dragover',e=>{e.preventDefault();e.dataTransfer.dropEffect='move';d.classList.add('drag-over');});
            d.addEventListener('dragleave',()=>d.classList.remove('drag-over'));
            d.addEventListener('drop',e=>{e.preventDefault();d.classList.remove('drag-over');if(dragPostId&&dragFromDate)movePost(dragPostId,dragFromDate,d.dataset.date);dragPostId=null;dragFromDate=null;});
        });
    }

    function openModal(post,date){
        editId=post?.id||null;
        videoUrl=post?.media_type==='video'?post.media_url:null;
        imageUrl=post?.image_url||(post?.media_type==='image'?post.media_url:null);
        linkedContent=post?.linked_type?{id:post.linked_id,type:post.linked_type,name:post.linked_name||'Verknüpft'}:null;
        el.querySelector('#cal-modal-overlay').style.display='flex';
        el.querySelector('#modal-title').textContent=editId?'Post bearbeiten':'Neuer Post';
        el.querySelector('#modal-content').value=post?.full_content||'';el.querySelector('#modal-date').value=date||'';
        el.querySelector('#modal-time').value=post?post.scheduled_at.substring(11,16):'09:00';
        el.querySelector('#modal-status').value=post?.status||'scheduled';el.querySelector('#modal-recurrence').value=post?.recurrence||'none';
        el.querySelector('#recurrence-end-wrap').style.display=(post?.recurrence&&post.recurrence!=='none')?'block':'none';
        el.querySelector('#modal-delete').style.display=editId&&post?.status!=='published'?'inline-flex':'none';
        el.querySelector('#modal-publish-now').style.display=editId&&post?.status!=='published'?'inline-flex':'none';
        el.querySelector('#modal-save').style.display=post?.status==='published'?'none':'inline-flex';
        el.querySelector('#modal-post-now').style.display=post?.status==='published'?'none':'inline-flex';
        el.querySelector('#modal-preview').style.display='none';el.querySelector('#content-picker').style.display='none';el.querySelector('#voice-rec-indicator').style.display='none';
        renderLinkedBadge();
        if(videoUrl){el.querySelector('#modal-video-el').src=videoUrl;el.querySelector('#modal-video-preview').style.display='block';}else el.querySelector('#modal-video-preview').style.display='none';
        if(imageUrl){el.querySelector('#modal-image-el').src=imageUrl;el.querySelector('#modal-image-preview').style.display='block';}else el.querySelector('#modal-image-preview').style.display='none';
    }
    function closeModal(){el.querySelector('#cal-modal-overlay').style.display='none';editId=null;videoUrl=null;imageUrl=null;linkedContent=null;}
    el.querySelector('#modal-cancel').onclick=closeModal;el.querySelector('#modal-close-x').onclick=closeModal;
    el.querySelector('#cal-modal-overlay').addEventListener('click',e=>{if(e.target===el.querySelector('#cal-modal-overlay'))closeModal();});

    function buildBody(){
        const body={};
        if(videoUrl){body.media_url=videoUrl;body.media_type='video';}
        if(imageUrl)body.image_url=imageUrl;
        if(!videoUrl&&imageUrl){body.media_url=imageUrl;body.media_type='image';}
        if(linkedContent){body.linked_type=linkedContent.type;body.linked_id=linkedContent.id;}
        return body;
    }

    el.querySelector('#modal-save').onclick=async()=>{
        const content=el.querySelector('#modal-content').value.trim();if(!content){Toast.error('Inhalt erforderlich');return;}
        const scheduled_at=`${el.querySelector('#modal-date').value} ${el.querySelector('#modal-time').value}:00`;
        const body={content,scheduled_at,status:el.querySelector('#modal-status').value,recurrence:el.querySelector('#modal-recurrence').value,recurrence_end:el.querySelector('#modal-recurrence-end').value||null,...buildBody()};
        const btn=el.querySelector('#modal-save');btn.disabled=true;
        if(editId){await API.patch(`/admin/scheduled-posts/${editId}`,body);Toast.success('Aktualisiert');}
        else{await API.post('/admin/scheduled-posts',body);Toast.success('Post geplant!');}
        btn.disabled=false;closeModal();loadMonth();
    };

    el.querySelector('#modal-post-now').onclick=async()=>{
        const content=el.querySelector('#modal-content').value.trim();
        if(!content&&!videoUrl&&!imageUrl){Toast.error('Inhalt erforderlich');return;}
        const btn=el.querySelector('#modal-post-now');btn.disabled=true;btn.textContent='⏳...';
        const body={content,...buildBody()};
        try{const res=await API.post('/posts',body);if(res){Toast.success('✅ Sofort veröffentlicht!');closeModal();loadMonth();}}catch{Toast.error('Fehler beim Posten');}
        btn.disabled=false;btn.textContent='📤 Posten';
    };

    el.querySelector('#modal-delete').onclick=async()=>{if(!confirm('Löschen?'))return;await API.del(`/admin/scheduled-posts/${editId}`);Toast.success('Gelöscht');closeModal();loadMonth();};
    el.querySelector('#modal-publish-now').onclick=async()=>{if(!confirm('Jetzt veröffentlichen?'))return;await API.post(`/admin/scheduled-posts/${editId}/publish`);Toast.success('Veröffentlicht!');closeModal();loadMonth();};

    el.querySelector('#modal-ai').onclick=async()=>{
        const ta=el.querySelector('#modal-content'),text=ta.value.trim(),btn=el.querySelector('#modal-ai');
        if(!text&&!linkedContent){Toast.error('Schreibe etwas oder verknüpfe Inhalt');return;}
        btn.disabled=true;btn.innerHTML='⏳...';
        const body={text};if(linkedContent){body.linked_type=linkedContent.type;body.linked_name=linkedContent.name;}
        try{const res=await API.post('/community/improve-text',body);if(res?.improved_text){ta.value=res.improved_text;updatePreview();Toast.success(`✨ Verbessert! (${res.credits_used||1} Credit)`);}else if(res?.message?.includes('Credits')){Toast.error(res.message);}else Toast.error('KI nicht verfügbar');}catch(e){Toast.error(e?.message||'KI-Fehler');}
        btn.disabled=false;btn.innerHTML='✨ KI';
    };

    el.querySelector('#cal-new-post').onclick=()=>{openModal(null,`${today.getFullYear()}-${String(today.getMonth()+1).padStart(2,'0')}-${String(today.getDate()).padStart(2,'0')}`);};
    el.querySelector('#cal-prev').onclick=()=>{month--;if(month<0){month=11;year--;}loadMonth();};
    el.querySelector('#cal-next').onclick=()=>{month++;if(month>11){month=0;year++;}loadMonth();};
    await loadMonth();
},{auth:true,role:'admin'});

Router.add('/admin/community-ai', async function(_,el){
    Layout.setTitle('Community KI');el.innerHTML='<div class="skeleton" style="height:200px"></div>';
    const data=await API.get('/admin/community-ai/config');const cfg=data?.config||{};
    el.innerHTML=`<a href="/admin/community-calendar" data-link class="btn btn-ghost btn-sm mb-3">← Post-Kalender</a>
    <h1 class="page-title">🤖 Community KI-Einstellungen</h1>
    <div class="card mb-4"><div class="card-body"><h3>KI-Kommentar-Agent</h3>
        <p class="text-muted mb-3">Der KI-Agent kommentiert Posts in deinem Stil.</p>
        <label class="flex items-center gap-2 mb-3"><input type="checkbox" id="ai-enabled" ${cfg.enabled?'checked':''}> KI-Agent aktiviert</label>
        <label class="flex items-center gap-2 mb-3"><input type="checkbox" id="ai-auto" ${cfg.auto_comment?'checked':''}> Automatische Kommentare</label>
        <label class="flex items-center gap-2 mb-3"><input type="checkbox" id="ai-products" ${cfg.recommend_products!=0?'checked':''}> Produktempfehlungen</label>
        <label class="flex items-center gap-2 mb-3"><input type="checkbox" id="ai-rag" ${cfg.use_rag!=0?'checked':''}> Wissensdatenbank (RAG)</label>
        <div class="mt-3"><label class="text-sm text-muted">Max Kommentare/Tag</label><input type="number" class="form-input" id="ai-max" value="${cfg.max_comments_per_day||10}" min="1" max="50" style="max-width:120px"></div>
        <div class="mt-3"><label class="text-sm text-muted">Dein Stil</label><input class="form-input" id="ai-style" value="${H.esc(cfg.comment_style||'')}" placeholder="warm, motivierend"></div>
        <div class="mt-3"><label class="text-sm text-muted">Zusätzliche Anweisungen</label><textarea class="form-textarea" id="ai-prompt" rows="4" placeholder="z.B.: Erwaehne immer mein Coaching...">${H.esc(cfg.comment_prompt||'')}</textarea></div>
        <button class="btn btn-primary mt-4" id="save-ai-config">Speichern</button>
    </div></div>
    <div class="card"><div class="card-body"><h3>Kosten</h3><p class="text-muted">KI-Text: <strong>1 Credit</strong>. KI-Kommentar: <strong>2 Credits</strong>.</p></div></div>`;
    el.querySelector('#save-ai-config').onclick=async()=>{
        await API.post('/admin/community-ai/config',{enabled:el.querySelector('#ai-enabled').checked?1:0,auto_comment:el.querySelector('#ai-auto').checked?1:0,recommend_products:el.querySelector('#ai-products').checked?1:0,use_rag:el.querySelector('#ai-rag').checked?1:0,max_comments_per_day:parseInt(el.querySelector('#ai-max').value)||10,comment_style:el.querySelector('#ai-style').value.trim(),comment_prompt:el.querySelector('#ai-prompt').value.trim()});
        Toast.success('Gespeichert!');
    };
},{auth:true,role:'admin'});
