/**
 * member-wa-space-feed-pin-patch.js v1.0
 *
 * Anpinnen von Beitraegen IM SPACE-FEED (nur Admin/Superadmin).
 * Bisher liess sich nur im Haupt-Feed pinnen (admin-post-pin-patch.js laeuft
 * ausschliesslich auf /dashboard + /feed und erwartet .wfc-menu/.wfc-badge,
 * die der Space-Renderer nicht erzeugt).
 *
 * Greift NICHT in den Renderer (member-wa-space-feed.js) ein, sondern patcht
 * das DOM nachtraeglich — analog member-wa-space-feed-ai-badge-patch.js:
 *   - MutationObserver scannt #sf-cards .wfc-card[data-post-id]
 *   - injiziert Pin-Button in die Action-Leiste rechts im .wfc-head
 *   - Klick -> POST /posts/{id}/pin -> Toast + DOM-Update (Pin-Icon + Sortierung)
 *
 * Backend (PostController::pin, SpacesController::memberFeed) unterstuetzt
 * Space-Posts bereits (is_pinned, ORDER BY is_pinned DESC).
 */
(function(){
'use strict';

function isAdmin(){
 var r = (typeof State !== 'undefined' && State.user) ? State.user.role : '';
 return r === 'admin' || r === 'superadmin';
}

/** Pin-Icon im Namens-Bereich der Card setzen/entfernen */
function setPinIcon(card, pinned){
 var nameEl = card.querySelector('.wfc-name');
 if (!nameEl) return;
 var existing = nameEl.querySelector('.wfc-pin');
 if (pinned && !existing){
  var sp = document.createElement('span');
  sp.className = 'wfc-pin';
  sp.innerHTML = '&#128204;'; // pin
  nameEl.appendChild(document.createTextNode(' '));
  nameEl.appendChild(sp);
 } else if (!pinned && existing){
  existing.remove();
 }
}

/** Button-Optik an aktuellen Pin-Status anpassen */
function styleBtn(btn, pinned){
 btn.title = pinned ? 'Losl\u00f6sen' : 'Anpinnen';
 btn.textContent = pinned ? '\u{1F4CC}' : '\u{1F4CD}';
 btn.style.color = pinned ? '#00a884' : '#8696a0';
}

/** angepinnte Card hinter bereits gepinnte Cards an den Anfang sortieren */
function reorderCard(card, pinned){
 var box = card.parentElement;
 if (!box) return;
 if (pinned){
  var anchor = null;
  var cards = box.querySelectorAll('.wfc-card[data-post-id]');
  for (var i = 0; i < cards.length; i++){
   if (cards[i] === card) continue;
   if (cards[i].querySelector('.wfc-pin')) anchor = cards[i];
   else break;
  }
  if (anchor) box.insertBefore(card, anchor.nextSibling);
  else box.insertBefore(card, box.firstChild);
 }
}

function onPinClick(btn){
 var card = btn.closest('.wfc-card[data-post-id]');
 if (!card) return;
 var id = card.dataset.postId;
 if (!id || btn.disabled) return;
 btn.disabled = true;
 API.post('/posts/' + id + '/pin').then(function(r){
  if (r != null){
   var pinned = !!r.is_pinned;
   styleBtn(btn, pinned);
   setPinIcon(card, pinned);
   reorderCard(card, pinned);
   if (typeof Toast !== 'undefined') Toast.success(pinned ? 'Angepinnt' : 'Losgel\u00f6st');
  }
  btn.disabled = false;
 }).catch(function(){
  if (typeof Toast !== 'undefined') Toast.error('Fehler beim Anpinnen');
  btn.disabled = false;
 });
}

function injectButton(card){
 if (card.hasAttribute('data-pin-injected')) return;
 // Action-Leiste rechts im Head (enthaelt Delete/Bookmark)
 var actions = card.querySelector('.wfc-head > div:last-child');
 if (!actions){ card.setAttribute('data-pin-injected', '1'); return; }
 if (actions.querySelector('.space-pin-btn')){ card.setAttribute('data-pin-injected', '1'); return; }

 var pinned = !!card.querySelector('.wfc-pin');
 var btn = document.createElement('button');
 btn.className = 'space-pin-btn';
 btn.style.cssText = 'background:none;border:none;cursor:pointer;padding:2px;font-size:14px;line-height:1';
 styleBtn(btn, pinned);
 btn.addEventListener('click', function(e){ e.stopPropagation(); onPinClick(btn); });
 actions.insertBefore(btn, actions.firstChild);
 card.setAttribute('data-pin-injected', '1');
}

function scanCards(){
 if (!isAdmin()) return;
 document.querySelectorAll('#sf-cards .wfc-card[data-post-id]').forEach(injectButton);
}

var _observer = null;
function startObserver(){
 if (_observer) return;
 try {
  _observer = new MutationObserver(function(mutations){
   var needs = false;
   for (var i = 0; i < mutations.length; i++){
    if (mutations[i].addedNodes && mutations[i].addedNodes.length){ needs = true; break; }
   }
   if (needs) requestAnimationFrame(scanCards);
  });
  _observer.observe(document.body, { childList: true, subtree: true });
 } catch(e){ /* Fallback ist setInterval */ }
}

function run(){ scanCards(); startObserver(); }

if (document.readyState === 'loading') {
 document.addEventListener('DOMContentLoaded', function(){ setTimeout(run, 700); });
} else {
 setTimeout(run, 700);
}

// Backup-Polling fuer Faelle, in denen der Observer eine Insertion verpasst
setInterval(scanCards, 1200);
})();
