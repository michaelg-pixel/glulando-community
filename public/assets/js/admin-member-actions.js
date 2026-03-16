/**
 * glulando SPA — Admin Member Actions Patch v1.0
 * Erweitert das Detail-Modal um: Credits, Level, Status, Passwort, Notizen, Mail
 * Monkey-patches showMemberDetail via event delegation
 */
(function(){

const S = 'padding:14px 16px;margin:0 0 12px;border-radius:10px;border:1px solid var(--border-color,#e2e8f0);background:var(--bg-secondary,#f8fafc);';

function actionsHTML(m, cr) {
    return `
    <div style="border-top:1px solid var(--border-color,#e2e8f0);margin-top:8px;padding-top:16px;">
        <div class="flex gap-2 mb-3" style="flex-wrap:wrap;">
            <button class="btn btn-sm btn-secondary ma-tab active" data-tab="credits">💰 Credits</button>
            <button class="btn btn-sm btn-secondary ma-tab" data-tab="settings">⚙️ Einstellungen</button>
            <button class="btn btn-sm btn-secondary ma-tab" data-tab="notes">📝 Notizen</button>
            <button class="btn btn-sm btn-secondary ma-tab" data-tab="mail">📧 Mail</button>
        </div>

        <div class="ma-panel" data-panel="credits">
            <div style="${S}">
                <h4 style="margin:0 0 10px;font-size:14px;">Credits anpassen</h4>
                <div style="display:flex;gap:8px;flex-wrap:wrap;">
                    <input class="form-input" id="ma-credit-amount" type="number" placeholder="+50 oder -10" style="width:100px;flex:none;">
                    <input class="form-input" id="ma-credit-reason" placeholder="Grund (z.B. Bonus, Korrektur)" style="flex:1;min-width:140px;">
                    <button class="btn btn-primary btn-sm" id="ma-credit-btn">Anpassen</button>
                </div>
                <p style="margin:8px 0 0;font-size:12px;color:var(--text-muted,#94a3b8);">Aktuell: <strong id="ma-credit-bal">${cr?.balance??0}</strong> Credits</p>
            </div>
        </div>

        <div class="ma-panel hidden" data-panel="settings">
            <div style="${S}">
                <h4 style="margin:0 0 10px;font-size:14px;">Level &amp; Status</h4>
                <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;">
                    <div style="flex:1;min-width:120px;">
                        <label style="font-size:12px;color:var(--text-muted,#94a3b8);display:block;margin-bottom:4px;">Level</label>
                        <select class="form-input" id="ma-level" style="width:100%;">
                            <option value="free" ${m.access_level==='free'?'selected':''}>Free</option>
                            <option value="member" ${m.access_level==='member'?'selected':''}>Member</option>
                            <option value="premium" ${m.access_level==='premium'?'selected':''}>Premium</option>
                        </select>
                    </div>
                    <div style="flex:1;min-width:120px;">
                        <label style="font-size:12px;color:var(--text-muted,#94a3b8);display:block;margin-bottom:4px;">Status</label>
                        <select class="form-input" id="ma-status" style="width:100%;">
                            <option value="active" ${m.status==='active'?'selected':''}>Aktiv</option>
                            <option value="banned" ${m.status==='banned'?'selected':''}>Gesperrt</option>
                            <option value="suspended" ${m.status==='suspended'?'selected':''}>Pausiert</option>
                        </select>
                    </div>
                    <button class="btn btn-primary btn-sm" id="ma-save-settings" style="align-self:flex-end;">Speichern</button>
                </div>
            </div>
            <div style="${S}">
                <h4 style="margin:0 0 10px;font-size:14px;">Passwort zuruecksetzen</h4>
                <p style="font-size:13px;color:var(--text-muted,#94a3b8);margin:0 0 10px;">Generiert ein neues Passwort und sendet es per E-Mail.</p>
                <button class="btn btn-warning btn-sm" id="ma-reset-pw">🔑 Passwort zuruecksetzen</button>
                <div id="ma-pw-result" class="hidden" style="margin-top:10px;padding:10px 14px;border-radius:8px;background:var(--bg-secondary,#f1f5f9);border:1px solid var(--border-color,#e2e8f0);">
                    <p style="margin:0 0 4px;font-size:12px;color:var(--text-muted,#94a3b8);">Neues Passwort:</p>
                    <code id="ma-pw-value" style="font-size:16px;letter-spacing:1px;color:var(--primary,#3b82f6);"></code>
                </div>
            </div>
        </div>

        <div class="ma-panel hidden" data-panel="notes">
            <div style="${S}">
                <h4 style="margin:0 0 10px;font-size:14px;">Admin-Notizen</h4>
                <div style="display:flex;gap:8px;margin-bottom:12px;">
                    <input class="form-input" id="ma-note-input" placeholder="Notiz hinzufuegen..." style="flex:1;">
                    <button class="btn btn-primary btn-sm" id="ma-note-add">+</button>
                </div>
                <div id="ma-notes-list" style="max-height:200px;overflow-y:auto;">
                    <p class="text-muted text-sm">Laden...</p>
                </div>
            </div>
        </div>

        <div class="ma-panel hidden" data-panel="mail">
            <div style="${S}">
                <h4 style="margin:0 0 10px;font-size:14px;">Quick-Mail an ${H.esc(m.email)}</h4>
                <div class="form-group" style="margin-bottom:10px;">
                    <input class="form-input" id="ma-mail-subject" placeholder="Betreff">
                </div>
                <div class="form-group" style="margin-bottom:10px;">
                    <textarea class="form-input" id="ma-mail-body" rows="4" placeholder="Nachricht..." style="min-height:80px;resize:vertical;"></textarea>
                </div>
                <button class="btn btn-primary btn-sm" id="ma-mail-send">📧 Senden</button>
            </div>
        </div>
    </div>`;
}

function renderNotes(list, memberId) {
    const el = document.getElementById('ma-notes-list');
    if (!el) return;
    if (!list.length) { el.innerHTML = '<p class="text-muted text-sm">Keine Notizen vorhanden.</p>'; return; }
    el.innerHTML = list.map(n => `
        <div style="display:flex;justify-content:space-between;align-items:flex-start;padding:8px 0;border-bottom:1px solid var(--border-color,#e2e8f0);">
            <div style="flex:1;min-width:0;">
                <p style="margin:0;font-size:13px;word-break:break-word;">${H.esc(n.note)}</p>
                <p style="margin:2px 0 0;font-size:11px;color:var(--text-muted,#94a3b8);">${H.esc(n.created_by_name)} — ${new Date(n.created_at).toLocaleString('de-DE')}</p>
            </div>
            <button class="btn btn-ghost btn-sm ma-note-del" data-nid="${n.id}" data-mid="${memberId}" title="Loeschen" style="flex-shrink:0;font-size:14px;">🗑️</button>
        </div>`).join('');

    el.querySelectorAll('.ma-note-del').forEach(btn => {
        btn.addEventListener('click', async () => {
            if (!confirm('Notiz loeschen?')) return;
            await API.del(`/admin/members/${btn.dataset.mid}/notes/${btn.dataset.nid}`);
            const r = await API.get(`/admin/members/${btn.dataset.mid}/notes`);
            renderNotes(r?.notes || [], btn.dataset.mid);
        });
    });
}

// Inject actions into the detail modal after it opens
const observer = new MutationObserver((muts) => {
    for (const mut of muts) {
        for (const node of mut.addedNodes) {
            if (node.id === 'member-detail-modal') {
                injectActions(node);
            }
        }
    }
});
observer.observe(document.body, { childList: true });

async function injectActions(modal) {
    // Wait for content
    await new Promise(r => setTimeout(r, 100));

    const contentDiv = modal.querySelector('[style*="padding:20px 24px"]:last-child');
    if (!contentDiv) return;

    // Extract member ID from AVV button
    const avvBtn = contentDiv.querySelector('.avv-dl-modal');
    const memberId = avvBtn?.dataset?.id;
    if (!memberId) return;

    // Fetch detail data again to get member + credits
    const data = await API.get(`/admin/members/${memberId}/detail`);
    if (!data?.member) return;
    const m = data.member, cr = data.credits;

    // Insert actions before AVV button
    const wrapper = document.createElement('div');
    wrapper.innerHTML = actionsHTML(m, cr);
    avvBtn.before(wrapper.firstElementChild);

    // Tab switching
    contentDiv.querySelectorAll('.ma-tab').forEach(tab => {
        tab.addEventListener('click', () => {
            contentDiv.querySelectorAll('.ma-tab').forEach(t => t.classList.remove('active'));
            contentDiv.querySelectorAll('.ma-panel').forEach(p => p.classList.add('hidden'));
            tab.classList.add('active');
            contentDiv.querySelector(`[data-panel="${tab.dataset.tab}"]`)?.classList.remove('hidden');

            if (tab.dataset.tab === 'notes') loadNotes(memberId);
        });
    });

    // Credits
    document.getElementById('ma-credit-btn')?.addEventListener('click', async () => {
        const amount = parseInt(document.getElementById('ma-credit-amount')?.value);
        const reason = document.getElementById('ma-credit-reason')?.value?.trim();
        if (!amount) { Toast.error('Betrag eingeben'); return; }
        if (!reason) { Toast.error('Grund eingeben'); return; }
        const res = await API.post(`/admin/members/${memberId}/credits`, { amount, reason });
        if (res) {
            document.getElementById('ma-credit-bal').textContent = res.new_balance;
            document.getElementById('ma-credit-amount').value = '';
            document.getElementById('ma-credit-reason').value = '';
            Toast.success(`Credits angepasst: ${amount > 0 ? '+' : ''}${amount}`);
        }
    });

    // Level + Status
    document.getElementById('ma-save-settings')?.addEventListener('click', async () => {
        const level = document.getElementById('ma-level')?.value;
        const status = document.getElementById('ma-status')?.value;
        if (await API.patch(`/admin/members/${memberId}`, { access_level: level, status })) {
            Toast.success('Einstellungen gespeichert');
        }
    });

    // Password reset
    document.getElementById('ma-reset-pw')?.addEventListener('click', async () => {
        if (!confirm('Passwort wirklich zuruecksetzen?')) return;
        const res = await API.post(`/admin/members/${memberId}/reset-password`);
        if (res) {
            document.getElementById('ma-pw-value').textContent = res.temp_password;
            document.getElementById('ma-pw-result')?.classList.remove('hidden');
            Toast.success(res.email_sent ? 'Passwort gesendet an ' + res.email : 'Passwort generiert (Mail fehlgeschlagen)');
        }
    });

    // Notes
    document.getElementById('ma-note-add')?.addEventListener('click', async () => {
        const input = document.getElementById('ma-note-input');
        const note = input?.value?.trim();
        if (!note) return;
        await API.post(`/admin/members/${memberId}/notes`, { note });
        input.value = '';
        loadNotes(memberId);
        Toast.success('Notiz gespeichert');
    });
    document.getElementById('ma-note-input')?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') document.getElementById('ma-note-add')?.click();
    });

    // Mail
    document.getElementById('ma-mail-send')?.addEventListener('click', async () => {
        const subject = document.getElementById('ma-mail-subject')?.value?.trim();
        const message = document.getElementById('ma-mail-body')?.value?.trim();
        if (!subject || !message) { Toast.error('Betreff und Nachricht erforderlich'); return; }
        const btn = document.getElementById('ma-mail-send');
        btn.disabled = true; btn.textContent = 'Sende...';
        const res = await API.post(`/admin/members/${memberId}/mail`, { subject, message });
        btn.disabled = false; btn.textContent = '📧 Senden';
        if (res?.sent) {
            Toast.success('E-Mail gesendet an ' + res.email);
            document.getElementById('ma-mail-subject').value = '';
            document.getElementById('ma-mail-body').value = '';
        }
    });
}

async function loadNotes(memberId) {
    const res = await API.get(`/admin/members/${memberId}/notes`);
    renderNotes(res?.notes || [], memberId);
}

})();
