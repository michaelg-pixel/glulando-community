/**
 * glulando — Admin Home Community Edit-Button (Card-List) v1.0
 *
 * Fügt in der /admin/home Card-Liste (#ask-com-list .ask-com) einen
 * Edit-Button (✏️) oben rechts ein. Klick → switcht Community falls
 * nötig + navigiert zu /admin/branding (Logo, Farben, Name bearbeiten).
 *
 * Targets: #ask-com-list .ask-com   (NICHT das Desktop-Panel #ahc-list,
 *          dort existiert der Edit-Btn bereits in admin-home-communities.js)
 */
(function(){
'use strict';

var CSS = [
    '#ask-com-list .ask-com{position:relative}',
    '.ahce-card-btn{',
    '  position:absolute;top:6px;right:6px;',
    '  width:26px;height:26px;border-radius:7px;',
    '  border:none;background:rgba(99,102,241,.12);',
    '  color:#6366f1;font-size:13px;cursor:pointer;',
    '  display:flex;align-items:center;justify-content:center;',
    '  opacity:0;transition:opacity .15s,background .15s,transform .12s;',
    '  -webkit-tap-highlight-color:transparent;z-index:3;line-height:1',
    '}',
    '#ask-com-list .ask-com:hover .ahce-card-btn{opacity:1}',
    '.ahce-card-btn:hover{background:rgba(99,102,241,.25)}',
    '.ahce-card-btn:active{transform:scale(.92)}',
    /* Mobile: immer sichtbar (kein hover) */
    '@media(max-width:768px){',
    '  .ahce-card-btn{opacity:1;background:rgba(99,102,241,.1);',
    '    width:30px;height:30px;font-size:14px;top:8px;right:8px}',
    '}'
].join('\n');

if (!document.getElementById('ahce-card-css')) {
    var s = document.createElement('style');
    s.id = 'ahce-card-css';
    s.textContent = CSS;
    document.head.appendChild(s);
}

function navigateToBranding(){
    if (typeof Router !== 'undefined' && Router.navigate) {
        Router.navigate('/admin/branding');
    } else {
        location.href = '/admin/branding';
    }
}

function handleEdit(wid){
    /* Bei Bedarf vorher Community wechseln, dann zu /admin/branding */
    var active = (typeof window.__ahcGetActive === 'function') ? window.__ahcGetActive() : null;
    if (active && active.id === wid) { navigateToBranding(); return; }

    if (typeof window.__ahcSwitch === 'function' && typeof API !== 'undefined') {
        API.get('/admin/communities').then(function(data){
            var c = ((data && data.communities) || []).find(function(x){ return x.id === wid; });
            if (!c) { navigateToBranding(); return; }
            var p = window.__ahcSwitch(c);
            if (p && typeof p.then === 'function') p.then(navigateToBranding);
            else setTimeout(navigateToBranding, 250);
        }).catch(navigateToBranding);
    } else {
        navigateToBranding();
    }
}

function injectButtons(){
    if (location.pathname !== '/admin/home') return;
    var list = document.getElementById('ask-com-list');
    if (!list) return;
    var items = list.querySelectorAll('.ask-com');
    if (!items.length) return;
    items.forEach(function(item){
        if (item.querySelector('.ahce-card-btn')) return;
        var wid = parseInt(item.getAttribute('data-wid'));
        if (!wid) return;
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'ahce-card-btn';
        btn.title = 'Community bearbeiten';
        btn.setAttribute('aria-label','Community bearbeiten');
        btn.innerHTML = '\u270F\uFE0F';
        btn.addEventListener('click', function(e){
            e.preventDefault();
            e.stopPropagation();
            handleEdit(wid);
        });
        item.appendChild(btn);
    });
}

/* Re-Inject bei List-Re-Render (z.B. nach community-switch) */
new MutationObserver(function(){
    if (location.pathname === '/admin/home') injectButtons();
}).observe(document.body, {childList:true, subtree:true});

setInterval(function(){
    if (location.pathname === '/admin/home') injectButtons();
}, 800);

window.addEventListener('community-switch', function(){
    setTimeout(injectButtons, 350);
});

setTimeout(injectButtons, 600);

})();
