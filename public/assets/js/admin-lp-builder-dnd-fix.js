/**
 * glulando.de — Builder DnD Fix v1.0
 * Fixes: Position-aware Drop, Drop-Indikator, Cross-Column + Cross-Section DnD
 */
(function() {
if (typeof LPBuilder === 'undefined') return;

var dropIndicator = null;
var dragData = null;

function getIndicator() {
    if (!dropIndicator) {
        dropIndicator = document.createElement('div');
        dropIndicator.className = 'b-drop-indicator';
        dropIndicator.style.cssText = 'height:3px;background:#8b5cf6;border-radius:2px;margin:4px 0;pointer-events:none;transition:opacity .15s;box-shadow:0 0 8px rgba(139,92,246,.4)';
    }
    return dropIndicator;
}

function removeIndicator() {
    if (dropIndicator && dropIndicator.parentNode) dropIndicator.parentNode.removeChild(dropIndicator);
}

function getDropIndex(colEl, y) {
    var els = colEl.querySelectorAll('.b-element');
    for (var i = 0; i < els.length; i++) {
        var rect = els[i].getBoundingClientRect();
        if (y < rect.top + rect.height / 2) return i;
    }
    return els.length;
}

function showIndicatorAt(colEl, idx) {
    removeIndicator();
    var ind = getIndicator();
    var els = colEl.querySelectorAll('.b-element');
    if (idx < els.length) colEl.insertBefore(ind, els[idx]);
    else {
        var addBtn = colEl.querySelector('.b-add-el');
        if (addBtn) colEl.insertBefore(ind, addBtn);
        else colEl.appendChild(ind);
    }
}

// Patch render um nach jedem Render DnD-Events zu binden
var origRender = LPBuilder.render;
LPBuilder.render = function() {
    origRender();
    setTimeout(patchDnDEvents, 0);
};

function patchDnDEvents() {
    document.querySelectorAll('#builder-canvas .b-element').forEach(function(el) {
        el.addEventListener('dragstart', onElDragStart);
        el.addEventListener('dragend', onElDragEnd);
    });
    document.querySelectorAll('#builder-canvas .b-column').forEach(function(col) {
        if (col.dataset.dndFixed) return;
        col.dataset.dndFixed = '1';
        col.addEventListener('dragover', onColOver, true);
        col.addEventListener('dragleave', onColLeave, true);
        col.addEventListener('drop', onColDrop, true);
    });
}

function onElDragStart(e) {
    var w = e.target.closest('.b-element');
    if (!w) return;
    dragData = { type:'move', sec:+w.dataset.sec, col:+w.dataset.col, el:+w.dataset.el };
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setData('text/plain', 'el-move');
    w.style.opacity = '0.4';
    e.stopPropagation();
}

function onElDragEnd(e) {
    var w = e.target.closest('.b-element');
    if (w) w.style.opacity = '';
    removeIndicator();
    dragData = null;
}

function onColOver(e) {
    e.preventDefault();
    e.stopPropagation();
    e.dataTransfer.dropEffect = 'move';
    var col = e.currentTarget;
    showIndicatorAt(col, getDropIndex(col, e.clientY));
    col.classList.add('b-col-over');
}

function onColLeave(e) {
    var col = e.currentTarget;
    if (e.relatedTarget && col.contains(e.relatedTarget)) return;
    col.classList.remove('b-col-over');
    removeIndicator();
}

function onColDrop(e) {
    e.preventDefault();
    e.stopPropagation();
    var col = e.currentTarget;
    col.classList.remove('b-col-over');
    removeIndicator();
    var tS = +col.dataset.sec, tC = +col.dataset.col;
    var dropIdx = getDropIndex(col, e.clientY);

    // Neues Element von Sidebar
    var nt = e.dataTransfer.getData('element-type');
    if (nt) {
        var newEl = window.LPBuilderElements ? LPBuilderElements.create(nt) : { id:'e_'+Math.random().toString(36).substr(2,6), type:nt, content:{}, styles:{} };
        var d = LPBuilder.getData();
        d.sections[tS].columns[tC].elements.splice(dropIdx, 0, newEl);
        LPBuilder.setData(d);
        LPBuilder.selectElement(tS, tC, dropIdx);
        dragData = null;
        return;
    }

    // Bestehendes Element verschieben
    if (dragData && dragData.type === 'move') {
        var fS = dragData.sec, fC = dragData.col, fE = dragData.el;
        var d2 = LPBuilder.getData();
        var src = d2.sections[fS].columns[fC].elements;
        var moved = src.splice(fE, 1)[0];
        if (!moved) { dragData = null; return; }
        // Index anpassen bei gleicher Spalte
        if (fS === tS && fC === tC && fE < dropIdx) dropIdx--;
        d2.sections[tS].columns[tC].elements.splice(dropIdx, 0, moved);
        LPBuilder.setData(d2);
    }
    dragData = null;
}

// CSS
if (!document.getElementById('b-dnd-css')) {
    var s = document.createElement('style'); s.id = 'b-dnd-css';
    s.textContent = '.b-element[draggable=true]{cursor:grab}.b-element[draggable=true]:active{cursor:grabbing}'
        + '.b-col-over{background:rgba(139,92,246,.04)!important;border-radius:8px}'
        + '.b-drop-indicator{animation:b-pulse 1s ease infinite}@keyframes b-pulse{0%,100%{opacity:1}50%{opacity:.5}}';
    document.head.appendChild(s);
}

setTimeout(patchDnDEvents, 1000);
})();
