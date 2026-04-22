/**
 * glulando — Post-Kalender Sidebar-Button v1.0
 * Fuegt "Kalender"-Icon zur Admin-Sidebar-Rail hinzu (nach Launch-Button)
 * Route: /admin/community-calendar
 * 20260422-v001
 */
(function(){
'use strict';

var calendarSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>';

function addCalendarNav() {
    var rail = document.getElementById('admin-rail');
    if (!rail || rail.dataset.calendarAdded) return;

    var top = rail.querySelector('.ar-top');
    if (!top) return;

    rail.dataset.calendarAdded = '1';

    // Nach Launch-Button einsortieren, sonst nach Credits, sonst am Ende
    var insertAfter = null;
    top.querySelectorAll('.ar-btn[data-path]').forEach(function(b) {
        if (b.dataset.path === '/admin/launch-content') insertAfter = b;
    });
    if (!insertAfter) {
        top.querySelectorAll('.ar-btn[data-path]').forEach(function(b) {
            if (b.dataset.path === '/admin/credits') insertAfter = b;
        });
    }

    var calBtn = document.createElement('button');
    calBtn.className = 'ar-btn';
    calBtn.dataset.path = '/admin/community-calendar';
    calBtn.title = 'Post-Kalender';
    calBtn.innerHTML = '<span class="icon">' + calendarSvg + '</span>';
    calBtn.addEventListener('click', function() { Router.navigate('/admin/community-calendar'); });

    if (insertAfter && insertAfter.nextSibling) {
        top.insertBefore(calBtn, insertAfter.nextSibling);
    } else {
        top.appendChild(calBtn);
    }

    updateActive();
}

function updateActive() {
    var p = location.pathname;
    var btn = document.querySelector('#admin-rail .ar-btn[data-path="/admin/community-calendar"]');
    if (btn) btn.classList.toggle('on', p.startsWith('/admin/community-calendar'));
}

// Rail wird bei Route-Wechseln neu gebaut — Observer laufen lassen
var obs = new MutationObserver(function() {
    var rail = document.getElementById('admin-rail');
    if (rail && !rail.dataset.calendarAdded) {
        addCalendarNav();
    }
});
obs.observe(document.body, { childList: true, subtree: true });

// Active-State bei Navigation updaten
var _hookAttempts = 0;
var _hookPoll = setInterval(function() {
    _hookAttempts++;
    if (_hookAttempts > 60) { clearInterval(_hookPoll); return; }
    if (typeof Router === 'undefined' || !Router.resolve) return;
    if (Router._calendarNavHooked) { clearInterval(_hookPoll); return; }
    Router._calendarNavHooked = true;
    clearInterval(_hookPoll);
    var origResolve = Router.resolve.bind(Router);
    Router.resolve = async function() {
        await origResolve();
        setTimeout(updateActive, 50);
    };
}, 200);

})();
