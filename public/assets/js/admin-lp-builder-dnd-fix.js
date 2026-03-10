/**
 * glulando.de — Builder DnD Fix v2.0
 * Komplett ueberarbeitetes position-aware Drag & Drop
 * Nutzt stopImmediatePropagation um Original-Handler zu blockieren
 * Elemente koennen an jede Position innerhalb und zwischen Spalten gezogen werden
 */
(function() {
if (typeof LPBuilder === 'undefined') return;

var indicator = null;
var _drag = null;

// ─── Drop-Indikator ───
function getInd() {
    if (!indicator) {
        indicator = document.createElement('div');
        indicator.style.cssText = 'height:3px;background:#8b5cf6;border-radius:2px;margin:2px 8px;pointer-events:none;box-shadow:0 0 6px rgba(139,92,246,.5)';
    }
    return indicator;
}
function hideInd() { if (indicator && indicator.parentNode) indicator.parentNode.removeChild(indicator); }

function calcDropIdx(colEl, y) {
    var els = colEl.querySelectorAll(':scope > .b-element');
    for (var i = 0; i < els.length; i++) {
        var r = els[i].getBoundingClientRect();
        if (y < r.top + r.height / 2) return i;
    }
    return els.length;
}

function placeInd(colEl, idx) {
    hideInd();
    var ind = getInd();
    var els = colEl.querySelectorAll(':scope > .b-element');
    if (idx < els.length) {
        colEl.insertBefore(ind, els[idx]);
    } else {
        var add = colEl.querySelector('.b-add-el');
        if (add) colEl.insertBefore(ind, add);
        else colEl.appendChild(ind);
    }
}

// ─── Komplett neue Render-Methode die DnD ersetzt ───
var _origRender = LPBuilder.render;

LPBuilder.render = function() {
    _origRender.call(this);

    // Warte 1 Tick damit DOM fertig ist, dann Original-DnD deaktivieren
    // und unsere Handler binden
    requestAnimationFrame(function() { bindDnD(); });
};

function bindDnD() {
    var canvas = document.getElementById('builder-canvas');
    if (!canvas) return;

    // ─── Element-Listener (ersetzen Original per Capture) ───
    canvas.querySelectorAll('.b-element').forEach(function(el) {
        // Capture-Phase dragstart — blockiert Original
        el.addEventListener('dragstart', function(e) {
            // Nur wenn direkt auf diesem Element
            var w = e.target.closest('.b-element');
            if (!w || w !== el) return;
            _drag = { sec: +w.dataset.sec, col: +w.dataset.col, el: +w.dataset.el };
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', 'dnd-move');
            w.style.opacity = '0.35';
            e.stopImmediatePropagation();
        }, true);

        el.addEventListener('dragend', function(e) {
            e.target.closest('.b-element').style.opacity = '';
            hideInd();
            _drag = null;
        }, true);
    });

    // ─── Column-Listener (Capture-Phase blockiert Original) ───
    canvas.querySelectorAll('.b-column').forEach(function(col) {
        if (col._dnd2) return;
        col._dnd2 = true;

        col.addEventListener('dragover', function(e) {
            e.preventDefault();
            e.stopImmediatePropagation();
            e.dataTransfer.dropEffect = 'move';
            placeInd(col, calcDropIdx(col, e.clientY));
        }, true);

        col.addEventListener('dragleave', function(e) {
            e.stopImmediatePropagation();
            // Nur reagieren wenn wirklich Spalte verlassen
            var rel = e.relatedTarget;
            if (rel && col.contains(rel)) return;
            col.classList.remove('b-col-over');
            hideInd();
        }, true);

        col.addEventListener('drop', function(e) {
            e.preventDefault();
            e.stopImmediatePropagation();
            hideInd();

            var tS = +col.dataset.sec;
            var tC = +col.dataset.col;
            var idx = calcDropIdx(col, e.clientY);

            // 1) Neues Element von Sidebar?
            var newType = e.dataTransfer.getData('element-type');
            if (newType) {
                var ne = LPBuilderElements
                    ? LPBuilderElements.create(newType)
                    : { id:'e_'+Math.random().toString(36).substr(2,6), type:newType, content:{}, styles:{} };
                var d1 = LPBuilder.getData();
                d1.sections[tS].columns[tC].elements.splice(idx, 0, ne);
                LPBuilder.setData(d1);
                LPBuilder.selectElement(tS, tC, idx);
                _drag = null;
                return;
            }

            // 2) Bestehendes Element verschieben
            if (!_drag) return;
            var d = LPBuilder.getData();
            var srcEls = d.sections[_drag.sec].columns[_drag.col].elements;
            var moved = srcEls.splice(_drag.el, 1)[0];
            if (!moved) { _drag = null; return; }

            // Index korrigieren bei gleicher Spalte
            if (_drag.sec === tS && _drag.col === tC && _drag.el < idx) idx--;

            d.sections[tS].columns[tC].elements.splice(idx, 0, moved);
            LPBuilder.setData(d);
            _drag = null;
        }, true);
    });
}

// ─── Minimales CSS ───
var s = document.createElement('style');
s.textContent = '.b-element[draggable]{cursor:grab}.b-element[draggable]:active{cursor:grabbing}';
document.head.appendChild(s);

})();
