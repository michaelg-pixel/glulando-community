/**
 * glulando — Bubble Color Sync Patch v1.1
 * Wendet coach.color dynamisch auf Bubble-Wellen/Ringe an.
 * Laedt Coach-Daten bei jedem Home-Render frisch.
 * Sicher: Ueberschreibt checkRoute NICHT (andere Patches bleiben intakt).
 */
(function(){
    if(typeof BubbleAgent==='undefined') return;

    function applyCoachColor(){
        var color = BubbleAgent.coach.color;
        if(!color) return;
        document.querySelectorAll('.ba-wave').forEach(function(w){
            w.style.borderColor = color;
        });
        document.querySelectorAll('.ba-circle .ba-inner').forEach(function(el){
            el.style.borderColor = color;
        });
    }

    // --- renderHome patchen: Coach frisch laden + Farbe anwenden ---
    var _origRenderHomeCS = BubbleAgent.renderHome.bind(BubbleAgent);
    BubbleAgent.renderHome = async function(){
        // Immer frische Daten laden bei Home-Besuch
        await BubbleAgent.loadCoach();
        _origRenderHomeCS();
        applyCoachColor();
    };

    // --- renderFeature patchen: Farbe anwenden ---
    var _origRenderFeatureCS = BubbleAgent.renderFeature.bind(BubbleAgent);
    BubbleAgent.renderFeature = function(){
        _origRenderFeatureCS();
        setTimeout(applyCoachColor, 50);
    };
})();
