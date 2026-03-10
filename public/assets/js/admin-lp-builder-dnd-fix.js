/**
 * glulando.de — Builder DnD CSS v7.0
 * Reine CSS — kein JS, kein Patching
 */
(function() {
var s = document.createElement('style');
s.id = 'b-dnd-css';
s.textContent = [
    '.b-dnd-ind{height:3px;background:#8b5cf6;border-radius:2px;margin:3px 0;',
    'pointer-events:none;box-shadow:0 0 8px rgba(139,92,246,.5);',
    'animation:b-ind-pulse 1s ease infinite}',
    '@keyframes b-ind-pulse{0%,100%{opacity:1}50%{opacity:.5}}',
    '.b-el-drag{cursor:grab!important}',
    '.b-el-drag:active{cursor:grabbing!important}',
    '.b-column.b-col-over{background:rgba(139,92,246,.04);outline:2px dashed rgba(139,92,246,.3)}'
].join('');
document.head.appendChild(s);
})();
