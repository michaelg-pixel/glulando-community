/**
 * agent-bubble-night-hints.js v1.2
 * v1.2: Umlaute in sichtbaren Texten korrigiert
 * v1.1: + Intercepted sendMessage fuer "ueber Nacht" — queued via Task-API
 * v1.0: Proaktive Hinweise auf Nacht-Aufgaben
 */

(function() {
    if (typeof AgentBubble === 'undefined') return;

    const hour = new Date().getHours();
    const isEvening = hour >= 18 && hour <= 23;

    // Pattern-Erkennung (beide Varianten: mit und ohne Umlaute)
    const nightPatterns = ['ueber nacht','uber nacht','\u00FCber nacht','heute nacht','bis morgen','morgen frueh','morgen fr\u00FCh','im schlaf','overnight'];
    const taskMap = {
        'analysier': 'analyze_page', 'salespage': 'analyze_page', 'conversion': 'analyze_page', 'optimier': 'analyze_page', 'seite': 'analyze_page',
        'content': 'content_draft', 'post': 'content_draft', 'entwuerf': 'content_draft', 'entw\u00FCrf': 'content_draft', 'ideen': 'content_draft', 'texte': 'content_draft',
        'inaktiv': 'churn_check', 'churn': 'churn_check', 'members pru': 'churn_check', 'rueckhol': 'churn_check', 'r\u00FCckhol': 'churn_check',
        'report': 'weekly_report', 'bericht': 'weekly_report', 'kennzahlen': 'weekly_report', 'zusammenfassung': 'weekly_report',
        'credit': 'credit_forecast', 'guthaben': 'credit_forecast', 'prognose': 'credit_forecast',
        'wissenslueck': 'rag_gap_scan', 'wissensl\u00FCck': 'rag_gap_scan', 'rag': 'rag_gap_scan', 'fehlt': 'rag_gap_scan'
    };
    const taskLabels = {
        'analyze_page': 'Seitenanalyse', 'content_draft': 'Content-Entw\u00FCrfe', 'churn_check': 'Churn-Check',
        'weekly_report': 'Wochen-Report', 'credit_forecast': 'Credit-Prognose', 'rag_gap_scan': 'Wissensl\u00FCcken-Scan'
    };

    function detectNightTask(text) {
        const lower = text.toLowerCase();
        const isNight = nightPatterns.some(p => lower.includes(p));
        if (!isNight) return null;
        for (const [kw, type] of Object.entries(taskMap)) {
            if (lower.includes(kw)) return type;
        }
        // Kontext-Fallback
        const ctx = AgentBubble.getPageContext();
        if (ctx.type === 'landing_page' || ctx.type === 'vsl') return 'analyze_page';
        if (ctx.type === 'community') return 'content_draft';
        if (ctx.type === 'courses') return 'churn_check';
        if (ctx.type === 'credits') return 'credit_forecast';
        return 'weekly_report';
    }

    // sendMessage intercepten
    const origSend = AgentBubble.sendMessage.bind(AgentBubble);
    AgentBubble.sendMessage = async function(text) {
        if (!text?.trim()) return;
        const taskType = detectNightTask(text);
        if (!taskType) return origSend(text);

        // Night-Task erkannt — direkt via Task-API queuen
        const input = document.getElementById('gl-bubble-input');
        if (input) input.value = '';
        this.addMessage(H.esc(text), 'user');

        const ctx = this.getPageContext();
        const body = { task_type: taskType, input: { original_message: text, page_slug: ctx.page_slug || '' } };
        if (taskType === 'content_draft') body.input.count = 3;
        if (taskType === 'churn_check') body.input.inactive_days = 7;

        try {
            const res = await API.post('/agent/tasks', body);
            if (res?.task_id) {
                const label = taskLabels[taskType] || taskType;
                const cr = res.estimated_credits || 0;
                const crInfo = cr > 0 ? ` (${cr} Credits)` : ' (kostenlos)';
                this.addMessage(`<div class="gl-night-hint">\uD83C\uDF19 <strong>Aufgabe eingeplant: ${H.esc(label)}</strong>${crInfo}<br><br>Ich arbeite daran und morgen fr&uuml;h findest du das Ergebnis als Gold-Briefing hier in der Bubble.</div>`, 'ai');
            } else {
                this.addMessage(`<div class="gl-night-hint" style="border-color:rgba(239,68,68,.3)">\u26A0\uFE0F ${res?.error || 'Aufgabe konnte nicht erstellt werden. Pr&uuml;fe dein Credit-Guthaben.'}</div>`, 'ai');
            }
        } catch(e) {
            origSend(text); // Fallback: normal an Chat senden
        }
    };

    // Night-Task Quick Actions pro Kontext
    const nightActions = {
        landing_page: { icon: '\uD83C\uDF19', label: '\u00DCber Nacht analysieren', msg: 'Analysiere diese Seite \u00FCber Nacht und gib mir morgen fr\u00FCh Optimierungsvorschl\u00E4ge' },
        courses: { icon: '\uD83C\uDF19', label: 'Churn-Check heute Nacht', msg: 'Pr\u00FCfe \u00FCber Nacht welche Members inaktiv sind und schlage R\u00FCckhol-Nachrichten vor' },
        community: { icon: '\uD83C\uDF19', label: 'Content \u00FCber Nacht', msg: 'Erstelle mir \u00FCber Nacht 5 Content-Entw\u00FCrfe basierend auf meiner Community' },
        credits: { icon: '\uD83C\uDF19', label: 'Credit-Prognose', msg: 'Berechne \u00FCber Nacht wie lange meine Credits noch reichen' },
        dashboard: { icon: '\uD83C\uDF19', label: 'Wochen-Report', msg: 'Erstelle mir \u00FCber Nacht einen Wochen-Report mit allen Kennzahlen' },
        general: { icon: '\uD83C\uDF19', label: 'Wissensl\u00FCcken finden', msg: 'Scanne \u00FCber Nacht welche Themen meine Members fragen und wo Inhalte fehlen' }
    };

    // Quick Actions erweitern
    const origGetActions = AgentBubble.getActionsForContext.bind(AgentBubble);
    AgentBubble.getActionsForContext = function(ctx) {
        const actions = origGetActions(ctx);
        const hint = nightActions[ctx.type] || nightActions.general;
        if (hint) {
            const action = { icon: hint.icon, label: hint.label, msg: hint.msg };
            isEvening ? actions.unshift(action) : actions.push(action);
        }
        return actions;
    };

    // Abends: Proaktive Nachricht
    if (isEvening) {
        const origToggle = AgentBubble.toggle.bind(AgentBubble);
        let shown = false;
        AgentBubble.toggle = function() {
            origToggle();
            if (this.isOpen && !shown && !sessionStorage.getItem('gl_night_hint')) {
                shown = true;
                sessionStorage.setItem('gl_night_hint', '1');
                setTimeout(() => {
                    const msgs = [
                        'Tipp: Ich kann auch \u00FCber Nacht f\u00FCr dich arbeiten! Sag mir was du morgen fr\u00FCh fertig haben willst.',
                        'Bevor du Feierabend machst \u2014 soll ich \u00FCber Nacht etwas erledigen? Analyse, Content oder Report?',
                        'Ich arbeite auch wenn du schl\u00E4fst. Gib mir eine Aufgabe \u2014 morgen liegt das Ergebnis bereit.',
                    ];
                    this.addMessage(`<div class="gl-night-hint">\uD83C\uDF19 ${H.esc(msgs[Math.floor(Math.random() * msgs.length)])}</div>`, 'ai');
                }, 1500);
            }
        };
    }

    // Styles
    const style = document.createElement('style');
    style.textContent = `.gl-night-hint{background:linear-gradient(135deg,rgba(99,102,241,.12),rgba(139,92,246,.08));border:1px solid rgba(139,92,246,.25);border-radius:10px;padding:10px 12px;font-size:12px;line-height:1.5;color:var(--text,#e8eaf6)}`;
    document.head.appendChild(style);
})();