/**
 * member-hub-wa.js — WhatsApp-Style Hub fuer /dashboard
 * Ersetzt die alte KI-Bubble-Startseite mit Chat-First Hub
 * 20260324-v001
 */
(function(){
if(typeof Router==='undefined')return;

var _tab='chats', _loaded={};

Router.add('/dashboard', async function HubWA(_, el){
    var role = State.user?.role;
    if(role==='admin') { Router.navigate('/admin/home',true); return; }
    if(role==='superadmin') { Router.navigate('/superadmin',true); return; }
    if(!State.user?.onboarding_completed) { Router.navigate('/onboarding',true); return; }

    Layout.setTitle('Home');
    _injectCSS();
    _tab = 'chats';
    _loaded = {};

    var name = H.userName(State.user) || '';
    var hour = new Date().getHours();
    var greet = hour<12?'Guten Morgen':hour<18?'Hallo':'Guten Abend';

    el.style.cssText = 'padding:0!important;margin:0!important;overflow:hidden!important;';
    el.innerHTML =
        '<div class="wa-hub">' +
            '<div class="wa-header">' +
                '<div class="wa-header-top">' +
                    '<div class="wa-header-greet">' + greet + (name ? ', ' + H.esc(name) : '') + '</div>' +
                    '<div class="wa-header-actions">' +
                        '<button class="wa-icon-btn" onclick="Router.navigate(\'/settings\')">&#9881;</button>' +
                    '</div>' +
                '</div>' +
                '<div class="wa-search" onclick="_waSearch()">' +
                    '<span class="wa-search-icon">&#128269;</span>' +
                    '<span class="wa-search-text">Suchen...</span>' +
                '</div>' +
            '</div>' +
            '<div class="wa-tabs" id="wa-tabs">' +
                '<button class="wa-tab wa-tab-active" data-tab="chats">&#128172; Chats</button>' +
                '<button class="wa-tab" data-tab="spaces">&#128101; Spaces</button>' +
                '<button class="wa-tab" data-tab="kurse">&#128218; Kurse</button>' +
                '<button class="wa-tab" data-tab="coach">&#129302; Coach</button>' +
            '</div>' +
            '<div class="wa-content" id="wa-content">' +
                '<div class="wa-loading"><span></span><span></span><span></span></div>' +
            '</div>' +
        '</div>';

    document.getElementById('wa-tabs')?.addEventListener('click', function(e){
        var btn = e.target.closest('.wa-tab');
        if(!btn) return;
        _tab = btn.dataset.tab;
        document.querySelectorAll('.wa-tab').forEach(function(t){ t.classList.remove('wa-tab-active'); });
        btn.classList.add('wa-tab-active');
        _loadTab(_tab);
    });

    /* Bubble/Feature-Wrap verstecken */
    var fw = document.getElementById('ba-feature-wrap'); if(fw) fw.style.display='none';
    var bt = document.querySelector('.bubble-toggle'); if(bt) bt.style.display='none';

    _loadTab('chats');
}, { auth: true });

/* ── Tab Loader ─────────────────────────── */

async function _loadTab(tab){
    var el = document.getElementById('wa-content');
    if(!el) return;
    if(_loaded[tab]) { el.innerHTML = _loaded[tab]; return; }
    el.innerHTML = '<div class="wa-loading"><span></span><span></span><span></span></div>';

    if(tab==='chats') await _loadChats(el);
    else if(tab==='spaces') await _loadSpaces(el);
    else if(tab==='kurse') await _loadKurse(el);
    else if(tab==='coach') _loadCoach(el);
}

async function _loadChats(el){
    var rooms = await API.get('/chat/rooms').catch(function(){ return null; });
    var list = rooms?.rooms || rooms || [];
    if(!Array.isArray(list)) list = [];
    var html = '';
    if(!list.length){
        html = '<div class="wa-empty">&#128172;<br>Noch keine Chats.<br><a href="/spaces" data-link class="wa-link">Spaces beitreten</a></div>';
    } else {
        list.forEach(function(r){
            var avatar = r.avatar_url
                ? '<img src="'+H.esc(r.avatar_url)+'" class="wa-item-avatar">'
                : '<div class="wa-item-avatar wa-avatar-placeholder">'+(H.esc(r.name||'?').charAt(0))+'</div>';
            var time = r.last_message_at ? _timeAgo(r.last_message_at) : '';
            var unread = r.unread_count || 0;
            html += '<div class="wa-item" onclick="Router.navigate(\'/chat-rooms/'+r.id+'\')">' +
                avatar +
                '<div class="wa-item-body">' +
                    '<div class="wa-item-row"><span class="wa-item-name">'+H.esc(r.name||'Chat')+'</span><span class="wa-item-time'+(unread?' wa-green':'')+'">'+time+'</span></div>' +
                    '<div class="wa-item-row"><span class="wa-item-msg">'+H.esc((r.last_message||'').substring(0,60))+'</span>'+(unread?'<span class="wa-badge">'+unread+'</span>':'')+'</div>' +
                '</div></div>';
        });
    }
    el.innerHTML = html;
    _loaded['chats'] = html;
}

async function _loadSpaces(el){
    var data = await API.get('/spaces').catch(function(){ return null; });
    var list = data?.spaces || data || [];
    if(!Array.isArray(list)) list = [];
    var html = '';
    if(!list.length){
        html = '<div class="wa-empty">&#128101;<br>Keine Spaces verfuegbar.</div>';
    } else {
        list.forEach(function(s){
            var ic = s.icon || '&#128172;';
            html += '<div class="wa-item" onclick="Router.navigate(\'/spaces/'+s.id+'\')">' +
                '<div class="wa-item-avatar wa-avatar-space">'+ic+'</div>' +
                '<div class="wa-item-body">' +
                    '<div class="wa-item-row"><span class="wa-item-name">'+H.esc(s.name||'Space')+'</span></div>' +
                    '<div class="wa-item-row"><span class="wa-item-msg">'+H.esc(s.description||'').substring(0,60)+'</span>'+(s.members_count?'<span class="wa-meta">'+s.members_count+'</span>':'')+'</div>' +
                '</div></div>';
        });
    }
    el.innerHTML = html;
    _loaded['spaces'] = html;
}

async function _loadKurse(el){
    var data = await API.get('/courses/my/progress').catch(function(){ return null; });
    var list = data?.courses || data?.progress || [];
    if(!Array.isArray(list)) list = [];

    /* Fallback: alle verfuegbaren Kurse laden */
    if(!list.length){
        var all = await API.get('/courses').catch(function(){ return null; });
        list = all?.courses || [];
    }
    var html = '';
    if(!list.length){
        html = '<div class="wa-empty">&#128218;<br>Noch keine Kurse verfuegbar.</div>';
    } else {
        list.forEach(function(c){
            var pct = Math.round(c.progress_percent||c.progress_pct||0);
            html += '<div class="wa-item" onclick="Router.navigate(\'/courses/'+c.id+'\')">' +
                (c.thumbnail_url ? '<img src="'+H.esc(c.thumbnail_url)+'" class="wa-item-avatar wa-thumb">' : '<div class="wa-item-avatar wa-avatar-space">&#128218;</div>') +
                '<div class="wa-item-body">' +
                    '<div class="wa-item-row"><span class="wa-item-name">'+H.esc(c.title||'Kurs')+'</span><span class="wa-item-time">'+pct+'%</span></div>' +
                    '<div class="wa-progress"><div class="wa-progress-bar" style="width:'+pct+'%"></div></div>' +
                '</div></div>';
        });
    }
    el.innerHTML = html;
    _loaded['kurse'] = html;
}

function _loadCoach(el){
    var coachName = 'KI-Coach';
    if(typeof BubbleAgent!=='undefined' && BubbleAgent.coach?.name) coachName = BubbleAgent.coach.name;
    el.innerHTML =
        '<div class="wa-coach">' +
            '<div class="wa-coach-avatar">' +
                (typeof BubbleAgent!=='undefined'&&BubbleAgent.coach?.avatar ? '<img src="'+H.esc(BubbleAgent.coach.avatar)+'" style="width:100%;height:100%;border-radius:50%;object-fit:cover">' : '&#129302;') +
            '</div>' +
            '<div class="wa-coach-name">'+H.esc(coachName)+'</div>' +
            '<div class="wa-coach-sub">Frag mich alles!</div>' +
            '<div class="wa-coach-chips" id="wa-coach-chips">' +
                '<button class="wa-chip" data-r="/chat">&#128172; Chat starten</button>' +
                '<button class="wa-chip" data-r="/courses">&#128218; Meine Kurse</button>' +
                '<button class="wa-chip" data-r="/feed">&#128101; Community</button>' +
            '</div>' +
            '<div class="wa-coach-input">' +
                '<input id="wa-coach-msg" placeholder="Nachricht an '+H.esc(coachName)+'..." autocomplete="off">' +
                '<button id="wa-coach-send">&#10148;</button>' +
            '</div>' +
        '</div>';
    document.getElementById('wa-coach-send')?.addEventListener('click', function(){ _sendCoach(); });
    document.getElementById('wa-coach-msg')?.addEventListener('keydown', function(e){ if(e.key==='Enter') _sendCoach(); });
    document.getElementById('wa-coach-chips')?.addEventListener('click', function(e){
        var btn = e.target.closest('.wa-chip');
        if(btn && btn.dataset.r) Router.navigate(btn.dataset.r);
    });
}

function _sendCoach(){
    var inp = document.getElementById('wa-coach-msg');
    var msg = inp?.value?.trim();
    if(!msg) return;
    /* Nachricht in SessionStorage speichern, dann zu /chat navigieren */
    try{ sessionStorage.setItem('gl_coach_msg', msg); }catch(_){}
    Router.navigate('/chat');
}

function _waSearch(){
    /* Placeholder — spaeter Suchoverlay */
    Toast?.info?.('Suche kommt bald!');
}

function _timeAgo(d){
    if(!d) return '';
    var diff = (Date.now() - new Date(d).getTime()) / 1000;
    if(diff<60) return 'jetzt';
    if(diff<3600) return Math.floor(diff/60)+'m';
    if(diff<86400) return Math.floor(diff/3600)+'h';
    if(diff<604800) return Math.floor(diff/86400)+'d';
    return new Date(d).toLocaleDateString('de-DE',{day:'2-digit',month:'short'});
}

/* ── CSS ──────────────────────────────────── */

function _injectCSS(){
    if(document.getElementById('wa-hub-css')) return;
    var s = document.createElement('style'); s.id = 'wa-hub-css';
    s.textContent = [
        '.wa-hub{display:flex;flex-direction:column;height:calc(100vh - 56px);height:calc(100dvh - 56px);overflow:hidden;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}',
        '.wa-header{padding:16px 16px 10px;flex-shrink:0}',
        '.dark .wa-header{background:rgba(10,15,25,.6)}body:not(.dark) .wa-header{background:#f8fafc}',
        '.wa-header-top{display:flex;justify-content:space-between;align-items:center;margin-bottom:12px}',
        '.wa-header-greet{font-size:22px;font-weight:700}.dark .wa-header-greet{color:#fff}body:not(.dark) .wa-header-greet{color:#1e293b}',
        '.wa-icon-btn{background:none;border:none;font-size:20px;cursor:pointer;padding:6px;border-radius:50%}.dark .wa-icon-btn{color:#8696a0}body:not(.dark) .wa-icon-btn{color:#64748b}',
        '.wa-search{display:flex;align-items:center;gap:10px;padding:10px 14px;border-radius:22px;cursor:pointer}',
        '.dark .wa-search{background:rgba(255,255,255,.06)}body:not(.dark) .wa-search{background:#fff;border:1px solid #e2e8f0}',
        '.wa-search-icon{font-size:16px;opacity:.5}.wa-search-text{font-size:14px;opacity:.4}',
        '.wa-tabs{display:flex;flex-shrink:0;border-bottom:1px solid rgba(255,255,255,.06);overflow-x:auto;-webkit-overflow-scrolling:touch}',
        'body:not(.dark) .wa-tabs{border-color:#e2e8f0}',
        '.wa-tab{flex:1;padding:12px 8px;font-size:13px;font-weight:600;border:none;background:none;cursor:pointer;border-bottom:3px solid transparent;white-space:nowrap;transition:all .2s}',
        '.dark .wa-tab{color:#8696a0}body:not(.dark) .wa-tab{color:#64748b}',
        '.wa-tab-active{border-bottom-color:#25D366}.dark .wa-tab-active{color:#25D366}body:not(.dark) .wa-tab-active{color:#16a34a}',
        '.wa-content{flex:1;overflow-y:auto;-webkit-overflow-scrolling:touch}',
        '.wa-item{display:flex;align-items:center;gap:14px;padding:14px 16px;cursor:pointer;transition:background .15s}',
        '.dark .wa-item:active{background:rgba(255,255,255,.04)}body:not(.dark) .wa-item:active{background:#f1f5f9}',
        '.dark .wa-item+.wa-item{border-top:1px solid rgba(255,255,255,.04)}body:not(.dark) .wa-item+.wa-item{border-top:1px solid #f1f5f9}',
        '.wa-item-avatar{width:50px;height:50px;border-radius:50%;object-fit:cover;flex-shrink:0}',
        '.wa-avatar-placeholder{display:flex;align-items:center;justify-content:center;font-size:20px;font-weight:700;text-transform:uppercase}',
        '.dark .wa-avatar-placeholder{background:rgba(37,211,102,.15);color:#25D366}body:not(.dark) .wa-avatar-placeholder{background:#dcfce7;color:#16a34a}',
        '.wa-avatar-space{display:flex;align-items:center;justify-content:center;font-size:22px;border-radius:14px}',
        '.dark .wa-avatar-space{background:rgba(255,255,255,.06)}body:not(.dark) .wa-avatar-space{background:#f1f5f9}',
        '.wa-thumb{border-radius:10px;object-fit:cover}',
        '.wa-item-body{flex:1;min-width:0}',
        '.wa-item-row{display:flex;justify-content:space-between;align-items:center;gap:8px}',
        '.wa-item-row+.wa-item-row{margin-top:4px}',
        '.wa-item-name{font-size:16px;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.dark .wa-item-name{color:#e9edef}body:not(.dark) .wa-item-name{color:#1e293b}',
        '.wa-item-time{font-size:12px;flex-shrink:0}.dark .wa-item-time{color:#8696a0}body:not(.dark) .wa-item-time{color:#94a3b8}',
        '.wa-green{color:#25D366!important}',
        '.wa-item-msg{font-size:14px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.dark .wa-item-msg{color:#8696a0}body:not(.dark) .wa-item-msg{color:#64748b}',
        '.wa-badge{background:#25D366;color:#111;font-size:11px;font-weight:800;padding:2px 7px;border-radius:10px;flex-shrink:0}',
        '.wa-meta{font-size:12px;opacity:.5;flex-shrink:0}',
        '.wa-progress{height:4px;border-radius:2px;margin-top:6px}.dark .wa-progress{background:rgba(255,255,255,.08)}body:not(.dark) .wa-progress{background:#e2e8f0}',
        '.wa-progress-bar{height:100%;border-radius:2px;background:#25D366;transition:width .3s}',
        '.wa-empty{text-align:center;padding:60px 20px;font-size:16px;line-height:1.8;opacity:.5}',
        '.wa-link{color:#25D366;text-decoration:none;font-weight:600}',
        '.wa-coach{display:flex;flex-direction:column;align-items:center;padding:40px 20px 20px;text-align:center}',
        '.wa-coach-avatar{width:80px;height:80px;border-radius:50%;font-size:40px;display:flex;align-items:center;justify-content:center;margin-bottom:16px}',
        '.dark .wa-coach-avatar{background:rgba(37,211,102,.15)}body:not(.dark) .wa-coach-avatar{background:#dcfce7}',
        '.wa-coach-name{font-size:20px;font-weight:700;margin-bottom:4px}.dark .wa-coach-name{color:#e9edef}',
        '.wa-coach-sub{font-size:14px;opacity:.5;margin-bottom:20px}',
        '.wa-coach-chips{display:flex;gap:8px;flex-wrap:wrap;justify-content:center;margin-bottom:24px}',
        '.wa-chip{padding:8px 16px;border-radius:20px;font-size:13px;font-weight:500;cursor:pointer;border:none;transition:all .2s}',
        '.dark .wa-chip{background:rgba(255,255,255,.06);color:#e9edef;border:1px solid rgba(255,255,255,.1)}',
        'body:not(.dark) .wa-chip{background:#fff;color:#334155;border:1px solid #e2e8f0}',
        '.wa-chip:active{transform:scale(.97)}',
        '.wa-coach-input{display:flex;gap:10px;width:100%;max-width:400px}',
        '.wa-coach-input input{flex:1;padding:12px 16px;border-radius:24px;font-size:14px;outline:none;border:none}',
        '.dark .wa-coach-input input{background:rgba(255,255,255,.06);color:#fff;border:1px solid rgba(255,255,255,.1)}',
        'body:not(.dark) .wa-coach-input input{background:#fff;color:#1e293b;border:1px solid #e2e8f0}',
        '.wa-coach-input input:focus{border-color:#25D366}',
        '.wa-coach-input button{width:44px;height:44px;border-radius:50%;border:none;font-size:18px;cursor:pointer;color:#fff;background:#25D366;flex-shrink:0}',
        '.wa-loading{display:flex;gap:6px;justify-content:center;padding:40px}.wa-loading span{width:8px;height:8px;border-radius:50%;animation:waPulse 1.2s ease-in-out infinite}',
        '.dark .wa-loading span{background:rgba(255,255,255,.2)}body:not(.dark) .wa-loading span{background:#cbd5e1}',
        '.wa-loading span:nth-child(2){animation-delay:.15s}.wa-loading span:nth-child(3){animation-delay:.3s}',
        '@keyframes waPulse{0%,60%,100%{transform:scale(1);opacity:.4}30%{transform:scale(1.3);opacity:1}}'
    ].join('\n');
    document.head.appendChild(s);
}

/* Expose for inline onclick */
window._waSearch = _waSearch;

/* Cleanup wenn man die Seite verlaesst */
var _wasHub = false;
setInterval(function(){
    var on = location.pathname === '/dashboard';
    if(!on && _wasHub){
        var fw = document.getElementById('ba-feature-wrap'); if(fw) fw.style.display='';
        var bt = document.querySelector('.bubble-toggle'); if(bt) bt.style.display='';
        var pc = document.getElementById('page-content'); if(pc) pc.style.cssText='';
    }
    _wasHub = on;
}, 300);

})();
