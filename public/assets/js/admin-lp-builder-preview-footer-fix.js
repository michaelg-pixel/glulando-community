/**
 * glulando.de — Preview Footer Inject v3.0
 * v3.0: Polling-basiert statt openPreview-Wrap — kann NICHT von Override-Kette gebrochen werden.
 * Prueft alle 800ms ob Vorschau offen + Footer fehlt → injiziert.
 */
(function() {
var YR = new Date().getFullYear();
var FB = '<div style="text-align:center;padding:12px 16px;background:transparent;border-top:1px solid #E5E7EB">'
    + '<a href="/legal/impressum" style="color:#6B7280;text-decoration:none;font-size:12px">Impressum</a>'
    + '<span style="color:#6B728033;margin:0 6px">|</span>'
    + '<a href="/legal/datenschutz" style="color:#6B7280;text-decoration:none;font-size:12px">Datenschutz</a>'
    + '<span style="color:#6B728033;margin:0 6px">|</span>'
    + '<a href="/legal/agb" style="color:#6B7280;text-decoration:none;font-size:12px">AGB</a>'
    + '<div style="margin-top:6px;font-size:11px;color:#6B728099">&copy; ' + YR + '</div>'
    + '<div style="margin-top:4px;font-size:10px;color:#6B728066">Powered by glulando</div></div>';

setInterval(function() {
    var ov = document.getElementById('builder-preview-overlay');
    if (!ov || ov.style.display === 'none' || ov.style.display === '') return;
    var fr = document.getElementById('builder-preview-frame');
    if (!fr) return;
    var doc;
    try { doc = fr.contentDocument || (fr.contentWindow && fr.contentWindow.document); } catch(e) { return; }
    if (!doc || !doc.body || doc.body.children.length < 2) return;
    if (doc.querySelector('.gl-pv-ftr')) return;

    var h = '';
    try { if (window.LPBuilderFooter) h = LPBuilderFooter.renderHtml(); } catch(e) {}
    if (!h) h = FB;

    var d = doc.createElement('div');
    d.className = 'gl-pv-ftr';
    d.innerHTML = h;
    doc.body.appendChild(d);
}, 800);
})();
