/**
 * toast-autohide-patch.js v1.0
 * Robuste Auto-Hide-Garantie fuer alle Toasts.
 *
 * Warum: Das Original Toast.show() nutzt setTimeout, aber bei SPA-Navigation,
 * Re-Rendering oder Container-Neuerstellung kann der Timer verloren gehen -
 * dann bleiben "✓ Entfernt." Toasts dauerhaft am Bildschirm kleben.
 *
 * Strategie:
 *  1) MutationObserver auf den Toast-Container.
 *     Jeder neu hinzugefuegte .toast bekommt einen harten
 *     Auto-Remove-Timer (4s fade + 400ms removal), der NICHT
 *     vom Original-Code abhaengt.
 *  2) Max 4 Toasts gleichzeitig — aelteste fliegt sofort raus.
 *  3) Safety-Sweep: Jede 2 Sek pruefen, ob Toasts aelter als 6 Sek
 *     existieren -> sofort entfernen.
 *  4) Bei SPA popstate: Alle Toasts sofort wegraeumen.
 */
(function(){
'use strict';

var TOAST_LIFETIME_MS = 4000;      // sichtbar
var FADE_DURATION_MS  = 400;       // fade-out
var MAX_TOASTS        = 4;
var SAFETY_MAX_AGE_MS = 6000;      // harter Cap
var SAFETY_INTERVAL   = 2000;

var SEEN = new WeakSet();

function removeToast(el){
 if (!el || !el.parentNode) return;
 try {
  el.style.transition = 'opacity ' + FADE_DURATION_MS + 'ms ease, transform ' + FADE_DURATION_MS + 'ms ease';
  el.style.opacity = '0';
  el.style.transform = (el.style.transform || '') + ' translateX(20px)';
  setTimeout(function(){
   try { if (el.parentNode) el.parentNode.removeChild(el); } catch(e){}
  }, FADE_DURATION_MS);
 } catch(e){
  try { if (el.parentNode) el.parentNode.removeChild(el); } catch(e2){}
 }
}

function trackToast(el){
 if (!el || SEEN.has(el)) return;
 SEEN.add(el);
 el.dataset.toastSpawn = String(Date.now());

 // harter Timer — unabhaengig vom Original
 setTimeout(function(){ removeToast(el); }, TOAST_LIFETIME_MS);
}

function enforceMax(container){
 if (!container) return;
 var toasts = container.querySelectorAll('.toast');
 if (toasts.length <= MAX_TOASTS) return;
 // aelteste (first children) zuerst entfernen
 var overflow = toasts.length - MAX_TOASTS;
 for (var i = 0; i < overflow; i++) {
  removeToast(toasts[i]);
 }
}

function attachObserver(container){
 if (!container || container._toastAutohideAttached) return;
 container._toastAutohideAttached = true;

 // bestehende Toasts auch tracken
 container.querySelectorAll('.toast').forEach(trackToast);

 var obs = new MutationObserver(function(mutations){
  for (var i = 0; i < mutations.length; i++) {
   var m = mutations[i];
   for (var j = 0; j < m.addedNodes.length; j++) {
    var n = m.addedNodes[j];
    if (n && n.nodeType === 1 && n.classList && n.classList.contains('toast')) {
     trackToast(n);
    }
   }
  }
  enforceMax(container);
 });
 obs.observe(container, { childList: true });
}

function findContainers(){
 var list = [];
 // Standard-Container
 document.querySelectorAll('.toast-container').forEach(function(c){ list.push(c); });
 // Fallback: Toast-Objekt aus der App
 if (window.Toast && Toast.container && list.indexOf(Toast.container) === -1) {
  list.push(Toast.container);
 }
 return list;
}

// Initial + periodisch: Container finden und observieren
function scan(){
 findContainers().forEach(attachObserver);
}

// Safety-Sweep: Entfernt Toasts die trotz allem zu lange leben
function safetySweep(){
 var now = Date.now();
 document.querySelectorAll('.toast').forEach(function(el){
  var spawn = parseInt(el.dataset.toastSpawn || '0', 10);
  if (!spawn) {
   // nie getrackt worden — jetzt mit kurzer Schonfrist entfernen
   el.dataset.toastSpawn = String(now - (SAFETY_MAX_AGE_MS - 1500));
   return;
  }
  if (now - spawn > SAFETY_MAX_AGE_MS) {
   removeToast(el);
  }
 });
}

// Navigation: alle Toasts weg
function flushAll(){
 document.querySelectorAll('.toast').forEach(function(el){
  try { if (el.parentNode) el.parentNode.removeChild(el); } catch(e){}
 });
}

function boot(){
 if (!document.body) { setTimeout(boot, 150); return; }
 scan();
 // Container kann sich neu erstellen (toast-fix rebuilt ihn) → weiter suchen
 setInterval(scan, 1500);
 setInterval(safetySweep, SAFETY_INTERVAL);
 window.addEventListener('popstate', flushAll);
 // Klick auf Toast selbst = sofort weg
 document.addEventListener('click', function(e){
  var t = e.target && e.target.closest && e.target.closest('.toast');
  if (t) removeToast(t);
 }, true);
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
else boot();

})();
