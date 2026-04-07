/**
 * glulando.de — Course Queue Status Banner v1.0
 * Zeigt Produktions-Fortschritt auf /admin/courses
 * Pollt alle 15s, versteckt sich wenn Queue leer
 */
(function() {
    const API_URL = '/api/v1/admin/course-queue/active';
    let timer = null;
    let lastPath = '';

    function token() { return localStorage.getItem('gl_token'); }

    function formatEta(sec) {
        if (!sec || sec < 10) return '';
        if (sec < 60) return '< 1 Min';
        if (sec < 3600) return Math.ceil(sec / 60) + ' Min';
        return Math.floor(sec / 3600) + 'h ' + Math.ceil((sec % 3600) / 60) + 'min';
    }

    function stepLabel(step) {
        if (!step) return '';
        if (step === 'structure') return 'Skripte generieren';
        if (step === 'structure_done') return 'Struktur fertig';
        if (step === 'db_save') return 'Speichern';
        if (step === 'done') return 'Fertig';
        const m = step.match(/^(tts|image|render|upload)_(\d+)$/);
        if (m) {
            const labels = { tts: 'Voice', image: 'Bild', render: 'Video', upload: 'Upload' };
            return (labels[m[1]] || m[1]) + ' Lekt. ' + m[2];
        }
        return step;
    }

    function renderBanner(data) {
        let el = document.getElementById('cq-status-banner');
        if (!data.active) { if (el) el.remove(); return; }
        if (!el) {
            el = document.createElement('div');
            el.id = 'cq-status-banner';
            const target = document.getElementById('admin-courses');
            if (target) target.parentNode.insertBefore(el, target);
            else return;
        }
        const processing = data.tasks.filter(t => t.status === 'processing');
        const pending = data.tasks.filter(t => t.status === 'pending');
        let html = '<div class="cq-banner">';
        html += '<div class="cq-banner-header"><span class="cq-pulse"></span>';
        html += '<strong>' + data.active + ' Kurs' + (data.active > 1 ? 'e' : '') + ' in Produktion</strong></div>';

        processing.forEach(t => {
            const p = t.progress;
            const pct = p ? p.percent : 0;
            const eta = p ? formatEta(p.eta_sec) : '';
            html += '<div class="cq-task">';
            html += '<div class="cq-task-head">';
            html += '<span class="cq-task-title">' + (t.title || 'Kurs') + '</span>';
            html += '<span class="cq-task-meta">' + t.chapters + ' Lekt.' + (eta ? ' &middot; ~' + eta : '') + '</span>';
            html += '</div>';
            html += '<div class="cq-prog-wrap"><div class="cq-prog-fill" style="width:' + pct + '%"></div></div>';
            html += '<div class="cq-task-step">' + (p ? stepLabel(p.step) + ' &mdash; ' + pct + '%' : 'Startet...') + '</div>';
            html += '</div>';
        });

        if (pending.length) {
            html += '<div class="cq-pending">' + pending.length + ' weitere' + (pending.length > 1 ? '' : 'r') + ' Kurs wartet</div>';
        }
        html += '</div>';
        el.innerHTML = html;
    }

    async function poll() {
        if (location.pathname !== '/admin/courses') { stop(); return; }
        try {
            const r = await fetch(API_URL, { headers: { 'Authorization': 'Bearer ' + token() } });
            const j = await r.json();
            if (j.success || j.data) renderBanner(j.data || j);
        } catch(e) {}
    }

    function start() { if (timer) return; poll(); timer = setInterval(poll, 15000); }
    function stop() { if (timer) { clearInterval(timer); timer = null; } var el = document.getElementById('cq-status-banner'); if (el) el.remove(); }

    // Route-Watcher
    setInterval(function() {
        var p = location.pathname;
        if (p !== lastPath) {
            lastPath = p;
            if (p === '/admin/courses') setTimeout(start, 500);
            else stop();
        }
    }, 300);

    // CSS injizieren
    var style = document.createElement('style');
    style.textContent = `
    .cq-banner{background:#fff;border:1px solid #e2e8f0;border-left:4px solid #8b5cf6;border-radius:12px;padding:16px;margin-bottom:16px;box-shadow:0 2px 8px rgba(0,0,0,.05)}
    .dark .cq-banner{background:#1e293b;border-color:#334155;border-left-color:#8b5cf6}
    .cq-banner-header{display:flex;align-items:center;gap:8px;margin-bottom:12px;font-size:14px;color:#1e293b}
    .dark .cq-banner-header{color:#f1f5f9}
    .cq-pulse{width:8px;height:8px;border-radius:50%;background:#8b5cf6;animation:cqPulse 1.5s infinite}
    @keyframes cqPulse{0%,100%{opacity:1}50%{opacity:.3}}
    .cq-task{margin-bottom:10px}
    .cq-task:last-child{margin-bottom:0}
    .cq-task-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:4px}
    .cq-task-title{font-weight:600;font-size:13px;color:#1e293b}
    .dark .cq-task-title{color:#e2e8f0}
    .cq-task-meta{font-size:11px;color:#94a3b8}
    .cq-prog-wrap{height:6px;background:#e2e8f0;border-radius:3px;overflow:hidden}
    .dark .cq-prog-wrap{background:#334155}
    .cq-prog-fill{height:100%;background:linear-gradient(90deg,#8b5cf6,#6366f1);border-radius:3px;transition:width .5s ease}
    .cq-task-step{font-size:11px;color:#64748b;margin-top:3px}
    .cq-pending{font-size:12px;color:#94a3b8;padding-top:8px;border-top:1px solid #e2e8f0;margin-top:8px}
    .dark .cq-pending{border-color:#334155}
    `;
    document.head.appendChild(style);
})();
