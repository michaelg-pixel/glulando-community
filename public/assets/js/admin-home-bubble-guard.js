/**
 * glulando — Admin Home Bubble Guard v3.0
 *
 * v3.0: MutationObserver statt setTimeout-Chain
 *       Beobachtet #ah-bar direkt — reagiert sofort wenn es im DOM erscheint
 *       Eliminiert die 300ms+200ms Race-Condition von admin-home-mobile-patch.js
 *
 * v2.0: checkRoute + renderFeature + renderHome gepatcht
 * v1.0: Aggressiver Interval gegen ba-feature-wrap
 */
(function(){

/* ═══ 1. BubbleAgent-Blocker ═══ */
var _waitInit = setInterval(function(){
    if(typeof BubbleAgent === 'undefined') return;
    clearInterval(_waitInit);

    /* renderFeature: hart blockieren auf /admin/home */
    var _origRF = BubbleAgent.renderFeature.bind(BubbleAgent);
    BubbleAgent.renderFeature = function(){
        if(location.pathname === '/admin/home') return;
        return _origRF();
    };

    /* renderHome: hart blockieren auf /admin/home */
    var _origRH = BubbleAgent.renderHome.bind(BubbleAgent);
    BubbleAgent.renderHome = function(){
        if(location.pathname === '/admin/home') return;
        return _origRH();
    };

    /* checkRoute: direkt patchen — frühestmöglicher Exit */
    var _origCR = BubbleAgent.checkRoute.bind(BubbleAgent);
    BubbleAgent.checkRoute = async function(){
        if(location.pathname === '/admin/home'){
            var fw = document.getElementById('ba-feature-wrap');
            if(fw) fw.remove();
            var bb = document.getElementById('ba-back-btn');
            if(bb) bb.remove();
            this.panelOpen = false;
            this.mode = 'feature';
            return;
        }
        return _origCR();
    };

    console.log('[AdminHomeBubbleGuard] v3.0 gepatcht');
}, 50);

/* ═══ 2. Interval: ba-feature-wrap Reste entfernen ═══ */
setInterval(function(){
    if(location.pathname !== '/admin/home') return;
    var fw = document.getElementById('ba-feature-wrap');
    if(fw) fw.remove();
    var bb = document.getElementById('ba-back-btn');
    if(bb) bb.remove();
}, 250);

/* ═══ 3. MutationObserver: reagiert sofort wenn #ah-bar erscheint ═══
   Ersetzt die fehleranfällige 300ms+200ms-Chain aus admin-home-mobile-patch.js */
if(window.innerWidth > 768) return; /* Desktop: nichts zu tun */

function applyMobileHeader(bar){
    if(!bar || bar.dataset.mGuard) return;
    /* Nur patchen wenn KEIN ahm-hb vorhanden (d.h. noch nicht gepacht) */
    if(bar.querySelector('.ahm-hb')) return;
    bar.dataset.mGuard = '1';

    var u = (typeof State !== 'undefined' && State.user) || {};
    var init = ((u.first_name || u.name || '?')[0] || '?').toUpperCase();
    var name = 'Hallo, ' + (u.first_name || u.name || '') + '!';
    var cr = u.credits || (typeof State !== 'undefined' && State.webapp && State.webapp.credits) || '0';
    if(cr >= 1000) cr = Math.round(cr/100)/10 + 'K';
    var me = (typeof State !== 'undefined' && State.webapp && State.webapp.member_count) || '0';

    bar.innerHTML =
        '<div class="ahm-av">' + init + '</div>' +
        '<div class="ahm-name">' + name + '</div>' +
        '<div class="ahm-badge ahm-cr">' + String(cr) + '</div>' +
        '<div class="ahm-badge ahm-me">' + String(me) + '</div>' +
        '<div class="ahm-hb" id="ahg-hb-main">&#9776;</div>';

    var hb = document.getElementById('ahg-hb-main');
    if(hb){
        hb.addEventListener('click', function(){
            var dr = document.querySelector('.ahm-dr');
            var ov = document.querySelector('.ahm-ov');
            if(!dr) return;
            var isOpen = dr.classList.contains('show');
            dr.classList.toggle('show', !isOpen);
            if(ov) ov.classList.toggle('show', !isOpen);
            hb.classList.toggle('active', !isOpen);
        });
    }
}

/* MutationObserver: sofort reagieren wenn #ah-bar in den DOM kommt */
var _obs = new MutationObserver(function(mutations){
    if(location.pathname !== '/admin/home') return;
    for(var i = 0; i < mutations.length; i++){
        var nodes = mutations[i].addedNodes;
        for(var j = 0; j < nodes.length; j++){
            var node = nodes[j];
            if(!node || node.nodeType !== 1) continue;
            /* Direkter Match */
            if(node.id === 'ah-bar'){
                applyMobileHeader(node);
                return;
            }
            /* #ah-bar innerhalb des hinzugefügten Nodes */
            var bar = node.id === 'ah-wrap' ? node.querySelector('#ah-bar') :
                      (node.querySelector ? node.querySelector('#ah-bar') : null);
            if(bar){
                applyMobileHeader(bar);
                return;
            }
        }
    }
});
_obs.observe(document.body, { childList: true, subtree: true });

/* Fallback: einmalig prüfen beim Load (falls schon im DOM) */
setTimeout(function(){
    if(location.pathname === '/admin/home'){
        var bar = document.getElementById('ah-bar');
        if(bar) applyMobileHeader(bar);
    }
}, 100);

})();
