/**
 * admin-community-calendar-mobile-patch.js v4.1
 * Mobile UX fuer /admin/community-calendar
 * v4.1 (2026-06-13): KI-Antworten-Button (#cal-ai-settings) auf Mobil sichtbar
 *       lassen. Vorher blendete die Regel .cal-header-btns{display:none} die
 *       GESAMTE Button-Leiste aus -> der KI-Button verschwand (FAB ersetzt nur
 *       "Post planen", nicht den KI-Button). Jetzt: Leiste bleibt, nur
 *       #cal-new-post + #cal-best-time werden ausgeblendet (Post planen liegt
 *       im FAB, Beste Zeit ist Nice-to-have). #cal-ai-settings bleibt als
 *       einziger, voll sichtbarer Button -> Zugang zu /admin/community-ai.
 *       CSS-Style-ID gebumpt (v40 -> v41) erzwingt Neuaufbau.
 * v4.0: + FAB (Floating Action Button) statt Header-Btn
 *       + Swipe-Gesten links/rechts -> Monat wechseln
 *       + Sticky Monats-Navigation (Prev/Title/Next)
 *       + Tap-Feedback auf cal-day & cal-post
 *       + "+N mehr"-Indikator statt abgeschnittener Posts (>2 pro Tag)
 * v3.0: Timezone-Fix (Server UTC <-> Browser lokal)
 */
