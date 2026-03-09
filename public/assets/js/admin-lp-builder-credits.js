/**
 * glulando.de — Page Builder Credit Banner v1.0
 * Live-Anzeige der Credit-Kosten im Builder
 * Ruft /calculate-credits ab und zeigt Breakdown
 */
(function() {
    if (!window.LPBuilder) return;

    var _origPublish = LPBuilder.publish;
    var _origRender = LPBuilder.render;
    var debounceTimer = null;
    var lastCreditData = null;

    // Banner nach jedem Render aktualisieren
    LPBuilder.render = function() {
        _origRender.call(LPBuilder);
        if (debounceTimer) clearTimeout(debounceTimer);
        debounceTimer = setTimeout(fetchCredits, 800);
    };

    // Publish mit Bestaetigungs-Dialog
    LPBuilder.publish = async function() {
        var pageId = LPBuilder.getPageId();
        if (pageId === 'new') {
            await LPBuilder.save(true);
            pageId = LPBuilder.getPageId();
            if (pageId === 'new') { Toast.error('Erst speichern'); return; }
        } else {
            await LPBuilder.save(true);
        }

        // Credits nochmal frisch holen
        await fetchCredits();

        if (!lastCreditData) { _origPublish.call(LPBuilder); return; }

        var d = lastCreditData;
        if (d.cost === 0) { _origPublish.call(LPBuilder); return; }

        if (!d.can_publish) {
            Toast.error('Nicht genug Credits! Benoetigt: ' + d.cost + ', Vorhanden: ' + d.balance);
            return;
        }

        // Bestaetigungs-Dialog
        var lines = d.breakdown.map(function(b) {
            return b.label + ': ' + b.credits + ' Credit' + (b.credits !== 1 ? 's' : '');
        }).join('\n');

        var msg = 'Veroeffentlichung kostet ' + d.cost + ' Credit' + (d.cost !== 1 ? 's' : '') + ':\n\n'
            + lines + '\n\nDein Guthaben: ' + d.balance + ' Credits\nFortfahren?';

        if (!confirm(msg)) return;
        _origPublish.call(LPBuilder);
    };

    async function fetchCredits() {
        var pageId = LPBuilder.getPageId();
        var data = LPBuilder.getData();
        if (!data || !data.sections || !data.sections.length) {
            renderBanner(null);
            return;
        }
        try {
            var url = '/api/v1/admin/lp-builder/' + (pageId || 'new') + '/calculate-credits';
            var r = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({ pageData: data })
            });
            var resp = await r.json();
            if (resp.success !== false && resp.data) {
                lastCreditData = resp.data;
                renderBanner(resp.data);
            }
        } catch (e) {
            // Silently fail
        }
    }

    function renderBanner(d) {
        var existing = document.getElementById('pb-credit-banner');
        if (existing) existing.remove();

        if (!d || d.cost === 0) return;

        var banner = document.createElement('div');
        banner.id = 'pb-credit-banner';
        banner.style.cssText = 'position:fixed;bottom:0;left:0;right:0;z-index:100;background:linear-gradient(135deg,#1e293b,#0f172a);color:#e2e8f0;padding:10px 20px;display:flex;align-items:center;justify-content:space-between;gap:12px;font-size:13px;box-shadow:0 -4px 20px rgba(0,0,0,.2)';

        var left = '<div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">'
            + '<span style="background:linear-gradient(135deg,#8b5cf6,#6d28d9);padding:4px 12px;border-radius:8px;font-weight:700;font-size:14px">'
            + d.cost + ' Credit' + (d.cost !== 1 ? 's' : '') + '</span>';

        d.breakdown.forEach(function(b) {
            if (b.credits > 0) {
                left += '<span style="opacity:.7">' + b.label + ' <strong>' + b.credits + '</strong></span>';
            } else if (b.key === 'pb_republish_free') {
                left += '<span style="color:#10b981">' + b.label + '</span>';
            }
        });
        left += '</div>';

        var right = '<div style="display:flex;align-items:center;gap:8px">'
            + '<span style="opacity:.5">Guthaben: <strong>' + d.balance + '</strong></span>';
        if (!d.can_publish) {
            right += '<span style="color:#ef4444;font-weight:600">Nicht genug Credits!</span>';
        }
        right += '</div>';

        banner.innerHTML = left + right;
        document.body.appendChild(banner);

        // Canvas-Padding anpassen
        var canvas = document.getElementById('builder-canvas');
        if (canvas) canvas.style.paddingBottom = '52px';
    }

    // Initial laden
    var origInit = LPBuilder.init;
    LPBuilder.init = function(id) {
        origInit.call(LPBuilder, id);
        setTimeout(fetchCredits, 1500);
    };
})();
