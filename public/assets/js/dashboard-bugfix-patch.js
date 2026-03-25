/**
 * dashboard-bugfix-patch.js v2.0
 * v2.0: KEIN doppelter Event-Handler mehr! Nur CSS + Body-Klasse + KI-Kontext
 *
 * Behebt:
 * 1. Topbar/Sidebar/Home-Button auf /dashboard via CSS-Klasse
 * 2. KI-Seitenkontext fuer /dashboard
 * 3. Cleanup beim Verlassen
 *
 * NICHT mehr enthalten (verursachte Double-Toggle):
 * - Compose-Button Handler (Original in feed-cards-patch reicht)
 * - Back-Button Handler (Original in wa-content reicht)
 * - FAB Handler (Original in plus-menu reicht)
 */
(function(){
'use strict';

/* ═══════════════════════════════════════════
   1. Body-Klasse gl-dash synchronisieren
   ═══════════════════════════════════════════ */
function syncClass() {
  if (!document.body) return;
  document.body.classList.toggle('gl-dash', location.pathname === '/dashboard');
}
setInterval(syncClass, 200);

/* ═══════════════════════════════════════════
   2. KI-Seitenkontext fuer /dashboard
   ═══════════════════════════════════════════ */
function injectPageContext() {
  if (typeof BubbleAgent === 'undefined') return;
  if (BubbleAgent._dashCtxPatched) return;
  BubbleAgent._dashCtxPatched = true;

  var _origCtx = BubbleAgent.getPageContext;
  if (!_origCtx) return;

  BubbleAgent.getPageContext = function() {
    if (location.pathname === '/dashboard') {
      return {
        type: 'member_dashboard',
        page: '/dashboard',
        page_title: 'Member Dashboard (WhatsApp-Style)',
        page_content: 'AKTUELLE SEITE: Member-Dashboard im WhatsApp-Design. ' +
          'Sektionen: Community (Feed-Posts), Chats (DMs + Gruppen), ' +
          'Kanaele (Spaces), Kurse, KI-Coach, Updates, Medien, Einstellungen. ' +
          'Der User kann Posts erstellen, Medien hochladen, mit dem Coach chatten ' +
          'und durch Communities navigieren.'
      };
    }
    return _origCtx.call(this);
  };
}

var _waitBA = setInterval(function() {
  if (typeof BubbleAgent === 'undefined') return;
  clearInterval(_waitBA);
  injectPageContext();
}, 200);

})();
