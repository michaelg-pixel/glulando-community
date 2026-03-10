/**
 * glulando.de — Builder DnD Fix v3.0
 * Event-Delegation auf Canvas-Level
 * Position-aware Drop mit visuellem Indikator
 * Funktioniert auch mit contenteditable Kindern
 */
(function() {
if (typeof LPBuilder === 'undefined') return;

var _drag = null;
var _ind = null;

function ind() {
    if (!_ind) {
        _ind = document.createElement('div');
        _ind.className = 'b-dnd-ind';
    }
    return _ind;
}
function hideInd() { if (_ind && _ind.parentNode) _ind.remove(); }

// Naechste Spalte finden
function findCol(el) {
    return el ? el.closest('.b-column') : null;
}

// Drop-Index: wo in der Spalte wird eingefuegt?
function dropIdx(col, y) {
    var els = col.querySelectorAll(':scope > .b-element');
    for (var i = 0; i < els.length; i++) {
        var r = els[i].getBoundingClientRect();
        if (y < r.top + r.height / 2) return i;
    }
    return els.length;
}

// Indikator positionieren
function showInd(col, idx) {
    hideInd();
    var i = ind();
    var els = col.querySelectorAll(':scope > .b-element');
    if (idx < els.length) {
        col.insertBefore(i, els[idx]);
    } else {
        var btn = col.querySelector('.b-add-el');
        btn ? col.insertBefore(i, btn) : col.appendChild(i);
    }
}

// ─── Canvas-Level Delegation (einmalig) ───
function setup() {
    var canvas = document.getElementById('builder-canvas');
    if (!canvas || canvas._dnd3) return;
    canvas._dnd3 = true;

    // DRAGSTART — Capture-Phase, vor allen anderen Handlern
    canvas.addEventListener('dragstart', function(e) {
        var el = e.target.closest('.b-element');
        if (!el) return;

        // contenteditable Kinder: Drag blockieren wenn Text selektiert
        var sel = window.getSelection();
        if (sel && sel.toString().length > 0) return;

        _drag = {
            sec: +el.dataset.sec,
            col: +el.dataset.col,
            el:  +el.dataset.el,
            id:  el.dataset.elId
        };
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', 'dnd-v3');
        el.style.opacity = '0.35';

        // Original-Handler blockieren
        e.stopImmediatePropagation();
    }, true);

    // DRAGEND — Aufraumen
    canvas.addEventListener('dragend', function(e) {
        var el = e.target.closest('.b-element');
        if (el) el.style.opacity = '';
        hideInd();
        _drag = null;
    }, true);

    // DRAGOVER — Capture-Phase auf Canvas
    canvas.addEventListener('dragover', function(e) {
        var col = findCol(e.target);
        if (!col) return;

        e.preventDefault();
        e.stopImmediatePropagation();
        e.dataTransfer.dropEffect = 'move';
        showInd(col, dropIdx(col, e.clientY));
    }, true);

    // DRAGLEAVE
    canvas.addEventListener('dragleave', function(e) {
        var col = findCol(e.target);
        if (!col) { hideInd(); return; }
        // Nur ausblenden wenn wirklich die Spalte verlassen
        var rel = e.relatedTarget;
        if (!rel || !col.contains(rel)) hideInd();
    }, true);

    // DROP — Capture-Phase auf Canvas
    canvas.addEventListener('drop', function(e) {
        var col = findCol(e.target);
        if (!col) { hideInd(); _drag = null; return; }

        e.preventDefault();
        e.stopImmediatePropagation();
        hideInd();

        var tS = +col.dataset.sec;
        var tC = +col.dataset.col;
        var idx = dropIdx(col, e.clientY);

        // 1) Neues Element von Sidebar?
        var nt = e.dataTransfer.getData('element-type');
        if (nt) {
            var ne = LPBuilderElements
                ? LPBuilderElements.create(nt)
                : { id:'e_'+Math.random().toString(36).substr(2,6),
                    type:nt, content:{}, styles:{} };
            var d = LPBuilder.getData();
            d.sections[tS].columns[tC].elements.splice(idx, 0, ne);
            LPBuilder.setData(d);
            LPBuilder.selectElement(tS, tC, idx);
            _drag = null;
            return;
        }

        // 2) Bestehendes Element verschieben
        if (!_drag) return;
        var data = LPBuilder.getData();
        var srcEls = data.sections[_drag.sec].columns[_drag.col].elements;
        var moved = srcEls.splice(_drag.el, 1)[0];
        if (!moved) { _drag = null; return; }

        // Index korrigieren bei gleicher Spalte
        if (_drag.sec === tS && _drag.col === tC && _drag.el < idx) {
            idx--;
        }

        data.sections[tS].columns[tC].elements.splice(idx, 0, moved);
        LPBuilder.setData(data);
        _drag = null;
    }, true);
}

// Setup bei jedem Render aufrufen (idempotent dank _dnd3 Flag)
var _origRender = LPBuilder.render;
LPBuilder.render = function() {
    _origRender.call(this);
    setup();
};

// Initiales Setup falls Canvas schon da
setTimeout(setup, 500);

// ─── CSS ───
var s = document.createElement('style');
s.id = 'b-dnd3-css';
s.textContent = [
    '.b-dnd-ind{height:3px;background:#8b5cf6;border-radius:2px;margin:3px 0;',
    'pointer-events:none;box-shadow:0 0 8px rgba(139,92,246,.5);',
    'animation:b-ind-pulse 1s ease infinite}',
    '@keyframes b-ind-pulse{0%,100%{opacity:1}50%{opacity:.5}}',
    '.b-element[draggable=true]{cursor:grab}',
    '.b-element[draggable=true]:active{cursor:grabbing}',
    '.b-element.b-dragging{opacity:.35!important}'
].join('');
document.head.appendChild(s);

})();
