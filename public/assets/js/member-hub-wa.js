/**
 * member-hub-wa.js — WhatsApp-Style Hub fuer /dashboard
 * v2.0: Unified Channels (Spaces + Chats) im Chats-Tab
 *       Spaces-Tab → Feed-Tab
 * 20260324-v002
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
        _loadTab(_tab);
    });

    var fw = document.getElementById('ba-feature-wrap'); if(fw) fw.style.display='none';
    var bt = document.querySelector('.bubble-toggle'); if(bt) bt.style.display='none';

    _loadTab('chats');
}, { auth: true });

/* ── Tab Loader ─────────────────────────── */

async function _loadTab(tab){
    var el = document.getElementById('wa-content');
    if(!el) return;
    if(_loaded[tab]) { el.innerHTML = _loaded[tab]; _bindChannelClicks(el); return; }
    el.innerHTML = '<div class="wa-loading"><span></span><span></span><span></span></div>';

    if(tab==='chats') await _loadChannels(el);
    else if(tab==='feed') await _loadFeed(el);
    else if(tab==='kurse') await _loadKurse(el);
    else if(tab==='coach') _loadCoach(el);
}

/* ── Unified Channels: Spaces + DMs + Gruppen ── */

async function _loadChannels(el){
    var data = await API.get('/hub/channels').catch(function(){ return null; });
    var channels = data?.channels || [];

    if(!channels.length){
        var html = '<div class="wa-empty">&#128172;<br>Noch keine Kanaele.<br><small>Tritt einem Space bei oder starte einen Chat!</small></div>';
        el.innerHTML = html;
        _loaded['chats'] = html;
        return;
    }

    var html = '';
    channels.forEach(function(ch){
        var isSpace = ch.channel_type === 'space';
        var isDM = ch.type === 'dm';
        var route = isSpace ? '/spaces/' + ch.id : '/messages/' + ch.id;

        var avatar;
        if(isDM && ch.partner_avatar){
            avatar = '<img src="'+H.esc(ch.partner_avatar)+'" class="wa-item-avatar">';
        } else if(isSpace && ch.image_url){
            avatar = '<img src="'+H.esc(ch.image_url)+'" class="wa-item-avatar">';
        } else {
            var ic = ch.icon || (isSpace ? '&#128101;' : isDM ? '&#128100;' : '&#128101;');
            var cls = isSpace ? 'wa-avatar-space' : 'wa-avatar-placeholder';
            avatar = '<div class="wa-item-avatar '+cls+'">'+ic+'</div>';
        }

        var cname = ch.name || (isDM ? 'Chat' : 'Kanal');
        var badge = '';
        if(isSpace) badge = '<span class="wa-ch-badge wa-ch-space">Space</span>';
        else if(ch.type === 'group') badge = '<span class="wa-ch-badge wa-ch-group">Gruppe</span>';

        var preview = '';
        if(ch.last_message){
            var sender = ch.last_sender ? ch.last_sender.split(' ')[0] + ': ' : '';
            preview = sender + (ch.last_message || '').substring(0, 50);
        } else {
            preview = isSpace ? (ch.description||'').substring(0,50) || 'Noch keine Beitraege' : 'Noch keine Nachrichten';
        }

        var time = ch.last_message_at ? _timeAgo(ch.last_message_at) : '';
        var unread = parseInt(ch.unread_count) || 0;

        html += '<div class="wa-item wa-channel" data-route="'+route+'" data-type="'+(ch.channel_type||'')+'" data-id="'+ch.id+'">' +
            avatar +
            '<div class="wa-item-body">' +
                '<div class="wa-item-row"><span class="wa-item-name">'+H.esc(cname)+' '+badge+'</span><span class="wa-item-time'+(unread?' wa-green':'')+'">'+time+'</span></div>' +
                '<div class="wa-item-row"><span class="wa-item-msg">'+H.esc(preview)+'</span>'+(unread?'<span class="wa-badge">'+unread+'</span>':'')+'</div>' +
            '</div></div>';
    });

    el.innerHTML = html;
    _loaded['chats'] = html;
    _bindChannelClicks(el);
}

function _bindChannelClicks(el){
    el.querySelectorAll('.wa-channel').forEach(function(item){
        if(item.dataset.bound) return;
        item.dataset.bound = '1';
        item.onclick = function(){
            if(item.dataset.type === 'space'){
                API.post('/hub/space-seen/' + item.dataset.id).catch(function(){});
            }
            Router.navigate(item.dataset.route);
        };
    });
}

/* ── Feed (ehemals Spaces-Tab) ────────────── */

async function _loadFeed(el){
    var data = await API.get('/feed?page=1&limit=15').catch(function(){ return null; });
    var posts = data?.posts || [];

    if(!posts.length){
        var html = '<div class="wa-empty">&#128240;<br>Noch keine Beitraege im Feed.</div>';
        el.innerHTML = html; _loaded['feed'] = html; return;
    }

    var html = '';
    posts.forEach(function(p){
        var author = p.author?.name || '?';
        var initial = author.charAt(0).toUpperCase();
        var time = p.created_at ? _timeAgo(p.created_at) : '';
        var preview = (p.content || '').substring(0, 80);
        var comments = p.comments_count || 0;
        var likes = p.likes_count || 0;
        var stats = '';
        if(likes || comments) stats = '<div class="wa-item-row" style="margin-top:2px"><span class="wa-feed-stats">'+(likes?'&#10084; '+likes+' ':'')+(comments?'&#128172; '+comments:'')+'</span></div>';

        html += '<div class="wa-item" onclick="Router.navigate(\'/posts/'+p.id+'\')">' +
            '<div class="wa-item-avatar wa-avatar-placeholder">'+initial+'</div>' +
            '<div class="wa-item-body">' +
                '<div class="wa-item-row"><span class="wa-item-name">'+H.esc(author)+'</span><span class="wa-item-time">'+time+'</span></div>' +
                '<div class="wa-item-row"><span class="wa-item-msg">'+H.esc(preview)+'</span></div>' +
                stats +
            '</div></div>';
    });

    el.innerHTML = html;
    _loaded['feed'] = html;
}

/* ── Kurse ────────────────────────────────── */

async function _loadKurse(el){
    var data = await API.get('/courses/my/progress').catch(function(){ return null; });
    var list = data?.courses || data?.progress || [];
    if(!Array.isArray(list)) list = [];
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
    el.innerHTML = html; _loaded['kurse'] = html;
}

/* ── Coach ────────────────────────────────── */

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
    try{ sessionStorage.setItem('gl_coach_msg', msg); }catch(_){}
    Router.navigate('/chat');
}

function _waSearch(){ Toast?.info?.('Suche kommt bald!'); }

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
