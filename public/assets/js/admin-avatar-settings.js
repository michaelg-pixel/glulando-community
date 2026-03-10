/**
 * glulando — Admin Agent-Avatar Settings v1.0
 * Zeigt Avatar-Upload im Admin Settings Tab "Allgemein"
 * Injiziert sich automatisch in die bestehende Settings-Seite
 */

(function () {
    // Warte bis Settings-Seite geladen ist, dann injiziere Avatar-Section
    const originalFetch = window.fetch;
    let avatarInjected = false;

    // Hook: Nach dem Laden der General-Settings den Avatar-Bereich einfuegen
    function injectAgentAvatarSection() {
        if (avatarInjected) return;
        const settingsForm = document.querySelector('[data-settings-tab="general"], .settings-general, #settings-general');
        const container = settingsForm || document.querySelector('.card-body, .settings-content');
        if (!container) return;

        // Prüfe ob wir im Admin-Settings sind
        if (!location.hash.includes('/admin/settings')) return;

        avatarInjected = true;
        const section = document.createElement('div');
        section.id = 'agent-avatar-section';
        section.className = 'card';
        section.style.cssText = 'margin-top:24px;';
        section.innerHTML = `
            <div class="card-header">
                <h3 style="margin:0;font-size:16px;">KI-Agent Avatar</h3>
                <p class="text-muted text-sm" style="margin:4px 0 0;">Eigenes Bild fuer deinen KI-Agenten im Chat (ersetzt das Standard-Roboter-Icon)</p>
            </div>
            <div class="card-body" style="display:flex;align-items:center;gap:20px;flex-wrap:wrap;">
                <div id="agent-avatar-preview" style="width:80px;height:80px;border-radius:50%;background:var(--bg-secondary);display:flex;align-items:center;justify-content:center;overflow:hidden;border:3px solid var(--border);flex-shrink:0;">
                    <span style="font-size:36px;">🤖</span>
                </div>
                <div style="flex:1;min-width:200px;">
                    <label class="btn btn-primary btn-sm" style="cursor:pointer;display:inline-flex;align-items:center;gap:6px;">
                        📷 Bild hochladen
                        <input type="file" id="agent-avatar-file" accept="image/jpeg,image/png,image/gif,image/webp" style="display:none;">
                    </label>
                    <button class="btn btn-ghost btn-sm" id="agent-avatar-remove" style="display:none;margin-left:8px;">Entfernen</button>
                    <div class="text-muted text-sm" style="margin-top:6px;">JPG, PNG, GIF, WebP · Max 2 MB · Empfohlen: 200x200px</div>
                </div>
            </div>
        `;

        // Am Anfang des Containers einfuegen
        container.parentNode.insertBefore(section, container.nextSibling);

        // Event Listeners
        document.getElementById('agent-avatar-file').addEventListener('change', handleAgentAvatarUpload);
        document.getElementById('agent-avatar-remove').addEventListener('click', handleAgentAvatarRemove);

        // Aktuellen Avatar laden
        loadAgentAvatar();
    }

    async function loadAgentAvatar() {
        try {
            const res = await API.get('/admin/settings/agent-avatar');
            if (res?.agent_avatar_url) {
                setAvatarPreview(res.agent_avatar_url);
            }
        } catch (e) {
            console.warn('Agent avatar load failed:', e);
        }
    }

    function setAvatarPreview(url) {
        const preview = document.getElementById('agent-avatar-preview');
        const removeBtn = document.getElementById('agent-avatar-remove');
        if (!preview) return;

        if (url) {
            preview.innerHTML = `<img src="${H.esc(url)}" style="width:100%;height:100%;object-fit:cover;">`;
            if (removeBtn) removeBtn.style.display = 'inline-flex';
        } else {
            preview.innerHTML = '<span style="font-size:36px;">🤖</span>';
            if (removeBtn) removeBtn.style.display = 'none';
        }
    }

    async function handleAgentAvatarUpload(e) {
        const file = e.target.files[0];
        if (!file) return;

        if (file.size > 2 * 1024 * 1024) {
            Toast.error('Max 2 MB');
            return;
        }

        Toast.info('Avatar wird hochgeladen...');

        const formData = new FormData();
        formData.append('file', file);

        try {
            const res = await fetch(API.base + '/admin/settings/agent-avatar/upload', {
                method: 'POST',
                headers: { 'Authorization': `Bearer ${State.token}` },
                credentials: 'include',
                body: formData,
            });
            const data = await res.json();

            if (res.ok && data.data?.agent_avatar_url) {
                setAvatarPreview(data.data.agent_avatar_url);
                Toast.success('Agent-Avatar gespeichert!');
            } else {
                Toast.error(data.message || 'Upload fehlgeschlagen');
            }
        } catch (err) {
            Toast.error('Upload-Fehler');
        }

        e.target.value = '';
    }

    async function handleAgentAvatarRemove() {
        if (!confirm('Agent-Avatar wirklich entfernen?')) return;

        try {
            await API.patch('/admin/settings/agent-avatar', { agent_avatar_url: '' });
            setAvatarPreview(null);
            Toast.success('Agent-Avatar entfernt');
        } catch (e) {
            Toast.error('Fehler beim Entfernen');
        }
    }

    // Observer: Warte bis Settings-Seite im DOM erscheint
    const observer = new MutationObserver(() => {
        if (location.hash.includes('/admin/settings') && !avatarInjected) {
            setTimeout(injectAgentAvatarSection, 300);
        }
        if (!location.hash.includes('/admin/settings')) {
            avatarInjected = false;
        }
    });
    observer.observe(document.body, { childList: true, subtree: true });

    // Auch beim direkten Laden
    window.addEventListener('hashchange', () => {
        if (location.hash.includes('/admin/settings')) {
            avatarInjected = false;
            setTimeout(injectAgentAvatarSection, 500);
        }
    });
})();
