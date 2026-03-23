/**
 * admin-home-chips-hide.js v1.1
 * v1.1: + #ba-quick-toggle + #ba-quick-menu ausgeblendet (redundant zum Sidebar-Menü)
 * v1.0: #ah-chips ausgeblendet
 */
(function(){
    var s = document.createElement('style');
    s.id = 'ah-chips-hide-css';
    s.textContent =
        '#ah-chips{display:none!important}' +
        '#ba-quick-toggle{display:none!important}' +
        '#ba-quick-menu{display:none!important}';
    document.head.appendChild(s);
})();
