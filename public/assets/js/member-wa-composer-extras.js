/**
 * member-wa-composer-extras.js v3.0
 * v3.0 (27.07.2026): DARK-MODE — saemtliche Farben lagen als Inline-Styles auf
 *       den Elementen (Buttons #f3f4f6/#374151, Dialoge #fff/#111b21, Chips
 *       #f0f2f5, Aktiv-Zustand #d1fae5/#065f46). Inline schlaegt jedes
 *       Stylesheet, d.h. mit body.dark (member-dark-toggle.js v2.0) blieben
 *       "Video-Link"/"Geplant" helle Chips und beide Bottom-Sheets strahlend
 *       weiss. Neu: Klassen + Custom Properties auf body, Dark-Set auf
 *       body.dark. Light-Werte sind 1:1 die bisherigen.
 *       Hover/Aktiv laufen jetzt ueber CSS bzw. .wce-active statt ueber
 *       style.background — dadurch fallen auch die mouseenter/leave-Handler weg.
 * v2.9 (24.05.2026): GUARD — injiziert keine Composer-Buttons mehr in fremde
 *       Modals (z.B. "Neuer Gruppen-Chat" #cg-modal-wrap). Vorher wurde das
 *       Bild-Upload-Input des Modals (cg-av-file) als Anker missbraucht →
 *       Video-Link/Geplant (+ angehängte Umfrage) leakten ins Modal.
 * v2.8 (11.05.2026): CROSS-COMMUNITY-FIX — Schedule-Body bekommt jetzt webapp_id
 *       aus localStorage.gl_last_community. Damit landet der geplante Post in der
 *       aktiv angezeigten Community, nicht in der Heim-Webapp des Tenants.
 * v2.7: Schedule-Endpoint /community/schedule-post (kein Admin/Feature-Lock)
 */
