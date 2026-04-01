/**
 * glulando.de — ContentFlow Reel Button Patch v1.0
 * Fuegt den Reel-Generator-Button in die ContentFlow-Seite ein
 */

(function() {
    const orig = window.PageAdminContentFlow;
    if (!orig) return;

    window.PageAdminContentFlow = async function(params, el) {
        await orig(params, el);

        // Reel-Button einfuegen (nach Auto-Pilot Button)
        const autopilotBtn = document.getElementById('acf-autopilot');
        if (autopilotBtn && !document.getElementById('acf-reel')) {
            const reelBtn = document.createElement('button');
            reelBtn.id = 'acf-reel';
            reelBtn.className = 'btn btn-sm';
            reelBtn.style.cssText = 'background:linear-gradient(135deg,#EC4899,#8B5CF6);color:#fff;border:0;';
            reelBtn.innerHTML = '\uD83C\uDFAC Reel';
            reelBtn.addEventListener('click', () => {
                if (window.ReelGenerator) ReelGenerator.open();
                else Toast.error('ReelGenerator nicht geladen');
            });
            autopilotBtn.parentNode.insertBefore(reelBtn, autopilotBtn.nextSibling);
        }
    };

    if (typeof Router !== 'undefined') Router.add('/admin/content', window.PageAdminContentFlow, {auth:true, admin:true});
})();
