/**
 * dark-mode-kill.js v2.0
 * v2.0 (2026-07-24): AUSNAHME fuer Member-Community-Ansicht.
 *      Dark Mode bleibt fuer Admin/SuperAdmin deaktiviert (dort ist das CSS
 *      nicht dark-faehig -> dunkle .sidebar 260px + Layout-Bruch).
 *      Member duerfen jetzt umschalten (member-dark-toggle.js +
 *      member-dark-theme.css). Erkennung: role === 'member'.
 *      Solange State.user noch nicht geladen ist, entscheidet der
 *      localStorage-Key 'gl_member_dark' — sonst wuerde der FOUC-Fix aus
 *      member-dark-toggle.js sofort wieder gekillt.
 * v1.0: Dark Mode komplett deaktiviert.
 */
(function(){

/* Member duerfen Dark Mode nutzen -> Kill aussetzen */
function memberDarkAllowed(){
    try{
        /* Admin-Routen: niemals dark (CSS dort nicht dark-faehig) */
        if(location.pathname.indexOf('/admin') === 0) return false;
        /* State geladen -> autoritativ entscheiden */
        if(typeof State !== 'undefined' && State.user && State.user.role){
            return State.user.role === 'member';
        }
        /* State noch nicht da: Member-Praeferenz aus localStorage respektieren,
           sonst wuerde der FOUC-Fix aus member-dark-toggle.js sofort gekillt. */
        return localStorage.getItem('gl_member_dark') === '1';
    }catch(e){ return false; }
}

/* 1. State + Classes bereinigen (nur wenn nicht Member) */
if(!memberDarkAllowed()){
    if(typeof State !== 'undefined') State.darkMode = false;
    document.body.classList.remove('dark');
    document.documentElement.classList.remove('dark');
    localStorage.removeItem('gl_dark');
}

/* 2. Dark-Toggle im Topbar verstecken (alter Admin-Toggle bleibt weg).
      .wa-theme-tgl ist NICHT betroffen — eigener Selektor. */
var s = document.createElement('style');
s.id = 'dark-kill-css';
s.textContent = '#dark-toggle{display:none!important}';
document.head.appendChild(s);

/* 3. MutationObserver: entfernt dark NUR wenn kein Member */
var obs = new MutationObserver(function(){
    if(memberDarkAllowed()) return;
    if(document.body.classList.contains('dark')){
        document.body.classList.remove('dark');
        document.documentElement.classList.remove('dark');
        if(typeof State !== 'undefined') State.darkMode = false;
        localStorage.removeItem('gl_dark');
    }
});
obs.observe(document.body, { attributes: true, attributeFilter: ['class'] });

})();
