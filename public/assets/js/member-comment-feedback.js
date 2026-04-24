/**
 * glulando — Comment Feedback Patch v1.0
 * Task 4 (Minimal): Daumen-runter unter Fake-Experten-Kommentaren.
 *
 * - Scannt Feed/Post-Detail via MutationObserver
 * - Zeigt 👎 nur unter Fake-Experten-Kommentaren (Marker: data-fake-member="1"
 *   ODER Klasse .is-fake-expert ODER Badge-Text "KI-Community-Assistent")
 * - Nur Post-Autor / Parent-Comment-Autor darf voten (Backend validiert)
 * - Nach Klick: Button disabled, Toast, optionaler Grund
 * - Mobil-optimiert (40px touch-target)
 *
 * Max 300 Zeilen.
 */
(function () {
    'use strict';

    const BTN_CLASS = 'cf-down-btn';
    const DONE_CLASS = 'cf-downvoted';
    const MARKER_SELECTORS = [
        '[data-fake-member="1"]',
        '.is-fake-expert',
    ];
    const BADGE_PATTERNS = [
        /KI-Community-Assistent/i,
        /🤖\s*KI/i,
    ];

    function isFakeCommentEl(el) {
        if (!el) return false;
        for (const sel of MARKER_SELECTORS) {
            if (el.matches?.(sel) || el.querySelector?.(sel)) return true;
        }
        const text = (el.textContent || '').slice(0, 200);
        return BADGE_PATTERNS.some(rx => rx.test(text));
    }

    function getCommentId(el) {
        // Suche data-comment-id oder data-id im Element oder Eltern
        let cur = el;
        for (let i = 0; i < 5 && cur; i++) {
            const id = cur.dataset?.commentId || cur.dataset?.id;
            if (id && /^\d+$/.test(id)) return parseInt(id, 10);
            cur = cur.parentElement;
        }
        return null;
    }

    async function submitFeedback(commentId, reason) {
        try {
            const res = await fetch(`/api/comments/${commentId}/feedback`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': 'Bearer ' + (localStorage.getItem('token') || ''),
                },
                body: JSON.stringify({ vote: 'down', reason: reason || null }),
            });
            const data = await res.json();
            if (!res.ok) {
                const msg = data?.message || data?.error || 'Fehler beim Speichern.';
                if (window.Toast?.error) Toast.error(msg);
                else alert(msg);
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

    function askReason() {
        return new Promise((resolve) => {
            // Minimales Prompt — kann spaeter durch Modal ersetzt werden
            const r = window.prompt('Was ist das Problem mit der Antwort? (optional)', '');
            resolve(r === null ? null : (r.trim() || null));
        });
    }

    function makeButton(commentId) {
        const btn = document.createElement('button');
        btn.className = BTN_CLASS;
        btn.type = 'button';
        btn.title = 'Antwort nicht hilfreich';
        btn.setAttribute('aria-label', 'Antwort als nicht hilfreich markieren');
        btn.innerHTML = '👎';
        btn.style.cssText = [
            'background:transparent',
            'border:1px solid var(--border, #e5e5e5)',
            'border-radius:14px',
            'padding:4px 10px',
            'margin-left:8px',
            'font-size:13px',
            'line-height:1',
            'min-height:28px',
            'cursor:pointer',
            'opacity:0.6',
            'transition:opacity .15s, background .15s',
        ].join(';');
        btn.addEventListener('mouseenter', () => { btn.style.opacity = '1'; });
        btn.addEventListener('mouseleave', () => {
            if (!btn.classList.contains(DONE_CLASS)) btn.style.opacity = '0.6';
        });
        btn.addEventListener('click', async (e) => {
            e.preventDefault();
            e.stopPropagation();
            if (btn.disabled || btn.classList.contains(DONE_CLASS)) return;
            btn.disabled = true;
            const reason = await askReason();
            // User hat Dialog abgebrochen
            if (reason === null && arguments[0] !== undefined) { btn.disabled = false; return; }
            const ok = await submitFeedback(commentId, reason);
            if (ok) {
                btn.classList.add(DONE_CLASS);
                btn.style.opacity = '1';
                btn.style.background = 'var(--danger-bg, #fee)';
                btn.style.borderColor = 'var(--danger, #dc2626)';
                btn.innerHTML = '👎 Danke';
            } else {
                btn.disabled = false;
            }
        });
        return btn;
    }

    function findActionBar(commentEl) {
        // Typische Bereiche wo "Antworten"-Button sitzt
        return commentEl.querySelector('.comment-actions, .comment-footer, .post-actions, [data-comment-actions]')
            || commentEl;
    }

    function injectButton(commentEl) {
        if (!commentEl || commentEl.querySelector(`.${BTN_CLASS}`)) return;
        if (!isFakeCommentEl(commentEl)) return;
        const commentId = getCommentId(commentEl);
        if (!commentId) return;
        const bar = findActionBar(commentEl);
        bar.appendChild(makeButton(commentId));
    }

    function scanRoot(root) {
        if (!root || !root.querySelectorAll) return;
        const candidates = root.querySelectorAll(
            '.comment, .comment-item, [data-comment-id], article[data-id]'
        );
        candidates.forEach(injectButton);
    }

    // Initial scan
    function init() {
        scanRoot(document.body);
        const obs = new MutationObserver((muts) => {
            for (const m of muts) {
                m.addedNodes?.forEach((n) => {
                    if (n.nodeType === 1) scanRoot(n);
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
