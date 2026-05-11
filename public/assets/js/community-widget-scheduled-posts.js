/**
 * community-widget-scheduled-posts.js v1.3
 * v1.3 (11.05.2026): CROSS-COMMUNITY-FIX — PATCH/DELETE schicken webapp_id als
 *       Query-Param mit, damit Edit/Löschen in der richtigen Community greift.
 *       Frontend filtert das Widget bereits via webapp_id; Backend brauchte aber
 *       ebenfalls den Hinweis, sonst wurde via Heim-Webapp des Tenants gesucht
 *       → Post nicht gefunden → Fehler.
 * v1.2 (11.05.2026): TIMEZONE-FIX — DB-Strings werden jetzt als UTC interpretiert
 *       (Append "Z" wenn kein Offset). Das ist die Frontend-Seite zu Controller v3.2.
 *       Vorher: DB lieferte "2026-05-11 09:00:00" → new Date() parste als Browser-
 *       lokal → falsche Anzeige + falsches datetime-local Default.
 * v1.1: + Edit-Modal laedt frisch wenn Cache leer/abgelaufen
 *       + Drag-Prevention auf Action-Buttons
 * v1.0: Renderer + Edit/Delete fuer User-Widget "my_scheduled_posts"
 *
 * Edit:   PATCH /community/schedule-post/{id}
 * Delete: DELETE /community/schedule-post/{id}
 */
