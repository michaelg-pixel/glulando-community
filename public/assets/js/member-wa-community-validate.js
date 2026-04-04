/**
 * member-wa-community-validate.js v1.0
 * Validates gl_last_community after communities load.
 * Fixes "Aktuelles" and "Kanaele" showing empty when
 * localStorage references a deleted webapp.
 */
(function(){
'use strict';
if(typeof WaDash==='undefined') return;

var _origSwitch = WaDash.switchSection;

WaDash.switchSection = function(s, isInit){
    _origSwitch.call(WaDash, s, isInit);

    /* Nach Community-Load: gl_last_community validieren */
    if(s === 'community'){
        setTimeout(function(){
            try {
                var joined = window.ITEMS?.joined || [];
                if(!joined.length) return;
                var stored = localStorage.getItem('gl_last_community');
                if(!stored) {
                    /* Noch nie gesetzt — auf erste Community setzen */
                    localStorage.setItem('gl_last_community', '' + joined[0].webapp_id);
                    return;
                }
                var found = joined.some(function(c){ return '' + c.webapp_id === stored; });
                if(!found){
                    localStorage.setItem('gl_last_community', '' + joined[0].webapp_id);
                }
            } catch(e){}
        }, 400);
    }
};
})();
