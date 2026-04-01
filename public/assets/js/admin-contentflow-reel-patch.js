/**
 * glulando.de — ContentFlow Reel + Story Button Patch v2.0
 * Fuegt Reel- und Story-Generator-Buttons in die ContentFlow-Seite ein
 */

(function() {
    const orig = window.PageAdminContentFlow;
    if (!orig) return;

    window.PageAdminContentFlow = async function(params, el) {
        await orig(params, el);

        const autopilotBtn = document.getElementById('acf-autopilot');
        if (!autopilotBtn) return;

        // Reel-Button
        if (!document.getElementById('acf-reel')) {
            const reelBtn = document.createElement('button');
            reelBtn.id = 'acf-reel';
            reelBtn.className = 'btn btn-sm';
            reelBtn.style.cssText = 'background:linear-gradient(135deg,#EC4899,#8B5CF6);color:#fff;border:0;';
            reelBtn.innerHTML = '\uD83C\uDFAC Reel';
            reelBtn.addEventListener('click', () => window.ReelGenerator ? ReelGenerator.open() : Toast.error('ReelGenerator nicht geladen'));
            autopilotBtn.parentNode.insertBefore(reelBtn, autopilotBtn.nextSibling);
        }

        // Story-Button
        if (!document.getElementById('acf-story')) {
            const storyBtn = document.createElement('button');
            storyBtn.id = 'acf-story';
            storyBtn.className = 'btn btn-sm';
            storyBtn.style.cssText = 'background:linear-gradient(135deg,#F59E0B,#EC4899);color:#fff;border:0;';
            storyBtn.innerHTML = '\uD83D\uDCF7 Story';
            storyBtn.addEventListener('click', () => window.StoryGenerator ? StoryGenerator.open() : Toast.error('StoryGenerator nicht geladen'));
            const reelBtn = document.getElementById('acf-reel');
            if (reelBtn) reelBtn.parentNode.insertBefore(storyBtn, reelBtn.nextSibling);
        }
    };

    if (typeof Router !== 'undefined') Router.add('/admin/content', window.PageAdminContentFlow, {auth:true, admin:true});
})();
