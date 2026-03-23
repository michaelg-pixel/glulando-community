/**
 * admin-member-ai-push.js v1.1
 * v1.1: FIX — Member-ID via .mi-insight-btn click-capture (openInsight ist intern, nicht patchbar)
 *       FIX — Injection via setTimeout nach Modal-Open statt MutationObserver-Race
 */
(function () {

    /* ── CSS ─────────────────────────────────────────────────── */
    var css = document.createElement('style');
    css.id = 'mi-aipush-css';
    css.textContent =
        '.mi-aipush-btn{display:flex;align-items:center;justify-content:center;gap:7px;padding:9px 16px;' +
        'border-radius:9px;font-size:13px;font-weight:600;cursor:pointer;border:none;transition:all .2s;' +
        'background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;width:100%;margin-top:6px;}' +
        '.mi-aipush-btn:hover{transform:translateY(-1px);box-shadow:0 4px 14px rgba(99,102,241,.4);}' +
        '.mi-aipush-btn:disabled{opacity:.55;cursor:wait;transform:none;}' +
        '#mi-push-preview{border-radius:12px;padding:16px;margin-top:12px;' +
        'background:linear-gradient(135deg,rgba(99,102,241,.1),rgba(139,92,246,.07));' +
        'border:1px solid rgba(99,102,241,.22);}' +
        '#mi-push-preview h4{margin:0 0 10px;font-size:13px;font-weight:600;color:#a5b4fc;}' +
        '.mi-push-field{margin-bottom:10px;}' +
        '.mi-push-field label{display:block;font-size:11px;font-weight:600;text-transform:uppercase;' +
        'color:var(--text-muted,#94a3b8);margin-bottom:4px;}' +
        '.mi-push-input{width:100%;padding:8px 11px;border-radius:7px;font-size:13px;' +
        'background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);' +
        'color:var(--text-color,#e0e0e0);box-sizing:border-box;outline:none;}' +
        'body:not(.dark) .mi-push-input{background:#f8fafc;border-color:#e2e8f0;color:#1e293b;}' +
        '.mi-push-input:focus{border-color:#6366f1;}' +
        '.mi-push-row{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;}' +
        '.mi-push-confirm{flex:1;padding:9px 0;border-radius:8px;font-size:13px;font-weight:700;' +
        'cursor:pointer;border:none;background:#22c55e;color:#fff;transition:all .2s;}' +
        '.mi-push-confirm:hover{background:#16a34a;}' +
        '.mi-push-confirm:disabled{opacity:.5;cursor:wait;}' +
        '.mi-push-abort{padding:9px 14px;border-radius:8px;font-size:13px;cursor:pointer;' +
        'border:1px solid rgba(255,255,255,.15);background:none;color:var(--text-muted,#94a3b8);}' +
        'body:not(.dark) .mi-push-abort{border-color:#e2e8f0;}' +
        '.mi-push-ok{text-align:center;padding:14px;color:#4ade80;font-weight:600;font-size:14px;}' +
        '.mi-push-err{color:#fca5a5;font-size:12px;margin-top:6px;display:none;}';
    document.head.appendChild(css);

    /* ── Member-ID via Insight-Button-Klick abfangen ────────── */
    // openInsight() ist eine Closure in admin-member-insight.js und nicht patchbar.
    // Daher: Click-Listener auf .mi-insight-btn setzt die ID VOR dem Modal-Open.
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.mi-insight-btn');
        if (btn && btn.dataset.insightId) {
            window._miCurrentMemberId = String(btn.dataset.insightId);
            // Nach Modal-Open injizieren (renderInsight dauert ~100-300ms)
            setTimeout(tryInject, 600);
        }
    }, true); // capture phase — vor dem Handler in admin-member-insight.js

    /* ── Injection ────────────────────────────────────────────── */
    function tryInject() {
        if (document.getElementById('mi-aipush-wrap')) return; // bereits injiziert
        var body = document.getElementById('mi-body');
        if (!body) return;
        var memberId = window._miCurrentMemberId;
        if (!memberId) return;

        // Ans Ende von mi-body anhängen
        var wrap = document.createElement('div');
        wrap.id = 'mi-aipush-wrap';
        wrap.className = 'mi-section';
        wrap.style.cssText = 'border-top:1px solid rgba(255,255,255,.07);padding-top:14px;margin-top:8px;';
        wrap.innerHTML =
            '<p class="mi-section-title" style="font-size:12px;font-weight:600;text-transform:uppercase;' +
            'letter-spacing:.6px;color:var(--text-muted,#94a3b8);margin:0 0 6px;">KI-Push-Nachricht</p>' +
            '<button class="mi-aipush-btn" id="mi-aipush-btn">&#129302; KI-Push vorschlagen &amp; senden</button>';
        body.appendChild(wrap);

        document.getElementById('mi-aipush-btn').addEventListener('click', function () {
            startFlow(memberId, wrap);
        });
    }

    // Retry falls mi-body noch nicht fertig gerendert
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.mi-insight-btn');
        if (!btn) return;
        [900, 1400].forEach(function (ms) { setTimeout(tryInject, ms); });
    });

    // Modal-Schliessen → ID zurücksetzen
    document.addEventListener('click', function (e) {
        if (e.target.id === 'mi-close' || e.target.id === 'mi-modal') {
            window._miCurrentMemberId = null;
        }
    });

    /* ── Flow ─────────────────────────────────────────────────── */
    async function startFlow(memberId, wrap) {
        var btn = document.getElementById('mi-aipush-btn');
        if (btn) { btn.disabled = true; btn.textContent = '⚡ KI generiert Vorschlag...'; }
        document.getElementById('mi-push-preview')?.remove();

        var suggestion;
        try {
            suggestion = await API.post('/admin/members/' + memberId + '/ai-push', { send: false });
        } catch (e) {
            if (btn) { btn.disabled = false; btn.innerHTML = '&#129302; KI-Push vorschlagen &amp; senden'; }
            if (typeof Toast !== 'undefined') Toast.error('KI-Fehler — bitte erneut versuchen');
            return;
        }

        if (btn) { btn.disabled = false; btn.innerHTML = '&#129302; KI-Push vorschlagen &amp; senden'; }
        renderPreview(memberId, wrap, suggestion);
    }

    function renderPreview(memberId, wrap, s) {
        var preview = document.createElement('div');
        preview.id = 'mi-push-preview';
        preview.innerHTML =
            '<h4>&#128276; Vorschau</h4>' +
            field('Titel (max 50)', 'mip-title', s.title || '', 50) +
            field('Nachricht (max 100)', 'mip-body', s.body || '', 100) +
            field('URL', 'mip-url', s.url || '/community', 200) +
            '<div class="mi-push-row">' +
            '<button class="mi-push-confirm" id="mip-send">&#128640; Jetzt senden</button>' +
            '<button class="mi-push-abort" id="mip-abort">Abbrechen</button>' +
            '</div><div class="mi-push-err" id="mip-err"></div>';
        wrap.appendChild(preview);

        document.getElementById('mip-abort').onclick = function () { preview.remove(); };
        document.getElementById('mip-send').onclick = async function () {
            var sendBtn = this;
            var errEl = document.getElementById('mip-err');
            var title = (document.getElementById('mip-title').value || '').trim();
            var body  = (document.getElementById('mip-body').value || '').trim();
            var url   = (document.getElementById('mip-url').value || '/community').trim();
            if (!title || !body) {
                errEl.textContent = 'Titel und Text dürfen nicht leer sein.';
                errEl.style.display = 'block'; return;
            }
            sendBtn.disabled = true; sendBtn.textContent = 'Sende...';
            try {
                await API.post('/admin/members/' + memberId + '/ai-push', { send: true, title: title, body: body, url: url });
                preview.innerHTML = '<div class="mi-push-ok">&#10003; Push gesendet!<br>' +
                    '<span style="font-size:11px;opacity:.6;font-weight:400;">"' + _esc(title) + '"</span></div>';
                if (typeof Toast !== 'undefined') Toast.success('Push gesendet!');
            } catch (e) {
                errEl.textContent = 'Fehler. Hat das Member Push aktiviert?';
                errEl.style.display = 'block';
                sendBtn.disabled = false; sendBtn.innerHTML = '&#128640; Jetzt senden';
            }
        };
    }

    function field(lbl, id, val, max) {
        return '<div class="mi-push-field"><label>' + lbl + '</label>' +
            '<input class="mi-push-input" id="' + id + '" maxlength="' + max + '" value="' + _esc(val) + '"></div>';
    }

    function _esc(s) {
        return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

})();
