/**
 * community-event-admin-only-patch.js v1.1 (2026-05-17)
 * v1.1 FIX: isAdmin() - State ist const im app.js script-scope, NICHT window.State.
 *          window.State war immer undefined => isAdmin() returned IMMER false
 *          => auch echte Admins haben den Composer nicht gesehen.
 * Event-Spaces sind read-only fuer Members.
 * Nur Admin/SuperAdmin koennen Termine anlegen.
 * Patcht GLEventUI.onSpaceOpen + GLEventUI.onComposerToggle.
 */
(function(){
'use strict';

function isAdmin(){
  try {
    var r = (typeof State !== 'undefined' && State && State.user && State.user.role) || '';
    return r === 'admin' || r === 'superadmin';
  } catch(e){ return false; }
}

function isEventSpace(ctx){
  return !!(ctx && ctx.raw && ctx.raw.space_type === 'event');
}

function hideComposerForMember(ctx){
  if (!isEventSpace(ctx) || isAdmin()) return;
  var btn = document.getElementById('sf-compose-btn');
  var comp = document.getElementById('sf-composer');
  if (btn) btn.style.display = 'none';
  if (comp) comp.style.display = 'none';

  // Read-only Hinweis-Banner direkt vor den Cards
  var cards = document.getElementById('sf-cards');
  if (cards && !document.getElementById('gl-evt-readonly-hint')) {
    var hint = document.createElement('div');
    hint.id = 'gl-evt-readonly-hint';
    hint.style.cssText = 'margin:0 0 12px;padding:12px 14px;border-radius:10px;'
      + 'background:linear-gradient(135deg,#eef2ff,#f0fdf4);border:1px solid #c7d2fe;'
      + 'font-size:13px;color:#374151;line-height:1.45;display:flex;gap:10px;align-items:center';
    hint.innerHTML = '<div style="font-size:20px">\u{1F4C5}</div>'
      + '<div style="flex:1"><div style="font-weight:600;color:#1e293b;margin-bottom:2px">Termine</div>'
      + '<div style="color:#64748b;font-size:12px">Neue Termine werden nur vom Coach angelegt. '
      + 'Du kannst weiter zusagen, kommentieren und reagieren.</div></div>';
    cards.parentNode.insertBefore(hint, cards);
  }
}

function patch(){
  if (!window.GLEventUI) return setTimeout(patch, 200);

  var origOnSpaceOpen = window.GLEventUI.onSpaceOpen;
  window.GLEventUI.onSpaceOpen = function(item){
    try { origOnSpaceOpen.call(this, item); } catch(e){}
    var self = this;
    setTimeout(function(){ hideComposerForMember(item); }, 60);
    setTimeout(function(){ hideComposerForMember(item); }, 250);
  };

  var origOnToggle = window.GLEventUI.onComposerToggle;
  window.GLEventUI.onComposerToggle = function(isOpen, ctx){
    if (isOpen && isEventSpace(ctx) && !isAdmin()) {
      var comp = document.getElementById('sf-composer');
      if (comp) comp.style.display = 'none';
      try { window.Toast && Toast.info && Toast.info('Nur Admins koennen Termine anlegen'); } catch(e){}
      return;
    }
    try { origOnToggle.call(this, isOpen, ctx); } catch(e){}
  };
}
patch();
})();
