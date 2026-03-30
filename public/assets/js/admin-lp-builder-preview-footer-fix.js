/**
 * glulando.de — Preview Footer Inject v2.0
 * v2.0: Hardcoded Fallback + Multi-Retry (300/600/1000ms) — funktioniert unabhaengig von LPBuilderFooter
 * Egal welche Override-Kette: Footer wird IMMER im Preview-iframe injiziert.
 */
(function() {
if (typeof LPBuilder === 'undefined' || !LPBuilder.openPreview) return;

var _prev = LPBuilder.openPreview;
var YR = new Date().getFullYear();
var FALLBACK = '<div style="text-align:center;padding:12px 16px;background:transparent;border-top:1px solid #E5E7EB">'
    + '<a href="/legal/impressum" style="color:#6B7280;text-decoration:none;font-size:12px">Impressum</a>'
    + '<span style="color:#6B728033;margin:0 6px">|</span>'
    + '<a href="/legal/datenschutz" style="color:#6B7280;text-decoration:none;font-size:12px">Datenschutz</a>'
    + '<span style="color:#6B728033;margin:0 6px">|</span>'
    + '<a href="/legal/agb" style="color:#6B7280;text-decoration:none;font-size:12px">AGB</a>'
    + '<div style="margin-top:6px;font-size:11px;color:#6B728099">&copy; ' + YR + '</div>'
    + '<div style="margin-top:4px;font-size:10px;color:#6B728066">Powered by glulando</div></div>';

function inject() {
    var frame = document.getElementById('builder-preview-frame');
    if (!frame) return;
    var doc = frame.contentDocument || (frame.contentWindow && frame.contentWindow.document);
    if (!doc || !doc.body) return;
    if (doc.querySelector('.gl-pv-ftr')) return;
    if (doc.body.innerHTML.indexOf('gl-pv-ftr') > -1) return;

    var h = '';
    try { if (window.LPBuilderFooter) h = LPBuilderFooter.renderHtml(); } catch(e) {}
    if (!h) h = FALLBACK;

    var d = doc.createElement('div');
    d.className = 'gl-pv-ftr';
    d.innerHTML = h;
    doc.body.appendChild(d);
}

LPBuilder.openPreview = function() {
    _prev.call(LPBuilder);
    setTimeout(inject, 300);
    setTimeout(inject, 700);
    setTimeout(inject, 1200);
};
})();
