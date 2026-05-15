/**
 * glulando — Admin Home Communities List Reload Patch v1.0
 * v1.0 15.05.2026: Auf /admin/home gibt es ZWEI Community-Listen:
 *   1) #ask-com-list (Mitte, admin-home.js) - wurde bisher nur beim
 *      Mount der Seite geladen → neue Community nach Anlegen unsichtbar
 *      bis zum Seiten-Refresh.
 *   2) #ahc-list (rechtes Panel, admin-home-communities.js) - wurde
 *      bereits ueber window.__ahcReload aktualisiert.
 *
 *   Dieses Patch hookt sich in window.__ahcReload ein und rendert
 *   #ask-com-list nach jedem Reload sofort neu. Ergebnis: Neue
 *   Community erscheint instant in beiden Listen, ohne Page-Reload.
 */
(function(){
'use strict';

async function reloadAskComList(){
    var el = document.getElementById('ask-com-list');
    if (!el) return;
    try {
        var d = await API.get('/admin/communities');
        var coms = (d && d.communities) || [];
        if (!coms.length) {
            el.innerHTML = '<div style="text-align:center;padding:12px;opacity:.5;font-size:13px">Keine Communities</div>';
            return;
        }
        var activeId = (typeof State !== 'undefined' && State.webapp) ? State.webapp.id : null;
        if (typeof window.__ahcGetActive === 'function') {
            var a = window.__ahcGetActive();
            if (a && a.id) activeId = a.id;
        }
        el.innerHTML = coms.map(function(c){
            var on = c.id == activeId;
            var col = c.primary_color || '#6b7280';
            var ini = (c.name || '?').charAt(0).toUpperCase();
            var av = c.logo_url
                ? '<img src="' + H.esc(c.logo_url) + '" alt="" loading="lazy">'
                : ini;
            return '<div class="ask-com' + (on ? ' on' : '') + '" data-wid="' + c.id + '" '
                + 'style="' + (on ? 'border-left-color:' + col : '') + '">'
                + '<div class="ask-com-av" style="background:' + col + '18;color:' + col + '">' + av + '</div>'
                + '<div style="flex:1;min-width:0">'
                +   '<div style="font-weight:600;font-size:13px">' + H.esc(c.name) + '</div>'
                +   '<div style="font-size:11px;color:#94a3b8">' + (c.member_count || 0) + ' Members</div>'
                + '</div></div>';
        }).join('');
        el.querySelectorAll('.ask-com').forEach(function(item){
            item.addEventListener('click', function(){
                var com = coms.find(function(x){ return x.id == parseInt(item.dataset.wid); });
                if (!com) return;
                if (typeof window.__ahcSwitch === 'function') window.__ahcSwitch(com);
                window.dispatchEvent(new CustomEvent('community-switch', {
                    detail: { webapp_id: com.id, community: com }
                }));
            });
        });
    } catch(e) {
        /* silent — Liste bleibt im letzten Zustand */
    }
}

/* Hook in window.__ahcReload — kettet das Original */
function installHook(){
    var orig = window.__ahcReload;
    if (typeof orig !== 'function') return false;
    if (orig.__patched_coms_list_v1) return true;

    var wrapped = function(){
        var r = orig.apply(this, arguments);
        /* reloadAskComList nicht awaiten - lässt original Reload nicht blockieren */
        reloadAskComList();
        return r;
    };
    wrapped.__patched_coms_list_v1 = true;
    window.__ahcReload = wrapped;
    return true;
}

/* __ahcReload wird in admin-home-communities.js gesetzt - mehrere Retries */
var tries = 0;
var iv = setInterval(function(){
    if (installHook() || ++tries > 20) clearInterval(iv);
}, 250);

/* Route-Wechsel zu /admin/home: erneut versuchen falls Reload neu mounted */
var lastPath = location.pathname;
setInterval(function(){
    if (location.pathname === lastPath) return;
    lastPath = location.pathname;
    if (lastPath !== '/admin/home') return;
    var t = 0;
    var iv2 = setInterval(function(){
        if (installHook() || ++t > 12) clearInterval(iv2);
    }, 300);
}, 400);

console.log('[admin-home-coms-list-reload-patch v1.0] loaded');
})();
