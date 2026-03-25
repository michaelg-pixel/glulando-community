/**
 * space-debounce-patch.js v1.4
 * v1.4: FIX — Typing max 3 Min, duplicate-Kommentare kein Typing,
 *       Countdown-Text statt endlos tippt, cleanup bei Seiten-Wechsel
 * v1.3: FIX — Kein eigener API-Call mehr! Nur noch Typing-Indicator
 */
(function(){

if(!document.getElementById('ai-typing-css')){
    var st = document.createElement('style'); st.id = 'ai-typing-css';
    st.textContent = '.ai-typing-indicator{display:flex;align-items:center;gap:8px;padding:10px 0;margin:6px 0}.ai-typing-indicator .av{width:28px;height:28px;border-radius:50%;background:var(--primary);color:#fff;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0}.ai-typing-indicator .bubble{background:var(--bg-hover,#f3f4f6);border-radius:16px;padding:10px 16px;display:flex;align-items:center;gap:6px}.ai-typing-indicator .dot{width:7px;height:7px;border-radius:50%;background:var(--text-muted);animation:aiDotBounce 1.4s infinite ease-in-out both}.ai-typing-indicator .dot:nth-child(1){animation-delay:0s}.ai-typing-indicator .dot:nth-child(2){animation-delay:.2s}.ai-typing-indicator .dot:nth-child(3){animation-delay:.4s}.ai-typing-indicator .name{font-size:12px;color:var(--text-secondary);font-weight:600}@keyframes aiDotBounce{0%,80%,100%{transform:scale(0);opacity:.4}40%{transform:scale(1);opacity:1}}';
    document.head.appendChild(st);
}

var _polls = {};
/* v1.4: Max 12 Polls a 15s = 3 Min (Queue delay 2 Min + Processing) */
var MAX_POLLS = 12;
var POLL_INTERVAL = 15000;

function showTypingIndicator(postId) {
    var sec = document.getElementById('comments-' + postId);
    if (!sec) return;
    removeTypingIndicator(postId);

    var coachName = 'Coach';
    var coachInitial = 'C';
    var card = sec.closest('.feed-post') || sec.closest('.wfc-card') || sec.closest('.cf-card');
    if (card) {
        var badge = card.querySelector('.badge-info,.wfc-badge,.cf-card-badge');
        if (badge) {
            var nameEl = badge.closest('div')?.querySelector('strong') || badge.closest('.font-semibold') || badge.closest('.wfc-name') || badge.closest('.cf-card-author');
            if (nameEl) { coachName = nameEl.textContent.replace(/Coach/g,'').trim() || coachName; coachInitial = coachName[0]?.toUpperCase() || 'C'; }
        }
    }

    var el = document.createElement('div');
    el.className = 'ai-typing-indicator';
    el.dataset.postId = postId;
    el.innerHTML = '<div class="av">' + (typeof H !== 'undefined' ? H.esc(coachInitial) : coachInitial) + '</div><div style="display:flex;flex-direction:column;gap:2px"><span class="name ai-typing-name">' + (typeof H !== 'undefined' ? H.esc(coachName) : coachName) + ' antwortet gleich...</span><div class="bubble"><div class="dot"></div><div class="dot"></div><div class="dot"></div></div></div>';

    var inputWrap = sec.querySelector('.flex.gap-2.mt-3') || sec.querySelector('.send-c')?.parentElement;
    if (inputWrap) inputWrap.before(el);
    else sec.appendChild(el);

    var commentCount = sec.querySelectorAll('.comment-node').length;
    var checks = 0;
    var isAdminFlag = typeof State !== 'undefined' && (State.user?.role === 'admin' || State.user?.role === 'superadmin');

    _polls[postId] = setInterval(async function() {
        checks++;
        /* v1.4: Abbruch wenn Seite gewechselt */
        if (!document.getElementById('comments-' + postId)) {
            clearInterval(_polls[postId]); delete _polls[postId]; return;
        }
        try {
            var data = await API.get('/posts/' + postId);
            if (!data) { removeTypingIndicator(postId); return; }
            var newCount = (data.comments || []).length;
            if (newCount > commentCount) {
                clearInterval(_polls[postId]); delete _polls[postId];
                if (typeof loadAndRenderComments === 'function') {
                    await loadAndRenderComments(postId, sec, isAdminFlag);
                }
                return;
            }
        } catch(e) {}
        /* v1.4: Max-Timeout — dann graceful entfernen */
        if (checks >= MAX_POLLS) {
            clearInterval(_polls[postId]); delete _polls[postId];
            removeTypingIndicator(postId);
        }
    }, POLL_INTERVAL);
}

function removeTypingIndicator(postId) {
    document.querySelectorAll('.ai-typing-indicator[data-post-id="' + postId + '"]').forEach(function(el) { el.remove(); });
    if (_polls[postId]) { clearInterval(_polls[postId]); delete _polls[postId]; }
}

/* v1.4: Cleanup alle Typing-Indicators bei Seitenwechsel */
function cleanupAll() {
    Object.keys(_polls).forEach(function(pid) {
        clearInterval(_polls[pid]); delete _polls[pid];
    });
    document.querySelectorAll('.ai-typing-indicator').forEach(function(el) { el.remove(); });
}
/* Route-Wechsel erkennen */
var _lastPath = location.pathname;
setInterval(function() {
    if (location.pathname !== _lastPath) { _lastPath = location.pathname; cleanupAll(); }
}, 500);

if (typeof API !== 'undefined' && API.post) {
    var _origApiPost = API.post.bind(API);
    API.post = async function(url) {
        var result = await _origApiPost.apply(API, arguments);
        if (result && result.ai_queued && !result.duplicate) {
            var match = url.match(/\/posts\/(\d+)\/comments/);
            if (match) {
                var pid = match[1];
                setTimeout(function() { showTypingIndicator(pid); }, 600);
            }
        }
        return result;
    };
}

var _postLock = false;
function guardSpaceSend() {
    var sendBtn = document.getElementById('sp-send');
    if (!sendBtn || sendBtn.__dblGuard) return;
    sendBtn.__dblGuard = true;
    sendBtn.addEventListener('click', function(e) {
        if (_postLock) { e.stopImmediatePropagation(); e.preventDefault(); return; }
        _postLock = true; sendBtn.disabled = true; sendBtn.style.opacity = '0.5';
        setTimeout(function() { _postLock = false; sendBtn.disabled = false; sendBtn.style.opacity = '1'; }, 3000);
    }, true);
}

var obs = new MutationObserver(function() { guardSpaceSend(); });
obs.observe(document.body, { childList: true, subtree: true });
guardSpaceSend();

})();
