/**
 * glulando — Admin Home Communities Plus Button v2 (Quota-gated)
 * v2: Quota-Check vor Modal-Open. Wenn Slots verfuegbar -> Addon-Modal.
 *     Wenn keine Slots -> Upsell-Hinweis-Modal.
 *     Nutzt window.glAddonBanner-Bridge (admin-home-addon-banner.js v2).
 *
 * v1: Injizierte den vollen 3-Step-Wizard ohne Quota-Check (umging Upsell).
 */
(function(){
'use strict';

function injectPlusBtn(){
    if(location.pathname !== '/admin/home') return;
    var header = document.querySelector('#ask-coms .ask-bh');
    if(!header || header.querySelector('.ahc-desk-add')) return;

    var btn = document.createElement('button');
    btn.className = 'ahc-desk-add';
    btn.title = 'Neue Community erstellen';
    btn.innerHTML = '+';
    btn.style.cssText = [
        'width:26px;height:26px;border-radius:50%;border:none',
        'background:#6366f1;color:#fff;font-size:16px;font-weight:700',
        'cursor:pointer;display:flex;align-items:center;justify-content:center',
        'transition:transform .15s,opacity .15s;line-height:1;flex-shrink:0',
        '-webkit-tap-highlight-color:transparent'
    ].join(';');

    btn.addEventListener('mouseenter', function(){ btn.style.transform='scale(1.12)'; });
    btn.addEventListener('mouseleave', function(){ btn.style.transform='scale(1)'; });
    btn.addEventListener('mousedown', function(){ btn.style.opacity='.8'; });
    btn.addEventListener('mouseup', function(){ btn.style.opacity='1'; });

    btn.addEventListener('click', async function(e){
        e.stopPropagation();

        var bridge = window.glAddonBanner;
        if (!bridge || typeof bridge.openCreate !== 'function') {
            if(typeof Toast !== 'undefined') Toast.error('Community-Erstellung nicht verf\u00fcgbar');
            return;
        }

        /* Quota holen (cached oder frisch) */
        var quota = bridge.getQuota && bridge.getQuota();
        if (!quota) {
            try { quota = await bridge.fetchQuota(); } catch(_){}
        }

        var available = parseInt(quota && quota.available || 0);

        if (available > 0) {
            bridge.openCreate();
        } else {
            showUpsellHint(quota);
        }
    });

    header.appendChild(btn);
}

function showUpsellHint(quota){
    if (document.getElementById('gl-upsell-hint-modal')) return;

    var purchased = parseInt(quota && quota.purchased || 0);
    var used = parseInt(quota && quota.used || 0);

    var modal = document.createElement('div');
    modal.id = 'gl-upsell-hint-modal';
    modal.className = 'modal-overlay';
    modal.innerHTML = ''
        + '<div class="modal" style="max-width:440px;">'
        +   '<div class="modal-header">'
        +     '<h3>\u{1F512} Keine freien Slots</h3>'
        +     '<button class="btn btn-ghost btn-sm" id="glu-close">\u2715</button>'
        +   '</div>'
        +   '<div class="modal-body">'
        +     '<div style="text-align:center;padding:8px 0 16px">'
        +       '<div style="font-size:48px;margin-bottom:12px">\u{1F381}</div>'
        +       '<div style="font-size:16px;font-weight:700;margin-bottom:6px;color:var(--text,#1e293b)">Erweitere deinen Account</div>'
        +       '<div style="font-size:13px;color:var(--text-muted);line-height:1.6">Du nutzt aktuell <strong>' + used + '</strong> von <strong>' + purchased + '</strong> Community-Slots.<br>F\u00fcr weitere Communities kannst du \u00fcber Digistore24 zus\u00e4tzliche Slots erwerben.</div>'
        +     '</div>'
        +     '<div style="background:#fef3c7;color:#92400e;padding:12px 14px;border-radius:10px;font-size:13px;line-height:1.6">'
        +       '<div style="font-weight:700;margin-bottom:6px">\u{1F4E6} Verf\u00fcgbare Pakete</div>'
        +       '<div>\u2022 +3 Communities</div>'
        +       '<div>\u2022 +5 Communities</div>'
        +       '<div>\u2022 +10 Communities</div>'
        +       '<div style="margin-top:6px;font-size:12px;opacity:.8">Unbegrenzt? Schreib uns gern an.</div>'
        +     '</div>'
        +   '</div>'
        +   '<div class="modal-footer">'
        +     '<button class="btn btn-secondary" id="glu-cancel">Schlie\u00dfen</button>'
        +     '<a href="https://glulando.de/upsell" target="_blank" rel="noopener" class="btn btn-primary" style="text-decoration:none">Slots kaufen \u2192</a>'
        +   '</div>'
        + '</div>';
    document.body.appendChild(modal);

    var close = function(){ try { document.body.removeChild(modal); } catch(_){} };
    document.getElementById('glu-close').addEventListener('click', close);
    document.getElementById('glu-cancel').addEventListener('click', close);
    modal.addEventListener('click', function(e){ if(e.target===modal) close(); });
}

async function reloadSidebarList(el){
    try {
        var data = await API.get('/admin/communities');
        var coms = data && data.communities || [];
        var activeId = data && data.active_webapp_id || (typeof State!=='undefined' ? State.webapp && State.webapp.id : null);
        el.innerHTML = coms.map(function(c){
            var on = c.id == activeId, col = c.primary_color || '#6b7280';
            var ini = (c.name||'?')[0].toUpperCase();
            return '<div class="ask-com'+(on?' on':'')+'" data-wid="'+c.id+'" style="'+(on?'border-left-color:'+col:'')+'">'+
                '<div class="ask-com-av" style="background:'+col+'18;color:'+col+'">'+ini+'</div>'+
                '<div style="flex:1;min-width:0">'+
                '<div style="font-weight:600;font-size:13px">'+H.esc(c.name)+'</div>'+
                '<div style="font-size:11px;color:#94a3b8">'+(c.member_count||0)+' Members</div>'+
                '</div></div>';
        }).join('');
        el.querySelectorAll('.ask-com').forEach(function(item){
            item.addEventListener('click', function(){
                var com = coms.find(function(x){return x.id==parseInt(item.dataset.wid);});
                if(com && typeof window.__ahcSwitch === 'function') window.__ahcSwitch(com);
            });
        });
    } catch(e){}
}

/* Watch — inject whenever #ask-coms erscheint */
new MutationObserver(function(){
    if(location.pathname === '/admin/home') injectPlusBtn();
}).observe(document.body, {childList:true, subtree:true});

var _lp = '';
setInterval(function(){
    if(location.pathname !== _lp){
        _lp = location.pathname;
        if(_lp === '/admin/home') setTimeout(injectPlusBtn, 400);
    }
}, 300);

setTimeout(injectPlusBtn, 700);

})();
