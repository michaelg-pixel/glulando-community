/**
 * glulando — Admin Agent-Tools v2 (Redirect)
 * Tools sind jetzt im Integrationen-Tab eingebettet.
 * Dieses File behält nur runAiAnalysis + AGENT_LABELS (global genutzt) + Redirects.
 */

const AGENT_LABELS = {
    coach: '🧑‍🏫 Coach', content: '✍️ Content', sales: '💰 Sales',
    support: '🎧 Support', navigator: '🧭 Navigator',
};

// KI-Analyse Helper (aufgerufen von admin-integrations)
async function runAiAnalysis(integrationId) {
    Toast.info('🤖 KI analysiert Provider... Das kann 10-20 Sekunden dauern.');
    const res = await API.post(`/admin/integrations/${integrationId}/analyze`);
    if (res?.success) {
        Toast.success(`✅ ${res.tools_count} Tools generiert fuer ${res.provider}!`);
        return res;
    } else {
        Toast.error(res?.error || 'Analyse fehlgeschlagen.');
        return null;
    }
}

// Redirect alte Routen → Integrationen#tools
Router.add('/admin/agent-tools', () => { Router.navigate('/admin/integrations#tools'); }, { auth: true, admin: true });
Router.add('/admin/prompt-preview', () => { Router.navigate('/admin/integrations#tools'); }, { auth: true, admin: true });
