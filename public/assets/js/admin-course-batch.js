/**
 * admin-course-batch.js v1.0
 * Massen-Kursproduktion UI — bis zu 100 Kurse in Queue
 * Mobile-first, kompakt, Status-Polling
 */
(function(){
'use strict';

window.AdminCourseBatch = {
    topics: [],
    status: null,
    pollTimer: null,

    render() {
        var el = document.getElementById('app-content') || document.getElementById('main-content');
        if (!el) return;
        el.innerHTML = '<div id="acb-root" style="max-width:700px;margin:0 auto;padding:1rem;"></div>';
        this.loadStatus();
    },

    async loadStatus() {
        try {
            var r = await API.get('/admin/course-batch/status');
            this.status = r;
            this.renderUI();
        } catch(e) { this.status = null; this.renderUI(); }
    },

    renderUI() {
        var root = document.getElementById('acb-root');
        if (!root) return;
        var s = this.status;
        var hasActive = s && (s.pending > 0 || s.processing > 0);

        root.innerHTML = '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem;flex-wrap:wrap;gap:.5rem">'
            + '<h2 style="margin:0;font-size:1.2rem">\uD83C\uDFAC Massen-Kursproduktion</h2>'
            + (hasActive ? '<button onclick="AdminCourseBatch.cancel()" style="padding:6px 14px;border-radius:8px;border:1px solid #fca5a5;background:#fff;color:#ef4444;cursor:pointer;font-size:.85rem;font-weight:600">\u274C Stoppen</button>' : '')
            + '</div>'
            + (hasActive ? this.renderProgress(s) : '')
            + (s && s.total > 0 ? this.renderRecent(s.recent) : '')
            + (!hasActive ? this.renderStartForm() : '');

        if (hasActive) this.startPolling();
        else this.stopPolling();
    },

    renderProgress(s) {
        var pct = s.percent || 0;
        var col = pct >= 100 ? '#22c55e' : '#6366f1';
        return '<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:1rem;margin-bottom:1rem">'
            + '<div style="display:flex;justify-content:space-between;font-size:.85rem;margin-bottom:.5rem">'
            + '<span>\u2705 ' + s.done + '/' + s.total + ' fertig</span>'
            + '<span style="color:#6366f1">\u23F3 ' + s.processing + ' aktiv \u00B7 ' + s.pending + ' warten</span>'
            + '</div>'
            + '<div style="background:#e2e8f0;border-radius:6px;height:10px;overflow:hidden">'
            + '<div style="background:' + col + ';height:100%;width:' + pct + '%;transition:width .5s;border-radius:6px"></div>'
            + '</div>'
            + (s.failed > 0 ? '<div style="color:#ef4444;font-size:.8rem;margin-top:.5rem">\u26A0 ' + s.failed + ' fehlgeschlagen</div>' : '')
            + '</div>';
    },

    renderRecent(items) {
        if (!items || !items.length) return '';
        var rows = items.slice(0, 10).map(function(it) {
            var icon = it.status === 'done' ? '\u2705' : it.status === 'processing' ? '\u23F3' : it.status === 'failed' ? '\u274C' : '\u23F8';
            var label = it.type === 'tools' ? '\uD83D\uDEE0 Tools' : '\uD83C\uDFA5 Kurs';
            return '<div style="display:flex;gap:8px;align-items:center;padding:8px 0;border-bottom:1px solid #f1f5f9;font-size:.85rem">'
                + '<span>' + icon + '</span>'
                + '<span style="flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + H.esc(it.topic) + '</span>'
                + '<span style="color:#94a3b8;font-size:.75rem;white-space:nowrap">' + label + '</span>'
                + '</div>';
        }).join('');
        return '<div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:.75rem 1rem;margin-bottom:1rem">'
            + '<div style="font-weight:700;font-size:.9rem;margin-bottom:.5rem">Letzte Auftr\u00E4ge</div>'
            + rows + '</div>';
    },

    renderStartForm() {
        return '<div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:1rem;margin-bottom:1rem">'
            + '<div style="font-weight:700;font-size:.95rem;margin-bottom:.75rem">\u2728 Neue Batch-Produktion</div>'
            + '<div style="margin-bottom:.75rem">'
            + '<label style="font-size:.85rem;font-weight:600;display:block;margin-bottom:4px">Haupt-Nische (EN)</label>'
            + '<input type="text" id="acb-niche" placeholder="z.B. Personal Finance, Fitness, Dog Training..." style="width:100%;padding:10px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:.9rem;box-sizing:border-box">'
            + '</div>'
            + '<div style="display:flex;gap:.5rem;margin-bottom:.75rem;flex-wrap:wrap">'
            + '<div style="flex:1;min-width:100px"><label style="font-size:.8rem;font-weight:600">Anzahl</label>'
            + '<select id="acb-count" style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:8px;font-size:.85rem">'
            + '<option value="10">10 Kurse</option><option value="20" selected>20 Kurse</option>'
            + '<option value="50">50 Kurse</option><option value="100">100 Kurse</option></select></div>'
            + '<div style="flex:1;min-width:100px"><label style="font-size:.8rem;font-weight:600">Sprache</label>'
            + '<select id="acb-lang" style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:8px;font-size:.85rem">'
            + '<option value="en" selected>English</option><option value="de">Deutsch</option></select></div>'
            + '</div>'
            + '<button onclick="AdminCourseBatch.findTopics()" id="acb-find-btn" style="width:100%;padding:10px;border-radius:8px;border:none;background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;font-weight:700;cursor:pointer;font-size:.95rem">'
            + '\uD83D\uDD0D Kurs-Themen finden</button>'
            + '</div>'
            + '<div id="acb-topics-area"></div>';
    },

    async findTopics() {
        var niche = document.getElementById('acb-niche')?.value?.trim();
        var count = parseInt(document.getElementById('acb-count')?.value || '20');
        if (!niche || niche.length < 3) return alert('Bitte Nische eingeben (min. 3 Zeichen)');
        var btn = document.getElementById('acb-find-btn');
        btn.disabled = true; btn.textContent = '\u23F3 KI analysiert Nische...';
        try {
            var r = await API.post('/admin/course-batch/niches', { niche: niche, count: count });
            this.topics = (r.topics || []).map(function(t){ t._selected = true; return t; });
            this.renderTopics();
        } catch(e) { alert('Fehler: ' + (e.message || 'Netzwerkfehler')); }
        btn.disabled = false; btn.textContent = '\uD83D\uDD0D Kurs-Themen finden';
    },

    renderTopics() {
        var area = document.getElementById('acb-topics-area');
        if (!area || !this.topics.length) return;
        var sel = this.topics.filter(function(t){ return t._selected; }).length;
        var lang = document.getElementById('acb-lang')?.value || 'en';
        area.innerHTML = '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem">'
            + '<span style="font-weight:700;font-size:.9rem">' + sel + '/' + this.topics.length + ' ausgew\u00E4hlt</span>'
            + '<button onclick="AdminCourseBatch.toggleAll()" style="padding:4px 10px;border-radius:6px;border:1px solid #d1d5db;background:#fff;cursor:pointer;font-size:.8rem">Alle an/aus</button>'
            + '</div>'
            + '<div style="display:flex;flex-direction:column;gap:6px;margin-bottom:1rem">'
            + this.topics.map(function(t, i){
                var bg = t._selected ? '#f0fdf4' : '#fafafa';
                var bdr = t._selected ? '#86efac' : '#e5e7eb';
                return '<div onclick="AdminCourseBatch.toggle(' + i + ')" style="background:' + bg + ';border:1px solid ' + bdr + ';border-radius:10px;padding:10px 12px;cursor:pointer;transition:all .15s">'
                    + '<div style="display:flex;justify-content:space-between;align-items:center">'
                    + '<span style="font-size:.85rem;font-weight:600;flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">'
                    + (t._selected ? '\u2705 ' : '\u2B1C ') + H.esc(t.topic) + '</span>'
                    + '<span style="font-size:.75rem;color:#6b7280;white-space:nowrap;margin-left:8px">$' + (t.suggested_price || 97) + ' \u00B7 ' + (t.chapters || 5) + ' Kap.</span>'
                    + '</div></div>';
            }).join('')
            + '</div>'
            + '<button onclick="AdminCourseBatch.startBatch()" id="acb-start-btn" style="width:100%;padding:12px;border-radius:10px;border:none;background:linear-gradient(135deg,#059669,#10b981);color:#fff;font-weight:700;cursor:pointer;font-size:1rem">'
            + '\uD83D\uDE80 ' + sel + ' Kurse + Tools produzieren</button>'
            + '<p style="text-align:center;color:#6b7280;font-size:.8rem;margin-top:.5rem">'
            + 'Dauer: ca. ' + Math.ceil(sel * 5 / 60) + '-' + Math.ceil(sel * 8 / 60) + ' Stunden \u00B7 Cron muss aktiv sein</p>';
    },

    toggle(i) {
        this.topics[i]._selected = !this.topics[i]._selected;
        this.renderTopics();
    },
    toggleAll() {
        var allOn = this.topics.every(function(t){ return t._selected; });
        this.topics.forEach(function(t){ t._selected = !allOn; });
        this.renderTopics();
    },

    async startBatch() {
        var selected = this.topics.filter(function(t){ return t._selected; });
        if (!selected.length) return alert('Mindestens 1 Kurs ausw\u00E4hlen');
        var lang = document.getElementById('acb-lang')?.value || 'en';
        var courses = selected.map(function(t){
            return { topic: t.topic, chapters: t.chapters || 5, level: t.level || 'beginner',
                     niche: t.target_audience || '', target_audience: t.target_audience || '',
                     language: lang, suggested_price: t.suggested_price || 97 };
        });
        var btn = document.getElementById('acb-start-btn');
        btn.disabled = true; btn.textContent = '\u23F3 Queue wird gef\u00FCllt...';
        try {
            var r = await API.post('/admin/course-batch/start', { courses: courses, voice_provider: 'google' });
            alert('\u2705 ' + (r.queued || 0) + ' Kurse in Queue! Cron verarbeitet automatisch.');
            this.topics = [];
            this.loadStatus();
        } catch(e) { alert('Fehler: ' + (e.message || 'Netzwerkfehler')); btn.disabled = false; btn.textContent = '\uD83D\uDE80 Starten'; }
    },

    async cancel() {
        if (!confirm('Alle wartenden Kurse abbrechen?')) return;
        try {
            await API.post('/admin/course-batch/cancel', {});
            this.loadStatus();
        } catch(e) { alert('Fehler'); }
    },

    startPolling() {
        if (this.pollTimer) return;
        var self = this;
        this.pollTimer = setInterval(function(){ self.loadStatus(); }, 10000);
    },
    stopPolling() {
        if (this.pollTimer) { clearInterval(this.pollTimer); this.pollTimer = null; }
    }
};

// Route
if (typeof Router !== 'undefined') {
    Router.add('/admin/course-batch', function() {
        Layout.setTitle('Massen-Kursproduktion');
        AdminCourseBatch.render();
    }, { auth: true, admin: true });
}
})();
