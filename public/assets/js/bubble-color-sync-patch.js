/**
 * glulando — Bubble Color Sync Patch v1.0
 * Wendet coach.color dynamisch auf Bubble-Wellen/Ringe an.
 * Laedt Coach-Daten bei jedem Home-Render neu (nicht nur einmalig).
 */
(function(){
    if(typeof BubbleAgent==='undefined') return;

    // --- Coach-Farbe auf alle Bubble-Elemente anwenden ---
    function applyCoachColor(){
        var color = BubbleAgent.coach.color;
        if(!color) return;

        // Home-Bubble Wellen + Ring
        document.querySelectorAll('.ba-circle-home .ba-wave').forEach(function(w){
            w.style.borderColor = color;
        });
        document.querySelectorAll('.ba-circle-home .ba-inner').forEach(function(el){
            el.style.borderColor = color;
        });

        // Feature-Bubble (bottom-right)
        document.querySelectorAll('.ba-circle-feat .ba-wave').forEach(function(w){
            w.style.borderColor = color;
        });
        document.querySelectorAll('.ba-circle-feat .ba-inner').forEach(function(el){
            el.style.borderColor = color;
        });

        // Panel-Header Akzent
        var panelHead = document.querySelector('.ba-panel-head');
        if(panelHead) panelHead.style.borderBottomColor = color;
    }

    // --- renderHome patchen: immer Coach neu laden + Farbe anwenden ---
    var _origRenderHome = BubbleAgent.renderHome.bind(BubbleAgent);
    BubbleAgent.renderHome = function(){
        _origRenderHome();
        applyCoachColor();
    };

    // --- renderFeature patchen: Farbe anwenden ---
    var _origRenderFeature = BubbleAgent.renderFeature.bind(BubbleAgent);
    BubbleAgent.renderFeature = function(){
        _origRenderFeature();
        setTimeout(applyCoachColor, 50);
    };

    // --- checkRoute patchen: bei jedem Home-Besuch Coach neu laden ---
    var _origCheckRoute = BubbleAgent.checkRoute.bind(BubbleAgent);
    BubbleAgent.checkRoute = async function(){
        var path = location.pathname;
        var isAuth = !!State.token;
        var isPublic = ['/login','/register','/signup','/forgot-password','/reset-password','/guest'].indexOf(path) !== -1;
        var isHidden = ['/onboarding','/chat'].indexOf(path) !== -1 || path.startsWith('/spaces');

        if(isAuth && !isPublic && !isHidden){
            // Immer Coach laden wenn Home ODER wenn noch nicht initialisiert
            if(!this.initialized || this.isHomePage()){
                await this.loadCoach();
                this.initialized = true;
            }
            if(this.isHomePage()){
                document.getElementById('ba-feature-wrap')?.remove();
                this.panelOpen = false;
                this.renderHome();
            } else {
                this.renderFeature();
            }
        } else {
            this.destroy();
        }
    };
})();
