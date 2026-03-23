/**
 * glulando — Admin Home Welcome Skeleton v1.0
 * Ersetzt die statische Willkommensnachricht sofort durch Skeleton-Loading.
 * Verhindert den Flash der alten Nachricht bevor greeting-patch greift.
 */
(function(){
var _done = false;
var _obs = new MutationObserver(function(muts){
    if(_done || location.pathname !== '/admin/home') return;
    for(var i=0;i<muts.length;i++){
        for(var j=0;j<muts[i].addedNodes.length;j++){
            var n = muts[i].addedNodes[j];
            if(!n || n.nodeType !== 1) continue;
            var wrap = (n.id === 'ah-wrap') ? n : (n.querySelector ? n.querySelector('#ah-wrap') : null);
            if(!wrap) continue;
            _done = true;
            var firstBub = wrap.querySelector('.ah-msg-ai:first-child .ah-bub');
            if(firstBub && !firstBub.querySelector('.ah-skel')){
                firstBub.innerHTML =
                    '<span class="ah-skel ah-skel-l"></span>' +
                    '<span class="ah-skel ah-skel-m"></span>' +
                    '<span class="ah-skel ah-skel-s"></span>';
            }
            return;
        }
    }
});
_obs.observe(document.body, {childList:true, subtree:true});

/* Route-Reset bei Navigation */
var _lp = '';
setInterval(function(){
    var p = location.pathname;
    if(p !== _lp){ _lp = p; if(p === '/admin/home') _done = false; }
}, 300);
})();
