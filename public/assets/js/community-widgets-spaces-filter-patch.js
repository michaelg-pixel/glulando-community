/**
 * community-widgets-spaces-filter-patch.js v1.1
 * v1.1: Filter erweitert um alle externen Affiliate-Widgets (bestsellers,
 *       deal_of_the_day, recommendation_carousel). Interne Widgets wie
 *       paid_spaces_cta und trending_posts bleiben in Spaces sichtbar.
 * v1.0: Erste Version - blendet 'recommendation' in Spaces aus.
 */
(function(){
'use strict';

// In Spaces NICHT sichtbar - alles was externe Affiliate-Provisionen pusht
var HIDE_IN_SPACES = [
    'recommendation',
    'bestsellers',
    'deal_of_the_day',
    'recommendation_carousel'
];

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

var attempts = 0;
var iv = setInterval(function(){
    attempts++;
    if(hookApi() || attempts > 40) clearInterval(iv);
}, 150);
})();
