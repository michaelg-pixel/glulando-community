/**
 * agent-bubble-night-hints.js v1.0
 * Proaktive Hinweise auf Nacht-Aufgaben.
 * Die Bubble bietet kontextbezogen an, Aufgaben ueber Nacht zu erledigen.
 */

(function() {
    if (typeof AgentBubble === 'undefined') return;

    // Abend-Check: zwischen 18-23 Uhr zeigt die Bubble Nacht-Hints
    const hour = new Date().getHours();
    const isEvening = hour >= 18 && hour <= 23;

    // Night-Task Quick Actions pro Seiten-Kontext
    const nightActions = {
        landing_page: {
            icon: '\uD83C\uDF19', label: 'Ueber Nacht analysieren',
            msg: 'Analysiere diese Seite ueber Nacht und gib mir morgen frueh Optimierungsvorschlaege'
        },
        courses: {
            icon: '\uD83C\uDF19', label: 'Churn-Check heute Nacht',
            msg: 'Pruefe ueber Nacht welche Members inaktiv sind und schlage Rueckhol-Nachrichten vor'
        },
        community: {
            icon: '\uD83C\uDF19', label: 'Content-Ideen ueber Nacht',
            msg: 'Erstelle mir ueber Nacht 5 Content-Entwuerfe basierend auf den Themen meiner Community'
        },
        credits: {
            icon: '\uD83C\uDF19', label: 'Credit-Prognose',
            msg: 'Berechne ueber Nacht wie lange meine Credits noch reichen und zeig mir den Trend'
        },
        dashboard: {
            icon: '\uD83C\uDF19', label: 'Wochen-Report erstellen',
            msg: 'Erstelle mir ueber Nacht einen Wochen-Report mit allen wichtigen Kennzahlen'
        },
        general: {
            icon: '\uD83C\uDF19', label: 'Wissensluecken finden',
            msg: 'Scanne ueber Nacht welche Themen meine Members am meisten fragen und wo Inhalte fehlen'
        }
    };

    // Quick Actions erweitern
    const origGetActions = AgentBubble.getActionsForContext.bind(AgentBubble);
    AgentBubble.getActionsForContext = function(ctx) {
        const actions = origGetActions(ctx);

        // Nacht-Hint hinzufuegen (abends priorisiert, sonst am Ende)
        const nightHint = nightActions[ctx.type] || nightActions.general;
        if (nightHint) {
            const nightAction = { icon: nightHint.icon, label: nightHint.label, msg: nightHint.msg };
            if (isEvening) {
                actions.unshift(nightAction); // Abends ganz vorne
            } else {
                actions.push(nightAction); // Sonst am Ende
            }
        }

        return actions;
    };

    // Abends: Proaktive Nachricht beim ersten Oeffnen
    if (isEvening) {
        const origToggle = AgentBubble.toggle.bind(AgentBubble);
        let nightHintShown = false;

        AgentBubble.toggle = function() {
            origToggle();
            if (this.isOpen && !nightHintShown && !sessionStorage.getItem('gl_night_hint')) {
                nightHintShown = true;
                sessionStorage.setItem('gl_night_hint', '1');

                setTimeout(() => {
                    const ctx = this.getPageContext();
                    const hint = nightActions[ctx.type] || nightActions.general;
                    const msgs = [
                        'Tipp: Ich kann auch ueber Nacht fuer dich arbeiten! Sag mir was du morgen frueh fertig haben willst.',
                        'Bevor du Feierabend machst — soll ich ueber Nacht etwas fuer dich erledigen? Analyse, Content-Entwuerfe oder einen Report?',
                        'Ich arbeite auch wenn du schlaefst. Gib mir eine Aufgabe und morgen frueh liegt das Ergebnis bereit.',
                    ];
                    const msg = msgs[Math.floor(Math.random() * msgs.length)];
                    this.addMessage(`<div class="gl-night-hint">\uD83C\uDF19 ${H.esc(msg)}</div>`, 'ai');
                }, 1500);
            }
        };
    }

    // Inject Night-Hint Styles
    const style = document.createElement('style');
    style.textContent = `
.gl-night-hint{background:linear-gradient(135deg,rgba(99,102,241,.12),rgba(139,92,246,.08));border:1px solid rgba(139,92,246,.25);border-radius:10px;padding:10px 12px;font-size:12px;line-height:1.5;color:var(--text,#e8eaf6)}`;
    document.head.appendChild(style);

})();
