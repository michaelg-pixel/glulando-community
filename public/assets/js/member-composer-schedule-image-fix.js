/**
 * member-composer-schedule-image-fix.js v1.2
 *
 * v1.2 (26.08.2026): + DASHBOARD-COMPOSER (wfc) + TEXT-SCHUTZ
 *   Problem 1 — Doppel-Post: Der Dashboard-Composer (#wfc-composer aus
 *     member-wa-feed-cards-patch.js) stand in KEINER der beiden Listen unten.
 *     Nach dem Planen blieb er deshalb offen stehen: Text weg, aber Bild-/
 *     Video-Vorschau und der interne _mediaUrl-State blieben. Wer dann noch
 *     einmal auf "Posten" tippt, veroeffentlicht denselben Beitrag zusaetzlich
 *     SOFORT. Genau dieses Muster liegt in der DB (geplanter Post 1480, 11:01:11
 *     -> Live-Post 4604, 11:01:36, identisches Video).
 *     Fix: statt die Container roh zu leeren, wird #wfc-cancel programmatisch
 *     geklickt. Das ist der einzige Weg, der auch die beiden Closure-Variablen
 *     der Basisdatei (_composerOpen, _mediaUrl) korrekt zuruecksetzt — ein
 *     direktes style.display='none' wuerde _composerOpen auf true stehen lassen
 *     und der naechste Tipp auf "Neuen Beitrag erstellen" waere wirkungslos.
 *
 *   Problem 2 — Text verschwindet: #wa-ct wird bei jedem Community-/Feed-
 *     Rerender komplett neu geschrieben (WaContent.open -> ct.innerHTML).
 *     Der getippte Text ist dann weg. Faellt vor allem auf, wenn zwischendurch
 *     der Video-Link-Dialog offen war — der haelt den Composer sekundenlang
 *     im Hintergrund.
 *     Fix: Autosave des Composer-Textes in sessionStorage; taucht ein leerer,
 *     SICHTBARER Composer auf, wird der Entwurf zurueckgeschrieben. Nach
 *     erfolgreichem Posten/Planen und bei "Abbrechen" wird der Entwurf
 *     verworfen — zusaetzlich schuetzt ein Zeitstempel-Guard davor, dass ein
 *     bereits gesendeter Text wieder auftaucht.
 *     Bewusst sessionStorage (nicht localStorage): der Entwurf soll den Tab
 *     ueberleben, nicht den Browser.
 *
 * v1.1: clearComposerState - klickt programmatisch den X-Button im Preview
 *       BEVOR der Container geleert wird, damit die mediaUrl-Closure-Variable in
 *       community-composer-fix.js korrekt auf null gesetzt wird (sonst bleibt
 *       das alte Bild beim naechsten Live-Post haengen).
 * v1.0: API.post-Hook fuer /community/schedule-post
 *
 * Regeln: gl-Praefix fuer neue Marker, kein MutationObserver auf document.body,
 * setInterval mit Guard-Flag.
 */
