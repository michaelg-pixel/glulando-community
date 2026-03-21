/**
 * glulando — Admin Bubble Settings v1.0
 * KI-Coach Konfiguration: Name, Avatar, Farbe
 * Route: /admin/bubble-settings
 */

Router.add('/admin/bubble-settings', async () => {
    Layout.setTitle('KI-Bubble Einstellungen');
    const wrap = document.getElementById('content') || document.getElementById('app');
    wrap.innerHTML = '<div class="container" style="max-width:720px;margin:0 auto;padding:24px 16px;"><div id="bubble-settings-loading" style="text-align:center;padding:60px 0;color:var(--text-muted)">Lade Einstellungen...</div></div>';

    let data = {};
    try {
        const res = await API.get('/admin/bubble/settings');
        data = res || {};
    } catch(e) {
        wrap.querySelector('.container').innerHTML = '<p style="color:#ef4444;text-align:center;padding:40px;">Fehler beim Laden.</p>';
        return;
    }

    const container = wrap.querySelector('.container');
    container.innerHTML = `
        <div style="margin-bottom:28px;">
            <h1 style="font-size:22px;font-weight:700;margin:0;">KI-Bubble Einstellungen</h1>
            <p style="color:var(--text-muted,#94A3B8);font-size:14px;margin-top:4px;">
                Konfiguriere das Aussehen deiner KI-Bubble fuer deine Members.
            </p>
        </div>

        <!-- Coach Avatar -->
        <div class="card" style="margin-bottom:20px;background:var(--bg-card,#1E293B);border:1px solid var(--border,rgba(255,255,255,.1));border-radius:14px;overflow:hidden;">
            <div style="padding:16px 20px;border-bottom:1px solid var(--border,rgba(255,255,255,.08));">
                <h3 style="margin:0;font-size:15px;font-weight:600;">Coach-Avatar</h3>
                <p style="margin:3px 0 0;font-size:12px;color:var(--text-muted,#94A3B8);">Dein Foto erscheint in der Bubble statt dem Standard-Icon.</p>
            </div>
            <div style="padding:20px;display:flex;align-items:center;gap:20px;flex-wrap:wrap;">
                <div id="bs-avatar-preview" style="width:80px;height:80px;border-radius:50%;background:var(--bg-secondary,#0F172A);display:flex;align-items:center;justify-content:center;overflow:hidden;border:3px solid var(--border,rgba(255,255,255,.15));flex-shrink:0;">
                    ${data.avatar_url
                        ? '<img src="' + data.avatar_url + '" style="width:100%;height:100%;object-fit:cover" />'
                        : '<span style="font-size:28px;color:var(--text-muted,#94A3B8);">&#128100;</span>'}
                </div>
                <div style="flex:1;min-width:180px;">
                    <label style="display:inline-flex;align-items:center;gap:6px;padding:8px 16px;background:var(--primary,#6366f1);color:#fff;border-radius:8px;cursor:pointer;font-size:13px;font-weight:500;">
                        &#128247; Bild hochladen
                        <input type="file" id="bs-avatar-file" accept="image/jpeg,image/png,image/gif,image/webp" style="display:none;" />
                    </label>
                    <button id="bs-avatar-remove" class="btn-ghost" style="margin-left:8px;font-size:13px;padding:8px 12px;border-radius:8px;border:1px solid var(--border,rgba(255,255,255,.1));background:none;color:var(--text-muted,#94A3B8);cursor:pointer;${data.avatar_url ? '' : 'display:none;'}">Entfernen</button>
                    <div style="margin-top:6px;font-size:11px;color:var(--text-muted,#94A3B8);">JPG, PNG, GIF, WebP &middot; Max 2 MB &middot; Empfohlen: 200&times;200px</div>
                </div>
            </div>
        </div>

        <!-- Coach Name -->
        <div class="card" style="margin-bottom:20px;background:var(--bg-card,#1E293B);border:1px solid var(--border,rgba(255,255,255,.1));border-radius:14px;overflow:hidden;">
            <div style="padding:16px 20px;border-bottom:1px solid var(--border,rgba(255,255,255,.08));">
                <h3 style="margin:0;font-size:15px;font-weight:600;">Coach-Name</h3>
                <p style="margin:3px 0 0;font-size:12px;color:var(--text-muted,#94A3B8);">Wird in der Bubble und allen KI-Nachrichten angezeigt.</p>
            </div>
            <div style="padding:20px;">
                <input type="text" id="bs-coach-name" value="${H.esc(data.coach_name || '')}" placeholder="${H.esc(data.webapp_name || 'z.B. Coach Lars')}" maxlength="100"
                    style="width:100%;padding:10px 14px;background:var(--bg-secondary,#0F172A);border:1px solid var(--border,rgba(255,255,255,.1));border-radius:8px;color:var(--text-primary,#F1F5F9);font-size:14px;outline:none;" />
                <div style="margin-top:6px;font-size:11px;color:var(--text-muted,#94A3B8);">Leer = Community-Name wird verwendet ("${H.esc(data.webapp_name || 'Deine Community')}")</div>
            </div>
        </div>

        <!-- Bubble Farbe -->
        <div class="card" style="margin-bottom:20px;background:var(--bg-card,#1E293B);border:1px solid var(--border,rgba(255,255,255,.1));border-radius:14px;overflow:hidden;">
            <div style="padding:16px 20px;border-bottom:1px solid var(--border,rgba(255,255,255,.08));">
                <h3 style="margin:0;font-size:15px;font-weight:600;">Bubble-Farbe</h3>
                <p style="margin:3px 0 0;font-size:12px;color:var(--text-muted,#94A3B8);">Primaerfarbe der Bubble-Ringe und Akzente.</p>
            </div>
            <div style="padding:20px;display:flex;align-items:center;gap:16px;flex-wrap:wrap;">
                <input type="color" id="bs-bubble-color" value="${H.esc(data.bubble_color || '#6366f1')}" style="width:48px;height:48px;border:none;border-radius:10px;cursor:pointer;background:none;padding:0;" />
                <div id="bs-color-presets" style="display:flex;gap:8px;flex-wrap:wrap;">
                    ${['#6366f1','#3B82F6','#06B6D4','#10B981','#F59E0B','#EF4444','#8B5CF6','#EC4899'].map(c =>
                        '<button data-color="' + c + '" style="width:32px;height:32px;border-radius:8px;border:2px solid ' +
                        (c === (data.bubble_color || '#6366f1') ? '#fff' : 'transparent') +
                        ';background:' + c + ';cursor:pointer;transition:border-color .2s;" title="' + c + '"></button>'
                    ).join('')}
                </div>
            </div>
        </div>

        <!-- Preview -->
        <div class="card" style="margin-bottom:20px;background:var(--bg-card,#1E293B);border:1px solid var(--border,rgba(255,255,255,.1));border-radius:14px;overflow:hidden;">
            <div style="padding:16px 20px;border-bottom:1px solid var(--border,rgba(255,255,255,.08));">
                <h3 style="margin:0;font-size:15px;font-weight:600;">Vorschau</h3>
            </div>
            <div style="padding:24px;display:flex;align-items:center;justify-content:center;">
                <div id="bs-preview-bubble" style="position:relative;width:64px;height:64px;">
                    <div id="bs-preview-inner" style="width:64px;height:64px;border-radius:50%;display:flex;align-items:center;justify-content:center;overflow:hidden;position:relative;z-index:2;"></div>
                    <div id="bs-preview-ring1" style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:80px;height:80px;border-radius:50%;border:2px solid ${H.esc(data.bubble_color || '#6366f1')};opacity:.4;animation:bubble-wave 3s ease-in-out infinite;"></div>
                    <div id="bs-preview-ring2" style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:96px;height:96px;border-radius:50%;border:1.5px solid ${H.esc(data.bubble_color || '#6366f1')};opacity:.2;animation:bubble-wave 3s ease-in-out infinite .5s;"></div>
                </div>
                <div style="margin-left:24px;">
                    <div id="bs-preview-name" style="font-weight:600;font-size:15px;">${H.esc(data.coach_name || data.webapp_name || 'KI-Coach')}</div>
                    <div style="font-size:12px;color:var(--text-muted,#94A3B8);">Online</div>
                </div>
            </div>
        </div>

        <!-- Save -->
        <button id="bs-save-btn" style="width:100%;padding:12px;background:var(--primary,#6366f1);color:#fff;border:none;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer;transition:opacity .2s;">Speichern</button>
    `;

    updatePreview();
    bindBubbleSettingsEvents(data);
});

