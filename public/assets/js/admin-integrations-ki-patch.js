/**
 * glulando.de — Integration KI-Analyse Patch v2.2
 * v2.2 (20260503): Toast-Messages bei KI-Analyse-Fehler komplett unterdrueckt.
 *                  Vorher kamen "Gemini HTTP 400: API key not valid" und
 *                  "Analyse fehlgeschlagen" gleichzeitig — beides verwirrend.
 *                  Jetzt: bei Fehler nur dezenter Console-Log + Info-Toast.
 * v2.1: + Auto-Test nach erfolgreicher Analyse — Status springt von
 *         "Nicht getestet" zu "Verbunden" / "Fehlgeschlagen"
 * v2.0: Intercepted API.post fuer /analyze — keine Error-Toasts mehr
 */
(function() {
    'use strict';

    // Erkenne Analyse-Fehler-Patterns aus dem Backend
    const ANALYZE_ERROR_PATTERNS = [
        'Analyse',
        'analyse',
        'KI-Analyse',
        'fehlgeschlagen',
        '404',
        'nicht gefunden',
        'Gemini HTTP',
        'API key not valid',
        'Kein KI-Key',
        'Kein KI-API-Key',
        'KI-Antwort',
        'unerwartetes Format',
        'gueltiges JSON',
    ];

    function isAnalyzeError(msg) {
        if (typeof msg !== 'string') return false;
        return ANALYZE_ERROR_PATTERNS.some(p => msg.includes(p));
    }

    function patch() {
        if (typeof API === 'undefined' || !API.post) {
            setTimeout(patch, 200);
            return;
        }

        const origPost = API.post.bind(API);

        // API.post wrappen — /analyze Fehler-Toasts global unterdruecken
        API.post = async function(url, data, opts) {
            const isAnalyze = typeof url === 'string' && url.includes('/analyze');

            if (isAnalyze) {
                // Toast.error global temporaer ueberschreiben
                const origToastError = (typeof Toast !== 'undefined' && Toast.error) ? Toast.error : null;
                if (origToastError) {
                    Toast.error = function(msg) {
                        if (isAnalyzeError(msg)) {
                            console.log('[KI-Analyse] Fehler unterdrueckt: ' + msg);
                            return;
                        }
                        return origToastError.call(Toast, msg);
                    };
                }

                try {
                    const result = await origPost(url, data, opts);
                    return result;
                } catch (err) {
                    console.log('[KI-Analyse] Skip:', err.message || err);
                    return null;
                } finally {
                    if (origToastError) Toast.error = origToastError;
                }
            }

            return origPost(url, data, opts);
        };

        // runAiAnalysis wrappen — bei Erfolg auto-test triggern
        if (typeof window.runAiAnalysis === 'function') {
            const origAnalysis = window.runAiAnalysis;
            window.runAiAnalysis = async function(id) {
                try {
                    const res = await origAnalysis(id);

                    if (res && (res.tools_count > 0 || res.success)) {
                        // Erfolg → Auto-Test im Hintergrund
                        autoTestAfterAnalyze(id);
                    } else if (res && res.success === false) {
                        // Klar erkennbarer Fehler vom Backend → dezent informieren
                        if (typeof Toast !== 'undefined' && Toast.info) {
                            Toast.info('Keine neuen Tools erkannt.');
                        }
                    }
                    return res;
                } catch (err) {
                    console.log('[KI-Analyse] runAiAnalysis skip:', err.message || err);
                    if (typeof Toast !== 'undefined' && Toast.info) {
                        Toast.info('Keine neuen Tools erkannt.');
                    }
                    return null;
                }
            };
        }
    }

    /**
     * Triggert nach KI-Analyse den Provider-Test im Hintergrund
     * und laedt die Karten-Liste neu damit der Status-Badge sich updated.
     */
    async function autoTestAfterAnalyze(id) {
        try {
            await API.post(`/admin/integrations/${id}/test`);
        } catch (e) {
            console.log('[KI-Patch] Auto-Test fehlgeschlagen:', e?.message || e);
        }
        setTimeout(() => {
            if (typeof loadIntTab === 'function') {
                loadIntTab('active');
            }
        }, 600);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(patch, 100));
    } else {
        setTimeout(patch, 100);
    }
})();
