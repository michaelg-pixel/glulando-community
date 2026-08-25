/**
 * glulando — Voice Polish Patch v1.0 (NUR SuperAdmin)
 * Diktieren -> KI korrigiert Rechtschreibung/Grammatik -> nur noch Posten.
 * Buttons in: WA-Chat (#wa-input), Kommentare (ci-*, #dc-input), Composer (#post-content)
 * Kein MutationObserver (CPU) — Injection per setInterval mit Guard.
 * Max 300 Zeilen.
 */
(function () {
    'use strict';

    var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    var SILENCE = 3500;
    var BTN = 'gl-vp-btn';

    var rec = null, listening = false, curInput = null, curBtn = null, silTimer = null, buf = '';

    function isOwner() {
        try { return typeof State !== 'undefined' && State.user && State.user.role === 'superadmin'; }
        catch (e) { return false; }
    }
    function token() {
        try { return (typeof State !== 'undefined' && State.token) || localStorage.getItem('token') || ''; }
        catch (e) { return ''; }
    }
    function toast(kind, msg) { if (window.Toast && typeof Toast[kind] === 'function') Toast[kind](msg); }

    function setBtn(btn, state) {
        if (!btn) return;
        btn.classList.toggle('gl-vp-rec', state === 'rec');
        btn.disabled = (state === 'wait');
        btn.innerHTML = state === 'rec' ? '\u23F9' : (state === 'wait' ? '\u23F3' : '\u2728');
        btn.title = state === 'rec' ? 'Aufnahme stoppen' : 'Diktieren + KI-Korrektur';
    }

    /* ---------- KI-Korrektur ---------- */
    function polish(input, btn) {
        var text = (input.value || '').trim();
        if (!text) { toast('info', 'Kein Text zum Korrigieren.'); setBtn(btn, 'idle'); return; }
        setBtn(btn, 'wait');
        fetch('/api/v1/ai/voice-polish', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token() },
            body: JSON.stringify({ text: text })
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (d) { return { ok: res.ok, d: d }; });
        }).then(function (r) {
            var out = (r.d && r.d.data && r.d.data.text) || (r.d && r.d.text) || '';
            if (!r.ok || !out) {
                toast('error', (r.d && r.d.message) || 'Korrektur fehlgeschlagen.');
                setBtn(btn, 'idle');
                return;
            }
            input.value = out;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            try { input.focus(); } catch (e) {}
            setBtn(btn, 'idle');
            toast('success', 'Korrigiert \u2014 jetzt posten.');
        }).catch(function () {
            toast('error', 'Netzwerkfehler.');
            setBtn(btn, 'idle');
        });
    }

    /* ---------- Diktat ---------- */
    function stopDictation(runPolish) {
        listening = false;
        clearTimeout(silTimer);
        try { if (rec) { rec.onend = null; rec.stop(); } } catch (e) {}
        rec = null;
        var i = curInput, b = curBtn;
        curInput = null; curBtn = null;
        if (b) setBtn(b, 'idle');
        if (runPolish && i && (i.value || '').trim()) polish(i, b);
    }

    function startDictation(input, btn) {
        if (listening) { stopDictation(true); return; }
        var r;
        try { r = new SR(); } catch (e) { toast('error', 'Spracheingabe nicht verf\u00fcgbar.'); return; }
        r.lang = 'de-DE'; r.continuous = true; r.interimResults = true; r.maxAlternatives = 1;
        rec = r; listening = true; curInput = input; curBtn = btn;
        setBtn(btn, 'rec');

        buf = input.value || '';
        if (buf && !/\s$/.test(buf)) buf += ' ';

        function resetSil() {
            clearTimeout(silTimer);
            silTimer = setTimeout(function () { if (listening) stopDictation(true); }, SILENCE);
        }

        r.onresult = function (e) {
            var interim = '';
            for (var i = e.resultIndex; i < e.results.length; i++) {
                var t = e.results[i][0].transcript;
                if (e.results[i].isFinal) buf += t; else interim = t;
            }
            input.value = buf + interim;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            resetSil();
        };
        r.onerror = function (e) {
            if (e.error === 'no-speech') { resetSil(); return; }
            if (e.error !== 'aborted') toast('error', 'Mikrofon-Fehler: ' + e.error);
            stopDictation(false);
        };
        r.onend = function () {
            if (!listening) return;
            try { r.start(); } catch (e) { stopDictation(true); }
        };

        try { r.start(); resetSil(); toast('info', '\uD83C\uDFA4 Sprich jetzt \u2026'); }
        catch (e) { toast('error', 'Mikrofon nicht verf\u00fcgbar.'); stopDictation(false); }
    }

    /* ---------- Button-Injection ---------- */
    function makeBtn(input) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = BTN;
        setBtn(b, 'idle');
        b.addEventListener('click', function (ev) {
            ev.preventDefault(); ev.stopPropagation();
            if (listening) { stopDictation(true); return; }
            if (SR) startDictation(input, b); else polish(input, b);
        });
        return b;
    }

    function attach(input, before) {
        if (!input || input.dataset.glVp === '1') return;
        input.dataset.glVp = '1';
        var parent = input.parentElement;
        if (!parent) return;
        var b = makeBtn(input);
        if (before && before.parentElement === parent) parent.insertBefore(b, before);
        else parent.insertBefore(b, input.nextSibling);
    }

    function inject() {
        if (!isOwner()) return;

        // WhatsApp-Chat
        var wa = document.getElementById('wa-input');
        if (wa) attach(wa, document.getElementById('wa-action-btn'));

        // Post-Detail-Kommentar
        var dc = document.getElementById('dc-input');
        if (dc) attach(dc, document.getElementById('dc-send'));

        // Feed-Kommentare
        var list = document.querySelectorAll('input[id^="ci-"]');
        for (var i = 0; i < list.length; i++) {
            var inp = list[i];
            if (inp.closest && inp.closest('#gl-agent-bubble-wrap')) continue;
            attach(inp, inp.parentElement ? inp.parentElement.querySelector('.send-c') : null);
        }

        // Composer
        var pc = document.getElementById('post-content');
        if (pc) {
            var ai = document.getElementById('ai-assist-btn');
            if (ai && ai.parentElement && !pc.dataset.glVp) {
                pc.dataset.glVp = '1';
                var b = makeBtn(pc);
                ai.parentElement.insertBefore(b, ai.nextSibling);
            } else {
                attach(pc, null);
            }
        }
    }

    function boot() {
        if (!document.getElementById('gl-vp-css')) {
            var s = document.createElement('style');
            s.id = 'gl-vp-css';
            s.textContent =
                '.' + BTN + '{background:none;border:none;cursor:pointer;font-size:17px;line-height:1;' +
                'min-width:36px;height:36px;padding:0;border-radius:50%;flex-shrink:0;color:#54656f;' +
                'display:inline-flex;align-items:center;justify-content:center;transition:background .15s}' +
                '.' + BTN + ':hover{background:rgba(0,0,0,.06)}' +
                '.' + BTN + '[disabled]{opacity:.55;cursor:default}' +
                '.' + BTN + '.gl-vp-rec{background:rgba(239,68,68,.15);animation:gl-vp-pulse 1.2s ease-in-out infinite}' +
                '@keyframes gl-vp-pulse{0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,.4)}50%{box-shadow:0 0 0 7px rgba(239,68,68,0)}}' +
                '@media(max-width:768px){.' + BTN + '{min-width:34px;height:34px;font-size:16px}}';
            document.head.appendChild(s);
        }
        setInterval(inject, 1200);
        setTimeout(inject, 600);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
