/**
 * admin-member-ai-push.js v1.0
 * Erweitert das Member-Insight-Modal um einen "KI-Push senden" Flow:
 * 1. Admin klickt "KI-Push senden"
 * 2. KI generiert personalisierten Push-Vorschlag
 * 3. Admin sieht Vorschau + kann Text bearbeiten
 * 4. Admin bestätigt → Push wird tatsächlich gesendet
 */
(function () {

    /* ── CSS ─────────────────────────────────────────────────── */
    var css = document.createElement('style');
    css.id = 'mi-aipush-css';
    css.textContent = [
        '.mi-aipush-btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:8px;',
        'font-size:13px;font-weight:600;cursor:pointer;border:none;transition:all .2s;',
        'background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;margin:4px 0;width:100%;}',
        '.mi-aipush-btn:hover{transform:translateY(-1px);box-shadow:0 4px 14px rgba(99,102,241,.4);}',
        '.mi-aipush-btn:disabled{opacity:.55;cursor:wait;transform:none;}',

        '#mi-push-preview{border-radius:12px;padding:16px;margin:12px 0;',
        'background:linear-gradient(135deg,rgba(99,102,241,.12),rgba(139,92,246,.08));',
        'border:1px solid rgba(99,102,241,.25);}',
        '#mi-push-preview h4{margin:0 0 10px;font-size:13px;font-weight:600;color:#a5b4fc;}',
        '.mi-push-field{margin-bottom:10px;}',
        '.mi-push-field label{display:block;font-size:11px;font-weight:600;text-transform:uppercase;',
        'color:var(--text-muted,#94a3b8);margin-bottom:4px;}',
        '.mi-push-input{width:100%;padding:8px 11px;border-radius:7px;font-size:13px;',
        'background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);',
        'color:var(--text-color,#e0e0e0);box-sizing:border-box;outline:none;}',
        'body:not(.dark) .mi-push-input{background:#f8fafc;border-color:#e2e8f0;color:#1e293b;}',
        '.mi-push-input:focus{border-color:#6366f1;}',

        '.mi-push-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;}',
        '.mi-push-confirm{flex:1;padding:9px 0;border-radius:8px;font-size:13px;font-weight:700;',
        'cursor:pointer;border:none;background:#22c55e;color:#fff;transition:all .2s;}',
        '.mi-push-confirm:hover{background:#16a34a;transform:translateY(-1px);}',
        '.mi-push-confirm:disabled{opacity:.5;cursor:wait;}',
        '.mi-push-cancel{padding:9px 16px;border-radius:8px;font-size:13px;cursor:pointer;',
        'border:1px solid rgba(255,255,255,.15);background:none;color:var(--text-muted,#94a3b8);}',
        'body:not(.dark) .mi-push-cancel{border-color:#e2e8f0;}',

        '.mi-push-sent{text-align:center;padding:16px;color:#4ade80;font-weight:600;font-size:14px;}',
        '.mi-push-err{color:#fca5a5;font-size:12px;margin-top:6px;}',
    ].join('');
    document.head.appendChild(css);

    /* ── Button in actionsSection injizieren ─────────────────── */
    var _obs = new MutationObserver(function () {
        if (location.pathname !== '/admin/members') return;
        var modal = document.getElementById('mi-modal');
        if (!modal) return;
        var body = document.getElementById('mi-body');
        if (!body || document.getElementById('mi-aipush-wrap')) return;

        // Finde die Aktionen-Section und hänge Button davor
        var sectionTitles = body.querySelectorAll('.mi-section-title');
        var actSection = null;
        sectionTitles.forEach(function (el) {
            if (el.textContent.includes('Aktionen') || el.textContent.includes('EMPFOHLENE')) {
                actSection = el.closest('.mi-section');
            }
        });

        if (!actSection) return;

        var memberId = _getCurrentMemberId(modal);
        if (!memberId) return;

        var wrap = document.createElement('div');
        wrap.id = 'mi-aipush-wrap';
        wrap.className = 'mi-section';
        wrap.style.cssText = 'border-top:1px solid rgba(255,255,255,.06);padding-top:14px;margin-top:4px;';
        wrap.innerHTML =
            '<p class="mi-section-title">KI-Push-Nachricht</p>' +
            '<button class="mi-aipush-btn" id="mi-aipush-btn">' +
            '&#129302; KI-Push vorschlagen &amp; senden</button>';

        actSection.parentNode.insertBefore(wrap, actSection);
        document.getElementById('mi-aipush-btn').addEventListener('click', function () {
            startAiPushFlow(memberId, wrap);
        });
    });
    _obs.observe(document.body, { childList: true, subtree: true });

    /* ── Hilfsfunktion: Member-ID aus Modal ermitteln ─────────── */
    function _getCurrentMemberId(modal) {
        // Wird als data-Attribut auf dem mi-box oder im Insight-Button gesetzt
        var box = modal.querySelector('#mi-box');
        if (box && box.dataset.memberId) return box.dataset.memberId;
        // Fallback: letzter geklickter Insight-Button
        return window._miCurrentMemberId || null;
    }

    // Patch: openMemberInsight speichert ID
    var _origOpen = window.openMemberInsight;
    if (_origOpen) {
        window.openMemberInsight = function (id) {
            window._miCurrentMemberId = String(id);
            return _origOpen(id);
        };
    }

    // Observer patcht openMemberInsight sobald verfügbar
    var _patchInterval = setInterval(function () {
        if (window.openMemberInsight && !window.openMemberInsight._patched) {
            var orig = window.openMemberInsight;
            window.openMemberInsight = function (id) {
                window._miCurrentMemberId = String(id);
                return orig(id);
            };
            window.openMemberInsight._patched = true;
            clearInterval(_patchInterval);
        }
    }, 200);

    /* ── Flow ─────────────────────────────────────────────────── */
    async function startAiPushFlow(memberId, wrap) {
        var btn = document.getElementById('mi-aipush-btn');
        if (btn) { btn.disabled = true; btn.innerHTML = '&#9889; KI generiert Vorschlag...'; }

        // Bestehende Preview entfernen
        document.getElementById('mi-push-preview')?.remove();

        var suggestion;
        try {
            suggestion = await API.post('/admin/members/' + memberId + '/ai-push', { send: false });
        } catch (e) {
            if (btn) { btn.disabled = false; btn.innerHTML = '&#129302; KI-Push vorschlagen &amp; senden'; }
            if (typeof Toast !== 'undefined') Toast.error('KI-Fehler beim Erstellen des Vorschlags');
            return;
        }

        if (btn) { btn.disabled = false; btn.innerHTML = '&#129302; KI-Push vorschlagen &amp; senden'; }
        renderPreview(memberId, wrap, suggestion);
    }

    function renderPreview(memberId, wrap, s) {
        var preview = document.createElement('div');
        preview.id = 'mi-push-preview';
        preview.innerHTML =
            '<h4>&#128276; Vorschau Push-Nachricht</h4>' +
            '<div class="mi-push-field">' +
            '<label>Titel (max 50 Zeichen)</label>' +
            '<input class="mi-push-input" id="mip-title" maxlength="50" value="' + _esc(s.title || '') + '">' +
            '</div>' +
            '<div class="mi-push-field">' +
            '<label>Text (max 100 Zeichen)</label>' +
            '<input class="mi-push-input" id="mip-body" maxlength="100" value="' + _esc(s.body || '') + '">' +
            '</div>' +
            '<div class="mi-push-field">' +
            '<label>URL</label>' +
            '<input class="mi-push-input" id="mip-url" value="' + _esc(s.url || '/community') + '">' +
            '</div>' +
            '<div class="mi-push-actions">' +
            '<button class="mi-push-confirm" id="mip-confirm">&#128640; Push jetzt senden</button>' +
            '<button class="mi-push-cancel" id="mip-cancel">Abbrechen</button>' +
            '</div>' +
            '<div class="mi-push-err" id="mip-err" style="display:none;"></div>';

        wrap.appendChild(preview);

        document.getElementById('mip-cancel').addEventListener('click', function () {
            preview.remove();
        });

        document.getElementById('mip-confirm').addEventListener('click', async function () {
            var confirmBtn = document.getElementById('mip-confirm');
            var errEl = document.getElementById('mip-err');
            confirmBtn.disabled = true;
            confirmBtn.textContent = 'Sende...';

            var title = (document.getElementById('mip-title').value || '').trim();
            var body  = (document.getElementById('mip-body').value || '').trim();
            var url   = (document.getElementById('mip-url').value || '/community').trim();

            if (!title || !body) {
                errEl.textContent = 'Titel und Text dürfen nicht leer sein.';
                errEl.style.display = 'block';
                confirmBtn.disabled = false;
                confirmBtn.textContent = '&#128640; Push jetzt senden';
                return;
            }

            try {
                var res = await API.post('/admin/members/' + memberId + '/ai-push', {
                    send: true, title: title, body: body, url: url,
                });
                preview.innerHTML = '<div class="mi-push-sent">&#10003; Push-Nachricht gesendet!<br>' +
                    '<span style="font-size:11px;opacity:.6;font-weight:400;">"' + _esc(title) + '"</span></div>';
                if (typeof Toast !== 'undefined') Toast.success('Push gesendet!');
            } catch (e) {
                errEl.textContent = 'Fehler beim Senden. Push-Abonnement vorhanden?';
                errEl.style.display = 'block';
                confirmBtn.disabled = false;
                confirmBtn.textContent = '&#128640; Push jetzt senden';
            }
        });
    }

    function _esc(s) {
        return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

})();
