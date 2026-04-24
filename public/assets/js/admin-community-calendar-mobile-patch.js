/**
 * admin-community-calendar-mobile-patch.js v2.1
 * Mobile UX fuer /admin/community-calendar
 * - Kalender-Grid kompakt und lesbar
 * - Modal: Action-Buttons als Grid, groessere Touch-Targets
 * - Content-Picker (Videokurse) lesbar auf Mobile
 * - FIX: linked_type/linked_id werden auch mit null gesendet
 * - v2.1: Style wird IMMER nach dem Core-CSS eingefuegt (Spezifitaet)
 */
(function(){
'use strict';

var CSS = `
@media(max-width:768px){
 .cal-header-bar h1{display:none!important}
 .cal-header-bar{margin-bottom:10px!important}
 .cal-header-btns{width:100%!important;gap:6px!important}
 #cal-new-post{min-height:44px!important;font-size:15px!important;font-weight:600!important;flex:1;border-radius:12px!important}

 .cal-header-bar + .card > .card-body{padding:10px!important}
 .cal-grid-wrap > div:nth-child(-n+7){font-size:11px!important;padding:4px 0!important;letter-spacing:.5px;font-weight:600}
 .cal-day{min-height:64px!important;max-height:100px!important;padding:4px!important;overflow:hidden!important;position:relative!important;border-radius:8px!important}
 .cal-day > div:first-child{font-size:12px!important;font-weight:600!important;margin-bottom:3px!important;padding-left:1px}
 .cal-post{font-size:10.5px!important;padding:2px 4px!important;margin-top:2px!important;border-left-width:3px!important;border-radius:3px!important;line-height:1.25!important;font-weight:500;letter-spacing:-.1px}
 .cal-day::after{content:"";position:absolute;bottom:0;left:0;right:0;height:14px;background:linear-gradient(to bottom,transparent,var(--bg-card,#fff) 85%);pointer-events:none;border-radius:0 0 8px 8px}
 .cal-legend{gap:10px!important;font-size:11.5px!important;margin-top:10px!important;flex-wrap:wrap!important;justify-content:flex-start!important}
 .cal-legend > span{display:inline-flex;align-items:center;white-space:nowrap}
 #cal-prev,#cal-next{min-width:40px;min-height:40px;font-size:20px!important}
 #cal-title{font-size:16px!important;font-weight:700}

 #cal-modal-overlay{padding:0!important;align-items:flex-end!important}
 .cal-modal-inner{border-radius:16px 16px 0 0!important;max-height:92dvh!important;padding-bottom:env(safe-area-inset-bottom,0)!important}
 #modal-title{font-size:17px!important;font-weight:700!important}
 #modal-content{min-height:80px!important;font-size:14px!important}

 .cal-modal-inner .flex.gap-2.mt-3.flex-wrap{display:grid!important;grid-template-columns:repeat(2,1fr)!important;gap:8px!important}
 .cal-modal-inner .flex.gap-2.mt-3.flex-wrap > *{justify-content:center!important;padding:10px!important;font-size:13px!important;border-radius:10px!important;min-height:44px!important;margin:0!important}

 #content-picker{padding:14px!important;border-radius:14px!important;margin-top:12px!important}
 #content-picker-list{max-height:40vh!important}
 #content-picker-list > div{padding:12px 10px!important;border-radius:10px!important;min-height:56px!important}
 .content-pick-item > div > div:first-child{font-size:13.5px!important;line-height:1.3;white-space:normal!important}

 #linked-badge{padding:12px 14px!important;font-size:14px!important;border-radius:12px!important}
 #linked-badge strong{display:inline-block;margin:1px 0}

 #modal-date,#modal-time,#modal-status,#modal-recurrence,#modal-recurrence-end{min-height:44px!important;font-size:14px!important;border-radius:10px!important}

 .cal-modal-footer{flex-direction:column!important;gap:10px!important;padding-top:14px!important}
 .cal-modal-footer > div:first-child{width:100%!important;display:flex!important}
 .cal-modal-footer-right{width:100%!important;flex-wrap:wrap!important;gap:6px!important}
 .cal-modal-footer-right .btn{flex:1!important;min-width:0!important;min-height:44px!important;font-size:13px!important;padding:8px 6px!important;justify-content:center!important}
 #modal-save{min-width:100px!important;font-weight:600!important}
}

@media(max-width:480px){
 .cal-day{min-height:58px!important;max-height:90px!important;padding:3px!important}
 .cal-day > div:first-child{font-size:11px!important}
 .cal-post{font-size:10px!important;padding:1px 3px!important}
 .cal-grid-wrap{gap:2px!important}
 .cal-modal-footer-right .btn{font-size:12px!important;padding:8px 4px!important}
}
`;

/* Stellt sicher, dass unser Style IMMER als letztes im <head> steht (nach Core-CSS). */
function injectLast(){
    var old = document.getElementById('cal-mobile-patch-css');
    if (old) old.remove();
    var s = document.createElement('style');
    s.id = 'cal-mobile-patch-css';
    s.textContent = CSS;
    document.head.appendChild(s);
}

/* Initial injizieren */
injectLast();

/* Beobachten: Sobald das Core-CSS (#cal-dnd-style) im DOM erscheint,
   entferne unser Style und haenge ihn DANACH wieder an. */
if (!window.__calMobilePatchObserver) {
    window.__calMobilePatchObserver = true;
    var obs = new MutationObserver(function(mutations){
        for (var i=0;i<mutations.length;i++){
            var added = mutations[i].addedNodes;
            for (var j=0;j<added.length;j++){
                var n = added[j];
                if (n.id === 'cal-dnd-style' || (n.tagName === 'STYLE' && n.textContent && n.textContent.indexOf('cal-grid-wrap') !== -1)) {
                    setTimeout(injectLast, 0);
                    return;
                }
            }
        }
    });
    obs.observe(document.head, {childList:true});
    obs.observe(document.documentElement, {childList:true, subtree:false});
}

/* === FIX: linked_type/linked_id auch bei null senden === */
if (!window.__calLinkedPatchApplied) {
    window.__calLinkedPatchApplied = true;
    var origFetch = window.fetch;
    window.fetch = function(input, init){
        try {
            var url = typeof input === 'string' ? input : (input && input.url) || '';
            var isPatch = init && (init.method||'').toUpperCase() === 'PATCH';
            var isSchedPost = /\/admin\/scheduled-posts\/\d+(?:\?|$)/.test(url);
            if (isPatch && isSchedPost && init.body && typeof init.body === 'string') {
                var data;
                try { data = JSON.parse(init.body); } catch(_) { data = null; }
                if (data && typeof data === 'object'
                    && ('content' in data) && ('scheduled_at' in data)
                    && !('linked_type' in data)) {
                    data.linked_type = null;
                    data.linked_id = null;
                    init = Object.assign({}, init, { body: JSON.stringify(data) });
                }
            }
        } catch(_) {}
        return origFetch.call(this, input, init);
    };
}

})();
