/**
 * admin-home-chips-hide.js v1.3
 * v1.3: + #ah-home-mic ausgeblendet (Mic in Input-Leiste, Wave-Kreis übernimmt das)
 * v1.2: + Klassen-Selektoren als Fallback
 * v1.1: #ba-quick-toggle + #ba-quick-menu ausgeblendet
 * v1.0: #ah-chips ausgeblendet
 */
(function(){
    var s = document.createElement('style');
    s.id = 'ah-chips-hide-css';
    s.textContent =
        '#ah-chips{display:none!important}' +
        '#ba-quick-toggle,.ba-quick-toggle{display:none!important}' +
        '#ba-quick-menu,.ba-quick-menu{display:none!important}' +
        '#ah-home-mic,.ba-mic{display:none!important}';
    document.head.appendChild(s);
})();
