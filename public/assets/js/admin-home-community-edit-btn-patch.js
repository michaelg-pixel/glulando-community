/**
 * glulando — Admin Home Community Edit-Button Patch v1.0
 * Macht den vorhandenen .ahc-edit-btn in der Community-Liste sichtbar + styled.
 * Navigiert per Klick auf /admin/branding (Community-Einstellungen).
 */
(function(){
'use strict';

var CSS = [
    '.ahc-item{position:relative}',
    '.ahc-edit-btn{',
    '  position:absolute;top:6px;right:6px;',
    '  width:26px;height:26px;border-radius:7px;',
    '  border:none;background:rgba(99,102,241,.12);',
    '  color:#6366f1;font-size:13px;cursor:pointer;',
    '  display:flex;align-items:center;justify-content:center;',
    '  opacity:0;transition:opacity .15s,background .15s;',
    '  -webkit-tap-highlight-color:transparent;z-index:2',
    '}',
    '.ahc-item:hover .ahc-edit-btn{opacity:1}',
    /* Mobile: immer sichtbar */
    '@media(max-width:768px){.ahc-edit-btn{opacity:1;background:rgba(99,102,241,.1)}}',
    '.ahc-edit-btn:hover{background:rgba(99,102,241,.25)}'
].join('\n');

var s = document.createElement('style');
s.id = 'ahc-edit-btn-css';
s.textContent = CSS;
document.head.appendChild(s);

/* Mobile Bottom-Sheet: Edit-Button pro ahcm-item */
function addEditToSheet(){
    var list = document.getElementById('ahcm-list');
    if (!list) return;
    list.querySelectorAll('.ahcm-item').forEach(function(item){
        if (item.querySelector('.ahcm-edit-btn')) return;
        var btn = document.createElement('button');
        btn.className = 'ahcm-edit-btn';
        btn.title = 'Bearbeiten';
        btn.innerHTML = '&#x270F;&#xFE0F;';
        btn.style.cssText = [
            'flex-shrink:0;width:30px;height:30px;border-radius:8px',
            'border:none;background:rgba(99,102,241,.12);color:#6366f1',
            'font-size:14px;cursor:pointer;display:flex',
            'align-items:center;justify-content:center',
            '-webkit-tap-highlight-color:transparent'
        ].join(';');
        btn.addEventListener('click', function(e){
            e.stopPropagation();
            var id = parseInt(item.dataset.id);
            /* Community wechseln falls nötig, dann zu Branding */
            if (id && typeof window.__ahcSwitch === 'function' && typeof window.__ahcGetActive === 'function') {
                var active = window.__ahcGetActive();
                var doNav = function(){ if(typeof Router !== 'undefined') Router.navigate('/admin/branding'); };
                if (!active || active.id !== id) {
                    /* Community aus Cache finden */
                    API.get('/admin/communities').then(function(data){
                        var c = (data.communities||[]).find(function(x){ return x.id === id; });
                        if (c) window.__ahcSwitch(c).then ? window.__ahcSwitch(c).then(doNav) : (window.__ahcSwitch(c), setTimeout(doNav, 300));
                        else doNav();
                    }).catch(doNav);
                } else { doNav(); }
            } else {
                if(typeof Router !== 'undefined') Router.navigate('/admin/branding');
            }
            /* Sheet schließen */
            document.getElementById('ahcm-overlay')?.classList.remove('show');
            document.getElementById('ahcm-sheet')?.classList.remove('show');
            setTimeout(function(){
                document.getElementById('ahcm-overlay')?.remove();
                document.getElementById('ahcm-sheet')?.remove();
            }, 350);
        });
        item.appendChild(btn);
    });
}

/* Beobachten: wenn Sheet geöffnet wird, Edit-Btns einfügen */
new MutationObserver(function(){
    if (document.getElementById('ahcm-list')) addEditToSheet();
}).observe(document.body, {childList:true, subtree:false});

})();
