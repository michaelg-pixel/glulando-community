/**
 * glulando — Credit Estimator UI v1.0
 * Zeigt Credit-Kosten-Vorschau im Chat/Bubble an
 * Wird vom Agent oder von Builder-UIs aufgerufen
 */

const CreditEstimator = {

    /**
     * Holt Kosten-Schaetzung vom Backend
     * @param {string} preset - z.B. 'salespage_full', 'optin_basic'
     * @param {Array} items - alternativ: [{feature_key, quantity, label}]
     * @returns {Object} {breakdown, total_credits, balance, can_afford, missing}
     */
    async estimate(preset = null, items = null) {
        const body = preset ? { preset } : { items };
        return await API.post('/credits/estimate', body);
    },

    /**
     * Rendert Credit-Vorschau-Karte als HTML-String
     * Kann in Chat-Bubble, Modals oder Builder-Seiten eingefuegt werden
     */
    renderCard(data, options = {}) {
        if (!data || !data.breakdown) return '';

        const { onConfirm, onCancel, confirmLabel, showActions } = Object.assign({
            onConfirm: null, onCancel: null,
            confirmLabel: 'Jetzt erstellen',
            showActions: true,
        }, options);

        const rows = data.breakdown.map(item => `
            <div class="gl-ce-row">
                <span class="gl-ce-label">${H.esc(item.label)}</span>
                <span class="gl-ce-val">
                    ${item.quantity > 1 ? item.quantity + ' × ' : ''}${item.credits_each} 💎
                    ${item.quantity > 1 ? '= ' + item.credits_total + ' 💎' : ''}
                </span>
            </div>
        `).join('');

        const statusClass = data.can_afford ? 'gl-ce-ok' : 'gl-ce-warn';
        const statusIcon = data.can_afford ? '✅' : '⚠️';
        const statusText = data.can_afford
            ? `Genug Credits vorhanden (${data.balance} 💎)`
            : `${data.missing} Credits fehlen — <a href="#/credits" class="gl-ce-link">Jetzt aufladen</a>`;

        const actionsHtml = showActions ? `
            <div class="gl-ce-actions">
                ${data.can_afford
                    ? `<button class="btn btn-primary btn-sm gl-ce-confirm">${H.esc(confirmLabel)}</button>`
                    : `<a href="#/credits" class="btn btn-primary btn-sm">Credits kaufen</a>`
                }
                <button class="btn btn-ghost btn-sm gl-ce-cancel">Abbrechen</button>
            </div>
        ` : '';

        return `
            <div class="gl-credit-estimate">
                <div class="gl-ce-header">💎 Credit-Kalkulation</div>
                <div class="gl-ce-body">
                    ${rows}
                    <div class="gl-ce-divider"></div>
                    <div class="gl-ce-row gl-ce-total">
                        <span class="gl-ce-label"><strong>Gesamt</strong></span>
                        <span class="gl-ce-val"><strong>${data.total_credits} 💎</strong></span>
                    </div>
                    <div class="gl-ce-status ${statusClass}">
                        ${statusIcon} ${statusText}
                    </div>
                </div>
                ${actionsHtml}
            </div>
        `;
    },

    /**
     * Zeigt Estimate-Karte in einem Container (z.B. Chat-Messages) an
     * Gibt ein Promise zurueck: resolve(true) bei Bestaetigung, resolve(false) bei Abbruch
     */
    async showInContainer(container, presetOrItems, options = {}) {
        const data = typeof presetOrItems === 'string'
            ? await this.estimate(presetOrItems)
            : await this.estimate(null, presetOrItems);

        if (!data) {
            Toast.error('Credit-Kalkulation fehlgeschlagen');
            return false;
        }

        return new Promise(resolve => {
            const html = this.renderCard(data, {
                ...options,
                showActions: true,
            });

            const wrapper = document.createElement('div');
            wrapper.className = 'gl-bmsg gl-bmsg-ai';
            wrapper.innerHTML = html;
            container.appendChild(wrapper);
            container.scrollTop = container.scrollHeight;

            const confirmBtn = wrapper.querySelector('.gl-ce-confirm');
            const cancelBtn = wrapper.querySelector('.gl-ce-cancel');

            if (confirmBtn) {
                confirmBtn.addEventListener('click', () => {
                    confirmBtn.disabled = true;
                    confirmBtn.textContent = 'Wird erstellt...';
                    if (cancelBtn) cancelBtn.style.display = 'none';
                    resolve(true);
                });
            }
            if (cancelBtn) {
                cancelBtn.addEventListener('click', () => {
                    wrapper.style.opacity = '0.5';
                    resolve(false);
                });
            }

            // Falls nicht leistbar, direkt false
            if (!data.can_afford && !confirmBtn) {
                resolve(false);
            }
        });
    },

    /**
     * Injiziert CSS-Styles fuer die Estimate-Karte (einmalig)
     */
    injectStyles() {
        if (document.getElementById('gl-ce-styles')) return;
        const style = document.createElement('style');
        style.id = 'gl-ce-styles';
        style.textContent = `
            .gl-credit-estimate {
                background: var(--bg-secondary, #f8f9fa);
                border: 1px solid var(--border, #e2e8f0);
                border-radius: 12px;
                overflow: hidden;
                max-width: 360px;
                font-size: 14px;
            }
            .gl-ce-header {
                background: linear-gradient(135deg, #6366f1, #8b5cf6);
                color: #fff;
                padding: 10px 14px;
                font-weight: 600;
                font-size: 14px;
            }
            .gl-ce-body { padding: 12px 14px; }
            .gl-ce-row {
                display: flex;
                justify-content: space-between;
                align-items: center;
                padding: 4px 0;
                gap: 8px;
            }
            .gl-ce-label { color: var(--text, #333); flex: 1; }
            .gl-ce-val { color: var(--text, #333); white-space: nowrap; font-weight: 500; }
            .gl-ce-divider {
                height: 1px;
                background: var(--border, #e2e8f0);
                margin: 8px 0;
            }
            .gl-ce-total { font-size: 15px; }
            .gl-ce-status {
                margin-top: 8px;
                padding: 8px 10px;
                border-radius: 8px;
                font-size: 13px;
                line-height: 1.4;
            }
            .gl-ce-ok { background: #ecfdf5; color: #065f46; }
            .gl-ce-warn { background: #fff7ed; color: #9a3412; }
            .gl-ce-link { color: var(--primary, #6366f1); text-decoration: underline; }
            .gl-ce-actions {
                display: flex;
                gap: 8px;
                padding: 10px 14px;
                border-top: 1px solid var(--border, #e2e8f0);
            }
            @media (max-width: 480px) {
                .gl-credit-estimate { max-width: 100%; }
            }
        `;
        document.head.appendChild(style);
    }
};

// Styles beim Laden injizieren
CreditEstimator.injectStyles();
