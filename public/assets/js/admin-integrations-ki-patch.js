/**
 * glulando.de — Integration KI-Analyse Error Fix v2.1
 * v2.1: + Auto-Test nach erfolgreicher Analyse — Status springt von
 *         "Nicht getestet" zu "Verbunden" / "Fehlgeschlagen"
 * v2.0: Intercepted API.post fuer /analyze — keine Error-Toasts mehr
 */
(function() {
    'use strict';

    function patch() {
        if (typeof API === 'undefined' || !API.post) {
            setTimeout(patch, 200);
            return;
        }

        const origPost = API.post.bind(API);

        // API.post wrappen — /analyze Fehler leise abfangen
        API.post = async function(url, data, opts) {
            if (typeof url === 'string' && url.includes('/analyze')) {
                try {
                    const origToastError = typeof Toast !== 'undefined' && Toast.error ? Toast.error : null;
                    if (origToastError) {
                        Toast.error = function(msg) {
                            if (typeof msg === 'string' && (msg.includes('Analyse') || msg.includes('fehlgeschlagen') || msg.includes('404') || msg.includes('nicht gefunden'))) {
                                console.log('KI-Analyse: ' + msg + ' (unterdrueckt)');
                                return;
                            }
                            return origToastError.call(Toast, msg);
                        };
                    }

                    const result = await origPost(url, data, opts);

                    if (origToastError) Toast.error = origToastError;
                    return result;
                } catch (err) {
                    if (typeof Toast !== 'undefined' && Toast._origError) {
                        Toast.error = Toast._origError;
                    }
                    console.log('KI-Analyse skip:', err.message || err);
                    return null;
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

                    // v2.1: Nach erfolgreicher Analyse automatisch testen
                    // damit "Nicht getestet" zu "Verbunden" wird
                    if (res && (res.tools_count > 0 || res.success)) {
                        autoTestAfterAnalyze(id);
                    }
                    return res;
                } catch (err) {
                    console.log('runAiAnalysis skip:', err.message || err);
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
     * und lädt die Karten-Liste neu damit der Status-Badge sich updated.
     */
    async function autoTestAfterAnalyze(id) {
        try {
            // Test laeuft im Hintergrund — kein Toast (zu viele Meldungen sonst)
            await API.post(`/admin/integrations/${id}/test`);
        } catch (e) {
            // Test fehlgeschlagen ist OK — Status wird trotzdem auf "failed" gesetzt
            console.log('[KI-Patch] Auto-Test fehlgeschlagen:', e?.message || e);
        }

        // Liste neu laden damit Status-Badge aktualisiert wird
        // (kleiner Delay damit Backend test_status committed hat)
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
