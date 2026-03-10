/**
 * glulando.de — Builder DnD CSS v5.0
 * DnD-Logik jetzt direkt in core.js v1.5 integriert
 * Diese Datei liefert nur noch das Indikator-CSS
 */
(function() {
var s = document.createElement('style');
s.id = 'b-dnd-css';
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
