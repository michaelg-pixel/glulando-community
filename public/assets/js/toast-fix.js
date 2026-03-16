/**
 * glulando — Toast Fix Patch v1.0
 * Problem: Nach SPA-Navigation ist Toast.container ein verwaistes DOM-Element
 * (nicht mehr im document.body), aber !== null.
 * Toast.show() prueft nur if(!this.container) und crasht mit appendChild.
 * Fix: Container immer validieren.
 */
(function(){
    if(!window.Toast) return;
    var origShow = Toast.show.bind(Toast);
    Toast.show = function(msg, type){
        // Container validieren: existiert er noch im DOM?
        if(!this.container || !document.body.contains(this.container)){
            this.container = null;
            this.init();
        }
        try {
            origShow(msg, type);
        } catch(e) {
            // Fallback: Neu initialisieren und nochmal
            console.warn('Toast rebuild nach Fehler:', e);
            this.container = null;
            this.init();
            origShow(msg, type);
        }
    };
})();
