/**
 * glulando — Admin Bubble Voice Settings Patch v2.0
 * v2.0: Speichert zusammen mit Haupt-Save ueber /admin/bubble/settings
 *       Kein separater /webapp PATCH mehr — alles ein Endpoint
 * v1.0: Voice-Section in Bubble Settings injiziert
 */

(function() {
    if (typeof Router === 'undefined') return;

    var observer = new MutationObserver(function() {
        if (location.pathname !== '/admin/bubble-settings') return;
        if (document.getElementById('bs-voice-section')) return;

        var saveBtn = document.getElementById('bs-save-btn');
        if (!saveBtn) return;

        // Voice-Section erstellen
        var isDark = document.body.classList.contains('dark');
        var bg = isDark ? '#1E293B' : '#fff';
        var border = isDark ? 'rgba(255,255,255,.1)' : 'rgba(0,0,0,.1)';
        var borderLight = isDark ? 'rgba(255,255,255,.06)' : 'rgba(0,0,0,.06)';
        var txt = isDark ? '#F1F5F9' : '#1E293B';
        var txtMuted = isDark ? '#94A3B8' : '#64748B';
        var bgSec = isDark ? '#0F172A' : '#F1F5F9';

        var section = document.createElement('div');
        section.id = 'bs-voice-section';
        section.style.cssText = 'margin-bottom:20px;background:'+bg+';border:1px solid '+border+';border-radius:14px;overflow:hidden;';
        section.innerHTML =
            '<div style="padding:14px 20px;border-bottom:1px solid '+borderLight+';">'+
                '<h3 style="margin:0;font-size:15px;font-weight:600;color:'+txt+'">Sprachausgabe (Voice Clone)</h3>'+
                '<p style="margin:3px 0 0;font-size:12px;color:'+txtMuted+'">Members k&ouml;nnen sich KI-Antworten vorlesen lassen.</p>'+
            '</div>'+
            '<div style="padding:16px 20px;">'+
                '<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;">'+
                    '<span style="font-size:13px;color:'+txt+'">Voice aktiviert</span>'+
                    '<input type="checkbox" id="bs-voice-enabled" style="width:18px;height:18px;accent-color:#6366f1;cursor:pointer;">'+
                '</div>'+
                '<div style="margin-bottom:12px;">'+
                    '<label style="font-size:12px;color:'+txtMuted+';display:block;margin-bottom:4px;">Provider</label>'+
                    '<select id="bs-voice-provider" style="width:100%;padding:10px 14px;background:'+bgSec+';border:1px solid '+border+';border-radius:8px;color:'+txt+';font-size:14px;outline:none;box-sizing:border-box;">'+
                        '<option value="elevenlabs">ElevenLabs</option>'+
                        '<option value="openai">OpenAI TTS</option>'+
                        '<option value="google">Google TTS</option>'+
                    '</select>'+
                '</div>'+
                '<div style="margin-bottom:10px;">'+
                    '<label style="font-size:12px;color:'+txtMuted+';display:block;margin-bottom:4px;">Voice-ID (ElevenLabs)</label>'+
                    '<input type="text" id="bs-voice-id" placeholder="Optional: Custom Voice ID" style="width:100%;padding:10px 14px;background:'+bgSec+';border:1px solid '+border+';border-radius:8px;color:'+txt+';font-size:14px;outline:none;box-sizing:border-box;">'+
                '</div>'+
                '<div style="font-size:11px;color:'+txtMuted+'">1-2 Credits pro Vorlesen. ElevenLabs Voice Clone: Lade deine Stimme unter Integrationen hoch.</div>'+
            '</div>';

        saveBtn.parentNode.insertBefore(section, saveBtn);

        // Werte aus bereits geladenem API-Response befuellen
        _bsVoiceLoadFromApi();
    });

    observer.observe(document.body, { childList: true, subtree: true });

    async function _bsVoiceLoadFromApi() {
        var res = await API.get('/admin/bubble/settings');
        if (!res) return;
        var el = document.getElementById('bs-voice-enabled');
        if (el) el.checked = !!res.voice_enabled;
        var prov = document.getElementById('bs-voice-provider');
        if (prov) prov.value = res.voice_provider || 'elevenlabs';
        var vid = document.getElementById('bs-voice-id');
        if (vid) vid.value = res.voice_id || '';
    }

    // Globale Funktion: Voice-Daten fuer den Haupt-Save bereitstellen
    window._bsGetVoiceData = function() {
        return {
            voice_enabled: document.getElementById('bs-voice-enabled')?.checked || false,
            voice_provider: document.getElementById('bs-voice-provider')?.value || 'elevenlabs',
            voice_id: document.getElementById('bs-voice-id')?.value?.trim() || '',
        };
    };
})();
