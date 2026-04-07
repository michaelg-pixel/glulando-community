/**
 * glulando.de — Course Queue Status Banner v2.0
 * v2.0: Gesamt-Fortschritt fuer 100+ Kurse, kompakte Darstellung
 * Pollt alle 15s, versteckt sich wenn Queue leer
 */
(function() {
    const API_URL = '/api/v1/admin/course-queue/active';
    let timer = null, lastPath = '';

    function token() { return localStorage.getItem('gl_token'); }
    function formatEta(sec) { if (!sec || sec < 10) return ''; if (sec < 60) return '< 1 Min'; if (sec < 3600) return Math.ceil(sec / 60) + ' Min'; return Math.floor(sec / 3600) + 'h ' + Math.ceil((sec % 3600) / 60) + 'min'; }
    function stepLabel(step) {
        if (!step) return ''; if (step === 'structure') return 'Skripte generieren'; if (step === 'db_save') return 'Speichern'; if (step === 'done') return 'Fertig';
        var m = step.match(/^(tts|image|render|upload)_(\d+)$/);
        if (m) { var l = { tts: 'Voice', image: 'Bild', render: 'Video', upload: 'Upload' }; return (l[m[1]] || m[1]) + ' Lekt. ' + m[2]; }
        return step;
    }

    function renderBanner(d) {
        var el = document.getElementById('cq-status-banner');
        if (!d.active && !d.done) { if (el) el.remove(); return; }
        if (!d.active && d.done) { if (el) el.remove(); return; }
        if (!el) { el = document.createElement('div'); el.id = 'cq-status-banner'; var t = document.getElementById('admin-courses'); if (t) t.parentNode.insertBefore(el, t); else return; }

        var processing = d.tasks.filter(function(t) { return t.status === 'processing'; });
        var pending = d.tasks.filter(function(t) { return t.status === 'pending'; });
        var totalQueue = d.total || (d.done + d.active);
        var showOverall = totalQueue > 3;
        var overallPct = totalQueue > 0 ? Math.round((d.done / totalQueue) * 100) : 0;

        var html = '<div class="cq-banner"><div class="cq-banner-header"><span class="cq-pulse"></span><strong>';
        if (showOverall) html += d.done + '/' + totalQueue + ' Kurse fertig';
        else html += d.active + ' Kurs' + (d.active > 1 ? 'e' : '') + ' in Produktion';
        html += '</strong>';
        if (d.failed > 0) html += '<span class="cq-failed-badge">' + d.failed + ' Fehler</span>';
        html += '</div>';

        // Gesamt-Fortschritt bei grossen Batches
        if (showOverall) {
            html += '<div class="cq-overall">';
            html += '<div class="cq-prog-wrap cq-prog-lg"><div class="cq-prog-fill cq-prog-green" style="width:' + overallPct + '%"></div></div>';
            html += '<div class="cq-overall-meta">' + overallPct + '% &middot; ' + d.processing + ' aktiv &middot; ' + (d.pending || 0) + ' warten</div>';
            html += '</div>';
        }

        // Aktive Tasks (max 3 mit Detail)
        processing.forEach(function(t) {
            var p = t.progress; var pct = p ? p.percent : 0; var eta = p ? formatEta(p.eta_sec) : '';
            html += '<div class="cq-task"><div class="cq-task-head">';
            html += '<span class="cq-task-title">' + (t.title || 'Kurs') + '</span>';
            html += '<span class="cq-task-meta">' + t.chapters + ' Lekt.' + (eta ? ' · ~' + eta : '') + '</span>';
            html += '</div><div class="cq-prog-wrap"><div class="cq-prog-fill" style="width:' + pct + '%"></div></div>';
            html += '<div class="cq-task-step">' + (p ? stepLabel(p.step) + ' — ' + pct + '%' : 'Startet...') + '</div></div>';
        });

        // Wartende (kompakt)
        if (!showOverall && pending.length) {
            html += '<div class="cq-pending">' + pending.length + ' weitere' + (pending.length > 1 ? '' : 'r') + ' Kurs' + (pending.length > 1 ? 'e' : '') + ' wartet</div>';
        }
        html += '</div>';
        el.innerHTML = html;
    }

    async function poll() {
        if (location.pathname !== '/admin/courses') { stop(); return; }
        try { var r = await fetch(API_URL, { headers: { 'Authorization': 'Bearer ' + token() } }); var j = await r.json(); if (j.success || j.data) renderBanner(j.data || j); } catch(e) {}
    }

    function start() { if (timer) return; poll(); timer = setInterval(poll, 15000); }
    function stop() { if (timer) { clearInterval(timer); timer = null; } var el = document.getElementById('cq-status-banner'); if (el) el.remove(); }
    setInterval(function() { var p = location.pathname; if (p !== lastPath) { lastPath = p; if (p === '/admin/courses') setTimeout(start, 500); else stop(); } }, 300);

    var style = document.createElement('style');
    style.textContent = [
    '.cq-banner{background:#fff;border:1px solid #e2e8f0;border-left:4px solid #8b5cf6;border-radius:12px;padding:16px;margin-bottom:16px;box-shadow:0 2px 8px rgba(0,0,0,.05)}',
    '.dark .cq-banner{background:#1e293b;border-color:#334155;border-left-color:#8b5cf6}',
    '.cq-banner-header{display:flex;align-items:center;gap:8px;margin-bottom:12px;font-size:14px;color:#1e293b}',
    '.dark .cq-banner-header{color:#f1f5f9}',
    '.cq-pulse{width:8px;height:8px;border-radius:50%;background:#8b5cf6;animation:cqPulse 1.5s infinite;flex-shrink:0}',
    '@keyframes cqPulse{0%,100%{opacity:1}50%{opacity:.3}}',
    '.cq-failed-badge{font-size:11px;background:#fee2e2;color:#dc2626;padding:2px 8px;border-radius:6px;margin-left:auto}',
    '.dark .cq-failed-badge{background:#7f1d1d;color:#fca5a5}',
    '.cq-overall{margin-bottom:12px}',
    '.cq-overall-meta{font-size:11px;color:#64748b;margin-top:4px;text-align:center}',
    '.cq-prog-wrap{height:6px;background:#e2e8f0;border-radius:3px;overflow:hidden}',
    '.cq-prog-lg{height:10px;border-radius:5px}',
    '.dark .cq-prog-wrap{background:#334155}',
    '.cq-prog-fill{height:100%;background:linear-gradient(90deg,#8b5cf6,#6366f1);border-radius:3px;transition:width .5s ease}',
    '.cq-prog-green{background:linear-gradient(90deg,#10b981,#059669)}',
    '.cq-task{margin-bottom:10px}.cq-task:last-child{margin-bottom:0}',
    '.cq-task-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:4px}',
    '.cq-task-title{font-weight:600;font-size:13px;color:#1e293b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:60%}',
    '.dark .cq-task-title{color:#e2e8f0}',
    '.cq-task-meta{font-size:11px;color:#94a3b8;flex-shrink:0}',
    '.cq-task-step{font-size:11px;color:#64748b;margin-top:3px}',
    '.cq-pending{font-size:12px;color:#94a3b8;padding-top:8px;border-top:1px solid #e2e8f0;margin-top:8px}',
    '.dark .cq-pending{border-color:#334155}'
    ].join('\n');
    document.head.appendChild(style);
})();
