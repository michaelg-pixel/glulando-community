/**
 * glulando.de — Builder DnD CSS + Content-Fix v5.1
 * DnD-Logik in core.js v1.7
 * Diese Datei: Indikator-CSS + Content-Drag-Prevention
 */
(function() {

// ─── CSS ───
var s = document.createElement('style');
s.id = 'b-dnd-css';
s.textContent = [
    '.b-dnd-ind{height:3px;background:#8b5cf6;border-radius:2px;margin:3px 0;',
    'pointer-events:none;box-shadow:0 0 8px rgba(139,92,246,.5);',
    'animation:b-ind-pulse 1s ease infinite}',
    '@keyframes b-ind-pulse{0%,100%{opacity:1}50%{opacity:.5}}',
    '.b-element[draggable=true]{cursor:grab}',
    '.b-element[draggable=true]:active{cursor:grabbing}',
    // Verhindere nativen Drag auf allen Kindern innerhalb des Contents
    '.b-el-content *{-webkit-user-drag:none!important;user-drag:none!important}',
    '.b-el-content a,.b-el-content img,.b-el-content details,.b-el-content summary{',
    'pointer-events:none!important}',
    // Element-Bar bleibt klickbar
    '.b-el-bar{pointer-events:auto!important}',
    '.b-el-bar *{pointer-events:auto!important}'
].join('');
document.head.appendChild(s);

// ─── Nach jedem Render: innere draggable-Attribute entfernen ───
if (typeof LPBuilder !== 'undefined') {
    var _origRender = LPBuilder.render;
    LPBuilder.render = function() {
        _origRender.call(this);
        // Alle natuerlich draggbaren Elemente innerhalb von .b-el-content deaktivieren
        document.querySelectorAll('.b-el-content a, .b-el-content img').forEach(function(n) {
            n.draggable = false;
        });
    };
}

})();
