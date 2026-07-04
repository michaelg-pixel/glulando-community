/**
 * glulando — Admin Push Campaign Patch v1.1
 * v1.1: FIX Zeitzonen-Bug — datetime-local Default nutzte toISOString() (UTC),
 *       Wert lag damit 1–2h in der Vergangenheit. Jetzt lokale Formatierung.
 *       + Guard: MutationObserver startet erst wenn document.body existiert.
 * v1.0: Erweitert /admin/push (admin-push.js v2.6) OHNE die Datei anzufassen:
 *  - Empfänger-Dropdown: Aktions-Segmente (neu beigetreten, Post-Interaktion,
 *    Event-RSVP, aktiv/inaktiv/ghost) + Post-Picker + Live-Empfänger-Anzahl
 *  - "Jetzt senden / Planen"-Toggle mit Datum/Uhrzeit (Quiet-Hours-Hinweis 22–8)
 *  - Launch-Sequenz (3 Pushes: Tag 0 / +2 / +4) beim Planen
 *  - A/B-Test: zweiter Titel (50/50-Split)
 *  - Karte "Geplante Pushes" mit Stornieren
 * Mechanik: MutationObserver wartet auf #push-target, injiziert UI, ersetzt den
 * Send-Button-Handler (Button-Klon entfernt alte Listener). Mobil-optimiert.
 */
