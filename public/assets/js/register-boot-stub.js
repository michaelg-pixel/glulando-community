/**
 * glulando — Register Boot Stub v1.0
 *
 * Muss DIREKT NACH app.js laden (Position 3 in scripts.json)!
 *
 * Problem: app.js definiert eine blaue Default-PageRegister und registriert
 * /register sofort. Bei nicht-eingeloggten Usern returnt Auth.init() SOFORT
 * (kein Token -> kein API-Call), daher laeuft Router.resolve() fast synchron
 * mit der blauen PageRegister BEVOR member-register-consent.js geladen ist.
 *
 * Fix: Wir registrieren /register HIER (direkt nach app.js) mit einem neutralen
 * Loading-Skeleton. Das verhindert den blauen Flash. Spaeter ueberschreibt
 * member-register-consent.js die Route mit dem echten Consent-Screen, und
 * member-register-consent-resolve-patch.js triggert das finale Re-Render.
 *
 * 20260421-v001
 */
(function() {
    'use strict';
    if (typeof Router === 'undefined' || !Router.add) return;

    // Nur auf Community/Tenant-Subdomains relevant (glulando.de selbst hat Coming-Soon)
    var host = location.hostname;
    var isTenant = host.includes('.glulando.de') && !['www','app','bridge'].includes(host.split('.')[0]);
    if (!isTenant && host !== 'glulando.de') return;

    // Neutraler Loading-Skeleton — kein blaues Default-Design!
    Router.add('/register', async function(_, el) {
        el.innerHTML = ''
            + '<div style="position:fixed;inset:0;display:flex;align-items:center;justify-content:center;'
            +   'background:#F9FAFB;flex-direction:column;gap:16px;">'
            +   '<div style="width:40px;height:40px;border:3px solid #DBEAFE;border-top-color:#1E40AF;'
            +     'border-radius:50%;animation:rbs-spin 0.8s linear infinite;"></div>'
            +   '<div style="color:#6B7280;font-size:14px;font-family:Inter,sans-serif;">'
            +     'Registrierung wird geladen...</div>'
            + '</div>'
            + '<style>@keyframes rbs-spin{to{transform:rotate(360deg)}}'
            + 'body.dark #app>div{background:#0F172A!important}'
            + 'body.dark #app>div>div:last-child{color:#94A3B8!important}</style>';
    }, { auth: false });
})();
