/**
 * glulando — Bubble Branding Patch v1.1
 * v1.1: FIX async renderHome, Theme-Toggle in Input-Bar
 * Erweitert admin-bubble-settings um Branding-Bild + Chat-Farbe.
 * Wendet branding_image + chat_color in der Bubble-UI an.
 * 20260322-v002
 */
(function(){

/* ============================================================
   TEIL 1: Admin Bubble-Settings erweitern
   ============================================================ */
function patchBubbleSettings(){
    var saveBtn = document.getElementById('bs-save-btn');
    if(!saveBtn) return;
    var wrap = document.getElementById('bs-wrap');
    if(!wrap || wrap.querySelector('#bsbp-branding-section')) return;

    var isDark = document.body.classList.contains('dark');
    var bg = isDark ? '#1E293B' : '#fff';
    var bgSec = isDark ? '#0F172A' : '#F1F5F9';
    var border = isDark ? 'rgba(255,255,255,.1)' : 'rgba(0,0,0,.1)';
    var borderLight = isDark ? 'rgba(255,255,255,.06)' : 'rgba(0,0,0,.06)';
    var txt = isDark ? '#F1F5F9' : '#1E293B';
    var txtMuted = isDark ? '#94A3B8' : '#64748B';
    var chatColor = window._bsbpChatColor || '';
    var brandingImg = window._bsbpBrandingImage || '';
    var presets = ['#6366f1','#3B82F6','#06B6D4','#10B981','#F59E0B','#EF4444','#8B5CF6','#EC4899','#F97316','#14B8A6'];

    var html = '<div id="bsbp-branding-section" style="margin-bottom:20px;background:'+bg+';border:1px solid '+border+';border-radius:14px;overflow:hidden;">'
      +'<div style="padding:14px 20px;border-bottom:1px solid '+borderLight+';"><h3 style="margin:0;font-size:15px;font-weight:600;color:'+txt+'">Chat-Farbe</h3>'
      +'<p style="margin:3px 0 0;font-size:12px;color:'+txtMuted+'">Farbe der User-Nachrichten. Leer = Bubble-Farbe.</p></div>'
      +'<div style="padding:20px;"><div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;">'
      +'<div style="position:relative;width:48px;height:48px;border-radius:12px;overflow:hidden;border:2px solid '+border+';flex-shrink:0;">'
      +'<input type="color" id="bsbp-chat-color" value="'+(chatColor||'#6366f1')+'" style="width:64px;height:64px;border:none;cursor:pointer;position:absolute;top:-8px;left:-8px;"/></div>'
      +'<div id="bsbp-chat-presets" style="display:flex;gap:8px;flex-wrap:wrap;">'
      +presets.map(function(c){return '<button data-cc="'+c+'" style="width:30px;height:30px;border-radius:8px;border:2px solid '+(c===chatColor?'#fff':'transparent')+';background:'+c+';cursor:pointer;transition:all .2s;"></button>'}).join('')
      +'</div></div><div style="margin-top:8px;display:flex;align-items:center;gap:8px;">'
      +'<span style="font-size:12px;color:'+txtMuted+'" id="bsbp-chat-hex">'+H.esc(chatColor||'Standard (Bubble-Farbe)')+'</span>'
      +'<button id="bsbp-chat-reset" style="font-size:11px;padding:4px 10px;border-radius:6px;border:1px solid '+border+';background:none;color:'+txtMuted+';cursor:pointer;">Zuruecksetzen</button>'
      +'</div></div></div>';

    html += '<div style="margin-bottom:20px;background:'+bg+';border:1px solid '+border+';border-radius:14px;overflow:hidden;">'
      +'<div style="padding:14px 20px;border-bottom:1px solid '+borderLight+';"><h3 style="margin:0;font-size:15px;font-weight:600;color:'+txt+'">Branding-Bild</h3>'
      +'<p style="margin:3px 0 0;font-size:12px;color:'+txtMuted+'">Logo/Bild in der Bubble-Startseite (unter Avatar). Leer = Logo aus Branding.</p></div>'
      +'<div style="padding:20px;"><div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;">'
      +'<div id="bsbp-brand-preview" style="width:100px;height:50px;border-radius:10px;background:'+bgSec+';display:flex;align-items:center;justify-content:center;overflow:hidden;border:2px solid '+border+';flex-shrink:0;">'
      +(brandingImg?'<img src="'+H.esc(brandingImg)+'" style="max-width:100%;max-height:100%;object-fit:contain"/>':'<span style="font-size:11px;color:'+txtMuted+'">Kein Bild</span>')
      +'</div><div style="flex:1;min-width:160px;">'
      +'<label style="display:inline-flex;align-items:center;gap:6px;padding:8px 16px;background:#6366f1;color:#fff;border-radius:8px;cursor:pointer;font-size:13px;font-weight:500;">'
      +'&#128247; Upload <input type="file" id="bsbp-brand-file" accept="image/*" style="display:none;"/></label>'
      +'<button id="bsbp-brand-remove" style="margin-left:8px;font-size:13px;padding:8px 12px;border-radius:8px;border:1px solid '+border+';background:none;color:'+txtMuted+';cursor:pointer;'+(brandingImg?'':'display:none;')+'">Entfernen</button>'
      +'<div style="margin-top:6px;font-size:11px;color:'+txtMuted+'">Empfohlen: Querformat, transparent.</div>'
      +'</div></div></div></div>';

    saveBtn.insertAdjacentHTML('beforebegin', html);
    bindBrandingEvents();
}

function bindBrandingEvents(){
    document.getElementById('bsbp-chat-presets')?.addEventListener('click',function(e){
        var btn=e.target.closest('[data-cc]');if(!btn)return;
        document.getElementById('bsbp-chat-color').value=btn.dataset.cc;
        document.querySelectorAll('#bsbp-chat-presets button').forEach(function(b){b.style.borderColor='transparent'});
        btn.style.borderColor='#fff';window._bsbpChatColor=btn.dataset.cc;
        document.getElementById('bsbp-chat-hex').textContent=btn.dataset.cc;
    });
    document.getElementById('bsbp-chat-color')?.addEventListener('input',function(){
        document.querySelectorAll('#bsbp-chat-presets button').forEach(function(b){b.style.borderColor='transparent'});
        window._bsbpChatColor=this.value;document.getElementById('bsbp-chat-hex').textContent=this.value;
    });
    document.getElementById('bsbp-chat-reset')?.addEventListener('click',function(){
        window._bsbpChatColor='';document.getElementById('bsbp-chat-hex').textContent='Standard (Bubble-Farbe)';
        document.querySelectorAll('#bsbp-chat-presets button').forEach(function(b){b.style.borderColor='transparent'});
    });
    document.getElementById('bsbp-brand-file')?.addEventListener('change',async function(e){
        var file=e.target.files[0];if(!file)return;
        if(file.size>2*1024*1024){Toast.error('Max 2 MB');return}
        Toast.info('Hochladen...');
        var fd=new FormData();fd.append('file',file);fd.append('purpose','branding');
        try{
            var res=await fetch(API.base+'/admin/upload/image',{method:'POST',headers:{'Authorization':'Bearer '+State.token},body:fd});
            var json=await res.json();
            if(res.ok&&json.data?.url){
                window._bsbpBrandingImage=json.data.url;
                var prev=document.getElementById('bsbp-brand-preview');
                if(prev)prev.innerHTML='<img src="'+H.esc(json.data.url)+'" style="max-width:100%;max-height:100%;object-fit:contain"/>';
                document.getElementById('bsbp-brand-remove').style.display='';
                Toast.success('Hochgeladen!');
            }else{Toast.error(json.message||'Fehler')}
        }catch(_){Toast.error('Upload-Fehler')}
        e.target.value='';
    });
    document.getElementById('bsbp-brand-remove')?.addEventListener('click',function(){
        window._bsbpBrandingImage='';
        var isDk=document.body.classList.contains('dark');
        var prev=document.getElementById('bsbp-brand-preview');
        if(prev)prev.innerHTML='<span style="font-size:11px;color:'+(isDk?'#94A3B8':'#64748B')+'">Kein Bild</span>';
        this.style.display='none';
    });
}

// API.patch interceptor: Branding-Daten mitschicken
var _origApiPatch=null;
function patchApiForBranding(){
    if(_origApiPatch)return;
    _origApiPatch=API.patch.bind(API);
    API.patch=async function(url,data){
        if(url==='/admin/bubble/settings'&&typeof window._bsGetBrandingData==='function'){
            var extra=window._bsGetBrandingData();
            if(extra.chat_color!==undefined)data.chat_color=extra.chat_color;
            if(extra.branding_image!==undefined)data.branding_image=extra.branding_image;
        }
        return _origApiPatch(url,data);
    };
}

// Observer fuer admin-bubble-settings
var _bsbpObs=null;
function startObserver(){
    if(_bsbpObs)return;
    _bsbpObs=new MutationObserver(function(){
        if(location.pathname!=='/admin/bubble-settings')return;
        if(!document.getElementById('bs-save-btn'))return;
        if(document.getElementById('bsbp-branding-section'))return;
        loadBrandingData().then(function(){
            patchBubbleSettings();
            window._bsGetBrandingData=function(){
                return{chat_color:window._bsbpChatColor||'',branding_image:window._bsbpBrandingImage||''};
            };
        });
    });
    _bsbpObs.observe(document.body,{childList:true,subtree:true});
}

async function loadBrandingData(){
    if(window._bsbpLoaded)return;
    try{
        var r=await API.get('/admin/bubble/settings');
        if(r){window._bsbpChatColor=r.chat_color||'';window._bsbpBrandingImage=r.branding_image||'';window._bsbpLoaded=true;}
    }catch(_){}
}

patchApiForBranding();
startObserver();

/* ============================================================
   TEIL 2: Bubble-UI — Branding + Chat-Farbe + Theme-Toggle fix
   ============================================================ */
if(typeof BubbleAgent==='undefined')return;

// loadCoach: Extra-Felder aus /bubble/config mitlesen
var _origLC=BubbleAgent.loadCoach.bind(BubbleAgent);
BubbleAgent.loadCoach=async function(){
    await _origLC();
    // Zweiter Call — klein, aber noetig da Original die neuen Felder ignoriert
    try{
        var r=await API.get('/bubble/config');
        if(r){
            if(r.chat_color)this.coach.chatColor=r.chat_color;
            if(r.branding_image)this.coach.brandingImage=r.branding_image;
            else if(r.logo_url)this.coach.brandingImage=r.logo_url;
        }
    }catch(_){}
};

// renderHome: ASYNC + Branding-Bild + Theme-Toggle in Input-Bar
var _origRH=BubbleAgent.renderHome.bind(BubbleAgent);
BubbleAgent.renderHome=async function(){
    await _origRH(); // <-- WICHTIG: await! color-sync-patch ist async

    // 1) Branding-Bild unter dem Greeting einfuegen
    var img=this.coach.brandingImage;
    if(img&&!document.getElementById('ba-branding-img')){
        var sub=document.querySelector('.ba-sub');
        if(sub){
            sub.insertAdjacentHTML('afterend',
                '<div id="ba-branding-img" style="margin-top:10px;margin-bottom:4px;text-align:center;">'
                +'<img src="'+H.esc(img)+'" style="max-height:40px;max-width:220px;object-fit:contain;opacity:.85;filter:brightness(1.15);" onerror="this.parentElement.remove()"/>'
                +'</div>');
        }
    }

    // 2) Theme-Toggle aus Topbar in Input-Bar verschieben (links vom Mic)
    var themeBtn=document.getElementById('ba-theme-toggle');
    var inputBar=document.querySelector('.ba-input-bar');
    if(themeBtn&&inputBar){
        themeBtn.remove();
        // Neuen kompakten Toggle erstellen
        var tb=document.createElement('button');
        tb.id='ba-theme-toggle';
        tb.className='ba-mic'; // gleicher Style wie Mic-Button
        tb.title='Hell/Dunkel';
        var isDk=document.body.classList.contains('dark');
        tb.textContent=isDk?'\u2600':'\uD83C\uDF19';
        tb.addEventListener('click',function(){
            var d=document.body.classList.toggle('dark');
            document.documentElement.classList.toggle('dark',d);
            localStorage.setItem('gl_dark',d?'1':'0');
            tb.textContent=d?'\u2600':'\uD83C\uDF19';
        });
        // Vor dem Input einfuegen (ganz links in der Bar)
        var input=inputBar.querySelector('input');
        if(input)inputBar.insertBefore(tb,input);
    }

    // 3) Chat-Farbe anwenden
    applyChatColor();
};

// renderFeature: Chat-Farbe
var _origRF=BubbleAgent.renderFeature.bind(BubbleAgent);
BubbleAgent.renderFeature=function(){
    _origRF();
    setTimeout(applyChatColor,50);
};

// addMessage: Chat-Farbe auf neue User-Messages
var _origAM=BubbleAgent.addMessage.bind(BubbleAgent);
BubbleAgent.addMessage=function(html,type){
    var el=_origAM(html,type);
    if(el&&type==='user'){
        var cc=this.coach.chatColor||this.coach.color;
        if(cc)el.style.background='linear-gradient(135deg,'+cc+','+shiftColor(cc,-20)+')';
    }
    return el;
};

// send: Chat-Farbe nach Antwort nochmal anwenden
var _origSend=BubbleAgent.send.bind(BubbleAgent);
BubbleAgent.send=async function(text){
    await _origSend(text);
    applyChatColor();
};

function applyChatColor(){
    var cc=BubbleAgent?.coach?.chatColor||BubbleAgent?.coach?.color;
    if(!cc)return;
    document.querySelectorAll('.ba-msg-user').forEach(function(el){
        el.style.background='linear-gradient(135deg,'+cc+','+shiftColor(cc,-20)+')';
    });
}

function shiftColor(hex,amt){
    if(!hex||hex.length<7)return hex;
    var num=parseInt(hex.replace('#',''),16);
    var r=Math.min(255,Math.max(0,((num>>16)&0xff)+amt));
    var g=Math.min(255,Math.max(0,((num>>8)&0xff)+amt));
    var b=Math.min(255,Math.max(0,(num&0xff)+amt));
    return '#'+((1<<24)+(r<<16)+(g<<8)+b).toString(16).slice(1);
}

})();
