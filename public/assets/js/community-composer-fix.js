/**
 * community-composer-fix.js v1.0
 * Fixes: Upload-Endpoint (/upload/image statt /admin/upload/image)
 * + Medien-Vorschau mit Thumbnail + Loeschen im Composer
 * Abhaengig von: community-feed-cards.js
 */
(function(){
'use strict';

/* Richtiger Upload-Endpoint fuer alle Rollen */
function uploadEndpoint(purpose){
    if(purpose === 'post_video') return API.base + '/upload/media';
    return API.base + '/upload/image';
}

/* Medien-Preview mit Thumbnail + Loeschen */
function showMediaPreview(container, url, type){
    if(!container) return;
    container.innerHTML = '';
    container.style.display = 'flex';
    container.style.cssText = 'display:flex;gap:8px;flex-wrap:wrap;margin-top:10px;';

    var item = document.createElement('div');
    item.style.cssText = 'position:relative;display:inline-block;border-radius:10px;overflow:hidden;border:1px solid var(--border);';

    if(type === 'video'){
        var vid = document.createElement('video');
        vid.src = url; vid.controls = true; vid.muted = true;
        vid.style.cssText = 'height:100px;max-width:160px;display:block;border-radius:10px;object-fit:cover;';
        item.appendChild(vid);
    } else {
        var img = document.createElement('img');
        img.src = url; img.loading = 'lazy';
        img.style.cssText = 'height:100px;max-width:160px;display:block;border-radius:10px;object-fit:cover;cursor:zoom-in;';
        img.onclick = function(){ window.open(url, '_blank'); };
        item.appendChild(img);
    }

    var del = document.createElement('button');
    del.innerHTML = '&#x2715;';
    del.title = 'Entfernen';
    del.style.cssText = 'position:absolute;top:4px;right:4px;width:22px;height:22px;border-radius:50%;background:rgba(0,0,0,.65);color:#fff;border:none;cursor:pointer;font-size:11px;display:flex;align-items:center;justify-content:center;line-height:1;';
    del.className = 'cf-media-del';
    item.appendChild(del);

    var label = document.createElement('div');
    label.style.cssText = 'position:absolute;bottom:0;left:0;right:0;background:rgba(0,0,0,.5);color:#fff;font-size:10px;padding:2px 6px;text-align:center;';
    label.textContent = type === 'video' ? 'Video' : 'Bild';
    item.appendChild(label);

    container.appendChild(item);
}

/* Upload-Handler patchen bei Card Feed */
function patchCardFeedComposer(){
    var imgInput = document.getElementById('cf-img-input');
    if(!imgInput || imgInput.dataset.patched) return;
    imgInput.dataset.patched = '1';

    /* Alten Handler entfernen, neuen setzen */
    var newInput = imgInput.cloneNode(true);
    imgInput.parentNode.replaceChild(newInput, imgInput);
    newInput.dataset.patched = '1';

    newInput.addEventListener('change', async function(e){
        var file = e.target.files[0];
        if(!file) return;
        if(file.size > 5*1024*1024){ Toast.error('Max 5 MB'); return; }

        Toast.info('Bild wird hochgeladen...');
        var fd = new FormData();
        fd.append('file', file);
        fd.append('purpose', 'post');

        try {
            var res = await fetch(uploadEndpoint('post'), {
                method: 'POST',
                headers: { 'Authorization': 'Bearer ' + State.token },
                credentials: 'include',
                body: fd
            });
            var d = await res.json();
            if(res.ok && d.data && d.data.url){
                /* mediaUrl in uebergeordnetem Scope setzen */
                window.__cfMediaUrl = d.data.url;
                window.__cfMediaType = 'image';
                var prev = document.getElementById('cf-media-prev');
                showMediaPreview(prev, d.data.url, 'image');
                bindDeleteBtn(prev);
                Toast.success('Bereit!');
            } else {
                Toast.error(d.message || 'Upload fehlgeschlagen');
            }
        } catch(err){ Toast.error('Upload-Fehler'); }
        e.target.value = '';
    });
}

function bindDeleteBtn(prev){
    if(!prev) return;
    prev.querySelectorAll('.cf-media-del').forEach(function(btn){
        btn.onclick = function(e){
            e.stopPropagation();
            window.__cfMediaUrl = null;
            window.__cfMediaType = null;
            prev.innerHTML = '';
            prev.style.display = 'none';
            Toast.info('Medien entfernt');
        };
    });
}

/* Submit patchen um __cfMediaUrl zu verwenden */
function patchCardFeedSubmit(){
    var btn = document.getElementById('cf-send');
    if(!btn || btn.dataset.patched) return;
    btn.dataset.patched = '1';

    var newBtn = btn.cloneNode(true);
    btn.parentNode.replaceChild(newBtn, btn);
    newBtn.dataset.patched = '1';
    newBtn.id = 'cf-send';

    newBtn.addEventListener('click', async function(){
        var content = (document.getElementById('cf-post-ta')?.value || '').trim();
        var mediaUrl = window.__cfMediaUrl;
        var mediaType = window.__cfMediaType;
        if(!content && !mediaUrl){ Toast.error('Beitrag darf nicht leer sein'); return; }

        newBtn.disabled = true;
        newBtn.textContent = '...';

        var body = { content: content };
        if(mediaUrl){
            body.media_url = mediaUrl;
            body.media_type = mediaType || 'image';
        }

        var res = await API.post('/posts', body);
        if(res){
            Toast.success('Gepostet!');
            var ta = document.getElementById('cf-post-ta');
            if(ta) ta.value = '';
            var chars = document.getElementById('cf-char');
            if(chars) chars.textContent = '0/5000';
            window.__cfMediaUrl = null;
            window.__cfMediaType = null;
            var prev = document.getElementById('cf-media-prev');
            if(prev){ prev.innerHTML = ''; prev.style.display = 'none'; }
            var comp = document.getElementById('cf-composer-full');
            if(comp) comp.style.display = 'none';

            /* Feed neuladen via Seiten-Refresh */
            if(typeof Router !== 'undefined') Router.navigate('/feed', true);
        }
        newBtn.disabled = false;
        newBtn.textContent = 'Posten';
    });
}

/* Auch fuer WA-Feed und Enhanced-Feed patchen */
function patchWaFeedComposer(){
    var inp = document.getElementById('wa-img-input');
    if(!inp || inp.dataset.patched) return;
    inp.dataset.patched = '1';

    var newInp = inp.cloneNode(true);
    inp.parentNode.replaceChild(newInp, inp);
    newInp.dataset.patched = '1';
    newInp.id = 'wa-img-input';

    newInp.addEventListener('change', async function(e){
        var file = e.target.files[0];
        if(!file) return;
        if(file.size > 5*1024*1024){ Toast.error('Max 5 MB'); return; }

        var fd = new FormData();
        fd.append('file', file);
        fd.append('purpose', 'post');
        Toast.info('Hochladen...');

        try {
            var res = await fetch(uploadEndpoint('post'), {
                method: 'POST',
                headers: { 'Authorization': 'Bearer ' + State.token },
                credentials: 'include',
                body: fd
            });
            var d = await res.json();
            if(res.ok && d.data && d.data.url){
                window.__waMediaUrl = d.data.url;
                var prev = document.getElementById('wa-media-prev');
                if(prev){
                    showMediaPreview(prev, d.data.url, 'image');
                    prev.querySelectorAll('.cf-media-del').forEach(function(b){
                        b.onclick = function(){
                            window.__waMediaUrl = null;
                            prev.innerHTML = '';
                            prev.style.display = 'none';
                        };
                    });
                }
                Toast.success('Bereit!');
            } else Toast.error('Upload fehlgeschlagen');
        } catch(err){ Toast.error('Upload-Fehler'); }
        e.target.value = '';
    });
}

/* MutationObserver fuer alle Feed-Varianten */
var obs = new MutationObserver(function(){
    patchCardFeedComposer();
    patchCardFeedSubmit();
    patchWaFeedComposer();
});
obs.observe(document.body, { childList: true, subtree: true });

/* Auch direkt nach kurzer Verzoegerung */
setTimeout(function(){
    patchCardFeedComposer();
    patchCardFeedSubmit();
    patchWaFeedComposer();
}, 500);

})();
