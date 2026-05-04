/**
 * community-video-link-patch.js v1.0
 * Ersetzt den Bunny-Video-Upload-Button im Composer durch eine Video-Link-Eingabe.
 * Unterstuetzt: YouTube, Vimeo, Wistia, Bunny-Embed sowie beliebige https-Direkt-URLs.
 *
 * Strategie (kein Backend-Patch noetig):
 *  - Button "Video (Bunny) max 500MB" wird ueberblendet durch "\uD83C\uDFA5 Video-Link"
 *  - Beim Klick oeffnet sich ein Inline-Panel zum Einfuegen der URL
 *  - URL wird zu Embed-URL geparsed (YouTube/Vimeo/Wistia) und in _embedUrl gemerkt
 *  - API.post('/posts') wird gehookt: media_url + media_type='bunny_video' werden injiziert
 *  - Bestehender bunny_video-Iframe-Renderer im Feed uebernimmt die Anzeige
 *
 * Abhaengig von: member-wa-feed-cards-patch.js (laedt vor diesem File)
 */
(function(){
'use strict';

var _embedUrl = null;

/* ─── URL → Embed-URL ─── */
function toEmbedUrl(url){
    url = (url || '').trim();
    if (!url) return null;

    // YouTube (watch, youtu.be, embed, shorts)
    var m = url.match(/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([\w-]{11})/);
    if (m) return 'https://www.youtube.com/embed/' + m[1];

    // Vimeo
    m = url.match(/vimeo\.com\/(?:video\/|channels\/[\w-]+\/|groups\/[\w-]+\/videos\/)?(\d+)/);
    if (m) return 'https://player.vimeo.com/video/' + m[1];

    // Wistia
    m = url.match(/wistia\.(?:com|net)\/(?:medias|embed\/iframe)\/([\w-]+)/);
    if (m) return 'https://fast.wistia.net/embed/iframe/' + m[1];

    // Bunny (already embed URL)
    if (/iframe\.mediadelivery\.net\/embed\//i.test(url)) return url;

    // Generic — only allow https
    if (/^https:\/\//i.test(url)) return url;

    return null;
}

/* ─── Bunny-Button ersetzen ─── */
function replaceBunnyBtn(){
    var origInput = document.getElementById('wfc-bunny-vid');
    if (!origInput) return;
    var label = origInput.closest('label');
    if (!label || label.dataset.vlReplaced) return;
    label.dataset.vlReplaced = '1';

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.id = 'wfc-vlink-btn';
    btn.className = label.className || '';
    btn.style.cssText = 'display:flex;align-items:center;gap:4px;padding:5px 10px;border-radius:8px;background:#e0f2fe;color:#0369a1;border:1px solid #7dd3fc;cursor:pointer;font-size:12px;font-family:inherit';
    btn.innerHTML = '\uD83C\uDFA5 Video-Link';
    label.parentNode.replaceChild(btn, label);

    btn.addEventListener('click', function(e){
        e.preventDefault();
        e.stopPropagation();
        openPanel(btn);
    });
}

/* ─── Inline-Panel zur URL-Eingabe ─── */
function openPanel(btn){
    var comp = document.getElementById('wfc-composer');
    if (!comp) return;
    var existing = comp.querySelector('.wfc-vlink-panel');
    if (existing){ existing.remove(); btn.style.background = '#e0f2fe'; return; }
    btn.style.background = '#bae6fd';

    var p = document.createElement('div');
    p.className = 'wfc-vlink-panel';
    p.style.cssText = 'background:#f0f9ff;border:1px solid #7dd3fc;border-radius:10px;padding:10px 12px;margin:8px 12px;font-size:13px';
    p.innerHTML =
        '<div style="font-weight:700;color:#0369a1;margin-bottom:6px;font-size:12px">\uD83C\uDFA5 Video-Link einf\u00fcgen</div>' +
        '<input type="url" class="vlink-url" placeholder="YouTube, Vimeo, Wistia, Bunny oder https-Link" style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:13px;background:#fff;color:#0f172a;font-family:inherit;box-sizing:border-box;margin-bottom:6px;outline:none">' +
        '<div class="vlink-err" style="font-size:11px;color:#ef4444;margin-bottom:6px;display:none">Ung\u00fcltige URL — bitte pr\u00fcfen.</div>' +
        '<div style="font-size:11px;color:#64748b;margin-bottom:8px">Beispiele: youtube.com/watch?v=… · vimeo.com/123 · iframe.mediadelivery.net/embed/…</div>' +
        '<div style="display:flex;gap:6px">' +
            '<button type="button" class="vlink-cancel btn btn-ghost btn-sm" style="flex:1">Abbrechen</button>' +
            '<button type="button" class="vlink-save btn btn-primary btn-sm" style="flex:2">\u2713 \u00DCbernehmen</button>' +
        '</div>';

    var tb = comp.querySelector('.wfc-comp-toolbar');
    if (tb) comp.insertBefore(p, tb); else comp.appendChild(p);

    var inp = p.querySelector('.vlink-url');
    var err = p.querySelector('.vlink-err');
    setTimeout(function(){ inp.focus(); }, 50);

    function close(){ p.remove(); btn.style.background = '#e0f2fe'; }

    p.querySelector('.vlink-cancel').onclick = close;
    p.querySelector('.vlink-save').onclick = function(){
        var url = inp.value.trim();
        var embed = toEmbedUrl(url);
        if (!embed){
            err.style.display = 'block';
            inp.style.borderColor = '#ef4444';
            inp.focus();
            return;
        }
        _embedUrl = embed;
        showPreview(embed);
        close();
        if (typeof Toast !== 'undefined') Toast.success('Video-Link \u00fcbernommen');
    };
    inp.addEventListener('keydown', function(e){
        if (e.key === 'Enter'){ e.preventDefault(); p.querySelector('.vlink-save').click(); }
        if (e.key === 'Escape') close();
        err.style.display = 'none';
        inp.style.borderColor = '#cbd5e1';
    });
}

/* ─── Preview-Box im Composer ─── */
function showPreview(embedUrl){
    var prev = document.getElementById('wfc-preview');
    if (!prev) return;
    prev.style.display = 'flex';
    prev.innerHTML =
        '<div class="wfc-preview-item" style="position:relative">' +
            '<div style="width:140px;height:80px;background:#0c4a6e;border-radius:8px;display:flex;align-items:center;justify-content:center;color:#7dd3fc;font-size:11px;font-weight:600;text-align:center;padding:6px;line-height:1.3">\uD83C\uDFA5 Video-Link<br>bereit</div>' +
            '<button class="wfc-preview-rm" title="Entfernen" style="position:absolute;top:3px;right:3px;width:20px;height:20px;border-radius:50%;background:rgba(0,0,0,.7);color:#fff;border:none;cursor:pointer;font-size:10px;display:flex;align-items:center;justify-content:center">\u2715</button>' +
        '</div>';
    prev.querySelector('.wfc-preview-rm').onclick = function(e){
        e.preventDefault(); e.stopPropagation();
        _embedUrl = null;
        prev.innerHTML = '';
        prev.style.display = 'none';
    };
}

/* ─── API.post Hook: Embed-URL als bunny_video senden ─── */
(function hookAPI(){
    if (typeof API === 'undefined' || !API.post){ setTimeout(hookAPI, 200); return; }
    if (API._vlinkHooked) return;
    API._vlinkHooked = true;
    var orig = API.post.bind(API);
    API.post = function(path, body, opts){
        var isPost = (path === '/posts' || path === 'posts');
        if (isPost && _embedUrl){
            body = body || {};
            body.media_url = _embedUrl;
            body.media_type = 'bunny_video'; // re-use existing iframe renderer
        }
        var p = orig(path, body, opts);
        if (isPost && _embedUrl){
            Promise.resolve(p).finally(function(){
                _embedUrl = null;
            });
        }
        return p;
    };
})();

/* ─── DOM-Observer: Composer kann mehrfach gerendert werden ─── */
var _t = null;
function sched(){ clearTimeout(_t); _t = setTimeout(replaceBunnyBtn, 150); }
new MutationObserver(sched).observe(document.body, { childList: true, subtree: true });
setTimeout(replaceBunnyBtn, 600);

})();
