/**
 * glulando — Toast Fix Patch v1.1
 * Problem: Nach SPA-Navigation ist Toast.container ein verwaistes DOM-Element
 * oder kein DOM-Node (z.B. nach media.js Upload-Toast waehrend Navigation).
 * container.appendChild is not a function → container ist kein Element.
 * Fix v1.1: Typ-Pruefung + immer frisch initialisieren + window.safeToast Helper
 */
(function(){
    if(!window.Toast) return;

    function ensureContainer(){
        var ok = Toast.container
            && typeof Toast.container.appendChild === 'function'
            && document.body
            && document.body.contains(Toast.container);
        if(!ok){
            Toast.container = null;
            if(document.body){
                Toast.init();
            }
        }
    }

    var origShow = Toast.show;
    Toast.show = function(msg, type){
        try {
            ensureContainer();
            origShow.call(Toast, msg, type);
        } catch(e) {
            console.warn('[toast-fix] rebuild:', e.message);
            Toast.container = null;
            try { ensureContainer(); origShow.call(Toast, msg, type); } catch(e2){}
        }
    };

    // Globaler Helper: sicher Toast anzeigen ohne Crash-Risiko
    window.safeToast = {
        info:    function(m){ try { Toast.info(m);    } catch(e){} },
        success: function(m){ try { Toast.success(m); } catch(e){} },
        error:   function(m){ try { Toast.error(m);   } catch(e){} }
    };
})();