(function(){
'use strict';

/* v1.2: wfc-preview ergaenzt -> ein im Dashboard hochgeladenes Bild geht beim
   Planen nicht mehr verloren. */
var PREVIEW_IDS = ['wa-media-prev', 'cf-media-prev', 'post-media-preview', 'wfc-preview'];
var TA_IDS = ['wa-post-ta','cf-post-ta','post-content','wfc-ta','wa-input'];

var DRAFT_KEY  = 'gl_wfc_draft';
var POSTED_KEY = 'gl_wfc_posted_ts';
var MAX_AGE_MS = 30 * 60 * 1000;
var _tick = false;
var _saveTimer = null;

/* ── Entwurfs-Speicher ───────────────────────────────────── */

function readDraft(){
    try{
        var raw = sessionStorage.getItem(DRAFT_KEY);
        if(!raw) return null;
        var d = JSON.parse(raw);
        return (d && typeof d.t === 'string' && d.ts) ? d : null;
    }catch(e){ return null; }
}

function writeDraft(text){
    try{
        if(!text || !text.trim()){ sessionStorage.removeItem(DRAFT_KEY); return; }
        sessionStorage.setItem(DRAFT_KEY, JSON.stringify({ t: text, ts: Date.now() }));
    }catch(e){}
}

function dropDraft(){
    try{ sessionStorage.removeItem(DRAFT_KEY); }catch(e){}
}

function lastPostedTs(){
    try{ return parseInt(sessionStorage.getItem(POSTED_KEY) || '0', 10) || 0; }
    catch(e){ return 0; }
}

/* Nach erfolgreichem Senden/Planen: Entwurf weg + Sperrzeitpunkt setzen, damit
   der Restore-Tick den gerade gesendeten Text nicht zurueckholt. */
function markPosted(){
    try{ sessionStorage.setItem(POSTED_KEY, String(Date.now())); }catch(e){}
    dropDraft();
}

/* ── Autosave + Restore fuer #wfc-ta ─────────────────────── */

function bindComposer(){
    var ta = document.getElementById('wfc-ta');
    if(ta && ta.dataset.glDraft !== '1'){
        ta.dataset.glDraft = '1';
        ta.addEventListener('input', function(){
            clearTimeout(_saveTimer);
            _saveTimer = setTimeout(function(){ writeDraft(ta.value); }, 500);
        });
    }
    /* "Abbrechen" ist eine bewusste Entscheidung -> Entwurf verwerfen. */
    var cancel = document.getElementById('wfc-cancel');
    if(cancel && cancel.dataset.glDraft !== '1'){
        cancel.dataset.glDraft = '1';
        cancel.addEventListener('click', function(){ dropDraft(); });
    }
    return ta;
}

function restoreDraft(ta){
    if(!ta || !ta.offsetParent) return;          /* Composer zu -> nichts tun */
    if((ta.value || '').trim()) return;          /* schon Text drin */
    var d = readDraft();
    if(!d) return;
    if(Date.now() - d.ts > MAX_AGE_MS){ dropDraft(); return; }
    if(d.ts <= lastPostedTs()){ dropDraft(); return; }

    ta.value = d.t;
    try{ ta.dispatchEvent(new Event('input')); }catch(e){}
    if(typeof Toast !== 'undefined' && Toast.info) Toast.info('Entwurf wiederhergestellt');
}

function tick(){
    if(_tick) return;
    _tick = true;
    try{ restoreDraft(bindComposer()); }catch(e){}
    _tick = false;
}

/* ── Medien aus der sichtbaren Vorschau lesen ────────────── */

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

/* ── Composer nach erfolgreichem Planen zuruecksetzen ────── */

function cleanAllComposers(){
    /* v1.2: Dashboard-Composer zuerst und ueber den eigenen Abbrechen-Button.
       Der ruft intern toggleComposer(false) + clearPreview() auf und setzt damit
       _composerOpen UND _mediaUrl zurueck. */
    var wfcCancel = document.getElementById('wfc-cancel');
    if(wfcCancel && wfcCancel.offsetParent){
        try{ wfcCancel.click(); }catch(_){}
    }

    /* Preview-Container: erst X-Button programmatisch klicken (loescht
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
    ['wa-char','cf-char','wfc-char'].forEach(function(id){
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

/* ── API-Hook ────────────────────────────────────────────── */

function hookApi(){
    if(typeof API === 'undefined' || !API.post){ setTimeout(hookApi, 200); return; }
    if(API._mspSchedHooked) return;
    API._mspSchedHooked = true;

    var orig = API.post.bind(API);
    API.post = function(path, body, opts){
        var p0 = String(path || '');
        var isSched = (p0 === '/community/schedule-post' || p0 === 'community/schedule-post');
        var isPost  = (p0 === '/posts' || p0 === 'posts');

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
                    markPosted();
                    cleanAllComposers();
                    if(typeof window.mspRefresh === 'function'){
                        setTimeout(window.mspRefresh, 200);
                    }
                }
            }).catch(function(){});
        }
        /* v1.2: Sofort-Post raeumt sich selbst auf — hier nur den Entwurf
           entwerten, damit der Restore-Tick ihn nicht zurueckholt. */
        if(isPost){
            Promise.resolve(p).then(function(res){
                if(res) markPosted();
            }).catch(function(){});
        }
        return p;
    };
    console.log('[msp-fix] v1.2 API.post hook installed');
}

hookApi();

setTimeout(tick, 600);
setTimeout(tick, 1800);
setInterval(tick, 700);

})();
