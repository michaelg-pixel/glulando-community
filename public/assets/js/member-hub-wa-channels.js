/**
 * member-hub-wa-channels.js — Unified Channels (Spaces + Chats)
 * Overrides _loadChats in member-hub-wa.js
 * Spaces + DMs + Gruppen als WhatsApp-Style Kanal-Liste
 * Renames Spaces tab to Feed
 * 20260324-v002
 */
(function(){
if(typeof Router==='undefined') return;

var _patched = false;

function _init(){
    _patched = false;
    var poll = setInterval(function(){
        if(_patched) return;
        var tabs = document.getElementById('wa-tabs');
        if(!tabs) return;
        _patched = true;
        clearInterval(poll);
        _renameTabs(tabs);
        _patchTabClick(tabs);
        /* Override initial chats load */
        if(document.querySelector('.wa-tab-active[data-tab="chats"]')){
            _loadChannels();
        }
    }, 150);
}

_init();

/* Re-init on SPA nav back to /dashboard */
var _lastP = '';
setInterval(function(){
    var p = location.pathname;
    if(p === '/dashboard' && _lastP !== '/dashboard') _init();
    _lastP = p;
}, 300);

/* Rename Spaces→Feed since Spaces are now in Chats */
function _renameTabs(tabs){
    var btns = tabs.querySelectorAll('.wa-tab');
    btns.forEach(function(b){
        if(b.dataset.tab === 'spaces'){
            b.dataset.tab = 'feed';
            b.innerHTML = '&#128240; Feed';
        }
    });
}

function _patchTabClick(tabs){
    if(tabs.dataset.chPatch) return;
    tabs.dataset.chPatch = '1';
    tabs.addEventListener('click', function(e){
        var btn = e.target.closest('.wa-tab');
        if(!btn) return;
        if(btn.dataset.tab === 'chats'){
            setTimeout(_loadChannels, 10);
        } else if(btn.dataset.tab === 'feed'){
            setTimeout(_loadFeed, 10);
        }
    });
}

/* ── Unified Channels ─────────────────────── */

async function _loadChannels(){
    var el = document.getElementById('wa-content');
    if(!el) return;
    el.innerHTML = '<div class="wa-loading"><span></span><span></span><span></span></div>';

    var data = await API.get('/hub/channels').catch(function(){ return null; });
    var channels = data?.channels || [];

    if(!channels.length){
        el.innerHTML = '<div class="wa-empty">&#128172;<br>Noch keine Kanaele.<br><small>Tritt einem Space bei oder starte einen Chat!</small></div>';
        return;
    }

    var html = '';
    channels.forEach(function(ch){
        var isSpace = ch.channel_type === 'space';
        var isDM = ch.type === 'dm';
        var route = isSpace ? '/spaces/' + ch.id : '/messages/' + ch.id;

        /* Avatar */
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

        /* Name + badge */
        var name = ch.name || (isDM ? 'Chat' : 'Kanal');
        var badge = '';
        if(isSpace) badge = '<span class="wa-ch-badge wa-ch-space">Space</span>';
        else if(ch.type === 'group') badge = '<span class="wa-ch-badge wa-ch-group">Gruppe</span>';

        /* Preview */
        var preview = '';
        if(ch.last_message){
            var sender = ch.last_sender ? ch.last_sender.split(' ')[0] + ': ' : '';
            preview = sender + (ch.last_message || '').substring(0, 50);
        } else {
            preview = isSpace ? (ch.description||'').substring(0,50) || 'Noch keine Beitraege' : 'Noch keine Nachrichten';
        }

        var time = ch.last_message_at ? _timeAgo(ch.last_message_at) : '';
        var unread = parseInt(ch.unread_count) || 0;

        html += '<div class="wa-item wa-channel" data-route="'+route+'" data-type="'+ch.channel_type+'" data-id="'+ch.id+'">' +
            avatar +
            '<div class="wa-item-body">' +
                '<div class="wa-item-row">' +
                    '<span class="wa-item-name">'+H.esc(name)+' '+badge+'</span>' +
                    '<span class="wa-item-time'+(unread?' wa-green':'')+'">'+time+'</span>' +
                '</div>' +
                '<div class="wa-item-row">' +
                    '<span class="wa-item-msg">'+H.esc(preview)+'</span>' +
                    (unread ? '<span class="wa-badge">'+unread+'</span>' : '') +
                '</div>' +
            '</div>' +
        '</div>';
    });

    el.innerHTML = html;
    _injectCSS();
    _bindClicks(el);
}

/* ── Feed Tab (replaces old Spaces tab) ───── */

async function _loadFeed(el){
    el = el || document.getElementById('wa-content');
    if(!el) return;
    el.innerHTML = '<div class="wa-loading"><span></span><span></span><span></span></div>';

    var data = await API.get('/feed?page=1&limit=15').catch(function(){ return null; });
    var posts = data?.posts || [];

    if(!posts.length){
        el.innerHTML = '<div class="wa-empty">&#128240;<br>Noch keine Beitraege im Feed.</div>';
        return;
    }

    var html = '';
    posts.forEach(function(p){
        var author = p.author?.name || '?';
        var initial = author.charAt(0).toUpperCase();
        var time = p.created_at ? _timeAgo(p.created_at) : '';
        var preview = (p.content || '').substring(0, 80);
        var comments = p.comments_count || 0;
        var likes = p.likes_count || 0;

        html += '<div class="wa-item" onclick="Router.navigate(\'/posts/'+p.id+'\')">' +
            '<div class="wa-item-avatar wa-avatar-placeholder">'+initial+'</div>' +
            '<div class="wa-item-body">' +
                '<div class="wa-item-row">' +
                    '<span class="wa-item-name">'+H.esc(author)+'</span>' +
                    '<span class="wa-item-time">'+time+'</span>' +
                '</div>' +
                '<div class="wa-item-row">' +
                    '<span class="wa-item-msg">'+H.esc(preview)+'</span>' +
                '</div>' +
                (comments || likes ? '<div class="wa-item-row" style="margin-top:2px">' +
                    '<span class="wa-feed-stats">' +
                        (likes ? '&#10084; '+likes+' ' : '') +
                        (comments ? '&#128172; '+comments : '') +
                    '</span>' +
                '</div>' : '') +
            '</div>' +
        '</div>';
    });

    el.innerHTML = html;
}

/* ── Helpers ──────────────────────────────── */

function _bindClicks(el){
    el.querySelectorAll('.wa-channel').forEach(function(item){
        item.onclick = function(){
            if(item.dataset.type === 'space'){
                API.post('/hub/space-seen/' + item.dataset.id).catch(function(){});
            }
            Router.navigate(item.dataset.route);
        };
    });
}

function _timeAgo(d){
    if(!d) return '';
    var diff = (Date.now() - new Date(d).getTime()) / 1000;
    if(diff < 60) return 'jetzt';
    if(diff < 3600) return Math.floor(diff/60)+'m';
    if(diff < 86400) return Math.floor(diff/3600)+'h';
    if(diff < 604800) return Math.floor(diff/86400)+'d';
    return new Date(d).toLocaleDateString('de-DE',{day:'2-digit',month:'short'});
}

function _injectCSS(){
    if(document.getElementById('wa-ch-css')) return;
    var s = document.createElement('style'); s.id = 'wa-ch-css';
    s.textContent = [
        '.wa-ch-badge{font-size:10px;font-weight:600;padding:1px 6px;border-radius:8px;margin-left:4px;vertical-align:middle}',
        '.dark .wa-ch-space{background:rgba(99,102,241,.15);color:#818cf8}',
        'body:not(.dark) .wa-ch-space{background:#eef2ff;color:#6366f1}',
        '.dark .wa-ch-group{background:rgba(37,211,102,.12);color:#25D366}',
        'body:not(.dark) .wa-ch-group{background:#dcfce7;color:#16a34a}',
        '.wa-feed-stats{font-size:11px;opacity:.45}'
    ].join('\n');
    document.head.appendChild(s);
}

})();
