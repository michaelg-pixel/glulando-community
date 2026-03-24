/**
 * member-hub-wa.js — WhatsApp-Style Hub fuer /dashboard
 * v2.1: Fallback — nutzt /spaces + /chat-rooms statt /hub/channels
 * 20260324-v003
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
            '</div>' +
            '<div class="wa-tabs" id="wa-tabs">' +
                '<button class="wa-tab wa-tab-active" data-tab="chats">&#128172; Chats</button>' +
                '<button class="wa-tab" data-tab="feed">&#128240; Feed</button>' +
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
        _loaded[_tab] = null;
        _loadTab(_tab);
    });

    var fw = document.getElementById('ba-feature-wrap'); if(fw) fw.style.display='none';
    var bt = document.querySelector('.bubble-toggle'); if(bt) bt.style.display='none';
    _loadTab('chats');
}, { auth: true });

async function _loadTab(tab){
    var el = document.getElementById('wa-content');
    if(!el) return;
    if(_loaded[tab]) { el.innerHTML = _loaded[tab]; _bind(el); return; }
    el.innerHTML = '<div class="wa-loading"><span></span><span></span><span></span></div>';
    if(tab==='chats') await _loadChannels(el);
    else if(tab==='feed') await _loadFeed(el);
    else if(tab==='kurse') await _loadKurse(el);
    else if(tab==='coach') _loadCoach(el);
}

/* ── Unified Channels: /spaces + /chat-rooms parallel ── */
async function _loadChannels(el){
    var results = await Promise.all([
        API.get('/spaces').catch(function(){ return null; }),
        API.get('/chat-rooms').catch(function(){ return null; })
    ]);

    var spaces = results[0]?.spaces || [];
    var rooms = results[1]?.rooms || [];
    var items = [];

    spaces.forEach(function(s){
        items.push({
            id: s.id, type: 'space', name: s.name || 'Space',
            icon: s.icon || '&#128101;', image: s.image_url,
            desc: s.description || '', members: s.member_count || s.post_count || 0,
            last: null, time: null, unread: 0,
            route: '/spaces/' + s.id
        });
    });

    rooms.forEach(function(r){
        var name = r.type === 'dm' ? (r.partner?.name || 'Chat') : (r.emoji || r.avatar_emoji || '') + ' ' + (r.name || 'Gruppe');
        items.push({
            id: r.id, type: r.type === 'dm' ? 'dm' : 'group',
            name: name.trim(), icon: null,
            image: r.type === 'dm' ? r.partner?.avatar_url : null,
            desc: '', members: r.member_count || 0,
            last: r.last_message || null,
            sender: r.last_sender ? r.last_sender.split(' ')[0] : null,
            time: r.last_message_at, unread: r.unread || 0,
            route: '/messages/' + r.id
        });
    });

    /* Sort: items with last activity first */
    items.sort(function(a, b){
        var at = a.time ? new Date(a.time).getTime() : 0;
        var bt = b.time ? new Date(b.time).getTime() : 0;
        return bt - at;
    });

    if(!items.length){
        var h = '<div class="wa-empty">&#128172;<br>Noch keine Kanaele.<br><small>Spaces und Chats erscheinen hier</small></div>';
        el.innerHTML = h; _loaded['chats'] = h; return;
    }

    var html = '';
    items.forEach(function(ch){
        var avatar;
        if(ch.image){
            avatar = '<img src="'+H.esc(ch.image)+'" class="wa-item-avatar">';
        } else if(ch.icon){
            var cls = ch.type === 'space' ? 'wa-avatar-space' : 'wa-avatar-placeholder';
            avatar = '<div class="wa-item-avatar '+cls+'">'+ch.icon+'</div>';
        } else {
            var letter = (ch.name || '?').charAt(0).toUpperCase();
            avatar = '<div class="wa-item-avatar wa-avatar-placeholder">'+letter+'</div>';
        }

        var badge = '';
        if(ch.type==='space') badge = '<span class="wa-ch-badge wa-ch-space">Space</span>';
        else if(ch.type==='group') badge = '<span class="wa-ch-badge wa-ch-group">Gruppe</span>';

        var preview = '';
        if(ch.last){
            preview = (ch.sender ? ch.sender + ': ' : '') + ch.last.substring(0,50);
        } else if(ch.type==='space'){
            preview = ch.desc.substring(0,50) || 'Beitraege ansehen';
        } else {
            preview = 'Noch keine Nachrichten';
        }

        var time = ch.time ? _timeAgo(ch.time) : '';
        var unread = ch.unread || 0;

        html += '<div class="wa-item wa-channel" data-route="'+ch.route+'">' +
            avatar +
            '<div class="wa-item-body">' +
                '<div class="wa-item-row"><span class="wa-item-name">'+H.esc(ch.name)+' '+badge+'</span><span class="wa-item-time'+(unread?' wa-green':'')+'">'+time+'</span></div>' +
                '<div class="wa-item-row"><span class="wa-item-msg">'+H.esc(preview)+'</span>'+(unread?'<span class="wa-badge">'+unread+'</span>':'')+'</div>' +
            '</div></div>';
    });

    el.innerHTML = html;
    _loaded['chats'] = html;
    _bind(el);
}