(function(){
'use strict';

var CACHE = { posts: null, ts: 0 };
var CACHE_TTL_MS = 8000;

function esc(s){ return !s?'':String(s).replace(/[&<>"']/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];}); }
function pad(n){ return n<10?'0'+n:n; }

function currentWebappId(){
    try{ return localStorage.getItem('gl_last_community') || null; }catch(e){ return null; }
}
function widQS(){
    var w = currentWebappId();
    return w ? ('?webapp_id=' + w) : '';
}

/* v1.2: DB-Strings ohne TZ-Info als UTC behandeln */
function parseDbDate(s){
    if(!s) return null;
    var t = String(s);
    if (t.length >= 19 && !t.endsWith('Z') && !/[+-]\d{2}:?\d{2}$/.test(t)) {
        t = t.replace(' ', 'T') + 'Z';
    } else {
        t = t.replace(' ', 'T');
    }
    var d = new Date(t);
    return isNaN(d.getTime()) ? null : d;
}

function fmt(dt){
    var d = parseDbDate(dt);
    if(!d) return esc(dt||'');
    return d.toLocaleDateString('de-DE',{day:'2-digit',month:'2-digit'}) + ' ' + d.toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'});
}

function toLocalInput(dtStr){
    var d = parseDbDate(dtStr);
    if(!d) return '';
    return d.getFullYear()+'-'+pad(d.getMonth()+1)+'-'+pad(d.getDate())+'T'+pad(d.getHours())+':'+pad(d.getMinutes());
}

async function fetchPosts(force){
    if(!force && CACHE.posts && (Date.now()-CACHE.ts) < CACHE_TTL_MS) return CACHE.posts;
    try{
        var r = await API.get('/me/widgets'+widQS());
        var widgets = (r && r.widgets) || [];
        var w = widgets.find(function(x){ return x.type === 'my_scheduled_posts'; });
        var posts = (w && w.data && w.data.posts) || [];
        CACHE.posts = posts; CACHE.ts = Date.now();
        return posts;
    }catch(e){ return []; }
}

function renderRow(p){
    var thumb = '';
    if(p.image_url || (p.media_url && p.media_type === 'image')){
        var u = p.image_url || p.media_url;
        thumb = '<div class="msp-thumb" style="background-image:url(&quot;'+esc(u)+'&quot;)"></div>';
    } else if(p.media_url && (p.media_type === 'video' || p.media_type === 'bunny_video')){
        thumb = '<div class="msp-thumb msp-vid">&#9658;</div>';
    } else {
        thumb = '<div class="msp-thumb msp-txt">&#128221;</div>';
    }
    return '<div class="msp-row" data-msp-id="'+p.id+'">'+
        thumb+
        '<div class="msp-meta">'+
            '<div class="msp-snip">'+esc(p.snippet||'(leer)')+'</div>'+
            '<div class="msp-date">&#128197; '+esc(fmt(p.scheduled_at))+'</div>'+
        '</div>'+
        '<div class="msp-actions">'+
            '<button class="msp-edit" title="Bearbeiten">&#9998;</button>'+
            '<button class="msp-del" title="L&ouml;schen">&times;</button>'+
        '</div>'+
    '</div>';
}

async function renderInto(bodyEl){
    bodyEl.innerHTML = '<div class="cw-empty">L&auml;dt&hellip;</div>';
    var posts = await fetchPosts(true);
    if(!posts.length){
        bodyEl.innerHTML = '<div class="cw-empty">Keine geplanten Beitr&auml;ge</div>';
        return;
    }
    bodyEl.innerHTML = posts.map(renderRow).join('');
    bindRowEvents(bodyEl);
}

function bindRowEvents(scope){
    scope.querySelectorAll('.msp-row').forEach(function(row){
        var id = row.getAttribute('data-msp-id');
        var ed = row.querySelector('.msp-edit');
        var dl = row.querySelector('.msp-del');
        if(ed){
            ed.onclick = function(e){ e.stopPropagation(); openEditModal(id); };
            ed.addEventListener('mousedown', function(e){ e.stopPropagation(); });
            ed.addEventListener('touchstart', function(e){ e.stopPropagation(); }, {passive:true});
        }
        if(dl){
            dl.onclick = function(e){ e.stopPropagation(); deletePost(id); };
            dl.addEventListener('mousedown', function(e){ e.stopPropagation(); });
            dl.addEventListener('touchstart', function(e){ e.stopPropagation(); }, {passive:true});
        }
    });
}

async function deletePost(id){
    if(!confirm('Geplanten Beitrag wirklich l\u00f6schen?')) return;
    try{
        /* v1.3: webapp_id mitgeben damit Backend in der richtigen Community sucht */
        await API.del('/community/schedule-post/'+id+widQS());
        if(typeof Toast!=='undefined') Toast.success('Gel\u00f6scht');
        CACHE.posts = null;
        refreshAllWidgetCards();
    }catch(e){
        if(typeof Toast!=='undefined') Toast.error((e&&e.message)||'Fehler');
    }
}

async function openEditModal(id){
    var posts = CACHE.posts || [];
    var p = posts.find(function(x){ return String(x.id) === String(id); });
    if(!p){
        posts = await fetchPosts(true);
        p = posts.find(function(x){ return String(x.id) === String(id); });
        if(!p){
            if(typeof Toast!=='undefined') Toast.error('Nicht gefunden');
            refreshAllWidgetCards();
            return;
        }
    }
    var old = document.getElementById('msp-edit-ov'); if(old) old.remove();
    /* v1.2: Min-Wert als lokales Format (datetime-local braucht KEIN Z) */
    var minD = new Date(Date.now()+5*60000);
    var min = minD.getFullYear()+'-'+pad(minD.getMonth()+1)+'-'+pad(minD.getDate())+'T'+pad(minD.getHours())+':'+pad(minD.getMinutes());
    var cur = toLocalInput(p.scheduled_at);
    var ov = document.createElement('div');
    ov.id = 'msp-edit-ov';
    ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:99999;display:flex;align-items:flex-end;justify-content:center';
    ov.innerHTML =
        '<div style="background:#fff;border-radius:16px 16px 0 0;padding:20px 18px 28px;width:100%;max-width:520px">'+
        '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">'+
            '<b style="font-size:15px;color:#111b21">&#9998; Beitrag bearbeiten</b>'+
            '<button id="msp-cl" style="background:none;border:none;font-size:22px;cursor:pointer;color:#54656f">&times;</button>'+
        '</div>'+
        '<label style="font-size:12px;color:#54656f;display:block;margin-bottom:6px">Text:</label>'+
        '<textarea id="msp-content" rows="4" style="width:100%;padding:10px 12px;border:1.5px solid #d1d7db;border-radius:10px;font-size:14px;box-sizing:border-box;background:#fff;color:#111b21;font-family:inherit;resize:vertical">'+esc(p.content||'')+'</textarea>'+
        '<label style="font-size:12px;color:#54656f;display:block;margin:12px 0 6px">Geplant f&uuml;r:</label>'+
        '<input type="datetime-local" id="msp-dt" min="'+min+'" value="'+cur+'" style="width:100%;padding:10px 12px;border:1.5px solid #d1d7db;border-radius:10px;font-size:14px;box-sizing:border-box;background:#fff;color:#111b21;font-family:inherit">'+
        '<button id="msp-save" style="margin-top:14px;width:100%;padding:12px;background:#00a884;color:#fff;border:none;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer">Speichern</button>'+
        '</div>';
    document.body.appendChild(ov);
    ov.querySelector('#msp-cl').onclick = function(){ ov.remove(); };
    ov.addEventListener('click', function(e){ if(e.target===ov) ov.remove(); });
    ov.querySelector('#msp-save').onclick = async function(){
        var btn = ov.querySelector('#msp-save');
        var content = ov.querySelector('#msp-content').value.trim();
        var dt = ov.querySelector('#msp-dt').value;
        if(!content){ if(typeof Toast!=='undefined') Toast.error('Text darf nicht leer sein'); return; }
        if(!dt){ if(typeof Toast!=='undefined') Toast.error('Datum w\u00e4hlen'); return; }
        btn.disabled = true; btn.textContent = '\u23f3 Speichert\u2026';
        try{
            /* v1.3: webapp_id im Body mitgeben + datetime-local Wert → ISO mit Z (UTC) */
            var body = {
                content: content,
                scheduled_at: new Date(dt).toISOString(),
                status: 'scheduled'
            };
            var wid = currentWebappId();
            if(wid) body.webapp_id = parseInt(wid, 10);
            await API.patch('/community/schedule-post/'+id, body);
            ov.remove();
            if(typeof Toast!=='undefined') Toast.success('Gespeichert');
            CACHE.posts = null;
            refreshAllWidgetCards();
        }catch(e){
            btn.disabled = false; btn.textContent = 'Speichern';
            if(typeof Toast!=='undefined') Toast.error((e&&e.message)||'Fehler');
        }
    };
}

/* ─── Body-Detector ─── */
function findEmptyBodies(){
    var out = [];
    document.querySelectorAll('.cw-card[data-w-kind="user"]').forEach(function(card){
        var empty = card.querySelector(':scope > .cw-empty');
        if(!empty) return;
        var txt = (empty.textContent||'').trim();
        if(txt === 'my_scheduled_posts') out.push({card: card, body: empty});
    });
    return out;
}

function refreshAllWidgetCards(){
    document.querySelectorAll('.cw-card[data-w-kind="user"][data-msp-mounted="1"]').forEach(function(card){
        var bodyHost = card.querySelector(':scope > .msp-host');
        if(bodyHost) renderInto(bodyHost);
    });
    var pending = findEmptyBodies();
    pending.forEach(function(t){ upgradeCard(t.card, t.body); });
}

function upgradeCard(card, emptyDiv){
    if(card.getAttribute('data-msp-mounted') === '1') return;
    card.setAttribute('data-msp-mounted', '1');
    var host = document.createElement('div');
    host.className = 'msp-host';
    emptyDiv.replaceWith(host);
    renderInto(host);
}

function injectCSS(){
    if(document.getElementById('msp-css')) return;
    var s = document.createElement('style'); s.id = 'msp-css';
    s.textContent = [
        '.msp-row{display:flex;align-items:center;gap:8px;padding:7px 0;border-bottom:1px solid #f1f5f9}',
        '.msp-row:last-child{border-bottom:none}',
        '.msp-thumb{width:38px;height:38px;border-radius:8px;background:#e2e8f0 center/cover no-repeat;flex-shrink:0;display:flex;align-items:center;justify-content:center;color:#64748b;font-size:16px}',
        '.msp-thumb.msp-vid{background:#1e293b;color:#fff}',
        '.msp-thumb.msp-txt{background:#f1f5f9}',
        '.msp-meta{flex:1;min-width:0}',
        '.msp-snip{font-size:12px;color:#1e293b;line-height:1.3;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-bottom:2px}',
        '.msp-date{font-size:10px;color:#00a884;font-weight:600}',
        '.msp-actions{display:flex;gap:2px;flex-shrink:0}',
        '.msp-actions button{background:none;border:none;color:#94a3b8;cursor:pointer;font-size:13px;padding:4px 6px;border-radius:6px;line-height:1}',
        '.msp-actions button:hover{background:#f1f5f9;color:#1e293b}',
        '.msp-actions .msp-del:hover{background:#fef2f2;color:#ef4444}',
        '@media(max-width:480px){.msp-thumb{width:32px;height:32px}.msp-snip{font-size:11px}}',
    ].join('\n');
    document.head.appendChild(s);
}

injectCSS();

var _scanT = null;
function scheduleScan(){
    clearTimeout(_scanT);
    _scanT = setTimeout(function(){
        findEmptyBodies().forEach(function(t){ upgradeCard(t.card, t.body); });
    }, 80);
}
var _obs = new MutationObserver(scheduleScan);
_obs.observe(document.body, { childList: true, subtree: true });
setTimeout(scheduleScan, 600);
setTimeout(scheduleScan, 1500);

window.mspRefresh = function(){ CACHE.posts = null; refreshAllWidgetCards(); };

})();
