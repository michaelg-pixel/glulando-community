/**
 * admin-funnel-canvas-panels.js v1.0
 * Erweitert Canvas-Toolbar um Email, Phone, Analysis Buttons
 * Oeffnet die richtigen Panels basierend auf Node-Typ
 */
(function () {
    // Toolbar erweitern sobald Canvas geladen
    const iv = setInterval(() => {
        const toolbar = document.getElementById('funnel-toolbar');
        if (!toolbar || toolbar.dataset.panelsAdded) return;
        toolbar.dataset.panelsAdded = '1';

        const saveBtn = document.getElementById('btn-save-pos');
        if (!saveBtn) return;

        // Email Panel Button
        const emailBtn = document.createElement('button');
        emailBtn.className = 'border px-3 py-1.5 rounded-lg text-xs hover:bg-gray-50 flex items-center gap-1';
        emailBtn.innerHTML = '&#x2709;&#xFE0F; Emails';
        emailBtn.onclick = () => {
            const fid = getFunnelId();
            if (fid && typeof FunnelEmailPanel !== 'undefined') FunnelEmailPanel.open(fid);
        };
        saveBtn.parentNode.insertBefore(emailBtn, saveBtn);

        // Phone Panel Button
        const phoneBtn = document.createElement('button');
        phoneBtn.className = 'border px-3 py-1.5 rounded-lg text-xs hover:bg-gray-50 flex items-center gap-1';
        phoneBtn.innerHTML = '&#x1F4DE; Calls';
        phoneBtn.onclick = () => {
            const fid = getFunnelId();
            if (fid && typeof FunnelPhonePanel !== 'undefined') FunnelPhonePanel.open(fid, 0);
        };
        saveBtn.parentNode.insertBefore(phoneBtn, saveBtn);

        // Analysis Button
        const analysisBtn = document.createElement('button');
        analysisBtn.className = 'border px-3 py-1.5 rounded-lg text-xs hover:bg-gray-50 flex items-center gap-1';
        analysisBtn.innerHTML = '&#x1F4CA; Monitor';
        analysisBtn.onclick = () => {
            const fid = getFunnelId();
            if (fid && typeof FunnelAnalysis !== 'undefined') FunnelAnalysis.open(fid);
        };
        saveBtn.parentNode.insertBefore(analysisBtn, saveBtn);

        clearInterval(iv);
    }, 500);

    // Funnel-ID aus URL extrahieren
    function getFunnelId() {
        const m = location.pathname.match(/\/admin\/funnels\/(\d+)/);
        return m ? parseInt(m[1]) : null;
    }

    // Node-Klick: passenden Panel oeffnen bei bestimmten Typen
    document.addEventListener('click', e => {
        const node = e.target.closest('[data-step-id]');
        if (!node) return;
        const fid = getFunnelId();
        if (!fid) return;

        // Doppelklick auf spezifische Node-Typen
        if (e.detail === 2) {
            const stepType = node.querySelector('.truncate')?.textContent?.trim();
            const sid = parseInt(node.dataset.stepId);

            if (stepType === 'email sequence' && typeof FunnelEmailPanel !== 'undefined') {
                e.stopPropagation();
                FunnelEmailPanel.open(fid, sid);
            }
            if ((stepType === 'phone call' || stepType === 'call booking') && typeof FunnelPhonePanel !== 'undefined') {
                e.stopPropagation();
                FunnelPhonePanel.open(fid, sid);
            }
        }
    });
})();
