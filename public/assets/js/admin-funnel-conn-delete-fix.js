/**
 * admin-funnel-conn-delete-fix.js v1.0
 * FIX: SVG Connection-Lösch-Buttons waren nicht klickbar weil fc2-inner drüberlag.
 * Lösung: fc2-inner bekommt pointer-events:none, fc2-node bekommt pointer-events:auto.
 */
(function(){
  if(document.getElementById('fc2-conn-fix-css')) return;
  const s = document.createElement('style');
  s.id = 'fc2-conn-fix-css';
  s.textContent = `
.fc2-inner { pointer-events: none !important; }
.fc2-node  { pointer-events: auto !important; }
.fc2-svg   { pointer-events: auto !important; z-index: 1 !important; }
.fc2-inner { z-index: 2 !important; }
`;
  document.head.appendChild(s);
})();
