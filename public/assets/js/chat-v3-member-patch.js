/**
 * chat-v3-member-patch.js v1.0 — Delete Messages + Action Chips
 * 1. Eigene Nachrichten per Tap loeschen
 * 2. ##ACTIONS## aus KI-Antworten als klickbare Buttons rendern
 * 3. Credits-Low Banner wenn balance <= 5
 */
(function(){
if(typeof Router==='undefined') return;

/* ── CSS ──────────────────────────────────────────────── */
var css = document.createElement('style');
css.textContent = [
'.cv3-del{position:absolute;top:4px;right:4px;background:rgba(0,0,0,.5);color:#fff;border:0;border-radius:50%;width:22px;height:22px;font-size:11px;cursor:pointer;display:none;align-items:center;justify-content:center;line-height:1;z-index:2}',
'.cb.u:hover .cv3-del,.cb.u:active .cv3-del{display:flex}',
'.cb.u{position:relative}',
'.cv3-act{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}',
'.cv3-act button{padding:7px 16px;border-radius:18px;font-size:12px;font-weight:600;cursor:pointer;border:1px solid var(--primary);background:transparent;color:var(--primary);transition:.15s}',
'.cv3-act button:hover{background:var(--primary);color:#fff}',
'.cv3-act button[data-nav]{border-color:#10b981;color:#10b981}',
'.cv3-act button[data-nav]:hover{background:#10b981;color:#fff}',
'.cv3-low{padding:8px 14px;margin:0 12px 6px;border-radius:10px;font-size:13px;display:flex;align-items:center;justify-content:space-between;background:rgba(239,68,68,.1);color:var(--danger,#ef4444);flex-shrink:0}',
'.cv3-low a{color:var(--primary);font-weight:600;text-decoration:none;font-size:13px}',
'@media(max-width:640px){.cv3-del{display:flex;opacity:.5}}'
].join('\n');
document.head.appendChild(css);

/* ── ACTIONS Parser — ##ACTIONS##[...]##ACTIONS## ─────── */
function extractActions(text) {
    var chips = '', clean = text;
    var re = /##ACTIONS##\s*(\[[\s\S]*?\])\s*##ACTIONS##/g;
    clean = clean.replace(re, function(_, json) {
        try {
            var arr = JSON.parse(json);
            if (!Array.isArray(arr) || !arr.length) return '';
            chips = '<div class="cv3-act">' + arr.map(function(a) {
                if (a.action === 'navigate') {
                    return '<button data-nav="' + H.esc(a.target || '/') + '">' + H.esc(a.label || 'Weiter') + '</button>';
                }
                return '<button data-msg="' + H.esc(a.target || a.label || '') + '">' + H.esc(a.label || 'Weiter') + '</button>';
            }).join('') + '</div>';
            return '';
        } catch (e) { return ''; }
    });
    return { text: clean.trim(), chips: chips };
}

/* ── Override PageChatV3 nach Laden ───────────────────── */
var _wait = setInterval(function() {
    if (typeof PageChatV3 === 'undefined') return;
    clearInterval(_wait);

    // Override addAi im naechsten /chat Route-Call
    var _origAdd = Router.routes['/chat'];
    if (!_origAdd) return;

    var origHandler = _origAdd.handler;
    _origAdd.handler = async function(p, el) {
        await origHandler(p, el);

        var M = document.getElementById('cv3m');
        if (!M) return;

        // Credits-Banner pruefen
        showCreditBanner(el);

        // Delete-Buttons auf bestehende User-Bubbles
        addDeleteButtons(M);

        // MutationObserver fuer neue Messages
        var obs = new MutationObserver(function(muts) {
            muts.forEach(function(mut) {
                mut.addedNodes.forEach(function(n) {
                    if (!n.classList) return;
                    // User-Bubble: Delete-Button
                    if (n.classList.contains('u') && n.classList.contains('cb')) {
                        addDelBtn(n);
                    }
                    // AI-Bubble: Actions parsen
                    if (n.classList.contains('a') && n.classList.contains('cb')) {
                        parseActionsInBubble(n);
                    }
                });
            });
        });
        obs.observe(M, { childList: true });
    };
}(), 100);

/* ── Delete Button auf User-Bubbles ───────────────────── */
function addDeleteButtons(container) {
    container.querySelectorAll('.cb.u').forEach(addDelBtn);
}

function addDelBtn(bubble) {
    if (bubble.querySelector('.cv3-del')) return;
    var msgId = bubble.dataset?.msgId;
    var btn = document.createElement('button');
    btn.className = 'cv3-del';
    btn.innerHTML = '&#10005;';
    btn.title = 'Nachricht loeschen';
    btn.addEventListener('click', async function(e) {
        e.stopPropagation();
        if (!confirm('Nachricht loeschen?')) return;
        if (msgId) {
            await API.del('/chat/messages/' + msgId);
        }
        // Auch naechste AI-Antwort loeschen (Paar)
        var next = bubble.nextElementSibling;
        if (next && next.classList.contains('a') && next.dataset?.msgId) {
            await API.del('/chat/messages/' + next.dataset.msgId);
            next.remove();
        }
        bubble.remove();
        Toast.success('Geloescht');
    });
    bubble.appendChild(btn);
}

/* ── Actions aus AI-Bubbles parsen ────────────────────── */
function parseActionsInBubble(bubble) {
    var ct = bubble.querySelector('.ct');
    if (!ct) return;
    var raw = ct.innerHTML;
    if (raw.indexOf('##ACTIONS##') === -1) return;
    var result = extractActions(raw.replace(/<br\s*\/?>/g, '\n').replace(/<[^>]+>/g, ''));
    // Re-render nur den Text-Teil
    ct.innerHTML = renderMarkdown(result.text);
    if (result.chips) {
        ct.insertAdjacentHTML('beforeend', result.chips);
        bindActionButtons(ct);
    }
}

function bindActionButtons(container) {
    container.querySelectorAll('.cv3-act button').forEach(function(btn) {
        if (btn._b) return; btn._b = true;
        btn.addEventListener('click', function() {
            if (btn.dataset.nav) {
                Router.navigate(btn.dataset.nav);
            } else if (btn.dataset.msg) {
                // Finde die send-Funktion von chat-v3
                var input = document.getElementById('cv3i');
                var sendBtn = document.getElementById('cv3s');
                if (input && sendBtn) {
                    input.value = btn.dataset.msg;
                    sendBtn.click();
                }
            }
        });
    });
}

/* ── Credit-Low Banner ────────────────────────────────── */
async function showCreditBanner(el) {
    try {
        var r = await API.get('/credits/balance');
        if (!r || r.balance > 5) return;
        var wrap = el.querySelector('.cv3');
        if (!wrap) return;
        var msgs = document.getElementById('cv3m');
        if (!msgs) return;
        var banner = document.createElement('div');
        banner.className = 'cv3-low';
        banner.innerHTML = r.balance <= 0
            ? '<span>&#9888; Keine Credits mehr!</span><a href="/credits" data-link>Jetzt aufladen</a>'
            : '<span>&#9888; Nur noch ' + r.balance + ' Credits</span><a href="/credits" data-link>Aufladen</a>';
        wrap.insertBefore(banner, msgs);
    } catch (e) {}
}

/* ── History-Rendering patchen: data-msg-id setzen ────── */
var _waitH = setInterval(function() {
    if (typeof PageChatV3 === 'undefined') return;
    clearInterval(_waitH);

    // Patch: history messages brauchen msg-id fuer Delete
    var origRoute = Router.routes['/chat'];
    if (!origRoute) return;
    var _handler2 = origRoute.handler;

    origRoute.handler = async function(p, el) {
        await _handler2(p, el);
        // Nach loadH(): IDs aus data-Attributen lesen
        patchHistoryIds(el);
    };
}, 200);

function patchHistoryIds(el) {
    // Die History wird via loadH() geladen
    // Wir muessen die message IDs aus der API-Response in die Bubbles setzen
    // Dafuer patchen wir die loadH-Funktion indirekt via API response caching
    // Einfachster Ansatz: History nochmal laden und IDs zuweisen
    API.get('/chat/history?agent=coach&limit=50').then(function(h) {
        if (!h || !h.messages) return;
        var M = document.getElementById('cv3m');
        if (!M) return;
        var bubbles = M.querySelectorAll('.cb');
        var msgIdx = 0;
        h.messages.forEach(function(m) {
            if (m.content && m.content.startsWith('[SYSTEM-NUDGE]')) return;
            if (msgIdx < bubbles.length) {
                bubbles[msgIdx].dataset.msgId = m.id;
                if (m.role === 'user') addDelBtn(bubbles[msgIdx]);
                if (m.role === 'assistant') parseActionsInBubble(bubbles[msgIdx]);
                msgIdx++;
            }
        });
    });
}

console.log('[ChatPatch] v1.0 — Delete + Actions + Credit-Low');
})();
