/**
 * glulando SPA — SmartBooking v1
 * Admin: Slot-Verwaltung + Terminübersicht + Stats
 * Member: Termin buchen beim Admin
 */

// ══════════════════════════════════════════
// ADMIN: Buchungsverwaltung
// ══════════════════════════════════════════

Router.add('/admin/booking', async (params, el) => {
    Layout.setTitle('SmartBooking');
    el.innerHTML = `
    <div class="page-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:24px">
        <div>
            <h1 style="font-size:24px;font-weight:700;margin:0">📅 SmartBooking</h1>
            <p style="color:var(--text-muted,#6B7280);margin:4px 0 0;font-size:14px">Verwalte deine Buchungsslots & Termine</p>
        </div>
        <button class="btn btn-primary" id="btn-new-slot" style="display:inline-flex;align-items:center;gap:6px">
            <span style="font-size:18px">+</span> Neuer Slot
        </button>
    </div>
    <div id="booking-stats" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px;margin-bottom:24px"></div>
    <div style="display:flex;gap:8px;margin-bottom:16px;flex-wrap:wrap">
        <button class="btn btn-sm tab-btn active" data-tab="slots">Buchungsslots</button>
        <button class="btn btn-sm tab-btn" data-tab="appointments">Termine</button>
    </div>
    <div id="tab-slots"></div>
    <div id="tab-appointments" style="display:none"></div>`;

    // Tabs
    el.querySelectorAll('.tab-btn').forEach(b => b.addEventListener('click', () => {
        el.querySelectorAll('.tab-btn').forEach(t => t.classList.remove('active'));
        b.classList.add('active');
        document.getElementById('tab-slots').style.display = b.dataset.tab === 'slots' ? '' : 'none';
        document.getElementById('tab-appointments').style.display = b.dataset.tab === 'appointments' ? '' : 'none';
        if (b.dataset.tab === 'appointments') loadAppointments();
    }));

    el.querySelector('#btn-new-slot').addEventListener('click', () => showSlotModal());
    loadStats(); loadSlots();

    async function loadStats() {
        try {
            const r = await API.get('/admin/booking/stats');
            const d = r.overview || {};
            document.getElementById('booking-stats').innerHTML = [
                statCard('📊', 'Gesamt', d.total || 0),
                statCard('📅', 'Anstehend', d.upcoming || 0, '#2563EB'),
                statCard('✅', 'Abgeschlossen', d.completed || 0, '#059669'),
                statCard('❌', 'Storniert', d.cancelled || 0, '#DC2626'),
            ].join('');
        } catch(e) { console.warn('Stats error', e); }
    }

    async function loadSlots() {
        const container = document.getElementById('tab-slots');
        try {
            const r = await API.get('/admin/booking/slots');
            const slots = r.slots || [];
            if (!slots.length) {
                container.innerHTML = `<div style="text-align:center;padding:48px;color:var(--text-muted)">
                    <div style="font-size:48px;margin-bottom:12px">📅</div>
                    <h3>Noch keine Buchungsslots</h3>
                    <p style="margin:8px 0 16px">Erstelle deinen ersten Slot, damit Kunden Termine buchen können.</p>
                    <button class="btn btn-primary" onclick="document.getElementById('btn-new-slot').click()">Ersten Slot erstellen</button>
                </div>`;
                return;
            }
            container.innerHTML = `<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:16px">
                ${slots.map(s => slotCard(s)).join('')}
            </div>`;
            container.querySelectorAll('.slot-edit').forEach(b => b.addEventListener('click', () => {
                const slot = slots.find(s => s.id == b.dataset.id);
                if (slot) showSlotModal(slot);
            }));
            container.querySelectorAll('.slot-delete').forEach(b => b.addEventListener('click', async () => {
                if (!confirm('Slot wirklich löschen? Zukünftige Termine werden storniert.')) return;
                await API.delete(`/admin/booking/slots/${b.dataset.id}`);
                loadSlots(); loadStats();
            }));
            container.querySelectorAll('.slot-copy').forEach(b => {
                b.addEventListener('click', () => {
                    const slug = b.dataset.slug;
                    const url = `${location.origin}/booking/${slug}`;
                    navigator.clipboard.writeText(url).then(() => Toast.show('Link kopiert!', 'success'));
                });
            });
        } catch(e) { container.innerHTML = '<p style="color:red">Fehler beim Laden.</p>'; }
    }

    async function loadAppointments() {
        const container = document.getElementById('tab-appointments');
        container.innerHTML = '<div style="text-align:center;padding:24px"><div class="spinner" style="width:24px;height:24px;border:2px solid #ddd;border-top-color:#1E40AF;border-radius:50%;animation:spin .6s linear infinite;margin:0 auto"></div></div>';
        try {
            const r = await API.get('/admin/booking/appointments');
            const appts = r.appointments || [];
            if (!appts.length) { container.innerHTML = '<p style="text-align:center;padding:32px;color:var(--text-muted)">Keine anstehenden Termine.</p>'; return; }
            container.innerHTML = `<div style="overflow-x:auto"><table class="data-table" style="width:100%;border-collapse:collapse;font-size:14px">
                <thead><tr style="text-align:left;border-bottom:2px solid var(--border,#E5E7EB)">
                    <th style="padding:10px 12px">Datum</th><th style="padding:10px 12px">Zeit</th>
                    <th style="padding:10px 12px">Name</th><th style="padding:10px 12px">Email</th>
                    <th style="padding:10px 12px">Typ</th><th style="padding:10px 12px">Status</th>
                    <th style="padding:10px 12px">Aktion</th>
                </tr></thead>
                <tbody>${appts.map(a => `<tr style="border-bottom:1px solid var(--border,#E5E7EB)">
                    <td style="padding:10px 12px;white-space:nowrap">${formatDate(a.booked_date)}</td>
                    <td style="padding:10px 12px">${a.booked_time_start?.slice(0,5)} – ${a.booked_time_end?.slice(0,5)}</td>
                    <td style="padding:10px 12px;font-weight:500">${esc(a.booker_name)}</td>
                    <td style="padding:10px 12px;color:var(--text-muted)">${esc(a.booker_email)}</td>
                    <td style="padding:10px 12px">${esc(a.slot_title || '')}</td>
                    <td style="padding:10px 12px">${statusBadge(a.status)}</td>
                    <td style="padding:10px 12px">${a.status === 'confirmed' ? `
                        <select class="appt-action" data-id="${a.id}" style="padding:4px 8px;border-radius:6px;border:1px solid var(--border);font-size:13px;background:var(--bg-primary,#fff)">
                            <option value="">—</option><option value="completed">✅ Erledigt</option>
                            <option value="no_show">👻 No-Show</option><option value="cancelled">❌ Stornieren</option>
                        </select>` : '—'}</td>
                </tr>`).join('')}</tbody></table></div>`;
            container.querySelectorAll('.appt-action').forEach(sel => sel.addEventListener('change', async () => {
                if (!sel.value) return;
                await API.patch(`/admin/booking/appointments/${sel.dataset.id}`, { status: sel.value });
                Toast.show('Status aktualisiert', 'success');
                loadAppointments(); loadStats();
            }));
        } catch(e) { container.innerHTML = '<p style="color:red">Fehler beim Laden.</p>'; }
    }

    function showSlotModal(slot = null) {
        const isEdit = !!slot;
        const days = (slot?.available_days || 'mon,tue,wed,thu,fri').split(',');
        const dayLabels = {mon:'Mo',tue:'Di',wed:'Mi',thu:'Do',fri:'Fr',sat:'Sa',sun:'So'};
        const overlay = document.createElement('div');
        overlay.className = 'modal-overlay';
        overlay.innerHTML = `<div class="modal" style="max-width:520px;max-height:90vh;overflow-y:auto">
            <div class="modal-header"><h3>${isEdit ? 'Slot bearbeiten' : 'Neuer Buchungsslot'}</h3>
                <button class="btn-close" style="background:none;border:none;font-size:20px;cursor:pointer">✕</button></div>
            <div class="modal-body" style="display:flex;flex-direction:column;gap:14px">
                <div><label style="font-size:13px;font-weight:500;display:block;margin-bottom:4px">Titel</label>
                    <input id="sf-title" class="input" value="${esc(slot?.title || 'Erstgespräch')}" style="width:100%"></div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                    <div><label style="font-size:13px;font-weight:500;display:block;margin-bottom:4px">Dauer (Min.)</label>
                        <input id="sf-duration" type="number" class="input" value="${slot?.duration_minutes || 30}" min="10" max="180" style="width:100%"></div>
                    <div><label style="font-size:13px;font-weight:500;display:block;margin-bottom:4px">Puffer (Min.)</label>
                        <input id="sf-buffer" type="number" class="input" value="${slot?.buffer_minutes || 15}" min="0" max="60" style="width:100%"></div>
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                    <div><label style="font-size:13px;font-weight:500;display:block;margin-bottom:4px">Von</label>
                        <input id="sf-start" type="time" class="input" value="${slot?.available_hours_start?.slice(0,5) || '09:00'}" style="width:100%"></div>
                    <div><label style="font-size:13px;font-weight:500;display:block;margin-bottom:4px">Bis</label>
                        <input id="sf-end" type="time" class="input" value="${slot?.available_hours_end?.slice(0,5) || '18:00'}" style="width:100%"></div>
                </div>
                <div><label style="font-size:13px;font-weight:500;display:block;margin-bottom:6px">Verfügbare Tage</label>
                    <div style="display:flex;gap:6px;flex-wrap:wrap">
                        ${Object.entries(dayLabels).map(([k,v]) => `<label style="display:flex;align-items:center;gap:4px;padding:6px 10px;border-radius:8px;border:1px solid var(--border);cursor:pointer;font-size:13px">
                            <input type="checkbox" class="sf-day" value="${k}" ${days.includes(k)?'checked':''}> ${v}
                        </label>`).join('')}
                    </div></div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                    <div><label style="font-size:13px;font-weight:500;display:block;margin-bottom:4px">Max. Buchungen/Tag</label>
                        <input id="sf-max" type="number" class="input" value="${slot?.max_bookings_per_day || 5}" min="1" max="20" style="width:100%"></div>
                    <div><label style="font-size:13px;font-weight:500;display:block;margin-bottom:4px">Slug</label>
                        <input id="sf-slug" class="input" value="${esc(slot?.booking_page_slug || '')}" placeholder="auto" style="width:100%"></div>
                </div>
                <label style="display:flex;align-items:center;gap:8px;font-size:13px">
                    <input type="checkbox" id="sf-free" ${(slot?.is_free ?? 1) ? 'checked' : ''}> Kostenlos
                </label>
                <div id="sf-price-wrap" style="${(slot?.is_free ?? 1) ? 'display:none' : ''}">
                    <label style="font-size:13px;font-weight:500;display:block;margin-bottom:4px">Preis (€)</label>
                    <input id="sf-price" type="number" class="input" value="${slot?.price_eur || 0}" min="0" step="0.01" style="width:100%">
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary modal-cancel">Abbrechen</button>
                <button class="btn btn-primary modal-save">${isEdit ? 'Speichern' : 'Erstellen'}</button>
            </div>
        </div>`;
        document.body.appendChild(overlay);
        overlay.querySelector('#sf-free').addEventListener('change', e => {
            overlay.querySelector('#sf-price-wrap').style.display = e.target.checked ? 'none' : '';
        });
        overlay.querySelector('.btn-close').addEventListener('click', () => overlay.remove());
        overlay.querySelector('.modal-cancel').addEventListener('click', () => overlay.remove());
        overlay.addEventListener('click', e => { if (e.target === overlay) overlay.remove(); });
        overlay.querySelector('.modal-save').addEventListener('click', async () => {
            const body = {
                title: overlay.querySelector('#sf-title').value,
                duration_minutes: +overlay.querySelector('#sf-duration').value,
                buffer_minutes: +overlay.querySelector('#sf-buffer').value,
                available_hours_start: overlay.querySelector('#sf-start').value,
                available_hours_end: overlay.querySelector('#sf-end').value,
                available_days: [...overlay.querySelectorAll('.sf-day:checked')].map(c=>c.value).join(','),
                max_bookings_per_day: +overlay.querySelector('#sf-max').value,
                is_free: overlay.querySelector('#sf-free').checked ? 1 : 0,
                price_eur: overlay.querySelector('#sf-free').checked ? 0 : +overlay.querySelector('#sf-price').value,
                booking_page_slug: overlay.querySelector('#sf-slug').value || undefined,
            };
            try {
                if (isEdit) await API.patch(`/admin/booking/slots/${slot.id}`, body);
                else await API.post('/admin/booking/slots', body);
                Toast.show(isEdit ? 'Slot aktualisiert' : 'Slot erstellt', 'success');
                overlay.remove(); loadSlots(); loadStats();
            } catch(e) { Toast.show(e.message || 'Fehler', 'error'); }
        });
    }
}, { auth: true, admin: true });

