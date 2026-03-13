/**
 * glulando.de — Preview Ext Patch v2.0
 * Replaces [type] placeholders in preview iframe with real renderers
 * Must load AFTER preview-v2.js and preview-extended.js in scripts.json
 */
(function() {
if (typeof LPBuilder === 'undefined') return;
var _orig = LPBuilder.openPreview;
if (!_orig) return;

LPBuilder.openPreview = function() {
    _orig.call(LPBuilder);

    setTimeout(function() {
        var frame = document.getElementById('builder-preview-frame');
        if (!frame) return;
        var doc = frame.contentDocument || frame.contentWindow.document;
        if (!doc) return;
        var ext = window.__lpPreviewExt;
        if (!ext) return;

        var data = LPBuilder.getData();
        var gs = data.globalStyles || {};
        var primary = gs.primaryColor || '#8b5cf6';

        /* Collect all elements in DOM order */
        var allEls = [];
        (data.sections || []).forEach(function(sec) {
            (sec.columns || []).forEach(function(col) {
                (col.elements || []).forEach(function(el) {
                    allEls.push(el);
                });
            });
        });

        /* Match .ew wrappers 1:1 with element data */
        var wrappers = doc.querySelectorAll('.ew');
        allEls.forEach(function(el, i) {
            if (i >= wrappers.length) return;
            var type = el.type;
            if (!ext[type]) return;
            var w = wrappers[i];
            if (w.innerHTML.indexOf('[' + type + ']') >= 0) {
                w.innerHTML = ext[type](el.content || {}, primary);
            }
        });

        /* Execute dynamic scripts inside iframe */
        _injectScripts(doc);
    }, 200);
};

function _injectScripts(doc) {
    /* Evergreen timer */
    if (doc.querySelector('[data-et-h]') && window.__lpEvergreenScript) {
        _runScript(doc, window.__lpEvergreenScript());
    }
    /* Carousel auto-rotate */
    if (doc.querySelector('[data-car]') && window.__lpCarouselScript) {
        _runScript(doc, window.__lpCarouselScript());
    }
}

function _runScript(doc, html) {
    var tmp = doc.createElement('div');
    tmp.innerHTML = html;
    var s = tmp.querySelector('script');
    if (s) {
        var ns = doc.createElement('script');
        ns.textContent = s.textContent;
        doc.body.appendChild(ns);
    }
}
})();
