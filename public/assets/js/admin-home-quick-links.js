/**
 * glulando — Admin Home Quick Links Editor v1.3
 * v1.3: FIX — Kontinuierliche Kontrolle, verhindert dass andere Patches Buttons injizieren
 * v1.2: Keine Icons
 */
(function(){

var ALL_LINKS = [
    {key:'courses',     label:'Kurs erstellen',    route:'/admin/courses'},
    {key:'members',     label:'Member einladen',   route:'/admin/members'},
    {key:'funnels',     label:'Funnel starten',    route:'/admin/funnels'},
    {key:'content',     label:'Content planen',    route:'/admin/contentflow'},
    {key:'booking',     label:'Termine',           route:'/admin/booking'},
    {key:'branding',    label:'Branding',          route:'/admin/branding'},
    {key:'analytics',   label:'Analytics',         route:'/admin/analytics'},
    {key:'push',        label:'Push senden',       route:'/admin/push'},
    {key:'rag',         label:'Wissensdatenbank',  route:'/admin/rag'},
    {key:'landing',     label:'Landing Pages',     route:'/admin/landing-pages'},
    {key:'coaching',    label:'1:1 Coaching',      route:'/admin/coaching'},
    {key:'group',       label:'Gruppen-Coaching',  route:'/admin/group-coaching'},
    {key:'autopost',    label:'AutoPost',          route:'/admin/community-autopost'},
    {key:'credits',     label:'Credits',           route:'/admin/credits'},
    {key:'referral',    label:'Referral',          route:'/admin/referral'},
    {key:'quizzes',     label:'Quizze',            route:'/admin/quizzes'},
    {key:'settings',    label:'Einstellungen',     route:'/admin/settings'},
    {key:'support',     label:'Support',           route:'/admin/support'},
    {key:'skills',      label:'Skill Builder',     route:'/admin/skills'},
    {key:'gamification',label:'Gamification',      route:'/admin/gamification'},
];

var DEFAULTS = ['courses','members','funnels','content','booking'];
var STORAGE_KEY = 'gl_quick_links';

function getSelected(){
    try { var arr = JSON.parse(localStorage.getItem(STORAGE_KEY)); if(Array.isArray(arr) && arr.length) return arr; } catch(_){}
    return DEFAULTS;
}
function setSelected(arr){ localStorage.setItem(STORAGE_KEY, JSON.stringify(arr)); }

function renderQuickLinks(container){
    var selected = getSelected();
    container.innerHTML = '';
    container.dataset.qlManaged = '1';
    selected.forEach(function(key){
        var link = ALL_LINKS.find(function(l){ return l.key === key; });
        if(!link) return;
        var btn = document.createElement('button');
        btn.className = 'ask-qab';
        btn.dataset.qlKey = key;
        btn.textContent = link.label;
        btn.addEventListener('click', function(){ Router.navigate(link.route); });
        container.appendChild(btn);
    });
}

/* ═══ Kontinuierlicher Patch — pr\u00fcft IMMER ob Buttons korrekt sind ═══ */
setInterval(function(){
    if(location.pathname !== '/admin/home') return;
    var qa = document.querySelector('#ask-quick .ask-qa');
    if(!qa) return;

    var selected = getSelected();
    var currentKeys = [];
    qa.querySelectorAll('.ask-qab').forEach(function(btn){ currentKeys.push(btn.dataset.qlKey || ''); });

    // Pr\u00fcfen ob die Buttons mit der Auswahl \u00fcbereinstimmen
    var match = currentKeys.length === selected.length && selected.every(function(k, i){ return currentKeys[i] === k; });

    if(!match){
        renderQuickLinks(qa);
    }

    // Edit-Button sicherstellen
    var header = document.querySelector('#ask-quick .ask-bh');
    if(header && !header.querySelector('.ql-edit-btn')){
        var btn = document.createElement('button');
        btn.className = 'ql-edit-btn';
        btn.textContent = 'Bearbeiten';
        btn.addEventListener('click', openEditor);
        header.appendChild(btn);
    }
}, 600);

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
                '<span class="ql-chip-label">' + link.label + '</span>' +
                '<button class="ql-chip-rm" data-key="' + key + '">&times;</button>' +
            '</div>';
        }).join('') : '<div class="ql-empty">Noch keine Links ausgew\u00e4hlt</div>';

        var availEl = document.getElementById('ql-avail');
        availEl.innerHTML = ALL_LINKS.filter(function(l){ return currentSel.indexOf(l.key) === -1; }).map(function(link){
            return '<div class="ql-chip ql-chip-avail" data-key="' + link.key + '">' +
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
        // Sofort neu rendern
        var qa = document.querySelector('#ask-quick .ask-qa');
        if(qa) renderQuickLinks(qa);
        Toast.success('Schnellaktionen gespeichert!');
    });
}

var st = document.createElement('style'); st.id = 'ql-css';
st.textContent = [
    '.ql-edit-btn{background:none;border:none;cursor:pointer;color:var(--text-muted,#94a3b8);padding:4px 8px;border-radius:6px;transition:all .15s;font-size:11px;font-weight:600}',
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
