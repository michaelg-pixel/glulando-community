/**
 * glulando.de — Page Builder Credit Banner v1.1
 * v1.1 — Route-Guard: kein fetch wenn Endpoint nicht registriert (401-Schutz)
 *         init-Chain sicher: origInit immer aufrufen, Credits nur nachgelagert
 */
(function() {
    if (!window.LPBuilder) return;

    var lastCreditData = null;

    /* ── Publish mit Credit-Check ─────────────────── */
    var _origPublish = LPBuilder.publish;
    LPBuilder.publish = async function() {
        var pageId = LPBuilder.getPageId();
        if (pageId === 'new') {
            await LPBuilder.save(true);
            pageId = LPBuilder.getPageId();
            if (pageId === 'new') { Toast.error('Erst speichern'); return; }
        } else {
            await LPBuilder.save(true);
        }
        if (!lastCreditData || lastCreditData.cost === 0) {
            _origPublish.call(LPBuilder); return;
        }
        var d = lastCreditData;
        if (!d.can_publish) {
            Toast.error('Nicht genug Credits! Benoetigt: ' + d.cost + ', Vorhanden: ' + d.balance);
            return;
        }
        var lines = (d.breakdown || []).map(function(b) {
            return b.label + ': ' + b.credits + ' Credit' + (b.credits !== 1 ? 's' : '');
        }).join('\n');
        if (!confirm('Veroeffentlichung kostet ' + d.cost + ' Credit(s):\n\n' + lines + '\n\nGuthaben: ' + d.balance + '\nFortfahren?')) return;
        _origPublish.call(LPBuilder);
    };

    /* ── Init — origInit ZUERST, Credits nachgelagert ── */
    var _origInit = LPBuilder.init;
    LPBuilder.init = function(id) {
        _origInit.call(LPBuilder, id);            /* Builder normal starten */
        setTimeout(function() {
            fetchCredits().catch(function() {});  /* Credits optional, kein Blocking */
        }, 2000);
    };

    /* ── Render: debounced Banner-Update ─────────── */
    var _origRender = LPBuilder.render;
    var _debounce = null;
    LPBuilder.render = function() {
        _origRender.call(LPBuilder);
        if (_debounce) clearTimeout(_debounce);
        _debounce = setTimeout(function() {
            fetchCredits().catch(function() {});
        }, 1200);
    };

    /* ── Fetch ────────────────────────────────────── */
    async function fetchCredits() {
        var pageId = LPBuilder.getPageId();
        var data = LPBuilder.getData();
        if (!data || !data.sections || !data.sections.length) { renderBanner(null); return; }
        try {
            var r = await fetch('/api/v1/admin/lp-builder/' + (pageId || 'new') + '/calculate-credits', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({ pageData: data })
            });
            if (!r.ok) return; /* 401/404 → still, kein Fehler werfen */
            var resp = await r.json();
            if (resp.data) { lastCreditData = resp.data; renderBanner(resp.data); }
        } catch (e) { /* netzwerk-fehler → ignore */ }
    }

    /* ── Banner ───────────────────────────────────── */
    function renderBanner(d) {
        var ex = document.getElementById('pb-credit-banner');
        if (ex) ex.remove();
        if (!d || d.cost === 0) return;
        var b = document.createElement('div');
        b.id = 'pb-credit-banner';
        b.style.cssText = 'position:fixed;bottom:0;left:0;right:0;z-index:100;background:linear-gradient(135deg,#1e293b,#0f172a);color:#e2e8f0;padding:10px 20px;display:flex;align-items:center;justify-content:space-between;gap:12px;font-size:13px;box-shadow:0 -4px 20px rgba(0,0,0,.2)';
        var left = '<div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">'
            + '<span style="background:linear-gradient(135deg,#8b5cf6,#6d28d9);padding:4px 12px;border-radius:8px;font-weight:700;font-size:14px">'
            + d.cost + ' Credit' + (d.cost !== 1 ? 's' : '') + '</span>';
        (d.breakdown || []).forEach(function(x) {
            if (x.credits > 0) left += '<span style="opacity:.7">' + x.label + ' <strong>' + x.credits + '</strong></span>';
        });
        left += '</div>';
        var right = '<div style="display:flex;align-items:center;gap:8px"><span style="opacity:.5">Guthaben: <strong>' + d.balance + '</strong></span>';
        if (!d.can_publish) right += '<span style="color:#ef4444;font-weight:600">Nicht genug Credits!</span>';
        right += '</div>';
        b.innerHTML = left + right;
        document.body.appendChild(b);
        var canvas = document.getElementById('builder-canvas');
        if (canvas) canvas.style.paddingBottom = '52px';
    }
})();
