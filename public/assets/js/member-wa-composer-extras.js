/**
 * member-wa-composer-extras.js v1.1
 * v1.1: API.post-Hook statt Button-Hook (zuverlässiger),
 *       injectButtons mit Retry, Banner-Fix bei /dashboard
 *
 * Ergänzt den WA-Feed-Composer (#wa-composer) um:
 *  1. Video-Link Button (YouTube / Vimeo / Wistia / https)
 *  2. "Später posten" Button mit Datums-Picker
 *  3. Auto-Refresh: pollt alle 60s, zeigt Banner bei neuen Posts
 */
(function(){
'use strict';

var _embedUrl = null;

/* ─── 1. VIDEO-LINK ─── */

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

function showVideoDialog(){
    var old = document.getElementById('wce-vlink-ov'); if(old) old.remove();
    var ov = document.createElement('div');
    ov.id = 'wce-vlink-ov';
    ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:flex-end;justify-content:center';
    ov.innerHTML =
        '<div style="background:var(--bg-card,#1a2332);border-radius:16px 16px 0 0;padding:20px 18px 28px;width:100%;max-width:520px">'+
        '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">'+
            '<b style="font-size:15px;color:var(--text)">📹 Video-Link einfügen</b>'+
            '<button id="wce-vclose" style="background:none;border:none;font-size:22px;cursor:pointer;color:var(--text-muted)">✕</button>'+
        '</div>'+
        '<div style="font-size:12px;color:var(--text-muted);margin-bottom:10px">YouTube · Vimeo · Wistia · oder https-Link</div>'+
        '<input id="wce-vurl" type="url" placeholder="https://www.youtube.com/watch?v=..." '+
            'style="width:100%;padding:11px 14px;border:1.5px solid var(--border);border-radius:10px;font-size:14px;box-sizing:border-box;background:var(--bg);color:var(--text);font-family:inherit">'+
        '<div id="wce-vprev" style="margin-top:10px;display:none">'+
            '<iframe id="wce-viframe" src="" style="width:100%;height:180px;border-radius:8px;border:none" allowfullscreen></iframe>'+
        '</div>'+
        '<button id="wce-vsubmit" style="margin-top:14px;width:100%;padding:12px;background:var(--primary,#1a9e7a);color:#fff;border:none;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer">Übernehmen</button>'+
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
        var btn = document.getElementById('wce-vlink-btn');
        if(btn){ btn.style.background = 'rgba(34,197,94,.2)'; btn.style.opacity = '1'; }
        Toast.success('Video-Link bereit – jetzt "Senden" drücken');
    };
    setTimeout(function(){ inp.focus(); }, 50);
}

/* ─── 2. GEPLANTE POSTS ─── */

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
    ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:flex-end;justify-content:center';
    ov.innerHTML =
        '<div style="background:var(--bg-card,#1a2332);border-radius:16px 16px 0 0;padding:20px 18px 28px;width:100%;max-width:520px">'+
        '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">'+
            '<b style="font-size:15px;color:var(--text)">🕐 Wann posten?</b>'+
            '<button id="wce-sclose" style="background:none;border:none;font-size:22px;cursor:pointer;color:var(--text-muted)">✕</button>'+
        '</div>'+
        '<div style="background:var(--bg,#0f1923);border-radius:8px;padding:9px 12px;margin-bottom:14px;font-size:13px;color:var(--text-muted);display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden">'+
            content.substring(0,120).replace(/[<>&]/g,'')+
        '</div>'+
        '<div style="display:flex;gap:7px;margin-bottom:14px;flex-wrap:wrap">'+
            '<button class="wce-sq" data-v="'+todayAt(20)+'" style="background:var(--bg);border:1px solid var(--border);border-radius:20px;padding:6px 12px;font-size:12px;cursor:pointer;color:var(--text)">Heute 20:00</button>'+
            '<button class="wce-sq" data-v="'+tomorrowAt(9)+'" style="background:var(--bg);border:1px solid var(--border);border-radius:20px;padding:6px 12px;font-size:12px;cursor:pointer;color:var(--text)">Morgen 09:00</button>'+
            '<button class="wce-sq" data-v="'+inHours(2)+'" style="background:var(--bg);border:1px solid var(--border);border-radius:20px;padding:6px 12px;font-size:12px;cursor:pointer;color:var(--text)">In 2 Stunden</button>'+
        '</div>'+
        '<label style="font-size:12px;color:var(--text-muted);display:block;margin-bottom:6px">Eigene Zeit:</label>'+
        '<input type="datetime-local" id="wce-sdt" min="'+min+'" value="'+def+'" '+
            'style="width:100%;padding:10px 12px;border:1.5px solid var(--border);border-radius:10px;font-size:14px;box-sizing:border-box;background:var(--bg);color:var(--text);font-family:inherit">'+
        '<div id="wce-ssumm" style="text-align:center;font-size:13px;color:var(--primary,#1a9e7a);margin-top:10px;font-weight:600"></div>'+
        '<button id="wce-ssubmit" style="margin-top:14px;width:100%;padding:12px;background:var(--primary,#1a9e7a);color:#fff;border:none;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer">📅 Planen</button>'+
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
            ov.querySelectorAll('.wce-sq').forEach(function(x){ x.style.background='var(--bg)'; x.style.color='var(--text)'; });
            b.style.background='var(--primary,#1a9e7a)'; b.style.color='#fff';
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
                var ta = document.getElementById('wa-post-ta');
                if(ta){ ta.value=''; ta.dispatchEvent(new Event('input')); }
                var comp = document.getElementById('wa-composer');
                if(comp) comp.classList.remove('open');
                var fab = document.getElementById('wa-fab');
                if(fab) fab.style.display='flex';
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

/* ─── API.post Hook: Video-URL automatisch injizieren ─── */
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
            body.media_type = 'bunny_video'; // re-use existing iframe renderer
        }
        var p = orig(path, body, opts);
        if(isPost && _embedUrl){
            Promise.resolve(p).finally(function(){
                _embedUrl = null;
                var btn = document.getElementById('wce-vlink-btn');
                if(btn){ btn.style.background = ''; btn.style.opacity = '.6'; }
            });
        }
        return p;
    };
})();

