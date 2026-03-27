/**
 * member-wa-media-section.js v2.1
 * v2.1: + Toolbar mit "Alle loeschen" fuer eigene Medien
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
        '.wm-toolbar{display:flex;align-items:center;justify-content:space-between;padding:8px 12px 4px;flex-shrink:0}',
        '.wm-del-all{background:none;border:1px solid #ef4444;color:#ef4444;border-radius:8px;padding:4px 12px;font-size:12px;cursor:pointer;font-family:inherit;transition:all .15s}',
        '.wm-del-all:hover{background:#ef4444;color:#fff}',
        '.wm-del-all:disabled{opacity:.5;cursor:default}',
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
    if(location.pathname !== '/dashboard') return;
    if(!document.getElementById('wa-shell')) return;
    e.stopImmediatePropagation();
    e.preventDefault();
    openMediaSection();
}, true);

function openMediaSection(){
    document.querySelectorAll('.wa-rb[data-s]').forEach(function(b){
        b.classList.toggle('active', b.dataset.s === 'media');
    });
    document.querySelectorAll('.wa-mob-tabs button[data-s]').forEach(function(b){
        b.classList.toggle('active', b.dataset.s === 'media');
    });
    var t = document.getElementById('wa-lh-title');
    if(t) t.textContent = 'Medien';
    var fl = document.getElementById('wa-filters');
    if(fl) fl.innerHTML = '';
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
        var media = posts.filter(function(p){ return p.media_url || p.image_url; });
        var myUid = State.user && State.user.id;

        if(!media.length){
            box.innerHTML = '<div class="wa-empty" style="padding:40px 20px">' +
                '<div style="font-size:40px;margin-bottom:8px">&#128247;</div>' +
                '<div style="font-size:15px;font-weight:600;margin-bottom:4px">Keine Medien</div>' +
                '<div style="font-size:13px;opacity:.6">Lade Bilder oder Videos in deinen Posts hoch.</div>' +
                '</div>';
            return;
        }

        // Eigene Medien ermitteln fuer Toolbar
        var myMedia = media.filter(function(p){
            return p.is_mine || (p.author && String(p.author.id) === String(myUid));
        });

        // Toolbar nur anzeigen wenn eigene Medien vorhanden
        var toolbarHtml = '';
        if(myMedia.length > 0){
            toolbarHtml = '<div class="wm-toolbar">' +
                '<span style="font-size:12px;color:#8696a0">' + myMedia.length + ' eigene Medien</span>' +
                '<button class="wm-del-all" id="wm-del-all-btn">&#128465; Alle l\u00f6schen</button>' +
                '</div>';
        }

        box.innerHTML = toolbarHtml + '<div class="wm-grid" id="wm-grid"></div>';
        var grid = document.getElementById('wm-grid');

        media.forEach(function(p){
            var url = p.image_url || p.media_url;
            var type = p.media_type || (url && /\.(mp4|webm)/i.test(url) ? 'video' : 'image');
            var isMine = p.is_mine || (p.author && String(p.author.id) === String(myUid));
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

        // Einzel-Delete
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
                    setTimeout(function(){ el.remove(); updateToolbarCount(); }, 200);
                    Toast.success('Gel\u00f6scht');
                } catch(err){
                    Toast.error('Fehler');
                    del.disabled = false;
                    del.textContent = '\u2715';
                }
            });
        });

        // Alle löschen Button
        var delAllBtn = document.getElementById('wm-del-all-btn');
        if(delAllBtn){
            delAllBtn.addEventListener('click', async function(){
                var count = myMedia.length;
                if(!confirm('Wirklich alle ' + count + ' eigenen Medien unwiderruflich l\u00f6schen?\n\nDie zugeh\u00f6rigen Posts werden ebenfalls entfernt.')) return;

                delAllBtn.disabled = true;
                delAllBtn.textContent = 'L\u00f6sche...';

                var deleted = 0;
                var errors = 0;

                // Sequenziell löschen um Server nicht zu überlasten
                for(var i = 0; i < myMedia.length; i++){
                    var p = myMedia[i];
                    try{
                        var res = await API.del('/posts/' + p.id);
                        if(res !== null){
                            deleted++;
                            // Item aus DOM entfernen
                            var el = grid.querySelector('[data-post-id="' + p.id + '"]');
                            if(el) el.remove();
                        }
                    }catch(err){
                        errors++;
                    }
                }

                if(deleted > 0){
                    Toast.success(deleted + ' Medium/Medien gel\u00f6scht');
                }
                if(errors > 0){
                    Toast.error(errors + ' Fehler beim L\u00f6schen');
                }

                // Toolbar aktualisieren oder entfernen
                var toolbar = box.querySelector('.wm-toolbar');
                if(toolbar) toolbar.remove();

                // Falls nichts mehr im Grid: leeren Zustand zeigen
                if(!grid.children.length){
                    box.innerHTML = '<div class="wa-empty" style="padding:40px 20px">' +
                        '<div style="font-size:40px;margin-bottom:8px">&#128247;</div>' +
                        '<div style="font-size:15px;font-weight:600;margin-bottom:4px">Keine Medien</div>' +
                        '</div>';
                }
            });
        }

    } catch(e){
        box.innerHTML = '<div class="wa-empty">Fehler beim Laden</div>';
    }
}

function updateToolbarCount(){
    var grid = document.getElementById('wm-grid');
    if(!grid) return;
    var remaining = grid.querySelectorAll('.wm-item .wm-del').length;
    var span = document.querySelector('.wm-toolbar span');
    if(span) span.textContent = remaining + ' eigene Medien';
    if(remaining === 0){
        var toolbar = document.querySelector('.wm-toolbar');
        if(toolbar) toolbar.remove();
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
