/**
 * member-reaction-quickpick.js v1.1
 * Schnell-Reaktion: Hover (Desktop) + Long-Press (Mobile) auf Reaktionsbereich
 * Fix: Picker an document.body gehängt (nicht Button-Child) → keine Overflow-Clipping-Probleme
 */
(function () {
'use strict';

var REACTIONS = { heart: '❤️', fire: '🔥', bulb: '💡', clap: '👏', target: '🎯' };
var REACTION_KEYS = Object.keys(REACTIONS);
var PICKER_ID = 'gl-qp-picker';
var _pickerFor = null;

function removePicker() {
    var old = document.getElementById(PICKER_ID);
    if (old) old.remove();
    _pickerFor = null;
}

function showPicker(btn, postId) {
    removePicker();
    _pickerFor = postId;

    var picker = document.createElement('div');
    picker.id = PICKER_ID;

    var rect = btn.getBoundingClientRect();
    picker.style.cssText = [
        'position:fixed',
        'bottom:' + (window.innerHeight - rect.top + 8) + 'px',
        'left:' + Math.max(8, Math.min(rect.left - 10, window.innerWidth - 260)) + 'px',
        'display:flex;gap:2px',
        'background:var(--bg-card,#1e2d3d)',
        'border:1px solid var(--border)',
        'border-radius:40px',
        'padding:7px 10px',
        'box-shadow:0 4px 20px rgba(0,0,0,.25)',
        'z-index:9500'
    ].join(';');

    /* Shortcut-Label */
    var hint = document.createElement('div');
    hint.style.cssText = 'position:absolute;top:-20px;left:50%;transform:translateX(-50%);font-size:10px;color:var(--text-muted);white-space:nowrap;pointer-events:none;background:var(--bg-card,#1e2d3d);padding:2px 7px;border-radius:6px;border:1px solid var(--border)';
    hint.textContent = '1-5 wählen';
    picker.appendChild(hint);

    REACTION_KEYS.forEach(function (type, i) {
        var rb = document.createElement('button');
        rb.title = type + ' (' + (i + 1) + ')';
        rb.textContent = REACTIONS[type];
        rb.style.cssText = 'background:none;border:none;font-size:24px;cursor:pointer;padding:2px 4px;border-radius:50%;transition:transform .12s;line-height:1;-webkit-tap-highlight-color:transparent';
        rb.onmouseenter = function () { rb.style.transform = 'scale(1.4) translateY(-2px)'; };
        rb.onmouseleave = function () { rb.style.transform = ''; };
        rb.onmousedown = function (e) {
            e.preventDefault(); e.stopPropagation();
            doReact(postId, type);
            removePicker();
        };
        rb.ontouchend = function (e) {
            e.preventDefault(); e.stopPropagation();
            doReact(postId, type);
            removePicker();
        };
        picker.appendChild(rb);
    });

    document.body.appendChild(picker);

    /* Schliessen bei Click außerhalb */
    setTimeout(function () {
        document.addEventListener('mousedown', function onOut(e) {
            if (!picker.contains(e.target)) { removePicker(); document.removeEventListener('mousedown', onOut); }
        });
    }, 50);
}

async function doReact(postId, type) {
    try {
        await API.post('/posts/' + postId + '/react', { type: type });
        var btn = document.querySelector('[data-post-id="' + postId + '"] [data-type="' + type + '"]');
        if (btn) {
            btn.style.transform = 'scale(1.3)';
            setTimeout(function () { btn.style.transform = ''; }, 300);
        }
        Toast.success(REACTIONS[type]);
    } catch (e) { Toast.error('Fehler'); }
}

/* ── Bubble-/Card-Hover binden ── */
function bindBubble(wrap) {
    if (wrap.dataset.qpBound) return;
    wrap.dataset.qpBound = '1';

    var postId = wrap.dataset.postId;
    if (!postId) return;

    var timer, touchTimer;

    /* Desktop: Hover auf Reactions-Container */
    var reactArea = wrap.querySelector('.wa-reactions, .cf-card-actions, .post-actions');
    if (!reactArea) return;

    reactArea.addEventListener('mouseenter', function () {
        timer = setTimeout(function () { showPicker(reactArea, postId); }, 400);
    });
    reactArea.addEventListener('mouseleave', function () {
        clearTimeout(timer);
        setTimeout(function () {
            var p = document.getElementById(PICKER_ID);
            if (p && !p.matches(':hover')) removePicker();
        }, 200);
    });

    /* Mobile: Long-Press auf Bubble */
    var bubble = wrap.querySelector('.wa-bubble') || wrap;
    bubble.addEventListener('touchstart', function () {
        touchTimer = setTimeout(function () { showPicker(bubble, postId); }, 600);
    }, { passive: true });
    bubble.addEventListener('touchend', function () { clearTimeout(touchTimer); });
    bubble.addEventListener('touchmove', function () { clearTimeout(touchTimer); });

    /* Tastatur: Fokus auf Reactions + Ziffer 1-5 */
    reactArea.querySelectorAll('.react-btn, .wa-react-btn').forEach(function (btn) {
        btn.addEventListener('keydown', function (e) {
            var n = parseInt(e.key);
            if (n >= 1 && n <= 5) {
                e.preventDefault();
                doReact(postId, REACTION_KEYS[n - 1]);
            }
        });
    });
}

/* Global +1 Shortcut */
var _kBuf = '', _kTimer;
document.addEventListener('keydown', function (e) {
    if (e.target.tagName === 'TEXTAREA' || e.target.tagName === 'INPUT') return;
    _kBuf += e.key;
    clearTimeout(_kTimer);
    _kTimer = setTimeout(function () { _kBuf = ''; }, 900);
    if (_kBuf.endsWith('+1') || _kBuf.endsWith('++')) {
        _kBuf = '';
        var posts = Array.from(document.querySelectorAll('[data-post-id]'));
        var target = posts.find(function (p) {
            var r = p.getBoundingClientRect();
            return r.top >= 0 && r.top < window.innerHeight * 0.55;
        }) || posts[0];
        if (target) {
            doReact(target.dataset.postId, 'heart');
            target.style.outline = '2px solid var(--primary,#1a9e7a)';
            setTimeout(function () { target.style.outline = ''; }, 500);
        }
    }
});

/* Observer */
var obs = new MutationObserver(function (muts) {
    muts.forEach(function (m) {
        m.addedNodes.forEach(function (n) {
            if (n.nodeType !== 1) return;
            n.querySelectorAll('[data-post-id]').forEach(bindBubble);
            if (n.dataset && n.dataset.postId) bindBubble(n);
        });
    });
});
obs.observe(document.body, { childList: true, subtree: true });
setTimeout(function () {
    document.querySelectorAll('[data-post-id]').forEach(bindBubble);
}, 1000);

})();