// ══════════════════════════════════════════
// MEMBER: Termin buchen
// ══════════════════════════════════════════

Router.add('/booking/{slug}', async (params, el) => {
    Layout.setTitle('Termin buchen');
    el.innerHTML = '<div style="max-width:600px;margin:0 auto;padding:16px"><div style="text-align:center;padding:48px"><div class="spinner" style="width:32px;height:32px;border:3px solid #ddd;border-top-color:#1E40AF;border-radius:50%;animation:spin .6s linear infinite;margin:0 auto"></div></div></div>';
    try {
        const r = await API.get(`/booking/${params.slug}/available`);
        const info = r.slot_info;
        const avail = r.available || [];
        let selectedDate = null, selectedTime = null;

        el.innerHTML = `<div style="max-width:600px;margin:0 auto;padding:16px">
            <div style="text-align:center;margin-bottom:24px">
                <div style="font-size:40px;margin-bottom:8px">📅</div>
                <h1 style="font-size:22px;font-weight:700;margin:0">${esc(info.title)}</h1>
                <p style="color:var(--text-muted);margin:6px 0 0;font-size:14px">${info.duration} Min. · ${info.is_free ? 'Kostenlos' : info.price.toFixed(2) + ' €'} · ${info.timezone}</p>
            </div>
            ${!avail.length ? '<p style="text-align:center;color:var(--text-muted);padding:32px">Aktuell keine freien Termine verfügbar.</p>' : `
            <div id="bk-dates" style="display:flex;gap:8px;overflow-x:auto;padding-bottom:8px;margin-bottom:16px">
                ${avail.map(d => `<button class="btn btn-sm bk-date" data-date="${d.date}" style="white-space:nowrap;min-width:80px;flex-shrink:0">${formatDateShort(d.date)}</button>`).join('')}
            </div>
            <div id="bk-times" style="margin-bottom:20px"></div>
            <div id="bk-form" style="display:none">
                <h3 style="font-size:16px;margin-bottom:12px">Deine Daten</h3>
                <div style="display:flex;flex-direction:column;gap:10px">
                    <input id="bk-name" class="input" placeholder="Dein Name *" style="width:100%">
                    <input id="bk-email" type="email" class="input" placeholder="Deine E-Mail *" style="width:100%">
                    <input id="bk-phone" type="tel" class="input" placeholder="Telefon (optional)" style="width:100%">
                    <textarea id="bk-notes" class="input" placeholder="Nachricht (optional)" rows="3" style="width:100%;resize:vertical"></textarea>
                    <button class="btn btn-primary" id="bk-submit" style="width:100%;padding:12px">Termin buchen</button>
                </div>
            </div>`}
            <div id="bk-success" style="display:none;text-align:center;padding:32px">
                <div style="font-size:48px;margin-bottom:12px">🎉</div>
                <h2 style="font-size:20px;margin:0 0 8px">Termin gebucht!</h2>
                <p id="bk-confirm-text" style="color:var(--text-muted)"></p>
            </div>
        </div>`;

        // Date selection
        el.querySelectorAll('.bk-date').forEach(btn => btn.addEventListener('click', () => {
            el.querySelectorAll('.bk-date').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            selectedDate = btn.dataset.date;
            selectedTime = null;
            const day = avail.find(d => d.date === selectedDate);
            const timesEl = document.getElementById('bk-times');
            timesEl.innerHTML = `<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(100px,1fr));gap:8px">
                ${(day?.slots || []).map(s => `<button class="btn btn-sm bk-time" data-time="${s.start}" style="text-align:center">${s.start} – ${s.end}</button>`).join('')}
            </div>`;
            document.getElementById('bk-form').style.display = 'none';
            timesEl.querySelectorAll('.bk-time').forEach(tb => tb.addEventListener('click', () => {
                timesEl.querySelectorAll('.bk-time').forEach(t => t.classList.remove('active'));
                tb.classList.add('active');
                selectedTime = tb.dataset.time;
                document.getElementById('bk-form').style.display = '';
            }));
        }));

        // Submit
        el.querySelector('#bk-submit')?.addEventListener('click', async () => {
            const name = el.querySelector('#bk-name').value.trim();
            const email = el.querySelector('#bk-email').value.trim();
            if (!name || !email) { Toast.show('Name und Email sind Pflichtfelder', 'error'); return; }
            if (!selectedDate || !selectedTime) { Toast.show('Bitte Datum und Uhrzeit wählen', 'error'); return; }
            const btn = el.querySelector('#bk-submit');
            btn.disabled = true; btn.textContent = 'Wird gebucht...';
            try {
                const res = await API.post(`/booking/${params.slug}/book`, {
                    name, email, date: selectedDate, time: selectedTime,
                    phone: el.querySelector('#bk-phone').value.trim() || null,
                    notes: el.querySelector('#bk-notes').value.trim() || null,
                });
                document.getElementById('bk-form').style.display = 'none';
                document.getElementById('bk-dates').style.display = 'none';
                document.getElementById('bk-times').style.display = 'none';
                const successEl = document.getElementById('bk-success');
                successEl.style.display = '';
                document.getElementById('bk-confirm-text').textContent = `${formatDate(selectedDate)} um ${res.time} Uhr. Bestätigung an ${email}.`;
            } catch(e) { Toast.show(e.message || 'Fehler beim Buchen', 'error'); btn.disabled = false; btn.textContent = 'Termin buchen'; }
        });
    } catch(e) { el.innerHTML = `<div style="text-align:center;padding:48px"><h3>Buchungsseite nicht gefunden</h3><p style="color:var(--text-muted)">${esc(e.message||'')}</p></div>`; }
}, { auth: false });