function _bind(el){
    el.querySelectorAll('.wa-channel').forEach(function(item){
        if(item.dataset.b) return; item.dataset.b='1';
        item.onclick = function(){ Router.navigate(item.dataset.route); };
    });
}

async function _loadFeed(el){
    var data = await API.get('/feed?page=1&limit=15').catch(function(){ return null; });
    var posts = data?.posts || [];
    if(!posts.length){
        var h = '<div class="wa-empty">&#128240;<br>Noch keine Beitraege.</div>';
        el.innerHTML = h; _loaded['feed'] = h; return;
    }
    var html = '';
    posts.forEach(function(p){
        var a = p.author?.name || '?', i = a.charAt(0).toUpperCase();
        var t = p.created_at ? _timeAgo(p.created_at) : '';
        var pr = (p.content||'').substring(0,80);
        var c = p.comments_count||0, l = p.likes_count||0;
        html += '<div class="wa-item" onclick="Router.navigate(\'/posts/'+p.id+'\')">' +
            '<div class="wa-item-avatar wa-avatar-placeholder">'+i+'</div>' +
            '<div class="wa-item-body">' +
                '<div class="wa-item-row"><span class="wa-item-name">'+H.esc(a)+'</span><span class="wa-item-time">'+t+'</span></div>' +
                '<div class="wa-item-row"><span class="wa-item-msg">'+H.esc(pr)+'</span></div>' +
                (l||c?'<div class="wa-item-row" style="margin-top:2px"><span class="wa-feed-stats">'+(l?'&#10084; '+l+' ':'')+(c?'&#128172; '+c:'')+'</span></div>':'') +
            '</div></div>';
    });
    el.innerHTML = html; _loaded['feed'] = html;
}

async function _loadKurse(el){
    var data = await API.get('/courses/my/progress').catch(function(){ return null; });
    var list = data?.courses || data?.progress || [];
    if(!Array.isArray(list)) list = [];
    if(!list.length){ var all = await API.get('/courses').catch(function(){return null;}); list = all?.courses || []; }
    if(!list.length){ el.innerHTML = '<div class="wa-empty">&#128218;<br>Keine Kurse.</div>'; return; }
    var html = '';
    list.forEach(function(c){
        var p = Math.round(c.progress_percent||c.progress_pct||0);
        html += '<div class="wa-item" onclick="Router.navigate(\'/courses/'+c.id+'\')">' +
            (c.thumbnail_url?'<img src="'+H.esc(c.thumbnail_url)+'" class="wa-item-avatar wa-thumb">':'<div class="wa-item-avatar wa-avatar-space">&#128218;</div>') +
            '<div class="wa-item-body"><div class="wa-item-row"><span class="wa-item-name">'+H.esc(c.title||'Kurs')+'</span><span class="wa-item-time">'+p+'%</span></div>' +
            '<div class="wa-progress"><div class="wa-progress-bar" style="width:'+p+'%"></div></div></div></div>';
    });
    el.innerHTML = html; _loaded['kurse'] = html;
}

