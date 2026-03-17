/**
 * space-debounce-patch.js v1.0
 * Doppelklick-Schutz fuer Posts + Kommentare
 * + "KI antwortet gleich..." Hinweis nach Kommentar
 */
(function(){

// ── Doppelklick-Schutz: Posten-Button ──
const origPageSpaceFeed = window.PageSpaceFeed;
if (!origPageSpaceFeed) return;

const _origBind = window.PageSpaceFeed;
let _postLock = false;
let _commentLocks = {};

// Monkey-patch: Nach Render den Send-Button absichern
const origFunc = window.PageSpaceFeed;
window.PageSpaceFeed = async function(params, el) {
    await origFunc(params, el);

    // Post-Button Debounce
    const sendBtn = document.getElementById('sp-send');
    if (sendBtn && !sendBtn.__debounced) {
        sendBtn.__debounced = true;
        const origClick = sendBtn.onclick;
        sendBtn.onclick = null;

        sendBtn.addEventListener('click', async (e) => {
            if (_postLock) return;
            _postLock = true;
            sendBtn.disabled = true;
            sendBtn.style.opacity = '0.5';

            const inp = document.getElementById('sp-input');
            const txt = (inp?.value || '').trim();
            if (!txt && !window.__spaceMediaUrl && !window.__spaceVideoUrl) {
                _postLock = false;
                sendBtn.disabled = false;
                sendBtn.style.opacity = '1';
                return;
            }

            const body = { content: txt, space_id: parseInt(window.__spaceId) };
            if (window.__spaceVideoUrl) { body.media_url = window.__spaceVideoUrl; body.media_type = 'video'; }
            else if (window.__spaceMediaUrl) { body.image_url = window.__spaceMediaUrl; body.media_type = 'image'; }

            try {
                const r = await API.post('/posts', body);
                if (r) {
                    Toast.success('Gepostet!');
                    inp.value = '';
                    inp.style.height = '38px';
                    window.__spaceMediaUrl = null;
                    window.__spaceVideoUrl = null;
                    const mp = document.getElementById('sp-media-preview');
                    const vp = document.getElementById('sp-video-preview');
                    if (mp) mp.style.display = 'none';
                    if (vp) vp.style.display = 'none';

                    // Feed neu laden
                    const sid = window.__spaceId;
                    const d = await API.get('/spaces/' + sid + '/feed');
                    if (d) {
                        const feed = document.getElementById('sp-feed');
                        if (feed && typeof renderFeed !== 'undefined') {
                            // renderFeed ist in member-spaces.js IIFE gekapselt, daher reloadFeed nutzen
                        }
                    }
                    // Fallback: Seite neu laden
                    Router.navigate('/spaces/' + sid);
                }
            } catch (err) {
                console.error('Post error:', err);
            }

            // 3s Cooldown
            setTimeout(() => {
                _postLock = false;
                sendBtn.disabled = false;
                sendBtn.style.opacity = '1';
            }, 3000);
        });
    }
};

// ── Kommentar-Senden absichern + KI-Hinweis ──
const origInitComment = window.initCommentSection;
if (typeof initCommentSection === 'function') {
    const _origInit = initCommentSection;
    window.initCommentSection = function(sec, postId, reloadFn, isAdmin) {
        _origInit(sec, postId, reloadFn, isAdmin);

        // Send-Button Debounce
        const sendC = sec.querySelector('.send-c');
        if (sendC && !sendC.__debounced) {
            sendC.__debounced = true;
            const origHandler = sendC.onclick;
            sendC.onclick = null;

            sendC.addEventListener('click', async () => {
                if (_commentLocks[postId]) return;
                _commentLocks[postId] = true;
                sendC.disabled = true;
                sendC.style.opacity = '0.5';

                const inp = sec.querySelector('.comment-input');
                const val = (inp?.value || '').trim();
                if (!val) {
                    _commentLocks[postId] = false;
                    sendC.disabled = false;
                    sendC.style.opacity = '1';
                    return;
                }

                const body = { content: val };
                const indicator = sec.querySelector('.reply-indicator');
                // parent_id handling
                const replyBtn = sec.querySelector('.reply-btn[data-cid].active');

                const res = await API.post('/posts/' + postId + '/comments', body);
                if (res) {
                    inp.value = '';
                    if (indicator) indicator.style.display = 'none';

                    // KI-Hinweis anzeigen wenn ai_queued
                    if (res.ai_queued) {
                        showAiHint(sec);
                    }

                    reloadFn();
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

function showAiHint(sec) {
    const existing = sec.querySelector('.ai-hint');
    if (existing) existing.remove();

    const hint = document.createElement('div');
    hint.className = 'ai-hint';
    hint.style.cssText = 'padding:8px 12px;margin:8px 0;background:rgba(99,102,241,.08);border:1px solid rgba(99,102,241,.2);border-radius:8px;font-size:13px;color:var(--primary);display:flex;align-items:center;gap:6px;animation:fadeIn .3s ease';
    hint.innerHTML = '<span style="font-size:16px">&#x1F916;</span> KI-Coach antwortet gleich...';
    sec.appendChild(hint);

    // Nach 3 Min entfernen
    setTimeout(() => hint.remove(), 180000);
}

})();