function updatePreview() {
    const color = document.getElementById('bs-bubble-color')?.value || '#6366f1';
    const name = document.getElementById('bs-coach-name')?.value?.trim();
    const preview = document.getElementById('bs-preview-inner');
    const nameEl = document.getElementById('bs-preview-name');
    const ring1 = document.getElementById('bs-preview-ring1');
    const ring2 = document.getElementById('bs-preview-ring2');
    const avatarImg = document.querySelector('#bs-avatar-preview img');

    if (preview) {
        if (avatarImg) {
            preview.innerHTML = '<img src="' + avatarImg.src + '" style="width:100%;height:100%;object-fit:cover;border-radius:50%;" />';
        } else {
            const initials = name ? name.split(/\s+/).map(w => w[0]).join('').substring(0,2).toUpperCase() : 'KI';
            preview.innerHTML = '<div style="width:100%;height:100%;background:' + color + ';display:flex;align-items:center;justify-content:center;border-radius:50%;color:#fff;font-weight:700;font-size:20px;">' + initials + '</div>';
        }
    }

    if (nameEl) nameEl.textContent = name || 'KI-Coach';
    if (ring1) ring1.style.borderColor = color;
    if (ring2) ring2.style.borderColor = color;
}

function bindBubbleSettingsEvents(data) {
    // Avatar upload
    document.getElementById('bs-avatar-file')?.addEventListener('change', async (e) => {
        const file = e.target.files[0];
        if (!file) return;
        if (file.size > 2 * 1024 * 1024) { Toast.error('Max 2 MB'); return; }

        Toast.info('Avatar wird hochgeladen...');
        const fd = new FormData();
        fd.append('file', file);

        try {
            const res = await fetch(API.base + '/admin/bubble/avatar', {
                method: 'POST',
                headers: { 'Authorization': 'Bearer ' + State.token },
                body: fd,
            });
            const json = await res.json();
            if (res.ok && json.data?.avatar_url) {
                const prev = document.getElementById('bs-avatar-preview');
                prev.innerHTML = '<img src="' + json.data.avatar_url + '" style="width:100%;height:100%;object-fit:cover" />';
                document.getElementById('bs-avatar-remove').style.display = '';
                updatePreview();
                Toast.success('Avatar hochgeladen!');
            } else {
                Toast.error(json.message || 'Upload fehlgeschlagen');
            }
        } catch(_) { Toast.error('Upload-Fehler'); }
        e.target.value = '';
    });

    // Avatar remove
    document.getElementById('bs-avatar-remove')?.addEventListener('click', async () => {
        if (!confirm('Avatar entfernen?')) return;
        try {
            await API.delete('/admin/bubble/avatar');
            const prev = document.getElementById('bs-avatar-preview');
            prev.innerHTML = '<span style="font-size:28px;color:var(--text-muted,#94A3B8);">&#128100;</span>';
            document.getElementById('bs-avatar-remove').style.display = 'none';
            updatePreview();
            Toast.success('Avatar entfernt');
        } catch(_) { Toast.error('Fehler'); }
    });

    // Color presets
    document.getElementById('bs-color-presets')?.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-color]');
        if (!btn) return;
        document.getElementById('bs-bubble-color').value = btn.dataset.color;
        document.querySelectorAll('#bs-color-presets button').forEach(b => b.style.borderColor = 'transparent');
        btn.style.borderColor = '#fff';
        updatePreview();
    });

    // Color picker
    document.getElementById('bs-bubble-color')?.addEventListener('input', () => {
        document.querySelectorAll('#bs-color-presets button').forEach(b => b.style.borderColor = 'transparent');
        updatePreview();
    });

    // Name input
    document.getElementById('bs-coach-name')?.addEventListener('input', () => updatePreview());

    // Save
    document.getElementById('bs-save-btn')?.addEventListener('click', async () => {
        const btn = document.getElementById('bs-save-btn');
        btn.disabled = true; btn.style.opacity = '.6'; btn.textContent = 'Speichern...';
        try {
            await API.patch('/admin/bubble/settings', {
                coach_name: document.getElementById('bs-coach-name')?.value?.trim() || '',
                bubble_color: document.getElementById('bs-bubble-color')?.value || '#6366f1',
            });
            Toast.success('Bubble-Einstellungen gespeichert!');
        } catch(_) { Toast.error('Fehler beim Speichern'); }
        btn.disabled = false; btn.style.opacity = '1'; btn.textContent = 'Speichern';
    });
}
