/**
 * glulando.de — Preview Footer Inject Patch v1.1
 * v1.1: Kein early-return mehr — check erst beim Klick, nicht beim Laden
 * Garantiert Footer im Preview-iframe, egal welche Override-Kette.
 * Muss NACH admin-lp-builder-footer.js geladen werden!
 */
(function() {
if (typeof LPBuilder === 'undefined' || !LPBuilder.openPreview) return;

var _prev = LPBuilder.openPreview;

LPBuilder.openPreview = function() {
    _prev.call(LPBuilder);

    setTimeout(function() {
        if (!window.LPBuilderFooter) return;
        var frame = document.getElementById('builder-preview-frame');
        if (!frame) return;
        var doc = frame.contentDocument || (frame.contentWindow && frame.contentWindow.document);
        if (!doc || !doc.body) return;

        if (doc.body.innerHTML.indexOf('Impressum') > -1 || doc.body.innerHTML.indexOf('Datenschutz') > -1) return;

        var fHtml = LPBuilderFooter.renderHtml();
        if (!fHtml) return;

        var fDiv = doc.createElement('div');
        fDiv.innerHTML = fHtml;
        doc.body.appendChild(fDiv);
    }, 600);
};
})();
