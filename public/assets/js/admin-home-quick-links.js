/**
 * glulando — Admin Home Quick Links Editor v1.0
 * Admin kann Schnellaktionen selbst w\u00e4hlen, entfernen und sortieren.
 * Gespeichert in localStorage (pro User).
 */
(function(){

var ALL_LINKS = [
    {key:'courses',    label:'Kurs erstellen',    icon:'&#128218;', route:'/admin/courses'},
    {key:'members',    label:'Member einladen',   icon:'&#128101;', route:'/admin/members'},
    {key:'funnels',    label:'Funnel starten',    icon:'&#128279;', route:'/admin/funnels'},
    {key:'content',    label:'Content planen',    icon:'&#128197;', route:'/admin/contentflow'},
    {key:'booking',    label:'Termine',           icon:'&#128197;', route:'/admin/booking'},
    {key:'branding',   label:'Branding',          icon:'&#127912;', route:'/admin/branding'},
    {key:'analytics',  label:'Analytics',         icon:'&#128200;', route:'/admin/analytics'},
    {key:'push',       label:'Push senden',       icon:'&#128276;', route:'/admin/push'},
    {key:'rag',        label:'Wissensdatenbank',  icon:'&#129302;', route:'/admin/rag'},
    {key:'landing',    label:'Landing Pages',     icon:'&#128196;', route:'/admin/landing-pages'},
    {key:'coaching',   label:'1:1 Coaching',      icon:'&#127897;', route:'/admin/coaching'},
    {key:'group',      label:'Gruppen-Coaching',  icon:'&#128101;', route:'/admin/group-coaching'},
    {key:'autopost',   label:'AutoPost',          icon:'&#128221;', route:'/admin/community-autopost'},
    {key:'credits',    label:'Credits',           icon:'&#128142;', route:'/admin/credits'},
    {key:'referral',   label:'Referral',          icon:'&#128279;', route:'/admin/referral'},
    {key:'quizzes',    label:'Quizze',            icon:'&#10067;',  route:'/admin/quizzes'},
    {key:'settings',   label:'Einstellungen',     icon:'&#9881;',   route:'/admin/settings'},
    {key:'support',    label:'Support',           icon:'&#127911;', route:'/admin/support'},
    {key:'skills',     label:'Skill Builder',     icon:'&#129504;', route:'/admin/skills'},
    {key:'gamification',label:'Gamification',     icon:'&#127942;', route:'/admin/gamification'},
];

var DEFAULTS = ['courses','members','funnels','content','booking'];
var STORAGE_KEY = 'gl_quick_links';

function getSelected(){
    try { var arr = JSON.parse(localStorage.getItem(STORAGE_KEY)); if(Array.isArray(arr) && arr.length) return arr; } catch(_){}
    return DEFAULTS;
}
function setSelected(arr){ localStorage.setItem(STORAGE_KEY, JSON.stringify(arr)); }

/* ═══ Patch: Quick Actions Grid ersetzen ═══ */
var _patchInt = setInterval(function(){
    if(location.pathname !== '/admin/home') return;
    var qa = document.querySelector('#ask-quick .ask-qa');
    if(!qa || qa.dataset.qlPatched) return;
    qa.dataset.qlPatched = '1';
    renderQuickLinks(qa);

    // Edit-Button in Header
    var header = document.querySelector('#ask-quick .ask-bh');
    if(header && !header.querySelector('.ql-edit-btn')){
        var btn = document.createElement('button');
        btn.className = 'ql-edit-btn';
        btn.innerHTML = '&#9998;';
        btn.title = 'Bearbeiten';
        btn.addEventListener('click', openEditor);
        header.appendChild(btn);
    }
}, 500);

function renderQuickLinks(container){
    var selected = getSelected();
    container.innerHTML = '';
    selected.forEach(function(key){
        var link = ALL_LINKS.find(function(l){ return l.key === key; });
        if(!link) return;
        var btn = document.createElement('button');
        btn.className = 'ask-qab';
        btn.innerHTML = '<span style="margin-right:4px">' + link.icon + '</span> ' + link.label;
        btn.addEventListener('click', function(){ Router.navigate(link.route); });
        container.appendChild(btn);
    });
}

/* ═══ Editor Modal ═══ */
function openEditor(){
    if(document.getElementById('ql-editor-overlay')) return;
    var selected = getSelected();

    var ov = document.createElement('div');
    ov.id = 'ql-editor-overlay';
    ov.className = 'ql-overlay';
    ov.innerHTML =
        '<div class="ql-modal">' +
            '<div class="ql-header">' +
                '<h3>&#9889; Schnellaktionen anpassen</h3>' +
                '<button class="ql-close" id="ql-close">&times;</button>' +
            '</div>' +
            '<p class="ql-hint">W\u00e4hle bis zu 8 Links f\u00fcr deine Startseite. Ziehe zum Sortieren.</p>' +
            '<div class="ql-selected" id="ql-sel"></div>' +
            '<div class="ql-divider"></div>' +
            '<p class="ql-hint" style="margin-top:8px">Verf\u00fcgbar:</p>' +
            '<div class="ql-available" id="ql-avail"></div>' +
            '<div class="ql-footer">' +
                '<button class="ql-btn ql-btn-reset" id="ql-reset">Zur\u00fccksetzen</button>' +
                '<button class="ql-btn ql-btn-save" id="ql-save">Speichern</button>' +
            '</div>' +
        '</div>';
    document.body.appendChild(ov);

    var currentSel = selected.slice();

    function render(){
        // Ausgew\u00e4hlte
        var selEl = document.getElementById('ql-sel');
        selEl.innerHTML = currentSel.length ? currentSel.map(function(key, i){
            var link = ALL_LINKS.find(function(l){ return l.key === key; });
            if(!link) return '';
            return '<div class="ql-chip ql-chip-active" draggable="true" data-key="' + key + '" data-idx="' + i + '">' +
                '<span class="ql-chip-icon">' + link.icon + '</span>' +
                '<span class="ql-chip-label">' + link.label + '</span>' +
                '<button class="ql-chip-rm" data-key="' + key + '">&times;</button>' +
            '</div>';
        }).join('') : '<div class="ql-empty">Noch keine Links ausgew\u00e4hlt</div>';

        // Verf\u00fcgbare
        var availEl = document.getElementById('ql-avail');
        availEl.innerHTML = ALL_LINKS.filter(function(l){ return currentSel.indexOf(l.key) === -1; }).map(function(link){
            return '<div class="ql-chip ql-chip-avail" data-key="' + link.key + '">' +
                '<span class="ql-chip-icon">' + link.icon + '</span>' +
                '<span class="ql-chip-label">' + link.label + '</span>' +
                '<span class="ql-chip-add">+</span>' +
            '</div>';
        }).join('');

        // Remove-Buttons
        selEl.querySelectorAll('.ql-chip-rm').forEach(function(btn){
            btn.addEventListener('click', function(e){
                e.stopPropagation();
                currentSel = currentSel.filter(function(k){ return k !== btn.dataset.key; });
                render();
            });
        });

        // Add-Buttons
        availEl.querySelectorAll('.ql-chip-avail').forEach(function(chip){
            chip.addEventListener('click', function(){
                if(currentSel.length >= 8){ Toast.error('Max 8 Links'); return; }
                currentSel.push(chip.dataset.key);
                render();
            });
        });

        // Drag & Drop f\u00fcr Sortierung
        bindDragSort(selEl);
    }

    function bindDragSort(container){
        var dragIdx = null;
        container.querySelectorAll('.ql-chip-active').forEach(function(chip){
            chip.addEventListener('dragstart', function(e){
                dragIdx = parseInt(chip.dataset.idx);
                chip.classList.add('ql-dragging');
                e.dataTransfer.effectAllowed = 'move';
            });
            chip.addEventListener('dragend', function(){
                chip.classList.remove('ql-dragging');
                dragIdx = null;
            });
            chip.addEventListener('dragover', function(e){ e.preventDefault(); });
            chip.addEventListener('drop', function(e){
                e.preventDefault();
                var dropIdx = parseInt(chip.dataset.idx);
                if(dragIdx === null || dragIdx === dropIdx) return;
                var item = currentSel.splice(dragIdx, 1)[0];
                currentSel.splice(dropIdx, 0, item);
                render();
            });
        });
    }

    render();

    // Events
    ov.querySelector('#ql-close').addEventListener('click', function(){ ov.remove(); });
    ov.addEventListener('click', function(e){ if(e.target === ov) ov.remove(); });
    ov.querySelector('#ql-reset').addEventListener('click', function(){
        currentSel = DEFAULTS.slice();
        render();
    });
    ov.querySelector('#ql-save').addEventListener('click', function(){
        setSelected(currentSel);
        ov.remove();
        // Re-render Quick Links
        var qa = document.querySelector('#ask-quick .ask-qa');
        if(qa){ qa.dataset.qlPatched = ''; renderQuickLinks(qa); qa.dataset.qlPatched = '1'; }
        Toast.success('Schnellaktionen gespeichert!');
    });
}

/* ═══ Re-patch bei SPA Navigation ═══ */
var _lastP = '';
setInterval(function(){
    if(location.pathname === '/admin/home' && _lastP !== '/admin/home'){
        var qa = document.querySelector('#ask-quick .ask-qa');
        if(qa){ qa.dataset.qlPatched = ''; }
    }
    _lastP = location.pathname;
}, 400);

/* ═══ CSS ═══ */
var st = document.createElement('style'); st.id = 'ql-css';
st.textContent = [
    '.ql-edit-btn{background:none;border:none;font-size:14px;cursor:pointer;color:var(--text-muted,#94a3b8);padding:4px;border-radius:6px;transition:all .15s;line-height:1}',
    '.ql-edit-btn:hover{color:var(--primary,#6366f1);background:rgba(99,102,241,.08)}',
    '.ql-overlay{position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px;animation:qlFade .2s ease}',
    '@keyframes qlFade{from{opacity:0}to{opacity:1}}',
    '.ql-modal{background:#fff;border-radius:16px;width:100%;max-width:420px;max-height:85vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,.18)}',
    '.ql-header{display:flex;align-items:center;justify-content:space-between;padding:16px 20px;border-bottom:1px solid #f1f5f9}',
    '.ql-header h3{margin:0;font-size:16px;font-weight:700;color:#1e293b}',
    '.ql-close{width:32px;height:32px;border-radius:8px;border:none;background:#f1f5f9;font-size:18px;cursor:pointer;color:#64748b;display:flex;align-items:center;justify-content:center}',
    '.ql-hint{font-size:12px;color:#94a3b8;margin:0;padding:10px 20px 4px}',
    '.ql-selected{display:flex;flex-wrap:wrap;gap:8px;padding:8px 20px;min-height:48px}',
    '.ql-available{display:flex;flex-wrap:wrap;gap:8px;padding:8px 20px 16px}',
    '.ql-divider{height:1px;background:#f1f5f9;margin:0 20px}',
    '.ql-chip{display:flex;align-items:center;gap:6px;padding:8px 12px;border-radius:10px;font-size:13px;font-weight:600;cursor:pointer;transition:all .15s;user-select:none;-webkit-user-select:none}',
    '.ql-chip-active{background:#eef2ff;color:#4338ca;border:1px solid #c7d2fe}',
    '.ql-chip-active:hover{background:#e0e7ff}',
    '.ql-chip-active[draggable]{cursor:grab}',
    '.ql-chip-active[draggable]:active{cursor:grabbing}',
    '.ql-dragging{opacity:.4;transform:scale(.95)}',
    '.ql-chip-avail{background:#f8fafc;color:#475569;border:1px dashed #cbd5e1}',
    '.ql-chip-avail:hover{background:#f1f5f9;border-color:#94a3b8}',
    '.ql-chip-icon{font-size:14px}',
    '.ql-chip-label{white-space:nowrap}',
    '.ql-chip-rm{background:none;border:none;color:#ef4444;font-size:16px;cursor:pointer;padding:0 0 0 4px;line-height:1;opacity:.6}',
    '.ql-chip-rm:hover{opacity:1}',
    '.ql-chip-add{color:#22c55e;font-weight:700;font-size:16px;margin-left:auto}',
    '.ql-empty{font-size:13px;color:#94a3b8;padding:12px 0;text-align:center;width:100%}',
    '.ql-footer{display:flex;justify-content:flex-end;gap:8px;padding:12px 20px;border-top:1px solid #f1f5f9}',
    '.ql-btn{padding:8px 18px;border-radius:8px;border:none;font-size:13px;font-weight:600;cursor:pointer;transition:all .15s}',
    '.ql-btn-save{background:#4f46e5;color:#fff}.ql-btn-save:hover{background:#4338ca}',
    '.ql-btn-reset{background:#f1f5f9;color:#64748b}.ql-btn-reset:hover{background:#e2e8f0}',
    '@media(max-width:640px){',
    '  .ql-modal{max-width:100%;border-radius:14px;margin:8px}',
    '  .ql-chip{padding:7px 10px;font-size:12px}',
    '  .ql-header{padding:14px 16px}.ql-selected,.ql-available{padding:8px 16px}',
    '  .ql-footer{padding:10px 16px}',
    '}'
].join('\n');
if(document.getElementById('ql-css')) document.getElementById('ql-css').remove();
document.head.appendChild(st);

})();
