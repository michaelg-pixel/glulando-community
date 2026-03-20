/**
 * admin-funnel-phone-panel.js v1.0
 * Call-Script Editor, Provider-Auswahl, Call-Logs im Side-Panel
 */
(function () {
    window.FunnelPhonePanel = {
        async open(funnelId, stepId) {
            let existing = document.getElementById('phone-panel');
            if (existing) existing.remove();

            const panel = document.createElement('div');
            panel.id = 'phone-panel';
            panel.className = 'fixed right-0 top-0 h-full w-96 max-w-full bg-white shadow-2xl z-50 overflow-y-auto border-l flex flex-col';
            panel.innerHTML = `
                <div class="p-4 border-b flex items-center justify-between flex-shrink-0">
                    <h3 class="font-semibold text-sm">&#x1F4DE; Telefonie</h3>
                    <button id="close-phone-panel" class="text-gray-400 hover:text-gray-700 text-lg">&times;</button>
                </div>
                <div class="p-4 flex-1 overflow-y-auto space-y-4">
                    <div>
                        <label class="block text-xs font-medium mb-1">Provider</label>
                        <select id="phone-provider" class="w-full border rounded-lg px-3 py-2 text-sm">
                            <option value="retell">Retell AI</option>
                            <option value="vapi">Vapi</option>
                            <option value="bland">Bland AI</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium mb-1">Call-Script</label>
                        <textarea id="phone-script" rows="10" class="w-full border rounded-lg px-3 py-2 text-sm" placeholder="Script wird hier angezeigt..."></textarea>
                    </div>
                    <div class="flex gap-2">
                        <button id="btn-gen-script" class="flex-1 bg-purple-600 text-white rounded-lg py-2 text-xs font-medium hover:bg-purple-700">&#x2728; KI-Script</button>
                        <button id="btn-save-script" class="flex-1 bg-blue-600 text-white rounded-lg py-2 text-xs font-medium hover:bg-blue-700">Speichern</button>
                    </div>
                    <div class="border-t pt-4">
                        <h4 class="text-xs font-medium mb-2">Call-Statistiken</h4>
                        <div id="phone-stats" class="text-xs text-gray-500">Laden...</div>
                    </div>
                    <div class="border-t pt-4">
                        <h4 class="text-xs font-medium mb-2">Letzte Calls</h4>
                        <div id="phone-logs" class="space-y-2 text-xs">Laden...</div>
                    </div>
                </div>`;

            document.body.appendChild(panel);
            panel.querySelector('#close-phone-panel').onclick = () => panel.remove();

            panel.querySelector('#btn-gen-script').onclick = () => this.generateScript(funnelId);
            panel.querySelector('#btn-save-script').onclick = () => this.saveScript(funnelId, stepId);

            await this.loadStats(funnelId);
            await this.loadLogs(funnelId);
        },

        async generateScript(funnelId) {
            const provider = document.getElementById('phone-provider')?.value || 'retell';
            Toast.info('KI generiert Script...');
            try {
                const res = await API.post(`/admin/funnels/${funnelId}/phone/generate-script`, {
                    provider, niche: '', offer: '', price: '',
                });
                const ta = document.getElementById('phone-script');
                if (ta && res.data?.script) { ta.value = res.data.script; }
                Toast.success('Script generiert!');
            } catch (e) { Toast.error('Fehler.'); }
        },

        async saveScript(funnelId, stepId) {
            const script = document.getElementById('phone-script')?.value || '';
            const provider = document.getElementById('phone-provider')?.value || 'retell';
            if (!script.trim()) { Toast.error('Script leer.'); return; }
            try {
                await API.post(`/admin/funnels/${funnelId}/phone/save-script`, {
                    step_id: stepId, script, provider,
                });
                Toast.success('Script gespeichert.');
            } catch (e) { Toast.error('Fehler.'); }
        },

        async loadStats(funnelId) {
            const el = document.getElementById('phone-stats');
            if (!el) return;
            try {
                const res = await API.get(`/admin/funnels/${funnelId}/phone/stats`);
                const s = res.data?.stats;
                if (!s || !s.total_calls) { el.textContent = 'Noch keine Calls.'; return; }
                const avgDur = Math.round(s.avg_duration || 0);
                el.innerHTML = `
                    <div class="grid grid-cols-2 gap-2">
                        <div class="bg-gray-50 rounded-lg p-2"><div class="font-semibold">${s.total_calls}</div><div class="text-gray-400">Total</div></div>
                        <div class="bg-gray-50 rounded-lg p-2"><div class="font-semibold">${s.completed}</div><div class="text-gray-400">Abgeschlossen</div></div>
                        <div class="bg-gray-50 rounded-lg p-2"><div class="font-semibold">${s.qualified}</div><div class="text-gray-400">Qualifiziert</div></div>
                        <div class="bg-gray-50 rounded-lg p-2"><div class="font-semibold">${avgDur}s</div><div class="text-gray-400">Avg. Dauer</div></div>
                    </div>`;
            } catch (e) { el.textContent = 'Fehler.'; }
        },

        async loadLogs(funnelId) {
            const el = document.getElementById('phone-logs');
            if (!el) return;
            try {
                const res = await API.get(`/admin/funnels/${funnelId}/phone/logs`);
                const logs = res.data?.logs || [];
                if (!logs.length) { el.textContent = 'Noch keine Logs.'; return; }
                el.innerHTML = logs.slice(0, 10).map(l => {
                    const statusCls = { completed: 'text-green-600', failed: 'text-red-500', calling: 'text-blue-500' };
                    return `<div class="flex items-center justify-between border-b pb-1">
                        <span>${l.lead_phone || l.lead_email || '—'}</span>
                        <span class="${statusCls[l.status] || 'text-gray-400'}">${l.status}</span>
                    </div>`;
                }).join('');
            } catch (e) { el.textContent = 'Fehler.'; }
        },
    };
})();
