/**
 * bubble-panel-action-fix.js v1.0
 * Wenn ein Action-Chip im Bubble-Panel geklickt wird:
 * - NICHT navigieren (würde Panel schließen + Kontext verlieren)
 * - Stattdessen: Follow-up Nachricht direkt im Panel senden
 * - Navigation erfolgt nur wenn User explizit "Zur Seite" sagt
 */
(function () {

    /* Intercept: Action-Chips im Panel → directSend statt navigate */
    document.addEventListener('click', function (e) {
        var chip = e.target.closest('.ba-action-chip, .ah-action-chip');
        if (!chip) return;

        // Nur im Panel abfangen (nicht im Admin/Home Chat)
        var inPanel = chip.closest('#ba-panel, #ba-panel-msgs');
        if (!inPanel) return;

        var action = chip.dataset.action;
        var target = chip.dataset.target || chip.textContent.trim();

        // navigate-Chips: in Follow-up umwandeln
        if (action === 'navigate' && target) {
            e.preventDefault();
            e.stopImmediatePropagation();

            // Beschreibenden Text aus Label nehmen
            var label = chip.textContent.trim();
            var followMsg = label + ' — erkläre mir das genauer und was ich konkret tun soll.';

            // directSend falls verfügbar (aus bubble-page-context)
            if (typeof BubbleAgent !== 'undefined' && BubbleAgent.send) {
                BubbleAgent.send(followMsg);
            }
            return;
        }

        // followup + habit: normal über BubbleAgent.send laufen lassen
        if ((action === 'followup' || action === 'habit') && target) {
            e.preventDefault();
            e.stopImmediatePropagation();
            if (typeof BubbleAgent !== 'undefined' && BubbleAgent.send) {
                BubbleAgent.send(target);
            }
        }

    }, true); // capture phase — vor core-send-pipeline

    /* Prompt-Verbesserung: KI soll im Panel-Kontext followup statt navigate nutzen */
    var _patchTries = 0;
    var _pi = setInterval(function () {
        _patchTries++;
        if (_patchTries > 40) { clearInterval(_pi); return; }
        if (typeof BubbleAgent === 'undefined' || !BubbleAgent._getPageType) return;
        clearInterval(_pi);

        var _origGetType = BubbleAgent._getPageType.bind(BubbleAgent);
        BubbleAgent._getPageType = function () {
            var t = _origGetType();
            // Panel-Kontext signalisieren — Backend-Prompt kann reagieren
            return BubbleAgent.panelOpen ? t + '_panel' : t;
        };
    }, 150);

    console.log('[BubblePanelActionFix] v1.0');
})();
