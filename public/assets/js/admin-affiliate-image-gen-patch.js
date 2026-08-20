/**
 * glulando — admin-affiliate-image-gen-patch.js v1.0 (Aug 2026)
 *
 * Viele Affiliate-Sales-Pages (VSL-/Funnel-Seiten) haben gar kein Produktbild
 * und kein og:image — dann bleibt "Produktbild-URL" leer und die Karte zeigt
 * nur ein Platzhalter-Icon. Dieser Patch ergaenzt im Add-Modal zwei Buttons:
 *   🎁 3D-Box  (sofort, PHP-GD lokal)   |   🎨 KI-Bild (~30-90s, fal.ai/Gemini)
 * Nutzt den bestehenden Endpoint POST /admin/courses/cover-generate.
 *
 * Injection: setInterval mit Idempotenz-Guard (kein MutationObserver — Projekt-Ban).
 * Mobile-optimiert.
 */
(function () {
    if (window.__GL_AP_IMGGEN) return;
    window.__GL_AP_IMGGEN = true;

    var TIMEOUT_BOX = 20000;
    var TIMEOUT_AI = 180000;

    setInterval(function () {
        var input = document.getElementById('ap-image-url');
        if (!input || input.dataset.glImgGen) return;
        input.dataset.glImgGen = '1';
        inject(input);
    }, 800);

    function inject(input) {
        var group = input.closest('.form-group') || input.parentNode;
        if (!group) return;
        var wrap = document.createElement('div');
        wrap.id = 'ap-imggen';
        wrap.style.cssText = 'margin-top:8px';
        wrap.innerHTML =
            '<div style="display:flex;gap:6px;flex-wrap:wrap">' +
            '<button type="button" class="btn btn-ghost" id="ap-gen-box" style="flex:1;min-width:130px;padding:8px 10px;font-size:12px;font-weight:600">🎁 3D-Box</button>' +
            '<button type="button" class="btn btn-ghost" id="ap-gen-ai" style="flex:1;min-width:130px;padding:8px 10px;font-size:12px;font-weight:600;background:linear-gradient(135deg,#8b5cf6,#4f46e5);color:#fff">🎨 KI-Bild</button>' +
            '</div>' +
            '<div class="text-xs text-muted" style="margin-top:6px">Kein Bild auf der Sales-Page gefunden? Hier eins erzeugen lassen &mdash; basiert auf dem Produktnamen.</div>' +
            '<div id="ap-gen-result" style="margin-top:8px"></div>';
        group.appendChild(wrap);
        wrap.querySelector('#ap-gen-box').onclick = function () { run('box'); };
        wrap.querySelector('#ap-gen-ai').onclick = function () { run('ai'); };
    }

    function val(id) {
        var e = document.getElementById(id);
        return e ? String(e.value || '').trim() : '';
    }

    async function apiFetch(endpoint, payload, timeoutMs) {
        var base = (typeof API !== 'undefined' && API && API.base) ? API.base : '/api/v1';
        var headers = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
        var tok = (typeof State !== 'undefined' && State && State.token) ? State.token : null;
        if (tok) headers['Authorization'] = 'Bearer ' + tok;

        var ctrl = new AbortController();
        var timer = setTimeout(function () { ctrl.abort(); }, timeoutMs);
        try {
            var res = await fetch(base + endpoint, {
                method: 'POST',
                headers: headers,
                credentials: 'include',
                body: JSON.stringify(payload),
                signal: ctrl.signal
            });
            clearTimeout(timer);
            var data = null;
            try { data = await res.json(); } catch (_) { }
            if (!res.ok) throw new Error((data && (data.message || data.error)) || ('Server-Fehler ' + res.status));
            return (data && data.data) || data || {};
        } catch (e) {
            clearTimeout(timer);
            if (e && e.name === 'AbortError') throw new Error('Zeit\u00FCberschreitung nach ' + Math.round(timeoutMs / 1000) + 's');
            throw e;
        }
    }

    function toAbs(u) {
        return /^https?:\/\//i.test(u) ? u : (location.protocol + '//' + location.host + u);
    }

    function esc(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    async function run(mode) {
        var name = val('ap-name');
        if (!name) {
            if (typeof Toast !== 'undefined' && Toast.error) Toast.error('Bitte zuerst den Produktnamen eingeben');
            return;
        }
        var result = document.getElementById('ap-gen-result');
        var bBox = document.getElementById('ap-gen-box');
        var bAi = document.getElementById('ap-gen-ai');
        if (!result) return;

        if (bBox) bBox.disabled = true;
        if (bAi) bAi.disabled = true;
        result.innerHTML = '<div style="padding:12px;background:var(--bg-secondary);border:1px solid var(--border);border-radius:8px;text-align:center;font-size:12px;color:var(--text-muted)">' +
            (mode === 'ai' ? '🎨 KI erstellt ein Bild&hellip; (bis zu 2 Min)' : '🎁 3D-Box wird gerendert&hellip;') + '</div>';

        try {
            var data = await apiFetch('/admin/courses/cover-generate', {
                mode: mode,
                title: name,
                description: val('ap-description').slice(0, 160)
            }, mode === 'ai' ? TIMEOUT_AI : TIMEOUT_BOX);

            if (!data || !data.url) throw new Error((data && data.message) || 'Server gab keine URL zur\u00FCck');
            var abs = toAbs(data.url);

            result.innerHTML = '<div style="padding:10px;background:var(--bg-secondary);border:1px solid var(--border);border-radius:8px">' +
                '<img src="' + esc(abs) + '" alt="" style="width:100%;max-height:170px;object-fit:contain;border-radius:6px;display:block;background:#0f172a">' +
                '<div style="display:flex;gap:6px;margin-top:8px;flex-wrap:wrap">' +
                '<button type="button" class="btn btn-primary" id="ap-gen-use" style="flex:2;min-width:120px;padding:8px 10px;font-size:12px">&#10003; \u00DCbernehmen</button>' +
                '<button type="button" class="btn btn-ghost" id="ap-gen-retry" style="flex:1;min-width:80px;padding:8px 10px;font-size:12px">🔄 Neu</button>' +
                '</div></div>';

            document.getElementById('ap-gen-use').onclick = function () {
                var inp = document.getElementById('ap-image-url');
                if (inp) {
                    inp.value = abs;
                    inp.dispatchEvent(new Event('input', { bubbles: true }));
                }
                var prev = document.getElementById('ap-preview-img');
                if (prev) prev.src = abs;
                result.innerHTML = '';
                if (typeof Toast !== 'undefined' && Toast.success) Toast.success('Bild \u00FCbernommen');
            };
            document.getElementById('ap-gen-retry').onclick = function () { run(mode); };
        } catch (e) {
            result.innerHTML = '<div style="padding:10px;background:#fef2f2;border:1px solid #fca5a5;border-radius:8px;color:#7f1d1d;font-size:12px;line-height:1.5"><strong>Fehler:</strong> ' +
                esc((e && e.message) || 'Unbekannt') + '</div>';
        } finally {
            if (bBox) bBox.disabled = false;
            if (bAi) bAi.disabled = false;
        }
    }
})();
