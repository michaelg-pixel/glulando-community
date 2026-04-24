/**
 * admin-fake-member-routes.js v1.0
 * Registriert fehlende SPA-Routen fuer Fake-Members + KI-Experten-Team.
 * Beide Panels leben bisher nur als globale window._loadX() Funktionen —
 * dieser Patch gibt ihnen echte Routen, damit Navigation funktioniert.
 */
(function(){
'use strict';
if (typeof Router === 'undefined' || !Router.add) return;

Router.add('/admin/fake-members', function PageAdminFakeMembers(_, el){
    Layout.setTitle('Fake-Members');
    el.innerHTML = '<div style="max-width:900px;margin:0 auto;padding:0 16px"><h1 class="page-title">👥 Fake-Members</h1><p class="text-muted">Virtuelle Mitglieder, die deine Community aktiv halten — mit eigener Persona, Schreibstil und Avatar.</p><div id="fm-host" style="margin-top:16px"></div></div>';
    var host = document.getElementById('fm-host');
    function tryLoad(tries){
        if (typeof window._loadFakeMembers === 'function') {
            window._loadFakeMembers(host);
        } else if (tries > 0) {
            setTimeout(function(){ tryLoad(tries-1); }, 200);
        } else {
            host.innerHTML = '<p style="color:#ef4444;padding:20px">Fake-Members-Modul konnte nicht geladen werden. Bitte Seite neu laden.</p>';
        }
    }
    tryLoad(10);
}, { auth: true, admin: true });

Router.add('/admin/expert-team', function PageAdminExpertTeam(_, el){
    Layout.setTitle('KI-Experten-Team');
    el.innerHTML = '<div style="max-width:900px;margin:0 auto;padding:0 16px"><h1 class="page-title">🎓 KI-Experten-Team</h1><p class="text-muted">Fachexperten (aus deinen Fake-Members promotet) antworten thematisch auf Member-Fragen via Trigger-Keywords.</p><div id="et-host" style="margin-top:16px"></div></div>';
    var host = document.getElementById('et-host');
    function tryLoad(tries){
        if (typeof window._loadExpertTeam === 'function') {
            window._loadExpertTeam(host);
        } else if (tries > 0) {
            setTimeout(function(){ tryLoad(tries-1); }, 200);
        } else {
            host.innerHTML = '<p style="color:#ef4444;padding:20px">Experten-Team-Modul konnte nicht geladen werden. Bitte Seite neu laden.</p>';
        }
    }
    tryLoad(10);
}, { auth: true, admin: true });
})();
