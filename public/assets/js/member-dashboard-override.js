/**
 * member-dashboard-override.js v1.0
 * Entfernt die alte /dashboard Route aus app.js und erzwingt WA-Dashboard.
 * Muss VOR member-dashboard-wa.js laden.
 */
(function(){
if(typeof Router==='undefined')return;

/* Alte /dashboard Route sofort ueberschreiben mit Redirect-Stub */
Router.add('/dashboard',function(_,el){
 /* Wenn member-dashboard-wa.js geladen ist, passiert hier nichts —
    weil dessen spaeteres Router.add() diesen Stub ueberschreibt.
    Falls WA NICHT geladen: Fallback-Meldung statt altes Dashboard */
 el.innerHTML='<div style="display:flex;align-items:center;justify-content:center;min-height:60vh;flex-direction:column;gap:12px;opacity:.5"><div style="font-size:48px">&#128172;</div><div>Dashboard wird geladen...</div></div>';
 /* Retry: Warte auf WaDash */
 var tries=0;
 var iv=setInterval(function(){
  tries++;
  if(typeof WaDash!=='undefined'){clearInterval(iv);Router.navigate('/dashboard',true);return;}
  if(tries>20)clearInterval(iv);
 },200);
},{auth:true});
})();
