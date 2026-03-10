/**
 * glulando.de — Builder DnD Enhancement v5.2
 * - Drag nur ueber Grip-Handle (.b-el-drag) starten
 * - Canvas-Klasse waehrend Drag fuer pointer-events Steuerung
 * - Indikator-CSS
 */
(function() {
if (typeof LPBuilder === 'undefined') return;

// ─── Render patchen: draggable=false default, Handle aktiviert ───
var _origRender = LPBuilder.render;
LPBuilder.render = function() {
    _origRender.call(this);
    // Elements: draggable nur per Handle
    document.querySelectorAll('.b-element').forEach(function(el) {
        el.draggable = false;
        var handle = el.querySelector('.b-el-drag');
        if (!handle || handle._dnd52) return;
        handle._dnd52 = true;
        handle.addEventListener('mousedown', function() {
            el.draggable = true;
        });
        handle.addEventListener('touchstart', function() {
            el.draggable = true;
        }, { passive: true });
    });
    // Innere draggable Elemente deaktivieren
    document.querySelectorAll('.b-el-content a, .b-el-content img').forEach(function(n) {
        n.draggable = false;
    });
};

// ─── dragend: draggable wieder deaktivieren + Canvas-Klasse entfernen ───
var _origDragEnd = null;
// Wir patchen onElDragStart/End indirekt ueber Canvas-Event-Delegation
var canvas = null;

function setupCanvasListeners() {
    canvas = document.getElementById('builder-canvas');
    if (!canvas || canvas._dnd52) return;
    canvas._dnd52 = true;

    // Beim Dragstart: Canvas-Klasse setzen
    canvas.addEventListener('dragstart', function(e) {
        var el = e.target.closest('.b-element');
        if (el) canvas.classList.add('b-drag-active');
    });

    // Beim Dragend: Canvas-Klasse entfernen + draggable zuruecksetzen
    canvas.addEventListener('dragend', function(e) {
        canvas.classList.remove('b-drag-active');
        var el = e.target.closest('.b-element');
        if (el) el.draggable = false;
    });
}

// Setup nach jedem Render
var _origRender2 = LPBuilder.render;
LPBuilder.render = function() {
    _origRender2.call(this);
    setupCanvasListeners();
};

// Initial
setTimeout(setupCanvasListeners, 500);

// ─── CSS ───
var s = document.createElement('style');
s.id = 'b-dnd52-css';
s.textContent = [
    '.b-dnd-ind{height:3px;background:#8b5cf6;border-radius:2px;margin:3px 0;',
    'pointer-events:none;box-shadow:0 0 8px rgba(139,92,246,.5);',
    'animation:b-ind-pulse 1s ease infinite}',
    '@keyframes b-ind-pulse{0%,100%{opacity:1}50%{opacity:.5}}',
    // Grip-Handle: immer sichtbar und greifbar
    '.b-el-drag{cursor:grab!important;-webkit-user-drag:element}',
    '.b-el-drag:active{cursor:grabbing!important}',
    // Waehrend Drag: Content nicht interaktiv (verhindert contenteditable-Interferenz)
    '.b-drag-active .b-el-content{pointer-events:none}',
    '.b-drag-active .b-el-content *{-webkit-user-drag:none!important}',
    // Im Normalzustand: Content bleibt klickbar/editierbar
    '.b-element{cursor:default}',
    '.b-element[draggable=true]{opacity:0.35}'
].join('');
document.head.appendChild(s);

})();
