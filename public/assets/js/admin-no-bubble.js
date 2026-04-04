/**
 * glulando — Admin No-Bubble v1.0
 * CSS-FIRST ANSATZ — versteckt die KI-Bubble auf ALLEN /admin/ Seiten.
 * Pattern identisch zu superadmin-no-bubble.js
 */
(function(){
'use strict';

/* ── 1) CSS injizieren — greift SOFORT ── */
var css = document.createElement('style');
css.id = 'admin-no-bubble-css';
css.textContent = [
    'body.adm-no-bubble #ba-feature-wrap{display:none!important}',
    'body.adm-no-bubble #ba-back-btn{display:none!important}',
    'body.adm-no-bubble .ba-circle{display:none!important}',
    'body.adm-no-bubble #ba-feat-circle{display:none!important}',
    'body.adm-no-bubble .ba-panel{display:none!important}',
    'body.adm-no-bubble .bubble-toggle{display:none!important}',
    'body.adm-no-bubble #gl-agent-bubble-wrap{display:none!important}',
    'body.adm-no-bubble .ba-topbar-home{display:none!important}',
    'body.adm-no-bubble .ba-input-wrap{display:none!important}',
    'body.adm-no-bubble .ba-quick-menu{display:none!important}',
].join('\n');
document.head.appendChild(css);

/* ── 2) body.adm-no-bubble Klasse synchron halten ── */
function sync(){
    if(!document.body) return;
    var isAdmin = location.pathname.startsWith('/admin');
    document.body.classList.toggle('adm-no-bubble', isAdmin);
    if(isAdmin) cleanup();
}
sync();
setInterval(sync, 400);
document.addEventListener('DOMContentLoaded', sync);

/* ── 3) DOM-Reste entfernen ── */
function cleanup(){
    var fw = document.getElementById('ba-feature-wrap');
    if(fw) fw.remove();
    var bb = document.getElementById('ba-back-btn');
    if(bb) bb.remove();
    var fc = document.getElementById('ba-feat-circle');
    if(fc) fc.remove();
    /* Fullscreen-Klassen entfernen */
    document.querySelectorAll('.ba-fullscreen').forEach(function(e){
        e.classList.remove('ba-fullscreen');
    });
    document.querySelectorAll('.ba-hide').forEach(function(e){
        e.classList.remove('ba-hide');
    });
}

/* ── 4) BubbleAgent Patches ── */
function tryPatch(){
    if(typeof BubbleAgent === 'undefined' || BubbleAgent._admNoBubble) return;
    BubbleAgent._admNoBubble = true;

    var _rh = BubbleAgent.renderHome;
    BubbleAgent.renderHome = function(){
        if(location.pathname.startsWith('/admin')) return;
        return _rh.apply(this, arguments);
    };

    var _rf = BubbleAgent.renderFeature;
    BubbleAgent.renderFeature = function(){
        if(location.pathname.startsWith('/admin')) return;
        return _rf.apply(this, arguments);
    };

    var _cr = BubbleAgent.checkRoute;
    BubbleAgent.checkRoute = async function(){
        if(location.pathname.startsWith('/admin')){
            this.destroy?.();
            this._restoreChrome?.();
            return;
        }
        return _cr.apply(this, arguments);
    };

    var _ih = BubbleAgent.isHomePage;
    if(_ih) BubbleAgent.isHomePage = function(){
        if(location.pathname.startsWith('/admin')) return false;
        return _ih.apply(this, arguments);
    };
}
tryPatch();
var _pi = setInterval(function(){
    tryPatch();
    if(typeof BubbleAgent !== 'undefined' && BubbleAgent._admNoBubble) clearInterval(_pi);
}, 100);
setTimeout(function(){ clearInterval(_pi); }, 8000);

})();
