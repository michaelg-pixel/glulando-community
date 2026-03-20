/**
 * admin-funnel-analysis-widget.js v1.0
 * KI-Monitor Widget: Health Score, Analyse starten, Vorschlaege
 */
(function () {
    window.FunnelAnalysis = {
        async open(funnelId) {
            let existing = document.getElementById('analysis-panel');
            if (existing) existing.remove();

            const panel = document.createElement('div');
            panel.id = 'analysis-panel';
            panel.className = 'fixed right-0 top-0 h-full w-96 max-w-full bg-white shadow-2xl z-50 overflow-y-auto border-l flex flex-col';
            panel.innerHTML = `
                <div class="p-4 border-b flex items-center justify-between flex-shrink-0">
                    <h3 class="font-semibold text-sm">&#x1F4CA; KI-Monitor</h3>
                    <button id="close-analysis" class="text-gray-400 hover:text-gray-700 text-lg">&times;</button>
                </div>
                <div class="p-4 flex-1 overflow-y-auto space-y-4">
                    <div id="health-score-box" class="text-center py-6">
                        <div class="text-xs text-gray-400 mb-1">Health Score</div>
                        <div id="health-score" class="text-5xl font-bold text-gray-300">—</div>
                    </div>
                    <button id="btn-run-analysis" class="w-full bg-blue-600 text-white py-2.5 rounded-xl text-sm font-medium hover:bg-blue-700">
                        &#x1F50D; Analyse starten
                    </button>
                    <div id="suggestions-list" class="space-y-2"></div>
                    <div class="border-t pt-3">
                        <h4 class="text-xs font-medium mb-2">Verlauf (letzte 30 Tage)</h4>
                        <div id="score-history" class="text-xs text-gray-400">Laden...</div>
                    </div>
                </div>`;

            document.body.appendChild(panel);
            panel.querySelector('#close-analysis').onclick = () => panel.remove();
            panel.querySelector('#btn-run-analysis').onclick = () => this.runAnalysis(funnelId);

            await this.loadCurrent(funnelId);
            await this.loadHistory(funnelId);
        },

        async loadCurrent(funnelId) {
            try {
                const res = await API.get(`/admin/funnels/${funnelId}/analysis`);
                const a = res.data?.analysis;
                if (!a) return;
                this.renderScore(a.health_score);
                this.renderSuggestions(a.suggestions || []);
            } catch (e) { /* no previous analysis */ }
        },

        async runAnalysis(funnelId) {
            const btn = document.getElementById('btn-run-analysis');
            if (btn) { btn.disabled = true; btn.textContent = 'Analysiert...'; }

            try {
                const res = await API.post(`/admin/funnels/${funnelId}/analysis/run`);
                const d = res.data || {};
                this.renderScore(d.health_score || 0);
                this.renderSuggestions(d.suggestions || []);
                Toast.success('Analyse abgeschlossen!');
            } catch (e) {
                Toast.error('Analyse fehlgeschlagen.');
            } finally {
                if (btn) { btn.disabled = false; btn.textContent = '\uD83D\uDD0D Analyse starten'; }
            }
        },

        renderScore(score) {
            const el = document.getElementById('health-score');
            if (!el) return;
            const color = score >= 70 ? 'text-green-500' : score >= 40 ? 'text-yellow-500' : 'text-red-500';
            el.className = `text-5xl font-bold ${color}`;
            el.textContent = score;
        },

        renderSuggestions(suggestions) {
            const list = document.getElementById('suggestions-list');
            if (!list || !suggestions.length) return;
            const icons = { warning: '&#x26A0;&#xFE0F;', info: '&#x1F4A1;', success: '&#x2705;' };
            const bgCls = { warning: 'bg-yellow-50 border-yellow-200', info: 'bg-blue-50 border-blue-200', success: 'bg-green-50 border-green-200' };
            list.innerHTML = suggestions.map(s => `
                <div class="border rounded-xl p-3 ${bgCls[s.type] || 'bg-gray-50 border-gray-200'}">
                    <div class="flex items-start gap-2">
                        <span class="text-sm">${icons[s.type] || ''}</span>
                        <div>
                            <div class="text-xs font-medium">${H.esc(s.title || '')}</div>
                            <p class="text-[10px] text-gray-600 mt-0.5">${H.esc(s.description || '')}</p>
                        </div>
                    </div>
                </div>
            `).join('');
        },

        async loadHistory(funnelId) {
            const el = document.getElementById('score-history');
            if (!el) return;
            try {
                const res = await API.get(`/admin/funnels/${funnelId}/analysis/history`);
                const hist = res.data?.history || [];
                if (!hist.length) { el.textContent = 'Noch keine Daten.'; return; }
                el.innerHTML = hist.map(h => `
                    <div class="flex justify-between py-0.5">
                        <span>${h.analysis_date}</span>
                        <span class="font-medium">${h.health_score}</span>
                    </div>
                `).join('');
            } catch (e) { el.textContent = 'Fehler.'; }
        },
    };
})();
