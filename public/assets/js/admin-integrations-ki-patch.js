/**
 * glulando.de — Integration KI-Analyse Error Suppression v1.0
 * Verhindert aggressive Error-Toasts wenn KI-Analyse fehlschlaegt.
 * Zeigt stattdessen Info-Toast und setzt Button zurueck.
 */
(function() {
    'use strict';

    // Warte bis DOM + admin-integrations.js geladen
    const patch = () => {
        const observer = new MutationObserver(() => {
            const btns = document.querySelectorAll('.analyze-int');
            btns.forEach(btn => {
                if (btn._kiPatched) return;
                btn._kiPatched = true;

                // Original-Listener entfernen durch Klonen
                const newBtn = btn.cloneNode(true);
                newBtn._kiPatched = true;
                btn.parentNode.replaceChild(newBtn, btn);

                newBtn.addEventListener('click', async (e) => {
                    e.stopPropagation();
                    newBtn.disabled = true;
                    newBtn.innerHTML = '<span class="spinner-sm"></span>';

                    try {
                        if (typeof runAiAnalysis === 'function') {
                            const res = await runAiAnalysis(newBtn.dataset.id);
                            newBtn.disabled = false;
                            newBtn.innerHTML = '\uD83E\uDD16 KI';
                            if (res && res.tools_count) {
                                if (typeof showAnalysisResult === 'function') {
                                    showAnalysisResult(res, newBtn.dataset.name);
                                } else {
                                    Toast.success(res.tools_count + ' Tools generiert!');
                                }
                            } else {
                                Toast.info('Keine neuen Tools erkannt.');
                            }
                        } else {
                            // runAiAnalysis nicht verfuegbar — leise abbrechen
                            newBtn.disabled = false;
                            newBtn.innerHTML = '\uD83E\uDD16 KI';
                            Toast.info('KI-Analyse nicht verfuegbar fuer diesen Provider.');
                        }
                    } catch (err) {
                        // Fehler abfangen statt Error-Toast
                        newBtn.disabled = false;
                        newBtn.innerHTML = '\uD83E\uDD16 KI';
                        console.warn('KI-Analyse skip:', err.message || err);
                    }
                });
            });
        });

        observer.observe(document.body, { childList: true, subtree: true });

        // Auch einmalig nach 1s ausfuehren
        setTimeout(() => {
            document.querySelectorAll('.analyze-int:not([data-ki-patched])').forEach(btn => {
                btn.dispatchEvent(new Event('_patch'));
            });
        }, 1000);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', patch);
    } else {
        setTimeout(patch, 200);
    }
})();
