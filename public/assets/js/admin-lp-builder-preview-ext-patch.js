/**
 * glulando.de — Preview Extended Patch v1.0
 * Hooks __lpPreviewExt renderers into LPBuilder.openPreview
 * Must load AFTER admin-lp-builder-preview-v2.js and admin-lp-builder-preview-extended.js
 */
(function() {
if (typeof LPBuilder === 'undefined' || !window.__lpPreviewExt) return;

var _origOpen = LPBuilder.openPreview;
LPBuilder.openPreview = function() {
    // Temporarily patch the global rEl if preview-v2 uses it via openPreview override
    // Since preview-v2 already overrides openPreview with its own rEl, we need to
    // intercept the HTML generation. We do this by wrapping the iframe write.
    _origOpen.call(LPBuilder);

    // After preview opens, re-execute scripts inside the iframe for evergreen timers etc.
    setTimeout(function() {
        var frame = document.getElementById('builder-preview-frame');
        if (!frame) return;
        var doc = frame.contentDocument || frame.contentWindow.document;
        if (!doc) return;

        // Find placeholder elements [type] and replace them
        var ext = window.__lpPreviewExt;
        var data = LPBuilder.getData();
        var gs = data.globalStyles || {};
        var primary = gs.primaryColor || '#8b5cf6';

        // Find all placeholder divs with [element_type] pattern
        doc.querySelectorAll('.ew').forEach(function(wrapper) {
            var inner = wrapper.innerHTML.trim();
            var match = inner.match(/^\[(\w+)\]$/);
            if (!match) return;
            var type = match[1];
            if (!ext[type]) return;

            // Find the matching element data
            var elData = findElementByType(data, type);
            if (!elData) return;

            wrapper.innerHTML = ext[type](elData.content || {}, primary);
        });

        // Inject evergreen timer script
        if (doc.querySelector('[data-et-h]') && window.__lpEvergreenScript) {
            var s = doc.createElement('div');
            s.innerHTML = window.__lpEvergreenScript();
            var script = s.querySelector('script');
            if (script) {
                var ns = doc.createElement('script');
                ns.textContent = script.textContent;
                doc.body.appendChild(ns);
            }
        }

        // Inject carousel script
        if (doc.querySelector('[data-car]') && window.__lpCarouselScript) {
            var s2 = doc.createElement('div');
            s2.innerHTML = window.__lpCarouselScript();
            var sc2 = s2.querySelector('script');
            if (sc2) {
                var ns2 = doc.createElement('script');
                ns2.textContent = sc2.textContent;
                doc.body.appendChild(ns2);
            }
        }
    }, 200);
};

function findElementByType(data, type) {
    for (var si = 0; si < (data.sections||[]).length; si++) {
        var cols = data.sections[si].columns || [];
        for (var ci = 0; ci < cols.length; ci++) {
            var els = cols[ci].elements || [];
            for (var ei = 0; ei < els.length; ei++) {
                if (els[ei].type === type) return els[ei];
            }
        }
    }
    return null;
}
})();
