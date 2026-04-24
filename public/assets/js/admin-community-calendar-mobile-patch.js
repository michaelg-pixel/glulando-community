/**
 * admin-community-calendar-mobile-patch.js v2.2
 * Mobile UX fuer /admin/community-calendar
 * v2.2: Hoehere CSS-Spezifitaet (html body ...) statt MutationObserver,
 *       damit wir sicher gegen Core-CSS gewinnen — unabhaengig von Reihenfolge.
 *       + Debug-Log
 */
(function(){
'use strict';

if (document.getElementById('cal-mobile-patch-css-v22')) return;

/* Praefix "html body" erhoeht Spezifitaet (0,0,2,2 statt 0,0,1,1).
   Damit gewinnt unser CSS gegen das Core-CSS bei gleicher !important-Gewichtung. */
var CSS = `
@media(max-width:768px){
 html body .cal-header-bar h1{display:none!important}
 html body .cal-header-bar{margin-bottom:10px!important}
 html body .cal-header-btns{width:100%!important;gap:6px!important}
 html body #cal-new-post{min-height:44px!important;font-size:15px!important;font-weight:600!important;flex:1;border-radius:12px!important}

 html body .cal-header-bar + .card > .card-body{padding:10px!important}
 html body .cal-grid-wrap{gap:2px!important;font-size:12px!important}
 html body .cal-grid-wrap > div:nth-child(-n+7){font-size:11px!important;padding:4px 0!important;letter-spacing:.5px;font-weight:600}
 html body .cal-day{min-height:64px!important;max-height:100px!important;padding:4px!important;overflow:hidden!important;position:relative!important;border-radius:8px!important}
 html body .cal-day > div:first-child{font-size:12px!important;font-weight:600!important;margin-bottom:3px!important;padding-left:1px!important}
 html body .cal-post{font-size:10.5px!important;padding:2px 4px!important;margin-top:2px!important;border-left-width:3px!important;border-radius:3px!important;line-height:1.25!important;font-weight:500!important;letter-spacing:-.1px}
 html body .cal-legend{gap:10px!important;font-size:11.5px!important;margin-top:10px!important;flex-wrap:wrap!important;justify-content:flex-start!important}
 html body .cal-legend > span{display:inline-flex!important;align-items:center!important;white-space:nowrap!important}
 html body #cal-prev,html body #cal-next{min-width:40px!important;min-height:40px!important;font-size:20px!important}
 html body #cal-title{font-size:16px!important;font-weight:700!important}

 html body #cal-modal-overlay{padding:0!important;align-items:flex-end!important}
 html body .cal-modal-inner{border-radius:16px 16px 0 0!important;max-height:92dvh!important;padding-bottom:env(safe-area-inset-bottom,0)!important}
 html body #modal-title{font-size:17px!important;font-weight:700!important}
 html body #modal-content{min-height:80px!important;font-size:14px!important}

 html body .cal-modal-inner .flex.gap-2.mt-3.flex-wrap{display:grid!important;grid-template-columns:repeat(2,1fr)!important;gap:8px!important}
 html body .cal-modal-inner .flex.gap-2.mt-3.flex-wrap > *{justify-content:center!important;padding:10px!important;font-size:13px!important;border-radius:10px!important;min-height:44px!important;margin:0!important}

 html body #content-picker{padding:14px!important;border-radius:14px!important;margin-top:12px!important}
 html body #content-picker-list{max-height:40vh!important}
 html body #content-picker-list > div{padding:12px 10px!important;border-radius:10px!important;min-height:56px!important}
 html body .content-pick-item > div > div:first-child{font-size:13.5px!important;line-height:1.3!important;white-space:normal!important}

 html body #linked-badge{padding:12px 14px!important;font-size:14px!important;border-radius:12px!important}

 html body #modal-date,html body #modal-time,html body #modal-status,html body #modal-recurrence,html body #modal-recurrence-end{min-height:44px!important;font-size:14px!important;border-radius:10px!important}

 html body .cal-modal-footer{flex-direction:column!important;gap:10px!important;padding-top:14px!important}
 html body .cal-modal-footer > div:first-child{width:100%!important;display:flex!important}
 html body .cal-modal-footer-right{width:100%!important;flex-wrap:wrap!important;gap:6px!important}
 html body .cal-modal-footer-right .btn{flex:1!important;min-width:0!important;min-height:44px!important;font-size:13px!important;padding:8px 6px!important;justify-content:center!important}
 html body #modal-save{min-width:100px!important;font-weight:600!important}
}

@media(max-width:480px){
 html body .cal-day{min-height:58px!important;max-height:90px!important;padding:3px!important}
 html body .cal-day > div:first-child{font-size:11px!important}
 html body .cal-post{font-size:10px!important;padding:1px 3px!important}
 html body .cal-modal-footer-right .btn{font-size:12px!important;padding:8px 4px!important}
}
`;

var s = document.createElement('style');
s.id = 'cal-mobile-patch-css-v22';
s.textContent = CSS;
document.head.appendChild(s);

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

console.log('[CalMobile] v2.2 geladen');

})();