(function(){
'use strict';

if (document.getElementById('cal-mobile-patch-css-v41')) return;

var CSS = `
@media(max-width:768px){
 html body .cal-header-bar h1{display:none!important}
 html body .cal-header-bar{margin-bottom:8px!important}
 html body .cal-header-btns{display:flex!important;justify-content:flex-end!important;width:100%!important}
 html body .cal-header-btns #cal-new-post,
 html body .cal-header-btns #cal-best-time{display:none!important}
 html body .cal-header-btns #cal-ai-settings{display:inline-flex!important;font-size:13px!important;padding:8px 14px!important;min-height:40px!important}
 html body .cal-header-bar + .card > .card-body{padding:8px 10px!important}
 html body .cal-header-bar + .card > .card-body > .flex.justify-between{
  position:sticky!important;top:0!important;z-index:10!important;
  background:var(--bg-card,#fff)!important;
  margin:-8px -10px 8px!important;padding:10px!important;
  border-bottom:1px solid var(--border)!important
 }
 html body .cal-grid-wrap{gap:2px!important;font-size:12px!important}
 html body .cal-grid-wrap > div:nth-child(-n+7){font-size:11px!important;padding:4px 0!important;letter-spacing:.5px;font-weight:600}
 html body .cal-day{
  min-height:64px!important;max-height:110px!important;padding:4px!important;
  overflow:hidden!important;position:relative!important;border-radius:8px!important;
  transition:background .15s,transform .1s!important;
  -webkit-tap-highlight-color:transparent!important
 }
 html body .cal-day:active{background:rgba(59,130,246,.18)!important;transform:scale(0.97)!important}
 html body .cal-day > div:first-child{font-size:12px!important;font-weight:600!important;margin-bottom:3px!important;padding-left:1px!important}
 html body .cal-post{
  font-size:10.5px!important;padding:2px 4px!important;margin-top:2px!important;
  border-left-width:3px!important;border-radius:3px!important;line-height:1.25!important;
  font-weight:500!important;letter-spacing:-.1px;
  -webkit-tap-highlight-color:transparent!important;transition:opacity .15s!important
 }
 html body .cal-post:active{opacity:.55!important}
 html body .cal-more-indicator{
  font-size:10px!important;font-weight:600!important;color:var(--primary,#3b82f6)!important;
  line-height:1.2!important;padding:1px 2px 0!important;margin-top:1px!important;
  text-align:left!important;letter-spacing:-.2px
 }
 html body .cal-legend{gap:10px!important;font-size:11.5px!important;margin-top:10px!important;flex-wrap:wrap!important;justify-content:flex-start!important}
 html body .cal-legend > span{display:inline-flex!important;align-items:center!important;white-space:nowrap!important}
 html body #cal-prev,html body #cal-next{min-width:40px!important;min-height:40px!important;font-size:20px!important}
 html body #cal-title{font-size:16px!important;font-weight:700!important}
 html body #cal-grid{touch-action:pan-y!important}
 html body #cal-fab{
  position:fixed!important;right:16px!important;
  bottom:calc(72px + env(safe-area-inset-bottom,0))!important;
  width:56px!important;height:56px!important;border-radius:50%!important;
  background:var(--primary,#3b82f6)!important;color:#fff!important;border:none!important;
  box-shadow:0 4px 16px rgba(59,130,246,.45)!important;
  font-size:30px!important;font-weight:300!important;line-height:1!important;
  z-index:998!important;cursor:pointer!important;
  display:flex!important;align-items:center!important;justify-content:center!important;
  transition:transform .15s,box-shadow .15s!important;
  -webkit-tap-highlight-color:transparent!important
 }
 html body #cal-fab:active{transform:scale(0.92)!important;box-shadow:0 2px 8px rgba(59,130,246,.55)!important}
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
 html body .cal-day{min-height:58px!important;max-height:100px!important;padding:3px!important}
 html body .cal-day > div:first-child{font-size:11px!important}
 html body .cal-post{font-size:10px!important;padding:1px 3px!important}
 html body .cal-modal-footer-right .btn{font-size:12px!important;padding:8px 4px!important}
}
@media(min-width:769px){
 #cal-fab{display:none!important}
}`;

var s = document.createElement('style');
s.id = 'cal-mobile-patch-css-v41';
s.textContent = CSS;
document.head.appendChild(s);

/* === v3.0 Timezone helpers (unveraendert) === */
var pad2 = function(n){ return String(n).padStart(2,'0'); };

function localStrToUtcStr(s){
    if (!s || typeof s !== 'string') return s;
    var d = new Date(s.replace(' ', 'T'));
    if (isNaN(d.getTime())) return s;
    return d.getUTCFullYear()+'-'+pad2(d.getUTCMonth()+1)+'-'+pad2(d.getUTCDate())+' '+
           pad2(d.getUTCHours())+':'+pad2(d.getUTCMinutes())+':'+pad2(d.getUTCSeconds());
}
function utcStrToLocalStr(s){
    if (!s || typeof s !== 'string') return s;
    var d = new Date(s.replace(' ', 'T') + 'Z');
    if (isNaN(d.getTime())) return s;
    return d.getFullYear()+'-'+pad2(d.getMonth()+1)+'-'+pad2(d.getDate())+' '+
           pad2(d.getHours())+':'+pad2(d.getMinutes())+':'+pad2(d.getSeconds());
}

if (!window.__calTzPatchApplied) {
    window.__calTzPatchApplied = true;
    var origFetch = window.fetch;
    window.fetch = async function(input, init){
        var url = typeof input === 'string' ? input : (input && input.url) || '';
        var method = (init && init.method || 'GET').toUpperCase();
        var isSchedPostBase = /\/admin\/scheduled-posts(\/\d+)?(\?|$)/.test(url);

        if (isSchedPostBase && (method === 'POST' || method === 'PATCH')
            && init && init.body && typeof init.body === 'string') {
            try {
                var data = JSON.parse(init.body);
                if (data && typeof data === 'object') {
                    if (data.scheduled_at) data.scheduled_at = localStrToUtcStr(data.scheduled_at);
                    if (method === 'PATCH' && ('content' in data) && ('scheduled_at' in data) && !('linked_type' in data)) {
                        data.linked_type = null;
                        data.linked_id = null;
                    }
                    init = Object.assign({}, init, { body: JSON.stringify(data) });
                }
            } catch(_) {}
        }

        var res = await origFetch.call(this, input, init);

        if (/\/admin\/scheduled-posts\?month=/.test(url) && method === 'GET' && res && res.ok) {
            try {
                var clone = res.clone();
                var json = await clone.json();
                if (json && json.data && json.data.calendar) {
                    var newCal = {};
                    Object.keys(json.data.calendar).forEach(function(oldDay){
                        (json.data.calendar[oldDay]||[]).forEach(function(p){
                            if (p.scheduled_at) {
                                p.scheduled_at = utcStrToLocalStr(p.scheduled_at);
                                var localDay = p.scheduled_at.substring(0, 10);
                                if (!newCal[localDay]) newCal[localDay] = [];
                                newCal[localDay].push(p);
                            } else {
                                if (!newCal[oldDay]) newCal[oldDay] = [];
                                newCal[oldDay].push(p);
                            }
                        });
                    });
                    Object.keys(newCal).forEach(function(d){
                        newCal[d].sort(function(a,b){ return (a.scheduled_at||'').localeCompare(b.scheduled_at||''); });
                    });
                    json.data.calendar = newCal;
                    return new Response(JSON.stringify(json), {
                        status: res.status, statusText: res.statusText,
                        headers: { 'Content-Type': 'application/json' }
                    });
                }
            } catch(_) {}
        }
        return res;
    };
}

/* === v4.0: FAB, Swipe, Compact, Tap-Feedback === */

function ensureFab(){
    var srcBtn = document.getElementById('cal-new-post');
    var fab = document.getElementById('cal-fab');
    if (srcBtn && !fab) {
        fab = document.createElement('button');
        fab.id = 'cal-fab';
        fab.type = 'button';
        fab.setAttribute('aria-label', 'Post planen');
        fab.textContent = '+';
        fab.addEventListener('click', function(e){
            e.preventDefault();
            var btn = document.getElementById('cal-new-post');
            if (btn) btn.click();
        });
        document.body.appendChild(fab);
    } else if (!srcBtn && fab) {
        fab.remove();
    }
}

function attachSwipe(){
    var grid = document.getElementById('cal-grid');
    if (!grid || grid.dataset.swipeBound === '1') return;
    grid.dataset.swipeBound = '1';
    var startX = 0, startY = 0, startT = 0, ignore = false;
    grid.addEventListener('touchstart', function(e){
        // Auf cal-post NICHT swipen (sonst Drag&Drop-Konflikt)
        if (e.target.closest('.cal-post')) { ignore = true; return; }
        ignore = false;
        var t = e.touches[0];
        startX = t.clientX; startY = t.clientY; startT = Date.now();
    }, { passive: true });
    grid.addEventListener('touchend', function(e){
        if (ignore) return;
        var t = e.changedTouches[0];
        var dx = t.clientX - startX, dy = t.clientY - startY;
        // Mindestens 60px horizontal, max 50px vertikal, max 600ms
        if (Math.abs(dx) < 60 || Math.abs(dy) > 50) return;
        if (Date.now() - startT > 600) return;
        var btnId = dx < 0 ? 'cal-next' : 'cal-prev';
        var btn = document.getElementById(btnId);
        if (btn) btn.click();
    }, { passive: true });
}

function compactDays(){
    if (window.innerWidth > 768) return;
    var days = document.querySelectorAll('.cal-day');
    days.forEach(function(day){
        // Reset
        day.querySelectorAll('.cal-post').forEach(function(p){ p.style.display = ''; });
        var oldInd = day.querySelector('.cal-more-indicator');
        if (oldInd) oldInd.remove();

        var posts = day.querySelectorAll('.cal-post');
        if (posts.length <= 2) return;

        for (var i = 2; i < posts.length; i++) posts[i].style.display = 'none';
        var more = document.createElement('div');
        more.className = 'cal-more-indicator';
        more.textContent = '+' + (posts.length - 2) + ' mehr';
        day.appendChild(more);
    });
}

function applyAll(){
    ensureFab();
    if (document.getElementById('cal-grid')) {
        attachSwipe();
        compactDays();
    }
}

// Debounced MutationObserver auf body (cal-grid wird beim Monatswechsel neu gerendert)
var debTimer = null;
var obs = new MutationObserver(function(){
    clearTimeout(debTimer);
    debTimer = setTimeout(applyAll, 60);
});
obs.observe(document.body, { childList: true, subtree: true });

// Initial nach DOM-Ready / Page-Switch
setTimeout(applyAll, 250);
window.addEventListener('resize', function(){
    var fab = document.getElementById('cal-fab');
    if (window.innerWidth > 768) {
        // Reset Compact wenn Desktop
        document.querySelectorAll('.cal-day .cal-post').forEach(function(p){ p.style.display = ''; });
        document.querySelectorAll('.cal-more-indicator').forEach(function(i){ i.remove(); });
    } else {
        compactDays();
    }
    ensureFab();
});

console.log('[CalMobile] v4.1 geladen (KI-Antworten-Btn sichtbar + FAB + Swipe + Sticky + Compact)');

})();
