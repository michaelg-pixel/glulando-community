/**
 * admin-home-chips-hide.js v1.0
 * Blendet die Quick-Action-Chips (#ah-chips) in der Chat-Eingabeleiste
 * auf Desktop und Mobil vollständig aus.
 */
(function(){
    var s = document.createElement('style');
    s.id = 'ah-chips-hide-css';
    s.textContent = '#ah-chips{display:none!important}';
    document.head.appendChild(s);
})();
