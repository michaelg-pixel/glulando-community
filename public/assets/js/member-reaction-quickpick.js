/**
 * member-reaction-quickpick.js v1.0
 * Schnell-Reaktion: Hover/Long-Press auf Like-Button → Emoji-Picker
 * Tastatur: Fokus auf Post + Zifferntaste 1-5 → direkte Reaktion
 * Keyboard-Shortcut "+1" im Textfeld → Like auf letzten Post
 */
(function () {
'use strict';

var REACTIONS = { heart: '❤️', fire: '🔥', bulb: '💡', clap: '👏', target: '🎯' };
var REACTION_KEYS = Object.keys(REACTIONS);

/* ── Hover-Picker über Reaction-Buttons ── */
function attachHoverPicker(btn) {
    if (btn.dataset.qpBound) return;
    btn.dataset.qpBound = '1';

    var timer, picker;

    function showPicker() {
        removePicker();
        picker = document.createElement('div');
        picker.id = 'gl-qp-picker';
        picker.style.cssText = [
            'position:absolute;bottom:calc(100% + 6px);left:50%;transform:translateX(-50%)',
            'display:flex;gap:4px;background:var(--bg-card,#fff)',
            'border:1px solid var(--border);border-radius:40px',
            'padding:6px 10px;box-shadow:0 4px 16px rgba(0,0,0,.12)',
            'z-index:9000;white-space:nowrap'
        ].join(';');

        REACTION_KEYS.forEach(function (type, i) {
            var rb = document.createElement('button');
            rb.title = type;
            rb.textContent = REACTIONS[type];
            rb.dataset.shortcut = i + 1;
            rb.style.cssText = 'background:none;border:none;font-size:22px;cursor:pointer;padding:2px 3px;border-radius:50%;transition:transform .12s;line-height:1';
            rb.onmouseenter = function () { rb.style.transform = 'scale(1.35)'; };
            rb.onmouseleave = function () { rb.style.transform = ''; };
            rb.onclick = function (e) {
                e.stopPropagation();
                var postId = btn.dataset.id;
                if (postId) doReact(postId, type, btn);
                removePicker();
            };
            picker.appendChild(rb);
        });

        /* Shortcut-Hinweis */
        var hint = document.createElement('div');
        hint.style.cssText = 'position:absolute;top:-18px;left:50%;transform:translateX(-50%);font-size:10px;color:var(--text-muted);white-space:nowrap;pointer-events:none';
        hint.textContent = '1–5 oder Emoji wählen';
        picker.appendChild(hint);

        btn.style.position = 'relative';
        btn.appendChild(picker);
    }

    function removePicker() {
        var old = document.getElementById('gl-qp-picker');
        if (old) old.remove();
        picker = null;
    }

    /* Desktop: Hover */
    btn.addEventListener('mouseenter', function () {
        timer = setTimeout(showPicker, 350);
    });
    btn.addEventListener('mouseleave', function () {
        clearTimeout(timer);
        setTimeout(function () { if (!picker?.matches(':hover')) removePicker(); }, 200);
    });
    if (picker) picker.addEventListener('mouseleave', removePicker);

    /* Mobile: Long-Press */
    var touchTimer;
    btn.addEventListener('touchstart', function () {
        touchTimer = setTimeout(showPicker, 500);
    }, { passive: true });
    btn.addEventListener('touchend', function () {
        clearTimeout(touchTimer);
    });

    /* Zifferntasten 1-5 wenn Button fokussiert */
    btn.addEventListener('keydown', function (e) {
        var n = parseInt(e.key);
        if (n >= 1 && n <= 5) {
            e.preventDefault();
            var type = REACTION_KEYS[n - 1];
            var postId = btn.dataset.id;
            if (postId) doReact(postId, type, btn);
        }
    });
}

/* ── Reaktion senden ── */
async function doReact(postId, type, btn) {
    try {
        await API.post('/posts/' + postId + '/react', { type: type });
        /* Optimistisch: Button-Farbe kurz toggeln */
        var origColor = btn.style.color;
        btn.style.color = 'var(--primary,#1a9e7a)';
        btn.style.transform = 'scale(1.2)';
        setTimeout(function () {
            btn.style.color = origColor;
            btn.style.transform = '';
        }, 400);
        /* Feed-Zeile aktualisieren */
        var card = btn.closest('[data-post-id]');
        if (card) {
            var statsEl = card.querySelector('.cf-card-stats span, .post-actions span');
            /* kleiner Toast statt großem Reload */
        }
        Toast.success(REACTIONS[type] + ' Reaktion gesetzt!');
    } catch (e) {
        Toast.error('Reaktion fehlgeschlagen');
    }
}

/* ── Tastatur "+1" Shortcut global ── */
/* Tippt jemand "+1" in keine Textarea → Like auf den zuletzt sichtbaren Post */
var _keyBuffer = '';
var _keyTimer;
document.addEventListener('keydown', function (e) {
    if (e.target.tagName === 'TEXTAREA' || e.target.tagName === 'INPUT') return;
    _keyBuffer += e.key;
    clearTimeout(_keyTimer);
    _keyTimer = setTimeout(function () { _keyBuffer = ''; }, 1000);

    if (_keyBuffer.endsWith('+1') || _keyBuffer.endsWith('++')) {
        _keyBuffer = '';
        var posts = document.querySelectorAll('[data-post-id]');
        if (!posts.length) return;
        /* Ersten sichtbaren Post finden */
        var target = null;
        posts.forEach(function (p) {
            var r = p.getBoundingClientRect();
            if (!target && r.top >= 0 && r.top < window.innerHeight * 0.6) target = p;
        });
        if (!target) target = posts[0];
        var postId = target.dataset.postId;
        if (postId) {
            doReact(postId, 'heart', target.querySelector('.react-btn, .cf-card-actions button'));
            /* kurze visuelle Markierung */
            target.style.outline = '2px solid var(--primary,#1a9e7a)';
            setTimeout(function () { target.style.outline = ''; }, 600);
        }
    }
});

/* ── Observer: neue Buttons binden ── */
function bindAll(root) {
    (root || document).querySelectorAll('.react-btn, .cf-card-actions button[data-type], button[data-type]').forEach(function (btn) {
        if (btn.dataset.id || btn.dataset.type) attachHoverPicker(btn);
    });
}

var obs = new MutationObserver(function (muts) {
    muts.forEach(function (m) {
        m.addedNodes.forEach(function (n) {
            if (n.nodeType === 1) bindAll(n);
        });
    });
});
obs.observe(document.body, { childList: true, subtree: true });
setTimeout(bindAll, 1000);

})();
