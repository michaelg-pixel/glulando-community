/**
 * admin-home-auto-tasks.js v1.0
 * Zeigt KI-Autopilot Tasks als Karten auf /admin/home
 * Admin kann einzeln oder alle bestaetigen/ablehnen
 */
(function(){

var _loaded = false;

async function loadTasks(){
    if(location.pathname !== '/admin/home') return;
    if(_loaded) return;
    _loaded = true;

    try {
        var res = await API.get('/admin/ki-tasks');
        if(!res || !res.tasks || !res.tasks.length) return;
        var pending = res.tasks.filter(function(t){ return t.status === 'pending'; });
        if(!pending.length) return;
        renderTaskPanel(pending);
    } catch(e){ console.warn('[AutoTasks]', e); }
}

function renderTaskPanel(tasks){
    var msgs = document.getElementById('ah-msgs');
    if(!msgs) return;

    /* Bestehende Task-Karte entfernen */
    var old = document.getElementById('ki-auto-panel'); if(old) old.remove();

    var panel = document.createElement('div');
    panel.id = 'ki-auto-panel';
    panel.className = 'ah-msg ah-msg-ai';
    panel.style.cssText = 'animation:ahIn .3s ease';

    var html = '<div class="ah-dot" style="background:linear-gradient(135deg,#f97316,#ef4444)"></div>';
    html += '<div class="ah-bub" style="max-width:85%;width:100%">';
    html += '<div class="kat-header">';
    html += '<span class="kat-title">KI-Autopilot</span>';
    html += '<span class="kat-badge">' + tasks.length + ' Aktionen</span>';
    html += '</div>';

    tasks.forEach(function(t){
        var icon = taskIcon(t.type);
        var prio = t.priority <= 3 ? 'kat-prio-high' : (t.priority <= 5 ? 'kat-prio-mid' : 'kat-prio-low');
        html += '<div class="kat-card" data-tid="' + t.id + '">';
        html += '<div class="kat-card-top">';
        html += '<span class="kat-icon">' + icon + '</span>';
        html += '<span class="kat-card-title">' + H.esc(t.title) + '</span>';
        html += '<span class="kat-prio ' + prio + '">' + (t.priority <= 3 ? 'Hoch' : 'Normal') + '</span>';
        html += '</div>';
        if(t.payload && t.payload.push_body){
            html += '<div class="kat-preview">' + H.esc(t.payload.push_body).substring(0, 120) + '</div>';
        } else if(t.payload && t.payload.post_text){
            html += '<div class="kat-preview">' + H.esc(t.payload.post_text).substring(0, 120) + '...</div>';
        } else if(t.description){
            html += '<div class="kat-preview">' + H.esc(t.description).substring(0, 120) + '</div>';
        }
        html += '<div class="kat-actions">';
        html += '<button class="kat-btn kat-btn-go" data-tid="' + t.id + '" data-action="approve">Ausfuehren</button>';
        html += '<button class="kat-btn kat-btn-no" data-tid="' + t.id + '" data-action="reject">Ablehnen</button>';
        html += '</div></div>';
    });

    html += '<div class="kat-footer">';
    html += '<button class="kat-btn kat-btn-all" id="kat-approve-all">Alle ausfuehren</button>';
    html += '</div>';
    html += '</div>';
    panel.innerHTML = html;

    /* Nach der ersten Greeting-Nachricht einfuegen */
    var firstMsg = msgs.querySelector('.ah-msg');
    if(firstMsg && firstMsg.nextSibling) msgs.insertBefore(panel, firstMsg.nextSibling);
    else msgs.appendChild(panel);
    msgs.scrollTop = msgs.scrollHeight;

    bindTaskEvents(panel);
}

function taskIcon(type){
    switch(type){
        case 'push_inactive': return '\uD83D\uDD14';
        case 'push_welcome': return '\uD83C\uDF89';
        case 'create_post': return '\u270D\uFE0F';
        case 'send_email': return '\uD83D\uDCE7';
        case 'admin_alert': return '\u26A0\uFE0F';
        default: return '\uD83E\uDD16';
    }
}

function bindTaskEvents(panel){
    panel.querySelectorAll('.kat-btn[data-action]').forEach(function(btn){
        btn.addEventListener('click', async function(){
            var tid = btn.dataset.tid;
            var action = btn.dataset.action;
            var card = panel.querySelector('.kat-card[data-tid="'+tid+'"]');
            btn.disabled = true; btn.textContent = '...';

            try {
                var res = await API.post('/admin/ki-tasks/' + tid + '/' + action);
                if(card){
                    card.style.transition = 'all .3s';
                    card.style.opacity = '0';
                    card.style.maxHeight = '0';
                    card.style.margin = '0';
                    card.style.padding = '0';
                    card.style.overflow = 'hidden';
                    setTimeout(function(){ card.remove(); checkEmpty(panel); }, 350);
                }
                if(action === 'approve' && res?.status === 'done'){
                    Toast.success('Ausgefuehrt: ' + (res.result || ''));
                } else if(action === 'reject'){
                    Toast.info('Abgelehnt');
                } else if(res?.status === 'failed'){
                    Toast.error('Fehlgeschlagen: ' + (res.result || ''));
                }
            } catch(e){
                btn.disabled = false; btn.textContent = action === 'approve' ? 'Ausfuehren' : 'Ablehnen';
                Toast.error('Fehler');
            }
        });
    });

    var allBtn = panel.querySelector('#kat-approve-all');
    if(allBtn) allBtn.addEventListener('click', async function(){
        allBtn.disabled = true; allBtn.textContent = 'Wird ausgefuehrt...';
        try {
            var res = await API.post('/admin/ki-tasks/approve-all');
            if(res){
                var done = (res.results || []).filter(function(r){ return r.status === 'done'; }).length;
                var failed = (res.results || []).filter(function(r){ return r.status === 'failed'; }).length;
                Toast.success(done + ' ausgefuehrt' + (failed ? ', ' + failed + ' fehlgeschlagen' : ''));
                panel.style.transition = 'all .4s';
                panel.style.opacity = '0';
                setTimeout(function(){ panel.remove(); }, 400);
            }
        } catch(e){ allBtn.disabled = false; allBtn.textContent = 'Alle ausfuehren'; Toast.error('Fehler'); }
    });
}

function checkEmpty(panel){
    if(!panel.querySelectorAll('.kat-card').length){
        panel.style.transition = 'all .3s';
        panel.style.opacity = '0';
        setTimeout(function(){ panel.remove(); }, 300);
    }
}

/* CSS */
if(!document.getElementById('kat-css')){
    var s = document.createElement('style'); s.id = 'kat-css';
    s.textContent = [
        '.kat-header{display:flex;align-items:center;gap:8px;margin-bottom:12px}',
        '.kat-title{font-size:14px;font-weight:700}',
        '.dark .kat-title{color:#f97316}body:not(.dark) .kat-title{color:#ea580c}',
        '.kat-badge{font-size:10px;font-weight:700;padding:2px 8px;border-radius:10px}',
        '.dark .kat-badge{background:rgba(249,115,22,.15);color:#fb923c}',
        'body:not(.dark) .kat-badge{background:#fff7ed;color:#ea580c}',
        '.kat-card{border-radius:10px;padding:10px 12px;margin-bottom:8px;transition:all .3s}',
        '.dark .kat-card{background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.08)}',
        'body:not(.dark) .kat-card{background:#fff;border:1px solid #e2e8f0}',
        '.kat-card-top{display:flex;align-items:center;gap:8px;margin-bottom:6px}',
        '.kat-icon{font-size:16px;flex-shrink:0}',
        '.kat-card-title{font-size:12px;font-weight:600;flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}',
        '.kat-prio{font-size:9px;font-weight:700;padding:2px 6px;border-radius:6px;flex-shrink:0}',
        '.kat-prio-high{background:rgba(239,68,68,.12);color:#ef4444}',
        '.kat-prio-mid{background:rgba(234,179,8,.12);color:#eab308}',
        '.kat-prio-low{background:rgba(34,197,94,.12);color:#22c55e}',
        '.kat-preview{font-size:11px;line-height:1.5;margin-bottom:8px;opacity:.7}',
        '.kat-actions{display:flex;gap:6px}',
        '.kat-btn{padding:5px 14px;border-radius:8px;font-size:11px;font-weight:600;cursor:pointer;border:none;transition:all .15s}',
        '.kat-btn-go{color:#fff}.dark .kat-btn-go{background:#f97316}body:not(.dark) .kat-btn-go{background:#ea580c}',
        '.kat-btn-go:hover{transform:scale(1.03);filter:brightness(1.1)}',
        '.kat-btn-no{opacity:.6}.dark .kat-btn-no{background:rgba(255,255,255,.08);color:#999}body:not(.dark) .kat-btn-no{background:#f1f5f9;color:#64748b}',
        '.kat-btn-all{width:100%;padding:8px;color:#fff;border-radius:10px;font-size:12px}',
        '.dark .kat-btn-all{background:linear-gradient(135deg,#f97316,#ef4444)}body:not(.dark) .kat-btn-all{background:linear-gradient(135deg,#ea580c,#dc2626)}',
        '.kat-btn-all:hover{transform:scale(1.02);filter:brightness(1.1)}',
        '.kat-footer{margin-top:8px}',
        '@media(max-width:768px){.kat-card-title{font-size:11px}.kat-preview{font-size:10px}}'
    ].join('\n');
    document.head.appendChild(s);
}

/* Route-Watch */
var _lp = '';
setInterval(function(){
    var p = location.pathname;
    if(p !== _lp){ _lp = p; _loaded = false; }
    if(p === '/admin/home' && !_loaded) setTimeout(loadTasks, 1500);
}, 400);

if(location.pathname === '/admin/home') setTimeout(loadTasks, 1500);

})();
