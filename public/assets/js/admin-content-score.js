/**
 * glulando.de — Content Score v1.0
 * KI bewertet Posts: Hook-Staerke, Lesbarkeit, CTA, Hashtags
 * Score 1-100 mit Verbesserungsvorschlaegen
 * REGEL: < 300 Zeilen
 */

window.ContentScore = {

    async score(contentId) {
        const res = await API.get('/content-calendar/' + contentId);
        if (!res?.item) { Toast.error('Content nicht gefunden'); return; }
        this._show(res.item);
    },

    scoreInline(title, caption, hashtags, platform) {
        this._show({ title, content: caption, hashtags, platform, id: 0 });
    },

    async _show(item) {
        const ov = document.createElement('div'); ov.className = 'modal-overlay'; ov.id = 'cs-ov';
        ov.innerHTML = `
        <div class="modal" style="max-width:480px;width:calc(100% - 24px);margin:12px auto;max-height:90vh;overflow-y:auto;">
            <div class="modal-header flex justify-between items-center">
                <h2 style="margin:0;font-size:18px;">\uD83D\uDCCA Content Score</h2>
                <button class="btn btn-ghost" onclick="document.getElementById('cs-ov')?.remove()">\u2715</button>
            </div>
            <div class="modal-body" style="padding:16px;" id="cs-body">
                <div class="text-center" style="padding:24px;"><span class="spinner-sm"></span>
                <div class="text-sm text-muted mt-2">KI analysiert...</div></div>
            </div>
        </div>`;
        document.body.appendChild(ov);
        ov.addEventListener('click', e => { if (e.target === ov) ov.remove(); });

        const res = await API.post('/admin/content/score', {
            title: item.title || '',
            caption: item.content || '',
            hashtags: item.hashtags || [],
            platform: item.platform || 'instagram',
            content_id: item.id || 0
        });

        if (!res?.score) {
            document.getElementById('cs-body').innerHTML = '<div class="text-center text-muted">\u274C Analyse fehlgeschlagen</div>';
            return;
        }

        this._renderScore(res, item);
    },

    _renderScore(res, item) {
        const s = res.score;
        const total = s.total || 0;
        const color = total >= 80 ? '#10B981' : total >= 60 ? '#F59E0B' : total >= 40 ? '#EF4444' : '#DC2626';
        const label = total >= 80 ? '\uD83D\uDD25 Excellent' : total >= 60 ? '\u2705 Gut' : total >= 40 ? '\u26A0\uFE0F Verbesserbar' : '\u274C Schwach';

        const dims = [
            { key: 'hook', icon: '\uD83C\uDFA3', label: 'Hook-St\u00e4rke', desc: 'Stoppt der erste Satz den Scroll?' },
            { key: 'readability', icon: '\uD83D\uDCD6', label: 'Lesbarkeit', desc: 'Klarheit, Satzl\u00e4nge, Struktur' },
            { key: 'cta', icon: '\uD83C\uDFAF', label: 'CTA-Klarheit', desc: 'Klarer Call-to-Action vorhanden?' },
            { key: 'hashtags', icon: '#\uFE0F\u20E3', label: 'Hashtag-Relevanz', desc: 'Passend, nicht zu viele/wenige?' },
            { key: 'engagement', icon: '\uD83D\uDCAC', label: 'Engagement-Potenzial', desc: 'Regt zum Kommentieren/Teilen an?' },
        ];

        const barsHtml = dims.map(d => {
            const val = s[d.key] || 0;
            const barCol = val >= 80 ? '#10B981' : val >= 60 ? '#F59E0B' : '#EF4444';
            return `
            <div style="margin-bottom:10px;">
                <div class="flex justify-between items-center mb-1">
                    <span style="font-size:12px;">${d.icon} ${d.label}</span>
                    <span style="font-size:12px;font-weight:600;color:${barCol};">${val}/100</span>
                </div>
                <div style="height:6px;background:var(--border);border-radius:3px;overflow:hidden;">
                    <div style="height:100%;width:${val}%;background:${barCol};border-radius:3px;transition:width .5s;"></div>
                </div>
                <div class="text-xs text-muted mt-1">${d.desc}</div>
            </div>`;
        }).join('');

        const tips = (res.improvements || []).map(tip => `
            <div class="flex gap-2 items-start mb-2" style="font-size:13px;">
                <span style="flex-shrink:0;">${tip.priority === 'high' ? '\uD83D\uDD34' : tip.priority === 'medium' ? '\uD83D\uDFE1' : '\uD83D\uDFE2'}</span>
                <div><div class="font-semibold">${this._esc(tip.title)}</div>
                <div class="text-muted">${this._esc(tip.suggestion)}</div></div>
            </div>`).join('');

        document.getElementById('cs-body').innerHTML = `
        <div style="text-align:center;margin-bottom:20px;">
            <div style="position:relative;width:100px;height:100px;margin:0 auto;">
                <svg width="100" height="100" viewBox="0 0 100 100">
                    <circle cx="50" cy="50" r="42" fill="none" stroke="var(--border)" stroke-width="8"/>
                    <circle cx="50" cy="50" r="42" fill="none" stroke="${color}" stroke-width="8"
                        stroke-dasharray="${total * 2.64} 264" stroke-dashoffset="0"
                        transform="rotate(-90 50 50)" stroke-linecap="round"/>
                </svg>
                <div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;flex-direction:column;">
                    <div style="font-size:28px;font-weight:800;color:${color};">${total}</div>
                    <div style="font-size:10px;color:var(--text-muted);">/ 100</div>
                </div>
            </div>
            <div style="font-size:15px;font-weight:600;margin-top:8px;">${label}</div>
            <div class="text-xs text-muted">${item.platform || 'instagram'} \u2022 ${this._esc(item.title || '')}</div>
        </div>

        <div style="background:var(--bg-secondary);border-radius:10px;padding:14px;margin-bottom:16px;">
            ${barsHtml}
        </div>

        ${tips ? `<div style="margin-bottom:16px;">
            <div style="font-size:14px;font-weight:600;margin-bottom:10px;">\uD83D\uDCA1 Verbesserungsvorschl\u00e4ge</div>
            ${tips}
        </div>` : ''}

        ${res.improved_caption ? `
        <div style="background:linear-gradient(135deg,rgba(16,185,129,.06),rgba(59,130,246,.06));border-radius:10px;padding:14px;margin-bottom:16px;">
            <div style="font-size:13px;font-weight:600;margin-bottom:6px;">\u2728 Optimierte Version</div>
            <div style="font-size:13px;color:var(--text-secondary);">${this._esc(res.improved_caption)}</div>
            <button class="btn btn-ghost btn-sm mt-2" onclick="navigator.clipboard.writeText(${JSON.stringify(res.improved_caption)}).then(()=>Toast.success('Kopiert!'))">\uD83D\uDCCB Kopieren</button>
        </div>` : ''}

        <button class="btn btn-ghost w-full" onclick="document.getElementById('cs-ov')?.remove()">Schlie\u00dfen</button>`;
    },

    _esc(t) { const d = document.createElement('div'); d.textContent = t || ''; return d.innerHTML; }
};