function _loadCoach(el){
    var cn = 'KI-Coach';
    if(typeof BubbleAgent!=='undefined'&&BubbleAgent.coach?.name) cn = BubbleAgent.coach.name;
    el.innerHTML =
        '<div class="wa-coach">' +
            '<div class="wa-coach-avatar">'+(typeof BubbleAgent!=='undefined'&&BubbleAgent.coach?.avatar?'<img src="'+H.esc(BubbleAgent.coach.avatar)+'" style="width:100%;height:100%;border-radius:50%;object-fit:cover">':'&#129302;')+'</div>' +
            '<div class="wa-coach-name">'+H.esc(cn)+'</div>' +
            '<div class="wa-coach-sub">Frag mich alles!</div>' +
            '<div class="wa-coach-chips" id="wa-coach-chips">' +
                '<button class="wa-chip" data-r="/chat">&#128172; Chat starten</button>' +
                '<button class="wa-chip" data-r="/courses">&#128218; Kurse</button>' +
                '<button class="wa-chip" data-r="/feed">&#128101; Community</button>' +
            '</div>' +
            '<div class="wa-coach-input"><input id="wa-coach-msg" placeholder="Nachricht..." autocomplete="off"><button id="wa-coach-send">&#10148;</button></div>' +
        '</div>';
    document.getElementById('wa-coach-send')?.addEventListener('click', function(){ _sendCoach(); });
    document.getElementById('wa-coach-msg')?.addEventListener('keydown', function(e){ if(e.key==='Enter') _sendCoach(); });
    document.getElementById('wa-coach-chips')?.addEventListener('click', function(e){
        var btn = e.target.closest('.wa-chip');
        if(btn&&btn.dataset.r) Router.navigate(btn.dataset.r);
    });
}

function _sendCoach(){ var inp=document.getElementById('wa-coach-msg'),msg=inp?.value?.trim(); if(!msg)return; try{sessionStorage.setItem('gl_coach_msg',msg);}catch(_){} Router.navigate('/chat'); }
function _waSearch(){ Toast?.info?.('Suche kommt bald!'); }
function _timeAgo(d){ if(!d)return''; var x=(Date.now()-new Date(d).getTime())/1000; if(x<60)return'jetzt'; if(x<3600)return Math.floor(x/60)+'m'; if(x<86400)return Math.floor(x/3600)+'h'; if(x<604800)return Math.floor(x/86400)+'d'; return new Date(d).toLocaleDateString('de-DE',{day:'2-digit',month:'short'}); }

function _injectCSS(){
    if(document.getElementById('wa-hub-css')) return;
    var s = document.createElement('style'); s.id = 'wa-hub-css';
    s.textContent = [
        '.wa-hub{display:flex;flex-direction:column;height:calc(100vh - 56px);height:calc(100dvh - 56px);overflow:hidden;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}',
        '.wa-header{padding:16px 16px 10px;flex-shrink:0}',
        '.dark .wa-header{background:rgba(10,15,25,.6)}body:not(.dark) .wa-header{background:#f8fafc}',
        '.wa-header-top{display:flex;justify-content:space-between;align-items:center}',
        '.wa-header-greet{font-size:22px;font-weight:700}.dark .wa-header-greet{color:#fff}body:not(.dark) .wa-header-greet{color:#1e293b}',
        '.wa-icon-btn{background:none;border:none;font-size:20px;cursor:pointer;padding:6px;border-radius:50%}.dark .wa-icon-btn{color:#8696a0}body:not(.dark) .wa-icon-btn{color:#64748b}',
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
        '.wa-progress{height:4px;border-radius:2px;margin-top:6px}.dark .wa-progress{background:rgba(255,255,255,.08)}body:not(.dark) .wa-progress{background:#e2e8f0}',
        '.wa-progress-bar{height:100%;border-radius:2px;background:#25D366;transition:width .3s}',
        '.wa-empty{text-align:center;padding:60px 20px;font-size:16px;line-height:1.8;opacity:.5}',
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
        '@keyframes waPulse{0%,60%,100%{transform:scale(1);opacity:.4}30%{transform:scale(1.3);opacity:1}}',
        '.wa-ch-badge{font-size:10px;font-weight:600;padding:1px 6px;border-radius:8px;margin-left:4px;vertical-align:middle}',
        '.dark .wa-ch-space{background:rgba(99,102,241,.15);color:#818cf8}body:not(.dark) .wa-ch-space{background:#eef2ff;color:#6366f1}',
        '.dark .wa-ch-group{background:rgba(37,211,102,.12);color:#25D366}body:not(.dark) .wa-ch-group{background:#dcfce7;color:#16a34a}',
        '.wa-feed-stats{font-size:11px;opacity:.45}'
    ].join('\n');
    document.head.appendChild(s);
}

window._waSearch = _waSearch;
var _wasHub = false;
setInterval(function(){ var on = location.pathname==='/dashboard'; if(!on&&_wasHub){ var fw=document.getElementById('ba-feature-wrap');if(fw)fw.style.display=''; var bt=document.querySelector('.bubble-toggle');if(bt)bt.style.display=''; } _wasHub=on; },300);

})();
