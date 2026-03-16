/**
 * glulando — Community Voice Input
 * Spracheingabe fuer Posts & Kommentare im Feed
 * Web Speech API mit grosszuegigem Pausen-Timeout (3.5s)
 */

(function() {
    const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!SR) return;

    let recognition = null, activeTarget = null, activeBtn = null, silenceTimer = null, isListening = false;
    const SILENCE_TIMEOUT = 3500;

    function createRecognition() {
        const r = new SR();
        r.lang = 'de-DE'; r.continuous = true; r.interimResults = true; r.maxAlternatives = 1;
        return r;
    }

    function startListening(targetInput, btn) {
        if (isListening) { stopListening(); return; }
        recognition = createRecognition();
        activeTarget = targetInput; activeBtn = btn; isListening = true;
        btn.classList.add('voice-active'); btn.innerHTML = '⏹️'; btn.title = 'Aufnahme stoppen';

        let finalTranscript = targetInput.value || '';
        if (finalTranscript && !finalTranscript.endsWith(' ')) finalTranscript += ' ';

        function resetSilenceTimer() {
            clearTimeout(silenceTimer);
            silenceTimer = setTimeout(() => stopListening(), SILENCE_TIMEOUT);
        }

        recognition.onresult = (e) => {
            let interim = '';
            for (let i = e.resultIndex; i < e.results.length; i++) {
                const t = e.results[i][0].transcript;
                if (e.results[i].isFinal) finalTranscript += t; else interim = t;
            }
            targetInput.value = finalTranscript + interim;
            targetInput.dispatchEvent(new Event('input', { bubbles: true }));
            resetSilenceTimer();
        };
        recognition.onerror = (e) => {
            if (e.error === 'no-speech') { resetSilenceTimer(); return; }
            if (e.error !== 'aborted') Toast?.error?.('Spracheingabe-Fehler: ' + e.error);
            stopListening();
        };
        recognition.onend = () => { if (isListening) try { recognition.start(); } catch(_) { stopListening(); } };

        try { recognition.start(); resetSilenceTimer(); Toast?.info?.('🎤 Sprich jetzt...'); }
        catch(e) { Toast?.error?.('Mikrofon nicht verfuegbar'); stopListening(); }
    }

    function stopListening() {
        isListening = false; clearTimeout(silenceTimer);
        try { recognition?.stop(); } catch(_) {}
        recognition = null;
        if (activeBtn) { activeBtn.classList.remove('voice-active'); activeBtn.innerHTML = '🎤'; activeBtn.title = 'Spracheingabe'; }
        activeTarget = null; activeBtn = null;
    }

    function createVoiceBtn() {
        const btn = document.createElement('button');
        btn.type = 'button'; btn.className = 'btn btn-ghost btn-sm voice-btn';
        btn.innerHTML = '🎤'; btn.title = 'Spracheingabe';
        btn.style.cssText = 'font-size:18px;min-width:36px;height:36px;padding:0;border-radius:50%;flex-shrink:0;';
        return btn;
    }

    function injectVoice() {
        // Post Composer — neben KI-Button einfuegen
        const composer = document.getElementById('post-composer');
        if (composer && !composer.querySelector('.voice-btn')) {
            const textarea = document.getElementById('post-content');
            const aiBtn = document.getElementById('ai-assist-btn');
            if (textarea && aiBtn) {
                const btn = createVoiceBtn();
                btn.addEventListener('click', () => startListening(textarea, btn));
                aiBtn.parentElement.insertBefore(btn, aiBtn.nextSibling);
            }
        }
        // Comment Inputs (ci-{id} Pattern aus community-enhance) — NICHT in Agent Bubble
        document.querySelectorAll('input[id^="ci-"]').forEach(input => {
            if (input.closest('#gl-agent-bubble-wrap')) return;
            if (input.parentElement.querySelector('.voice-btn')) return;
            const btn = createVoiceBtn();
            btn.addEventListener('click', () => startListening(input, btn));
            const sendBtn = input.parentElement.querySelector('.send-c');
            if (sendBtn) input.parentElement.insertBefore(btn, sendBtn);
        });
        // Detail Comment Input
        const dcInput = document.getElementById('dc-input');
        if (dcInput && !dcInput.parentElement.querySelector('.voice-btn')) {
            const btn = createVoiceBtn();
            btn.addEventListener('click', () => startListening(dcInput, btn));
            const sendBtn = document.getElementById('dc-send');
            if (sendBtn) dcInput.parentElement.insertBefore(btn, sendBtn);
        }
    }

    const obs = new MutationObserver(() => injectVoice());
    obs.observe(document.body, { childList: true, subtree: true });
    setTimeout(injectVoice, 500);

    const style = document.createElement('style');
    style.textContent = `.voice-btn.voice-active{background:rgba(239,68,68,.15)!important;animation:voice-pulse 1.2s ease-in-out infinite}@keyframes voice-pulse{0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,.4)}50%{box-shadow:0 0 0 8px rgba(239,68,68,0)}}`;
    document.head.appendChild(style);
})();
