/**
 * glulando — Bubble Mood Indicator v1
 * Zeigt kurz die erkannte Stimmung als visuelles Feedback.
 * Aendert Ring-Farbe + zeigt dezenten Mood-Tag.
 */

const BubbleMood = {
    MOOD_COLORS: {
        frustration: '#ef4444',
        excitement: '#22c55e',
        uncertainty: '#f59e0b',
        boredom: '#94a3b8',
        churn: '#ef4444',
        neutral: null,
    },

    MOOD_LABELS: {
        frustration: 'Verstaendnis',
        excitement: 'Begeisterung',
        uncertainty: 'Ermutigung',
        boredom: 'Abwechslung',
        churn: 'Aufmerksamkeit',
        neutral: null,
    },

    /** Kurz den Mood visuell anzeigen (3s) */
    show(mood) {
        if (!mood || mood === 'neutral') return;
        const color = this.MOOD_COLORS[mood];
        const label = this.MOOD_LABELS[mood];
        if (!color) return;

        // Ring-Farbe kurz aendern
        const wrap = document.getElementById('gl-bubble-wrap');
        if (wrap) {
            wrap.style.setProperty('--bubble-color', color);
            setTimeout(() => {
                const origColor = BubbleAgent?.coach?.color || '';
                if (origColor) wrap.style.setProperty('--bubble-color', origColor);
                else wrap.style.removeProperty('--bubble-color');
            }, 3000);
        }

        // Mood-Tag unter der letzten AI-Nachricht
        if (label) {
            const msgs = document.getElementById('gl-bubble-msgs');
            if (!msgs) return;
            const lastAi = msgs.querySelector('.bubble-msg-ai:last-child');
            if (!lastAi) return;

            const tag = document.createElement('div');
            tag.className = 'bubble-mood-tag';
            tag.style.cssText = 'font-size:10px;color:' + color + ';opacity:.6;margin-top:2px;padding-left:4px;';
            tag.textContent = label;
            lastAi.appendChild(tag);

            // Nach 5s ausblenden
            setTimeout(() => tag.style.opacity = '0', 5000);
            setTimeout(() => tag.remove(), 5500);
        }
    }
};
