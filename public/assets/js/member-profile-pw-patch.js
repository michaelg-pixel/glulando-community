/**
 * glulando — Member Profile Password Patch v1.0
 *
 * Erweitert die Passwort-Änderung auf /profile um:
 * 1. Show/Hide-Toggle (Eye-Icon) für beide Passwortfelder
 * 2. Nutzung der neuen sicheren Route PATCH /users/me/password
 *    → andere Geräte/Sessions werden serverseitig abgemeldet
 *
 * Patch lädt NACH member-profile.js und überschreibt den save-pw Handler
 * durch Klonen des Buttons (entfernt alten Listener).
 */
(function(){
'use strict';

var _patched = false;

function isProfilePage(){ return location.pathname === '/profile'; }

function addEyeStyle(){
  if(document.getElementById('mp-pw-eye-style')) return;
  var s = document.createElement('style');
  s.id = 'mp-pw-eye-style';
  s.textContent =
    '.mp-pw-wrap{position:relative;}'+
    '.mp-pw-wrap .form-input{padding-right:42px;}'+
    '.mp-pw-eye{position:absolute;right:8px;top:50%;transform:translateY(-50%);'+
      'background:none;border:none;cursor:pointer;padding:6px;color:var(--text-muted,#94a3b8);'+
      'display:flex;align-items:center;justify-content:center;font-size:16px;line-height:1;}'+
    '.mp-pw-eye:hover{color:var(--primary,#3b82f6);}'+
    '.mp-pw-hint{font-size:12px;color:var(--text-muted,#94a3b8);margin-top:8px;line-height:1.4;}';
  document.head.appendChild(s);
}

function wrapWithEye(inputId){
  var inp = document.getElementById(inputId);
  if(!inp || inp.dataset.mpEye === '1') return;
  inp.dataset.mpEye = '1';
  var parent = inp.parentNode;
  // Wrapper anlegen
  var wrap = document.createElement('div');
  wrap.className = 'mp-pw-wrap';
  parent.insertBefore(wrap, inp);
  wrap.appendChild(inp);
  // Eye-Button
  var btn = document.createElement('button');
  btn.type = 'button';
  btn.className = 'mp-pw-eye';
  btn.setAttribute('aria-label', 'Passwort anzeigen');
  btn.innerHTML = '\uD83D\uDC41\uFE0F'; // 👁️
  btn.addEventListener('click', function(){
    var isPw = inp.type === 'password';
    inp.type = isPw ? 'text' : 'password';
    btn.innerHTML = isPw ? '\uD83D\uDC41\u200D\uD83D\uDDE8\uFE0F' : '\uD83D\uDC41\uFE0F'; // 👁‍🗨 oder 👁️
    btn.setAttribute('aria-label', isPw ? 'Passwort verbergen' : 'Passwort anzeigen');
  });
  wrap.appendChild(btn);
}

function rebindSaveHandler(){
  var btn = document.getElementById('save-pw');
  if(!btn || btn.dataset.mpPatched === '1') return;

  // Alten Listener durch Klonen entfernen
  var clone = btn.cloneNode(true);
  btn.parentNode.replaceChild(clone, btn);
  clone.dataset.mpPatched = '1';

  // Hint einfügen (einmalig)
  if(!document.getElementById('mp-pw-hint')){
    var hint = document.createElement('div');
    hint.id = 'mp-pw-hint';
    hint.className = 'mp-pw-hint';
    hint.innerHTML = '\uD83D\uDD12 Beim Passwort-Wechsel werden andere Ger\u00e4te automatisch abgemeldet.';
    clone.parentNode.insertBefore(hint, clone);
  }

  clone.addEventListener('click', async function(){
    var oldEl = document.getElementById('p-pw-old');
    var newEl = document.getElementById('p-pw');
    if(!oldEl || !newEl) return;
    var oldPw = (oldEl.value || '').trim();
    var newPw = newEl.value || '';
    if(!oldPw){ if(window.Toast) Toast.error('Aktuelles Passwort eingeben'); return; }
    if(!newPw || newPw.length < 8){ if(window.Toast) Toast.error('Neues Passwort: mind. 8 Zeichen'); return; }
    if(oldPw === newPw){ if(window.Toast) Toast.error('Neues Passwort muss sich vom aktuellen unterscheiden'); return; }

    clone.disabled = true;
    var origLabel = clone.innerHTML;
    clone.innerHTML = '\u23F3 Speichern...';
    try {
      var res = await API.patch('/users/me/password', {
        current_password: oldPw,
        new_password: newPw
      });
      if(res){
        oldEl.value = '';
        newEl.value = '';
        // Auch sichtbare Modi zurücksetzen
        oldEl.type = 'password';
        newEl.type = 'password';
        if(window.Toast) Toast.success('Passwort ge\u00e4ndert! Andere Ger\u00e4te wurden abgemeldet.');
      }
    } catch(e){
      if(window.Toast) Toast.error('Fehler beim Speichern');
    }
    clone.disabled = false;
    clone.innerHTML = origLabel;
  });
}

function applyPatch(){
  if(!isProfilePage()) return;
  if(!document.getElementById('p-pw') || !document.getElementById('save-pw')) return;
  addEyeStyle();
  wrapWithEye('p-pw-old');
  wrapWithEye('p-pw');
  rebindSaveHandler();
}

// Polling — /profile wird via Router clientseitig gerendert
setInterval(function(){
  if(!isProfilePage()){ return; }
  applyPatch();
}, 600);

// Initial bei DOM-Ready
if(document.readyState === 'loading'){
  document.addEventListener('DOMContentLoaded', applyPatch);
} else {
  setTimeout(applyPatch, 300);
}
})();
