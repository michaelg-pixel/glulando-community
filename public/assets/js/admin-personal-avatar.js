/**
 * glulando — Admin Personal Avatar v1.1
 * v1.1: FIX — Active cleanup on route change, prevent ghost injection
 * Profilbild-Upload fuer Admin/Superadmin auf /admin/settings
 */
(function(){
    let injected = false;

    function inject(){
        if(injected) return;
        if(location.pathname !== '/admin/settings') return;
        if(!State?.user) return;
        const role = State.user.role;
        if(role !== 'admin' && role !== 'superadmin') return;

        // Only inject into settings page content — use specific selector
        const page = document.querySelector('[data-page="settings"]') || document.querySelector('.page-content');
        if(!page) return;
        // Double-check: page must contain settings-related content
        const target = page.querySelector('.card-body, .card');
        if(!target) return;
        injected = true;

        const url = State.user.avatar_url;
        const has = url && url.length > 1;

        const sec = document.createElement('div');
        sec.id = 'admin-personal-avatar';
        sec.className = 'card';
        sec.style.cssText = 'margin-bottom:24px;';
        sec.innerHTML = `
            <div class="card-header">
                <h3 style="margin:0;font-size:16px;">Dein Profilbild</h3>
                <p class="text-muted text-sm" style="margin:4px 0 0;">Wird bei deinen Community-Posts und Kommentaren angezeigt</p>
            </div>
            <div class="card-body" style="display:flex;align-items:center;gap:20px;flex-wrap:wrap;">
                <div id="adm-av-preview" style="width:72px;height:72px;border-radius:50%;background:var(--bg-secondary);display:flex;align-items:center;justify-content:center;overflow:hidden;border:3px solid var(--border);flex-shrink:0;">
                    ${has ? '<img src="'+H.esc(url)+'" style="width:100%;height:100%;object-fit:cover;">' : '<span style="font-size:28px;color:var(--text-muted);">&#x1F464;</span>'}
                </div>
                <div style="flex:1;min-width:200px;">
                    <label class="btn btn-primary btn-sm" style="cursor:pointer;display:inline-flex;align-items:center;gap:6px;">
                        &#x1F4F7; Bild hochladen
                        <input type="file" id="adm-av-file" accept="image/jpeg,image/png,image/gif,image/webp" style="display:none;">
                    </label>
                    <button class="btn btn-ghost btn-sm" id="adm-av-remove" style="${has?'':'display:none;'}margin-left:8px;">Entfernen</button>
                    <div class="text-muted text-sm" style="margin-top:6px;">JPG, PNG, GIF, WebP &middot; Max 2 MB &middot; Empfohlen: 200x200px</div>
                </div>
            </div>`;

        const firstCard = target.closest('.card') || target;
        firstCard.parentNode.insertBefore(sec, firstCard);

        document.getElementById('adm-av-file').addEventListener('change', upload);
        document.getElementById('adm-av-remove').addEventListener('click', remove);
    }

    function cleanup(){
        const el = document.getElementById('admin-personal-avatar');
        if(el) el.remove();
        injected = false;
    }

    function setPreview(url){
        const p = document.getElementById('adm-av-preview');
        const r = document.getElementById('adm-av-remove');
        if(!p) return;
        if(url){
            p.innerHTML = '<img src="'+H.esc(url)+'" style="width:100%;height:100%;object-fit:cover;">';
            if(r) r.style.display = 'inline-flex';
        } else {
            p.innerHTML = '<span style="font-size:28px;color:var(--text-muted);">&#x1F464;</span>';
            if(r) r.style.display = 'none';
        }
    }

    async function upload(e){
        const file = e.target.files[0];
        if(!file) return;
        if(file.size > 2*1024*1024){ Toast.error('Max 2 MB'); return; }
        Toast.info('Wird hochgeladen...');
        const fd = new FormData();
        fd.append('file', file);
        try {
            const res = await fetch(API.base+'/avatar/upload',{
                method:'POST',
                headers:{'Authorization':'Bearer '+State.token},
                credentials:'include', body:fd
            });
            const data = await res.json();
            if(res.ok && data.data?.avatar_url){
                setPreview(data.data.avatar_url);
                if(State.user) State.user.avatar_url = data.data.avatar_url;
                Toast.success('Profilbild gespeichert!');
            } else {
                Toast.error(data.message||'Upload fehlgeschlagen');
            }
        } catch{ Toast.error('Upload-Fehler'); }
        e.target.value = '';
    }

    async function remove(){
        if(!confirm('Profilbild entfernen?')) return;
        try {
            await API.patch('/users/me',{avatar_url:''});
            setPreview(null);
            if(State.user) State.user.avatar_url = null;
            Toast.success('Profilbild entfernt');
        } catch{ Toast.error('Fehler'); }
    }

    setInterval(()=>{
        if(location.pathname==='/admin/settings'){
            if(!injected) setTimeout(inject,300);
        } else {
            // Active cleanup: remove element when navigating away
            if(injected || document.getElementById('admin-personal-avatar')) cleanup();
        }
    },700);
})();
