/**
 * community-composer-fix.js v2.0
 * Fix: Upload-Endpoint + Medien-Vorschau Thumbnail + Loeschen
 * Strategie: .onchange/.onclick direkt ueberschreiben (kein cloneNode)
 * + Delay damit Original-Handler zuerst gesetzt wird
 * Abhaengig von: community-feed-cards.js, community-wa-feed.js
 */
(function(){
'use strict';

var _lastPatchId = 0;

/* Thumbnail-Preview rendern */
function showThumb(container, url, type, onRemove){
    if(!container) return;
    container.innerHTML = '';
    container.style.cssText = 'display:flex;gap:8px;flex-wrap:wrap;margin-top:10px;padding:8px;background:var(--bg-hover,rgba(0,0,0,.04));border-radius:10px;';

    var wrap = document.createElement('div');
    wrap.style.cssText = 'position:relative;display:inline-block;border-radius:8px;overflow:hidden;border:1px solid var(--border);';

    if(type === 'video'){
        var v = document.createElement('video');
        v.src = url; v.controls = true; v.muted = true;
        v.style.cssText = 'height:90px;max-width:150px;display:block;object-fit:cover;';
        wrap.appendChild(v);
    } else {
        var im = document.createElement('img');
        im.src = url; im.loading = 'lazy';
        im.style.cssText = 'height:90px;max-width:150px;display:block;object-fit:cover;';
        wrap.appendChild(im);
    }

    var del = document.createElement('button');
    del.textContent = '\u2715';
    del.title = 'Entfernen';
    del.style.cssText = 'position:absolute;top:3px;right:3px;width:22px;height:22px;border-radius:50%;background:rgba(0,0,0,.7);color:#fff;border:none;cursor:pointer;font-size:11px;display:flex;align-items:center;justify-content:center;';
    del.onclick = function(e){
        e.preventDefault(); e.stopPropagation();
        container.innerHTML = '';
        container.style.display = 'none';
        if(typeof onRemove === 'function') onRemove();
    };
    wrap.appendChild(del);

    var lbl = document.createElement('div');
    lbl.style.cssText = 'position:absolute;bottom:0;left:0;right:0;background:rgba(0,0,0,.55);color:#fff;font-size:10px;padding:2px 6px;text-align:center;';
    lbl.textContent = type === 'video' ? 'Video' : 'Bild';
    wrap.appendChild(lbl);

    container.appendChild(wrap);
}

/* Upload ausfuehren */
async function doUpload(file, purpose){
    var endpoint = purpose === 'post_video'
        ? API.base + '/upload/media'
        : API.base + '/upload/image';

    var fd = new FormData();
    fd.append('file', file);
    fd.append('purpose', purpose || 'post');

    var res = await fetch(endpoint, {
        method: 'POST',
        headers: { 'Authorization': 'Bearer ' + State.token },
        credentials: 'include',
        body: fd
    });
    var d = await res.json();
    if(res.ok && d.data && d.data.url) return d.data.url;
    throw new Error(d.message || 'Upload fehlgeschlagen');
}

/* ══ Card Feed Patch ══ */
function patchCardFeed(){
    var inp = document.getElementById('cf-img-input');
    var sendBtn = document.getElementById('cf-send');
    if(!inp || !sendBtn) return;

    /* Schon gepatcht? (Eindeutige ID pro Render-Zyklus) */
    var uid = inp.closest('.cf-wrap')?.dataset?.patchId;
    if(uid && uid === String(_lastPatchId)) return;
    if(inp.closest('.cf-wrap')) inp.closest('.cf-wrap').dataset.patchId = String(++_lastPatchId);

    var mediaUrl = null;
    var mediaType = null;

    /* Upload-Handler ueberschreiben */
    inp.onchange = async function(e){
        var file = e.target.files[0];
        if(!file) return;
        if(file.size > 5*1024*1024){ Toast.error('Max 5 MB'); return; }
        Toast.info('Bild wird hochgeladen...');
        try {
            var url = await doUpload(file, 'post');
            mediaUrl = url;
            mediaType = 'image';
            var prev = document.getElementById('cf-media-prev');
            showThumb(prev, url, 'image', function(){
                mediaUrl = null; mediaType = null;
            });
            Toast.success('Bereit!');
        } catch(err){
            Toast.error(err.message || 'Upload-Fehler');
        }
        e.target.value = '';
    };

    /* Submit-Handler ueberschreiben */
    sendBtn.onclick = async function(){
        var ta = document.getElementById('cf-post-ta');
        var content = (ta?.value || '').trim();
        if(!content && !mediaUrl){ Toast.error('Beitrag darf nicht leer sein'); return; }

        sendBtn.disabled = true;
        sendBtn.textContent = '...';

        var body = { content: content };
        if(mediaUrl){
            body.media_url = mediaUrl;
            body.media_type = mediaType || 'image';
        }

        var res = await API.post('/posts', body);
        if(res){
            Toast.success('Gepostet!');
            if(ta) ta.value = '';
            var chars = document.getElementById('cf-char');
            if(chars) chars.textContent = '0/5000';
            mediaUrl = null; mediaType = null;
            var prev = document.getElementById('cf-media-prev');
            if(prev){ prev.innerHTML = ''; prev.style.display = 'none'; }
            var comp = document.getElementById('cf-composer-full');
            if(comp) comp.style.display = 'none';
            /* Feed neuladen */
            if(typeof Router !== 'undefined') Router.navigate('/feed', true);
        }
        sendBtn.disabled = false;
        sendBtn.textContent = 'Posten';
    };
}

/* ══ WA Feed Patch ══ */
function patchWaFeed(){
    var inp = document.getElementById('wa-img-input');
    var sendBtn = document.getElementById('wa-send');
    if(!inp || !sendBtn) return;
    if(inp.dataset.cfFixed) return;
    inp.dataset.cfFixed = '1';

    var mediaUrl = null;

    inp.onchange = async function(e){
        var file = e.target.files[0];
        if(!file) return;
        if(file.size > 5*1024*1024){ Toast.error('Max 5 MB'); return; }
        Toast.info('Hochladen...');
        try {
            var url = await doUpload(file, 'post');
            mediaUrl = url;
            var prev = document.getElementById('wa-media-prev');
            showThumb(prev, url, 'image', function(){
                mediaUrl = null;
            });
            Toast.success('Bereit!');
        } catch(err){
            Toast.error(err.message || 'Upload-Fehler');
        }
        e.target.value = '';
    };

    /* WA Send ueberschreiben */
    sendBtn.onclick = async function(){
        var ta = document.getElementById('wa-post-ta');
        var content = (ta?.value || '').trim();
        if(!content && !mediaUrl){ Toast.error('Leer'); return; }
        sendBtn.disabled = true;
        var body = { content: content };
        if(mediaUrl){ body.media_url = mediaUrl; body.media_type = 'image'; }
        var res = await API.post('/posts', body);
        if(res){
            Toast.success('Gepostet!');
            if(ta) ta.value = '';
            var ch = document.getElementById('wa-char');
            if(ch) ch.textContent = '0/5000';
            mediaUrl = null;
            var prev = document.getElementById('wa-media-prev');
            if(prev){ prev.innerHTML = ''; prev.style.display = 'none'; }
            var comp = document.getElementById('wa-composer');
            if(comp) comp.classList.remove('open');
            var fab = document.getElementById('wa-fab');
            if(fab) fab.style.display = 'flex';
            if(typeof Router !== 'undefined') Router.navigate('/feed', true);
        }
        sendBtn.disabled = false;
    };
}

/* ══ Enhanced Feed Patch ══ */
function patchEnhancedFeed(){
    var inp = document.getElementById('post-image-input');
    var sendBtn = document.getElementById('submit-post');
    if(!inp || !sendBtn) return;
    if(inp.dataset.cfFixed) return;
    inp.dataset.cfFixed = '1';

    var mediaUrl = null;

    inp.onchange = async function(e){
        var file = e.target.files[0];
        if(!file) return;
        if(file.size > 5*1024*1024){ Toast.error('Max 5 MB'); return; }
        Toast.info('Hochladen...');
        try {
            var url = await doUpload(file, 'post');
            mediaUrl = url;
            var prev = document.getElementById('post-media-preview');
            showThumb(prev, url, 'image', function(){
                mediaUrl = null;
            });
            Toast.success('Bereit!');
        } catch(err){
            Toast.error(err.message || 'Upload-Fehler');
        }
        e.target.value = '';
    };
}

/* ══ Observer: nach jedem DOM-Update patchen (mit Delay) ══ */
var _timer = null;
function schedPatch(){
    clearTimeout(_timer);
    _timer = setTimeout(function(){
        patchCardFeed();
        patchWaFeed();
        patchEnhancedFeed();
    }, 200);
}

var obs = new MutationObserver(schedPatch);
obs.observe(document.body, { childList: true, subtree: true });
setTimeout(schedPatch, 600);

})();
