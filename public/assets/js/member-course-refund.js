/**
 * member-course-refund.js v1.0
 * 3-Stufen R\u00fcckgabe-Flow: Grund \u2192 Swap-Angebote \u2192 Best\u00e4tigung
 * Mobil-optimiertes Bottom-Sheet Modal
 */
(function() {
    'use strict';

    let currentCourseId = null;
    let currentRequestId = null;
    let swapOptions = [];

    function injectRefundButton() {
        const header = document.querySelector('.course-header-actions, .course-detail-header, .course-player-header');
        if (!header || header.querySelector('.refund-trigger')) return;

        const btn = document.createElement('button');
        btn.className = 'refund-trigger';
        btn.textContent = 'Kurs zur\u00fcckgeben';
        btn.style.cssText = 'background:none;border:none;color:#999;font-size:13px;cursor:pointer;padding:6px 10px;text-decoration:underline;';
        btn.onclick = () => openRefundModal();
        header.appendChild(btn);
    }

    function getCourseId() {
        const m = location.hash.match(/course[s]?\/(\d+)/);
        return m ? parseInt(m[1]) : null;
    }

    function openRefundModal() {
        currentCourseId = getCourseId();
        if (!currentCourseId) return window.showToast?.('Kurs nicht erkannt.', 'error');
        showStep1();
    }

    // --- STEP 1: Grund erfragen ---
    function showStep1() {
        const reasons = [
            { icon: '\u23f3', text: 'Ich habe zu wenig Zeit' },
            { icon: '\ud83d\ude15', text: 'Der Kurs ist zu schwer' },
            { icon: '\ud83d\ude34', text: 'Das Thema ist nicht meins' },
            { icon: '\ud83d\udcb8', text: 'Zu teuer f\u00fcr mich' },
            { icon: '\u2753', text: 'Anderer Grund' }
        ];

        const html = `
            <div class="refund-modal-overlay" onclick="this.remove()">
                <div class="refund-modal" onclick="event.stopPropagation()">
                    <div class="refund-modal-handle"></div>
                    <h3 style="margin:0 0 6px;font-size:18px;">Kurs zur\u00fcckgeben?</h3>
                    <p style="color:#888;margin:0 0 16px;font-size:14px;">Was ist der Grund? Vielleicht k\u00f6nnen wir helfen.</p>
                    <div class="refund-reasons">
                        ${reasons.map(r => `
                            <button class="refund-reason-btn" data-reason="${r.text}">
                                <span style="font-size:20px;">${r.icon}</span>
                                <span>${r.text}</span>
                            </button>
                        `).join('')}
                    </div>
                    <button class="refund-cancel-btn" onclick="this.closest('.refund-modal-overlay').remove()">Abbrechen</button>
                </div>
            </div>`;

        document.body.insertAdjacentHTML('beforeend', html);

        document.querySelectorAll('.refund-reason-btn').forEach(btn => {
            btn.onclick = () => submitReason(btn.dataset.reason);
        });
    }

    async function submitReason(reason) {
        setLoading(true);
        try {
            const res = await API.post('/api/member/refund/request', {
                course_id: currentCourseId, reason
            });
            if (!res.success) throw new Error(res.error);
            currentRequestId = res.request_id;
            swapOptions = res.swap_options || [];
            showStep2(reason, res.refund_credits);
        } catch (e) {
            window.showToast?.(e.message || 'Fehler', 'error');
            removeModal();
        }
    }

    // --- STEP 2: Retention + Swap-Angebote ---
    function showStep2(reason, credits) {
        const modal = document.querySelector('.refund-modal');
        if (!modal) return;

        const retentionMsg = getRetentionMessage(reason);
        const swapHtml = swapOptions.length ? `
            <p style="font-weight:600;margin:14px 0 8px;font-size:15px;">\u00d6der probier stattdessen:</p>
            <div class="refund-swap-list">
                ${swapOptions.map(c => `
                    <button class="refund-swap-card" data-swap-id="${c.id}">
                        <img src="${c.thumbnail_url || '/assets/img/placeholder-course.svg'}" 
                             alt="" style="width:48px;height:48px;border-radius:8px;object-fit:cover;">
                        <div style="flex:1;min-width:0;">
                            <div style="font-weight:600;font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${c.title}</div>
                            <div style="color:#888;font-size:12px;">${c.category || 'Kurs'}</div>
                        </div>
                        <span style="color:#10b981;font-size:13px;">Tauschen \u2192</span>
                    </button>
                `).join('')}
            </div>` : '';

        modal.innerHTML = `
            <div class="refund-modal-handle"></div>
            <div style="text-align:center;margin-bottom:12px;">
                <span style="font-size:36px;">\ud83e\udd14</span>
            </div>
            <p style="font-size:15px;line-height:1.5;margin:0 0 4px;text-align:center;">${retentionMsg}</p>
            ${swapHtml}
            <div style="display:flex;flex-direction:column;gap:8px;margin-top:16px;">
                <button class="refund-keep-btn" onclick="window._refundKeep()">
                    \u2705 Kurs behalten
                </button>
                <button class="refund-proceed-btn" onclick="window._refundStep3()">
                    Trotzdem zur\u00fcckgeben (${credits} Credits)
                </button>
            </div>`;

        document.querySelectorAll('.refund-swap-card').forEach(card => {
            card.onclick = () => acceptSwap(parseInt(card.dataset.swapId));
        });
        setLoading(false);
    }

    function getRetentionMessage(reason) {
        const map = {
            'Ich habe zu wenig Zeit': 'Kein Stress! Du kannst den Kurs in deinem Tempo machen \u2013 es gibt keine Deadline.',
            'Der Kurs ist zu schwer': 'Unser KI-Coach kann dir bei schwierigen Stellen helfen. Probier es nochmal!',
            'Das Thema ist nicht meins': 'Verstehe! Vielleicht passt ein anderer Kurs besser zu dir.',
            'Zu teuer f\u00fcr mich': 'Du hast den Kurs bereits bezahlt \u2013 nutze ihn, solange du m\u00f6chtest!'
        };
        return map[reason] || 'Schade! Bist du sicher, dass du den Kurs zur\u00fcckgeben m\u00f6chtest?';
    }

    async function acceptSwap(swapCourseId) {
        setLoading(true);
        try {
            // Erst Swap anbieten, dann akzeptieren
            await API.post(`/api/admin/refund/${currentRequestId}/offer-swap`, {
                swap_course_id: swapCourseId
            });
            const res = await API.post(`/api/member/refund/${currentRequestId}/swap`);
            if (!res.success) throw new Error(res.error);
            removeModal();
            window.showToast?.('Kurs getauscht! Viel Spa\u00df mit dem neuen Kurs.', 'success');
            setTimeout(() => location.reload(), 1200);
        } catch (e) {
            window.showToast?.(e.message || 'Tausch fehlgeschlagen', 'error');
            setLoading(false);
        }
    }

    // --- STEP 3: Finale Best\u00e4tigung ---
    window._refundStep3 = function() {
        const modal = document.querySelector('.refund-modal');
        if (!modal) return;

        modal.innerHTML = `
            <div class="refund-modal-handle"></div>
            <div style="text-align:center;margin-bottom:12px;">
                <span style="font-size:36px;">\u26a0\ufe0f</span>
            </div>
            <h3 style="margin:0 0 8px;font-size:18px;text-align:center;">Endg\u00fcltig zur\u00fcckgeben?</h3>
            <p style="color:#888;font-size:14px;text-align:center;margin:0 0 16px;line-height:1.5;">
                Du verlierst sofort den Zugang zum Kurs und allen verkn\u00fcpften Tools. 
                Deine Credits werden zur\u00fcckgebucht.
            </p>
            <div style="display:flex;flex-direction:column;gap:8px;">
                <button class="refund-confirm-btn" onclick="window._refundConfirm()">
                    Ja, zur\u00fcckgeben
                </button>
                <button class="refund-keep-btn" onclick="window._refundKeep()">
                    Doch behalten
                </button>
            </div>`;
    };

    window._refundConfirm = async function() {
        setLoading(true);
        try {
            const res = await API.post(`/api/member/refund/${currentRequestId}/confirm`);
            if (!res.success) throw new Error(res.error);
            removeModal();
            window.showToast?.(`Kurs zur\u00fcckgegeben. ${res.credits_returned} Credits gutgeschrieben.`, 'success');
            setTimeout(() => { location.hash = '#/dashboard'; }, 1500);
        } catch (e) {
            window.showToast?.(e.message || 'Fehler bei R\u00fcckgabe', 'error');
            setLoading(false);
        }
    };

    window._refundKeep = async function() {
        if (currentRequestId) {
            try { await API.post(`/api/member/refund/${currentRequestId}/keep`); } catch(e) {}
        }
        removeModal();
        window.showToast?.('Super, viel Spa\u00df mit dem Kurs! \ud83d\ude4c', 'success');
    };

    // --- Helpers ---
    function setLoading(on) {
        const btns = document.querySelectorAll('.refund-modal button');
        btns.forEach(b => { b.disabled = on; if (on) b.style.opacity = '0.5'; else b.style.opacity = '1'; });
    }

    function removeModal() {
        document.querySelector('.refund-modal-overlay')?.remove();
        currentRequestId = null;
        swapOptions = [];
    }

    // --- Styles ---
    const style = document.createElement('style');
    style.textContent = `
        .refund-modal-overlay {
            position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:99999;
            display:flex;align-items:flex-end;justify-content:center;
            animation:refundFadeIn .2s ease;
        }
        .refund-modal {
            background:#fff;border-radius:20px 20px 0 0;padding:20px 20px 32px;
            width:100%;max-width:440px;max-height:85vh;overflow-y:auto;
            animation:refundSlideUp .3s ease;
        }
        .refund-modal-handle {
            width:40px;height:4px;background:#ddd;border-radius:2px;margin:0 auto 16px;
        }
        .refund-reason-btn {
            display:flex;align-items:center;gap:12px;width:100%;padding:14px 16px;
            border:1px solid #e5e7eb;border-radius:12px;background:#fff;cursor:pointer;
            font-size:15px;text-align:left;transition:all .15s;margin-bottom:8px;
        }
        .refund-reason-btn:hover { background:#f9fafb;border-color:#d1d5db; }
        .refund-reason-btn:active { transform:scale(0.98); }
        .refund-swap-list { display:flex;flex-direction:column;gap:8px; }
        .refund-swap-card {
            display:flex;align-items:center;gap:12px;padding:12px;
            border:1px solid #e5e7eb;border-radius:12px;background:#fff;cursor:pointer;
            text-align:left;transition:all .15s;width:100%;
        }
        .refund-swap-card:hover { border-color:#10b981;background:#f0fdf4; }
        .refund-keep-btn {
            width:100%;padding:14px;border-radius:12px;font-size:15px;font-weight:600;
            background:#10b981;color:#fff;border:none;cursor:pointer;
        }
        .refund-keep-btn:hover { background:#059669; }
        .refund-proceed-btn, .refund-cancel-btn {
            width:100%;padding:12px;border-radius:12px;font-size:14px;
            background:none;border:1px solid #e5e7eb;color:#888;cursor:pointer;
        }
        .refund-confirm-btn {
            width:100%;padding:14px;border-radius:12px;font-size:15px;font-weight:600;
            background:#ef4444;color:#fff;border:none;cursor:pointer;
        }
        .refund-confirm-btn:hover { background:#dc2626; }
        @keyframes refundFadeIn { from{opacity:0} to{opacity:1} }
        @keyframes refundSlideUp { from{transform:translateY(100%)} to{transform:translateY(0)} }
        @media(min-width:640px) {
            .refund-modal-overlay { align-items:center; }
            .refund-modal { border-radius:20px;max-height:80vh; }
        }
    `;
    document.head.appendChild(style);

    // --- Init: Button injizieren wenn Kursansicht aktiv ---
    function checkAndInject() {
        if (location.hash.match(/course[s]?\/\d+/)) {
            setTimeout(injectRefundButton, 500);
        }
    }

    window.addEventListener('hashchange', checkAndInject);
    checkAndInject();
})();
