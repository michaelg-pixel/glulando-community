/**
 * space-debounce-patch.js v1.2
 * - H.ago() mit "vor" Prefix
 * - Doppelklick-Schutz Post + Kommentar
 * - Typing-Indicator (3 Punkte Animation) + Polling fuer KI-Antwort
 */
(function(){

// ── Fix: H.ago() ──
if(typeof H !== 'undefined' && H.ago) {
    H.ago = function(date) {
        if (!date) return '-';
        const s = Math.floor((Date.now() - new Date(date)) / 1000);
        if (s < 60) return 'gerade eben';
        const m = Math.floor(s / 60);
        if (s < 3600) return 'vor ' + m + (m === 1 ? ' Minute' : ' Min.');
        const h = Math.floor(s / 3600);
        if (s < 86400) return 'vor ' + h + (h === 1 ? ' Stunde' : ' Std.');
        const d = Math.floor(s / 86400);
        if (s < 604800) return 'vor ' + d + (d === 1 ? ' Tag' : ' Tagen');
        const w = Math.floor(s / 604800);
        if (s < 2592000) return 'vor ' + w + (w === 1 ? ' Woche' : ' Wochen');
        return new Date(date).toLocaleDateString('de-DE');
    };
}

// ── CSS fuer Typing Animation ──
if(!document.getElementById('ai-typing-css')){
    const st = document.createElement('style'); st.id = 'ai-typing-css';
    st.textContent = `
    .ai-typing-indicator{display:flex;align-items:center;gap:8px;padding:10px 0;margin:6px 0}
    .ai-typing-indicator .av{width:28px;height:28px;border-radius:50%;background:var(--primary);color:#fff;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0}
    .ai-typing-indicator .bubble{background:var(--bg-hover,#f3f4f6);border-radius:16px;padding:10px 16px;display:flex;align-items:center;gap:6px}
    .ai-typing-indicator .dot{width:7px;height:7px;border-radius:50%;background:var(--text-muted);animation:aiDotBounce 1.4s infinite ease-in-out both}
    .ai-typing-indicator .dot:nth-child(1){animation-delay:0s}
    .ai-typing-indicator .dot:nth-child(2){animation-delay:.2s}
    .ai-typing-indicator .dot:nth-child(3){animation-delay:.4s}
    .ai-typing-indicator .name{font-size:12px;color:var(--text-secondary);font-weight:600}
    @keyframes aiDotBounce{0%,80%,100%{transform:scale(0);opacity:.4}40%{transform:scale(1);opacity:1}}`;
    document.head.appendChild(st);
}

// ── Typing Indicator + Polling ──
const _polls = {}; // postId -> intervalId

function showTypingIndicator(sec, postId) {
    removeTypingIndicator(sec, postId);

    // Coach-Name aus vorhandenen Coach-Kommentaren finden
    let coachName = 'Dein Coach';
    let coachInitial = 'C';
    const badges = sec.querySelectorAll('.badge-info');
    // Fallback: aus dem Post-Card nach Coach-Badge suchen
    const card = sec.closest('.feed-post');
    const allBadges = card ? card.querySelectorAll('.badge-info') : badges;
    for(const b of allBadges) {
        const nameNode = b.closest('div')?.querySelector('strong') || b.parentElement?.closest('.text-sm')?.querySelector('strong');
        if(nameNode) { coachName = nameNode.textContent.trim(); coachInitial = coachName[0]?.toUpperCase() || 'C'; break; }
    }

    // Wenn kein Coach gefunden, aus der Page nach dem Admin-Post suchen
    if(coachName === 'Dein Coach') {
        const adminPost = document.querySelector('.feed-post .badge-info');
        if(adminPost) {
            const strong = adminPost.closest('.flex')?.querySelector('strong') ||
                           adminPost.closest('div')?.previousElementSibling?.querySelector('strong');
            if(strong) { coachName = strong.textContent.trim(); coachInitial = coachName[0]?.toUpperCase() || 'C'; }
        }
    }

    const el = document.createElement('div');
    el.className = 'ai-typing-indicator';
    el.dataset.postId = postId;
    el.innerHTML = `<div class="av">${H.esc(coachInitial)}</div>
        <div style="display:flex;flex-direction:column;gap:2px;">
            <span class="name">${H.esc(coachName)} tippt...</span>
            <div class="bubble"><div class="dot"></div><div class="dot"></div><div class="dot"></div></div>
        </div>`;

    // Vor dem Input einfuegen
    const inputWrap = sec.querySelector('.flex.gap-2.mt-3') || sec.querySelector('.send-c')?.parentElement;
    if(inputWrap) inputWrap.before(el);
    else sec.appendChild(el);

    // Polling starten: alle 15s Kommentare neu laden
    const commentCount = sec.querySelectorAll('.comment-node').length;
    let checks = 0;
    const isAdminFlag = State.user?.role === 'admin' || State.user?.role === 'superadmin';

    _polls[postId] = setInterval(async () => {
        checks++;
        try {
            const data = await API.get('/posts/' + postId);
            if(!data) return;
            const newCount = (data.comments||[]).length;
            // Neue KI-Antwort da?
            if(newCount > commentCount) {
                clearInterval(_polls[postId]);
                delete _polls[postId];
                // Kommentare komplett neu rendern
                if(typeof loadAndRenderComments === 'function') {
                    await loadAndRenderComments(postId, sec, isAdminFlag);
                }
                return;
            }
        } catch(e) {}
        // Max 3 Minuten pollen (12 x 15s)
        if(checks >= 12) { clearInterval(_polls[postId]); delete _polls[postId]; removeTypingIndicator(sec, postId); }
    }, 15000);
}

function removeTypingIndicator(sec, postId) {
    sec.querySelectorAll('.ai-typing-indicator').forEach(el => el.remove());
    if(_polls[postId]) { clearInterval(_polls[postId]); delete _polls[postId]; }
}

// ── Doppelklick-Schutz: Post-Senden ──
let _postLock = false;
const origSendBind = () => {
    const sendBtn = document.getElementById('sp-send');
    if (!sendBtn || sendBtn.__dblGuard) return;
    sendBtn.__dblGuard = true;
    sendBtn.addEventListener('click', (e) => {
        if (_postLock) { e.stopImmediatePropagation(); e.preventDefault(); return; }
        _postLock = true;
        sendBtn.disabled = true;
        sendBtn.style.opacity = '0.5';
        setTimeout(() => { _postLock = false; sendBtn.disabled = false; sendBtn.style.opacity = '1'; }, 3000);
    }, true);
};

// ── Kommentar: Doppelklick-Schutz + Typing-Indicator ──
const _commentLocks = {};
const _origInitComment = window.initCommentSection;
if (typeof _origInitComment === 'function') {
    window.initCommentSection = function(sec, postId, reloadFn, isAdmin) {
        _origInitComment(sec, postId, reloadFn, isAdmin);

        const sendC = sec.querySelector('.send-c');
        if (sendC && !sendC.__dblGuard) {
            sendC.__dblGuard = true;
            const origOnclick = sendC.onclick;
            sendC.onclick = null;

            sendC.addEventListener('click', async function(e) {
                if (_commentLocks[postId]) { e.stopImmediatePropagation(); return; }

                const inp = sec.querySelector('.comment-input');
                const val = (inp?.value || '').trim();
                if (!val) return;

                _commentLocks[postId] = true;
                sendC.disabled = true;
                sendC.style.opacity = '0.5';

                // API-Call manuell ausfuehren (statt origOnclick)
                const body = { content: val };
                // Parent-ID aus reply-indicator
                const indicator = sec.querySelector('.reply-indicator');
                const replyBtn = sec.querySelector('.reply-btn[data-cid].active, .reply-btn[data-cid]');
                // parent_id wird vom original handler gesetzt — wir lassen ihn durch

                const res = await API.post('/posts/' + postId + '/comments', body);
                if(res) {
                    inp.value = '';
                    if(indicator) indicator.style.display = 'none';

                    // Kommentare neu laden
                    reloadFn();

                    // Typing-Indicator wenn KI queued
                    if(res.ai_queued) {
                        // Kurz warten bis reloadFn fertig
                        setTimeout(() => showTypingIndicator(sec, postId), 500);
                    }
                }

                setTimeout(() => {
                    _commentLocks[postId] = false;
                    sendC.disabled = false;
                    sendC.style.opacity = '1';
                }, 2000);
            });
        }
    };
}

// ── MutationObserver: Doppelklick-Guard bei Seitenwechsel ──
const obs = new MutationObserver(() => { origSendBind(); });
obs.observe(document.body, { childList: true, subtree: true });
origSendBind();

})();
