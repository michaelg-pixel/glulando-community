/**
 * glulando — Launch Menu Patch v1.1
 * v1.1: Don't disconnect observer — rail gets re-created on route changes
 * Adds "Launch" + "Push" entries to admin sidebar rail
 * 20260412-v002
 */
(function(){
'use strict';

var rocketSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 00-2.91-.09z"/><path d="M12 15l-3-3a22 22 0 012-3.95A12.88 12.88 0 0122 2c0 2.72-.78 7.5-6 11.5A22.18 22.18 0 0112 15z"/><path d="M9 12H4s.55-3.03 2-4c1.62-1.08 4 0 4 0"/><path d="M12 15v5s3.03-.55 4-2c1.08-1.62 0-4 0-4"/></svg>';
var pushSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 01-3.46 0"/></svg>';

function addLaunchNav() {
    var rail = document.getElementById('admin-rail');
    if (!rail || rail.dataset.launchAdded) return;

    var top = rail.querySelector('.ar-top');
    if (!top) return;

    rail.dataset.launchAdded = '1';

    // Find Credits button to insert after
    var insertAfter = null;
    top.querySelectorAll('.ar-btn[data-path]').forEach(function(b) {
        if (b.dataset.path === '/admin/credits') insertAfter = b;
    });

    // Push button
    var pushBtn = document.createElement('button');
    pushBtn.className = 'ar-btn';
    pushBtn.dataset.path = '/admin/push';
    pushBtn.title = 'Push';
    pushBtn.innerHTML = '<span class="icon">' + pushSvg + '</span>';
    pushBtn.addEventListener('click', function() { Router.navigate('/admin/push'); });

    // Launch button
    var launchBtn = document.createElement('button');
    launchBtn.className = 'ar-btn';
    launchBtn.dataset.path = '/admin/launch-content';
    launchBtn.title = 'Launch';
    launchBtn.innerHTML = '<span class="icon">' + rocketSvg + '</span>';
    launchBtn.addEventListener('click', function() { Router.navigate('/admin/launch-content'); });

    if (insertAfter && insertAfter.nextSibling) {
        top.insertBefore(pushBtn, insertAfter.nextSibling);
        top.insertBefore(launchBtn, pushBtn.nextSibling);
    } else {
        top.appendChild(pushBtn);
        top.appendChild(launchBtn);
    }

    updateActive();
}

function updateActive() {
    var p = location.pathname;
    var btns = document.querySelectorAll('#admin-rail .ar-btn[data-path="/admin/launch-content"], #admin-rail .ar-btn[data-path="/admin/push"]');
    btns.forEach(function(b) {
        b.classList.toggle('on', p.startsWith(b.dataset.path));
    });
}

// Keep observer running — rail gets removed+recreated on route changes
var obs = new MutationObserver(function() {
    var rail = document.getElementById('admin-rail');
    if (rail && !rail.dataset.launchAdded) {
        addLaunchNav();
    }
});
obs.observe(document.body, { childList: true, subtree: true });

// Update active state on route changes
var _hookAttempts = 0;
var _hookPoll = setInterval(function() {
    _hookAttempts++;
    if (_hookAttempts > 60) { clearInterval(_hookPoll); return; }
    if (typeof Router === 'undefined' || !Router.resolve) return;
    if (Router._launchNavHooked) { clearInterval(_hookPoll); return; }
    Router._launchNavHooked = true;
    clearInterval(_hookPoll);
    var origResolve = Router.resolve.bind(Router);
    Router.resolve = async function() {
        await origResolve();
        setTimeout(updateActive, 50);
    };
}, 200);

})();
