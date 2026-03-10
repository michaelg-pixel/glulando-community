/**
 * glulando.de — Builder DnD + UI CSS v8.1
 * Slider, Preset-Buttons, Size-Buttons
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
    '.b-sz-btn.active{background:#8b5cf6;color:#fff;border-color:#8b5cf6}',
    '.b-preset-grid{display:grid;grid-template-columns:1fr 1fr 1fr;gap:6px}',
    '.b-preset-btn{padding:8px 6px;border:1px solid #e2e8f0;border-radius:8px;',
    'background:#fff;font-size:12px;font-weight:600;cursor:pointer;transition:all .15s}',
    '.b-preset-btn:hover{border-color:#8b5cf6;background:#f5f3ff;color:#8b5cf6}',
    '.b-slider{-webkit-appearance:none;width:100%;height:6px;border-radius:3px;',
    'background:#e2e8f0;outline:none;cursor:pointer}',
    '.b-slider::-webkit-slider-thumb{-webkit-appearance:none;width:18px;height:18px;',
    'border-radius:50%;background:#8b5cf6;cursor:pointer;box-shadow:0 1px 4px rgba(0,0,0,.15)}',
    '.b-slider::-moz-range-thumb{width:18px;height:18px;border:none;',
    'border-radius:50%;background:#8b5cf6;cursor:pointer}'
].join('');
document.head.appendChild(s);
})();
