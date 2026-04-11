/**
 * glulando — Launch Menu Patch v1.0
 * Adds "Launch" + "Push" entries to admin sidebar rail
 * 20260412-v001
 */
(function(){
'use strict';

function addLaunchNav() {
    const rail = document.getElementById('admin-rail');
    if (!rail || rail.dataset.launchAdded) return;
    rail.dataset.launchAdded = '1';

    const top = rail.querySelector('.ar-top');
    if (!top) return;

    // Find "Credits" button to insert after it
    const btns = top.querySelectorAll('.ar-btn[data-path]');
    let insertAfter = null;
    btns.forEach(b => {
        if (b.dataset.path === '/admin/credits') insertAfter = b;
    });

    const rocketSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 00-2.91-.09z"/><path d="M12 15l-3-3a22 22 0 012-3.95A12.88 12.88 0 0122 2c0 2.72-.78 7.5-6 11.5A22.18 22.18 0 0112 15z"/><path d="M9 12H4s.55-3.03 2-4c1.62-1.08 4 0 4 0"/><path d="M12 15v5s3.03-.55 4-2c1.08-1.62 0-4 0-4"/></svg>';
    const pushSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 01-3.46 0"/></svg>';

    // Create Launch button
    const launchBtn = document.createElement('button');
    launchBtn.className = 'ar-btn';
    launchBtn.dataset.path = '/admin/launch-content';
    launchBtn.title = 'Launch';
    launchBtn.innerHTML = '<span class="icon">' + rocketSvg + '</span>';
    launchBtn.addEventListener('click', () => Router.navigate('/admin/launch-content'));

    // Create Push button
    const pushBtn = document.createElement('button');
    pushBtn.className = 'ar-btn';
    pushBtn.dataset.path = '/admin/push';
    pushBtn.title = 'Push';
    pushBtn.innerHTML = '<span class="icon">' + pushSvg + '</span>';
    pushBtn.addEventListener('click', () => Router.navigate('/admin/push'));

    if (insertAfter) {
        insertAfter.after(pushBtn);
        pushBtn.after(launchBtn);
    } else {
        top.appendChild(pushBtn);
        top.appendChild(launchBtn);
    }

    // Update active state
    updateLaunchActive();
}

function updateLaunchActive() {
    const p = location.pathname;
    document.querySelectorAll('#admin-rail .ar-btn[data-path="/admin/launch-content"], #admin-rail .ar-btn[data-path="/admin/push"]').forEach(b => {
        b.classList.toggle('on', p.startsWith(b.dataset.path));
    });
}

// Watch for rail injection
const obs = new MutationObserver(() => {
    if (document.getElementById('admin-rail') && !document.getElementById('admin-rail').dataset.launchAdded) {
        addLaunchNav();
        obs.disconnect();
    }
});
obs.observe(document.body, { childList: true, subtree: true });

// Also hook into Router for active state
if (typeof Router !== 'undefined' && Router.resolve) {
    const origResolve = Router.resolve.bind(Router);
    Router.resolve = async function() {
        await origResolve();
        setTimeout(updateLaunchActive, 50);
    };
}
})();
