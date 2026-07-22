/**
 * glulando — Member Avatar Settings v1.2
 * v1.2: Nach erfolgreichem Upload 'gulu:points-changed' feuern, damit der
 *       Punkte-Chip und das my_points-Widget die +Profilbild-Punkte sofort
 *       zeigen (Backend vergibt sie einmalig, AvatarController v1.1).
 * v1.1: Fix pushState routing (war hash-basiert), robustere Injection
 * Profilbild-Upload fuer Member in den Einstellungen
 */

(function () {
    let memberAvatarInjected = false;

    function isSettingsPage() {
        return location.pathname === '/settings' && !location.pathname.includes('/admin/');
    }

    function injectMemberAvatarSection() {
        if (memberAvatarInjected) return;
        if (!isSettingsPage()) return;
        if (!State?.user || State.user.role === 'superadmin') return;

        const container = document.querySelector('.card-body, .page-content, [data-page="settings"]');
        if (!container) return;

        memberAvatarInjected = true;
        const section = document.createElement('div');
        section.id = 'member-avatar-section';
        section.className = 'card';
        section.style.cssText = 'margin-bottom:24px;';

        const avatarUrl = State.user?.avatar_url;
        const hasAvatar = avatarUrl && avatarUrl.length > 1;

        section.innerHTML = `
            <div class="card-header"><h3 style="margin:0;font-size:16px;">📷 Profilbild</h3></div>
            <div class="card-body" style="display:flex;align-items:center;gap:20px;flex-wrap:wrap;">
                <div id="member-avatar-preview" style="width:72px;height:72px;border-radius:50%;background:var(--bg-secondary);display:flex;align-items:center;justify-content:center;overflow:hidden;border:3px solid var(--border);flex-shrink:0;">
                    ${hasAvatar ? `<img src="${H.esc(avatarUrl)}" style="width:100%;height:100%;object-fit:cover;">` : '<span style="font-size:28px;color:var(--text-muted);">👤</span>'}
                </div>
                <div style="flex:1;min-width:200px;">
                    <label class="btn btn-primary btn-sm" style="cursor:pointer;display:inline-flex;align-items:center;gap:6px;">
                        📷 Bild ändern
                        <input type="file" id="member-avatar-file" accept="image/jpeg,image/png,image/gif,image/webp" style="display:none;">
                    </label>
                    <button class="btn btn-ghost btn-sm" id="member-avatar-remove" style="${hasAvatar ? '' : 'display:none;'}margin-left:8px;">Entfernen</button>
                    <div class="text-muted text-sm" style="margin-top:6px;">JPG, PNG, GIF, WebP · Max 2 MB</div>
                </div>
            </div>`;

        const firstCard = container.closest('.card') || container;
        firstCard.parentNode.insertBefore(section, firstCard);

        document.getElementById('member-avatar-file').addEventListener('change', handleUpload);
        document.getElementById('member-avatar-remove').addEventListener('click', handleRemove);
    }

    function setPreview(url) {
        const p = document.getElementById('member-avatar-preview');
        const r = document.getElementById('member-avatar-remove');
        if (!p) return;
        if (url) {
            p.innerHTML = `<img src="${H.esc(url)}" style="width:100%;height:100%;object-fit:cover;">`;
            if (r) r.style.display = 'inline-flex';
        } else {
            p.innerHTML = '<span style="font-size:28px;color:var(--text-muted);">👤</span>';
            if (r) r.style.display = 'none';
        }
    }

    async function handleUpload(e) {
        const file = e.target.files[0];
        if (!file) return;
        if (file.size > 2 * 1024 * 1024) { Toast.error('Max 2 MB'); return; }

        Toast.info('Wird hochgeladen...');
        const fd = new FormData();
        fd.append('file', file);

        try {
            const res = await fetch(API.base + '/avatar/upload', {
                method: 'POST',
                headers: { 'Authorization': `Bearer ${State.token}` },
                credentials: 'include', body: fd,
            });
            const data = await res.json();
            if (res.ok && data.data?.avatar_url) {
                setPreview(data.data.avatar_url);
                if (State.user) State.user.avatar_url = data.data.avatar_url;
                // v1.2: Wenn erstmalig Punkte vergeben wurden -> Chip/Widget aktualisieren
                const pts = data.data.points_awarded;
                if (pts) {
                    Toast.success('Profilbild gespeichert! +' + pts + ' Punkte');
                    try { window.dispatchEvent(new CustomEvent('gulu:points-changed')); } catch (_) {}
                } else {
                    Toast.success('Profilbild gespeichert!');
                }
            } else {
                Toast.error(data.message || 'Upload fehlgeschlagen');
            }
        } catch { Toast.error('Upload-Fehler'); }
        e.target.value = '';
    }

    async function handleRemove() {
        if (!confirm('Profilbild entfernen?')) return;
        try {
            await API.patch('/users/me', { avatar_url: '' });
            setPreview(null);
            if (State.user) State.user.avatar_url = null;
            Toast.success('Profilbild entfernt');
        } catch { Toast.error('Fehler'); }
    }

    // pushState-basierte Erkennung
    setInterval(() => {
        if (isSettingsPage() && !memberAvatarInjected) {
            setTimeout(injectMemberAvatarSection, 300);
        }
        if (!isSettingsPage()) memberAvatarInjected = false;
    }, 700);
})();
