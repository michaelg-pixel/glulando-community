/**
 * admin-home-chips-hide.js v1.2
 * v1.2: + Klassen-Selektoren als Fallback, bump erzwingt CF-Cache-Busting
 * v1.1: #ba-quick-toggle + #ba-quick-menu ausgeblendet
 * v1.0: #ah-chips ausgeblendet
 */
(function(){
    var s = document.createElement('style');
    s.id = 'ah-chips-hide-css';
    s.textContent =
        '#ah-chips{display:none!important}' +
        '#ba-quick-toggle,.ba-quick-toggle{display:none!important}' +
        '#ba-quick-menu,.ba-quick-menu{display:none!important}';
    document.head.appendChild(s);
})();
