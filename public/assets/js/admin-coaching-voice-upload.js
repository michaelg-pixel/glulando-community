/**
 * admin-coaching-voice-upload.js
 * 
 * Verbindet den File-Input im Voice-Clone-Tab mit dem
 * POST /admin/coaching/clone-voice Endpoint.
 * 
 * Wird NACH admin-coaching-setup.js geladen.
 */

(function() {
    // Warte bis Voice-Tab gerendert wird
    var observer = new MutationObserver(function() {
        var fileInput = document.getElementById('voice-sample');
        if (fileInput && !fileInput._glBound) {
            fileInput._glBound = true;
            bindVoiceUpload(fileInput);
        }
    });
    observer.observe(document.body, { childList: true, subtree: true });

    function bindVoiceUpload(fileInput) {
        fileInput.addEventListener('change', async function() {
            var file = fileInput.files[0];
            if (!file) return;

            // Validierung
            var allowed = ['audio/mpeg', 'audio/mp3', 'audio/wav', 'audio/x-wav',
                           'audio/mp4', 'audio/x-m4a', 'audio/ogg', 'audio/webm'];
            if (!allowed.includes(file.type) && !file.name.match(/\.(mp3|wav|m4a|ogg|webm)$/i)) {
                Toast.error('Bitte MP3, WAV, M4A oder OGG hochladen');
                fileInput.value = '';
                return;
            }
            if (file.size > 25 * 1024 * 1024) {
                Toast.error('Datei zu gro\u00df (max. 25 MB)');
                fileInput.value = '';
                return;
            }

            // Consent pr\u00fcfen
            var consent = document.getElementById('vcfg-consent');
            if (consent && !consent.checked) {
                Toast.error('Bitte best\u00e4tige die Stimmrechte (DSGVO)');
                return;
            }

            // Upload-Status anzeigen
            var parent = fileInput.parentElement;
            var statusEl = document.createElement('div');
            statusEl.id = 'voice-upload-status';
            statusEl.style.cssText = 'padding:12px;border-radius:8px;background:#EEF2FF;border:1px solid #C7D2FE;margin-top:8px;font-size:13px;';
            statusEl.innerHTML = '<span style="animation:gc-pulse 1s infinite">\u23f3</span> Voice Clone wird erstellt... (kann 30-60 Sekunden dauern)';
            var oldStatus = document.getElementById('voice-upload-status');
            if (oldStatus) oldStatus.remove();
            parent.appendChild(statusEl);

            // Multipart-Upload
            var formData = new FormData();
            formData.append('audio', file);
            formData.append('voice_name', 'Coach Voice');

            try {
                var token = localStorage.getItem('token') || sessionStorage.getItem('token');
                var res = await fetch('/api/v1/admin/coaching/clone-voice', {
                    method: 'POST',
                    headers: { 'Authorization': 'Bearer ' + token },
                    body: formData
                });
                var data = await res.json();

                if (data.success && data.data && data.data.voice_id) {
                    statusEl.style.background = '#DCFCE7';
                    statusEl.style.borderColor = '#22C55E';
                    statusEl.innerHTML = '\u2705 <strong>Voice Clone erstellt!</strong> ID: ' + data.data.voice_id;

                    // Voice-ID in Eingabefeld setzen
                    var idInput = document.getElementById('vcfg-clone-id');
                    if (idInput) idInput.value = data.data.voice_id;

                    Toast.success('Voice Clone erfolgreich!');
                } else {
                    statusEl.style.background = '#FEE2E2';
                    statusEl.style.borderColor = '#EF4444';
                    statusEl.innerHTML = '\u274c ' + (data.message || 'Fehler beim Erstellen');
                    Toast.error(data.message || 'Voice Clone fehlgeschlagen');
                }
            } catch (err) {
                statusEl.style.background = '#FEE2E2';
                statusEl.style.borderColor = '#EF4444';
                statusEl.innerHTML = '\u274c Netzwerk-Fehler: ' + err.message;
                Toast.error('Upload fehlgeschlagen');
            }

            fileInput.value = '';
        });
    }
})();
