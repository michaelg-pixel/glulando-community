/**
 * glulando — Admin Home Community Delete v1.1
 * v1.1: Fix — patcht .ask-com in #ask-com-list (Desktop Sidebar)
 *       statt .ahc-item in #ah-community-panel (war falsch)
 *       + Mobile Bottom-Sheet (.ahcm-item)
 */
(function(){
'use strict';

/* ── Confirm-Dialog ── */
function confirmDelete(name, onConfirm) {
    if (document.getElementById('ahcd-confirm')) return;
    var isDark = document.body.classList.contains('dark');
    var bg  = isDark ? '#1e293b' : '#fff';
    var txt = isDark ? '#e2e8f0' : '#1e293b';
    var sub = isDark ? '#94a3b8' : '#64748b';
    var brd = isDark ? 'rgba(255,255,255,.1)' : '#e2e8f0';

    var ov = document.createElement('div');
    ov.id = 'ahcd-confirm';
    ov.style.cssText = 'position:fixed;inset:0;z-index:99999;background:rgba(0,0,0,.55);display:flex;align-items:center;justify-content:center;padding:16px';
    ov.innerHTML =
        '<div style="background:'+bg+';border-radius:16px;padding:24px;max-width:360px;width:100%;border:1px solid '+brd+';box-shadow:0 20px 60px rgba(0,0,0,.3)">' +
        '<div style="font-size:32px;text-align:center;margin-bottom:12px">\uD83D\uDDD1\uFE0F</div>' +
        '<div style="font-size:16px;font-weight:800;color:'+txt+';text-align:center;margin-bottom:8px">Community entfernen?</div>' +
        '<div style="font-size:13px;color:'+sub+';text-align:center;line-height:1.5;margin-bottom:20px">' +
        '<strong>' + H.esc(name) + '</strong> wird deaktiviert.<br>Inhalte bleiben erhalten.</div>' +
        '<div style="display:flex;gap:10px">' +
        '<button id="ahcd-cancel" style="flex:1;padding:10px;border-radius:10px;border:1px solid '+brd+';background:transparent;color:'+sub+';font-size:13px;font-weight:600;cursor:pointer">Abbrechen</button>' +
        '<button id="ahcd-ok" style="flex:1;padding:10px;border-radius:10px;border:none;background:#ef4444;color:#fff;font-size:13px;font-weight:600;cursor:pointer">Ja, entfernen</button>' +
        '</div></div>';
    document.body.appendChild(ov);
    document.getElementById('ahcd-cancel').addEventListener('click', function(){ ov.remove(); });
    ov.addEventListener('click', function(e){ if(e.target===ov) ov.remove(); });
    document.getElementById('ahcd-ok').addEventListener('click', function(){ ov.remove(); onConfirm(); });
}

/* ── API-Delete + Reload ── */
async function deleteCommunity(id, name) {
    try {
        await API.delete('/admin/communities/' + id);
        if (typeof Toast !== 'undefined') Toast.success('"' + name + '" entfernt.');
        /* Panel neu laden */
        if (typeof window.__ahcReload === 'function') window.__ahcReload();
        /* Sidebar neu rendern */
        await reloadSidebar();
    } catch(e) {
        if (typeof Toast !== 'undefined') Toast.error(e?.message || 'Fehler beim Entfernen');
    }
}

async function reloadSidebar() {
    var list = document.getElementById('ask-com-list');
    if (!list) return;
    try {
        var data = await API.get('/admin/communities');
        var coms = data?.communities || [];
        var activeId = data?.active_webapp_id;
        list.innerHTML = coms.map(function(c){
            var on = c.id == activeId, col = c.primary_color || '#6b7280';
            return '<div class="ask-com'+(on?' on':'')+'" data-wid="'+c.id+'" style="'+(on?'border-left-color:'+col:'')+'">'+
                '<div class="ask-com-av" style="background:'+col+'18;color:'+col+'">'+(c.name||'?')[0].toUpperCase()+'</div>'+
                '<div style="flex:1;min-width:0"><div style="font-weight:600;font-size:13px">'+H.esc(c.name)+'</div>'+
                '<div style="font-size:11px;color:#94a3b8">'+(c.member_count||0)+' Members</div></div></div>';
        }).join('');
        list.querySelectorAll('.ask-com').forEach(function(item){
            item.addEventListener('click', function(){
                var com = coms.find(function(x){return x.id==parseInt(item.dataset.wid);});
                if(com && typeof window.__ahcSwitch==='function') window.__ahcSwitch(com);
            });
        });
        /* Trash erneut patchen */
        patchSidebarItems();
    } catch(e){}
}

/* ── DESKTOP: Trash in #ask-com-list (.ask-com) ── */
function patchSidebarItems() {
    if (location.pathname !== '/admin/home') return;
    var list = document.getElementById('ask-com-list');
    if (!list) return;

    list.querySelectorAll('.ask-com').forEach(function(item) {
        if (item.querySelector('.ahcd-trash')) return;

        var id   = parseInt(item.dataset.wid);
        var name = item.querySelector('[style*="font-weight:600"]')?.textContent?.trim()
                || item.querySelector('div > div')?.textContent?.trim()
                || 'Community';

        /* Item relativ positionieren für absolute Trash-Btn */
        item.style.position = 'relative';

        var btn = document.createElement('button');
        btn.className = 'ahcd-trash';
        btn.title = 'Community entfernen';
        btn.innerHTML = '\uD83D\uDDD1\uFE0F';
        btn.style.cssText = [
            'position:absolute;top:50%;right:4px;transform:translateY(-50%)',
            'width:26px;height:26px;border-radius:7px;border:none',
            'font-size:13px;cursor:pointer',
            'display:flex;align-items:center;justify-content:center',
            'background:rgba(239,68,68,.12);color:#ef4444',
            'opacity:0;transition:opacity .15s',
            '-webkit-tap-highlight-color:transparent;flex-shrink:0'
        ].join(';');

        btn.addEventListener('click', function(e){
            e.stopPropagation();
            confirmDelete(name, function(){ deleteCommunity(id, name); });
        });

        item.appendChild(btn);

        item.addEventListener('mouseenter', function(){ btn.style.opacity='1'; });
        item.addEventListener('mouseleave', function(){ btn.style.opacity='0'; });
        /* Mobile: immer sichtbar */
        if (window.innerWidth <= 768) btn.style.opacity = '1';
    });
}

/* ── MOBILE: Trash in Bottom-Sheet (.ahcm-item) ── */
function patchMobileSheet() {
    var sheet = document.getElementById('ahcm-sheet');
    if (!sheet) return;
    sheet.querySelectorAll('.ahcm-item').forEach(function(item) {
        if (item.querySelector('.ahcdm-trash')) return;
        var id   = parseInt(item.dataset.id);
        var name = item.querySelector('.ahcm-name')?.textContent?.trim() || 'Community';

        var btn = document.createElement('button');
        btn.className = 'ahcdm-trash';
        btn.innerHTML = '\uD83D\uDDD1\uFE0F';
        btn.title = 'Entfernen';
        btn.style.cssText = 'width:34px;height:34px;border-radius:9px;border:none;background:rgba(239,68,68,.12);color:#ef4444;font-size:15px;cursor:pointer;flex-shrink:0;display:flex;align-items:center;justify-content:center;-webkit-tap-highlight-color:transparent';
        btn.addEventListener('click', function(e){
            e.stopPropagation();
            confirmDelete(name, function(){
                var ov = document.getElementById('ahcm-overlay');
                var sh = document.getElementById('ahcm-sheet');
                ov?.classList.remove('show'); sh?.classList.remove('show');
                setTimeout(function(){ ov?.remove(); sh?.remove(); }, 350);
                deleteCommunity(id, name);
            });
        });
        item.appendChild(btn);
    });
}

/* ── Watch ── */
new MutationObserver(function(){
    if (location.pathname === '/admin/home') {
        patchSidebarItems();
        patchMobileSheet();
    }
}).observe(document.body, {childList:true, subtree:true});

setInterval(function(){
    if (location.pathname === '/admin/home') patchSidebarItems();
}, 600);

})();
