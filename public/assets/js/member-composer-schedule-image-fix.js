/**
 * member-composer-schedule-image-fix.js v1.0
 * Fix fuer member-wa-composer-extras.js v2.7:
 *
 * Problem: Wenn Member ein Bild hochlaedt + Schedule-Button klickt, geht
 * das Bild verloren weil community-composer-fix.js die mediaUrl in einer
 * lokalen Closure-Variable haelt und der Schedule-Code keinen Zugriff hat.
 *
 * Loesung: API.post-Hook der bei /community/schedule-post die Bild-URL
 * aus dem aktuell sichtbaren Preview-Container (#wa-media-prev,
 * #cf-media-prev, #post-media-preview) ausliest und an body anhaengt.
 * Zusaetzlich: nach erfolgreichem Schedule alle Composer-States cleanen
 * (Preview leeren, Composer schliessen) damit der Post "verschwindet".
 *
 * Triggert auch mspRefresh() damit das Widget sofort den neuen Post zeigt.
 */
(function(){
'use strict';

var PREVIEW_IDS = ['wa-media-prev', 'cf-media-prev', 'post-media-preview'];

function readPreviewImage(){
    for(var i=0; i<PREVIEW_IDS.length; i++){
        var c = document.getElementById(PREVIEW_IDS[i]);
        if(!c || c.style.display === 'none') continue;
        var img = c.querySelector('img');
        if(img && img.src && img.src.indexOf('data:') !== 0) return img.src;
        var vid = c.querySelector('video');
        if(vid && vid.src) return { url: vid.src, type: 'video' };
    }
    return null;
}

function cleanAllComposers(){
    /* Preview-Container leeren */
    PREVIEW_IDS.forEach(function(id){
        var el = document.getElementById(id);
        if(el){ el.innerHTML = ''; el.style.display = 'none'; }
    });
    /* Textareas leeren */
    ['wa-post-ta','cf-post-ta','post-content','wfc-ta','wa-input'].forEach(function(id){
        var ta = document.getElementById(id);
        if(ta){
            ta.value = '';
            try{ ta.dispatchEvent(new Event('input')); }catch(_){}
        }
    });
    /* Char-Counter zuruecksetzen */
    ['wa-char','cf-char'].forEach(function(id){
        var c = document.getElementById(id); if(c) c.textContent = '0/5000';
    });
    /* Composer schliessen (WA SPA) */
    var wac = document.getElementById('wa-composer');
    if(wac && wac.classList.contains('open')) wac.classList.remove('open');
    var fab = document.getElementById('wa-fab');
    if(fab) fab.style.display = 'flex';
    /* Card-Feed Composer einklappen */
    var cfc = document.getElementById('cf-composer-full');
    if(cfc) cfc.style.display = 'none';
}

function hookApi(){
    if(typeof API === 'undefined' || !API.post){ setTimeout(hookApi, 200); return; }
    if(API._mspSchedHooked) return;
    API._mspSchedHooked = true;

    var orig = API.post.bind(API);
    API.post = function(path, body, opts){
        var isSched = (path === '/community/schedule-post' || path === 'community/schedule-post');
        if(isSched && body && !body.media_url){
            var pv = readPreviewImage();
            if(pv){
                if(typeof pv === 'string'){
                    body.media_url = pv;
                    body.media_type = 'image';
                } else {
                    body.media_url = pv.url;
                    body.media_type = pv.type || 'video';
                }
            }
        }
        var p = orig(path, body, opts);
        if(isSched){
            Promise.resolve(p).then(function(res){
                if(res){
                    cleanAllComposers();
                    if(typeof window.mspRefresh === 'function'){
                        setTimeout(window.mspRefresh, 200);
                    }
                }
            }).catch(function(){});
        }
        return p;
    };
    console.log('[msp-fix] API.post hook installed');
}

hookApi();

})();
