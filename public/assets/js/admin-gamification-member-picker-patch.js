/**
 * admin-gamification-member-picker-patch.js v1.1 — 2026-05-16
 *
 * Ersetzt im Tab "Manuell vergeben" (/admin/gamification) das nackte
 * User-ID Number-Input durch einen Live-Search Member-Picker
 * (Name/Email, debounced, mobile-optimiert).
 *
 * Nutzt bestehenden Endpunkt: GET /api/v1/admin/members?search=...
 * Lässt #aw-user als hidden input bestehen -> kein Backend-Change nötig.
 *
 * v1.1 Bugfixes:
 *  - Dropdown-Positioning robust (eigener relative-Wrapper, top:100%)
 *  - Race-Condition (Sequenz-Token, stale Responses verworfen)
 *  - Doppelte document-click-Listener vermieden (Module-Scope)
 *  - Avatar-URL CSS-injection-safe
 *  - initials() vereinfacht
 */
(function () {
    'use strict';

    let observer = null;
    let attachedTo = null;

    function isGamiPage() {
        const p = (location.hash || location.pathname || '').toString();
        return p.indexOf('/admin/gamification') !== -1;
    }

    function attach() {
        if (!isGamiPage()) return;
        const content = document.getElementById('gami-content');
        if (!content) return;
        if (attachedTo !== content) {
            attachedTo = content;
            if (observer) observer.disconnect();
            observer = new MutationObserver(() => {
                const input = document.getElementById('aw-user');
                if (input && !input.dataset.pickerUpgraded) upgrade(input);
            });
            observer.observe(content, { childList: true, subtree: true });
        }
        const existing = document.getElementById('aw-user');
        if (existing && !existing.dataset.pickerUpgraded) upgrade(existing);
    }

    function esc(s) {
        if (window.H && typeof H.esc === 'function') return H.esc(s);
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    // CSS-url() safe: nur harmlose URL-Zeichen durchlassen
    function safeCssUrl(u) {
        if (!u) return '';
        return String(u).replace(/[^a-zA-Z0-9:/_.\-?=&%@~]/g, '');
    }

    function initials(name, email) {
        const src = String(name || email || '?').trim();
        const parts = src.split(/[\s@.]+/).filter(Boolean);
        const a = (parts[0] && parts[0][0]) || '';
        const b = (parts[1] && parts[1][0]) || '';
        return ((a + b).toUpperCase()) || '?';
    }

    function displayName(m) {
        const composed = ((m.first_name || '') + ' ' + (m.last_name || '')).trim();
        return (m.name || composed || m.email || '').trim();
    }

    function upgrade(input) {
        input.dataset.pickerUpgraded = '1';
        const formGroup = input.closest('.form-group');
        if (!formGroup) return;

        const label = formGroup.querySelector('.form-label');
        if (label) label.textContent = 'Mitglied auswählen';

        // Original input -> hidden (Submit-Handler liest weiterhin #aw-user.value)
        input.type = 'hidden';
        input.value = '';

        const wrap = document.createElement('div');
        wrap.id = 'aw-picker-wrap';
        wrap.innerHTML = `
            <div id="aw-picker-search-wrap" style="position:relative;">
                <input type="search" class="form-input" id="aw-picker-search"
                       placeholder="Name oder E-Mail eingeben…" autocomplete="off"
                       inputmode="search" style="width:100%;">
                <div id="aw-picker-results" style="display:none;position:absolute;top:100%;left:0;right:0;margin-top:4px;max-height:320px;overflow-y:auto;background:#fff;border:1px solid var(--border,#e5e7eb);border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.12);z-index:1000;-webkit-overflow-scrolling:touch;"></div>
            </div>
            <div id="aw-picker-selected" style="display:none;margin-top:8px;padding:10px 12px;background:var(--bg-secondary,#f8fafc);border:1px solid var(--border,#e5e7eb);border-radius:8px;align-items:center;gap:10px;">
                <div id="aw-picker-avatar" style="width:36px;height:36px;border-radius:50%;background:#00a884;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;flex-shrink:0;font-size:14px;background-size:cover;background-position:center;"></div>
                <div style="flex:1;min-width:0;">
                    <div id="aw-picker-name" style="font-weight:600;font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"></div>
                    <div id="aw-picker-meta" style="font-size:12px;color:var(--text-muted,#6b7280);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"></div>
                </div>
                <button type="button" id="aw-picker-clear" class="btn btn-ghost btn-sm" style="flex-shrink:0;padding:6px 10px;min-height:36px;" title="Auswahl entfernen">✕</button>
            </div>
            <div id="aw-picker-hint" style="margin-top:6px;font-size:12px;color:var(--text-muted,#6b7280);">Mind. 2 Zeichen tippen.</div>
        `;
        input.parentNode.insertBefore(wrap, input.nextSibling);

        const search   = wrap.querySelector('#aw-picker-search');
        const results  = wrap.querySelector('#aw-picker-results');
        const selBox   = wrap.querySelector('#aw-picker-selected');
        const clearBtn = wrap.querySelector('#aw-picker-clear');
        const hint     = wrap.querySelector('#aw-picker-hint');

        let debounceTimer = null;
        let lastQ = '';
        let searchSeq = 0;     // Race-Schutz

        function showResults(html) { results.innerHTML = html; results.style.display = 'block'; }
        function hideResults()     { results.style.display = 'none'; }

        function selectMember(m) {
            input.value = m.id;
            const name = displayName(m);
            const av = wrap.querySelector('#aw-picker-avatar');
            const safeUrl = safeCssUrl(m.avatar_url);
            if (safeUrl) {
                av.style.backgroundImage = `url("${safeUrl}")`;
                av.textContent = '';
            } else {
                av.style.backgroundImage = '';
                av.textContent = initials(name, m.email);
            }
            wrap.querySelector('#aw-picker-name').textContent = name;
            wrap.querySelector('#aw-picker-meta').textContent = `${m.email || ''} · ID ${m.id}`;
            selBox.style.display = 'flex';
            search.style.display = 'none';
            hint.style.display = 'none';
            hideResults();
        }

        clearBtn.addEventListener('click', () => {
            input.value = '';
            selBox.style.display = 'none';
            search.style.display = 'block';
            hint.style.display = 'block';
            search.value = '';
            lastQ = '';
            setTimeout(() => search.focus(), 10);
        });

        async function runSearch(q) {
            if (!q || q.length < 2) { hideResults(); return; }
            const seq = ++searchSeq;
            showResults('<div style="padding:14px;text-align:center;color:var(--text-muted,#6b7280);font-size:13px;">Suche…</div>');
            try {
                const res = await API.get(`/admin/members?search=${encodeURIComponent(q)}&page=1`);
                if (seq !== searchSeq) return; // stale -> verwerfen
                const members = (res && res.members) ? res.members : [];
                if (!members.length) {
                    showResults('<div style="padding:14px;text-align:center;color:var(--text-muted,#6b7280);font-size:14px;">Keine Mitglieder gefunden.</div>');
                    return;
                }
                const rows = members.slice(0, 20).map(m => {
                    const name = displayName(m);
                    const ini  = initials(name, m.email);
                    const sn = esc(name), se = esc(m.email || '');
                    const safeUrl = safeCssUrl(m.avatar_url);
                    const avatar = safeUrl
                        ? `<div style="width:34px;height:34px;border-radius:50%;background-image:url(&quot;${safeUrl}&quot;);background-size:cover;background-position:center;flex-shrink:0;"></div>`
                        : `<div style="width:34px;height:34px;border-radius:50%;background:#00a884;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:12px;flex-shrink:0;">${ini}</div>`;
                    return `<div class="aw-picker-row" data-id="${m.id}" role="button" tabindex="0" style="display:flex;align-items:center;gap:10px;padding:12px;cursor:pointer;border-bottom:1px solid var(--border,#f1f5f9);min-height:54px;">
                        ${avatar}
                        <div style="flex:1;min-width:0;">
                            <div style="font-weight:600;font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${sn}</div>
                            <div style="font-size:12px;color:var(--text-muted,#6b7280);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${se} · ID ${m.id}</div>
                        </div>
                    </div>`;
                }).join('');
                showResults(rows);
                results.querySelectorAll('.aw-picker-row').forEach(row => {
                    row.addEventListener('mousedown', e => e.preventDefault());
                    row.addEventListener('click', () => {
                        const m = members.find(x => String(x.id) === row.dataset.id);
                        if (m) selectMember(m);
                    });
                });
            } catch (e) {
                if (seq !== searchSeq) return;
                showResults('<div style="padding:14px;text-align:center;color:#dc2626;font-size:14px;">Suche fehlgeschlagen.</div>');
            }
        }

        search.addEventListener('input', () => {
            const q = search.value.trim();
            if (q === lastQ) return;
            lastQ = q;
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => runSearch(q), 250);
        });
        search.addEventListener('focus', () => {
            const q = search.value.trim();
            if (q.length >= 2) runSearch(q);
        });
    }

    // Module-Scope: ein einziger Outside-Click-Handler, statt pro upgrade()
    document.addEventListener('click', (e) => {
        const wrap = document.getElementById('aw-picker-wrap');
        const results = document.getElementById('aw-picker-results');
        if (!wrap || !results) return;
        if (!wrap.contains(e.target)) results.style.display = 'none';
    });

    const schedule = () => setTimeout(attach, 60);
    window.addEventListener('hashchange', schedule);
    window.addEventListener('popstate', schedule);
    document.addEventListener('DOMContentLoaded', schedule);
    document.addEventListener('click', (e) => {
        const t = e.target;
        if (t && t.closest && t.closest('#gami-tabs')) schedule();
    });
    schedule();
})();
