/**
 * glulando.de — Builder DnD CSS v6.0
 * Reine CSS — keine JS-Patches mehr, DnD-Logik komplett in core.js v1.8
 */
(function() {
var s = document.createElement('style');
s.id = 'b-dnd-css';
s.textContent = [
    /* Drop-Indikator */
    '.b-dnd-ind{height:3px;background:#8b5cf6;border-radius:2px;margin:3px 0;',
    'pointer-events:none;box-shadow:0 0 8px rgba(139,92,246,.5);',
    'animation:b-ind-pulse 1s ease infinite}',
    '@keyframes b-ind-pulse{0%,100%{opacity:1}50%{opacity:.5}}',

    /* Grip-Handle */
    '.b-el-drag{cursor:grab!important;padding:4px 6px;border-radius:4px;transition:background .15s}',
    '.b-el-drag:hover{background:rgba(139,92,246,.15)}',
    '.b-el-drag:active{cursor:grabbing!important}',

    /* Element-Bar: immer sichtbar bei Hover */
    '.b-element .b-el-bar{opacity:0;transition:opacity .15s}',
    '.b-element:hover .b-el-bar,.b-element.b-el-selected .b-el-bar{opacity:1}',

    /* Drag-Zustand */
    '.b-element[draggable=true]{opacity:0.35;outline:2px dashed #8b5cf6}',

    /* Content: nativen Drag auf Kindern verhindern */
    '.b-el-content a,.b-el-content img{-webkit-user-drag:none!important}',

    /* Drop-Target Highlight */
    '.b-column.b-col-over{background:rgba(139,92,246,.04);border-color:#8b5cf6}'
].join('');
document.head.appendChild(s);
})();
