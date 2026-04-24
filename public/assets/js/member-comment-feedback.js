/**
 * glulando — Comment Feedback Patch v1.1
 * v1.1: Korrekte DOM-Selektoren an Glulando-Markup angepasst:
 *       - .comment-node Container
 *       - data-author-id >= 900000 = Fake-Member (virtuelle UID)
 *       - Comment-ID aus data-comment-id oder data-id
 * v1.0: Initial mit Pattern-Matching (zu unscharf)
 *
 * Zeigt 👎 nur unter Fake-Experten-Kommentaren.
 * Backend validiert Berechtigung (nur Post/Parent-Author darf voten).
 * Max 300 Zeilen.
 */
(function () {
    'use strict';

    const BTN_CLASS = 'cf-down-btn';
    const DONE_CLASS = 'cf-downvoted';
    const FAKE_UID_THRESHOLD = 900000;

    function isFakeComment(el) {
        if (!el || !el.dataset) return false;
        const aid = parseInt(el.dataset.authorId || el.dataset.userId || '0', 10);
        return aid >= FAKE_UID_THRESHOLD;
    }

    function getCommentId(el) {
        let cur = el;
        for (let i = 0; i < 4 && cur; i++) {
            const id = cur.dataset?.commentId || cur.dataset?.id || cur.dataset?.cid;
            if (id && /^\d+$/.test(String(id))) return parseInt(id, 10);
            cur = cur.parentElement;
        }
        return null;
    }

    function getToken() {
        return (typeof State !== 'undefined' && State?.token) || localStorage.getItem('token') || '';
    }

    async function submitFeedback(commentId, reason) {
        try {
            const res = await fetch(`/api/comments/${commentId}/feedback`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': 'Bearer ' + getToken(),
                },
                body: JSON.stringify({ vote: 'down', reason: reason || null }),
            });
            const data = await res.json();
            if (!res.ok) {
                const msg = data?.message || data?.error || 'Fehler beim Speichern.';
                if (window.Toast?.error) Toast.error(msg); else alert(msg);
                return false;
            }
            if (window.Toast?.success) Toast.success('Danke fürs Feedback!');
            return true;
        } catch (e) {
            console.error('[CommentFeedback]', e);
            if (window.Toast?.error) Toast.error('Netzwerkfehler.');
            return false;
        }
    }

    function makeButton(commentId) {
        const btn = document.createElement('button');
        btn.className = BTN_CLASS;
        btn.type = 'button';
        btn.title = 'Antwort nicht hilfreich';
        btn.setAttribute('aria-label', 'Antwort als nicht hilfreich markieren');
        btn.innerHTML = '👎 Nicht hilfreich';
        btn.style.cssText = [
            'display:inline-flex',
            'align-items:center',
            'gap:4px',
            'background:transparent',
            'border:1px solid var(--border, #e5e5e5)',
            'color:var(--text-muted, #888)',
            'border-radius:14px',
            'padding:4px 10px',
            'margin-top:6px',
            'font-size:12px',
            'line-height:1',
            'min-height:28px',
            'cursor:pointer',
            'opacity:0.7',
            'transition:opacity .15s, background .15s, color .15s',
        ].join(';');

        btn.addEventListener('mouseenter', () => { if (!btn.classList.contains(DONE_CLASS)) btn.style.opacity = '1'; });
        btn.addEventListener('mouseleave', () => { if (!btn.classList.contains(DONE_CLASS)) btn.style.opacity = '0.7'; });

        btn.addEventListener('click', async (e) => {
            e.preventDefault();
            e.stopPropagation();
            if (btn.disabled || btn.classList.contains(DONE_CLASS)) return;

            const reason = window.prompt(
                'Was war das Problem? (optional, z.B. "falsche Info", "zu lang", "nicht hilfreich")',
                ''
            );
            // User hat ESC gedrueckt -> Abbruch
            if (reason === null) return;

            btn.disabled = true;
            btn.innerHTML = '⏳ Sende...';
            const ok = await submitFeedback(commentId, reason.trim() || null);
            if (ok) {
                btn.classList.add(DONE_CLASS);
                btn.style.opacity = '1';
                btn.style.background = 'var(--danger-bg, #fee2e2)';
                btn.style.borderColor = 'var(--danger, #dc2626)';
                btn.style.color = 'var(--danger, #dc2626)';
                btn.innerHTML = '👎 Danke fürs Feedback';
            } else {
                btn.disabled = false;
                btn.innerHTML = '👎 Nicht hilfreich';
            }
        });

        return btn;
    }

    function findActionBar(commentEl) {
        return commentEl.querySelector(
            '.comment-actions, .comment-footer, .comment-meta, [data-comment-actions]'
        ) || commentEl;
    }

    function injectButton(commentEl) {
        if (!commentEl || commentEl.querySelector(`.${BTN_CLASS}`)) return;
        if (!isFakeComment(commentEl)) return;

        const commentId = getCommentId(commentEl);
        if (!commentId) return;

        // Bereits geflaggt?
        if (commentEl.dataset.cfChecked === '1') return;
        commentEl.dataset.cfChecked = '1';

        const bar = findActionBar(commentEl);
        bar.appendChild(makeButton(commentId));
    }

    function scanRoot(root) {
        if (!root || !root.querySelectorAll) return;
        const nodes = root.querySelectorAll('.comment-node');
        nodes.forEach(injectButton);
    }

    function init() {
        scanRoot(document.body);
        const obs = new MutationObserver((muts) => {
            for (const m of muts) {
                m.addedNodes?.forEach((n) => {
                    if (n.nodeType !== 1) return;
                    if (n.classList?.contains('comment-node')) injectButton(n);
                    else scanRoot(n);
                });
            }
        });
        obs.observe(document.body, { childList: true, subtree: true });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
