/**
 * glulando — Bubble Branding Patch v1.0
 * Erweitert admin-bubble-settings um Branding-Bild + Chat-Farbe.
 * Wendet branding_image + chat_color in der Bubble-UI an.
 * 20260322-v001
 */
(function(){

/* ============================================================
   TEIL 1: Admin Bubble-Settings erweitern
   ============================================================ */
var _origGetSettings = null;

// Nach dem Rendern von admin-bubble-settings: Extra-Felder einfuegen
function patchBubbleSettings(){
    // Warten bis bs-save-btn gerendert ist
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

    // Aktuelle Werte aus dem Cache holen
    var chatColor = window._bsbpChatColor || '';
    var brandingImg = window._bsbpBrandingImage || '';

    var chatPresets = ['#6366f1','#3B82F6','#06B6D4','#10B981','#F59E0B','#EF4444','#8B5CF6','#EC4899','#F97316','#14B8A6'];

    var html = '';

    // --- Chat-Farbe Section ---
    html += '<div id="bsbp-branding-section" style="margin-bottom:20px;background:'+bg+';border:1px solid '+border+';border-radius:14px;overflow:hidden;">';
    html += '<div style="padding:14px 20px;border-bottom:1px solid '+borderLight+';">';
    html += '<h3 style="margin:0;font-size:15px;font-weight:600;color:'+txt+'">Chat-Farbe</h3>';
    html += '<p style="margin:3px 0 0;font-size:12px;color:'+txtMuted+'">Farbe der User-Nachrichten in der Bubble. Leer = Bubble-Farbe.</p>';
    html += '</div><div style="padding:20px;">';
    html += '<div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;">';
    html += '<div style="position:relative;width:48px;height:48px;border-radius:12px;overflow:hidden;border:2px solid '+border+';flex-shrink:0;">';
    html += '<input type="color" id="bsbp-chat-color" value="'+(chatColor||'#6366f1')+'" style="width:64px;height:64px;border:none;cursor:pointer;position:absolute;top:-8px;left:-8px;"/>';
    html += '</div>';
    html += '<div id="bsbp-chat-presets" style="display:flex;gap:8px;flex-wrap:wrap;">';
    chatPresets.forEach(function(c){
        html += '<button data-cc="'+c+'" style="width:30px;height:30px;border-radius:8px;border:2px solid '+(c===chatColor?'#fff':'transparent')+';background:'+c+';cursor:pointer;transition:all .2s;" title="'+c+'"></button>';
    });
    html += '</div></div>';
    html += '<div style="margin-top:8px;display:flex;align-items:center;gap:8px;">';
    html += '<span style="font-size:12px;color:'+txtMuted+'" id="bsbp-chat-hex">'+H.esc(chatColor||'Standard (Bubble-Farbe)')+'</span>';
    html += '<button id="bsbp-chat-reset" style="font-size:11px;padding:4px 10px;border-radius:6px;border:1px solid '+border+';background:none;color:'+txtMuted+';cursor:pointer;">Zuruecksetzen</button>';
    html += '</div>';
    html += '</div></div>';

    // --- Branding-Bild Section ---
    html += '<div style="margin-bottom:20px;background:'+bg+';border:1px solid '+border+';border-radius:14px;overflow:hidden;">';
    html += '<div style="padding:14px 20px;border-bottom:1px solid '+borderLight+';">';
    html += '<h3 style="margin:0;font-size:15px;font-weight:600;color:'+txt+'">Branding-Bild</h3>';
    html += '<p style="margin:3px 0 0;font-size:12px;color:'+txtMuted+'">Logo oder Bild, das in der Bubble-Startseite angezeigt wird (unter dem Avatar).</p>';
    html += '</div><div style="padding:20px;">';
    html += '<div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;">';
    html += '<div id="bsbp-brand-preview" style="width:100px;height:50px;border-radius:10px;background:'+bgSec+';display:flex;align-items:center;justify-content:center;overflow:hidden;border:2px solid '+border+';flex-shrink:0;">';
    html += brandingImg ? '<img src="'+H.esc(brandingImg)+'" style="max-width:100%;max-height:100%;object-fit:contain"/>' : '<span style="font-size:11px;color:'+txtMuted+'">Kein Bild</span>';
    html += '</div>';
    html += '<div style="flex:1;min-width:160px;">';
    html += '<label style="display:inline-flex;align-items:center;gap:6px;padding:8px 16px;background:#6366f1;color:#fff;border-radius:8px;cursor:pointer;font-size:13px;font-weight:500;">';
    html += '&#128247; Bild hochladen <input type="file" id="bsbp-brand-file" accept="image/jpeg,image/png,image/gif,image/webp,image/svg+xml" style="display:none;"/>';
    html += '</label>';
    html += '<button id="bsbp-brand-remove" style="margin-left:8px;font-size:13px;padding:8px 12px;border-radius:8px;border:1px solid '+border+';background:none;color:'+txtMuted+';cursor:pointer;'+(brandingImg?'':'display:none;')+'">Entfernen</button>';
    html += '<div style="margin-top:6px;font-size:11px;color:'+txtMuted+'">JPG, PNG, SVG, WebP. Empfohlen: Querformat, transparent.</div>';
    html += '</div></div>';
    html += '</div></div>';

    // Vor dem Save-Button einfuegen
    saveBtn.insertAdjacentHTML('beforebegin', html);

    // --- Events binden ---
    // Chat-Color Presets
    document.getElementById('bsbp-chat-presets')?.addEventListener('click', function(e){
        var btn = e.target.closest('[data-cc]'); if(!btn) return;
        document.getElementById('bsbp-chat-color').value = btn.dataset.cc;
        document.querySelectorAll('#bsbp-chat-presets button').forEach(function(b){b.style.borderColor='transparent'});
        btn.style.borderColor = '#fff';
        window._bsbpChatColor = btn.dataset.cc;
        document.getElementById('bsbp-chat-hex').textContent = btn.dataset.cc;
        updateChatPreview();
    });
    document.getElementById('bsbp-chat-color')?.addEventListener('input', function(){
        document.querySelectorAll('#bsbp-chat-presets button').forEach(function(b){b.style.borderColor='transparent'});
        window._bsbpChatColor = this.value;
        document.getElementById('bsbp-chat-hex').textContent = this.value;
        updateChatPreview();
    });
    document.getElementById('bsbp-chat-reset')?.addEventListener('click', function(){
        window._bsbpChatColor = '';
        document.getElementById('bsbp-chat-hex').textContent = 'Standard (Bubble-Farbe)';
        document.querySelectorAll('#bsbp-chat-presets button').forEach(function(b){b.style.borderColor='transparent'});
        updateChatPreview();
    });

    // Branding-Bild Upload
    document.getElementById('bsbp-brand-file')?.addEventListener('change', async function(e){
        var file = e.target.files[0]; if(!file) return;
        if(file.size > 2*1024*1024){Toast.error('Max 2 MB');return}
        Toast.info('Hochladen...');
        var fd = new FormData(); fd.append('file',file); fd.append('purpose','branding');
        try{
            var res = await fetch(API.base+'/admin/upload/image',{method:'POST',headers:{'Authorization':'Bearer '+State.token},body:fd});
            var json = await res.json();
            if(res.ok && json.data?.url){
                window._bsbpBrandingImage = json.data.url;
                var prev = document.getElementById('bsbp-brand-preview');
                if(prev) prev.innerHTML = '<img src="'+H.esc(json.data.url)+'" style="max-width:100%;max-height:100%;object-fit:contain"/>';
                document.getElementById('bsbp-brand-remove').style.display = '';
                Toast.success('Hochgeladen!');
            } else { Toast.error(json.message||'Fehler'); }
        }catch(_){ Toast.error('Upload-Fehler'); }
        e.target.value = '';
    });
    document.getElementById('bsbp-brand-remove')?.addEventListener('click', function(){
        window._bsbpBrandingImage = '';
        var isDk = document.body.classList.contains('dark');
        var prev = document.getElementById('bsbp-brand-preview');
        if(prev) prev.innerHTML = '<span style="font-size:11px;color:'+(isDk?'#94A3B8':'#64748B')+'">Kein Bild</span>';
        this.style.display = 'none';
    });
}

function updateChatPreview(){
    var cc = window._bsbpChatColor;
    var bc = document.getElementById('bs-bubble-color')?.value || '#6366f1';
    var color = cc || bc;
    // Vorschau-Message in der Preview aktualisieren (falls vorhanden)
    var previewName = document.getElementById('bs-preview-name');
    if(previewName){
        var existing = document.getElementById('bsbp-chat-msg-preview');
        if(!existing){
            var p = previewName.parentElement;
            if(p){
                p.insertAdjacentHTML('afterend','<div id="bsbp-chat-msg-preview" style="margin-top:12px;padding:8px 14px;border-radius:12px;color:#fff;font-size:12px;max-width:180px;text-align:left;">Hallo, wie geht es dir?</div>');
                existing = document.getElementById('bsbp-chat-msg-preview');
            }
        }
        if(existing) existing.style.background = 'linear-gradient(135deg,'+color+','+adjustColor(color,-20)+')';
    }
}

function adjustColor(hex,amt){
    var num = parseInt(hex.replace('#',''),16);
    var r = Math.min(255,Math.max(0,((num>>16)&0xff)+amt));
    var g = Math.min(255,Math.max(0,((num>>8)&0xff)+amt));
    var b = Math.min(255,Math.max(0,(num&0xff)+amt));
    return '#'+((1<<24)+(r<<16)+(g<<8)+b).toString(16).slice(1);
}

// Save-Button patchen: chat_color + branding_image mitschicken
var _origSaveClick = null;
function patchSaveButton(){
    var btn = document.getElementById('bs-save-btn');
    if(!btn || btn._bsbpPatched) return;
    btn._bsbpPatched = true;
    var origListeners = btn.cloneNode(true);

    btn.addEventListener('click', function(e){
        // Payload wird im Original-Handler aufgebaut — wir injizieren unsere Daten
        // Trick: Wir setzen hidden inputs oder erweitern den fetch-Call
    }, true); // capture phase

    // Besser: window._bsGetBrandingData fuer den Save-Handler
    window._bsGetBrandingData = function(){
        return {
            chat_color: window._bsbpChatColor || '',
            branding_image: window._bsbpBrandingImage || ''
        };
    };
}

// Original Save-Handler in admin-bubble-settings nutzt API.patch
// Wir patchen API.patch temporaer um unsere Felder einzuschleusen
var _origApiPatch = null;
function patchApiForBranding(){
    if(_origApiPatch) return;
    _origApiPatch = API.patch.bind(API);
    API.patch = async function(url, data){
        if(url === '/admin/bubble/settings' && typeof window._bsGetBrandingData === 'function'){
            var extra = window._bsGetBrandingData();
            if(extra.chat_color !== undefined) data.chat_color = extra.chat_color;
            if(extra.branding_image !== undefined) data.branding_image = extra.branding_image;
        }
        return _origApiPatch(url, data);
    };
}

// Observer: Warten bis admin-bubble-settings gerendert hat
var _bsbpObserver = null;
function startObserver(){
    if(_bsbpObserver) return;
    _bsbpObserver = new MutationObserver(function(){
        if(location.pathname !== '/admin/bubble-settings') return;
        if(!document.getElementById('bs-save-btn')) return;
        if(document.getElementById('bsbp-branding-section')) return;
        // Settings laden fuer initiale Werte
        loadBrandingData().then(function(){ patchBubbleSettings(); patchSaveButton(); });
    });
    _bsbpObserver.observe(document.body, {childList:true, subtree:true});
}

async function loadBrandingData(){
    if(window._bsbpLoaded) return;
    try{
        var r = await API.get('/admin/bubble/settings');
        if(r){
            window._bsbpChatColor = r.chat_color || '';
            window._bsbpBrandingImage = r.branding_image || '';
            window._bsbpLoaded = true;
        }
    }catch(_){}
}

// Initialisieren
patchApiForBranding();
startObserver();

/* ============================================================
   TEIL 2: Bubble-UI — Branding anwenden
   ============================================================ */
if(typeof BubbleAgent !== 'undefined'){
    // loadCoach erweitern: chat_color + branding_image mitlesen
    var _origLoadCoach = BubbleAgent.loadCoach.bind(BubbleAgent);
    BubbleAgent.loadCoach = async function(){
        await _origLoadCoach();
        try{
            var r = await API.get('/bubble/config');
            if(r?.chat_color) BubbleAgent.coach.chatColor = r.chat_color;
            if(r?.branding_image) BubbleAgent.coach.brandingImage = r.branding_image;
            if(r?.logo_url && !r?.branding_image) BubbleAgent.coach.brandingImage = r.logo_url;
        }catch(_){}
    };

    // renderHome erweitern: Branding-Bild unter dem Greeting anzeigen
    var _origRenderHome = BubbleAgent.renderHome.bind(BubbleAgent);
    BubbleAgent.renderHome = function(){
        _origRenderHome();
        // Branding-Bild einfuegen
        var img = BubbleAgent.coach.brandingImage;
        if(img){
            var sub = document.querySelector('.ba-sub');
            if(sub && !document.getElementById('ba-branding-img')){
                sub.insertAdjacentHTML('afterend',
                    '<div id="ba-branding-img" style="margin-top:10px;margin-bottom:4px;text-align:center;">'+
                    '<img src="'+H.esc(img)+'" style="max-height:36px;max-width:200px;object-fit:contain;opacity:.85;filter:brightness(1.1);" onerror="this.parentElement.remove()"/>'+
                    '</div>'
                );
            }
        }
        // Chat-Farbe als CSS-Variable setzen
        applyChatColor();
    };

    // renderFeature erweitern: Chat-Farbe anwenden
    var _origRenderFeature = BubbleAgent.renderFeature.bind(BubbleAgent);
    BubbleAgent.renderFeature = function(){
        _origRenderFeature();
        setTimeout(applyChatColor, 50);
    };

    // addMessage erweitern: Chat-Farbe direkt auf neue User-Messages
    var _origAddMessage = BubbleAgent.addMessage.bind(BubbleAgent);
    BubbleAgent.addMessage = function(html, type){
        var el = _origAddMessage(html, type);
        if(el && type === 'user'){
            var cc = BubbleAgent.coach.chatColor || BubbleAgent.coach.color;
            if(cc) el.style.background = 'linear-gradient(135deg,'+cc+','+shiftColor(cc,-20)+')';
        }
        return el;
    };

    // send patchen: User-Message-Farbe bei inline-erzeugten Nachrichten
    var _origSend = BubbleAgent.send.bind(BubbleAgent);
    BubbleAgent.send = async function(text){
        await _origSend(text);
        applyChatColor();
    };
}

function applyChatColor(){
    var cc = BubbleAgent?.coach?.chatColor || BubbleAgent?.coach?.color;
    if(!cc) return;
    document.querySelectorAll('.ba-msg-user').forEach(function(el){
        el.style.background = 'linear-gradient(135deg,'+cc+','+shiftColor(cc,-20)+')';
    });
}

function shiftColor(hex,amt){
    if(!hex || hex.length < 7) return hex;
    var num = parseInt(hex.replace('#',''),16);
    var r = Math.min(255,Math.max(0,((num>>16)&0xff)+amt));
    var g = Math.min(255,Math.max(0,((num>>8)&0xff)+amt));
    var b = Math.min(255,Math.max(0,(num&0xff)+amt));
    return '#'+((1<<24)+(r<<16)+(g<<8)+b).toString(16).slice(1);
}

})();
