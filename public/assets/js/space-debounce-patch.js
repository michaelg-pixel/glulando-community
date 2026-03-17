/**
 * space-debounce-patch.js v1.1
 * - Fix H.ago() → "vor X Min." statt "X Min."
 * - Doppelklick-Schutz Post + Kommentar
 * - KI-Hinweis: "Coach antwortet mit KI-Unterstuetzung"
 */
(function(){

// ── Fix: H.ago() mit "vor" Prefix ──
if(typeof H !== 'undefined' && H.ago) {
    H.ago = function(date) {
        if (!date) return '-';
        const s = Math.floor((Date.now() - new Date(date)) / 1000);
        if (s < 0) return 'gerade eben';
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

// ── Doppelklick-Schutz: Post-Senden ──
let _postLock = false;
const origSendBind = () => {
    const sendBtn = document.getElementById('sp-send');
    if (!sendBtn || sendBtn.__dblGuard) return;
    sendBtn.__dblGuard = true;
    sendBtn.addEventListener('click', () => {
        if (_postLock) return;
        _postLock = true;
        sendBtn.disabled = true;
        sendBtn.style.opacity = '0.5';
        setTimeout(() => { _postLock = false; sendBtn.disabled = false; sendBtn.style.opacity = '1'; }, 3000);
    }, true);  // capture phase: runs before the existing handler
};

// ── Doppelklick-Schutz + KI-Hinweis: Kommentare ──
const _commentLocks = {};
const origInitComment = window.initCommentSection;
if (typeof origInitComment === 'function') {
    window.initCommentSection = function(sec, postId, reloadFn, isAdminFlag) {
        origInitComment(sec, postId, reloadFn, isAdminFlag);

        const sendC = sec.querySelector('.send-c');
        if (sendC && !sendC.__dblGuard) {
            sendC.__dblGuard = true;

            // Wrap: after click disable briefly + show KI hint
            const origClickHandler = sendC.onclick;
            sendC.onclick = null;

            sendC.addEventListener('click', async function(e) {
                if (_commentLocks[postId]) { e.stopImmediatePropagation(); return; }

                const inp = sec.querySelector('.comment-input');
                const val = (inp?.value || '').trim();
                if (!val) return;

                _commentLocks[postId] = true;
                sendC.disabled = true;
                sendC.style.opacity = '0.5';

                // Original handler via reloadFn — let it pass through
                // The original onclick was replaced, so we call it
                if (origClickHandler) await origClickHandler.call(sendC, e);

                // Detect AI reply queued — check if post author is admin
                const postCard = sec.closest('.feed-post');
                showCoachHint(sec, postCard);

                setTimeout(() => {
                    _commentLocks[postId] = false;
                    sendC.disabled = false;
                    sendC.style.opacity = '1';
                }, 2000);
            });
        }
    };
}

function showCoachHint(sec, postCard) {
    // Get admin/coach name from the post's author if available
    let coachName = '';
    const authorEl = postCard?.querySelector('.badge-info');
    if (authorEl) {
        // Post is from coach — no AI hint needed (coach's own post)
    }
    // Find coach name from any coach comment in this section
    const coachComment = sec.querySelector('.badge-info');
    const nameEl = coachComment?.closest('.flex')?.querySelector('[style*="font-weight"]');
    coachName = nameEl?.textContent?.trim() || '';

    // Remove old hint
    sec.querySelectorAll('.ai-hint').forEach(h => h.remove());

    const hint = document.createElement('div');
    hint.className = 'ai-hint';
    hint.style.cssText = 'padding:8px 12px;margin:8px 0;background:rgba(99,102,241,.06);border:1px solid rgba(99,102,241,.15);border-radius:8px;font-size:12px;color:var(--text-secondary);display:flex;align-items:center;gap:6px;animation:fadeIn .3s ease';

    const name = coachName || 'Dein Coach';
    hint.innerHTML = '<span style="font-size:14px;">&#x1F4AC;</span> ' + H.esc(name) + ' antwortet mit KI-Unterst\u00FCtzung...';

    sec.appendChild(hint);
    setTimeout(() => { if(hint.parentNode) hint.remove(); }, 180000);
}

// ── MutationObserver: Doppelklick-Guard bei Seitenwechsel ──
const obs = new MutationObserver(() => { origSendBind(); });
obs.observe(document.body, { childList: true, subtree: true });
origSendBind();

})();
