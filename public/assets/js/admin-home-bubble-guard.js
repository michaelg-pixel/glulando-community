/**
 * glulando — Admin Home Bubble Guard v2.0
 *
 * v2.0 Fixes:
 * - checkRoute() DIREKT patchen statt renderFeature/renderHome einzeln
 * - renderHome() komplett blockieren auf /admin/home (kein ah-wrap check)
 * - Post-navigate Hook: mobile Header-Rebuild nach 600ms erzwingen
 * - ba-home DOM-Reste cleanern (ba-topbar-home, ba-quick-toggle etc.)
 *
 * Root cause: BubbleAgent.checkRoute() wird ohne await aufgerufen.
 * Stale async callbacks koennen renderFeature/renderHome feuern nachdem
 * admin-home.js schon gerendert hat → ba-feature-wrap oder ba-home erscheint.
 */
(function(){

/* ═══ 1. Aggressiver Interval ═══
   Entfernt BubbleAgent-DOM-Reste auf /admin/home jede 250ms */
setInterval(function(){
    if(location.pathname !== '/admin/home') return;
    var fw = document.getElementById('ba-feature-wrap');
    if(fw) fw.remove();
    var bb = document.getElementById('ba-back-btn');
    if(bb) bb.remove();
    /* ba-home statt ah-wrap? Dann raus */
    var bh = document.querySelector('.ba-home');
    if(bh && !document.getElementById('ah-wrap')) bh.remove();
}, 250);

/* ═══ 2. BubbleAgent patchen ═══ */
var _waitInit = setInterval(function(){
    if(typeof BubbleAgent === 'undefined') return;
    clearInterval(_waitInit);

    /* 2a. renderFeature — hart blockieren auf /admin/home */
    var _origRF = BubbleAgent.renderFeature.bind(BubbleAgent);
    BubbleAgent.renderFeature = function(){
        if(location.pathname === '/admin/home') return;
        return _origRF();
    };

    /* 2b. renderHome — hart blockieren auf /admin/home
           (admin-home.js baut seine eigene Chat-UI, BubbleAgent soll NICHTS rendern) */
    var _origRH = BubbleAgent.renderHome.bind(BubbleAgent);
    BubbleAgent.renderHome = function(){
        if(location.pathname === '/admin/home') return;
        if(location.pathname !== '/admin/home' &&
           location.pathname !== '/admin' &&
           location.pathname !== '/dashboard' &&
           location.pathname !== '/superadmin') return; /* Nur auf echten Home-Seiten */
        return _origRH();
    };

    /* 2c. checkRoute direkt patchen — kuerzester Pfad */
    var _origCR = BubbleAgent.checkRoute.bind(BubbleAgent);
    BubbleAgent.checkRoute = async function(){
        if(location.pathname === '/admin/home'){
            /* BubbleAgent auf /admin/home: destroy + nichts weiter */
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

    console.log('[AdminHomeBubbleGuard] v2.0 — checkRoute + renderFeature + renderHome gepatcht');
}, 50);

/* ═══ 3. Post-navigate Hook ═══
   Stellt sicher dass mobile-patch Header-Rebuild nach allem anderen laeuft */
var _lastPath = '';
setInterval(function(){
    var p = location.pathname;
    if(p === _lastPath) return;
    _lastPath = p;
    if(p !== '/admin/home') return;

    /* 600ms warten bis admin-home.js + alle async Calls durch sind */
    setTimeout(function(){
        if(location.pathname !== '/admin/home') return;

        /* Sicherstellen: ah-bar existiert und hat den mobilen Header */
        var bar = document.getElementById('ah-bar');
        if(!bar) return;

        /* Wenn kein ahm-hb Hamburger vorhanden → mobilen Header erzwingen */
        if(!bar.querySelector('.ahm-hb') && window.innerWidth <= 768){
            /* mPatched reset damit buildHeader() neu laeuft */
            delete bar.dataset.mPatched;

            /* Mobilen Header neu aufbauen */
            var u = (typeof State !== 'undefined' && State.user) || {};
            var init = ((u.first_name || '?')[0] || '?').toUpperCase();
            var name = 'Hallo, ' + (u.first_name || u.name || '');
            var cr = u.credits || (typeof State !== 'undefined' && State.webapp && State.webapp.credits) || '0';
            if(cr >= 1000) cr = Math.round(cr/100)/10 + 'K';
            var me = (typeof State !== 'undefined' && State.webapp && State.webapp.member_count) || '0';

            bar.innerHTML =
                '<div class="ahm-av">' + init + '</div>' +
                '<div class="ahm-name">' + name + '</div>' +
                '<div class="ahm-badge ahm-cr">' + cr + '</div>' +
                '<div class="ahm-badge ahm-me">' + me + '</div>' +
                '<div class="ahm-hb" id="ahg-hb">&#9776;</div>';

            /* Hamburger-Click: togDr aufrufen falls vorhanden, sonst Drawer manuell */
            var hb = document.getElementById('ahg-hb');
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

        /* ba-home Reste entfernen falls noch vorhanden */
        var bh = document.querySelector('.ba-home');
        if(bh) bh.remove();
        var bt = document.querySelector('.ba-topbar-home');
        if(bt) bt.remove();

    }, 600);
}, 200);

})();
