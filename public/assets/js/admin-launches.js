/**
 * glulando — Admin Launch Manager v1.1
 * v1.1: + voice_samples (Stilvorlagen) + checkout_url (segment-spezifischer CTA)
 * v1.0: KI-Launch-Mail-Engine UI
 * Route: /admin/launches
 */

Router.add('/admin/launches', async function PageLaunches(_, el) {
    Layout.setTitle('Launches');

    if (!document.getElementById('lnch-style')) {
        const st = document.createElement('style'); st.id = 'lnch-style';
        st.textContent = `
.lnch-grid{display:grid;grid-template-columns:1fr;gap:12px}
@media(min-width:768px){.lnch-grid{grid-template-columns:repeat(2,1fr)}}
.lnch-card{padding:16px;border:1px solid var(--border);border-radius:12px;background:var(--bg-card,#fff);transition:transform .15s,box-shadow .15s;cursor:pointer}
.lnch-card:hover{transform:translateY(-2px);box-shadow:0 4px 12px rgba(0,0,0,.08)}
.lnch-badge{display:inline-block;padding:3px 10px;border-radius:12px;font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.4px}
.lnch-bar{height:8px;background:rgba(0,0,0,.06);border-radius:4px;overflow:hidden;margin:8px 0}
.lnch-bar>div{height:100%;background:linear-gradient(90deg,#4f46e5,#8b5cf6);transition:width .3s}
.lnch-row{display:flex;justify-content:space-between;align-items:center;font-size:12px;color:var(--text-muted);margin-top:4px}
.lnch-stat{padding:14px;background:rgba(79,70,229,.06);border-radius:10px;text-align:center}
.lnch-stat-val{font-size:22px;font-weight:700;color:#4f46e5;line-height:1}
.lnch-stat-lbl{font-size:11px;color:var(--text-muted);margin-top:4px;text-transform:uppercase;letter-spacing:.4px}
.lnch-modal{position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:999;display:flex;align-items:center;justify-content:center;padding:16px;backdrop-filter:blur(4px)}
.lnch-modal-inner{max-width:560px;width:100%;max-height:90dvh;overflow-y:auto;background:var(--bg-card,#fff);border-radius:16px;padding:24px}
@media(max-width:480px){.lnch-modal{padding:0;align-items:flex-end}.lnch-modal-inner{max-height:95dvh;border-radius:16px 16px 0 0}}
.lnch-form-row{margin-bottom:14px}
.lnch-form-row label{display:block;font-size:12px;color:var(--text-muted);margin-bottom:4px;font-weight:500}
.lnch-form-row .form-input,.lnch-form-row .form-textarea{border-radius:10px}
.lnch-hint{font-size:11px;color:var(--text-muted);margin-top:4px;line-height:1.4}`;
        document.head.appendChild(st);
    }

    const STATUS_COLORS = {
        draft: { bg: 'rgba(148,163,184,.15)', col: '#64748b', label: 'Entwurf' },
        prelaunch: { bg: 'rgba(59,130,246,.15)', col: '#3b82f6', label: 'Pre-Launch' },
        active: { bg: 'rgba(34,197,94,.15)', col: '#16a34a', label: 'Aktiv' },
        sold_out: { bg: 'rgba(245,158,11,.15)', col: '#d97706', label: 'Ausverkauft' },
        closed: { bg: 'rgba(0,0,0,.08)', col: '#475569', label: 'Beendet' },
    };

    el.innerHTML = `
    <div class="flex justify-between items-center" style="margin-bottom:16px;flex-wrap:wrap;gap:8px">
        <div>
            <h1 style="margin:0;font-size:24px;font-weight:700">🚀 Launches</h1>
            <p class="text-muted" style="margin:4px 0 0;font-size:13px">KI-personalisierte Launch-Mails an deine Community</p>
        </div>
        <button class="btn btn-primary btn-sm" id="lnch-new" style="border-radius:10px">${icon('plus')} Launch erstellen</button>
    </div>
    <div id="lnch-list" class="lnch-grid"><div class="text-muted text-sm">Lade...</div></div>`;

    function fmtDate(s) {
        if (!s) return '–';
        const d = new Date(s.replace(' ', 'T'));
        return d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: '2-digit' }) + ' ' +
               d.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' });
    }

    async function loadList() {
        const res = await API.get('/admin/launches');
        const list = res?.launches || [];
        const wrap = el.querySelector('#lnch-list');
        if (!list.length) {
            wrap.innerHTML = `<div class="card"><div class="card-body text-center" style="padding:32px"><div style="font-size:48px;margin-bottom:8px">🎯</div><h3 style="margin:0 0 8px">Noch kein Launch</h3><p class="text-muted text-sm">Erstelle deinen ersten Launch — die KI-Engine schreibt personalisierte Mails an deine Community.</p></div></div>`;
            return;
        }
        wrap.innerHTML = list.map(l => {
            const sc = STATUS_COLORS[l.status] || STATUS_COLORS.draft;
            const pct = l.seats_total > 0 ? Math.round(l.seats_sold / l.seats_total * 100) : 0;
            return `<div class="lnch-card" data-id="${l.id}">
                <div class="flex justify-between items-start" style="gap:8px;margin-bottom:8px">
                    <div style="flex:1;min-width:0">
                        <div style="font-weight:600;font-size:15px;line-height:1.3;word-break:break-word">${H.esc(l.name)}</div>
                        <div class="lnch-row">${fmtDate(l.starts_at)} → ${fmtDate(l.ends_at)}</div>
                    </div>
                    <span class="lnch-badge" style="background:${sc.bg};color:${sc.col}">${sc.label}</span>
                </div>
                <div class="lnch-bar"><div style="width:${pct}%"></div></div>
                <div class="lnch-row"><span><strong style="color:var(--text);font-size:13px">${l.seats_sold} / ${l.seats_total}</strong> Plätze</span><span>${l.seats_remaining} frei${l.wave > 1 ? ` · Welle ${l.wave}` : ''}</span></div>
            </div>`;
        }).join('');
        wrap.querySelectorAll('.lnch-card').forEach(c => c.onclick = () => openDetail(+c.dataset.id));
    }

    function openModal(launch) {
        const m = document.createElement('div'); m.className = 'lnch-modal';
        const isEdit = !!launch;
        m.innerHTML = `<div class="lnch-modal-inner">
            <div class="flex justify-between items-center" style="margin-bottom:16px">
                <h3 style="margin:0;font-size:18px">${isEdit ? 'Launch bearbeiten' : 'Neuer Launch'}</h3>
                <button class="btn btn-ghost btn-sm" id="lm-close" style="width:32px;height:32px;padding:0;border-radius:50%">✕</button>
            </div>
            <div class="lnch-form-row"><label>Name *</label><input class="form-input" id="lm-name" placeholder="z.B. Insider Launch Juni 2026" value="${H.esc(launch?.name || '')}"></div>
            <div class="lnch-form-row"><label>Was wird angeboten? (für die KI)</label><textarea class="form-textarea" id="lm-desc" rows="3" placeholder="Premium-Zugang zur Insider-Community mit ...">${H.esc(launch?.product_description || '')}</textarea>
                <div class="lnch-hint">Je konkreter du das beschreibst, desto besser werden die Mails.</div></div>
            <div class="lnch-form-row"><label>Salespage / Info-Link</label><input class="form-input" id="lm-url" placeholder="https://..." value="${H.esc(launch?.product_url || '')}"></div>
            <div class="lnch-form-row"><label>Direkter Checkout-Link (optional)</label><input class="form-input" id="lm-checkout" placeholder="https://digistore24.com/..." value="${H.esc(launch?.checkout_url || '')}">
                <div class="lnch-hint">Wenn gesetzt: hot_lead/warm_lead bekommen den Checkout-Link, alle anderen die Salespage.</div></div>
            <div class="lnch-form-row"><label>Tonalität (kurze Anweisung)</label><input class="form-input" id="lm-tone" placeholder="persönlich, ehrlich, kein Marketing-Geschwurbel" value="${H.esc(launch?.tone || '')}"></div>
            <div class="lnch-form-row"><label>Stilvorlagen — wie schreibst du selbst?</label>
                <textarea class="form-textarea" id="lm-voice" rows="6" placeholder="Füge 1–3 echte Posts/Mails von dir ein (komplett kopiert). Die KI nutzt sie als Stilreferenz — nicht als Inhalt.">${H.esc(launch?.voice_samples || '')}</textarea>
                <div class="lnch-hint">Wichtigstes Feld für authentische Mails. Je mehr Original-Text, desto mehr klingst du nach dir.</div></div>
            <div class="flex gap-3" style="flex-wrap:wrap">
                <div class="lnch-form-row" style="flex:1;min-width:140px"><label>Pre-Launch ab *</label><input type="datetime-local" class="form-input" id="lm-pre" value="${(launch?.prelaunch_starts_at || '').replace(' ', 'T').substring(0,16)}"></div>
                <div class="lnch-form-row" style="flex:1;min-width:140px"><label>Launch-Start *</label><input type="datetime-local" class="form-input" id="lm-start" value="${(launch?.starts_at || '').replace(' ', 'T').substring(0,16)}"></div>
            </div>
            <div class="flex gap-3" style="flex-wrap:wrap">
                <div class="lnch-form-row" style="flex:1;min-width:140px"><label>Launch-Ende *</label><input type="datetime-local" class="form-input" id="lm-end" value="${(launch?.ends_at || '').replace(' ', 'T').substring(0,16)}"></div>
                <div class="lnch-form-row" style="flex:1;min-width:100px"><label>Plätze gesamt</label><input type="number" min="1" class="form-input" id="lm-seats" value="${launch?.seats_total || 100}"></div>
            </div>
            <div class="flex gap-2 justify-end" style="margin-top:16px;flex-wrap:wrap">
                <button class="btn btn-ghost btn-sm" id="lm-cancel" style="border-radius:10px">Abbrechen</button>
                <button class="btn btn-primary btn-sm" id="lm-save" style="border-radius:10px">${isEdit ? 'Speichern' : 'Erstellen'}</button>
            </div>
        </div>`;
        document.body.appendChild(m);
        const close = () => m.remove();
        m.querySelector('#lm-close').onclick = close;
        m.querySelector('#lm-cancel').onclick = close;
        m.addEventListener('click', e => { if (e.target === m) close(); });
        m.querySelector('#lm-save').onclick = async () => {
            const body = {
                name: m.querySelector('#lm-name').value.trim(),
                product_description: m.querySelector('#lm-desc').value.trim(),
                product_url: m.querySelector('#lm-url').value.trim(),
                checkout_url: m.querySelector('#lm-checkout').value.trim(),
                tone: m.querySelector('#lm-tone').value.trim(),
                voice_samples: m.querySelector('#lm-voice').value.trim(),
                prelaunch_starts_at: m.querySelector('#lm-pre').value.replace('T', ' ') + ':00',
                starts_at: m.querySelector('#lm-start').value.replace('T', ' ') + ':00',
                ends_at: m.querySelector('#lm-end').value.replace('T', ' ') + ':00',
                seats_total: +m.querySelector('#lm-seats').value || 100,
            };
            if (!body.name) { Toast.error('Name erforderlich'); return; }
            try {
                if (isEdit) await API.patch(`/admin/launches/${launch.id}`, body);
                else await API.post('/admin/launches', body);
                Toast.success(isEdit ? 'Aktualisiert' : 'Launch erstellt');
                close(); loadList();
            } catch (e) { Toast.error(e?.message || 'Fehler'); }
        };
    }

    async function openDetail(id) {
        const res = await API.get(`/admin/launches/${id}`);
        const l = res?.launch, s = res?.stats;
        if (!l) { Toast.error('Nicht gefunden'); return; }
        const sc = STATUS_COLORS[l.status] || STATUS_COLORS.draft;
        const pct = l.seats_total > 0 ? Math.round(l.seats_sold / l.seats_total * 100) : 0;
        const m = document.createElement('div'); m.className = 'lnch-modal';
        m.innerHTML = `<div class="lnch-modal-inner">
            <div class="flex justify-between items-start" style="gap:8px;margin-bottom:16px">
                <div style="flex:1"><h3 style="margin:0;font-size:18px;line-height:1.3">${H.esc(l.name)}</h3>
                <span class="lnch-badge" style="background:${sc.bg};color:${sc.col};margin-top:6px">${sc.label}${l.wave > 1 ? ' · Welle ' + l.wave : ''}</span></div>
                <button class="btn btn-ghost btn-sm" id="ld-close" style="width:32px;height:32px;padding:0;border-radius:50%">✕</button>
            </div>
            <div class="lnch-bar"><div style="width:${pct}%"></div></div>
            <div class="lnch-row" style="margin-bottom:16px"><span><strong>${l.seats_sold} / ${l.seats_total}</strong> Plätze (${pct}%)</span><span>${l.seats_remaining} frei</span></div>
            <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:8px;margin-bottom:16px">
                <div class="lnch-stat"><div class="lnch-stat-val">${s.mails_sent}</div><div class="lnch-stat-lbl">Mails versendet</div></div>
                <div class="lnch-stat"><div class="lnch-stat-val">${s.open_rate}%</div><div class="lnch-stat-lbl">Open-Rate</div></div>
                <div class="lnch-stat"><div class="lnch-stat-val">${s.click_rate}%</div><div class="lnch-stat-lbl">Click-Rate</div></div>
                <div class="lnch-stat"><div class="lnch-stat-val">${s.mails_clicked}</div><div class="lnch-stat-lbl">Klicks gesamt</div></div>
            </div>
            ${s.by_segment?.length ? `<div style="margin-bottom:16px"><div class="text-sm text-muted" style="margin-bottom:6px">Mails nach Segment</div>
                ${s.by_segment.map(b => `<div class="lnch-row" style="padding:6px 10px;background:rgba(0,0,0,.03);border-radius:6px;margin-bottom:3px"><span style="color:var(--text);font-size:12px">${H.esc(b.segment)}</span><span><strong>${b.count}</strong></span></div>`).join('')}</div>` : ''}
            <div class="lnch-form-row"><label>Status ändern</label>
                <select class="form-input" id="ld-status" style="border-radius:10px">
                    <option value="draft" ${l.status==='draft'?'selected':''}>Entwurf (KI pausiert)</option>
                    <option value="prelaunch" ${l.status==='prelaunch'?'selected':''}>Pre-Launch (Warm-up)</option>
                    <option value="active" ${l.status==='active'?'selected':''}>Aktiv (volle KI)</option>
                    <option value="sold_out" ${l.status==='sold_out'?'selected':''}>Ausverkauft</option>
                    <option value="closed" ${l.status==='closed'?'selected':''}>Beendet</option>
                </select>
            </div>
            <div class="lnch-form-row"><label>Plätze aufstocken (Welle ${l.wave + 1})</label>
                <div class="flex gap-2"><input type="number" min="1" class="form-input" id="ld-add" placeholder="z.B. 50" style="flex:1;border-radius:10px"><button class="btn btn-sm" id="ld-topup" style="border-radius:10px;background:#16a34a;color:#fff">+ Hinzufügen</button></div>
            </div>
            <div class="flex gap-2" style="flex-wrap:wrap;margin-top:16px;border-top:1px solid var(--border);padding-top:14px">
                <button class="btn btn-ghost btn-sm" id="ld-edit" style="border-radius:10px">${icon('edit')||'✏️'} Bearbeiten</button>
                <button class="btn btn-ghost btn-sm" id="ld-test" style="border-radius:10px">📨 Test-Mail</button>
                <button class="btn btn-ghost btn-sm text-danger" id="ld-del" style="border-radius:10px;margin-left:auto">🗑️</button>
            </div>
        </div>`;
        document.body.appendChild(m);
        const close = () => m.remove();
        m.querySelector('#ld-close').onclick = close;
        m.addEventListener('click', e => { if (e.target === m) close(); });
        m.querySelector('#ld-status').onchange = async (e) => {
            try { await API.patch(`/admin/launches/${id}`, { status: e.target.value }); Toast.success('Status geändert'); }
            catch (er) { Toast.error(er?.message || 'Fehler'); }
        };
        m.querySelector('#ld-topup').onclick = async () => {
            const add = +m.querySelector('#ld-add').value;
            if (!add || add < 1) { Toast.error('Anzahl angeben'); return; }
            if (!confirm(`Welle ${l.wave + 1}: +${add} Plätze hinzufügen?`)) return;
            try { const r = await API.post(`/admin/launches/${id}/topup`, { add_seats: add }); Toast.success(r?.message || 'Aufgestockt'); close(); loadList(); }
            catch (er) { Toast.error(er?.message || 'Fehler'); }
        };
        m.querySelector('#ld-edit').onclick = () => { close(); openModal(l); };
        m.querySelector('#ld-test').onclick = async () => {
            const email = prompt('Test-Mail an welche Adresse?', State.user?.email || '');
            if (!email) return;
            try { await API.post(`/admin/launches/${id}/test-mail`, { email }); Toast.success(`📨 Test gesendet an ${email}`); }
            catch (er) { Toast.error(er?.message || 'Versand fehlgeschlagen'); }
        };
        m.querySelector('#ld-del').onclick = async () => {
            if (!confirm(`"${l.name}" wirklich löschen? (inkl. Mail-Log und Käufe)`)) return;
            try { await API.del(`/admin/launches/${id}`); Toast.success('Gelöscht'); close(); loadList(); }
            catch (er) { Toast.error(er?.message || 'Fehler'); }
        };
    }

    el.querySelector('#lnch-new').onclick = () => openModal(null);
    await loadList();
}, { auth: true, role: 'admin' });
