/**
 * community-wa-open-post-from-url.js v1.0
 *
 * Liest ?openPost=NN aus der URL und oeffnet den Post-Detail (inkl. Kommentare
 * + Antwort-Feld) in der WhatsApp-Shell auf /dashboard.
 *
 * Nutzung: Push-Notifications (CommentNotificationService / CommunityPushService)
 *          linken auf /dashboard?openPost={id} statt frueher /dashboard#post-{id}
 *          (Hash hatte keinen Handler -> Post oeffnete nie, alte Shell erschien).
 *
 * Spiegelt das bewaehrte Muster aus community-wa-open-space-from-url.js:
 *   1) Warten bis WaDash + WaContent bereit (inkl. feed-detail-Patch)
 *   2) Warten bis autoOpenCommunity fertig (.wa-show-ct) ODER 2s Timeout
 *   3) Post via API laden -> WaContent.open({type:'feed', raw:post})
 */
(function(){
'use strict';

function getParam(){
    try{
        var p = new URLSearchParams(location.search);
        var v = p.get('openPost');
        return v && /^\d+$/.test(v) ? parseInt(v, 10) : null;
    } catch(e){ return null; }
}

function clearParam(){
    try{
        var u = new URL(location.href);
        u.searchParams.delete('openPost');
        history.replaceState({}, '', u.pathname + (u.search || '') + (u.hash || ''));
    } catch(e){}
}

function waitForReady(cb){
    var tries = 0;
    var iv = setInterval(function(){
        if (typeof WaDash !== 'undefined' && WaDash.switchSection &&
            typeof WaContent !== 'undefined' && WaContent.open &&
            WaContent._feedDetailPatched) {
            clearInterval(iv);
            cb();
            return;
        }
        if (++tries > 60) { clearInterval(iv); clearParam(); } // ~12s
    }, 200);
}

function waitForInitialOpen(cb){
    // autoOpenCommunity setzt .wa-show-ct. Falls keine Community auto-oeffnet
    // (Edge-Case: keine Mitgliedschaft), nach 2s trotzdem weiter.
    var tries = 0;
    var iv = setInterval(function(){
        var shell = document.getElementById('wa-shell');
        if (shell && shell.classList.contains('wa-show-ct')) {
            clearInterval(iv);
            cb();
            return;
        }
        if (++tries > 10) { clearInterval(iv); cb(); } // ~2s Timeout
    }, 200);
}

async function openPost(pid){
    try{
        var r = await API.get('/posts/' + pid);
        var post = r && r.post ? r.post : null;
        if (!post) { clearParam(); return; }
        var name = (post.author && post.author.name) ? post.author.name : 'Beitrag';
        WaContent.open({ type: 'feed', name: name, raw: post });
    } catch(e){}
    clearParam();
}

function run(pid){
    waitForReady(function(){
        waitForInitialOpen(function(){
            setTimeout(function(){ openPost(pid); }, 250);
        });
    });
}

function init(){
    if (location.pathname !== '/dashboard') return;
    var pid = getParam();
    if (!pid) return;

    if (document.readyState === 'complete') {
        run(pid);
    } else {
        window.addEventListener('load', function(){ run(pid); });
    }
}

init();
})();
