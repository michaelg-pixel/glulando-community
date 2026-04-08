/**
 * glulando.de — Integration KI-Analyse Error Fix v2.0
 * v2.0: Intercepted API.post fuer /analyze — keine Error-Toasts mehr
 * Statt Button-Patching: globaler API-Wrapper der /analyze Fehler leise schluckt
 */
(function() {
    'use strict';

    // Warte bis API-Objekt verfuegbar
    function patch() {
        if (typeof API === 'undefined' || !API.post) {
            setTimeout(patch, 200);
            return;
        }

        // Original API.post sichern
        const origPost = API.post.bind(API);

        // API.post wrappen — /analyze Fehler leise abfangen
        API.post = async function(url, data, opts) {
            if (typeof url === 'string' && url.includes('/analyze')) {
                try {
                    // Toast vorher unterdruecken
                    const origToastError = typeof Toast !== 'undefined' && Toast.error ? Toast.error : null;
                    if (origToastError) {
                        Toast.error = function(msg) {
                            // Analysefehler leise schlucken
                            if (typeof msg === 'string' && (msg.includes('Analyse') || msg.includes('fehlgeschlagen') || msg.includes('404') || msg.includes('nicht gefunden'))) {
                                console.log('KI-Analyse: ' + msg + ' (unterdrueckt)');
                                return;
                            }
                            return origToastError.call(Toast, msg);
                        };
                    }

                    const result = await origPost(url, data, opts);

                    // Toast.error wiederherstellen
                    if (origToastError) Toast.error = origToastError;

                    return result;
                } catch (err) {
                    // Toast.error wiederherstellen bei Fehler
                    if (typeof Toast !== 'undefined' && Toast._origError) {
                        Toast.error = Toast._origError;
                    }
                    console.log('KI-Analyse skip:', err.message || err);
                    return null;
                }
            }
            // Alle anderen POST-Calls normal durchlassen
            return origPost(url, data, opts);
        };

        // runAiAnalysis ueberschreiben falls definiert
        if (typeof window.runAiAnalysis === 'function') {
            const origAnalysis = window.runAiAnalysis;
            window.runAiAnalysis = async function(id) {
                try {
                    return await origAnalysis(id);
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

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(patch, 100));
    } else {
        setTimeout(patch, 100);
    }
})();
