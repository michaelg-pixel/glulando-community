/**
 * member-wa-composer-extras.js v2.1
 * v2.1: Selektor-frei – greift direkt auf #wa-input / #wa-send-btn zu,
 *       egal in welchem Container. Diagnose-Logs.
 */
(function(){
'use strict';
console.log('[wce] v2.1 loading...');

var _embedUrl = null;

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
    ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:99999;display:flex;align-items:flex-end;justify-content:center';
    ov.innerHTML =
        '<div style="background:#fff;border-radius:16px 16px 0 0;padding:20px 18px 28px;width:100%;max-width:520px">'+
        '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">'+
            '<b style="font-size:15px;color:#111b21">📹 Video-Link einfügen</b>'+
            '<button id="wce-vclose" style="background:none;border:none;font-size:22px;cursor:pointer;color:#54656f">✕</button>'+
        '</div>'+
        '<div style="font-size:12px;color:#54656f;margin-bottom:10px">YouTube · Vimeo · Wistia · oder https-Link</div>'+
        '<input id="wce-vurl" type="url" placeholder="https://www.youtube.com/watch?v=..." '+
            'style="width:100%;padding:11px 14px;border:1.5px solid #d1d7db;border-radius:10px;font-size:14px;box-sizing:border-box;background:#fff;color:#111b21;font-family:inherit">'+
        '<div id="wce-vprev" style="margin-top:10px;display:none">'+
            '<iframe id="wce-viframe" src="" style="width:100%;height:180px;border-radius:8px;border:none" allowfullscreen></iframe>'+
        '</div>'+
        '<button id="wce-vsubmit" style="margin-top:14px;width:100%;padding:12px;background:#00a884;color:#fff;border:none;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer">Übernehmen</button>'+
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
        document.querySelectorAll('.wce-vlink-btn').forEach(function(b){
            b.style.background = 'rgba(0,168,132,.2)';
            b.style.opacity = '1';
        });
        Toast.success('Video bereit – jetzt senden');
    };
    setTimeout(function(){ inp.focus(); }, 50);
}

/* ─── Schedule Dialog ─── */
function pad(n){ return n<10?'0'+n:n; }
function dtStr(d){ return d.getFullYear()+'-'+pad(d.getMonth()+1)+'-'+pad(d.getDate())+'T'+pad(d.getHours())+':'+pad(d.getMinutes()); }
function tomorrowAt(h){ var d=new Date(); d.setDate(d.getDate()+1); d.setHours(h,0,0,0); return dtStr(d); }
function inHours(n){ return dtStr(new Date(Date.now()+n*3600000)); }
function todayAt(h){ var d=new Date(); d.setHours(h,0,0,0); return dtStr(d); }

