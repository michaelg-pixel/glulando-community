/**
 * glulando.de — Preview Footer Inject Patch v1.0
 * Garantiert Footer im Preview-iframe, egal welche Override-Kette.
 * Laeuft NACH allen preview-*.js Patches.
 */
(function() {
if (typeof LPBuilder === 'undefined' || !LPBuilder.openPreview) return;
if (!window.LPBuilderFooter) return;

var _prev = LPBuilder.openPreview;

LPBuilder.openPreview = function() {
    _prev.call(LPBuilder);

    /* Nach 500ms pruefen ob Footer im iframe fehlt, dann injizieren */
    setTimeout(function() {
        var frame = document.getElementById('builder-preview-frame');
        if (!frame) return;
        var doc = frame.contentDocument || (frame.contentWindow && frame.contentWindow.document);
        if (!doc || !doc.body) return;

        /* Schon ein Footer drin? Dann nichts tun */
        if (doc.body.innerHTML.indexOf('Impressum') > -1 || doc.body.innerHTML.indexOf('Datenschutz') > -1) return;

        /* Footer HTML holen */
        var fHtml = LPBuilderFooter.renderHtml();
        if (!fHtml) return;

        /* Footer-Div erstellen und ans Ende von body anhaengen */
        var fDiv = doc.createElement('div');
        fDiv.className = 'gl-preview-footer';
        fDiv.innerHTML = fHtml;
        doc.body.appendChild(fDiv);
    }, 500);
};
})();
