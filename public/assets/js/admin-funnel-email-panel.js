/**
 * admin-funnel-email-panel.js v1.0
 * Email-Sequenz Editor im Side-Panel des Canvas
 * KI-Generierung, Betreff-Optimierung, Stats
 */
(function () {
    window.FunnelEmailPanel = {
        async open(funnelId, stepId) {
            let existing = document.getElementById('email-panel');
            if (existing) existing.remove();

            const panel = document.createElement('div');
            panel.id = 'email-panel';
            panel.className = 'fixed right-0 top-0 h-full w-96 max-w-full bg-white shadow-2xl z-50 overflow-y-auto border-l flex flex-col';
            panel.innerHTML = `
                <div class="p-4 border-b flex items-center justify-between flex-shrink-0">
                    <h3 class="font-semibold text-sm">&#x2709;&#xFE0F; E-Mail Sequenz</h3>
                    <button id="close-email-panel" class="text-gray-400 hover:text-gray-700 text-lg">&times;</button>
                </div>
                <div class="p-4 flex-1 overflow-y-auto">
                    <div id="email-list" class="space-y-3 mb-4"></div>
                    <div class="flex gap-2">
                        <button id="btn-add-email" class="flex-1 border border-dashed border-gray-300 rounded-lg py-2 text-xs text-gray-500 hover:border-blue-400 hover:text-blue-600">+ E-Mail hinzufuegen</button>
                        <button id="btn-gen-emails" class="flex-1 bg-purple-600 text-white rounded-lg py-2 text-xs font-medium hover:bg-purple-700">&#x2728; KI generieren</button>
                    </div>
                </div>`;

            document.body.appendChild(panel);
            panel.querySelector('#close-email-panel').onclick = () => panel.remove();

            panel.querySelector('#btn-add-email').onclick = () => this.addEmail(funnelId, stepId);
            panel.querySelector('#btn-gen-emails').onclick = () => this.generateEmails(funnelId);

            await this.loadEmails(funnelId);
        },

        async loadEmails(funnelId) {
            const list = document.getElementById('email-list');
            if (!list) return;
            try {
                const res = await API.get(`/admin/funnels/${funnelId}/emails`);
                const emails = res.data?.emails || [];
                if (!emails.length) {
                    list.innerHTML = '<p class="text-xs text-gray-400 text-center py-4">Noch keine E-Mails</p>';
                    return;
                }
                list.innerHTML = emails.map((e, i) => `
                    <div class="border rounded-xl p-3 ${e.status === 'disabled' ? 'opacity-50' : ''}">
                        <div class="flex items-center justify-between mb-1">
                            <span class="text-xs font-medium text-gray-700">Mail ${i + 1}</span>
                            <span class="text-[10px] text-gray-400">${e.delay_hours}h Delay</span>
                        </div>
                        <p class="text-sm font-medium truncate">${H.esc(e.subject || 'Kein Betreff')}</p>
                        <div class="flex gap-3 mt-2 text-[10px] text-gray-400">
                            <span>Gesendet: ${e.stats_sent}</span>
                            <span>Geoeffnet: ${e.stats_opened}</span>
                            <span>Klicks: ${e.stats_clicked}</span>
                        </div>
                        <div class="flex gap-1 mt-2">
                            <button onclick="FunnelEmailPanel.optimizeSubject(${funnelId}, ${e.id})" class="text-[10px] text-purple-600 hover:underline">Betreff optimieren</button>
                            <span class="text-gray-300">|</span>
                            <button onclick="FunnelEmailPanel.deleteEmail(${funnelId}, ${e.id})" class="text-[10px] text-red-500 hover:underline">Loeschen</button>
                        </div>
                    </div>
                `).join('');
            } catch (e) { list.innerHTML = '<p class="text-xs text-red-400">Fehler beim Laden.</p>'; }
        },

        async addEmail(funnelId, stepId) {
            try {
                await API.post(`/admin/funnels/${funnelId}/emails`, {
                    step_id: stepId, trigger_event: 'optin', delay_hours: 0,
                    subject: 'Neue E-Mail', body_text: '',
                });
                Toast.success('E-Mail hinzugefuegt.');
                await this.loadEmails(funnelId);
            } catch (e) { Toast.error('Fehler.'); }
        },

        async generateEmails(funnelId) {
            Toast.info('KI generiert E-Mails...');
            try {
                const res = await API.post(`/admin/funnels/${funnelId}/emails/generate`, {
                    count: 5, context: 'Funnel Follow-up', niche: '', offer: '',
                });
                Toast.success(`${res.data?.count || 0} E-Mails generiert!`);
                await this.loadEmails(funnelId);
            } catch (e) { Toast.error('Generierung fehlgeschlagen.'); }
        },

        async optimizeSubject(funnelId, emailId) {
            Toast.info('KI optimiert Betreff...');
            try {
                const res = await API.post(`/admin/funnels/${funnelId}/emails/${emailId}/optimize`);
                const suggestions = res.data?.suggestions || [];
                if (!suggestions.length) { Toast.info('Keine Vorschlaege.'); return; }
                alert('Vorschlaege:\n\n' + suggestions.map((s, i) => `${i + 1}. ${s}`).join('\n'));
            } catch (e) { Toast.error('Fehler.'); }
        },

        async deleteEmail(funnelId, emailId) {
            if (!confirm('E-Mail loeschen?')) return;
            try {
                await API.delete(`/admin/funnels/${funnelId}/emails/${emailId}`);
                Toast.success('Geloescht.');
                await this.loadEmails(funnelId);
            } catch (e) { Toast.error('Fehler.'); }
        },
    };
})();