function showScheduleDialog(content){
    var old = document.getElementById('wce-sched-ov'); if(old) old.remove();
    var min = dtStr(new Date(Date.now()+5*60000));
    var def = tomorrowAt(9);
    var ov = document.createElement('div');
    ov.id = 'wce-sched-ov';
    ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:99999;display:flex;align-items:flex-end;justify-content:center';
    ov.innerHTML =
        '<div style="background:#fff;border-radius:16px 16px 0 0;padding:20px 18px 28px;width:100%;max-width:520px">'+
        '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">'+
            '<b style="font-size:15px;color:#111b21">🕐 Wann posten?</b>'+
            '<button id="wce-sclose" style="background:none;border:none;font-size:22px;cursor:pointer;color:#54656f">✕</button>'+
        '</div>'+
        '<div style="background:#f0f2f5;border-radius:8px;padding:9px 12px;margin-bottom:14px;font-size:13px;color:#54656f;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden">'+
            escHtml(content.substring(0,120))+
        '</div>'+
        '<div style="display:flex;gap:7px;margin-bottom:14px;flex-wrap:wrap">'+
            '<button class="wce-sq" data-v="'+todayAt(20)+'" style="background:#f0f2f5;border:1px solid #d1d7db;border-radius:20px;padding:6px 12px;font-size:12px;cursor:pointer;color:#111b21">Heute 20:00</button>'+
            '<button class="wce-sq" data-v="'+tomorrowAt(9)+'" style="background:#f0f2f5;border:1px solid #d1d7db;border-radius:20px;padding:6px 12px;font-size:12px;cursor:pointer;color:#111b21">Morgen 09:00</button>'+
            '<button class="wce-sq" data-v="'+inHours(2)+'" style="background:#f0f2f5;border:1px solid #d1d7db;border-radius:20px;padding:6px 12px;font-size:12px;cursor:pointer;color:#111b21">In 2 Stunden</button>'+
        '</div>'+
        '<label style="font-size:12px;color:#54656f;display:block;margin-bottom:6px">Eigene Zeit:</label>'+
        '<input type="datetime-local" id="wce-sdt" min="'+min+'" value="'+def+'" '+
            'style="width:100%;padding:10px 12px;border:1.5px solid #d1d7db;border-radius:10px;font-size:14px;box-sizing:border-box;background:#fff;color:#111b21;font-family:inherit">'+
        '<div id="wce-ssumm" style="text-align:center;font-size:13px;color:#00a884;margin-top:10px;font-weight:600"></div>'+
        '<button id="wce-ssubmit" style="margin-top:14px;width:100%;padding:12px;background:#00a884;color:#fff;border:none;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer">📅 Planen</button>'+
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
            ov.querySelectorAll('.wce-sq').forEach(function(x){ x.style.background='#f0f2f5'; x.style.color='#111b21'; });
            b.style.background='#00a884'; b.style.color='#fff';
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
            var res = await API.post('/posts', { content: content, scheduled_at: new Date(val).toISOString() });
            if(res){
                ov.remove();
                ['wa-input','wa-post-ta'].forEach(function(id){
                    var ta = document.getElementById(id);
                    if(ta){ ta.value=''; ta.dispatchEvent(new Event('input')); }
                });
                Toast.success('📅 Geplant für '+new Date(val).toLocaleString('de-DE',{day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'}));
            } else {
                Toast.error('Fehler beim Planen');
                sub.disabled=false; sub.textContent='📅 Planen';
            }
        }catch(err){
            Toast.error(err && err.message || 'Fehler');
            sub.disabled=false; sub.textContent='📅 Planen';
        }
    };
}

/* ─── API.post Hook ─── */
(function hookAPI(){
    if(typeof API==='undefined' || !API.post){ setTimeout(hookAPI, 200); return; }
    if(API._wceHooked) return;
    API._wceHooked = true;
    var orig = API.post.bind(API);
    API.post = function(path, body, opts){
        var isPost = (path === '/posts' || path === 'posts');
        if(isPost && _embedUrl){
            body = body || {};
            body.media_url = _embedUrl;
            body.media_type = 'bunny_video';
        }
        var p = orig(path, body, opts);
        if(isPost && _embedUrl){
            Promise.resolve(p).finally(function(){
                _embedUrl = null;
                document.querySelectorAll('.wce-vlink-btn').forEach(function(b){
                    b.style.background = '';
                    b.style.opacity = '.6';
                });
            });
        }
        return p;
    };
    console.log('[wce] API.post hook installed');
})();

/* ─── Inject Buttons – SELEKTOR-FREI ─── */

function makeBtn(emoji, title, cls, handler){
    var b = document.createElement('button');
    b.type = 'button';
    b.className = cls;
    b.title = title;
    b.textContent = emoji;
    b.style.cssText = 'background:none;border:none;cursor:pointer;font-size:20px;opacity:.7;padding:0 6px;line-height:1;flex-shrink:0;align-self:center';
    b.onclick = function(e){ e.preventDefault(); e.stopPropagation(); handler(); };
    return b;
}

function injectIntoComposer(){
    // Finde alle wa-input + wa-send-btn Paare die noch nicht gepatched sind
    var input = document.getElementById('wa-input');
    var send = document.getElementById('wa-send-btn');
    if(input && send && !send.dataset.wceMarked){
        send.dataset.wceMarked = '1';
        var parent = send.parentElement;
        if(parent){
            // 📹 vor Send einfügen
            var v = makeBtn('📹', 'Video-Link einfügen', 'wce-vlink-btn wce-btn', showVideoDialog);
            // 🕐 vor Send
            var l = makeBtn('🕐', 'Geplant posten', 'wce-later-btn wce-btn', function(){
                var c = (input.value||'').trim();
                if(!c){ Toast.error('Bitte zuerst Text eingeben'); return; }
                showScheduleDialog(c);
            });
            parent.insertBefore(v, send);
            parent.insertBefore(l, send);
            console.log('[wce] Buttons injected (wa-input)');
        }
    }

    // /feed Composer
    var ta = document.getElementById('wa-post-ta');
    var sendFeed = document.getElementById('wa-send');
    if(ta && sendFeed && !sendFeed.dataset.wceMarked){
        sendFeed.dataset.wceMarked = '1';
        var parent2 = sendFeed.parentElement;
        if(parent2){
            var v2 = makeBtn('📹', 'Video-Link einfügen', 'wce-vlink-btn wce-btn', showVideoDialog);
            var l2 = makeBtn('🕐', 'Geplant posten', 'wce-later-btn wce-btn', function(){
                var c = (ta.value||'').trim();
                if(!c){ Toast.error('Bitte zuerst Text eingeben'); return; }
                showScheduleDialog(c);
            });
            parent2.insertBefore(v2, sendFeed);
            parent2.insertBefore(l2, sendFeed);
            console.log('[wce] Buttons injected (wa-post-ta)');
        }
    }
}

/* ─── Auto-Refresh Polling ─── */
var _lastPostId = 0;
var _checking = false;

async function checkNewPosts(){
    if(_checking) return;
    var path = location.pathname;
    if(path !== '/dashboard' && path !== '/feed') return;
    if(typeof API === 'undefined' || !API.get) return;
    var hasFeed = document.getElementById('wa-msgs') ||
                  document.getElementById('cf-feed-list');
    if(!hasFeed) return;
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

var _obs = new MutationObserver(injectIntoComposer);
_obs.observe(document.body, { childList: true, subtree: true });
setTimeout(injectIntoComposer, 500);
setTimeout(injectIntoComposer, 1500);
setTimeout(injectIntoComposer, 3000);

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

console.log('[wce] v2.1 ready');

// Diagnose-Helper für Debugging in Konsole
window.wceDebug = function(){
    return {
        version: '2.1',
        waInput: !!document.getElementById('wa-input'),
        waSendBtn: !!document.getElementById('wa-send-btn'),
        waPostTa: !!document.getElementById('wa-post-ta'),
        waSend: !!document.getElementById('wa-send'),
        waCtFoot: document.querySelectorAll('.wa-ct-foot').length,
        injectedBtns: document.querySelectorAll('.wce-btn').length,
        apiHooked: typeof API !== 'undefined' && !!API._wceHooked
    };
};

})();
