/**
 * glulando — System Protection v1.0
 *
 * Verbirgt Loesch-/Sperr-Buttons fuer System-geschuetzte Communities/Tenants
 * (webapps.is_system_protected = 1). Backend-Schutz greift unabhaengig (403),
 * dieser Patch verhindert das Klicken in der UI.
 *
 * Pages:
 *  - /admin/home              → .ask-com / .ahcm-item (data-wid / data-id)
 *  - /superadmin/tenants      → .satc-del / .satc-tog (data-id = tenant_id)
 */
(function(){
'use strict';

var PROTECTED_WIDS    = new Set();   // webapp IDs (admin)
var PROTECTED_TENANTS = new Set();   // tenant IDs (superadmin)
var loaded = { admin: false, sa: false };

function safeAPI() {
    return (typeof window.API !== 'undefined' && API.get) ? API : null;
}

/* ── Datenquellen laden (lazy, je nach Page) ── */
async function loadAdminProtected() {
    if (loaded.admin) return;
    var api = safeAPI(); if (!api) return;
    try {
        var data = await api.get('/admin/communities');
        (data?.communities || []).forEach(function(c){
            if (parseInt(c.is_system_protected) === 1) PROTECTED_WIDS.add(parseInt(c.id));
        });
        loaded.admin = true;
        window.__protectedWebappIds = Array.from(PROTECTED_WIDS);
    } catch(e){}
}

async function loadSAProtected() {
    if (loaded.sa) return;
    var api = safeAPI(); if (!api) return;
    try {
        var data = await api.get('/superadmin/tenants');
        (data?.tenants || []).forEach(function(t){
            if (parseInt(t.is_system_protected) === 1) PROTECTED_TENANTS.add(parseInt(t.id));
        });
        loaded.sa = true;
        window.__protectedTenantIds = Array.from(PROTECTED_TENANTS);
    } catch(e){}
}

/* ── DOM-Patch: Buttons entfernen + Lock-Icon ── */
function patchAdminHome() {
    if (PROTECTED_WIDS.size === 0) return;

    // Desktop sidebar
    document.querySelectorAll('.ask-com').forEach(function(item){
        var wid = parseInt(item.dataset.wid);
        if (!PROTECTED_WIDS.has(wid)) return;
        var trash = item.querySelector('.ahcd-trash');
        if (trash) trash.remove();
        if (!item.querySelector('.sysp-lock')) {
            item.style.position = 'relative';
            var lock = document.createElement('span');
            lock.className = 'sysp-lock';
            lock.textContent = '\uD83D\uDD12';
            lock.title = 'System-gesch\u00fctzt';
            lock.style.cssText = 'position:absolute;top:50%;right:6px;transform:translateY(-50%);font-size:11px;opacity:.5;pointer-events:none;';
            item.appendChild(lock);
        }
    });

    // Mobile bottom-sheet
    document.querySelectorAll('.ahcm-item').forEach(function(item){
        var wid = parseInt(item.dataset.id);
        if (!PROTECTED_WIDS.has(wid)) return;
        var trash = item.querySelector('.ahcdm-trash');
        if (trash) trash.remove();
    });
}

function patchSuperAdminTenants() {
    if (PROTECTED_TENANTS.size === 0) return;

    document.querySelectorAll('.satc-del, .satc-tog').forEach(function(btn){
        var id = parseInt(btn.dataset.id);
        if (!PROTECTED_TENANTS.has(id)) return;
        if (btn.dataset.sysp === '1') return;
        btn.dataset.sysp = '1';
        btn.disabled = true;
        btn.style.opacity = '0.35';
        btn.style.cursor = 'not-allowed';
        btn.title = 'System-gesch\u00fctzt \u2014 Aktion nicht erlaubt';
        // Click-Guard (defense in depth)
        btn.addEventListener('click', function(e){
            e.preventDefault(); e.stopImmediatePropagation();
            if (typeof Toast !== 'undefined' && Toast.warning) {
                Toast.warning('System-gesch\u00fctzt: Diese Aktion ist nicht erlaubt.');
            }
        }, true);
    });
}

/* ── Click-Guard fuer Trash-Buttons (admin home) ── */
document.addEventListener('click', function(e){
    var trash = e.target.closest('.ahcd-trash, .ahcdm-trash');
    if (!trash) return;
    var item = trash.closest('.ask-com, .ahcm-item');
    if (!item) return;
    var wid = parseInt(item.dataset.wid || item.dataset.id);
    if (PROTECTED_WIDS.has(wid)) {
        e.preventDefault(); e.stopImmediatePropagation();
        if (typeof Toast !== 'undefined' && Toast.warning) {
            Toast.warning('System-gesch\u00fctzt: Diese Community kann nicht entfernt werden.');
        }
    }
}, true);

/* ── Page-Detection + Polling ── */
function tick() {
    var path = location.pathname || '';
    if (path.indexOf('/admin/home') === 0) {
        if (!loaded.admin) loadAdminProtected().then(patchAdminHome);
        else patchAdminHome();
    } else if (path.indexOf('/superadmin/tenants') === 0) {
        if (!loaded.sa) loadSAProtected().then(patchSuperAdminTenants);
        else patchSuperAdminTenants();
    }
}

setInterval(tick, 700);
new MutationObserver(tick).observe(document.body, {childList:true, subtree:true});
setTimeout(tick, 800); // initial nudge nach App-Boot
})();
