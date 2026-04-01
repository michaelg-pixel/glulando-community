/**
 * glulando.de — ContentFlow Buttons Patch v3.0
 * Fuegt Reel, Story und Toolkit Buttons in ContentFlow ein
 */

(function() {
    const orig = window.PageAdminContentFlow;
    if (!orig) return;

    window.PageAdminContentFlow = async function(params, el) {
        await orig(params, el);
        const anchor = document.getElementById('acf-autopilot');
        if (!anchor) return;

        const btns = [
            { id: 'acf-reel', label: '\uD83C\uDFAC Reel', bg: 'linear-gradient(135deg,#EC4899,#8B5CF6)', fn: () => window.ReelGenerator?.open() },
            { id: 'acf-story', label: '\uD83D\uDCF7 Story', bg: 'linear-gradient(135deg,#F59E0B,#EC4899)', fn: () => window.StoryGenerator?.open() },
            { id: 'acf-toolkit', label: '\uD83D\uDEE0 Toolkit', bg: 'linear-gradient(135deg,#06B6D4,#3B82F6)', fn: () => window.ContentToolkit?.open('carousel') },
        ];

        let prev = anchor;
        btns.forEach(cfg => {
            if (document.getElementById(cfg.id)) return;
            const b = document.createElement('button');
            b.id = cfg.id; b.className = 'btn btn-sm';
            b.style.cssText = `background:${cfg.bg};color:#fff;border:0;`;
            b.innerHTML = cfg.label;
            b.addEventListener('click', cfg.fn);
            prev.parentNode.insertBefore(b, prev.nextSibling);
            prev = b;
        });
    };

    if (typeof Router !== 'undefined') Router.add('/admin/content', window.PageAdminContentFlow, {auth:true, admin:true});
})();