(function(){
'use strict';
console.log('[wce] v3.0 loading...');

var _embedUrl = null;

/* ─── v3.0: Styles + Farb-Tokens ─── */
function injectCSS(){
    if(document.getElementById('wce-css')) return;
    var s = document.createElement('style');
    s.id = 'wce-css';
    s.textContent =
        'body{--wce-chip-bg:#f3f4f6;--wce-chip-text:#374151;--wce-chip-hover:#e5e7eb;'+
        '--wce-active-bg:#d1fae5;--wce-active-text:#065f46;'+
        '--wce-sheet-bg:#fff;--wce-sheet-text:#111b21;--wce-sheet-muted:#54656f;'+
        '--wce-sheet-border:#d1d7db;--wce-sheet-soft:#f0f2f5}'+
        'body.dark{--wce-chip-bg:#253345;--wce-chip-text:#e2e8f0;--wce-chip-hover:#31435a;'+
        '--wce-active-bg:#064e3b;--wce-active-text:#6ee7b7;'+
        '--wce-sheet-bg:#1f2c3a;--wce-sheet-text:#e5edf3;--wce-sheet-muted:#94a3b8;'+
        '--wce-sheet-border:#2d3d4d;--wce-sheet-soft:#16212c}'+

        '.wce-btn{background:var(--wce-chip-bg);color:var(--wce-chip-text);border:none;'+
        'border-radius:8px;padding:6px 12px;cursor:pointer;font-size:13px;'+
        'display:inline-flex;align-items:center;gap:6px;font-family:inherit;'+
        'font-weight:500;line-height:1;height:32px;white-space:nowrap;transition:background .15s}'+
        '.wce-btn:hover{background:var(--wce-chip-hover)}'+
        '.wce-btn.wce-active{background:var(--wce-active-bg);color:var(--wce-active-text)}'+
        '.wce-btn-emoji{font-size:15px;line-height:1}'+

        '.wce-ov{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:99999;'+
        'display:flex;align-items:flex-end;justify-content:center}'+
        '.wce-sheet{background:var(--wce-sheet-bg);color:var(--wce-sheet-text);'+
        'border-radius:16px 16px 0 0;padding:20px 18px 28px;width:100%;max-width:520px}'+
        '.wce-sheet-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:14px}'+
        '.wce-sheet-head b{font-size:15px;color:var(--wce-sheet-text)}'+
        '.wce-sheet-close{background:none;border:none;font-size:22px;cursor:pointer;color:var(--wce-sheet-muted)}'+
        '.wce-hint{font-size:12px;color:var(--wce-sheet-muted);margin-bottom:10px}'+
        '.wce-label{font-size:12px;color:var(--wce-sheet-muted);display:block;margin-bottom:6px}'+
        '.wce-input{width:100%;padding:11px 14px;border:1.5px solid var(--wce-sheet-border);'+
        'border-radius:10px;font-size:14px;box-sizing:border-box;background:var(--wce-sheet-bg);'+
        'color:var(--wce-sheet-text);font-family:inherit}'+
        '.wce-input::placeholder{color:var(--wce-sheet-muted)}'+
        'body.dark .wce-input{color-scheme:dark}'+
        '.wce-excerpt{background:var(--wce-sheet-soft);border-radius:8px;padding:9px 12px;'+
        'margin-bottom:14px;font-size:13px;color:var(--wce-sheet-muted);'+
        'display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}'+
        '.wce-sq{background:var(--wce-sheet-soft);border:1px solid var(--wce-sheet-border);'+
        'border-radius:20px;padding:6px 12px;font-size:12px;cursor:pointer;color:var(--wce-sheet-text)}'+
        '.wce-sq.wce-sq-on{background:#00a884;color:#fff;border-color:#00a884}'+
        '.wce-summ{text-align:center;font-size:13px;color:#00a884;margin-top:10px;font-weight:600}'+
        'body.dark .wce-summ{color:#34d399}'+
        '.wce-cta{margin-top:14px;width:100%;padding:12px;background:#00a884;color:#fff;'+
        'border:none;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer}'+
        '.wce-cta:disabled{opacity:.6;cursor:default}';
    document.head.appendChild(s);
}
injectCSS();

function currentWebappId(){
    try{ var v = localStorage.getItem('gl_last_community'); return v ? parseInt(v, 10) || null : null; }
    catch(e){ return null; }
}

function toEmbed(url){
    url = (url||'').trim();
    var yt = url.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/)([a-zA-Z0-9_-]{11})/);
    if(yt) return 'https://www.youtube.com/embed/'+yt[1];
    var vi = url.match(/vimeo\.com\/(\d+)/);
    if(vi) return 'https://player.vimeo.com/video/'+vi[1];
    if(/wistia\.(com|net)/i.test(url)) return url;
    if(/^https?:\/\/.+\.(mp4|webm)/i.test(url)) return url;
    if(/^https:\/\//i.test(url)) return url;
    return null;
}

function escHtml(s){ return (s||'').replace(/[<>&"']/g,function(c){return{'<':'&lt;','>':'&gt;','&':'&amp;','"':'&quot;',"'":'&#39;'}[c];}); }

/* ─── Video-Link Dialog ─── */
function showVideoDialog(){
    var old = document.getElementById('wce-vlink-ov'); if(old) old.remove();
    var ov = document.createElement('div');
    ov.id = 'wce-vlink-ov';
    ov.className = 'wce-ov';
    ov.innerHTML =
        '<div class="wce-sheet">'+
        '<div class="wce-sheet-head">'+
            '<b>📹 Video-Link einfügen</b>'+
            '<button id="wce-vclose" class="wce-sheet-close">✕</button>'+
        '</div>'+
        '<div class="wce-hint">YouTube · Vimeo · Wistia · oder https-Link</div>'+
        '<input id="wce-vurl" type="url" class="wce-input" placeholder="https://www.youtube.com/watch?v=...">'+
        '<div id="wce-vprev" style="margin-top:10px;display:none">'+
            '<iframe id="wce-viframe" src="" style="width:100%;height:180px;border-radius:8px;border:none" allowfullscreen></iframe>'+
        '</div>'+
        '<button id="wce-vsubmit" class="wce-cta">Übernehmen</button>'+
        '</div>';
    document.body.appendChild(ov);
    var inp = ov.querySelector('#wce-vurl');
    var prev = ov.querySelector('#wce-vprev');
    var iframe = ov.querySelector('#wce-viframe');
    var t;
    inp.addEventListener('input', function(){
        clearTimeout(t);
        t = setTimeout(function(){
            var e = toEmbed(inp.value.trim());
            if(e){ iframe.src = e; prev.style.display='block'; }
            else{ prev.style.display='none'; }
        }, 600);
    });
    ov.querySelector('#wce-vclose').onclick = function(){ ov.remove(); };
    ov.addEventListener('click', function(e){ if(e.target===ov) ov.remove(); });
    ov.querySelector('#wce-vsubmit').onclick = function(){
        var url = inp.value.trim();
        if(!url){ Toast.error('Bitte URL eingeben'); return; }
        var embed = toEmbed(url);
        if(!embed){ Toast.error('Ungültige URL'); return; }
        _embedUrl = embed;
        ov.remove();
        markVlinkActive(true);
        Toast.success('Video bereit – jetzt "Posten" drücken');
    };
    setTimeout(function(){ inp.focus(); }, 50);
}

/* v3.0: Aktiv-Zustand ueber Klasse statt Inline-Farben */
function markVlinkActive(active){
    document.querySelectorAll('.wce-vlink-btn').forEach(function(b){
        b.classList.toggle('wce-active', !!active);
        if(active) b.dataset.wceActive = '1';
        else delete b.dataset.wceActive;
    });
}

/* ─── Schedule Dialog ─── */
function pad(n){ return n<10?'0'+n:n; }
function dtStr(d){ return d.getFullYear()+'-'+pad(d.getMonth()+1)+'-'+pad(d.getDate())+'T'+pad(d.getHours())+':'+pad(d.getMinutes()); }
function tomorrowAt(h){ var d=new Date(); d.setDate(d.getDate()+1); d.setHours(h,0,0,0); return dtStr(d); }
function inHours(n){ return dtStr(new Date(Date.now()+n*3600000)); }
function todayAt(h){ var d=new Date(); d.setHours(h,0,0,0); return dtStr(d); }

function showScheduleDialog(content, taEl){
    var old = document.getElementById('wce-sched-ov'); if(old) old.remove();
    var min = dtStr(new Date(Date.now()+5*60000));
    var def = tomorrowAt(9);
    var ov = document.createElement('div');
    ov.id = 'wce-sched-ov';
    ov.className = 'wce-ov';
    ov.innerHTML =
        '<div class="wce-sheet">'+
        '<div class="wce-sheet-head">'+
            '<b>🕐 Wann posten?</b>'+
            '<button id="wce-sclose" class="wce-sheet-close">✕</button>'+
        '</div>'+
        '<div class="wce-excerpt">'+ escHtml(content.substring(0,120)) +'</div>'+
        '<div style="display:flex;gap:7px;margin-bottom:14px;flex-wrap:wrap">'+
            '<button class="wce-sq" data-v="'+todayAt(20)+'">Heute 20:00</button>'+
            '<button class="wce-sq" data-v="'+tomorrowAt(9)+'">Morgen 09:00</button>'+
            '<button class="wce-sq" data-v="'+inHours(2)+'">In 2 Stunden</button>'+
        '</div>'+
        '<label class="wce-label">Eigene Zeit:</label>'+
        '<input type="datetime-local" id="wce-sdt" class="wce-input" min="'+min+'" value="'+def+'">'+
        '<div id="wce-ssumm" class="wce-summ"></div>'+
        '<button id="wce-ssubmit" class="wce-cta">📅 Planen</button>'+
        '</div>';
    document.body.appendChild(ov);
    var dti = ov.querySelector('#wce-sdt');
    var summ = ov.querySelector('#wce-ssumm');
    function upd(){
        if(!dti.value){ summ.textContent=''; return; }
        var d = new Date(dti.value);
        summ.textContent = 'Erscheint am '+d.toLocaleDateString('de-DE',{weekday:'long',day:'2-digit',month:'long'})+' um '+d.toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'})+' Uhr';
    }
    dti.addEventListener('input', upd); upd();
    ov.querySelectorAll('.wce-sq').forEach(function(b){
        b.onclick = function(){
            dti.value = b.dataset.v; upd();
            ov.querySelectorAll('.wce-sq').forEach(function(x){ x.classList.remove('wce-sq-on'); });
            b.classList.add('wce-sq-on');
        };
    });
    ov.querySelector('#wce-sclose').onclick = function(){ ov.remove(); };
    ov.addEventListener('click', function(e){ if(e.target===ov) ov.remove(); });
    ov.querySelector('#wce-ssubmit').onclick = async function(){
        var val = dti.value;
        if(!val){ Toast.error('Bitte Datum wählen'); return; }
        var sub = ov.querySelector('#wce-ssubmit');
        sub.disabled=true; sub.textContent='⏳ Wird geplant...';
        try{
            var body = {
                content: content,
                scheduled_at: new Date(val).toISOString(),
                status: 'scheduled'
            };
            /* v2.8: webapp_id aus aktiver Community mitsenden → Cross-Community-Fix */
            var wid = currentWebappId();
            if(wid) body.webapp_id = wid;
            if(_embedUrl){
                body.media_url = _embedUrl;
                body.media_type = 'bunny_video';
            }
            // Eigener Endpoint ohne Admin/Feature-Lock
            var res = await API.post('/community/schedule-post', body);
            if(res){
                ov.remove();
                if(taEl){ taEl.value=''; taEl.dispatchEvent(new Event('input')); }
                _embedUrl = null;
                markVlinkActive(false);
                Toast.success('📅 Geplant für '+new Date(val).toLocaleString('de-DE',{day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'}));
            } else {
                Toast.error('Fehler beim Planen');
                sub.disabled=false; sub.textContent='📅 Planen';
            }
        }catch(err){
            Toast.error((err && err.message) || 'Fehler');
            sub.disabled=false; sub.textContent='📅 Planen';
        }
    };
}

/* ─── API.post Hook (nur fuer Direkt-Posts /posts) ─── */
(function hookAPI(){
    if(typeof API==='undefined' || !API.post){ setTimeout(hookAPI, 200); return; }
    if(API._wceHooked) return;
    API._wceHooked = true;
    var orig = API.post.bind(API);
    API.post = function(path, body, opts){
        var isPost = (path === '/posts' || path === 'posts');
        if(isPost && _embedUrl && body && !body.media_url){
            body.media_url = _embedUrl;
            body.media_type = 'bunny_video';
        }
        var p = orig(path, body, opts);
        if(isPost && _embedUrl){
            Promise.resolve(p).finally(function(){
                _embedUrl = null;
                markVlinkActive(false);
            });
        }
        return p;
    };
    console.log('[wce] API.post hook installed');
})();

/* ─── Inject Buttons ─── */

/* v3.0: keine Inline-Farben mehr, kein mouseenter/leave — alles ueber .wce-btn */
function makeStyledBtn(emoji, label, title, cls, handler){
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'wce-btn ' + (cls||'');
    b.title = title;
    b.innerHTML = '<span class="wce-btn-emoji">'+emoji+'</span><span>'+label+'</span>';
    b.onclick = function(e){ e.preventDefault(); e.stopPropagation(); handler(); };
    return b;
}

/* v2.9: Elemente in fremden Modals (z.B. Gruppen-Chat) ignorieren */
function inForeignModal(el){
    return !!(el && el.closest && el.closest('#cg-modal-wrap, #cg-modal'));
}

function findUploadElement(acceptKeyword){
    var inputs = document.querySelectorAll('input[type="file"]');
    for(var i=0; i<inputs.length; i++){
        var inp = inputs[i];
        var accept = (inp.accept||'').toLowerCase();
        if(accept.indexOf(acceptKeyword) < 0) continue;
        if(inForeignModal(inp)) continue; /* v2.9: nicht im Gruppen-Chat-Modal */
        var wrapper = inp.closest('label') || inp.closest('button') || inp.parentElement;
        if(wrapper && wrapper.offsetParent && !wrapper.classList.contains('wce-btn')) return wrapper;
    }
    return null;
}

function findVisibleByText(text){
    var els = document.querySelectorAll('button, label, div, span, a');
    for(var i=0; i<els.length; i++){
        var el = els[i];
        if(!el.offsetParent) continue;
        if(el.classList && el.classList.contains('wce-btn')) continue;
        if(inForeignModal(el)) continue; /* v2.9 */
        var txt = (el.textContent||'').replace(/[^\wäöüÄÖÜß]/g,'').trim();
        if(txt === text) return el;
    }
    return null;
}

function tryInject(taId, sendId){
    var ta = document.getElementById(taId);
    var send = document.getElementById(sendId);
    if(!ta || !send) return false;

    var existingLeft = document.querySelector('.wce-btn[data-wce-pos="left"]');
    if(existingLeft && existingLeft.offsetParent) return false;

    var bildEl = findUploadElement('image') || findVisibleByText('Bild');
    if(!bildEl || !bildEl.parentNode){
        return false;
    }
    /* v2.9 GUARD: niemals in fremde Modals injizieren (Endlos-Loop-Schutz) */
    if(inForeignModal(bildEl)) return false;

    document.querySelectorAll('.wce-btn').forEach(function(b){ b.remove(); });

    var videoEl = findUploadElement('video') || findVisibleByText('Video');
    if(videoEl && videoEl.parentNode === bildEl.parentNode){
        videoEl.remove();
    }

    var v = makeStyledBtn('📹', 'Video-Link', 'Video als Link einfügen (YouTube, Vimeo)', 'wce-vlink-btn', showVideoDialog);
    var l = makeStyledBtn('🕐', 'Geplant', 'Beitrag für später planen', 'wce-later-btn', function(){
        var c = (ta.value||'').trim();
        if(!c){ Toast.error('Bitte zuerst Text eingeben'); return; }
        showScheduleDialog(c, ta);
    });
    v.dataset.wcePos = 'left';
    l.dataset.wcePos = 'left';

    /* v3.0: laufenden Video-Link-Zustand am neu gebauten Button spiegeln */
    if(_embedUrl){ v.classList.add('wce-active'); v.dataset.wceActive = '1'; }

    bildEl.parentNode.insertBefore(v, bildEl.nextSibling);
    bildEl.parentNode.insertBefore(l, v.nextSibling);
    send.dataset.wceMarked = '1';
    console.log('[wce] Buttons placed LEFT after Bild');
    return true;
}

function injectAll(){
    tryInject('wfc-ta', 'wfc-send');
    tryInject('wa-input', 'wa-send-btn');
    tryInject('wa-post-ta', 'wa-send');
    tryInject('cf-post-ta', 'cf-send');
}

/* ─── Auto-Refresh Polling ─── */
var _lastPostId = 0;
var _checking = false;

async function checkNewPosts(){
    if(_checking) return;
    var path = location.pathname;
    if(path !== '/dashboard' && path !== '/feed') return;
    if(typeof API === 'undefined' || !API.get) return;
    _checking = true;
    try{
        var r = await API.get('/feed?page=1&limit=1');
        var posts = r && r.posts;
        if(!posts || !posts.length){ _checking=false; return; }
        var latest = posts[0].id;
        if(_lastPostId === 0){
            _lastPostId = latest;
        } else if(latest > _lastPostId){
            _lastPostId = latest;
            showNewPostsBanner();
        }
    }catch(e){}
    _checking = false;
}

function showNewPostsBanner(){
    if(document.getElementById('wce-new-banner')) return;
    var b = document.createElement('div');
    b.id = 'wce-new-banner';
    b.style.cssText = 'position:fixed;top:70px;left:50%;transform:translateX(-50%);z-index:8888;'+
        'background:#00a884;color:#fff;padding:9px 18px;border-radius:20px;'+
        'font-size:13px;font-weight:600;cursor:pointer;box-shadow:0 4px 16px rgba(0,0,0,.3);'+
        'white-space:nowrap';
    b.textContent = '🔄 Neue Beiträge – Tippe zum Aktualisieren';
    b.onclick = function(){
        b.remove();
        if(typeof WaContent !== 'undefined' && WaContent.reloadCurrent){
            WaContent.reloadCurrent();
        } else {
            location.reload();
        }
    };
    document.body.appendChild(b);
    setTimeout(function(){
        var el = document.getElementById('wce-new-banner');
        if(el) el.remove();
    }, 12000);
}

/* ─── Init ─── */

var _obs = new MutationObserver(injectAll);
_obs.observe(document.body, { childList: true, subtree: true });
setTimeout(injectAll, 500);
setTimeout(injectAll, 1500);
setTimeout(injectAll, 3000);

setInterval(checkNewPosts, 60000);

var _lastPath = '';
setInterval(function(){
    var p = location.pathname;
    if(p !== _lastPath){
        _lastPath = p;
        _lastPostId = 0;
        var old = document.getElementById('wce-new-banner');
        if(old) old.remove();
    }
}, 500);

console.log('[wce] v3.0 ready');

window.wceDebug = function(){
    var bildUpload = findUploadElement('image');
    var videoUpload = findUploadElement('video');
    return {
        version: '3.0',
        dark: document.body.classList.contains('dark'),
        currentWebappId: currentWebappId(),
        wfcTa: !!document.getElementById('wfc-ta'),
        wfcSend: !!document.getElementById('wfc-send'),
        bildUpload: bildUpload ? bildUpload.tagName+'#'+bildUpload.id+'.'+bildUpload.className : null,
        videoUpload: videoUpload ? videoUpload.tagName+'#'+videoUpload.id+'.'+videoUpload.className : null,
        injectedBtns: document.querySelectorAll('.wce-btn').length,
        leftBtns: document.querySelectorAll('.wce-btn[data-wce-pos="left"]').length,
        apiHooked: typeof API !== 'undefined' && !!API._wceHooked
    };
};

})();
