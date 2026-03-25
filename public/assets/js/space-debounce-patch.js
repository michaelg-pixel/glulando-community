/**
 * space-debounce-patch.js v1.3
 * v1.3: FIX — Kein eigener API-Call mehr! Nur noch Typing-Indicator
 *       Hook via API.post Monkey-Patch statt initCommentSection Override
 *       Behebt doppelte Kommentare (2 Click-Handler = 2 API-Calls)
 * v1.2: Typing-Indicator + Polling
 */
(function(){

// ── CSS fuer Typing Animation ──
if(!document.getElementById('ai-typing-css')){
    var st = document.createElement('style'); st.id = 'ai-typing-css';
    st.textContent = '.ai-typing-indicator{display:flex;align-items:center;gap:8px;padding:10px 0;margin:6px 0}.ai-typing-indicator .av{width:28px;height:28px;border-radius:50%;background:var(--primary);color:#fff;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0}.ai-typing-indicator .bubble{background:var(--bg-hover,#f3f4f6);border-radius:16px;padding:10px 16px;display:flex;align-items:center;gap:6px}.ai-typing-indicator .dot{width:7px;height:7px;border-radius:50%;background:var(--text-muted);animation:aiDotBounce 1.4s infinite ease-in-out both}.ai-typing-indicator .dot:nth-child(1){animation-delay:0s}.ai-typing-indicator .dot:nth-child(2){animation-delay:.2s}.ai-typing-indicator .dot:nth-child(3){animation-delay:.4s}.ai-typing-indicator .name{font-size:12px;color:var(--text-secondary);font-weight:600}@keyframes aiDotBounce{0%,80%,100%{transform:scale(0);opacity:.4}40%{transform:scale(1);opacity:1}}';
    document.head.appendChild(st);
}

// ── Typing Indicator ──
var _polls = {};

function showTypingIndicator(postId) {
    var sec = document.getElementById('comments-' + postId);
    if (!sec) return;
    removeTypingIndicator(postId);

    var coachName = 'Dein Coach';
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
    el.innerHTML = '<div class="av">' + (typeof H !== 'undefined' ? H.esc(coachInitial) : coachInitial) + '</div><div style="display:flex;flex-direction:column;gap:2px"><span class="name">' + (typeof H !== 'undefined' ? H.esc(coachName) : coachName) + ' tippt...</span><div class="bubble"><div class="dot"></div><div class="dot"></div><div class="dot"></div></div></div>';

    var inputWrap = sec.querySelector('.flex.gap-2.mt-3') || sec.querySelector('.send-c')?.parentElement;
    if (inputWrap) inputWrap.before(el);
    else sec.appendChild(el);

    // Polling: alle 15s pruefen ob KI geantwortet hat, max 2 Min
    var commentCount = sec.querySelectorAll('.comment-node').length;
    var checks = 0;
    var isAdminFlag = typeof State !== 'undefined' && (State.user?.role === 'admin' || State.user?.role === 'superadmin');

    _polls[postId] = setInterval(async function() {
        checks++;
        try {
            var data = await API.get('/posts/' + postId);
            if (!data) return;
            var newCount = (data.comments || []).length;
            if (newCount > commentCount) {
                clearInterval(_polls[postId]); delete _polls[postId];
                if (typeof loadAndRenderComments === 'function') {
                    await loadAndRenderComments(postId, sec, isAdminFlag);
                }
                return;
            }
        } catch(e) {}
        // Max 2 Minuten (8 x 15s)
        if (checks >= 8) { clearInterval(_polls[postId]); delete _polls[postId]; removeTypingIndicator(postId); }
    }, 15000);
}

function removeTypingIndicator(postId) {
    document.querySelectorAll('.ai-typing-indicator[data-post-id="' + postId + '"]').forEach(function(el) { el.remove(); });
    if (_polls[postId]) { clearInterval(_polls[postId]); delete _polls[postId]; }
}

// ── Monkey-Patch API.post um ai_queued abzufangen ──
// Kein Override von initCommentSection mehr — nur Response-Hook
if (typeof API !== 'undefined' && API.post) {
    var _origApiPost = API.post.bind(API);
    API.post = async function(url) {
        var result = await _origApiPost.apply(API, arguments);
        // Kommentar-Erstellung abfangen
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

// ── Doppelklick-Schutz: Space-Post-Senden ──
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
