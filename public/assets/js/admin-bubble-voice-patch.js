/**
 * glulando — Admin Bubble Voice Settings Patch v1.0
 * Injiziert Voice-Einstellungen in die Bubble-Settings-Seite.
 */

(function() {
    const origRoute = Router.routes?.['/admin/bubble-settings'];
    if (!origRoute) return;

    // MutationObserver fuer Bubble-Settings Seite
    const observer = new MutationObserver(() => {
        if (location.pathname !== '/admin/bubble-settings') return;
        if (document.getElementById('bs-voice-section')) return;

        const saveBtn = document.getElementById('bs-save-btn');
        if (!saveBtn) return;

        const section = document.createElement('div');
        section.id = 'bs-voice-section';
        section.className = 'card';
        section.style.cssText = 'margin-bottom:20px;background:var(--bg-card,#1E293B);border:1px solid var(--border,rgba(255,255,255,.1));border-radius:14px;overflow:hidden;';
        section.innerHTML = `
            <div style="padding:16px 20px;border-bottom:1px solid var(--border,rgba(255,255,255,.08));">
                <h3 style="margin:0;font-size:15px;font-weight:600;">Sprachausgabe (Voice Clone)</h3>
                <p style="margin:3px 0 0;font-size:12px;color:var(--text-muted,#94A3B8);">Members koennen sich KI-Antworten vorlesen lassen.</p>
            </div>
            <div style="padding:16px 20px;">
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;">
                    <span style="font-size:13px;">Voice aktiviert</span>
                    <input type="checkbox" id="bs-voice-enabled" style="width:18px;height:18px;accent-color:#6366f1;cursor:pointer;">
                </div>
                <div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:12px;">
                    <div style="flex:1;min-width:140px;">
                        <label style="font-size:12px;color:var(--text-muted);display:block;margin-bottom:4px;">Provider</label>
                        <select id="bs-voice-provider" style="width:100%;padding:8px 12px;background:var(--bg-secondary);border:1px solid var(--border,rgba(255,255,255,.1));border-radius:8px;color:var(--text-primary);font-size:13px;">
                            <option value="elevenlabs">ElevenLabs</option>
                            <option value="openai">OpenAI TTS</option>
                            <option value="google">Google TTS</option>
                        </select>
                    </div>
                    <div style="flex:1;min-width:140px;">
                        <label style="font-size:12px;color:var(--text-muted);display:block;margin-bottom:4px;">Voice-ID (ElevenLabs)</label>
                        <input type="text" id="bs-voice-id" placeholder="Optional: Custom Voice ID" style="width:100%;padding:8px 12px;background:var(--bg-secondary);border:1px solid var(--border,rgba(255,255,255,.1));border-radius:8px;color:var(--text-primary);font-size:13px;">
                    </div>
                </div>
                <div style="font-size:11px;color:var(--text-muted);">1-2 Credits pro Vorlesen. ElevenLabs Voice Clone: Lade deine Stimme unter Integrationen hoch.</div>
            </div>
        `;

        saveBtn.parentNode.insertBefore(section, saveBtn);

        // Werte laden
        loadVoiceSettings();

        // Save-Hook erweitern
        const origClick = saveBtn.onclick;
        saveBtn.addEventListener('click', saveVoiceSettings);
    });

    observer.observe(document.body, { childList: true, subtree: true });

    async function loadVoiceSettings() {
        try {
            const res = await API.get('/admin/bubble/settings');
            // Voice-Daten aus webapp laden
            const w = await API.get('/webapp');
            document.getElementById('bs-voice-enabled').checked = w?.bubble_voice_enabled || false;
            document.getElementById('bs-voice-provider').value = w?.bubble_voice_provider || 'elevenlabs';
            document.getElementById('bs-voice-id').value = w?.bubble_voice_id || '';
        } catch(_) {}
    }

    async function saveVoiceSettings() {
        try {
            await API.patch('/webapp', {
                bubble_voice_enabled: document.getElementById('bs-voice-enabled')?.checked ? 1 : 0,
                bubble_voice_provider: document.getElementById('bs-voice-provider')?.value || 'elevenlabs',
                bubble_voice_id: document.getElementById('bs-voice-id')?.value?.trim() || '',
            });
        } catch(_) {}
    }
})();
