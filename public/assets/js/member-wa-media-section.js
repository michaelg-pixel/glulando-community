/**
 * member-wa-media-section.js v2.0
 * Medien-Galerie im WA-Hub — zeigt alle Bilder/Videos als Thumbnails
 * Eigene Medien koennen geloescht werden
 * v2.0: Direkter Event-Capture auf media-Buttons (lokale switchSection umgehen)
 * Abhaengig von: member-dashboard-wa.js
 */
(function(){
'use strict';

function injectMediaCSS(){
    if(document.getElementById('wm-css')) return;
    var s = document.createElement('style');
    s.id = 'wm-css';
    s.textContent = [
        '.wm-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:4px;padding:8px}',
        '.wm-item{position:relative;border-radius:6px;overflow:hidden;background:#f0f2f5;aspect-ratio:1;cursor:pointer}',
        '.wm-thumb{width:100%;height:100%;overflow:hidden}',
        '.wm-thumb img,.wm-thumb video{width:100%;height:100%;object-fit:cover;display:block;transition:transform .15s}',
        '.wm-item:hover .wm-thumb img,.wm-item:hover .wm-thumb video{transform:scale(1.04)}',
        '.wm-play{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:36px;height:36px;border-radius:50%;background:rgba(0,0,0,.6);color:#fff;display:flex;align-items:center;justify-content:center;font-size:14px;pointer-events:none}',
        '.wm-info{position:absolute;bottom:0;left:0;right:0;background:linear-gradient(transparent,rgba(0,0,0,.7));color:#fff;padding:6px 8px;font-size:11px;pointer-events:none}',
        '.wm-author{font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
        '.wm-time{opacity:.7;font-size:10px}',
        '.wm-del{position:absolute;top:4px;right:4px;width:24px;height:24px;border-radius:50%;background:rgba(0,0,0,.6);color:#fff;border:none;cursor:pointer;font-size:12px;display:none;align-items:center;justify-content:center;z-index:2}',
        '.wm-item:hover .wm-del{display:flex}',
        '@media(max-width:640px){.wm-grid{grid-template-columns:repeat(3,1fr);gap:2px;padding:4px}.wm-del{display:flex}}'
    ].join('\n');
    document.head.appendChild(s);
}

/* Capture-Phase Handler auf ALLE media-Buttons */
document.addEventListener('click', function(e){
    var btn = e.target.closest('[data-s="media"]');
    if(!btn) return;

    /* Nur im Dashboard (WA-Shell) */
    if(location.pathname !== '/dashboard') return;
    if(!document.getElementById('wa-shell')) return;

    e.stopImmediatePropagation();
    e.preventDefault();

    openMediaSection();
}, true); /* true = capture phase */

function openMediaSection(){
    /* Rail-Buttons updaten */
    document.querySelectorAll('.wa-rb[data-s]').forEach(function(b){
        b.classList.toggle('active', b.dataset.s === 'media');
    });
    document.querySelectorAll('.wa-mob-tabs button[data-s]').forEach(function(b){
        b.classList.toggle('active', b.dataset.s === 'media');
    });

    /* Titel */
    var t = document.getElementById('wa-lh-title');
    if(t) t.textContent = 'Medien';

    /* Filter leeren */
    var fl = document.getElementById('wa-filters');
    if(fl) fl.innerHTML = '';

    /* Content-Panel zurueck */
    var shell = document.getElementById('wa-shell');
    if(shell) shell.classList.remove('wa-show-ct');

    loadMediaGallery();
}

async function loadMediaGallery(){
    var box = document.getElementById('wa-items');
    if(!box) return;
    box.innerHTML = '<div class="wa-empty">Medien werden geladen...</div>';

    injectMediaCSS();

    try {
        var r = await API.get('/feed?limit=100');
        var posts = (r && r.posts) ? r.posts : [];

        var media = posts.filter(function(p){
            return p.media_url || p.image_url;
        });

        if(!media.length){
            box.innerHTML = '<div class="wa-empty" style="padding:40px 20px">' +
                '<div style="font-size:40px;margin-bottom:8px">&#128247;</div>' +
                '<div style="font-size:15px;font-weight:600;margin-bottom:4px">Keine Medien</div>' +
                '<div style="font-size:13px;opacity:.6">Lade Bilder oder Videos in deinen Posts hoch.</div>' +
                '</div>';
            return;
        }

        box.innerHTML = '<div class="wm-grid" id="wm-grid"></div>';
        var grid = document.getElementById('wm-grid');

        media.forEach(function(p){
            var url = p.image_url || p.media_url;
            var type = p.media_type || (url && /\.(mp4|webm)/i.test(url) ? 'video' : 'image');
            var isMine = p.is_mine || (p.author && p.author.id == (State.user && State.user.id));
            var author = (p.author && p.author.name) ? p.author.name : 'Unbekannt';
            var time = (typeof glTime === 'function') ? glTime(p.created_at) : H.ago(p.created_at);

            var item = document.createElement('div');
            item.className = 'wm-item';
            item.dataset.postId = p.id;

            if(type === 'video'){
                item.innerHTML = '<div class="wm-thumb">' +
                    '<video src="' + H.esc(url) + '" preload="metadata" muted style="width:100%;height:100%;object-fit:cover"></video>' +
                    '<div class="wm-play">&#9654;</div>' +
                    '</div>';
            } else {
                item.innerHTML = '<div class="wm-thumb">' +
                    '<img src="' + H.esc(url) + '" loading="lazy">' +
                    '</div>';
            }

            item.innerHTML += '<div class="wm-info">' +
                '<div class="wm-author">' + H.esc(author) + '</div>' +
                '<div class="wm-time">' + time + '</div>' +
                '</div>';

            if(isMine){
                item.innerHTML += '<button class="wm-del" title="L\u00f6schen">&#10005;</button>';
            }

            grid.appendChild(item);
        });

        /* Events */
        grid.querySelectorAll('.wm-item').forEach(function(el){
            var thumb = el.querySelector('.wm-thumb');
            if(thumb) thumb.addEventListener('click', function(){
                var vid = thumb.querySelector('video');
                var img = thumb.querySelector('img');
                if(vid) openLightbox(vid.src, 'video');
                else if(img) openLightbox(img.src, 'image');
            });

            var del = el.querySelector('.wm-del');
            if(del) del.addEventListener('click', async function(e){
                e.stopPropagation();
                if(!confirm('Medium l\u00f6schen? Der gesamte Post wird entfernt.')) return;
                del.disabled = true;
                del.textContent = '...';
                try {
                    await API.del('/posts/' + el.dataset.postId);
                    el.style.transition = 'opacity .2s';
                    el.style.opacity = '0';
                    setTimeout(function(){ el.remove(); }, 200);
                    Toast.success('Gel\u00f6scht');
                } catch(err){
                    Toast.error('Fehler');
                    del.disabled = false;
                    del.textContent = '\u2715';
                }
            });
        });

    } catch(e){
        box.innerHTML = '<div class="wa-empty">Fehler beim Laden</div>';
    }
}

function openLightbox(url, type){
    var ov = document.createElement('div');
    ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.9);display:flex;align-items:center;justify-content:center;z-index:9999;cursor:zoom-out;padding:16px;';
    if(type === 'video'){
        ov.innerHTML = '<video src="' + H.esc(url) + '" controls autoplay style="max-width:95%;max-height:90vh;border-radius:8px"></video>';
    } else {
        ov.innerHTML = '<img src="' + H.esc(url) + '" style="max-width:95%;max-height:90vh;border-radius:8px;object-fit:contain">';
    }
    ov.addEventListener('click', function(e){
        if(e.target === ov) ov.remove();
    });
    document.body.appendChild(ov);
}

})();
