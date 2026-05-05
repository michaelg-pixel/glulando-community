/**
 * glulando — Admin Home Share-Link Banner v1.0
 *
 * Prominenter Banner ganz oben auf /admin/home mit dem Member-Register-Link
 * der AKTUELLEN Community (basierend auf location.hostname). Loest das
 * Problem, dass Kaeufer auf "meinecommunity.glulando.de/admin/home" einen
 * statischen Link sehen statt ihren eigenen Community-Link.
 *
 * UX: WhatsApp + Mail + Copy-Buttons. Mobile-optimiert. Eine Reihe.
 */
(function(){
'use strict';

if (location.pathname !== '/admin/home' && !location.pathname.startsWith('/admin/home')) {
    // wir warten auf Navigation per Polling unten
}

var BASE = '.glulando.de';
var REG_PATH = '/register';

function currentSub(){
    var h = location.hostname.toLowerCase();
    if (!h.endsWith(BASE)) return null;
    var parts = h.split('.');
    if (parts.length < 3) return null;
    var sub = parts[0];
    var reserved = ['www','app','api','community','bridge','platform'];
    if (reserved.indexOf(sub) >= 0) return null;
    return sub;
}

function communityName(){
    try {
        if (typeof State !== 'undefined' && State.webapp && State.webapp.name) return State.webapp.name;
    } catch(e){}
    var sub = currentSub();
    return sub ? (sub.charAt(0).toUpperCase() + sub.slice(1)) : 'Community';
}

function copyText(text){
    if (navigator.clipboard && navigator.clipboard.writeText) {
        return navigator.clipboard.writeText(text);
    }
    return new Promise(function(resolve, reject){
        try {
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.style.cssText = 'position:fixed;top:-9999px;opacity:0';
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            document.body.removeChild(ta);
            resolve();
        } catch(e){ reject(e); }
    });
}

function inject(){
    if (location.pathname !== '/admin/home') return;
    if (document.getElementById('ahsl-banner')) return;
    var feed = document.querySelector('#ah-wrap .ask-feed');
    if (!feed) return;
    var sub = currentSub();
    if (!sub) return; // nicht auf einer Tenant-Subdomain

    var url = 'https://' + sub + BASE + REG_PATH;
    var name = communityName();
    var shareText = encodeURIComponent('Tritt meiner Community "' + name + '" bei: ' + url);
    var waUrl = 'https://wa.me/?text=' + shareText;
    var mailUrl = 'mailto:?subject=' + encodeURIComponent('Community-Einladung: ' + name) + '&body=' + shareText;

    var box = document.createElement('div');
    box.id = 'ahsl-banner';
    box.className = 'ask-box';
    box.style.cssText = 'border:1px solid rgba(99,102,241,.25);background:linear-gradient(135deg,rgba(99,102,241,.06),rgba(139,92,246,.04));order:-1;';

    box.innerHTML =
        '<div style="padding:14px 16px">' +
            '<div style="display:flex;align-items:center;gap:8px;margin-bottom:8px">' +
                '<span style="font-size:18px">\uD83D\uDD17</span>' +
                '<div style="flex:1;min-width:0">' +
                    '<div style="font-weight:700;font-size:13px;color:#1e293b">Dein Community-Link</div>' +
                    '<div style="font-size:11px;color:#64748b">Teile diesen Link mit deinen Mitgliedern zum Registrieren</div>' +
                '</div>' +
            '</div>' +
            '<div style="display:flex;align-items:center;gap:6px;padding:8px 10px;border-radius:8px;background:#fff;border:1px solid #e2e8f0;margin-bottom:8px">' +
                '<span class="ahsl-url" style="flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-family:ui-monospace,SFMono-Regular,monospace;font-size:12px;color:#6366f1;font-weight:600">' + sub + BASE + REG_PATH + '</span>' +
            '</div>' +
            '<div class="ahsl-btns" style="display:flex;gap:6px;flex-wrap:wrap">' +
                '<button type="button" class="ahsl-copy" style="flex:1;min-width:110px;padding:9px 12px;border-radius:8px;border:none;background:#6366f1;color:#fff;font-size:13px;font-weight:600;cursor:pointer">\uD83D\uDCCB Kopieren</button>' +
                '<a href="' + waUrl + '" target="_blank" rel="noopener" style="flex:1;min-width:110px;padding:9px 12px;border-radius:8px;background:#25d366;color:#fff;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none;text-align:center">\uD83D\uDCAC WhatsApp</a>' +
                '<a href="' + mailUrl + '" style="flex:1;min-width:110px;padding:9px 12px;border-radius:8px;background:#0ea5e9;color:#fff;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none;text-align:center">\u2709\uFE0F E-Mail</a>' +
            '</div>' +
        '</div>';

    feed.insertBefore(box, feed.firstChild);

    var copyBtn = box.querySelector('.ahsl-copy');
    copyBtn.addEventListener('click', function(){
        copyText(url).then(function(){
            if (typeof Toast !== 'undefined') Toast.success('Link kopiert!');
            var orig = copyBtn.innerHTML;
            copyBtn.innerHTML = '\u2713 Kopiert';
            copyBtn.style.background = '#22c55e';
            setTimeout(function(){
                copyBtn.innerHTML = orig;
                copyBtn.style.background = '#6366f1';
            }, 1400);
        }).catch(function(){
            if (typeof Toast !== 'undefined') Toast.error('Kopieren fehlgeschlagen');
        });
    });
}

function tick(){
    if (location.pathname === '/admin/home') inject();
}

new MutationObserver(function(){
    if (location.pathname === '/admin/home') tick();
}).observe(document.body, {childList:true, subtree:true});

setInterval(tick, 800);
window.addEventListener('community-switch', function(){
    var b = document.getElementById('ahsl-banner');
    if (b) b.remove();
    setTimeout(tick, 300);
});

setTimeout(tick, 500);

})();
