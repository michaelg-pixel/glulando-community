/**
 * glulando — Action Result Renderer v1.0
 * Rendert Action-Ergebnisse (Bilder, Posts, Emails etc.) als Cards im Chat
 * Hängt sich in die Chat-Response-Verarbeitung ein
 */

const ActionRenderer = {

    /**
     * Prüft ob eine Chat-Response ein action_result enthält und rendert es
     * @param {object} res - API Response von /chat/message
     * @returns {string} HTML für die Action-Card oder ''
     */
    render(res) {
        if (!res?.action_result) return '';
        const ar = res.action_result;
        if (ar.type === 'error') return this.renderError(ar);

        switch (ar.type) {
            case 'image':        return this.renderImage(ar);
            case 'social_post':  return this.renderSocialPost(ar);
            case 'email':        return this.renderEmail(ar);
            case 'blog':         return this.renderBlog(ar);
            case 'content_plan': return this.renderContentPlan(ar);
            case 'landing_page': return this.renderQueued(ar, '🌐', 'Landing Page');
            case 'vsl':          return this.renderQueued(ar, '🎬', 'VSL');
            case 'webinar':      return this.renderQueued(ar, '🎤', 'Webinar');
            case 'course':       return this.renderQueued(ar, '📚', 'Kurs-Outline');
            default:             return '';
        }
    },

    renderImage(ar) {
        const url = ar.url || '';
        if (!url) return '';
        return `<div class="gl-action-card">
            <div class="gl-action-header">🖼 Bild generiert <span class="gl-action-credits">💎 ${ar.credits || 1} Credit</span></div>
            <img src="${H.esc(url)}" alt="Generiertes Bild" class="gl-action-img" onclick="window.open('${H.esc(url)}','_blank')" />
            <div class="gl-action-footer">
                <a href="${H.esc(url)}" download class="btn btn-sm btn-primary">⬇ Download</a>
                <button class="btn btn-sm btn-secondary" onclick="navigator.clipboard.writeText('${H.esc(url)}');Toast.success('Link kopiert!')">📋 Link kopieren</button>
            </div>
        </div>`;
    },

    renderSocialPost(ar) {
        const d = ar.data || {};
        const tags = (d.hashtags || []).map(h => `<span class="gl-tag">#${H.esc(h.replace('#',''))}</span>`).join(' ');
        return `<div class="gl-action-card">
            <div class="gl-action-header">📸 Instagram Post <span class="gl-action-credits">💎 ${ar.credits || 1} Credit</span></div>
            <div class="gl-action-body">
                <div class="gl-action-text">${H.esc(d.caption || '')}</div>
                ${tags ? `<div style="margin-top:8px">${tags}</div>` : ''}
                ${d.call_to_action ? `<div class="gl-action-cta">CTA: ${H.esc(d.call_to_action)}</div>` : ''}
            </div>
            <div class="gl-action-footer">
                <button class="btn btn-sm btn-primary" onclick="navigator.clipboard.writeText(\`${(d.caption||'').replace(/`/g,"'")}\n\n${(d.hashtags||[]).map(h=>'#'+h.replace('#','')).join(' ')}\`);Toast.success('Kopiert!')">📋 Text kopieren</button>
            </div>
        </div>`;
    },

    renderEmail(ar) {
        const d = ar.data || {};
        return `<div class="gl-action-card">
            <div class="gl-action-header">📧 E-Mail erstellt <span class="gl-action-credits">💎 ${ar.credits || 1} Credit</span></div>
            <div class="gl-action-body">
                <div class="gl-action-label">Betreff:</div>
                <div class="gl-action-text" style="font-weight:600">${H.esc(d.subject || '')}</div>
                <div class="gl-action-label" style="margin-top:8px">Inhalt:</div>
                <div class="gl-action-text gl-action-preview">${H.esc(d.body || '').substring(0, 300)}...</div>
                ${d.ps_line ? `<div class="gl-action-text" style="margin-top:6px;font-style:italic">P.S. ${H.esc(d.ps_line)}</div>` : ''}
            </div>
            <div class="gl-action-footer">
                <button class="btn btn-sm btn-primary" onclick="navigator.clipboard.writeText(\`Betreff: ${(d.subject||'').replace(/`/g,"'")}\n\n${(d.body||'').replace(/`/g,"'")}\n\nP.S. ${(d.ps_line||'').replace(/`/g,"'")}\`);Toast.success('Kopiert!')">📋 Alles kopieren</button>
            </div>
        </div>`;
    },

    renderBlog(ar) {
        const d = ar.data || {};
        const sections = d.sections || [];
        const preview = sections.slice(0, 2).map(s => `<strong>${H.esc(s.heading || '')}</strong><br>${H.esc((s.content || '').substring(0, 150))}...`).join('<br><br>');
        return `<div class="gl-action-card">
            <div class="gl-action-header">📝 Blog-Artikel <span class="gl-action-credits">💎 ${ar.credits || 2} Credits</span></div>
            <div class="gl-action-body">
                <div class="gl-action-text" style="font-size:16px;font-weight:700">${H.esc(d.title || '')}</div>
                <div class="gl-action-preview" style="margin-top:8px">${preview}</div>
                <div class="text-muted text-sm" style="margin-top:6px">~${d.word_count || sections.length * 200} Wörter · ${sections.length} Abschnitte</div>
            </div>
            <div class="gl-action-footer">
                <button class="btn btn-sm btn-primary" onclick="ActionRenderer._copyBlog(this)" data-blog='${JSON.stringify(d).replace(/'/g,"&#39;")}'>📋 Artikel kopieren</button>
            </div>
        </div>`;
    },

    renderContentPlan(ar) {
        const d = ar.data || {};
        const plan = d.plan || [];
        const rows = plan.slice(0, 5).map(p =>
            `<div class="gl-plan-row">
                <span class="gl-plan-day">Tag ${p.day}</span>
                <span class="gl-plan-platform">${H.esc(p.platform || '')}</span>
                <span class="gl-plan-topic">${H.esc(p.topic || '')}</span>
            </div>`
        ).join('');
        return `<div class="gl-action-card">
            <div class="gl-action-header">📅 Content-Plan <span class="gl-action-credits">💎 ${ar.credits || 2} Credits</span></div>
            <div class="gl-action-body">${rows}${plan.length > 5 ? `<div class="text-muted text-sm">+ ${plan.length - 5} weitere Tage</div>` : ''}</div>
            <div class="gl-action-footer">
                <button class="btn btn-sm btn-primary" onclick="ActionRenderer._copyPlan(this)" data-plan='${JSON.stringify(plan).replace(/'/g,"&#39;")}'>📋 Plan kopieren</button>
            </div>
        </div>`;
    },

    renderQueued(ar, icon, label) {
        return `<div class="gl-action-card gl-action-queued">
            <div class="gl-action-header">${icon} ${label} wird erstellt... <span class="gl-action-credits">💎 ${ar.credits || 2} Credits</span></div>
            <div class="gl-action-body"><div class="text-muted">Die Generierung läuft im Hintergrund. Du findest das Ergebnis in deinem Dashboard.</div></div>
        </div>`;
    },

    renderError(ar) {
        return `<div class="gl-action-card gl-action-error">
            <div class="gl-action-header">⚠️ Aktion fehlgeschlagen</div>
            <div class="gl-action-body">${H.esc(ar.message || 'Unbekannter Fehler')}</div>
        </div>`;
    },

    _copyBlog(btn) {
        try {
            const d = JSON.parse(btn.dataset.blog);
            const text = `# ${d.title}\n\n` + (d.sections||[]).map(s => `## ${s.heading}\n\n${s.content}`).join('\n\n');
            navigator.clipboard.writeText(text);
            Toast.success('Blog-Artikel kopiert!');
        } catch(e) { Toast.error('Fehler beim Kopieren'); }
    },

    _copyPlan(btn) {
        try {
            const plan = JSON.parse(btn.dataset.plan);
            const text = plan.map(p => `Tag ${p.day} | ${p.platform} | ${p.type || ''} | ${p.topic}`).join('\n');
            navigator.clipboard.writeText(text);
            Toast.success('Content-Plan kopiert!');
        } catch(e) { Toast.error('Fehler beim Kopieren'); }
    }
};
