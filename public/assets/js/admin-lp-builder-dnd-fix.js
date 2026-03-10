/**
 * glulando.de — Builder DnD + Image Size CSS v8.0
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
    '.b-column.b-col-over{background:rgba(139,92,246,.04);outline:2px dashed rgba(139,92,246,.3)}',
    '.b-set-sizes{display:flex;gap:4px;flex-wrap:wrap}',
    '.b-sz-btn{padding:6px 12px;border:1px solid #e2e8f0;border-radius:8px;',
    'background:#fff;font-size:13px;cursor:pointer;transition:all .15s}',
    '.b-sz-btn:hover{border-color:#8b5cf6;color:#8b5cf6}',
    '.b-sz-btn.active{background:#8b5cf6;color:#fff;border-color:#8b5cf6}'
].join('');
document.head.appendChild(s);
})();
