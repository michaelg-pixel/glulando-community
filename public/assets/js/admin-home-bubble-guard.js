/**
 * glulando — Admin Home Bubble Guard v4.0
 *
 * v4.0: _restoreChrome() + ba-fullscreen cleanup beim Betreten von /admin/home
 *       Behebt: Sidebar/Topbar bleiben nach Kategorie-Seite versteckt
 * v3.0: MutationObserver statt setTimeout-Chain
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
            /* v4.0: Chrome (Sidebar/Topbar) wiederherstellen,
               falls renderFeature() auf vorheriger Seite _hideChrome() aufgerufen hat */
            BubbleAgent._restoreChrome();
            BubbleAgent._setFullscreen(false);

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

    console.log('[AdminHomeBubbleGuard] v4.0 gepatcht');
}, 50);

/* ═══ 2. Interval: Aufräumen auf /admin/home ═══ */
setInterval(function(){
    if(location.pathname !== '/admin/home') return;
    var fw = document.getElementById('ba-feature-wrap');
    if(fw) fw.remove();
    var bb = document.getElementById('ba-back-btn');
    if(bb) bb.remove();
    /* v4.0: ba-hide Reste entfernen falls noch vorhanden */
    document.querySelectorAll('.sidebar.ba-hide,.topbar.ba-hide').forEach(function(e){
        e.classList.remove('ba-hide');
    });
    /* ba-fullscreen Reste */
    document.querySelectorAll('.ba-fullscreen').forEach(function(e){
        e.classList.remove('ba-fullscreen');
    });
}, 250);

/* ═══ 3. MutationObserver: reagiert sofort wenn #ah-bar erscheint ═══ */
if(window.innerWidth > 768) return;

function applyMobileHeader(bar){
    if(!bar || bar.dataset.mGuard) return;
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

var _obs = new MutationObserver(function(mutations){
    if(location.pathname !== '/admin/home') return;
    for(var i = 0; i < mutations.length; i++){
        var nodes = mutations[i].addedNodes;
        for(var j = 0; j < nodes.length; j++){
            var node = nodes[j];
            if(!node || node.nodeType !== 1) continue;
            if(node.id === 'ah-bar'){
                applyMobileHeader(node);
                return;
            }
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

setTimeout(function(){
    if(location.pathname === '/admin/home'){
        var bar = document.getElementById('ah-bar');
        if(bar) applyMobileHeader(bar);
    }
}, 100);

})();
