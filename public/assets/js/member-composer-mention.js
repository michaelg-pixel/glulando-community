/**
 * member-composer-mention.js v1.1
 * @Mention Autocomplete – Fix: korrekter Endpoint /members/search
 */
(function () {
'use strict';

var _members = null;
var DROPDOWN_ID = 'gl-mention-dd';
var TA_SELECTORS = '#cf-post-ta, #wa-post-ta, #post-content, .comment-input, [id^="comment-ta-"]';

async function getMembers() {
    if (_members) return _members;
    try {
        var res = await API.get('/members/search?q=&limit=80');
        var list = res?.members || res?.users || res?.data || res || [];
        _members = list.map(function (m) {
            return { id: m.id, name: m.name || m.display_name || '', avatar: m.avatar || null };
        }).filter(function (m) { return m.name; });
    } catch (e) {
        _members = [];
    }
    return _members;
}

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
        'width:230px',
        'background:var(--bg-card,#fff)',
        'border:1px solid var(--border)',
        'border-radius:12px',
        'box-shadow:0 6px 20px rgba(0,0,0,.18)',
        'z-index:9998',
        'overflow:hidden',
        'max-height:220px',
        'overflow-y:auto',
        '-webkit-overflow-scrolling:touch'
    ].join(';');

    results.slice(0, 7).forEach(function (m, idx) {
        var item = document.createElement('div');
        item.dataset.idx = idx;
        item.style.cssText = 'display:flex;align-items:center;gap:9px;padding:9px 12px;cursor:pointer;font-size:13px';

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
        var escaped = query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        name.innerHTML = m.name.replace(new RegExp('(' + escaped + ')', 'i'), '<b>$1</b>');

        item.appendChild(av);
        item.appendChild(name);

        item.onmouseenter = function () { item.style.background = 'var(--bg-hover,#f5f5f5)'; };
        item.onmouseleave = function () { item.style.background = ''; };
        item.onmousedown = function (e) { e.preventDefault(); onSelect(m); };

        dd.appendChild(item);
    });

    document.body.appendChild(dd);
}

function bindMention(ta) {
    if (ta.dataset.mentionBound) return;
    ta.dataset.mentionBound = '1';

    var mentionStart = -1;

    ta.addEventListener('input', async function () {
        var pos = ta.selectionStart;
        var text = ta.value.substring(0, pos);
        var match = text.match(/@(\w*)$/);

        if (!match) { removeDropdown(); return; }

        var query = match[1];
        mentionStart = pos - match[0].length;

        var members = await getMembers();
        var q = query.toLowerCase();
        var filtered = q
            ? members.filter(function (m) { return m.name.toLowerCase().includes(q); })
            : members.slice(0, 7);

        if (!filtered.length) { removeDropdown(); return; }

        showDropdown(ta, query, filtered, function (member) {
            var before = ta.value.substring(0, mentionStart);
            var after = ta.value.substring(ta.selectionStart);
            ta.value = before + '@' + member.name + ' ' + after;
            ta.selectionStart = ta.selectionEnd = mentionStart + member.name.length + 2;
            ta.dispatchEvent(new Event('input'));
            ta.focus();
            removeDropdown();
        });
    });

    ta.addEventListener('keydown', function (e) {
        var dd = document.getElementById(DROPDOWN_ID);
        if (!dd) return;
        var items = dd.querySelectorAll('[data-idx]');
        var active = dd.querySelector('.dd-active');
        var activeIdx = active ? parseInt(active.dataset.idx) : -1;

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            var next = (activeIdx + 1) % items.length;
            items.forEach(function (i) { i.classList.remove('dd-active'); i.style.background = ''; });
            items[next].classList.add('dd-active');
            items[next].style.background = 'var(--bg-hover,#f5f5f5)';
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            var prev = activeIdx <= 0 ? items.length - 1 : activeIdx - 1;
            items.forEach(function (i) { i.classList.remove('dd-active'); i.style.background = ''; });
            items[prev].classList.add('dd-active');
            items[prev].style.background = 'var(--bg-hover,#f5f5f5)';
        } else if (e.key === 'Enter' && activeIdx >= 0) {
            e.preventDefault();
            items[activeIdx].onmousedown(e);
        } else if (e.key === 'Escape') {
            removeDropdown();
        }
    });

    ta.addEventListener('blur', function () {
        setTimeout(removeDropdown, 180);
    });
}

var obs = new MutationObserver(function () {
    document.querySelectorAll(TA_SELECTORS).forEach(bindMention);
});
obs.observe(document.body, { childList: true, subtree: true });
setTimeout(function () {
    document.querySelectorAll(TA_SELECTORS).forEach(bindMention);
}, 800);

})();