(function () {
    'use strict';
    const API = '/api/v1/admin/push/campaign';
    let opts = null;

    function tok() { return (typeof State !== 'undefined' && State.token) ? State.token : localStorage.getItem('gl_token'); }
    async function api(path, method, body) {
        const res = await fetch(API + path, {
            method: method || 'GET',
            headers: { 'Authorization': 'Bearer ' + tok(), 'Content-Type': 'application/json' },
            body: body ? JSON.stringify(body) : undefined
        });
        return res.json();
    }
    function esc(s) { return String(s || '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); }
    function toLocalInput(d) {
        const p = n => String(n).padStart(2, '0');
        return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`;
    }

    function enhance() {
        const target = document.getElementById('push-target');
        if (!target || target.dataset.glCampaign) return;
        target.dataset.glCampaign = '1';
        loadOptions(target);
        injectScheduleUi();
        injectAbUi();
        replaceSendHandler();
        injectScheduledCard();
    }

    async function loadOptions(select) {
        try {
            const json = await api('/options');
            opts = json?.data || json;
            if (!opts?.segments) return;
            select.innerHTML = '<option value="self">Nur ich (Test)</option>' +
                opts.segments.map(s => `<option value="${s.key}" ${s.needs_post ? 'data-needs-post="1"' : ''}>${esc(s.label)}</option>`).join('');
            select.value = 'all';
            const grp = select.closest('.form-group');
            const wrap = document.createElement('div');
            wrap.innerHTML = `
                <div id="glpc-post-wrap" style="display:none;margin-top:8px;">
                    <select class="form-input" id="glpc-post" style="width:100%;">
                        ${(opts.posts || []).map(p => `<option value="${p.id}">${esc(p.excerpt || ('Post #' + p.id))}</option>`).join('') || '<option value="">Keine Posts vorhanden</option>'}
                    </select>
                </div>
                <div id="glpc-count" class="text-sm text-muted mt-1"></div>`;
            grp.appendChild(wrap);
            const upd = () => updateCount();
            select.addEventListener('change', () => {
                const needsPost = select.selectedOptions[0]?.dataset.needsPost === '1';
                document.getElementById('glpc-post-wrap').style.display = needsPost ? 'block' : 'none';
                upd();
            });
            document.getElementById('glpc-post').addEventListener('change', upd);
            upd();
        } catch (e) { /* Fallback: Original-Dropdown bleibt nutzbar */ }
    }

    async function updateCount() {
        const select = document.getElementById('push-target');
        const box = document.getElementById('glpc-count');
        if (!select || !box) return;
        const seg = select.value;
        if (seg === 'self') { box.textContent = ''; return; }
        const needsPost = select.selectedOptions[0]?.dataset.needsPost === '1';
        const postId = needsPost ? (document.getElementById('glpc-post')?.value || 0) : 0;
        if (needsPost && !postId) { box.textContent = '⚠️ Bitte Post auswählen'; return; }
        box.textContent = '⏳ Zähle Empfänger...';
        try {
            const json = await api(`/target-count?segment=${encodeURIComponent(seg)}&post_id=${postId}`);
            const c = (json?.data || json)?.count ?? 0;
            box.innerHTML = `👥 <b>≈ ${c}</b> Empfänger in diesem Segment`;
        } catch (e) { box.textContent = ''; }
    }

    function injectScheduleUi() {
        const sendBtn = document.getElementById('push-send-btn');
        if (!sendBtn) return;
        const div = document.createElement('div');
        div.className = 'form-group';
        div.innerHTML = `
            <label class="form-label">Zeitpunkt</label>
            <div style="display:flex;gap:6px;flex-wrap:wrap;">
                <button type="button" class="btn btn-secondary btn-sm glpc-when active" data-when="now" style="flex:1;min-width:110px;">⚡ Jetzt senden</button>
                <button type="button" class="btn btn-secondary btn-sm glpc-when" data-when="later" style="flex:1;min-width:110px;">📅 Planen</button>
            </div>
            <div id="glpc-when-wrap" style="display:none;margin-top:8px;">
                <input type="datetime-local" class="form-input" id="glpc-sendat" style="width:100%;">
                <label style="display:flex;align-items:center;gap:8px;margin-top:8px;font-size:13px;cursor:pointer;">
                    <input type="checkbox" id="glpc-seq"> 🚀 Launch-Sequenz (3 Pushes: geplanter Termin, +2 Tage, +4 Tage)
                </label>
                <div class="text-sm text-muted mt-1">🌙 Ruhezeiten: Zwischen 22–8 Uhr geplante Pushes werden automatisch auf 08:00 Uhr verschoben.</div>
            </div>`;
        sendBtn.parentNode.insertBefore(div, sendBtn);
        // v1.1: lokale Zeit statt UTC (toISOString) — sonst Default in der Vergangenheit
        const min = new Date(Date.now() + 10 * 60000);
        const input = div.querySelector('#glpc-sendat');
        input.min = input.value = toLocalInput(min);
        div.querySelectorAll('.glpc-when').forEach(b => b.addEventListener('click', () => {
            div.querySelectorAll('.glpc-when').forEach(x => {
                const act = x === b;
                x.classList.toggle('active', act);
                x.style.background = act ? 'linear-gradient(135deg,#6366f1,#8b5cf6)' : '';
                x.style.color = act ? '#fff' : '';
            });
            document.getElementById('glpc-when-wrap').style.display = b.dataset.when === 'later' ? 'block' : 'none';
            const sb = document.getElementById('push-send-btn');
            if (sb) sb.textContent = b.dataset.when === 'later' ? 'Planen' : 'Senden';
        }));
        div.querySelector('[data-when="now"]').click();
    }

    function injectAbUi() {
        const titleInput = document.getElementById('push-title');
        if (!titleInput) return;
        const grp = titleInput.closest('.form-group');
        const div = document.createElement('div');
        div.innerHTML = `
            <label style="display:flex;align-items:center;gap:8px;margin-top:6px;font-size:13px;cursor:pointer;">
                <input type="checkbox" id="glpc-ab-toggle"> 🧪 A/B-Test (zweiter Titel, 50/50-Split)
            </label>
            <input class="form-input" id="glpc-title-b" placeholder="Titel Variante B" maxlength="80" style="display:none;margin-top:6px;width:100%;">`;
        grp.appendChild(div);
        div.querySelector('#glpc-ab-toggle').addEventListener('change', e => {
            div.querySelector('#glpc-title-b').style.display = e.target.checked ? 'block' : 'none';
        });
    }

    function collectPayload() {
        const p = {
            title: document.getElementById('push-title').value.trim(),
            body: document.getElementById('push-body').value.trim(),
            url: document.getElementById('push-url').value.trim() || '/dashboard'
        };
        const img = document.getElementById('push-img-thumb');
        if (img && img.getAttribute('src') && document.getElementById('push-img-preview')?.style.display !== 'none') p.image = img.src;
        const a1t = document.getElementById('push-act1-title')?.value.trim(), a1u = document.getElementById('push-act1-url')?.value.trim();
        const a2t = document.getElementById('push-act2-title')?.value.trim(), a2u = document.getElementById('push-act2-url')?.value.trim();
        const acts = [], aurls = {};
        if (a1t) { acts.push({ action: 'act1', title: a1t }); if (a1u) aurls.act1 = a1u; }
        if (a2t) { acts.push({ action: 'act2', title: a2t }); if (a2u) aurls.act2 = a2u; }
        if (acts.length) { p.actions = acts; p.actionUrls = aurls; }
        if (document.getElementById('glpc-ab-toggle')?.checked) {
            const tb = document.getElementById('glpc-title-b').value.trim();
            if (tb) p.title_b = tb;
        }
        const sel = document.getElementById('push-target');
        p.segment = sel.value;
        if (sel.selectedOptions[0]?.dataset.needsPost === '1') p.post_id = parseInt(document.getElementById('glpc-post')?.value || 0, 10);
        return p;
    }

    function showResult(html, ok) {
        const el = document.getElementById('push-result');
        if (!el) return;
        el.style.display = 'block';
        el.innerHTML = `<div class="pn-tip" style="border-left-color:${ok ? '#22c55e' : '#f59e0b'};background:${ok ? 'rgba(34,197,94,.08)' : 'rgba(245,158,11,.08)'};">${html}</div>`;
    }

    function replaceSendHandler() {
        const old = document.getElementById('push-send-btn');
        if (!old) return;
        const btn = old.cloneNode(true); // entfernt alte Listener aus admin-push.js
        old.parentNode.replaceChild(btn, old);
        btn.addEventListener('click', async () => {
            const p = collectPayload();
            if (!p.title || !p.body) { Toast.error('Titel und Nachricht sind Pflicht'); return; }
            const needsPost = document.getElementById('push-target').selectedOptions[0]?.dataset.needsPost === '1';
            if (needsPost && !p.post_id) { Toast.error('Bitte Post auswählen'); return; }
            const later = document.querySelector('.glpc-when.active')?.dataset.when === 'later';
            btn.disabled = true; const orig = btn.textContent; btn.textContent = '⏳ ...';
            try {
                if (p.segment === 'self') {
                    const r = await GlPush.testPush(p);
                    showResult(r.sent > 0 ? '✓ Test-Push gesendet' : 'Kein Push gesendet (Push aktiviert?)', r.sent > 0);
                } else if (later) {
                    p.send_at = document.getElementById('glpc-sendat').value;
                    if (!p.send_at) { Toast.error('Zeitpunkt wählen'); btn.disabled = false; btn.textContent = orig; return; }
                    if (document.getElementById('glpc-seq')?.checked) p.sequence = 'launch3';
                    const json = await api('/schedule', 'POST', p);
                    const d = json?.data || json;
                    if (d?.scheduled) {
                        Toast.success(json.message || 'Geplant');
                        showResult('📅 ' + d.scheduled.length + ' Push' + (d.scheduled.length > 1 ? 'es' : '') + ' geplant' + (d.quiet_hours_shifted ? ' (Ruhezeit → auf 08:00 verschoben)' : ''), true);
                        loadScheduled();
                    } else { Toast.error(json?.message || 'Fehler beim Planen'); }
                } else {
                    if (!confirm('Push jetzt an das gewählte Segment senden?')) { btn.disabled = false; btn.textContent = orig; return; }
                    const r = await api('/send', 'POST', p);
                    if (r.upgrade_required) {
                        showResult('🔒 ' + esc(r.message || 'Tageslimit erreicht.') + (r.upgrade_url ? ` <a href="${r.upgrade_url}" target="_blank" rel="noopener"><b>⚡ Freischalten</b></a>` : ''), false);
                        Toast.error('Push-Limit erreicht');
                    } else if (r.sent > 0) {
                        showResult('✓ ' + r.sent + ' Push gesendet' + (r.ab ? ' (A/B-Test läuft — CTR in Analytics vergleichen)' : '') + (r.failed ? ', ' + r.failed + ' fehlgeschlagen' : ''), true);
                        Toast.success(r.sent + ' Push gesendet!');
                    } else {
                        showResult(esc(r.message || 'Keine Empfänger erreicht'), false);
                    }
                }
            } catch (e) { Toast.error('Fehler beim Senden'); }
            btn.disabled = false; btn.textContent = orig;
        });
    }

    function injectScheduledCard() {
        const grid = document.querySelector('#pn-tab-send .pn-grid2');
        if (!grid || document.getElementById('glpc-scheduled')) return;
        const card = document.createElement('div');
        card.className = 'pn-card';
        card.id = 'glpc-scheduled';
        card.style.marginTop = '14px';
        card.innerHTML = `<div class="pn-card-title">📅 Geplante Pushes</div><div class="pn-list" id="glpc-sched-list"><div class="pn-empty">⏳ Lade...</div></div>`;
        grid.parentNode.appendChild(card);
        loadScheduled();
        card.addEventListener('click', async e => {
            const b = e.target.closest('[data-cancel]');
            if (!b) return;
            if (!confirm('Diesen geplanten Push stornieren?')) return;
            const json = await api('/scheduled/' + b.dataset.cancel + '/cancel', 'POST');
            if ((json?.data || json)?.cancelled) { Toast.success('Storniert'); loadScheduled(); }
            else Toast.error(json?.message || 'Fehler');
        });
    }

    async function loadScheduled() {
        const list = document.getElementById('glpc-sched-list');
        if (!list) return;
        try {
            const json = await api('/scheduled');
            const items = (json?.data || json)?.items || [];
            if (!items.length) { list.innerHTML = '<div class="pn-empty">Keine geplanten Pushes</div>'; return; }
            const badge = s => ({ scheduled: '🕐 geplant', sent: '✓ gesendet', failed: '✗ fehlgeschlagen', cancelled: '⊘ storniert' }[s] || s);
            list.innerHTML = items.map(i => `
                <div class="pn-item">
                    <div class="pn-item-l">
                        <div class="pn-item-title">${esc(i.title)}${i.ab ? ' 🧪' : ''}${i.sequence ? ' 🚀' : ''}</div>
                        <div class="pn-item-meta">${new Date(i.send_at.replace(' ', 'T')).toLocaleString('de-DE', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })} · ${esc(i.segment)} · ${badge(i.status)}${i.error ? ' · ' + esc(i.error) : ''}</div>
                    </div>
                    <div class="pn-item-r">${i.status === 'scheduled' ? `<button class="btn btn-secondary btn-xs" data-cancel="${i.id}">Stornieren</button>` : ''}</div>
                </div>`).join('');
        } catch (e) { list.innerHTML = '<div class="pn-empty">Fehler beim Laden</div>'; }
    }

    // v1.1: Observer erst starten, wenn body existiert
    function boot() {
        const obs = new MutationObserver(() => {
            if (location.pathname.indexOf('/admin/push') === 0) enhance();
        });
        obs.observe(document.body, { childList: true, subtree: true });
        if (location.pathname.indexOf('/admin/push') === 0) enhance();
    }
    if (document.body) boot();
    else document.addEventListener('DOMContentLoaded', boot);
})();
