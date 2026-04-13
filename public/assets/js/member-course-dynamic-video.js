/**
 * member-course-dynamic-video.js v1.0
 * Video wird groesser dargestellt wenn Chat wenig Inhalt hat.
 * Bei mehr Chat-Nachrichten schrumpft das Video sanft.
 * Nur Desktop (>768px) — Mobile hat eigenes Layout.
 */
(function(){
'use strict';

// Konfig: Video-Hoehe in vh je nach Chat-Fuellgrad
var VIDEO_MAX = 68;   // vh wenn Chat fast leer (0-1 Nachrichten)
var VIDEO_MID = 55;   // vh bei 2-4 Nachrichten
var VIDEO_MIN = 42;   // vh bei 5+ Nachrichten
var TRANSITION = 'max-height 0.4s ease, height 0.4s ease';

function isMobile(){ return window.innerWidth < 768; }

var _active = false;
var _observer = null;
var _lastCount = -1;

function applyDynamicSizing(){
    if(isMobile()) return teardown();

    var wrap = document.querySelector('.gl-player-main .gl-video-wrap');
    var agent = document.querySelector('.gl-player-main .gl-agent-box');
    var msgs = document.getElementById('glMessages');
    if(!wrap || !agent || !msgs) return;

    // CSS Overrides fuer Desktop flex
    var main = document.querySelector('.gl-player-main');
    if(main){
        main.style.display = 'flex';
        main.style.flexDirection = 'column';
        main.style.height = '100%';
        main.style.overflow = 'hidden';
    }

    // Agent-Box soll flexibel wachsen
    agent.style.flex = '1';
    agent.style.minHeight = '120px';
    agent.style.overflow = 'hidden';
    agent.style.display = 'flex';
    agent.style.flexDirection = 'column';

    // Messages scrollbar
    msgs.style.flex = '1';
    msgs.style.overflowY = 'auto';
    msgs.style.minHeight = '0';

    // Video-Wrap Transition
    wrap.style.transition = TRANSITION;
    wrap.style.flexShrink = '0';
    wrap.style.overflow = 'hidden';

    // Video/iframe im Wrap
    var media = wrap.querySelector('video, iframe');
    if(media){
        media.style.width = '100%';
        media.style.height = '100%';
        media.style.objectFit = 'contain';
        media.style.display = 'block';
    }

    updateVideoSize(wrap, msgs);

    // MutationObserver fuer neue Nachrichten
    if(!_observer){
        _observer = new MutationObserver(function(){
            updateVideoSize(wrap, msgs);
        });
        _observer.observe(msgs, { childList: true, subtree: false });
    }

    _active = true;
}

function updateVideoSize(wrap, msgs){
    var count = msgs ? msgs.querySelectorAll('.gl-msg').length : 0;
    if(count === _lastCount) return;
    _lastCount = count;

    var targetVh;
    if(count <= 1)      targetVh = VIDEO_MAX;
    else if(count <= 4) targetVh = VIDEO_MID;
    else                targetVh = VIDEO_MIN;

    // Berechne Pixel basierend auf verfuegbarer Hoehe
    var layout = document.querySelector('.gl-player-layout');
    var availH = layout ? layout.clientHeight : window.innerHeight;

    // Abzug fuer Topbar im Video, Subtitle, Input-Row (~80px)
    var maxPx = Math.round(availH * (targetVh / 100));
    wrap.style.height = maxPx + 'px';
    wrap.style.maxHeight = maxPx + 'px';

    // Video/iframe anpassen
    var media = wrap.querySelector('video, iframe');
    if(media){
        media.style.height = '100%';
        media.style.width = '100%';
        media.style.objectFit = 'contain';
    }
}

function teardown(){
    if(_observer){ _observer.disconnect(); _observer = null; }
    _active = false;
    _lastCount = -1;
    // Styles zuruecksetzen
    var wrap = document.querySelector('.gl-player-main .gl-video-wrap');
    if(wrap){ wrap.style.transition = ''; wrap.style.height = ''; wrap.style.maxHeight = ''; wrap.style.flexShrink = ''; }
    var agent = document.querySelector('.gl-player-main .gl-agent-box');
    if(agent){ agent.style.flex = ''; agent.style.minHeight = ''; }
}

// Polling: Warte auf Course Player
var _poll = setInterval(function(){
    if(!location.pathname.match(/^\/courses\/\d+$/)){
        if(_active) teardown();
        return;
    }
    if(document.getElementById('gl-course-player')){
        applyDynamicSizing();
    }
}, 600);

// Resize: Neu berechnen
window.addEventListener('resize', function(){
    if(!_active || isMobile()) return;
    _lastCount = -1; // Force recalc
    var wrap = document.querySelector('.gl-player-main .gl-video-wrap');
    var msgs = document.getElementById('glMessages');
    if(wrap && msgs) updateVideoSize(wrap, msgs);
});

})();
