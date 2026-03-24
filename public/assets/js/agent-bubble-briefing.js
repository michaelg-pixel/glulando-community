/**
 * agent-bubble-briefing.js v1.0
 * Morgen-Briefing Integration fuer die Agent Bubble.
 * Pollt /api/v1/agent/tasks/briefing und zeigt Gold-Badge + Zusammenfassung.
 * Laedt NACH member-agent-bubble.js
 */

(function() {
    if (typeof AgentBubble === 'undefined') return;

    let briefingShown = false;

    /** Briefing pruefen — einmal nach Bubble-Init */
    AgentBubble._checkBriefing = async function() {
        if (briefingShown) return;
        try {
            const res = await API.get('/agent/tasks/briefing');
            if (!res?.has_briefing || !res.items?.length) return;

            briefingShown = true;
            this._showBriefingBadge(res.count);
            this._briefingData = res;
        } catch(e) { /* silent */ }
    };

    /** Gold-Badge auf Bubble-Button */
    AgentBubble._showBriefingBadge = function(count) {
        const btn = document.getElementById('gl-bubble-toggle');
        if (!btn) return;

        let badge = btn.querySelector('.gl-briefing-badge');
        if (!badge) {
            badge = document.createElement('span');
            badge.className = 'gl-briefing-badge';
            btn.appendChild(badge);
        }
        badge.textContent = count;
        btn.classList.add('gl-has-briefing');

        // Pulse-Animation
        const pulse = btn.querySelector('.gl-bubble-pulse');
        if (pulse) pulse.style.borderColor = '#f0b429';
    };

    /** Briefing in Chat einfuegen wenn Bubble geoeffnet wird */
    const origToggle = AgentBubble.toggle.bind(AgentBubble);
    AgentBubble.toggle = function() {
        origToggle();
        if (this.isOpen && this._briefingData?.has_briefing) {
            this._renderBriefing();
        }
    };

    /** Briefing-Karten im Chat anzeigen */
    AgentBubble._renderBriefing = function() {
        if (!this._briefingData?.items?.length) return;
        const data = this._briefingData;

        // Summary als Gold-Nachricht
        const summaryHtml = `<div class="gl-briefing-card">
            <div class="gl-briefing-title">&#9733; Morgen-Briefing</div>
            <div class="gl-briefing-text">${H.esc(data.summary).replace(/\n/g, '<br>')}</div>
        </div>`;
        this.addMessage(summaryHtml, 'ai');

        // Detail-Buttons pro Task
        const btns = data.items.map(item => {
            const label = this._taskLabel(item.type);
            return `<button class="gl-quick-chip gl-briefing-item" data-task-id="${item.id}" data-task-type="${item.type}">${label}</button>`;
        }).join('');

        if (btns) this.addMessage(`<div class="gl-briefing-actions">${btns}</div>`, 'ai');

        // Mark all as read
        data.items.forEach(item => {
            API.post(`/agent/tasks/briefing/${item.id}/read`).catch(() => {});
        });

        // Badge entfernen
        const btn = document.getElementById('gl-bubble-toggle');
        btn?.classList.remove('gl-has-briefing');
        btn?.querySelector('.gl-briefing-badge')?.remove();
        const pulse = btn?.querySelector('.gl-bubble-pulse');
        if (pulse) pulse.style.borderColor = '';

        this._briefingData = null;
    };

    AgentBubble._taskLabel = function(type) {
        const map = {
            'analyze_page': '&#128269; Seitenanalyse',
            'content_draft': '&#9997;&#65039; Content-Entw&uuml;rfe',
            'churn_check': '&#128680; Churn-Check',
            'weekly_report': '&#128202; Wochen-Report',
            'credit_forecast': '&#128178; Credit-Prognose',
            'rag_gap_scan': '&#128218; Wissensl&uuml;cken',
            'morning_briefing': '&#9728;&#65039; Morgen-Briefing'
        };
        return map[type] || type;
    };

    // Detail-Click Handler
    document.addEventListener('click', async (e) => {
        const item = e.target.closest('.gl-briefing-item');
        if (!item) return;

        const taskId = item.dataset.taskId;
        const taskType = item.dataset.taskType;
        item.disabled = true;
        item.style.opacity = '0.5';

        AgentBubble.sendMessage(`Zeig mir die Details zur Aufgabe "${AgentBubble._taskLabel(taskType).replace(/&#\d+;/g, '')}" (Task #${taskId})`);
    });

    // Inject Briefing-Styles
    const style = document.createElement('style');
    style.textContent = `
.gl-briefing-badge{position:absolute;top:-4px;right:-4px;background:#f0b429;color:#000;font-size:11px;font-weight:700;min-width:18px;height:18px;border-radius:9px;display:flex;align-items:center;justify-content:center;padding:0 4px;z-index:10;box-shadow:0 1px 4px rgba(240,180,41,.5)}
.gl-has-briefing .gl-bubble-icon{animation:gl-gold-pulse 2s ease-in-out infinite}
@keyframes gl-gold-pulse{0%,100%{filter:none}50%{filter:drop-shadow(0 0 6px #f0b429)}}
.gl-briefing-card{background:linear-gradient(135deg,rgba(240,180,41,.15),rgba(240,180,41,.05));border:1px solid rgba(240,180,41,.3);border-radius:10px;padding:10px 12px;margin:2px 0}
.gl-briefing-title{font-weight:700;font-size:13px;color:#f0b429;margin-bottom:4px}
.gl-briefing-text{font-size:12px;line-height:1.5;color:var(--text,#e8eaf6);white-space:pre-line}
.gl-briefing-actions{display:flex;flex-wrap:wrap;gap:6px}
.gl-briefing-item{font-size:11px!important;border:1px solid rgba(240,180,41,.3)!important;background:rgba(240,180,41,.1)!important}`;
    document.head.appendChild(style);

    // Auto-Check nach Bubble Init (mit Delay)
    const origRender = AgentBubble.render.bind(AgentBubble);
    AgentBubble.render = function() {
        origRender();
        setTimeout(() => AgentBubble._checkBriefing(), 2000);
    };

})();