/**
 * glulando — Admin Home Quick Links Editor v1.1
 * v1.1: Emojis durch schlichte SVG-Icons ersetzt
 * v1.0: Admin kann Schnellaktionen selbst w\u00e4hlen, entfernen und sortieren
 */
(function(){

var _i = function(d){ return '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + d + '</svg>'; };

var ALL_LINKS = [
    {key:'courses',    label:'Kurs erstellen',    icon:_i('<path d="M4 19.5A2.5 2.5 0 016.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 014 19.5v-15A2.5 2.5 0 016.5 2z"/>'), route:'/admin/courses'},
    {key:'members',    label:'Member einladen',   icon:_i('<path d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/>'), route:'/admin/members'},
    {key:'funnels',    label:'Funnel starten',    icon:_i('<polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>'), route:'/admin/funnels'},
    {key:'content',    label:'Content planen',    icon:_i('<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>'), route:'/admin/contentflow'},
    {key:'booking',    label:'Termine',           icon:_i('<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/><path d="M9 16l2 2 4-4"/>'), route:'/admin/booking'},
    {key:'branding',   label:'Branding',          icon:_i('<circle cx="13.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="10.5" r="2.5"/><circle cx="8.5" cy="7.5" r="2.5"/><circle cx="6.5" cy="12.5" r="2.5"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.93 0 1.5-.67 1.5-1.5 0-.4-.13-.76-.38-1.07-.25-.3-.38-.67-.38-1.07 0-.83.67-1.5 1.5-1.5H16c3.31 0 6-2.69 6-6 0-5.17-4.5-8.86-10-8.86z"/>'), route:'/admin/branding'},
    {key:'analytics',  label:'Analytics',         icon:_i('<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>'), route:'/admin/analytics'},
    {key:'push',       label:'Push senden',       icon:_i('<path d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 01-3.46 0"/>'), route:'/admin/push'},
    {key:'rag',        label:'Wissensdatenbank',  icon:_i('<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>'), route:'/admin/rag'},
    {key:'landing',    label:'Landing Pages',     icon:_i('<path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>'), route:'/admin/landing-pages'},
    {key:'coaching',   label:'1:1 Coaching',      icon:_i('<path d="M3 18v-6a9 9 0 0118 0v6"/><path d="M21 19a2 2 0 01-2 2h-1a2 2 0 01-2-2v-3a2 2 0 012-2h3zM3 19a2 2 0 002 2h1a2 2 0 002-2v-3a2 2 0 00-2-2H3z"/>'), route:'/admin/coaching'},
    {key:'group',      label:'Gruppen-Coaching',  icon:_i('<path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/>'), route:'/admin/group-coaching'},
    {key:'autopost',   label:'AutoPost',          icon:_i('<path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.12 2.12 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/>'), route:'/admin/community-autopost'},
    {key:'credits',    label:'Credits',           icon:_i('<circle cx="12" cy="12" r="10"/><path d="M16 8h-6a2 2 0 100 4h4a2 2 0 110 4H8"/><line x1="12" y1="6" x2="12" y2="8"/><line x1="12" y1="16" x2="12" y2="18"/>'), route:'/admin/credits'},
    {key:'referral',   label:'Referral',          icon:_i('<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/>'), route:'/admin/referral'},
    {key:'quizzes',    label:'Quizze',            icon:_i('<circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 015.83 1c0 2-3 3-3 3"/><circle cx="12" cy="17" r=".5"/>'), route:'/admin/quizzes'},
    {key:'settings',   label:'Einstellungen',     icon:_i('<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83-2.83l.06-.06A1.65 1.65 0 004.68 15a1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 012.83-2.83l.06.06A1.65 1.65 0 009 4.68a1.65 1.65 0 001-1.51V3a2 2 0 014 0v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 2.83l-.06.06A1.65 1.65 0 0019.4 9a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z"/>'), route:'/admin/settings'},
    {key:'support',    label:'Support',           icon:_i('<path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/>'), route:'/admin/support'},
    {key:'skills',     label:'Skill Builder',     icon:_i('<path d="M12 2a7 7 0 00-7 7c0 3 2 5 4 6v3h6v-3c2-1 4-3 4-6a7 7 0 00-7-7z"/><line x1="9" y1="21" x2="15" y2="21"/>'), route:'/admin/skills'},
    {key:'gamification',label:'Gamification',     icon:_i('<path d="M6 9H4.5a2.5 2.5 0 010-5H6"/><path d="M18 9h1.5a2.5 2.5 0 000-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20 17 22"/><path d="M18 2H6v7a6 6 0 0012 0V2z"/>'), route:'/admin/gamification'},
];

var DEFAULTS = ['courses','members','funnels','content','booking'];
var STORAGE_KEY = 'gl_quick_links';

function getSelected(){
    try { var arr = JSON.parse(localStorage.getItem(STORAGE_KEY)); if(Array.isArray(arr) && arr.length) return arr; } catch(_){}
    return DEFAULTS;
}
function setSelected(arr){ localStorage.setItem(STORAGE_KEY, JSON.stringify(arr)); }

var _patchInt = setInterval(function(){
    if(location.pathname !== '/admin/home') return;
    var qa = document.querySelector('#ask-quick .ask-qa');
    if(!qa || qa.dataset.qlPatched) return;
    qa.dataset.qlPatched = '1';
    renderQuickLinks(qa);

    var header = document.querySelector('#ask-quick .ask-bh');
    if(header && !header.querySelector('.ql-edit-btn')){
        var btn = document.createElement('button');
        btn.className = 'ql-edit-btn';
        btn.innerHTML = _i('<path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.12 2.12 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/>');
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
        btn.innerHTML = link.label;
        btn.addEventListener('click', function(){ Router.navigate(link.route); });
        container.appendChild(btn);
    });
}

function openEditor(){
    if(document.getElementById('ql-editor-overlay')) return;
    var selected = getSelected();

    var ov = document.createElement('div');
    ov.id = 'ql-editor-overlay';
    ov.className = 'ql-overlay';
    ov.innerHTML =
        '<div class="ql-modal">' +
            '<div class="ql-header">' +
                '<h3>Schnellaktionen anpassen</h3>' +
                '<button class="ql-close" id="ql-close">&times;</button>' +
            '</div>' +
            '<p class="ql-hint">W\u00e4hle bis zu 8 Links. Ziehe zum Sortieren.</p>' +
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

        var availEl = document.getElementById('ql-avail');
        availEl.innerHTML = ALL_LINKS.filter(function(l){ return currentSel.indexOf(l.key) === -1; }).map(function(link){
            return '<div class="ql-chip ql-chip-avail" data-key="' + link.key + '">' +
                '<span class="ql-chip-icon">' + link.icon + '</span>' +
                '<span class="ql-chip-label">' + link.label + '</span>' +
                '<span class="ql-chip-add">+</span>' +
            '</div>';
        }).join('');

        selEl.querySelectorAll('.ql-chip-rm').forEach(function(btn){
            btn.addEventListener('click', function(e){
                e.stopPropagation();
                currentSel = currentSel.filter(function(k){ return k !== btn.dataset.key; });
                render();
            });
        });

        availEl.querySelectorAll('.ql-chip-avail').forEach(function(chip){
            chip.addEventListener('click', function(){
                if(currentSel.length >= 8){ Toast.error('Max 8 Links'); return; }
                currentSel.push(chip.dataset.key);
                render();
            });
        });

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
            chip.addEventListener('dragend', function(){ chip.classList.remove('ql-dragging'); dragIdx = null; });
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

    ov.querySelector('#ql-close').addEventListener('click', function(){ ov.remove(); });
    ov.addEventListener('click', function(e){ if(e.target === ov) ov.remove(); });
    ov.querySelector('#ql-reset').addEventListener('click', function(){ currentSel = DEFAULTS.slice(); render(); });
    ov.querySelector('#ql-save').addEventListener('click', function(){
        setSelected(currentSel);
        ov.remove();
        var qa = document.querySelector('#ask-quick .ask-qa');
        if(qa){ qa.dataset.qlPatched = ''; renderQuickLinks(qa); qa.dataset.qlPatched = '1'; }
        Toast.success('Schnellaktionen gespeichert!');
    });
}

var _lastP = '';
setInterval(function(){
    if(location.pathname === '/admin/home' && _lastP !== '/admin/home'){
        var qa = document.querySelector('#ask-quick .ask-qa');
        if(qa){ qa.dataset.qlPatched = ''; }
    }
    _lastP = location.pathname;
}, 400);

var st = document.createElement('style'); st.id = 'ql-css';
st.textContent = [
    '.ql-edit-btn{background:none;border:none;cursor:pointer;color:var(--text-muted,#94a3b8);padding:4px;border-radius:6px;transition:all .15s;line-height:1;display:flex;align-items:center}',
    '.ql-edit-btn:hover{color:var(--primary,#6366f1);background:rgba(99,102,241,.08)}',
    '.ql-edit-btn svg{width:16px;height:16px}',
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
    '.ql-chip-icon{display:flex;align-items:center;flex-shrink:0}',
    '.ql-chip-icon svg{width:14px;height:14px}',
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
