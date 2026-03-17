/**
 * glulando — Chat Rooms Media Patch v3.2
 * v3.2: __crUpdateLastId nach Bild-POST (verhindert Doppel-Anzeige durch Polling)
 * v3.1: Toast → safeToast (verhindert container.appendChild crash)
 * v3.0: Toast-Fix extern, Emoji via globale Funktion, Bild-Upload robust
 */
(function(){
    // ── msgHtml Override ──
    window.msgHtml = msgHtml = function(m){
        if(m.message_type==='system') return '<div class="cr-msg-system">'+H.esc(m.content)+'</div>';
        var cls=m.is_mine?'cr-msg-mine':'cr-msg-other';
        var name=!m.is_mine?'<div class="cr-msg-name">'+H.esc(m.sender?.name||'')+'</div>':'';
        var edited=m.is_edited?' <span style="opacity:.4;font-size:11px">(bearbeitet)</span>':'';
        var time=m.created_at?new Date(m.created_at).toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'}):'';
        var body='';
        if(m.message_type==='image'&&m.media_url){
            body='<img src="'+H.esc(m.media_url)+'" style="max-width:240px;border-radius:12px;cursor:pointer;display:block" class="cr-img-preview" loading="lazy">';
            if(m.content) body+='<div style="margin-top:6px">'+H.esc(m.content)+'</div>';
        }else if(m.message_type==='voice'&&m.media_url){
            body='<audio src="'+H.esc(m.media_url)+'" controls preload="metadata" style="max-width:220px;height:36px"></audio>';
        }else{ body=H.esc(m.content||'')+edited; }
        return '<div class="cr-msg '+cls+'">'+name+'<div class="cr-msg-bubble">'+body+'</div><div class="cr-msg-time">'+time+'</div></div>';
    };

    // ── safeToast: crash-sicherer Toast-Wrapper ──
    function st(type, msg){
        try{
            if(window.safeToast){ window.safeToast[type](msg); return; }
            if(window.Toast){ Toast[type](msg); }
        }catch(e){ console.warn('[media] toast:', msg, e.message); }
    }

    // ── Emojis (pipe-getrennt) ──
    var CATS=['Beliebt','Smileys','Gesten','Herzen','Partner','Business','Marketing','Natur','Essen'];
    var EMOJIS=[
'\uD83D\uDE00|\uD83D\uDE02|\uD83E\uDD23|\uD83D\uDE0D|\uD83E\uDD70|\uD83D\uDE18|\uD83D\uDE0A|\uD83E\uDD14|\uD83D\uDE22|\uD83D\uDE2D|\uD83D\uDE21|\uD83E\uDD2F|\uD83E\uDD73|\uD83D\uDE0E|\uD83E\uDD29|\uD83D\uDC4D|\uD83D\uDC4E|\uD83D\uDC4F|\uD83D\uDE4F|\uD83D\uDCAA|\uD83D\uDD25|\u2764\uFE0F|\uD83D\uDCAF|\u2705|\u274C|\u2B50|\uD83D\uDE80|\uD83D\uDCA1|\uD83C\uDFAF|\uD83C\uDF89',
'\uD83D\uDE00|\uD83D\uDE03|\uD83D\uDE04|\uD83D\uDE01|\uD83D\uDE06|\uD83D\uDE05|\uD83D\uDE02|\uD83E\uDD23|\uD83D\uDE0A|\uD83D\uDE07|\uD83D\uDE42|\uD83D\uDE43|\uD83D\uDE09|\uD83D\uDE0C|\uD83D\uDE0D|\uD83E\uDD70|\uD83D\uDE18|\uD83D\uDE17|\uD83D\uDE19|\uD83D\uDE1A|\uD83D\uDE0B|\uD83D\uDE1B|\uD83D\uDE1C|\uD83E\uDD2A|\uD83D\uDE1D|\uD83E\uDD11|\uD83E\uDD17|\uD83E\uDD2D|\uD83E\uDD2B|\uD83E\uDD14|\uD83D\uDE10|\uD83D\uDE11|\uD83D\uDE36|\uD83D\uDE0F|\uD83D\uDE12|\uD83D\uDE44|\uD83D\uDE2C|\uD83D\uDE14|\uD83D\uDE2A|\uD83D\uDE34|\uD83D\uDE37|\uD83E\uDD12|\uD83E\uDD15|\uD83E\uDD22|\uD83E\uDD2E|\uD83E\uDD27|\uD83D\uDE35|\uD83E\uDD2F|\uD83E\uDD20|\uD83E\uDD29|\uD83D\uDE15|\uD83D\uDE1F|\uD83D\uDE41|\uD83D\uDE32|\uD83D\uDE33|\uD83E\uDD7A|\uD83D\uDE28|\uD83D\uDE22|\uD83D\uDE2D|\uD83D\uDE31|\uD83D\uDE16|\uD83D\uDE1E|\uD83D\uDE24|\uD83D\uDE21|\uD83D\uDE20|\uD83E\uDD2C|\uD83D\uDE08|\uD83D\uDC80|\uD83D\uDCA9|\uD83E\uDD21|\uD83D\uDC7B|\uD83D\uDC7D|\uD83E\uDD16',
'\uD83D\uDC4D|\uD83D\uDC4E|\uD83D\uDC4A|\u270A|\uD83E\uDD1B|\uD83E\uDD1C|\uD83D\uDC4F|\uD83D\uDE4C|\uD83D\uDC4C|\uD83E\uDD0F|\u270C\uFE0F|\uD83E\uDD1E|\uD83E\uDD1F|\uD83E\uDD18|\uD83E\uDD19|\uD83D\uDC48|\uD83D\uDC49|\uD83D\uDC46|\uD83D\uDC47|\u261D\uFE0F|\u270B|\uD83E\uDD1A|\uD83D\uDCAA|\uD83D\uDE4F|\uD83D\uDC42|\uD83D\uDC40|\uD83D\uDC45|\uD83D\uDC44',
'\u2764\uFE0F|\uD83E\uDDE1|\uD83D\uDC9B|\uD83D\uDC9A|\uD83D\uDC99|\uD83D\uDC9C|\uD83D\uDDA4|\uD83E\uDD0D|\uD83E\uDD0E|\uD83D\uDC94|\u2763\uFE0F|\uD83D\uDC95|\uD83D\uDC9E|\uD83D\uDC93|\uD83D\uDC97|\uD83D\uDC96|\uD83D\uDC98|\uD83D\uDC9D|\uD83D\uDC8B',
'\uD83D\uDC6B|\uD83D\uDC6C|\uD83D\uDC6D|\uD83D\uDC91|\uD83D\uDC8F|\uD83D\uDC6A|\uD83E\uDD35|\uD83D\uDC70|\uD83D\uDC8D|\uD83E\uDEC2|\uD83D\uDC76|\uD83E\uDD1D',
'\uD83D\uDCB0|\uD83D\uDCB5|\uD83D\uDCB8|\uD83D\uDCB3|\uD83D\uDC8E|\uD83D\uDCC8|\uD83D\uDCC9|\uD83D\uDCCA|\uD83C\uDFC6|\uD83E\uDD47|\uD83E\uDD48|\uD83E\uDD49|\uD83D\uDCBC|\uD83D\uDCCB|\uD83D\uDCDD|\uD83D\uDCCC|\uD83D\uDCC5|\u23F0|\uD83D\uDCBB|\uD83D\uDCF1|\uD83D\uDCE7|\uD83D\uDD11|\uD83D\uDD12',
'\uD83D\uDD25|\u2B50|\u2728|\uD83C\uDF1F|\uD83C\uDFAF|\uD83D\uDE80|\uD83D\uDCA1|\uD83D\uDCA3|\uD83D\uDCE2|\uD83D\uDCE3|\uD83D\uDD14|\uD83D\uDD0A|\uD83C\uDFAC|\uD83C\uDFA5|\uD83D\uDCF8|\uD83C\uDFA4|\uD83C\uDFA7|\uD83C\uDFB5|\uD83D\uDCFA|\uD83C\uDFA8|\uD83D\uDCF0|\uD83D\uDCDA',
'\uD83D\uDC36|\uD83D\uDC31|\uD83E\uDD81|\uD83D\uDC2F|\uD83E\uDD8A|\uD83D\uDC3B|\uD83D\uDC28|\uD83D\uDC35|\uD83E\uDD85|\uD83E\uDD8B|\uD83C\uDF3B|\uD83C\uDF39|\uD83C\uDF37|\uD83C\uDF3A|\uD83C\uDF31|\uD83C\uDF42|\uD83C\uDF33|\u2600\uFE0F|\u26C5|\u26A1|\u2744\uFE0F|\uD83C\uDF08|\uD83C\uDF0A|\uD83C\uDF40',
'\u2615|\uD83C\uDF75|\uD83E\uDD64|\uD83C\uDF7A|\uD83C\uDF77|\uD83E\uDD42|\uD83C\uDF7E|\uD83C\uDF55|\uD83C\uDF54|\uD83C\uDF2D|\uD83C\uDF5F|\uD83C\uDF2E|\uD83C\uDF63|\uD83C\uDF70|\uD83C\uDF69|\uD83C\uDF6A|\uD83C\uDF6B|\uD83C\uDF4E|\uD83C\uDF4A|\uD83C\uDF4C|\uD83C\uDF47|\uD83C\uDF53|\uD83E\uDD51|\uD83E\uDD55|\uD83C\uDF73'
    ];

    // ── Globale Emoji-Insert-Funktion (inline onclick) ──
    window.__crInsertEmoji = function(emoji){
        var inp = document.getElementById('cr-input');
        if(!inp) return;
        inp.value = inp.value + emoji;
        inp.focus();
    };
    window.__crSwitchTab = function(idx){
        var panel = document.querySelector('.cr-emoji-panel');
        if(!panel) return;
        var items = EMOJIS[idx].split('|');
        var tabsHtml = '';
        for(var i=0;i<CATS.length;i++){
            tabsHtml += '<span class="cr-emoji-tab'+(i===idx?' active':'')+'" onclick="event.stopPropagation();__crSwitchTab('+i+')">'+CATS[i]+'</span>';
        }
        var gridHtml = '';
        for(var j=0;j<items.length;j++){
            if(!items[j]) continue;
            gridHtml += '<span class="cr-emoji-item" onclick="event.stopPropagation();__crInsertEmoji(\''+items[j]+'\')">'+items[j]+'</span>';
        }
        panel.innerHTML = '<div class="cr-emoji-tabs">'+tabsHtml+'</div><div class="cr-emoji-grid">'+gridHtml+'</div>';
    };

    function buildPanel(tabIdx){
        var items = EMOJIS[tabIdx].split('|');
        var h = '<div class="cr-emoji-tabs">';
        for(var i=0;i<CATS.length;i++){
            h += '<span class="cr-emoji-tab'+(i===tabIdx?' active':'')+'" onclick="event.stopPropagation();__crSwitchTab('+i+')">'+CATS[i]+'</span>';
        }
        h += '</div><div class="cr-emoji-grid">';
        for(var j=0;j<items.length;j++){
            if(!items[j]) continue;
            h += '<span class="cr-emoji-item" onclick="event.stopPropagation();__crInsertEmoji(\''+items[j]+'\')">'+items[j]+'</span>';
        }
        h += '</div>';
        return h;
    }

    // ── Speech Recognition ──
    var SR=window.SpeechRecognition||window.webkitSpeechRecognition;
    var recog=null,listening=false,silTimer=null;
    function startSpeech(inp,btn){
        if(!SR){ st('error','Spracheingabe nicht verfuegbar'); return; }
        if(listening){ stopSpeech(btn,inp); return; }
        recog=new SR(); recog.lang='de-DE'; recog.continuous=true; recog.interimResults=true;
        listening=true; btn.classList.add('cr-recording'); btn.textContent='\u23F9\uFE0F';
        inp.style.borderColor='#ef4444';
        st('info','\uD83C\uDF99\uFE0F Sprich jetzt...');
        var ft=inp.value||''; if(ft&&!ft.endsWith(' '))ft+=' ';
        function rst(){ clearTimeout(silTimer); silTimer=setTimeout(function(){ stopSpeech(btn,inp); },4000); }
        recog.onresult=function(e){ var interim=''; for(var i=e.resultIndex;i<e.results.length;i++){ if(e.results[i].isFinal)ft+=e.results[i][0].transcript; else interim=e.results[i][0].transcript; } inp.value=ft+interim; rst(); };
        recog.onerror=function(e){ if(e.error==='no-speech'){ rst(); return; } stopSpeech(btn,inp); };
        recog.onend=function(){ if(listening)try{ recog.start(); }catch(x){ stopSpeech(btn,inp); } };
        try{ recog.start(); rst(); }catch(x){ stopSpeech(btn,inp); }
    }
    function stopSpeech(btn,inp){ listening=false; clearTimeout(silTimer); try{ recog&&recog.stop(); }catch(x){} recog=null; if(btn){ btn.classList.remove('cr-recording'); btn.textContent='\uD83C\uDF99\uFE0F'; } if(inp){ inp.style.borderColor=''; } }

    // ── Bild-Komprimierung ──
    function compressImg(file){
        return new Promise(function(resolve,reject){
            var img=new Image();
            img.onload=function(){ var w=img.width,h=img.height,mx=800; if(w>mx||h>mx){ var r=Math.min(mx/w,mx/h); w=Math.round(w*r); h=Math.round(h*r); } var c=document.createElement('canvas'); c.width=w; c.height=h; c.getContext('2d').drawImage(img,0,0,w,h); c.toBlob(function(blob){ URL.revokeObjectURL(img.src); blob?resolve(blob):reject('Fehler'); },'image/jpeg',0.55); };
            img.onerror=function(){ reject('Bild-Fehler'); };
            img.src=URL.createObjectURL(file);
        });
    }

    // ── Inject via MutationObserver ──
    new MutationObserver(function(){
        var bar=document.querySelector('.cr-input-bar');
        if(!bar||bar.dataset.mp6)return;
        bar.dataset.mp6='1';
        patchBar(bar);
    }).observe(document.body,{childList:true,subtree:true});

    function patchBar(bar){
        var inp=bar.querySelector('#cr-input');
        if(!inp)return;

        var left=document.createElement('div');
        left.className='cr-btns-left';
        left.innerHTML='<label class="cr-media-btn" title="Bild">\uD83D\uDCF7<input type="file" accept="image/*" style="display:none" class="cr-img-file"></label>'
            +'<span class="cr-media-btn cr-voice-btn" title="Spracheingabe">\uD83C\uDF99\uFE0F</span>'
            +'<span class="cr-media-btn cr-emoji-toggle" title="Emoji">\uD83D\uDE0A</span>';
        bar.insertBefore(left,inp);

        var emojiToggle=left.querySelector('.cr-emoji-toggle');
        var voiceBtn=left.querySelector('.cr-voice-btn');
        var fileInput=left.querySelector('.cr-img-file');

        // ── Emoji Toggle ──
        emojiToggle.onclick=function(ev){
            ev.stopPropagation();
            var existing=document.querySelector('.cr-emoji-panel');
            if(existing){ existing.remove(); return; }
            var panel=document.createElement('div');
            panel.className='cr-emoji-panel';
            panel.innerHTML=buildPanel(0);
            panel.onclick=function(e){ e.stopPropagation(); };
            bar.parentNode.insertBefore(panel,bar);
        };

        // ── Bild Upload (safeToast) ──
        fileInput.onchange=async function(ev){
            var file=ev.target.files[0]; if(!file)return;
            try{
                st('info','Bild wird vorbereitet...');
                var blob=await compressImg(file);
                st('info','Upload ('+ Math.round(blob.size/1024) +' KB)...');
                var fd=new FormData();
                fd.append('file',blob,'chat_img.jpg');
                var token=(window.State&&State.token)?State.token:localStorage.getItem('gl_token');
                var res=await fetch('/api/v1/chat/upload-image',{
                    method:'POST',
                    headers:{'Authorization':'Bearer '+token},
                    credentials:'include',
                    body:fd
                });
                var d=await res.json();
                if(res.ok&&d.data&&d.data.url){
                    var rid=getRoomId(); if(!rid)return;
                    if(typeof appendMsg==='function'){
                        appendMsg({content:'',media_url:d.data.url,is_mine:true,message_type:'image',sender:{name:H.userName(State.user)},created_at:new Date().toISOString()});
                    }
                    var postRes=await fetch('/api/v1/chat-rooms/'+rid+'/messages',{
                        method:'POST',
                        headers:{'Content-Type':'application/json','Authorization':'Bearer '+token},
                        credentials:'include',
                        body:JSON.stringify({content:'',message_type:'image',media_url:d.data.url})
                    });
                    if(postRes.ok){
                        st('success','Bild gesendet!');
                        // v3.2: lastId updaten damit Polling diese Nachricht nicht nochmal anhaengt
                        try{
                            var postData=await postRes.json();
                            var newId=postData&&postData.message&&postData.message.id;
                            if(newId&&typeof window.__crUpdateLastId==='function') window.__crUpdateLastId(newId);
                        }catch(e){}
                    }
                    else { st('error','Bild-Post fehlgeschlagen'); }
                }else{
                    st('error',(d&&d.message)||'Upload fehlgeschlagen');
                    console.error('[media] upload response:', d);
                }
            }catch(err){
                st('error','Upload-Fehler');
                console.error('[media] upload error:', err);
            }
            ev.target.value='';
        };

        // ── Voice ──
        voiceBtn.onclick=function(){ startSpeech(inp,voiceBtn); };
    }

    function getRoomId(){ var m=location.pathname.match(/\/messages\/(\d+)/); return m?m[1]:null; }

    // ── Lightbox ──
    document.addEventListener('click',function(ev){
        if(!ev.target.classList)return;
        if(ev.target.classList.contains('cr-img-preview')){
            var ov=document.createElement('div');
            ov.style.cssText='position:fixed;inset:0;background:rgba(0,0,0,.85);display:flex;align-items:center;justify-content:center;z-index:9999;cursor:zoom-out;padding:16px';
            ov.innerHTML='<img src="'+ev.target.src+'" style="max-width:95%;max-height:90vh;border-radius:8px;object-fit:contain">';
            ov.onclick=function(){ ov.remove(); };
            document.body.appendChild(ov);
        }
    });

    // ── CSS ──
    var s=document.createElement('style'); s.textContent=
'.cr-btns-left{display:flex;align-items:center;gap:2px;flex-shrink:0}'
+'.cr-media-btn{display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;flex-shrink:0;cursor:pointer;border-radius:50%;transition:background .15s;font-size:18px;line-height:1;user-select:none}'
+'.cr-media-btn:hover{background:var(--bg-hover,rgba(255,255,255,.08))}'
+'.cr-media-btn.cr-recording{background:rgba(239,68,68,.2);animation:cr-pulse 1.5s infinite}'
+'@keyframes cr-pulse{0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,.4)}50%{box-shadow:0 0 0 10px rgba(239,68,68,0)}}'
+'.cr-emoji-panel{max-height:260px;overflow-y:auto;background:var(--bg-card,#1e293b);border:1px solid var(--border);border-radius:12px 12px 0 0;z-index:100;box-shadow:0 -4px 24px rgba(0,0,0,.4)}'
+'.cr-emoji-tabs{display:flex;overflow-x:auto;border-bottom:1px solid var(--border);padding:0 4px;position:sticky;top:0;background:var(--bg-card,#1e293b);z-index:1}'
+'.cr-emoji-tabs::-webkit-scrollbar{display:none}'
+'.cr-emoji-tab{padding:8px 10px;font-size:11px;color:var(--text-muted);cursor:pointer;white-space:nowrap;border-bottom:2px solid transparent;flex-shrink:0;user-select:none}'
+'.cr-emoji-tab.active{color:var(--primary);border-bottom-color:var(--primary);font-weight:600}'
+'.cr-emoji-grid{display:flex;flex-wrap:wrap;gap:2px;padding:8px}'
+'.cr-emoji-item{font-size:24px;width:40px;height:40px;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;border-radius:8px;user-select:none}'
+'.cr-emoji-item:hover{background:var(--bg-hover,rgba(255,255,255,.1))}'
+'.cr-emoji-item:active{transform:scale(.9)}'
+'.cr-input-bar{flex-wrap:nowrap!important}'
+'@media(max-width:768px){.cr-media-btn{width:32px!important;height:32px!important;font-size:15px!important}'
+'.cr-emoji-item{width:36px;height:36px;font-size:22px}.cr-emoji-panel{max-height:220px}'
+'.cr-emoji-tab{font-size:10px;padding:6px 7px}'
+'.cr-input-bar{gap:4px!important;padding:8px 10px!important}'
+'#cr-input{font-size:14px!important;padding:8px 12px!important}}';
    document.head.appendChild(s);
})();
