/**
 * community-widgets-spaces-filter-patch.js v1.0
 * Blendet bestimmte Widget-Typen auf /spaces/* Routen aus.
 * Affiliate-Empfehlungen ("recommendation") gehören nur in den Haupt-Feed
 * und auf das Dashboard, nicht in die Spaces.
 *
 * Mechanismus: Wir wrappen API.get auf /community/widgets - nur wenn der
 * aktuelle Pfad ein Space ist, filtern wir den Response.
 */
(function(){
'use strict';

// Welche Widget-Typen sollen in Spaces NICHT erscheinen
var HIDE_IN_SPACES = ['recommendation'];

function isSpaceRoute(){
    var p = location.pathname || '';
    return p.indexOf('/spaces/') === 0;
}

function applyFilter(payload){
    if(!payload) return payload;
    if(payload.widgets && Array.isArray(payload.widgets)){
        payload.widgets = payload.widgets.filter(function(w){
            return HIDE_IN_SPACES.indexOf(w.type || w.widget_type) < 0;
        });
    }
    if(payload.data && payload.data.widgets && Array.isArray(payload.data.widgets)){
        payload.data.widgets = payload.data.widgets.filter(function(w){
            return HIDE_IN_SPACES.indexOf(w.type || w.widget_type) < 0;
        });
    }
    return payload;
}

function isWidgetEndpoint(url){
    if(!url) return false;
    // /community/widgets oder /community/widgets?webapp_id=X
    // NICHT /community/widgets/catalog (das soll im Admin verfügbar bleiben)
    if(url.indexOf('/community/widgets/catalog') >= 0) return false;
    return /\/community\/widgets(\?|$)/.test(url);
}

function hookApi(){
    if(typeof API === 'undefined' || !API.get) return false;
    if(API.__spacesWidgetFilterHooked) return true;
    var originalGet = API.get.bind(API);
    API.get = function(url){
        var args = Array.prototype.slice.call(arguments);
        var p = originalGet.apply(null, args);
        if(!isSpaceRoute() || !isWidgetEndpoint(url)) return p;
        return Promise.resolve(p).then(applyFilter);
    };
    API.__spacesWidgetFilterHooked = true;
    return true;
}

// API kann verzögert geladen werden -> mehrfach versuchen
var attempts = 0;
var iv = setInterval(function(){
    attempts++;
    if(hookApi() || attempts > 40) clearInterval(iv);
}, 150);
})();
