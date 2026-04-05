/**
 * glulando — Admin Home KI Bulk Button Patch v1.0
 * Injiziert 🤖 Button in #ask-coms Header — immer sichtbar
 * Funktioniert auf Desktop UND Mobile, unabhaengig vom Seitenpanel
 */
(function(){
'use strict';

var BTN_ID = 'ahcb-ki-main';

function inject(){
    if(location.pathname !== '/admin/home') return;
    if(document.getElementById(BTN_ID)) return;
    var header = document.querySelector('#ask-coms .ask-bh');
    if(!header) return;

    // Wrapper fuer die Buttons rechts
    var wrap = header.querySelector('.ahcb-btn-wrap');
    if(!wrap){
        wrap = document.createElement('span');
        wrap.className = 'ahcb-btn-wrap';
        wrap.style.cssText = 'display:flex;align-items:center;gap:5px;margin-left:auto';
        // Bestehende Buttons (z.B. +) in den Wrapper verschieben
        var existingBtns = header.querySelectorAll('button,.ahc-desk-add,.ahc-mob-add');
        existingBtns.forEach(function(b){ wrap.appendChild(b); });
        header.appendChild(wrap);
    }

    var btn = document.createElement('button');
    btn.id = BTN_ID;
    btn.title = 'KI Community-Generator';
    btn.textContent = '\uD83E\uDD16';
    btn.style.cssText = [
        'width:28px;height:28px;border-radius:8px;border:1.5px solid #8b5cf622',
        'background:#8b5cf60a;color:#8b5cf6;font-size:14px;line-height:1',
        'cursor:pointer;display:flex;align-items:center;justify-content:center',
        'transition:all .15s;flex-shrink:0',
        '-webkit-tap-highlight-color:transparent'
    ].join(';');

    btn.addEventListener('mouseenter', function(){ btn.style.background='#8b5cf618'; btn.style.transform='scale(1.08)'; });
    btn.addEventListener('mouseleave', function(){ btn.style.background='#8b5cf60a'; btn.style.transform='scale(1)'; });
    btn.addEventListener('click', function(e){
        e.stopPropagation();
        if(typeof window.__ahcOpenBulk === 'function'){
            window.__ahcOpenBulk();
        } else {
            if(typeof Toast !== 'undefined') Toast.info('KI-Generator l\u00e4dt...');
            setTimeout(function(){
                if(typeof window.__ahcOpenBulk === 'function') window.__ahcOpenBulk();
                else if(typeof Toast !== 'undefined') Toast.error('Bulk-Generator nicht verf\u00fcgbar');
            }, 1000);
        }
    });

    // KI-Button VOR dem + Button einfuegen
    wrap.insertBefore(btn, wrap.firstChild);
}

function cleanup(){
    if(location.pathname === '/admin/home') return;
    var btn = document.getElementById(BTN_ID);
    if(btn) btn.remove();
}

// Watch: inject wenn #ask-coms erscheint
new MutationObserver(function(){
    if(location.pathname === '/admin/home') inject();
    else cleanup();
}).observe(document.body, {childList:true, subtree:true});

// Polling fallback
var _lp = '';
setInterval(function(){
    var p = location.pathname;
    if(p !== _lp){ _lp = p; if(p === '/admin/home') setTimeout(inject, 500); else cleanup(); }
    if(p === '/admin/home' && !document.getElementById(BTN_ID)) inject();
}, 500);

// Initial
setTimeout(inject, 800);

})();
