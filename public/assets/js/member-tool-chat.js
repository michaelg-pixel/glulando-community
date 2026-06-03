/**
 * glulando — Tool Generator Chat Integration v1.1
 * Erkennt [TOOL_GENERATE] Tags in Agent-Antworten,
 * ruft die Generate-API auf und zeigt Live-Vorschau im Chat.
 * v1.1: Fallback wenn window.renderMarkdown beim Patch-Zeitpunkt noch
 *       nicht definiert ist (verhindert "_origRenderMarkdown is not a function").
 */

(function () {
    // Patch renderMarkdown to detect tool tags
    const _origRenderMarkdown = window.renderMarkdown;

    // Sicherer Fallback: wenn das Original (noch) keine Funktion ist,
    // einfachen Escaper verwenden statt einen TypeError zu werfen.
    function _baseRender(text) {
        if (typeof _origRenderMarkdown === 'function') return _origRenderMarkdown(text);
        if (typeof window.renderMarkdown === 'function' && window.renderMarkdown !== _patched) {
            return window.renderMarkdown(text);
        }
        const d = document.createElement('div');
        d.textContent = text || '';
        return d.innerHTML.replace(/\n/g, '<br>');
    }

    function _patched(text) {
        if (!text) return '';

        // Detect [TOOL_GENERATE]{"prompt":"..."}[/TOOL_GENERATE]
        const toolRegex = /\[TOOL_GENERATE\]([\s\S]*?)\[\/TOOL_GENERATE\]/g;
        let match;
        const toolRequests = [];

        while ((match = toolRegex.exec(text)) !== null) {
            try {
                const parsed = JSON.parse(match[1]);
                const uid = 'tg-' + Date.now() + '-' + Math.random().toString(36).substr(2, 4);
                toolRequests.push({ uid, ...parsed });
                text = text.replace(match[0], `<div id="${uid}" class="tool-gen-placeholder" style="margin:12px 0;padding:16px;background:var(--bg-secondary,#f3f4f6);border-radius:12px;text-align:center;"><div style="font-size:1.5rem;margin-bottom:8px;">⏳</div><div style="font-size:.9rem;color:#6b7280;">Tool wird generiert...</div></div>`);
            } catch (e) {
                text = text.replace(match[0], '<div style="color:#ef4444;font-size:.85rem;">[Fehler: Ungültiges Tool-Format]</div>');
            }
        }

        // Render rest with original markdown (oder Fallback)
        let html = _baseRender(text);

        // Trigger async generation for each tool
        if (toolRequests.length > 0) {
            setTimeout(() => {
                toolRequests.forEach(req => generateToolInChat(req));
            }, 200);
        }

        return html;
    }

    window.renderMarkdown = _patched;

    async function generateToolInChat(req) {
        const container = document.getElementById(req.uid);
        if (!container) return;

        // Determine API path based on role
        const isAdmin = typeof State !== 'undefined' && (State.user?.role === 'admin' || State.user?.role === 'superadmin');
        const apiPath = isAdmin ? '/api/v1/admin/tools/generate' : '/api/v1/tools/generate';

        try {
            const res = await fetch(apiPath, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': 'Bearer ' + (State?.token || localStorage.getItem('token'))
                },
                body: JSON.stringify({
                    prompt: req.prompt,
                    category: req.category || 'allgemein'
                })
            });

            const json = await res.json();

            if (!res.ok) {
                container.innerHTML = `
                <div style="padding:12px;background:#fef2f2;border:1px solid #fecaca;border-radius:10px;text-align:center;">
                    <div style="font-size:1.2rem;margin-bottom:4px;">⚠️</div>
                    <div style="font-size:.85rem;color:#991b1b;">${json.message || 'Tool konnte nicht generiert werden.'}</div>
                </div>`;
                return;
            }

            const data = json.data;
            const toolId = data.id;

            container.innerHTML = `
            <div style="border:1px solid var(--border,#e5e7eb);border-radius:12px;overflow:hidden;background:#fff;">
                <div style="padding:10px 14px;background:var(--bg-secondary,#f9fafb);border-bottom:1px solid var(--border,#e5e7eb);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:6px;">
                    <div style="font-weight:600;font-size:.9rem;">🛠️ ${escHtml(data.title?.substring(0, 50) || 'Tool')}</div>
                </div>
                <iframe sandbox="allow-scripts" srcdoc="${escAttr(data.html)}" style="width:100%;height:320px;border:none;"></iframe>
                <div style="padding:10px 14px;display:flex;gap:8px;flex-wrap:wrap;border-top:1px solid var(--border,#e5e7eb);">
                    <button onclick="downloadToolHtml(${toolId})" style="flex:1;padding:6px 12px;border-radius:8px;border:1px solid #d1d5db;background:#fff;cursor:pointer;font-size:.85rem;">⬇️ Download</button>
                    <button onclick="copyToolCode(${toolId})" style="flex:1;padding:6px 12px;border-radius:8px;border:1px solid #d1d5db;background:#fff;cursor:pointer;font-size:.85rem;">📋 Kopieren</button>
                    <button onclick="regenerateTool(${toolId}, '${req.uid}')" style="flex:1;padding:6px 12px;border-radius:8px;border:1px solid #d1d5db;background:#fff;cursor:pointer;font-size:.85rem;">🔄 Anpassen</button>
                </div>
            </div>`;

            // Store HTML for copy
            window._toolHtmlCache = window._toolHtmlCache || {};
            window._toolHtmlCache[toolId] = data.html;

            // Scroll chat
            const msgs = document.getElementById('chat-messages');
            if (msgs) msgs.scrollTop = msgs.scrollHeight;

        } catch (e) {
            container.innerHTML = `
            <div style="padding:12px;background:#fef2f2;border:1px solid #fecaca;border-radius:10px;text-align:center;">
                <div style="font-size:.85rem;color:#991b1b;">Netzwerkfehler beim Generieren.</div>
            </div>`;
        }
    }

    // Global helper functions
    window.downloadToolHtml = async function (id) {
        const isAdmin = typeof State !== 'undefined' && (State.user?.role === 'admin' || State.user?.role === 'superadmin');
        const path = isAdmin ? `/api/v1/admin/tools/generated/${id}` : `/api/v1/tools/generated/${id}`;
        try {
            const res = await fetch(path, {
                headers: { 'Authorization': 'Bearer ' + (State?.token || localStorage.getItem('token')) }
            });
            const json = await res.json();
            const html = json.data?.tool?.html_content;
            if (!html) return alert('Kein HTML vorhanden.');
            const blob = new Blob([html], { type: 'text/html' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = (json.data.tool.tool_slug || 'tool') + '.html';
            a.click();
            URL.revokeObjectURL(url);
        } catch (e) { alert('Download-Fehler.'); }
    };

    window.copyToolCode = async function (id) {
        const html = window._toolHtmlCache?.[id];
        if (html) {
            await navigator.clipboard.writeText(html);
            if (typeof Toast !== 'undefined') Toast.success('HTML-Code kopiert!');
            else alert('✅ Kopiert!');
        }
    };

    window.regenerateTool = function (id, uid) {
        const prompt = window.prompt('Was soll geändert werden?');
        if (!prompt) return;

        const container = document.getElementById(uid);
        if (container) {
            container.innerHTML = `<div style="padding:16px;text-align:center;background:var(--bg-secondary,#f3f4f6);border-radius:12px;"><div style="font-size:1.5rem;margin-bottom:8px;">⏳</div><div style="font-size:.9rem;color:#6b7280;">Tool wird neu generiert...</div></div>`;
        }

        const isAdmin = typeof State !== 'undefined' && (State.user?.role === 'admin' || State.user?.role === 'superadmin');
        const path = isAdmin ? `/api/v1/admin/tools/generated/${id}/regenerate` : `/api/v1/tools/generated/${id}/regenerate`;

        fetch(path, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Authorization': 'Bearer ' + (State?.token || localStorage.getItem('token'))
            },
            body: JSON.stringify({ prompt })
        })
        .then(r => r.json())
        .then(json => {
            if (!json.data?.html) {
                if (container) container.innerHTML = '<div style="color:#ef4444;padding:8px;">Regenerierung fehlgeschlagen.</div>';
                return;
            }
            window._toolHtmlCache[id] = json.data.html;
            if (container) {
                container.innerHTML = `
                <div style="border:1px solid var(--border,#e5e7eb);border-radius:12px;overflow:hidden;background:#fff;">
                    <div style="padding:10px 14px;background:var(--bg-secondary,#f9fafb);border-bottom:1px solid var(--border,#e5e7eb);display:flex;justify-content:space-between;align-items:center;">
                        <div style="font-weight:600;font-size:.9rem;">🛠️ Tool (aktualisiert)</div>
                    </div>
                    <iframe sandbox="allow-scripts" srcdoc="${escAttr(json.data.html)}" style="width:100%;height:320px;border:none;"></iframe>
                    <div style="padding:10px 14px;display:flex;gap:8px;flex-wrap:wrap;border-top:1px solid var(--border,#e5e7eb);">
                        <button onclick="downloadToolHtml(${id})" style="flex:1;padding:6px 12px;border-radius:8px;border:1px solid #d1d5db;background:#fff;cursor:pointer;font-size:.85rem;">⬇️ Download</button>
                        <button onclick="copyToolCode(${id})" style="flex:1;padding:6px 12px;border-radius:8px;border:1px solid #d1d5db;background:#fff;cursor:pointer;font-size:.85rem;">📋 Kopieren</button>
                        <button onclick="regenerateTool(${id}, '${uid}')" style="flex:1;padding:6px 12px;border-radius:8px;border:1px solid #d1d5db;background:#fff;cursor:pointer;font-size:.85rem;">🔄 Anpassen</button>
                    </div>
                </div>`;
            }
        })
        .catch(() => {
            if (container) container.innerHTML = '<div style="color:#ef4444;padding:8px;">Fehler.</div>';
        });
    };

    function escHtml(str) {
        if (!str) return '';
        const d = document.createElement('div');
        d.textContent = str;
        return d.innerHTML;
    }

    function escAttr(str) {
        if (!str) return '';
        return str.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#39;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }
})();
