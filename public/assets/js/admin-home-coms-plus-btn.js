/**
 * glulando — Admin Home Communities Desktop Plus Button v1.0
 * Injiziert "+" Button in den #ask-coms Header (Desktop Sidebar)
 * Analog zum mobilen Bottom-Sheet Button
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

    btn.addEventListener('click', function(e){
        e.stopPropagation();
        if(typeof window.__ahcOpenCreate === 'function'){
            window.__ahcOpenCreate(function(){
                if(typeof window.__ahcReload === 'function') window.__ahcReload();
                /* Sidebar-Liste neu laden */
                var list = document.getElementById('ask-com-list');
                if(list && typeof window.__ahcReloadSidebar === 'function'){
                    window.__ahcReloadSidebar(list);
                } else if(list) {
                    reloadSidebarList(list);
                }
            });
        } else if(typeof Toast !== 'undefined'){
            Toast.error('Community-Erstellung nicht verf\u00fcgbar');
        }
    });

    header.appendChild(btn);
}

async function reloadSidebarList(el){
    try {
        var data = await API.get('/admin/communities');
        var coms = data?.communities || [];
        var activeId = data?.active_webapp_id || (typeof State!=='undefined' ? State.webapp?.id : null);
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
