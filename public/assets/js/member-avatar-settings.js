/**
 * glulando — Member Avatar Settings v1.0
 * Profilbild-Upload fuer Member in den Einstellungen
 * Injiziert sich in die Member-Settings-Seite
 */

(function () {
    let memberAvatarInjected = false;

    function injectMemberAvatarSection() {
        if (memberAvatarInjected) return;
        if (!location.hash.includes('/settings') || location.hash.includes('/admin/')) return;

        // Suche den Settings-Container
        const container = document.querySelector('.settings-content, .card-body, .page-content');
        if (!container) return;

        memberAvatarInjected = true;
        const section = document.createElement('div');
        section.id = 'member-avatar-section';
        section.className = 'card';
        section.style.cssText = 'margin-bottom:24px;';
        section.innerHTML = `
            <div class="card-header">
                <h3 style="margin:0;font-size:16px;">Profilbild</h3>
            </div>
            <div class="card-body" style="display:flex;align-items:center;gap:20px;flex-wrap:wrap;">
                <div id="member-avatar-preview" style="width:72px;height:72px;border-radius:50%;background:var(--bg-secondary);display:flex;align-items:center;justify-content:center;overflow:hidden;border:3px solid var(--border);flex-shrink:0;">
                    <span style="font-size:28px;color:var(--text-muted);">👤</span>
                </div>
                <div style="flex:1;min-width:200px;">
                    <label class="btn btn-primary btn-sm" style="cursor:pointer;display:inline-flex;align-items:center;gap:6px;">
                        📷 Bild aendern
                        <input type="file" id="member-avatar-file" accept="image/jpeg,image/png,image/gif,image/webp" style="display:none;">
                    </label>
                    <button class="btn btn-ghost btn-sm" id="member-avatar-remove" style="display:none;margin-left:8px;">Entfernen</button>
                    <div class="text-muted text-sm" style="margin-top:6px;">JPG, PNG, GIF, WebP · Max 2 MB</div>
                </div>
            </div>
        `;

        container.parentNode.insertBefore(section, container);

        document.getElementById('member-avatar-file').addEventListener('change', handleMemberAvatarUpload);
        document.getElementById('member-avatar-remove').addEventListener('click', handleMemberAvatarRemove);

        // Aktuelles Avatar laden
        const currentAvatar = State?.user?.avatar_url;
        if (currentAvatar) setMemberPreview(currentAvatar);
    }

    function setMemberPreview(url) {
        const preview = document.getElementById('member-avatar-preview');
        const removeBtn = document.getElementById('member-avatar-remove');
        if (!preview) return;

        if (url) {
            preview.innerHTML = `<img src="${H.esc(url)}" style="width:100%;height:100%;object-fit:cover;">`;
            if (removeBtn) removeBtn.style.display = 'inline-flex';
        } else {
            preview.innerHTML = '<span style="font-size:28px;color:var(--text-muted);">👤</span>';
            if (removeBtn) removeBtn.style.display = 'none';
        }
    }

    async function handleMemberAvatarUpload(e) {
        const file = e.target.files[0];
        if (!file) return;

        if (file.size > 2 * 1024 * 1024) {
            Toast.error('Max 2 MB');
            return;
        }

        Toast.info('Profilbild wird hochgeladen...');

        const formData = new FormData();
        formData.append('file', file);

        try {
            const res = await fetch(API.base + '/avatar/upload', {
                method: 'POST',
                headers: { 'Authorization': `Bearer ${State.token}` },
                credentials: 'include',
                body: formData,
            });
            const data = await res.json();

            if (res.ok && data.data?.avatar_url) {
                setMemberPreview(data.data.avatar_url);
                if (State.user) State.user.avatar_url = data.data.avatar_url;
                Toast.success('Profilbild gespeichert!');
            } else {
                Toast.error(data.message || 'Upload fehlgeschlagen');
            }
        } catch (err) {
            Toast.error('Upload-Fehler');
        }

        e.target.value = '';
    }

    async function handleMemberAvatarRemove() {
        if (!confirm('Profilbild entfernen?')) return;

        try {
            await API.patch('/users/me', { avatar_url: '' });
            setMemberPreview(null);
            if (State.user) State.user.avatar_url = null;
            Toast.success('Profilbild entfernt');
        } catch (e) {
            Toast.error('Fehler');
        }
    }

    const observer = new MutationObserver(() => {
        if (location.hash.includes('/settings') && !location.hash.includes('/admin/') && !memberAvatarInjected) {
            setTimeout(injectMemberAvatarSection, 300);
        }
        if (!location.hash.includes('/settings')) {
            memberAvatarInjected = false;
        }
    });
    observer.observe(document.body, { childList: true, subtree: true });

    window.addEventListener('hashchange', () => {
        if (location.hash.includes('/settings') && !location.hash.includes('/admin/')) {
            memberAvatarInjected = false;
            setTimeout(injectMemberAvatarSection, 500);
        }
    });
})();
