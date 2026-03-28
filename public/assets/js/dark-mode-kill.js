/**
 * dark-mode-kill.js v1.0
 * Dark Mode komplett deaktiviert.
 * Force Light Mode, Toggle verstecken, localStorage bereinigen.
 */
(function(){

/* 1. State + Classes sofort bereinigen */
State.darkMode = false;
document.body.classList.remove('dark');
document.documentElement.classList.remove('dark');
localStorage.removeItem('gl_dark');

/* 2. Dark-Toggle im Topbar verstecken */
var s = document.createElement('style');
s.id = 'dark-kill-css';
s.textContent = '#dark-toggle{display:none!important}';
document.head.appendChild(s);

/* 3. MutationObserver: falls Layout.shell() spaeter dark-toggle einfuegt */
var obs = new MutationObserver(function(){
    if(document.body.classList.contains('dark')){
        document.body.classList.remove('dark');
        document.documentElement.classList.remove('dark');
        State.darkMode = false;
        localStorage.removeItem('gl_dark');
    }
});
obs.observe(document.body, { attributes: true, attributeFilter: ['class'] });

})();
