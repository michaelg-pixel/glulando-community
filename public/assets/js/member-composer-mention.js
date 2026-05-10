/**
 * member-composer-mention.js v1.0
 * @Mention Autocomplete in allen Composer-Textareas + Kommentar-Inputs
 * – Tippt Member "@", erscheint Dropdown mit passenden Namen
 * – Klick/Enter fügt @Name ein, fokussiert Textarea
 * – Members werden einmalig geladen und gecacht
 */
(function () {
'use strict';

var _members = null; // Cache
var DROPDOWN_ID = 'gl-mention-dd';
var TA_SELECTORS = '#cf-post-ta, #wa-post-ta, #post-content, .comment-input, [id^="comment-ta-"]';

/* ── Member laden (einmalig) ── */
async function getMembers() {
    if (_members) return _members;
    try {
        var res = await API.get('/community/members?limit=100');
        _members = (res?.members || res?.data || []).map(function (m) {
            return { id: m.id, name: m.name || m.display_name || '', avatar: m.avatar || null };
        }).filter(function (m) { return m.name; });
    } catch (e) {
        _members = [];
    }
    return _members;
}

/* ── Dropdown ── */
function removeDropdown() {
    var old = document.getElementById(DROPDOWN_ID);
    if (old) old.remove();
}

function showDropdown(ta, query, results, onSelect) {
    removeDropdown();
    if (!results.length) return;

    var rect = ta.getBoundingClientRect();
    var dd = document.createElement('div');
    dd.id = DROPDOWN_ID;
    dd.style.cssText = [
        'position:fixed',
        'left:' + Math.min(rect.left, window.innerWidth - 240) + 'px',
        'top:' + (rect.bottom + 4) + 'px',
        'width:220px',
        'background:var(--bg-card,#fff)',
        'border:1px solid var(--border)',
        'border-radius:12px',
        'box-shadow:0 6px 20px rgba(0,0,0,.12)',
        'z-index:9998',
        'overflow:hidden',
        'max-height:220px',
        'overflow-y:auto'
    ].join(';');

    results.slice(0, 6).forEach(function (m, idx) {
        var item = document.createElement('div');
        item.dataset.idx = idx;
        item.style.cssText = 'display:flex;align-items:center;gap:9px;padding:9px 12px;cursor:pointer;font-size:13px;transition:background .1s';
        item.onmouseenter = function () { item.style.background = 'var(--bg-hover,#f5f5f5)'; };
        item.onmouseleave = function () { item.style.background = ''; };

        var av = document.createElement('div');
        av.style.cssText = 'width:28px;height:28px;border-radius:50%;background:var(--primary,#1a9e7a);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:11px;flex-shrink:0;overflow:hidden';
        if (m.avatar) {
            var img = document.createElement('img');
            img.src = m.avatar;
            img.style.cssText = 'width:100%;height:100%;object-fit:cover';
            av.appendChild(img);
        } else {
            av.textContent = m.name[0].toUpperCase();
        }

        var name = document.createElement('span');
        // Highlight query in name
        var hi = m.name.replace(new RegExp('(' + query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + ')', 'i'), '<b>$1</b>');
        name.innerHTML = hi;

        item.appendChild(av);
        item.appendChild(name);

        item.onmousedown = function (e) {
            e.preventDefault();
            onSelect(m);
        };
        dd.appendChild(item);
    });

    document.body.appendChild(dd);
}

/* ── Textarea binden ── */
function bindMention(ta) {
    if (ta.dataset.mentionBound) return;
    ta.dataset.mentionBound = '1';

    var activeQuery = null;
    var mentionStart = -1;

    ta.addEventListener('input', async function () {
        var pos = ta.selectionStart;
        var text = ta.value.substring(0, pos);
        var match = text.match(/@(\w*)$/);

        if (!match) {
            activeQuery = null;
            removeDropdown();
            return;
        }

        activeQuery = match[1];
        mentionStart = pos - match[0].length;

        var members = await getMembers();
        var q = activeQuery.toLowerCase();
        var filtered = q
            ? members.filter(function (m) { return m.name.toLowerCase().includes(q); })
            : members.slice(0, 6);

        if (!filtered.length) { removeDropdown(); return; }

        showDropdown(ta, activeQuery, filtered, function (member) {
            // Replace @query with @Name
            var before = ta.value.substring(0, mentionStart);
            var after = ta.value.substring(ta.selectionStart);
            ta.value = before + '@' + member.name + ' ' + after;
            ta.selectionStart = ta.selectionEnd = mentionStart + member.name.length + 2;
            ta.dispatchEvent(new Event('input'));
            ta.focus();
            removeDropdown();
            activeQuery = null;
        });
    });

    ta.addEventListener('keydown', function (e) {
        var dd = document.getElementById(DROPDOWN_ID);
        if (!dd) return;
        var items = dd.querySelectorAll('[data-idx]');
        var active = dd.querySelector('[data-idx].active');
        var activeIdx = active ? parseInt(active.dataset.idx) : -1;

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            var next = (activeIdx + 1) % items.length;
            items.forEach(function (i) { i.classList.remove('active'); i.style.background = ''; });
            items[next].classList.add('active');
            items[next].style.background = 'var(--bg-hover,#f5f5f5)';
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            var prev = activeIdx <= 0 ? items.length - 1 : activeIdx - 1;
            items.forEach(function (i) { i.classList.remove('active'); i.style.background = ''; });
            items[prev].classList.add('active');
            items[prev].style.background = 'var(--bg-hover,#f5f5f5)';
        } else if (e.key === 'Enter' && activeIdx >= 0) {
            e.preventDefault();
            items[activeIdx].onmousedown(e);
        } else if (e.key === 'Escape') {
            removeDropdown();
        }
    });

    ta.addEventListener('blur', function () {
        setTimeout(removeDropdown, 150);
    });
}

/* ── Observer ── */
var obs = new MutationObserver(function () {
    document.querySelectorAll(TA_SELECTORS).forEach(bindMention);
});
obs.observe(document.body, { childList: true, subtree: true });
setTimeout(function () {
    document.querySelectorAll(TA_SELECTORS).forEach(bindMention);
}, 800);

})();
