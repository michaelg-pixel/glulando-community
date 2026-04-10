/**
 * glulando.de — ContentFlow Buttons Patch v5.0
 * v5.0: + Upload & Repurpose Button
 * v4.0: Strategie-Berater + Auto-Pilot → ein "KI-Content" Button
 * Buttons: Upload, KI-Content, Reel, Story, Toolkit, Neu
 */

(function() {
    const orig = window.PageAdminContentFlow;
    if (!orig) return;

    window.PageAdminContentFlow = async function(params, el) {
        await orig(params, el);

        // Alte Buttons (Strategie + Autopilot) ausblenden
        const stratBtn = document.getElementById('acf-strategy');
        const apBtn = document.getElementById('acf-autopilot');
        if (stratBtn) stratBtn.style.display = 'none';
        if (apBtn) apBtn.style.display = 'none';

        // Neuen KI-Content Button + Reel/Story/Toolkit einfuegen
        const newBtn = document.getElementById('acf-new');
        if (!newBtn) return;

        const btns = [
            { id:'acf-upload', label:'\u2B06\uFE0F Upload', bg:'linear-gradient(135deg,#10B981,#3B82F6)', fn:()=>window.ContentRepurpose?.open() },
            { id:'acf-ki-content', label:'\uD83D\uDE80 KI-Content', bg:'linear-gradient(135deg,#8B5CF6,#EC4899)', fn:()=>window.KiContentCreator?.open() },
            { id:'acf-reel', label:'\uD83C\uDFAC Reel', bg:'linear-gradient(135deg,#EC4899,#8B5CF6)', fn:()=>window.ReelGenerator?.open() },
            { id:'acf-story', label:'\uD83D\uDCF7 Story', bg:'linear-gradient(135deg,#F59E0B,#EC4899)', fn:()=>window.StoryGenerator?.open() },
            { id:'acf-toolkit', label:'\uD83D\uDEE0 Toolkit', bg:'linear-gradient(135deg,#06B6D4,#3B82F6)', fn:()=>window.ContentToolkit?.open('carousel') },
        ];

        btns.forEach(cfg => {
            if (document.getElementById(cfg.id)) return;
            const b = document.createElement('button');
            b.id = cfg.id; b.className = 'btn btn-sm';
            b.style.cssText = `background:${cfg.bg};color:#fff;border:0;`;
            b.innerHTML = cfg.label;
            b.addEventListener('click', cfg.fn);
            newBtn.parentNode.insertBefore(b, newBtn);
        });
    };

    if (typeof Router !== 'undefined') Router.add('/admin/content', window.PageAdminContentFlow, {auth:true, admin:true});
})();
