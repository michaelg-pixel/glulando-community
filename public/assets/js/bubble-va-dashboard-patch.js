/**
 * bubble-va-dashboard-patch.js v1.0
 * Zeigt die Member-Bubble auch auf /dashboard und /spaces.
 * Die VA braucht Sichtbarkeit auf ALLEN Seiten.
 */
(function(){
'use strict';
if(typeof Router==='undefined') return;

/* Original resolve merken — wird von member-agent-bubble.js gesetzt */
var _prevResolve = Router.resolve;

Router.resolve = async function(){
  await _prevResolve.apply(this, arguments);

  var path = location.pathname;
  var isAuth = !!State?.token;
  var isAdmin = path.startsWith('/admin') || path.startsWith('/superadmin');
  var isImmersive = document.body.classList.contains('gl-immersive');
  var isPublic = ['/login','/register','/signup','/forgot-password','/reset-password','/guest'].includes(path);
  var isMember = (State?.user?.role === 'member') || (!isAdmin && isAuth);
  /* VA-relevante Seiten: Dashboard, Spaces — Bubble soll dort zeigen */
  var vaPages = ['/dashboard'];
  var isVAPage = vaPages.includes(path) || path.startsWith('/spaces');

  if(isAuth && isMember && !isImmersive && !isPublic && !isAdmin && isVAPage){
    if(typeof AgentBubble!=='undefined'){
      if(!AgentBubble.initialized) AgentBubble.render();
      else AgentBubble.updateQuickActions();
    }
  }
};
})();
