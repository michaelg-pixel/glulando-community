/**
 * admin-home-chips-hide.js v1.4
 * v1.4: FIX — Mic-ID korrigiert: #ba-home-mic (nicht #ah-home-mic)
 * v1.3: Mic-Button ausgeblendet
 * v1.2: Klassen-Selektoren
 * v1.1: ba-quick-toggle + ba-quick-menu
 * v1.0: ah-chips
 */
(function(){
    var s = document.createElement('style');
    s.id = 'ah-chips-hide-css';
    s.textContent =
        '#ah-chips{display:none!important}' +
        '#ba-quick-toggle,.ba-quick-toggle{display:none!important}' +
        '#ba-quick-menu,.ba-quick-menu{display:none!important}' +
        '#ba-home-mic,#ah-home-mic,.ba-mic{display:none!important}';
    document.head.appendChild(s);
})();