// ══════════════════════════════════════════
// HELPERS
// ══════════════════════════════════════════

function statCard(icon, label, value, color) {
    return `<div style="background:var(--bg-primary,#fff);border:1px solid var(--border,#E5E7EB);border-radius:12px;padding:16px;text-align:center">
        <div style="font-size:24px">${icon}</div>
        <div style="font-size:24px;font-weight:700;margin:4px 0;${color?'color:'+color:''}">${value}</div>
        <div style="font-size:12px;color:var(--text-muted)">${label}</div>
    </div>`;
}

function slotCard(s) {
    const dayMap = {mon:'Mo',tue:'Di',wed:'Mi',thu:'Do',fri:'Fr',sat:'Sa',sun:'So'};
    const days = (s.available_days||'').split(',').map(d=>dayMap[d]||d).join(', ');
    return `<div style="background:var(--bg-primary,#fff);border:1px solid var(--border,#E5E7EB);border-radius:12px;padding:16px;position:relative">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:10px">
            <div>
                <h3 style="font-size:16px;font-weight:600;margin:0">${esc(s.title)}</h3>
                <p style="font-size:13px;color:var(--text-muted);margin:2px 0 0">${s.duration_minutes} Min. · ${s.is_free?'Kostenlos':parseFloat(s.price_eur).toFixed(2)+' €'}</p>
            </div>
            <span style="padding:3px 8px;border-radius:20px;font-size:11px;font-weight:600;background:${s.active?'#DCFCE7;color:#166534':'#FEE2E2;color:#991B1B'}">${s.active?'Aktiv':'Inaktiv'}</span>
        </div>
        <div style="font-size:13px;color:var(--text-muted);margin-bottom:12px">
            <div>🕐 ${s.available_hours_start?.slice(0,5)} – ${s.available_hours_end?.slice(0,5)}</div>
            <div>📆 ${days}</div>
            <div>👥 Max. ${s.max_bookings_per_day}/Tag · ⏱ ${s.buffer_minutes} Min. Puffer</div>
        </div>
        <div style="display:flex;gap:6px;flex-wrap:wrap">
            <button class="btn btn-sm slot-copy" data-slug="${esc(s.booking_page_slug||'')}" title="Buchungslink kopieren">🔗 Link</button>
            <button class="btn btn-sm slot-edit" data-id="${s.id}">✏️ Bearbeiten</button>
            <button class="btn btn-sm slot-delete" data-id="${s.id}" style="color:#DC2626">🗑️ Löschen</button>
        </div>
    </div>`;
}

function statusBadge(s) {
    const m = {confirmed:['#DBEAFE','#1E40AF','Bestätigt'],completed:['#DCFCE7','#166534','Erledigt'],cancelled:['#FEE2E2','#991B1B','Storniert'],no_show:['#FEF3C7','#92400E','No-Show']};
    const [bg,c,l] = m[s] || ['#F3F4F6','#6B7280',s];
    return `<span style="padding:3px 8px;border-radius:20px;font-size:11px;font-weight:600;background:${bg};color:${c}">${l}</span>`;
}

function formatDate(d) { if(!d) return ''; const p=d.split('-'); return `${p[2]}.${p[1]}.${p[0]}`; }
function formatDateShort(d) {
    const dt = new Date(d+'T12:00:00');
    const days = ['So','Mo','Di','Mi','Do','Fr','Sa'];
    return `${days[dt.getDay()]} ${dt.getDate()}.${dt.getMonth()+1}.`;
}
function esc(s) { if(!s) return ''; const d=document.createElement('div'); d.textContent=s; return d.innerHTML; }
