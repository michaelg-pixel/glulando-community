/**
 * glulando — Bubble Micro Content v1.0
 * Zeigt Daily Nuggets und Quiz proaktiv in der Bubble an.
 * Pollt /bubble/micro-content alle 5 Minuten.
 */

const BubbleMicroContent = {
    _interval: null,
    _shown: new Set(),

    start() {
        this.check();
        this._interval = setInterval(() => this.check(), 300000); // 5 Min
    },

    stop() {
        if (this._interval) clearInterval(this._interval);
        this._interval = null;
    },

    async check() {
        if (!BubbleAgent?.initialized) return;
        try {
            const res = await API.get('/bubble/micro-content');
            const items = res?.items || [];
            for (const item of items) {
                if (this._shown.has(item.id)) continue;
                this._shown.add(item.id);
                this.showInBubble(item);
            }
        } catch(_) {}
    },

    showInBubble(item) {
        // Badge zeigen
        BubbleAgent.showBadge(1);

        // Wenn Panel offen: direkt anzeigen
        if (BubbleAgent.panelOpen) {
            this.renderItem(item);
        } else {
            // Beim naechsten Oeffnen anzeigen
            const origToggle = BubbleAgent.togglePanel.bind(BubbleAgent);
            const self = this;
            BubbleAgent.togglePanel = function() {
                origToggle();
                if (BubbleAgent.panelOpen) {
                    self.renderItem(item);
                    BubbleAgent.togglePanel = origToggle; // Restore
                }
            };
        }
    },

    renderItem(item) {
        if (item.type === 'quiz' && item.quiz && !item.answered) {
            this.renderQuiz(item);
        } else {
            const html = '<div style="font-size:11px;color:var(--bubble-proactive,#f59e0b);margin-bottom:4px;font-weight:600;">' +
                H.esc(item.title) + '</div>' + (typeof renderMarkdown === 'function' ? renderMarkdown(item.body) : H.esc(item.body));
            BubbleAgent.addMessage(html, 'ai');
        }
        BubbleAgent.setState('idle');
    },

    renderQuiz(item) {
        const q = item.quiz;
        let html = '<div style="font-size:11px;color:var(--bubble-proactive,#f59e0b);margin-bottom:6px;font-weight:600;">' +
            H.esc(item.title) + '</div>' +
            '<div style="margin-bottom:8px;">' + H.esc(q.question) + '</div>' +
            '<div class="bubble-quiz-options" data-quiz-id="' + item.id + '">';

        (q.options || []).forEach((opt, i) => {
            html += '<button class="bubble-quiz-opt" data-idx="' + i + '" style="display:block;width:100%;text-align:left;padding:8px 12px;margin:4px 0;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1);border-radius:8px;color:#e2e8f0;cursor:pointer;font-size:12px;transition:all .2s;">' +
                H.esc(opt) + '</button>';
        });
        html += '</div>';

        const msgEl = BubbleAgent.addMessage(html, 'ai');
        if (!msgEl) return;

        // Klick-Handler
        msgEl.querySelector('.bubble-quiz-options')?.addEventListener('click', async (e) => {
            const btn = e.target.closest('.bubble-quiz-opt');
            if (!btn) return;
            const idx = parseInt(btn.dataset.idx);
            const quizId = parseInt(btn.closest('.bubble-quiz-options').dataset.quizId);

            // Alle Buttons deaktivieren
            msgEl.querySelectorAll('.bubble-quiz-opt').forEach(b => {
                b.style.pointerEvents = 'none';
                b.style.opacity = '0.5';
            });
            btn.style.opacity = '1';

            try {
                const res = await API.post('/bubble/micro-content/' + quizId + '/answer', { answer: idx });
                if (res?.correct) {
                    btn.style.background = 'rgba(34,197,94,.2)';
                    btn.style.borderColor = '#22c55e';
                    BubbleAgent.addMessage('<span style="color:#22c55e;font-weight:600;">Richtig! +5 Punkte</span>' +
                        (res.explanation ? '<br><span style="font-size:12px;opacity:.7;">' + H.esc(res.explanation) + '</span>' : ''), 'ai');
                } else {
                    btn.style.background = 'rgba(239,68,68,.2)';
                    btn.style.borderColor = '#ef4444';
                    // Richtige Antwort markieren
                    const correctBtn = msgEl.querySelectorAll('.bubble-quiz-opt')[res.correct_answer];
                    if (correctBtn) {
                        correctBtn.style.background = 'rgba(34,197,94,.2)';
                        correctBtn.style.borderColor = '#22c55e';
                        correctBtn.style.opacity = '1';
                    }
                    BubbleAgent.addMessage('<span style="color:#f59e0b;">Nicht ganz!</span>' +
                        (res.explanation ? '<br><span style="font-size:12px;opacity:.7;">' + H.esc(res.explanation) + '</span>' : ''), 'ai');
                }
            } catch(_) {
                BubbleAgent.addMessage('<span style="opacity:.5">Antwort konnte nicht gespeichert werden.</span>', 'ai');
            }
        });
    }
};

// Auto-Start wenn Bubble initialisiert
const _origCheckRoute3 = BubbleAgent.checkRoute.bind(BubbleAgent);
BubbleAgent.checkRoute = async function() {
    await _origCheckRoute3();
    if (BubbleAgent.initialized) {
        BubbleMicroContent.start();
    } else {
        BubbleMicroContent.stop();
    }
};