/* ─── Buttons in Composer injizieren ─── */

function injectButtons(){
    var comp = document.getElementById('wa-composer');
    if(!comp) return;
    var actions = comp.querySelector('.wa-composer-actions');
    if(!actions) return;
    if(actions.dataset.wcePatched === '1') return;

    var divs = actions.querySelectorAll(':scope > div');
    if(divs.length < 2) return;
    var leftDiv = divs[0];
    var rightDiv = divs[divs.length - 1];
    var sendBtn = document.getElementById('wa-send');
    if(!sendBtn) return;

    actions.dataset.wcePatched = '1';

    // Video-Link Button (links)
    if(!document.getElementById('wce-vlink-btn')){
        var vBtn = document.createElement('button');
        vBtn.id = 'wce-vlink-btn';
        vBtn.type = 'button';
        vBtn.title = 'Video-Link einfügen';
        vBtn.style.cssText = 'background:none;border:none;cursor:pointer;font-size:18px;opacity:.6;padding:2px 6px;border-radius:6px;line-height:1';
        vBtn.textContent = '📹';
        vBtn.onclick = function(e){ e.preventDefault(); e.stopPropagation(); showVideoDialog(); };
        leftDiv.appendChild(vBtn);
    }

    // Später-Button (rechts, vor Send)
    if(!document.getElementById('wce-later-btn')){
        var laterBtn = document.createElement('button');
        laterBtn.id = 'wce-later-btn';
        laterBtn.type = 'button';
        laterBtn.title = 'Geplant posten';
        laterBtn.style.cssText = 'background:none;border:none;cursor:pointer;font-size:18px;opacity:.6;padding:2px 6px;border-radius:6px;line-height:1;margin-right:4px';
        laterBtn.textContent = '🕐';
        laterBtn.onclick = function(e){
            e.preventDefault(); e.stopPropagation();
            var ta = document.getElementById('wa-post-ta');
            var content = (ta?ta.value:'').trim();
            if(!content){ Toast.error('Bitte zuerst Text eingeben'); return; }
            showScheduleDialog(content);
        };
        rightDiv.insertBefore(laterBtn, sendBtn);
    }
}

/* ─── 3. FEED AUTO-REFRESH ─── */

var _lastPostId = 0;
var _checking = false;

async function checkNewPosts(){
    if(_checking) return;
    var path = location.pathname;
    if(path !== '/dashboard' && path !== '/feed') return;
    if(!document.getElementById('wa-msgs')) return;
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
        'background:var(--primary,#1a9e7a);color:#fff;padding:9px 18px;border-radius:20px;'+
        'font-size:13px;font-weight:600;cursor:pointer;box-shadow:0 4px 16px rgba(0,0,0,.3);'+
        'white-space:nowrap';
    b.textContent = '🔄 Neue Beiträge – Tippe zum Aktualisieren';
    b.onclick = function(){
        b.remove();
        if(typeof Router !== 'undefined') Router.navigate('/feed', true);
    };
    document.body.appendChild(b);
    setTimeout(function(){
        var el = document.getElementById('wce-new-banner');
        if(el) el.remove();
    }, 12000);
}

/* ─── Init ─── */

var _obs = new MutationObserver(function(){
    if(document.getElementById('wa-composer')) injectButtons();
});
_obs.observe(document.body, { childList: true, subtree: true });
setTimeout(injectButtons, 800);
setTimeout(injectButtons, 2000);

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

})();
