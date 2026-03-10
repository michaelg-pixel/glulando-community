/**
 * glulando.de — Builder DnD Fix v4.0
 * Clone-and-Replace: Entfernt Original-Listener durch Node-Clone
 * Position-aware Drop mit visuellem Indikator
 * Sidebar-Drop + Element-Reorder funktionieren beide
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

function calcIdx(col, y) {
    var els = col.querySelectorAll(':scope > .b-element');
    for (var i = 0; i < els.length; i++) {
        var r = els[i].getBoundingClientRect();
        if (y < r.top + r.height / 2) return i;
    }
    return els.length;
}

function showInd(col, idx) {
    hideInd();
    var el = ind();
    var kids = col.querySelectorAll(':scope > .b-element');
    if (idx < kids.length) col.insertBefore(el, kids[idx]);
    else {
        var btn = col.querySelector('.b-add-el');
        btn ? col.insertBefore(el, btn) : col.appendChild(el);
    }
}

// ─── Nach jedem Render: Spalten-Listener ersetzen ───
var _origRender = LPBuilder.render;
LPBuilder.render = function() {
    _origRender.call(this);
    requestAnimationFrame(patchColumns);
};

function patchColumns() {
    var canvas = document.getElementById('builder-canvas');
    if (!canvas) return;

    // Element-DragStart: Original ist auf .b-element per addEventListener
    // Wir muessen nichts aendern — Element dragstart setzt nur dragData
    // Wir fangen das ab indem wir _drag setzen
    canvas.querySelectorAll('.b-element').forEach(function(el) {
        // Klick-Handler bleibt, nur dragstart erweitern
        el.addEventListener('dragstart', function(e) {
            var w = e.target.closest('.b-element');
            if (!w) return;
            _drag = { sec:+w.dataset.sec, col:+w.dataset.col, el:+w.dataset.el };
            w.style.opacity = '0.35';
        });
        el.addEventListener('dragend', function() {
            el.style.opacity = '';
            hideInd();
            _drag = null;
        });
    });

    // Spalten: Clone-and-Replace entfernt ALLE alten Listener
    canvas.querySelectorAll('.b-column').forEach(function(col) {
        var clone = col.cloneNode(true);
        // Klick-Handler auf "+ Element" Button wiederherstellen
        var addBtn = clone.querySelector('.b-add-el');
        if (addBtn) {
            var si = +clone.dataset.sec, ci = +clone.dataset.col;
            addBtn.onclick = function() {
                if (window.LPBuilderSidebar) LPBuilderSidebar.showFor(si, ci);
            };
        }
        // Klick-Handler auf Elemente wiederherstellen
        clone.querySelectorAll('.b-element').forEach(function(elNode) {
            var eSi = +elNode.dataset.sec, eCi = +elNode.dataset.col, eEi = +elNode.dataset.el;
            elNode.addEventListener('click', function(ev) {
                ev.stopPropagation();
                LPBuilder.selectElement(eSi, eCi, eEi);
            });
            // Element-Drag
            elNode.draggable = true;
            elNode.addEventListener('dragstart', function(ev) {
                _drag = { sec:eSi, col:eCi, el:eEi };
                ev.dataTransfer.effectAllowed = 'move';
                ev.dataTransfer.setData('text/plain', 'move');
                elNode.style.opacity = '0.35';
            });
            elNode.addEventListener('dragend', function() {
                elNode.style.opacity = '';
                hideInd();
                _drag = null;
            });
            // Inline-Buttons (move/copy/delete) aus b-el-bar
            restoreElButtons(elNode, eSi, eCi, eEi);
        });

        // Neue DnD-Listener auf Clone
        clone.addEventListener('dragover', function(e) {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            showInd(clone, calcIdx(clone, e.clientY));
        });
        clone.addEventListener('dragleave', function(e) {
            var rel = e.relatedTarget;
            if (rel && clone.contains(rel)) return;
            hideInd();
        });
        clone.addEventListener('drop', function(e) {
            e.preventDefault();
            e.stopPropagation();
            hideInd();
            var tS = +clone.dataset.sec;
            var tC = +clone.dataset.col;
            var idx = calcIdx(clone, e.clientY);

            // Neues Element von Sidebar?
            var nt = e.dataTransfer.getData('element-type');
            if (nt) {
                var ne = LPBuilderElements
                    ? LPBuilderElements.create(nt)
                    : {id:'e_'+Math.random().toString(36).substr(2,6),type:nt,content:{},styles:{}};
                var d = LPBuilder.getData();
                d.sections[tS].columns[tC].elements.splice(idx, 0, ne);
                LPBuilder.setData(d);
                LPBuilder.selectElement(tS, tC, idx);
                _drag = null;
                return;
            }

            // Bestehendes Element verschieben
            if (!_drag) return;
            var data = LPBuilder.getData();
            var srcEls = data.sections[_drag.sec].columns[_drag.col].elements;
            var moved = srcEls.splice(_drag.el, 1)[0];
            if (!moved) { _drag = null; return; }
            if (_drag.sec === tS && _drag.col === tC && _drag.el < idx) idx--;
            data.sections[tS].columns[tC].elements.splice(idx, 0, moved);
            LPBuilder.setData(data);
            _drag = null;
        });

        // Ersetzen
        col.parentNode.replaceChild(clone, col);
    });
}

// Element-Bar Buttons wiederherstellen (move/copy/delete)
function restoreElButtons(elNode, si, ci, ei) {
    var bar = elNode.querySelector('.b-el-bar');
    if (!bar) return;
    var btns = bar.querySelectorAll('button');
    // Reihenfolge: up, down, copy, delete
    if (btns[0]) btns[0].onclick = function(ev) { ev.stopPropagation(); LPBuilder.moveEl(si,ci,ei,-1); };
    if (btns[1]) btns[1].onclick = function(ev) { ev.stopPropagation(); LPBuilder.moveEl(si,ci,ei,1); };
    if (btns[2]) btns[2].onclick = function(ev) { ev.stopPropagation(); LPBuilder.duplicateEl(si,ci,ei); };
    if (btns[3]) btns[3].onclick = function(ev) { ev.stopPropagation(); LPBuilder.removeEl(si,ci,ei); };
}

// ─── CSS ───
var s = document.createElement('style');
s.id = 'b-dnd4-css';
s.textContent = [
    '.b-dnd-ind{height:3px;background:#8b5cf6;border-radius:2px;margin:3px 0;',
    'pointer-events:none;box-shadow:0 0 8px rgba(139,92,246,.5);',
    'animation:b-ind-pulse 1s ease infinite}',
    '@keyframes b-ind-pulse{0%,100%{opacity:1}50%{opacity:.5}}',
    '.b-element[draggable=true]{cursor:grab}',
    '.b-element[draggable=true]:active{cursor:grabbing}'
].join('');
document.head.appendChild(s);

})();
