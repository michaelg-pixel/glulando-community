/**
 * member-spaces-enhance.js — Space Composer Enhancements v1.1
 * v1.1: + Upload-Endpoint auf Member-Route geaendert (/upload/image statt /admin/upload/image)
 * Bild-Upload (alle), Video-Upload (Admin), Link-Einfuegen (Admin), Voice-Button
 * Abhaengig von: member-spaces.js (muss vorher laden)
 */
(function(){

function injectComposerButtons(){
    const wrap = document.getElementById('sp-composer-btns');
    if(!wrap || wrap.dataset.enhanced) return;
    wrap.dataset.enhanced = '1';

    const admin = State.user?.role === 'admin' || State.user?.role === 'superadmin';

    // Bild-Upload
    const imgLabel = document.createElement('label');
    imgLabel.className = 'btn btn-ghost btn-sm';
    imgLabel.style.cssText = 'cursor:pointer;font-size:13px;';
    imgLabel.innerHTML = '&#x1F5BC;&#xFE0F; Bild';
    const imgInput = document.createElement('input');
    imgInput.type = 'file'; imgInput.accept = 'image/*'; imgInput.style.display = 'none';
    imgInput.addEventListener('change', async e => {
        const file = e.target.files[0]; if(!file) return;
        if(file.size > 5*1024*1024){ Toast.error('Max 5 MB'); return; }
        Toast.info('Bild wird hochgeladen...');
        const fd = new FormData(); fd.append('file',file); fd.append('purpose','post');
        try {
            const res = await fetch(API.base+'/upload/image',{method:'POST',headers:{'Authorization':'Bearer '+State.token},credentials:'include',body:fd});
            const d = await res.json();
            if(res.ok && d.data?.url){
                window.__spaceMediaUrl = d.data.url;
                const prev = document.getElementById('sp-preview-img');
                if(prev){ prev.src = d.data.url; document.getElementById('sp-media-preview').style.display='block'; }
                Toast.success('Bereit!');
            } else Toast.error(d.message||'Upload fehlgeschlagen');
        } catch{ Toast.error('Upload-Fehler'); }
        e.target.value = '';
    });
    imgLabel.appendChild(imgInput);
    wrap.appendChild(imgLabel);

    // Video-Upload (Admin)
    if(admin){
        const vidLabel = document.createElement('label');
        vidLabel.className = 'btn btn-ghost btn-sm';
        vidLabel.style.cssText = 'cursor:pointer;font-size:13px;';
        vidLabel.innerHTML = '&#x1F3AC; Video';
        const vidInput = document.createElement('input');
        vidInput.type = 'file'; vidInput.accept = 'video/mp4,video/webm'; vidInput.style.display = 'none';
        vidInput.addEventListener('change', async e => {
            const file = e.target.files[0]; if(!file) return;
            if(file.size > 50*1024*1024){ Toast.error('Max 50 MB'); return; }
            Toast.info('Video wird hochgeladen...');
            const fd = new FormData(); fd.append('file',file); fd.append('purpose','post_video');
            try {
                const res = await fetch(API.base+'/upload/media',{method:'POST',headers:{'Authorization':'Bearer '+State.token},credentials:'include',body:fd});
                const d = await res.json();
                if(res.ok && d.data?.url){
                    window.__spaceVideoUrl = d.data.url;
                    const vid = document.getElementById('sp-preview-video');
                    if(vid){ vid.src = d.data.url; document.getElementById('sp-video-preview').style.display='block'; }
                    Toast.success('Video bereit!');
                } else Toast.error(d.message||'Upload fehlgeschlagen');
            } catch{ Toast.error('Upload-Fehler'); }
            e.target.value = '';
        });
        vidLabel.appendChild(vidInput);
        wrap.appendChild(vidLabel);

        // Link-Button (Admin)
        const linkBtn = document.createElement('button');
        linkBtn.className = 'btn btn-ghost btn-sm';
        linkBtn.style.cssText = 'font-size:13px;';
        linkBtn.innerHTML = '&#x1F517; Link';
        linkBtn.addEventListener('click', () => {
            const ta = document.getElementById('sp-input'); if(!ta) return;
            const url = prompt('URL eingeben:','https://');
            if(!url || url==='https://') return;
            const label = prompt('Button-Text (leer = nur Link):','');
            const pos = ta.selectionStart || ta.value.length;
            const insert = label ? '\n[button:'+label+'|'+url+']\n' : url;
            ta.value = ta.value.substring(0,pos) + insert + ta.value.substring(pos);
            ta.dispatchEvent(new Event('input'));
            ta.focus();
        });
        wrap.appendChild(linkBtn);
    }

    // KI-Button
    const aiBtn = document.createElement('button');
    aiBtn.className = 'btn btn-ghost btn-sm';
    aiBtn.style.cssText = 'font-size:13px;';
    aiBtn.innerHTML = '&#x2728; KI <span class="text-muted" style="font-size:10px">1 Cr.</span>';
    aiBtn.addEventListener('click', async () => {
        const ta = document.getElementById('sp-input');
        const text = ta?.value?.trim();
        if(!text){ Toast.error('Schreibe zuerst etwas'); return; }
        aiBtn.disabled = true; aiBtn.textContent = '\u23F3...';
        try {
            const res = await API.post('/community/improve-text',{text});
            if(res?.improved_text){ ta.value = res.improved_text; ta.dispatchEvent(new Event('input')); Toast.success('Verbessert! ('+( res.credits_used||1)+' Credit)'); }
            else Toast.error(res?.message||'KI nicht verf\u00FCgbar');
        } catch(e){ Toast.error(e?.message||'KI-Fehler'); }
        aiBtn.disabled = false; aiBtn.innerHTML = '&#x2728; KI <span class="text-muted" style="font-size:10px">1 Cr.</span>';
    });
    wrap.appendChild(aiBtn);
}

// Voice-Button fuer Space-Textarea
function injectVoiceBtn(){
    const ta = document.getElementById('sp-input');
    if(!ta || ta.dataset.voiceReady) return;
    const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    if(!SR) return;
    ta.dataset.voiceReady = '1';
    const btn = document.createElement('button');
    btn.type = 'button'; btn.className = 'btn btn-ghost btn-sm voice-btn';
    btn.innerHTML = '&#x1F3A4;'; btn.title = 'Spracheingabe';
    btn.style.cssText = 'font-size:18px;min-width:34px;height:34px;padding:0;border-radius:50%;flex-shrink:0;';

    let recognition=null, listening=false, silenceTimer=null;
    btn.addEventListener('click', () => {
        if(listening){ stopVoice(); return; }
        recognition = new SR();
        recognition.lang='de-DE'; recognition.continuous=true; recognition.interimResults=true;
        let final = ta.value||'';
        if(final && !final.endsWith(' ')) final += ' ';
        const resetTimer=()=>{clearTimeout(silenceTimer);silenceTimer=setTimeout(stopVoice,3500);};
        recognition.onresult = e => {
            let interim='';
            for(let i=e.resultIndex;i<e.results.length;i++){
                if(e.results[i].isFinal) final+=e.results[i][0].transcript; else interim=e.results[i][0].transcript;
            }
            ta.value=final+interim; ta.dispatchEvent(new Event('input')); resetTimer();
        };
        recognition.onerror = e => { if(e.error==='no-speech'){resetTimer();return;} stopVoice(); };
        recognition.onend = () => { if(listening) try{recognition.start();}catch(_){stopVoice();} };
        try{ recognition.start(); listening=true; btn.innerHTML='&#x23F9;&#xFE0F;'; btn.classList.add('voice-active'); resetTimer(); Toast.info('Sprich jetzt...'); }
        catch(_){ Toast.error('Mikrofon nicht verf\u00FCgbar'); }
    });
    function stopVoice(){
        listening=false; clearTimeout(silenceTimer);
        try{recognition?.stop();}catch(_){}
        btn.innerHTML='&#x1F3A4;'; btn.classList.remove('voice-active');
    }

    // Neben Send-Button einfuegen
    const sendBtn = document.getElementById('sp-send');
    if(sendBtn) sendBtn.parentElement.insertBefore(btn, sendBtn);
}

// MutationObserver um bei Navigation zu injizieren
const obs = new MutationObserver(()=>{ injectComposerButtons(); injectVoiceBtn(); });
obs.observe(document.body, {childList:true, subtree:true});
setTimeout(()=>{ injectComposerButtons(); injectVoiceBtn(); }, 300);
})();