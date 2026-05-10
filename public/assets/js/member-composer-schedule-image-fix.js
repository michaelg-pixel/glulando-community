/**
 * member-composer-schedule-image-fix.js v1.1
 * v1.1: clearComposerState - klickt programmatisch den ✕-Button im Preview
 *       BEVOR Container geleert wird, damit die mediaUrl-Closure-Variable in
 *       community-composer-fix.js korrekt auf null gesetzt wird (sonst bleibt
 *       das alte Bild beim naechsten Live-Post haengen).
 * v1.0: API.post-Hook fuer /community/schedule-post
 *
 * Problem: Wenn Member ein Bild hochlaedt + Schedule-Button klickt, geht
 * das Bild verloren weil community-composer-fix.js die mediaUrl in einer
 * lokalen Closure-Variable haelt und der Schedule-Code keinen Zugriff hat.
 *
 * Loesung: API.post-Hook der bei /community/schedule-post die Bild-URL
 * aus dem aktuell sichtbaren Preview-Container ausliest und an body anhaengt.
 * Zusaetzlich: nach erfolgreichem Schedule alle Composer-States cleanen.
 *
 * Triggert auch mspRefresh() damit das Widget sofort den neuen Post zeigt.
 */
(function(){
'use strict';

var PREVIEW_IDS = ['wa-media-prev', 'cf-media-prev', 'post-media-preview'];
var TA_IDS = ['wa-post-ta','cf-post-ta','post-content','wfc-ta','wa-input'];

function readPreviewMedia(){
    for(var i=0; i<PREVIEW_IDS.length; i++){
        var c = document.getElementById(PREVIEW_IDS[i]);
        if(!c) continue;
        var img = c.querySelector('img');
        if(img && img.src && img.src.indexOf('data:') !== 0) return { url: img.src, type: 'image' };
        var vid = c.querySelector('video');
        if(vid && vid.src) return { url: vid.src, type: 'video' };
    }
    return null;
}

function cleanAllComposers(){
    /* Preview-Container: erst ✕-Button programmatisch klicken (loescht
       Closure-State in community-composer-fix.js), DANACH leeren */
    PREVIEW_IDS.forEach(function(id){
        var el = document.getElementById(id);
        if(!el) return;
        var del = el.querySelector('button');
        if(del){
            try{ del.click(); }catch(_){}
        }
        el.innerHTML = '';
        el.style.display = 'none';
    });
    /* Textareas leeren + input-Event triggern (fuer Char-Counter etc.) */
    TA_IDS.forEach(function(id){
        var ta = document.getElementById(id);
        if(ta){
            ta.value = '';
            try{ ta.dispatchEvent(new Event('input')); }catch(_){}
        }
    });
    /* Char-Counter manuell zuruecksetzen falls input-Event nicht greift */
    ['wa-char','cf-char'].forEach(function(id){
        var c = document.getElementById(id); if(c) c.textContent = '0/5000';
    });
    /* Composer schliessen (WA-SPA) */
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
            var pv = readPreviewMedia();
            if(pv){
                body.media_url = pv.url;
                body.media_type = pv.type;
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
    console.log('[msp-fix] v1.1 API.post hook installed');
}

hookApi();

})();
