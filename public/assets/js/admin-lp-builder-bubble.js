/**
 * glulando.de — Page Builder KI Bubble Integration v1.0
 * Verbindet die Admin-Bubble mit dem Page Builder:
 * - Bubble erkennt Builder-Kontext
 * - Chips: "Seite analysieren", "Headline verbessern"
 * - Bubble kann direkt Elemente ändern via LPBuilder API
 */
(function() {
var _active = false;

function isBuildPage() { return window.location.pathname.startsWith('/admin/page-builder/') && window.location.pathname !== '/admin/page-builder/new'; }

// Warten bis Bubble vorhanden
var _init = setInterval(function() {
    if (!isBuildPage()) { clearInterval(_init); return; }
    if (typeof LPBuilder === 'undefined' || !LPBuilder.getPageId) return;
    clearInterval(_init); _active = true;
    hookBubble();
}, 500);

function hookBubble() {
    // Builder-Kontext in die Bubble injizieren
    if (window.BubbleVA && BubbleVA.setContext) {
        BubbleVA.setContext('page_builder', { pageId: LPBuilder.getPageId() });
    }

    // Chips für Builder-Kontext
    injectBuilderChips();

    // Message-Hook: Wenn Bubble antwortet, Aktionen ausführen
    var origSend = window.BubbleSend || null;
    window.LP_BUBBLE_HOOK = processBuilderReply;
}

function injectBuilderChips() {
    // Warten bis Chip-Container da
    setTimeout(function() {
        var chipArea = document.querySelector('.bubble-chips, .va-chips, [data-chips]');
        if (!chipArea) return;
        var chips = [
            { icon:'fas fa-chart-line', label:'Seite analysieren', fn: analyzeViaChat },
            { icon:'fas fa-pen', label:'Texte verbessern', fn: improveViaChat },
        ];
        chips.forEach(function(ch) {
            if (chipArea.querySelector('[data-lpki="'+ch.label+'"]')) return;
            var btn = document.createElement('button');
            btn.className = 'chip-btn'; btn.dataset.lpki = ch.label;
            btn.innerHTML = '<i class="'+ch.icon+'"></i> '+ch.label;
            btn.onclick = ch.fn;
            chipArea.appendChild(btn);
        });
    }, 800);
}

function getPageContext() {
    if (!window.LPBuilder) return '';
    var d = LPBuilder.getData(); var lines = [];
    (d.sections || []).forEach(function(sec, i) {
        var els = [];
        (sec.columns || []).forEach(function(col) {
            (col.elements || []).forEach(function(el) {
                var txt = el.content.text || el.content.title || el.content.headline || '';
                els.push(el.type + (txt ? '("' + txt.substring(0, 35) + '")' : ''));
            });
        });
        if (els.length) lines.push('Section '+(i+1)+': '+els.join(', '));
    });
    return lines.join('\n') || 'Leere Seite';
}

function analyzeViaChat() {
    var ctx = getPageContext();
    if (window.BubbleChat && BubbleChat.send) {
        BubbleChat.send('Analysiere meine aktuelle Landing Page und gib mir konkrete Verbesserungsvorschläge:\n\n' + ctx);
    } else if (window.BubbleVA && BubbleVA.sendMessage) {
        BubbleVA.sendMessage('Analysiere meine aktuelle Landing Page:\n\n' + ctx);
    } else {
        // Fallback: öffne Copilot
        if (window.LPKI && LPKI.toggleCopilot) LPKI.toggleCopilot();
    }
}

function improveViaChat() {
    var ctx = getPageContext();
    if (window.BubbleChat && BubbleChat.send) {
        BubbleChat.send('Welche Texte auf meiner Landing Page sollte ich verbessern, um mehr Conversions zu erzielen?\n\n' + ctx);
    } else if (window.LPKI && LPKI.toggleCopilot) { LPKI.toggleCopilot(); }
}

function processBuilderReply(reply) {
    // KI-Aktionen aus Bubble-Antworten extrahieren und ausführen
    if (!reply || !isBuildPage() || !window.LPBuilder) return reply;
    try {
        // Suche nach JSON-Aktionen in der Antwort
        var jsonMatch = reply.match(/\{[\s\S]*?"action"\s*:\s*"update_element"[\s\S]*?\}/);
        if (jsonMatch) {
            var action = JSON.parse(jsonMatch[0]);
            if (action.action === 'update_element' && action.content) {
                var si = action.si || 0, ci = action.ci || 0, ei = action.ei || 0;
                LPBuilder.updateElement(si, ci, ei, { content: action.content });
                Toast.success('Bubble hat Element aktualisiert!');
            }
        }
    } catch(e) { /* ignore parse errors */ }
    return reply;
}

// Beim Verlassen Builder-Kontext entfernen
window.addEventListener('hashchange', function() {
    if (!isBuildPage() && _active) {
        _active = false;
        if (window.BubbleVA && BubbleVA.clearContext) BubbleVA.clearContext('page_builder');
    }
});

window.LP_BUBBLE_HOOK = processBuilderReply;
})();
