/**
 * glulando — Admin Behavioral AI Engine UI
 * Route: /admin/behavioral
 * 20260319-v002 — Umlaute fix
 */

const BCAT = {
    inactivity: { label: 'Inaktivität', icon: '💤', desc: 'Reaktionen wenn Members pausieren' },
    course:     { label: 'Kurs-Verhalten', icon: '📚', desc: 'Kurs-Abbruch, Quiz, Abschluss' },
    community:  { label: 'Community', icon: '💬', desc: 'Erster Post, aktive Wochen' },
    credits:    { label: 'Credits', icon: '💰', desc: 'Niedriges Guthaben, Upsell' },
    positive:   { label: 'Positive Verstärkung', icon: '⭐', desc: 'Streaks, Meilensteine, Motivation' },
};

const BTYPE = { push: '🔔 Push', chat: '💬 Chat', email: '📧 E-Mail' };

async function PageAdminBehavioral(_, el) {
    Layout.setTitle('KI-Verhaltens-Engine');
    const token = typeof State !== 'undefined' ? State.token : localStorage.getItem('gl_token');
    const hdr = () => ({ 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token });

    el.innerHTML = '<div class="flex justify-between items-center mb-4"><h1 class="page-title" style="margin:0">KI-Verhaltens-Engine</h1></div><div id="bh-content"><div class="card"><div class="card-body text-center"><span class="spinner-sm"></span> Lade...</div></div></div>';

    let rules = [], stats = {};
    async function loadData() {
        try {
            const [rRes, sRes] = await Promise.all([
                fetch('/api/v1/admin/behavioral/rules', { headers: hdr() }).then(r => r.json()),
                fetch('/api/v1/admin/behavioral/stats', { headers: hdr() }).then(r => r.json()),
            ]);
            rules = rRes?.data?.rules || [];
            stats = sRes?.data || {};
        } catch (e) { Toast.error('Fehler beim Laden'); }
    }

    async function seed() {
        const res = await fetch('/api/v1/admin/behavioral/seed', { method: 'POST', headers: hdr() });
        const d = await res.json();
        Toast.success(d?.message || 'Regeln erstellt');
        await loadData(); render();
    }

    async function toggleRule(id, active) {
        await fetch('/api/v1/admin/behavioral/rules/' + id, {
            method: 'PATCH', headers: hdr(), body: JSON.stringify({ active: active ? 1 : 0 })
        });
    }

    async function saveRule(id, data) {
        await fetch('/api/v1/admin/behavioral/rules/' + id, {
            method: 'PATCH', headers: hdr(), body: JSON.stringify(data)
        });
        Toast.success('Gespeichert');
    }

    function render() {
        const c = document.getElementById('bh-content');
        if (!rules.length) {
            c.innerHTML = `
                <div class="card"><div class="card-body text-center" style="padding:40px 20px">
                    <div style="font-size:48px;margin-bottom:16px">🤖</div>
                    <h3 style="margin-bottom:8px">Behavioral AI aktivieren</h3>
                    <p class="text-muted" style="margin-bottom:20px;max-width:400px;margin-left:auto;margin-right:auto">
                        Die KI reagiert automatisch auf Verhalten deiner Members — Inaktivität, Kurs-Abbruch, Meilensteine und mehr. 12 intelligente Regeln werden für dich vorkonfiguriert.</p>
                    <button class="btn btn-primary" id="bh-seed-btn">12 Standard-Regeln aktivieren</button>
                </div></div>`;
            document.getElementById('bh-seed-btn')?.addEventListener('click', seed);
            return;
        }

        // KPIs
        let html = `<div class="kpi-grid mb-4">
            <div class="card kpi-card"><div class="kpi-label">Aktive Regeln</div><div class="kpi-value">${stats.active_rules || 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Gesendet (7 Tage)</div><div class="kpi-value">${stats.sent_7d || 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Gesamt gesendet</div><div class="kpi-value">${stats.sent_total || 0}</div></div>
        </div>`;

        // Regeln nach Kategorie
        const grouped = {};
        rules.forEach(r => { if (!grouped[r.category]) grouped[r.category] = []; grouped[r.category].push(r); });

        for (const [cat, catRules] of Object.entries(grouped)) {
            const info = BCAT[cat] || { label: cat, icon: '📋', desc: '' };
            html += `<div class="card mb-3">
                <div class="card-header" style="display:flex;align-items:center;gap:8px">
                    <span style="font-size:20px">${info.icon}</span>
                    <div><h3 style="margin:0">${info.label}</h3><div class="text-sm text-muted">${info.desc}</div></div>
                </div><div class="card-body" style="padding:0">`;

            catRules.forEach(r => {
                const checked = r.active == 1 ? 'checked' : '';
                const typeLabel = BTYPE[r.action_type] || r.action_type;
                html += `
                <div class="bh-rule" style="padding:12px 16px;border-bottom:1px solid var(--border,#333);${!r.active ? 'opacity:.5' : ''}">
                    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                        <label class="switch" style="flex-shrink:0">
                            <input type="checkbox" data-id="${r.id}" class="bh-toggle" ${checked}>
                            <span class="slider round"></span>
                        </label>
                        <div style="flex:1;min-width:180px">
                            <div style="font-weight:600;font-size:14px">${esc(r.title)}</div>
                            <div class="text-sm text-muted">${esc(r.description || '')}</div>
                        </div>
                        <span class="badge badge-neutral" style="font-size:11px">${typeLabel}</span>
                        <button class="btn btn-secondary btn-xs bh-edit" data-id="${r.id}" style="flex-shrink:0">Bearbeiten</button>
                    </div>
                    <div id="bh-edit-${r.id}" style="display:none;margin-top:12px;padding-top:12px;border-top:1px solid var(--border,#333)">
                        <div class="form-group">
                            <label class="form-label" style="font-size:12px">Nachricht (Variablen: {name}, {course_title}, {progress}, {score}, {balance})</label>
                            <textarea class="form-textarea bh-msg" data-id="${r.id}" rows="3" style="font-size:13px">${esc(r.message_template)}</textarea>
                        </div>
                        <div class="flex gap-2" style="flex-wrap:wrap">
                            <div class="form-group" style="flex:1;min-width:120px">
                                <label class="form-label" style="font-size:12px">Cooldown (Std.)</label>
                                <input class="form-input bh-cd" data-id="${r.id}" type="number" value="${r.cooldown_hours}" min="1" style="font-size:13px">
                            </div>
                            <div class="form-group" style="flex:1;min-width:120px">
                                <label class="form-label" style="font-size:12px">Bild-URL (Push)</label>
                                <input class="form-input bh-img" data-id="${r.id}" value="${esc(r.image_url || '')}" placeholder="Optional" style="font-size:13px">
                            </div>
                        </div>
                        <button class="btn btn-primary btn-sm bh-save" data-id="${r.id}">Speichern</button>
                    </div>
                </div>`;
            });
            html += '</div></div>';
        }
        c.innerHTML = html;
        bindEvents();
    }

    function esc(s) { const d = document.createElement('div'); d.textContent = s || ''; return d.innerHTML; }

    function bindEvents() {
        document.querySelectorAll('.bh-toggle').forEach(cb => {
            cb.addEventListener('change', async (e) => {
                const id = e.target.dataset.id;
                await toggleRule(id, e.target.checked);
                const row = e.target.closest('.bh-rule');
                if (row) row.style.opacity = e.target.checked ? '1' : '.5';
            });
        });
        document.querySelectorAll('.bh-edit').forEach(btn => {
            btn.addEventListener('click', () => {
                const id = btn.dataset.id;
                const panel = document.getElementById('bh-edit-' + id);
                if (panel) panel.style.display = panel.style.display === 'none' ? 'block' : 'none';
            });
        });
        document.querySelectorAll('.bh-save').forEach(btn => {
            btn.addEventListener('click', async () => {
                const id = btn.dataset.id;
                const msg = document.querySelector(`.bh-msg[data-id="${id}"]`)?.value || '';
                const cd = document.querySelector(`.bh-cd[data-id="${id}"]`)?.value || 168;
                const img = document.querySelector(`.bh-img[data-id="${id}"]`)?.value || '';
                await saveRule(id, { message_template: msg, cooldown_hours: parseInt(cd), image_url: img || null });
            });
        });
    }

    await loadData();
    render();
}

Router.add('/admin/behavioral', PageAdminBehavioral, { auth: true, admin: true });
