/**
 * glulando.de — VSL PPTX Wizard v1.1
 * v1.1: FIX _startRender uses dedicated start-vsl-render endpoint + progress polling
 * Upload PowerPoint → Slide-by-Slide Scripts → VSL erstellen → TTS Render → Bunny
 * Max 25 Minuten (~3.500 Woerter). Nutzt vorhandenen vsl_render Job.
 */
(function() {
    const origPage = window.PageAdminVSLs;
    if (!origPage) return;

    window.PageAdminVSLs = async function(p, el) {
        await origPage(p, el);
        el.querySelectorAll('button').forEach(b => { if (b.textContent.includes('PowerPoint')) b.remove(); });
        const btnRow = el.querySelector('[style*="display:flex"][style*="gap:8px"]');
        if (!btnRow) return;
        const b = document.createElement('button');
        b.style.cssText = 'display:flex;align-items:center;gap:6px;padding:10px 16px;background:linear-gradient(135deg,#F59E0B,#D97706);color:#fff;border:none;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer';
        b.innerHTML = '&#128202; PowerPoint';
        b.addEventListener('click', () => VPW.open());
        btnRow.insertBefore(b, btnRow.firstChild);
    };
    Router.add('/admin/vsls', window.PageAdminVSLs, { auth: true, admin: true });

    const VPW = {
        jobId:null, slides:[], title:'', vslId:null, renderJobId:null, pollIv:null,

        open() { this.jobId=null;this.slides=[];this.title='';this.vslId=null;this.renderJobId=null;
            document.getElementById('vpw-overlay')?.remove();
            const o=document.createElement('div');o.id='vpw-overlay';
            o.style.cssText='position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.6);display:flex;align-items:center;justify-content:center;opacity:0;transition:opacity .3s';
            o.innerHTML=`<div style="width:min(95vw,560px);max-height:90vh;display:flex;flex-direction:column;background:var(--bg-primary,#fff);border-radius:16px;box-shadow:0 24px 64px rgba(0,0,0,.3);overflow:hidden">
                <div style="display:flex;align-items:center;justify-content:space-between;padding:14px 18px;border-bottom:1px solid var(--border-color,#e5e7eb)">
                    <div style="display:flex;align-items:center;gap:8px;font-weight:600;font-size:15px"><span style="font-size:20px">&#127916;</span>VSL aus PowerPoint</div>
                    <button onclick="VPW.close()" style="background:none;border:none;font-size:22px;cursor:pointer;color:var(--text-secondary,#666)">&times;</button>
                </div><div id="vpw-body" style="flex:1;overflow-y:auto;padding:18px;-webkit-overflow-scrolling:touch"></div></div>`;
            document.body.appendChild(o);requestAnimationFrame(()=>o.style.opacity='1');this._upload();},

        close(){if(this.pollIv)clearInterval(this.pollIv);this.pollIv=null;document.getElementById('vpw-overlay')?.remove();},
        _h(){return{'Content-Type':'application/json','Authorization':'Bearer '+localStorage.getItem('gl_token')};},
        _esc(s){return(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');},

        _upload(){
            document.getElementById('vpw-body').innerHTML=`<div id="vpw-dz" style="border:2px dashed var(--border-color,#d1d5db);border-radius:12px;padding:40px 24px;text-align:center">
                <div style="font-size:40px;margin-bottom:8px">&#128193;</div>
                <p><strong>PowerPoint f&uuml;r dein VSL</strong></p>
                <p style="color:var(--text-tertiary,#9ca3af);font-size:13px">Video Sales Letter (max. 25 Min)</p>
                <input type="file" id="vpw-file" accept=".pptx,.ppt" style="display:none">
                <button onclick="document.getElementById('vpw-file').click()" style="margin-top:12px;padding:8px 20px;background:var(--primary,#6366f1);color:#fff;border:none;border-radius:8px;font-size:14px;font-weight:600;cursor:pointer">Datei w&auml;hlen</button>
            </div><div id="vpw-prog" style="display:none;text-align:center;padding:20px 0">
                <div style="height:6px;background:var(--bg-tertiary,#e5e7eb);border-radius:3px;overflow:hidden;margin:12px 0"><div id="vpw-fill" style="height:100%;background:var(--primary,#6366f1);border-radius:3px;width:0;transition:width .4s"></div></div>
                <p id="vpw-text" style="color:var(--text-tertiary,#9ca3af);font-size:13px">Wird hochgeladen...</p></div>`;
            const dz=document.getElementById('vpw-dz'),fi=document.getElementById('vpw-file');
            dz.addEventListener('dragover',e=>{e.preventDefault();dz.style.borderColor='var(--primary,#6366f1)';});
            dz.addEventListener('dragleave',()=>dz.style.borderColor='');
            dz.addEventListener('drop',e=>{e.preventDefault();dz.style.borderColor='';if(e.dataTransfer.files[0])this._doUpload(e.dataTransfer.files[0]);});
            fi.addEventListener('change',()=>{if(fi.files[0])this._doUpload(fi.files[0]);});},

        async _doUpload(file){
            if(!file.name.toLowerCase().match(/\.pptx?$/)){window.showToast?.('Nur PPTX','error');return;}
            document.getElementById('vpw-dz').style.display='none';document.getElementById('vpw-prog').style.display='block';
            const fill=document.getElementById('vpw-fill'),text=document.getElementById('vpw-text');const fd=new FormData();fd.append('file',file);
            try{const xhr=new XMLHttpRequest();xhr.upload.onprogress=e=>{if(e.lengthComputable){const p=Math.round(e.loaded/e.total*100);fill.style.width=p+'%';text.textContent=`Upload: ${p}%`;}};
                const resp=await new Promise((res,rej)=>{xhr.onload=()=>res(JSON.parse(xhr.responseText));xhr.onerror=()=>rej(new Error('Upload fehlgeschlagen'));
                    xhr.open('POST','/api/v1/admin/pptx-course/upload');xhr.setRequestHeader('Authorization','Bearer '+localStorage.getItem('gl_token'));xhr.send(fd);});
                if(!resp.success)throw new Error(resp.message);
                this.jobId=resp.data.job_id;this.slides=resp.data.slides||[];this.title=resp.data.course_title||'VSL';
                fill.style.width='100%';text.textContent=`${this.slides.length} Folien erkannt!`;
                setTimeout(()=>this._showSlides(),600);
            }catch(e){text.textContent='\u274c '+e.message;document.getElementById('vpw-dz').style.display='';}},

        _showSlides(){
            const body=document.getElementById('vpw-body'),n=this.slides.length;
            let html=`<div style="display:flex;align-items:center;gap:10px;margin-bottom:12px">
                <input type="text" id="vpw-title" value="${this._esc(this.title)}" placeholder="VSL-Titel" style="flex:1;font-size:16px;font-weight:600;border:1px solid var(--border-color,#d1d5db);border-radius:8px;padding:8px 12px;background:var(--bg-primary,#fff);color:var(--text-primary,#111)">
                <span style="background:#fef3c7;color:#92400e;padding:4px 10px;border-radius:20px;font-size:12px;font-weight:600">${n} Folien</span></div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:8px">
                <select id="vpw-words" style="padding:6px 10px;border:1px solid var(--border-color,#d1d5db);border-radius:8px;font-size:13px;background:var(--bg-primary,#fff)">
                    <option value="1000">~1.000 W. (~7 Min)</option><option value="1500">~1.500 W. (~10 Min)</option>
                    <option value="2000" selected>~2.000 W. (~14 Min)</option><option value="2500">~2.500 W. (~17 Min)</option>
                    <option value="3500">~3.500 W. (~25 Min)</option></select>
                <button id="vpw-gen" style="padding:6px 14px;border:1px solid var(--border-color,#d1d5db);border-radius:8px;font-size:13px;font-weight:500;cursor:pointer;background:var(--bg-secondary,#f9fafb)">&#x1F916; Scripts generieren</button></div>
            <div id="vpw-gen-prog" style="display:none;margin-bottom:10px"><div style="height:5px;background:var(--bg-tertiary,#e5e7eb);border-radius:3px;overflow:hidden"><div id="vpw-gen-fill" style="height:100%;background:#F59E0B;border-radius:3px;width:0;transition:width .3s"></div></div>
                <p id="vpw-gen-status" style="color:var(--text-tertiary,#9ca3af);font-size:12px;margin:4px 0 0"></p></div>
            <p id="vpw-winfo" style="color:var(--text-tertiary,#9ca3af);font-size:12px;margin:0 0 12px"></p>
            <div id="vpw-slides" style="display:flex;flex-direction:column;gap:10px">`;
            this.slides.forEach((s,i)=>{const notes=s.tts_script||s.speaker_notes||'',title=s.lesson_title||s.title||`Folie ${i+1}`;
                const wc=notes?notes.split(/\s+/).filter(w=>w).length:0;
                html+=`<div style="border:1px solid var(--border-color,#e5e7eb);border-radius:10px;padding:12px;background:var(--bg-secondary,#f9fafb)">
                    <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px">
                        <span style="width:24px;height:24px;border-radius:50%;background:#D97706;color:#fff;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0">${i+1}</span>
                        <input type="text" class="vpw-stitle" value="${this._esc(title)}" data-id="${s.id}" style="flex:1;font-weight:500;border:1px solid transparent;border-radius:6px;padding:4px 8px;font-size:14px;background:transparent">
                        ${wc>0?`<span style="font-size:11px;color:var(--text-tertiary,#9ca3af)">${wc} W.</span>`:''}</div>
                    <textarea class="vpw-script" rows="${wc>100?5:2}" data-id="${s.id}" placeholder="VSL-Script..." style="width:100%;border:1px solid var(--border-color,#d1d5db);border-radius:6px;padding:8px 10px;font-size:13px;resize:vertical;min-height:44px;font-family:inherit;background:var(--bg-primary,#fff);color:var(--text-primary,#111)">${this._esc(notes)}</textarea></div>`;});
            html+=`</div><div style="display:flex;gap:8px;justify-content:flex-end;padding-top:14px;border-top:1px solid var(--border-color,#e5e7eb);margin-top:14px">
                <button id="vpw-save" style="padding:8px 16px;border:1px solid var(--border-color,#d1d5db);border-radius:8px;background:var(--bg-primary,#fff);font-size:13px;font-weight:500;cursor:pointer">&#128190; Speichern</button>
                <button id="vpw-create" style="padding:8px 20px;background:linear-gradient(135deg,#F59E0B,#D97706);color:#fff;border:none;border-radius:8px;font-size:14px;font-weight:600;cursor:pointer">&#127916; VSL erstellen</button></div>`;
            body.innerHTML=html;
            document.getElementById('vpw-gen').addEventListener('click',()=>this._genSlideBySlide());
            document.getElementById('vpw-save').addEventListener('click',()=>this._saveSlides());
            document.getElementById('vpw-create').addEventListener('click',()=>this._createVsl());
            this._updateWInfo();},

        _updateWInfo(){const el=document.getElementById('vpw-winfo');if(!el)return;let t=0;
            document.querySelectorAll('.vpw-script').forEach(ta=>{t+=(ta.value||'').split(/\s+/).filter(w=>w).length;});
            const m=Math.round(t/150);el.textContent=t>0?`Aktuell: ${t.toLocaleString('de')} W\u00f6rter (~${m} Min)${m>25?' \u26a0\ufe0f \u00fcber 25 Min!':''}`:'';}
        ,
        async _genSlideBySlide(){
            const btn=document.getElementById('vpw-gen'),pw=document.getElementById('vpw-gen-prog'),fill=document.getElementById('vpw-gen-fill'),status=document.getElementById('vpw-gen-status');
            if(btn){btn.disabled=true;btn.textContent='\u23f3 Generiere...';}if(pw)pw.style.display='block';
            const tw=parseInt(document.getElementById('vpw-words')?.value||'2000'),n=this.slides.length,wps=Math.round(tw/n);
            let tg=0,done=0,fail=0;
            for(let i=0;i<n;i++){const sn=this.slides[i].slide_number||(i+1);
                if(status)status.textContent=`Folie ${sn}/${n}...`;if(fill)fill.style.width=Math.round((i/n)*100)+'%';
                try{const r=await fetch(`/api/v1/admin/pptx-course/generate-script-single/${this.jobId}/${sn}`,{method:'POST',headers:this._h(),
                    body:JSON.stringify({tone:'verkaufsstark-ueberzeugend',language:'de',words_per_slide:wps})});
                    const j=await r.json();if(j.success&&j.data?.script){const ta=document.querySelector(`.vpw-script[data-id="${this.slides[i].id}"]`);
                        if(ta){ta.value=j.data.script;ta.rows=Math.max(2,Math.ceil(j.data.script.length/200));}
                        tg+=j.data.word_count||0;this.slides[i].tts_script=j.data.script;done++;}else fail++;
                }catch(e){fail++;}}
            if(fill)fill.style.width='100%';if(status)status.textContent=`Fertig! ${tg.toLocaleString('de')} W\u00f6rter`+(fail>0?` (${fail} fehlgeschlagen)`:'');
            if(btn){btn.disabled=false;btn.textContent='\uD83E\uDD16 Scripts neu generieren';}
            this._updateWInfo();window.showToast?.(`${done}/${n} Scripts (~${tg.toLocaleString('de')} W.)`,fail>0?'warning':'success');},

        async _saveSlides(){const updates=[];
            document.querySelectorAll('.vpw-stitle').forEach((el,i)=>{const se=document.querySelectorAll('.vpw-script')[i];
                updates.push({id:parseInt(el.dataset.id),slide_number:i+1,lesson_title:el.value,tts_script:se?.value||'',module_title:'VSL'});});
            try{const r=await fetch(`/api/v1/admin/pptx-course/slides/${this.jobId}`,{method:'PUT',headers:this._h(),body:JSON.stringify({slides:updates})});
                const j=await r.json();if(!j.success)throw new Error(j.message);window.showToast?.('Gespeichert!','success');
            }catch(e){window.showToast?.(e.message,'error');}},

        async _createVsl(){await this._saveSlides();
            const title=document.getElementById('vpw-title')?.value||this.title;this.title=title;
            const btn=document.getElementById('vpw-create');if(btn){btn.disabled=true;btn.textContent='\u23f3 Erstelle VSL...';}
            const allScript=[];document.querySelectorAll('.vpw-script').forEach(el=>{if(el.value.trim())allScript.push(el.value.trim());});
            const fullScript=allScript.join('\n\n'),dur=Math.min(25,Math.round(fullScript.split(/\s+/).length/150));
            try{const r=await fetch('/api/v1/admin/vsls',{method:'POST',headers:this._h(),
                body:JSON.stringify({title,script:fullScript,headline:title,subheadline:`${dur} Min Video Sales Letter`,duration_minutes:dur,status:'draft',pptx_job_id:this.jobId})});
                const j=await r.json();if(!j.success)throw new Error(j.message);
                this.vslId=j.data?.id||j.data?.vsl_id||j.id;this._showRenderStep(title,dur);
            }catch(e){window.showToast?.(e.message,'error');if(btn){btn.disabled=false;btn.textContent='\uD83C\uDFA5 VSL erstellen';}}},

        _showRenderStep(title,dur){
            document.getElementById('vpw-body').innerHTML=`<div style="text-align:center;padding:20px 0">
                <div style="font-size:48px;margin-bottom:12px">&#127916;</div>
                <h3 style="margin:0 0 4px;font-size:18px">VSL angelegt!</h3>
                <p style="color:var(--text-tertiary,#9ca3af);font-size:13px;margin-bottom:20px">${this._esc(title)} &middot; ~${dur} Min</p>
                <div style="padding:16px;border-radius:12px;background:var(--bg-secondary,#f9fafb);border:1px solid var(--border-color,#e5e7eb);text-align:left">
                    <p style="margin:0 0 12px;font-weight:600;font-size:14px">&#127908; VSL-Video generieren</p>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px">
                        <select id="vpw-tts" style="flex:1;min-width:130px;padding:6px 10px;border:1px solid var(--border-color,#d1d5db);border-radius:8px;font-size:13px" onchange="VPW._loadVoices()">
                            <option value="openai">OpenAI TTS</option><option value="google">Google TTS</option><option value="elevenlabs">ElevenLabs</option></select>
                        <select id="vpw-voice" style="flex:1;min-width:120px;padding:6px 10px;border:1px solid var(--border-color,#d1d5db);border-radius:8px;font-size:13px"><option value="">L&auml;dt...</option></select></div>
                    <button onclick="VPW._startRender()" style="width:100%;padding:10px;background:linear-gradient(135deg,#F59E0B,#D97706);color:#fff;border:none;border-radius:8px;font-size:14px;font-weight:600;cursor:pointer">&#9654; Rendering starten</button></div>
                <div style="margin-top:14px"><button onclick="VPW.close();Router.navigate('/admin/vsls')" style="padding:8px 16px;border:1px solid var(--border-color,#d1d5db);border-radius:8px;font-size:13px;cursor:pointer;background:var(--bg-primary,#fff)">Sp&auml;ter</button></div></div>`;
            this._loadVoices();},

        async _loadVoices(){const sel=document.getElementById('vpw-voice'),prov=document.getElementById('vpw-tts')?.value||'openai';
            if(!sel)return;sel.innerHTML='<option value="">L&auml;dt...</option>';
            try{const r=await fetch(`/api/v1/admin/pptx-course/voices/${prov}`,{headers:{'Authorization':'Bearer '+localStorage.getItem('gl_token')}});
                const j=await r.json();if(!j.success||!j.data?.voices?.length){sel.innerHTML='<option value="">Keine Voices</option>';return;}
                sel.innerHTML=j.data.voices.map(v=>`<option value="${v.id}">${this._esc(v.name)}</option>`).join('');
            }catch(e){sel.innerHTML='<option value="">Fehler</option>';}},

        // FIX v1.1: Dedicated VSL render endpoint statt vsl-wizard/create
        async _startRender(){
            const prov=document.getElementById('vpw-tts')?.value||'openai',voice=document.getElementById('vpw-voice')?.value;
            if(!voice){window.showToast?.('Bitte Voice w\u00e4hlen','error');return;}
            if(!this.vslId){window.showToast?.('VSL nicht gefunden','error');return;}
            try{const r=await fetch(`/api/v1/admin/pptx-course/start-vsl-render/${this.vslId}`,{method:'POST',headers:this._h(),
                body:JSON.stringify({tts_provider:prov,voice_id:voice})});
                const j=await r.json();if(!j.success)throw new Error(j.message);
                this.renderJobId=j.data.job_id;this._showProgress();
            }catch(e){window.showToast?.(e.message,'error');}},

        _showProgress(){
            document.getElementById('vpw-body').innerHTML=`<div style="text-align:center;padding:30px 0">
                <div id="vpw-spinner" style="font-size:48px;margin-bottom:12px;animation:vpw-spin 2s linear infinite">&#9881;</div>
                <h3 style="margin:0 0 8px">VSL-Video wird erstellt...</h3>
                <p id="vpw-rstatus" style="color:var(--text-tertiary,#9ca3af);font-size:13px">TTS + Video-Rendering...</p>
                <div style="height:6px;background:var(--bg-tertiary,#e5e7eb);border-radius:3px;overflow:hidden;margin:16px 0">
                    <div id="vpw-rfill" style="height:100%;background:#F59E0B;border-radius:3px;width:0;transition:width .3s"></div></div>
                <p id="vpw-rdetail" style="color:var(--text-tertiary,#9ca3af);font-size:12px"></p></div>`;
            if(!document.getElementById('vpw-spin-css')){const s=document.createElement('style');s.id='vpw-spin-css';
                s.textContent='@keyframes vpw-spin{from{transform:rotate(0)}to{transform:rotate(360deg)}}';document.head.appendChild(s);}
            this.pollIv=setInterval(()=>this._poll(),5000);setTimeout(()=>this._poll(),3000);},

        async _poll(){if(!this.renderJobId)return;
            try{const r=await fetch(`/api/v1/admin/pptx-course/render-progress/${this.renderJobId}`,{headers:{'Authorization':'Bearer '+localStorage.getItem('gl_token')}});
                const j=await r.json();if(!j.success)return;const d=j.data;
                const fill=document.getElementById('vpw-rfill'),st=document.getElementById('vpw-rstatus');
                if(fill)fill.style.width=d.percent+'%';
                if(d.status==='completed'){clearInterval(this.pollIv);this.pollIv=null;
                    if(fill)fill.style.width='100%';if(st)st.textContent='VSL-Video fertig!';
                    const sp=document.getElementById('vpw-spinner');if(sp){sp.style.animation='none';sp.textContent='\u2705';}
                    setTimeout(()=>this._showDone(),1500);}
                else if(d.status==='failed'){clearInterval(this.pollIv);this.pollIv=null;
                    if(st)st.textContent='Rendering fehlgeschlagen';
                    const sp=document.getElementById('vpw-spinner');if(sp){sp.style.animation='none';sp.textContent='\u274c';}}
            }catch(e){}},

        _showDone(){document.getElementById('vpw-body').innerHTML=`<div style="text-align:center;padding:30px 0">
                <div style="font-size:48px;margin-bottom:12px">&#127881;</div>
                <h3 style="margin:0 0 4px">VSL ist fertig!</h3>
                <p style="color:var(--text-tertiary,#9ca3af);font-size:13px">${this._esc(this.title)} &middot; Video auf Bunny.net</p>
                <div style="display:flex;gap:8px;justify-content:center;margin-top:20px;flex-wrap:wrap">
                    <button onclick="VPW.close();Router.navigate('/admin/vsls')" style="padding:10px 20px;background:linear-gradient(135deg,#F59E0B,#D97706);color:#fff;border:none;border-radius:8px;font-size:14px;font-weight:600;cursor:pointer">&#128218; Zu meinen VSLs</button></div></div>`;}
    };
    window.VPW = VPW;
})();
