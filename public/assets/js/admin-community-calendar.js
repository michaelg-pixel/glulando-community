/**
 * glulando — Community Post Scheduler v1.0
 * Monatskalender mit Post-Planung, Farbcodes, CRUD
 */

Router.add('/admin/community-calendar', async function PageCommunityCalendar(_, el) {
    Layout.setTitle('Post-Kalender');
    const today = new Date();
    let year = today.getFullYear(), month = today.getMonth(); // 0-indexed

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4 flex-wrap gap-2">
        <h1 class="page-title" style="margin:0">📅 Post-Kalender</h1>
        <button class="btn btn-primary" id="cal-new-post">${icon('plus')} Post planen</button>
    </div>
    <div class="card"><div class="card-body" style="padding:12px">
        <div class="flex justify-between items-center mb-3">
            <button class="btn btn-ghost btn-sm" id="cal-prev">← Zurück</button>
            <h3 id="cal-title" style="margin:0"></h3>
            <button class="btn btn-ghost btn-sm" id="cal-next">Weiter →</button>
        </div>
        <div id="cal-grid"></div>
        <div class="flex gap-3 mt-3 flex-wrap" style="font-size:12px">
            <span><span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:var(--primary);margin-right:4px"></span>Geplant</span>
            <span><span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:#22c55e;margin-right:4px"></span>Veröffentlicht</span>
            <span><span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:#9ca3af;margin-right:4px"></span>Entwurf</span>
            <span><span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:#ef4444;margin-right:4px"></span>Fehlgeschlagen</span>
        </div>
    </div></div>
    <div id="cal-modal-overlay" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:999;display:none;align-items:center;justify-content:center;padding:16px">
        <div class="card" style="max-width:500px;width:100%;max-height:90vh;overflow-y:auto"><div class="card-body">
            <h3 id="modal-title">Post planen</h3>
            <textarea class="form-textarea" id="modal-content" rows="4" placeholder="Dein Post..." style="resize:vertical"></textarea>
            <div class="flex gap-2 mt-3 flex-wrap">
                <div style="flex:1;min-width:140px"><label class="text-sm text-muted">Datum</label><input type="date" class="form-input" id="modal-date"></div>
                <div style="flex:1;min-width:100px"><label class="text-sm text-muted">Uhrzeit</label><input type="time" class="form-input" id="modal-time" value="09:00"></div>
            </div>
            <div class="mt-3"><label class="text-sm text-muted">Status</label>
                <select class="form-input" id="modal-status"><option value="scheduled">Geplant</option><option value="draft">Entwurf</option></select>
            </div>
            <div class="flex gap-2 mt-4 justify-end flex-wrap">
                <button class="btn btn-ghost btn-sm" id="modal-cancel">Abbrechen</button>
                <button class="btn btn-ghost btn-sm" id="modal-ai" title="KI verbessert den Text">✨ KI</button>
                <button class="btn btn-ghost btn-sm text-danger" id="modal-delete" style="display:none">🗑️ Löschen</button>
                <button class="btn btn-ghost btn-sm" id="modal-publish-now" style="display:none">🚀 Jetzt posten</button>
                <button class="btn btn-primary btn-sm" id="modal-save">Speichern</button>
            </div>
        </div></div>
    </div>`;

    let calData = {};
    let editId = null;
    const MONTHS = ['Januar','Februar','März','April','Mai','Juni','Juli','August','September','Oktober','November','Dezember'];
    const DAYS = ['Mo','Di','Mi','Do','Fr','Sa','So'];
    const statusColor = {scheduled:'var(--primary)',published:'#22c55e',draft:'#9ca3af',failed:'#ef4444'};

    async function loadMonth() {
        const key = `${year}-${String(month+1).padStart(2,'0')}`;
        el.querySelector('#cal-title').textContent = `${MONTHS[month]} ${year}`;
        const data = await API.get(`/admin/scheduled-posts?month=${key}`);
        calData = data?.calendar || {};
        renderGrid();
    }

    function renderGrid() {
        const first = new Date(year, month, 1);
        const lastDay = new Date(year, month+1, 0).getDate();
        let startDow = first.getDay(); // 0=So
        startDow = startDow === 0 ? 6 : startDow - 1; // Mo=0
        const todayStr = `${today.getFullYear()}-${String(today.getMonth()+1).padStart(2,'0')}-${String(today.getDate()).padStart(2,'0')}`;

        let html = '<div style="display:grid;grid-template-columns:repeat(7,1fr);gap:2px;font-size:13px">';
        DAYS.forEach(d => html += `<div style="text-align:center;font-weight:600;padding:6px 0;color:var(--text-muted)">${d}</div>`);

        for (let i = 0; i < startDow; i++) html += '<div></div>';

        for (let d = 1; d <= lastDay; d++) {
            const dateStr = `${year}-${String(month+1).padStart(2,'0')}-${String(d).padStart(2,'0')}`;
            const isToday = dateStr === todayStr;
            const posts = calData[dateStr] || [];
            const bg = isToday ? 'background:rgba(59,130,246,.08);' : '';
            const border = isToday ? 'border:2px solid var(--primary);' : 'border:1px solid var(--border);';

            html += `<div class="cal-day" data-date="${dateStr}" style="${bg}${border}border-radius:8px;min-height:70px;padding:4px;cursor:pointer;transition:background .15s" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='${isToday?'rgba(59,130,246,.08)':''}'">`
            html += `<div style="font-weight:${isToday?'700':'500'};font-size:12px;${isToday?'color:var(--primary)':''}">${d}</div>`;
            posts.forEach(p => {
                const c = statusColor[p.status] || '#9ca3af';
                html += `<div class="cal-post" data-id="${p.id}" style="background:${c}20;border-left:3px solid ${c};border-radius:4px;padding:2px 4px;margin-top:2px;font-size:11px;line-height:1.3;cursor:pointer;overflow:hidden;white-space:nowrap;text-overflow:ellipsis" title="${H.esc(p.content)}">${H.esc(p.content.substring(0,30))}</div>`;
            });
            html += '</div>';
        }
        html += '</div>';
        el.querySelector('#cal-grid').innerHTML = html;

        // Day click → new post for that date
        el.querySelectorAll('.cal-day').forEach(d => {
            d.addEventListener('click', e => {
                if (e.target.closest('.cal-post')) return;
                openModal(null, d.dataset.date);
            });
        });
        // Post click → edit
        el.querySelectorAll('.cal-post').forEach(p => {
            p.addEventListener('click', e => {
                e.stopPropagation();
                const id = p.dataset.id;
                const date = p.closest('.cal-day').dataset.date;
                const posts = calData[date] || [];
                const post = posts.find(x => String(x.id) === String(id));
                if (post) openModal(post, date);
            });
        });
    }

    function openModal(post, date) {
        editId = post?.id || null;
        const overlay = el.querySelector('#cal-modal-overlay');
        overlay.style.display = 'flex';
        el.querySelector('#modal-title').textContent = editId ? 'Post bearbeiten' : 'Post planen';
        el.querySelector('#modal-content').value = post?.full_content || '';
        el.querySelector('#modal-date').value = date || '';
        el.querySelector('#modal-time').value = post ? post.scheduled_at.substring(11,16) : '09:00';
        el.querySelector('#modal-status').value = post?.status || 'scheduled';
        el.querySelector('#modal-delete').style.display = editId && post?.status !== 'published' ? 'inline-flex' : 'none';
        el.querySelector('#modal-publish-now').style.display = editId && post?.status !== 'published' ? 'inline-flex' : 'none';
        el.querySelector('#modal-save').style.display = post?.status === 'published' ? 'none' : 'inline-flex';
        el.querySelector('#modal-status').disabled = post?.status === 'published';
    }

    function closeModal() { el.querySelector('#cal-modal-overlay').style.display = 'none'; editId = null; }

    el.querySelector('#modal-cancel').onclick = closeModal;
    el.querySelector('#cal-modal-overlay').addEventListener('click', e => { if (e.target === el.querySelector('#cal-modal-overlay')) closeModal(); });

    el.querySelector('#modal-save').onclick = async () => {
        const content = el.querySelector('#modal-content').value.trim();
        if (!content) { Toast.error('Inhalt erforderlich'); return; }
        const scheduled_at = `${el.querySelector('#modal-date').value} ${el.querySelector('#modal-time').value}:00`;
        const status = el.querySelector('#modal-status').value;
        const btn = el.querySelector('#modal-save'); btn.disabled = true;

        if (editId) {
            await API.patch(`/admin/scheduled-posts/${editId}`, { content, scheduled_at, status });
            Toast.success('Aktualisiert');
        } else {
            await API.post('/admin/scheduled-posts', { content, scheduled_at, status });
            Toast.success('Post geplant!');
        }
        btn.disabled = false; closeModal(); loadMonth();
    };

    el.querySelector('#modal-delete').onclick = async () => {
        if (!confirm('Geplanten Post löschen?')) return;
        await API.del(`/admin/scheduled-posts/${editId}`);
        Toast.success('Gelöscht'); closeModal(); loadMonth();
    };

    el.querySelector('#modal-publish-now').onclick = async () => {
        if (!confirm('Jetzt sofort veröffentlichen?')) return;
        await API.post(`/admin/scheduled-posts/${editId}/publish`);
        Toast.success('Veröffentlicht!'); closeModal(); loadMonth();
    };

    el.querySelector('#modal-ai').onclick = async () => {
        const ta = el.querySelector('#modal-content');
        const text = ta.value.trim(); if (!text) { Toast.error('Schreibe zuerst etwas'); return; }
        const btn = el.querySelector('#modal-ai'); btn.disabled = true; btn.textContent = '⏳...';
        try {
            const res = await API.post('/chat/message', { message: `Verbessere diesen Community-Post. Mach ihn klarer, engagierender und fuege passende Hashtags hinzu. Antworte NUR mit dem verbesserten Text:\n\n${text}`, agent: 'coach' });
            if (res?.message) { ta.value = res.message; Toast.success('Verbessert!'); }
        } catch { Toast.error('KI nicht verfuegbar'); }
        btn.disabled = false; btn.textContent = '✨ KI';
    };

    el.querySelector('#cal-new-post').onclick = () => {
        const todayStr = `${today.getFullYear()}-${String(today.getMonth()+1).padStart(2,'0')}-${String(today.getDate()).padStart(2,'0')}`;
        openModal(null, todayStr);
    };

    el.querySelector('#cal-prev').onclick = () => { month--; if (month < 0) { month = 11; year--; } loadMonth(); };
    el.querySelector('#cal-next').onclick = () => { month++; if (month > 11) { month = 0; year++; } loadMonth(); };

    await loadMonth();
}, { auth: true, role: 'admin' });
