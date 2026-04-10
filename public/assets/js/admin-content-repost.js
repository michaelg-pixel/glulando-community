/**
 * glulando.de — Content Repost v1.0
 * 1-Click: bestehenden Content fuer andere Plattform umformatieren
 * Instagram → LinkedIn (anderer Tonfall), Reel → TikTok etc.
 * REGEL: < 300 Zeilen
 */

window.ContentRepost = {

    open(contentId) {
        if (!contentId) { Toast.error('Content-ID fehlt'); return; }
        this._contentId = contentId;
        this._load();
    },

    async _load() {
        const res = await API.get('/content-calendar/' + this._contentId);
        if (!res?.item) { Toast.error('Content nicht gefunden'); return; }
        this._item = res.item;
        this._showModal();
    },

    _showModal() {
        const item = this._item;
        const ov = document.createElement('div'); ov.className = 'modal-overlay'; ov.id = 'crp-repost-ov';

        const platforms = {
            instagram: { icon: '\uD83D\uDCF8', label: 'Instagram', tone: 'Locker, Emojis, Hashtags' },
            linkedin: { icon: '\uD83D\uDCBC', label: 'LinkedIn', tone: 'Professionell, Business-Sprache' },
            tiktok: { icon: '\uD83C\uDFB5', label: 'TikTok', tone: 'Gen-Z, kurz, catchy' },
            facebook: { icon: '\uD83D\uDCD8', label: 'Facebook', tone: 'Community, Fragen stellen' },
            twitter: { icon: '\uD835\uDD4F', label: 'Twitter/X', tone: 'Knapp, provokant, Thread-f\u00e4hig' },
            youtube: { icon: '\u25B6\uFE0F', label: 'YouTube', tone: 'SEO-optimiert, Beschreibung' },
        };

        // Exclude current platform
        const available = Object.entries(platforms).filter(([k]) => k !== item.platform);

        const btns = available.map(([k, v]) => `
        <button class="btn w-full mb-2 crp-repost-btn" data-platform="${k}" style="text-align:left;padding:14px;border:1px solid var(--border);border-radius:10px;background:var(--card-bg);display:flex;gap:12px;align-items:center;">
            <div style="font-size:24px;">${v.icon}</div>
            <div style="flex:1;"><div class="font-semibold text-sm">${v.label}</div>
            <div class="text-xs text-muted">${v.tone}</div></div>
            <span class="text-xs" style="color:var(--primary);">1 Cr</span>
        </button>`).join('');

        const mediaThumb = item.media_urls?.length
            ? `<img src="${item.media_urls[0]}" style="width:48px;height:48px;border-radius:8px;object-fit:cover;flex-shrink:0;">`
            : '';

        ov.innerHTML = `
        <div class="modal" style="max-width:480px;width:calc(100% - 24px);margin:12px auto;max-height:90vh;overflow-y:auto;">
            <div class="modal-header flex justify-between items-center">
                <h2 style="margin:0;font-size:18px;">\u267B\uFE0F Repost</h2>
                <button class="btn btn-ghost" onclick="document.getElementById('crp-repost-ov')?.remove()">\u2715</button>
            </div>
            <div class="modal-body" style="padding:16px;">
                <div style="background:var(--bg-secondary);border-radius:10px;padding:12px;margin-bottom:16px;">
                    <div class="flex gap-3 items-center">
                        ${mediaThumb}
                        <div style="flex:1;min-width:0;">
                            <div class="font-semibold text-sm">${this._esc(item.title)}</div>
                            <div class="text-xs text-muted">${item.platform} \u2022 ${item.status}</div>
                        </div>
                    </div>
                </div>
                <div style="font-size:14px;font-weight:600;margin-bottom:10px;">Umformatieren f\u00fcr:</div>
                ${btns}
                <div id="crp-repost-result" style="display:none;margin-top:16px;"></div>
            </div>
        </div>`;

        document.body.appendChild(ov);
        ov.addEventListener('click', e => { if (e.target === ov) ov.remove(); });
        ov.querySelectorAll('.crp-repost-btn').forEach(btn => {
            btn.onclick = () => this._doRepost(btn.dataset.platform);
        });
    },

    async _doRepost(targetPlatform) {
        const btns = document.querySelectorAll('.crp-repost-btn');
        btns.forEach(b => { b.disabled = true; });
        const activeBtn = document.querySelector(`.crp-repost-btn[data-platform="${targetPlatform}"]`);
        if (activeBtn) activeBtn.innerHTML = '<span class="spinner-sm"></span> KI formatiert um...';

        const res = await API.post('/admin/content/repost', {
            content_id: this._contentId,
            target_platform: targetPlatform
        });

        btns.forEach(b => { b.disabled = false; });

        if (!res?.new_content) {
            Toast.error(res?.message || 'Fehler');
            this._load();
            return;
        }

        const n = res.new_content;
        const result = document.getElementById('crp-repost-result');
        result.style.display = 'block';
        result.innerHTML = `
        <div style="background:linear-gradient(135deg,rgba(16,185,129,.08),rgba(59,130,246,.06));border-radius:10px;padding:14px;">
            <div style="font-size:14px;font-weight:600;margin-bottom:8px;">\u2705 ${targetPlatform} Version erstellt</div>
            <div class="form-group mb-2"><label class="form-label text-xs">Neue Caption</label>
                <textarea class="form-textarea" id="crp-repost-caption" rows="3" style="font-size:13px;">${this._esc(n.caption || n.content || '')}</textarea></div>
            ${n.hashtags?.length ? `<div class="text-xs text-muted mb-2">${n.hashtags.join(' ')}</div>` : ''}
            <div class="flex gap-2">
                <button class="btn btn-primary btn-sm flex-1" id="crp-repost-save">\uD83D\uDCBE Im Kalender speichern</button>
                <button class="btn btn-secondary btn-sm" id="crp-repost-copy">\uD83D\uDCCB Kopieren</button>
            </div>
            <div class="text-xs text-muted mt-2">${res.credits_used || 1} Credit</div>
        </div>`;

        document.getElementById('crp-repost-copy').onclick = () => {
            const cap = document.getElementById('crp-repost-caption').value;
            navigator.clipboard.writeText(cap + '\n\n' + (n.hashtags || []).join(' ')).then(() => Toast.success('Kopiert!'));
        };

        document.getElementById('crp-repost-save').onclick = async () => {
            const cap = document.getElementById('crp-repost-caption').value;
            const saveRes = await API.post('/content-calendar', {
                title: this._item.title + ' (' + targetPlatform + ')',
                caption: cap, platform: targetPlatform, status: 'draft',
                media_urls: this._item.media_urls || [],
                hashtags: n.hashtags || []
            });
            if (saveRes) {
                Toast.success('Gespeichert!');
                document.getElementById('crp-repost-ov')?.remove();
                if (window._acfRefresh) window._acfRefresh();
            }
        };
    },

    _esc(t) { const d = document.createElement('div'); d.textContent = t || ''; return d.innerHTML; }
};

// Patch ContentFlow list to add repost button
(function() {
    const origLoad = window.PageAdminContentFlow;
    if (!origLoad) return;

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.acf-repost');
        if (btn) ContentRepost.open(btn.dataset.id);
    });
})();
