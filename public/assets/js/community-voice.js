/**
 * glulando — Community Voice Input
 * Spracheingabe fuer Posts & Kommentare im Feed
 * Web Speech API mit grosszuegigem Pausen-Timeout (3.5s)
 */

(function() {
    const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!SR) return; // Browser unterstuetzt keine Speech API

    let recognition = null;
    let activeTarget = null;
    let activeBtn = null;
    let silenceTimer = null;
    let isListening = false;
    const SILENCE_TIMEOUT = 3500; // 3.5 Sek Pause erlaubt

    function createRecognition() {
        const r = new SR();
        r.lang = 'de-DE';
        r.continuous = true;
        r.interimResults = true;
        r.maxAlternatives = 1;
        return r;
    }

    function startListening(targetInput, btn) {
        if (isListening) { stopListening(); return; }

        recognition = createRecognition();
        activeTarget = targetInput;
        activeBtn = btn;
        isListening = true;

        // UI
        btn.classList.add('voice-active');
        btn.innerHTML = '⏹️';
        btn.title = 'Aufnahme stoppen';

        let finalTranscript = targetInput.value || '';
        if (finalTranscript && !finalTranscript.endsWith(' ')) finalTranscript += ' ';
        let interimTranscript = '';

        function resetSilenceTimer() {
            clearTimeout(silenceTimer);
            silenceTimer = setTimeout(() => {
                stopListening();
            }, SILENCE_TIMEOUT);
        }

        recognition.onresult = (e) => {
            interimTranscript = '';
            for (let i = e.resultIndex; i < e.results.length; i++) {
                const t = e.results[i][0].transcript;
                if (e.results[i].isFinal) {
                    finalTranscript += t;
                } else {
                    interimTranscript = t;
                }
            }
            // Textarea: final + interim (grau angedeutet ueber value)
            targetInput.value = finalTranscript + interimTranscript;
            targetInput.dispatchEvent(new Event('input', { bubbles: true }));
            resetSilenceTimer();
        };

        recognition.onerror = (e) => {
            if (e.error === 'no-speech') { resetSilenceTimer(); return; }
            if (e.error !== 'aborted') Toast?.error?.('Spracheingabe-Fehler: ' + e.error);
            stopListening();
        };

        recognition.onend = () => {
            // Bei continuous kann onend ungewollt feuern — restart wenn noch aktiv
            if (isListening) {
                try { recognition.start(); } catch(_) { stopListening(); }
            }
        };

        try {
            recognition.start();
            resetSilenceTimer();
            Toast?.info?.('🎤 Sprich jetzt... (3.5s Pause erlaubt)');
        } catch(e) {
            Toast?.error?.('Mikrofon konnte nicht gestartet werden');
            stopListening();
        }
    }

    function stopListening() {
        isListening = false;
        clearTimeout(silenceTimer);
        try { recognition?.stop(); } catch(_) {}
        recognition = null;

        if (activeBtn) {
            activeBtn.classList.remove('voice-active');
            activeBtn.innerHTML = '🎤';
            activeBtn.title = 'Spracheingabe';
        }
        activeTarget = null;
        activeBtn = null;
    }

    // Voice-Button HTML erzeugen
    function createVoiceBtn() {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-ghost btn-sm voice-btn';
        btn.innerHTML = '🎤';
        btn.title = 'Spracheingabe';
        btn.style.cssText = 'font-size:18px;min-width:36px;height:36px;padding:0;border-radius:50%;';
        return btn;
    }

    // Inject Voice-Buttons in den Feed (MutationObserver)
    function injectVoice() {
        // 1) Post Composer Textarea
        const composer = document.getElementById('post-composer');
        if (composer && !composer.querySelector('.voice-btn')) {
            const textarea = document.getElementById('post-content');
            const bildLabel = composer.querySelector('label[title="Bild anhaengen"]');
            if (textarea && bildLabel) {
                const btn = createVoiceBtn();
                btn.addEventListener('click', () => startListening(textarea, btn));
                bildLabel.parentElement.appendChild(btn);
            }
        }

        // 2) Comment Inputs
        document.querySelectorAll('[id^="comment-input-"]').forEach(input => {
            if (input.parentElement.querySelector('.voice-btn')) return;
            const btn = createVoiceBtn();
            btn.style.cssText += 'flex-shrink:0;';
            btn.addEventListener('click', () => startListening(input, btn));
            // Vor dem Send-Button einfuegen
            const sendBtn = input.parentElement.querySelector('.send-comment');
            if (sendBtn) input.parentElement.insertBefore(btn, sendBtn);
        });

        // 3) Detail Comment Input
        const detailInput = document.getElementById('detail-comment-input');
        if (detailInput && !detailInput.parentElement.querySelector('.voice-btn')) {
            const btn = createVoiceBtn();
            btn.style.cssText += 'flex-shrink:0;';
            btn.addEventListener('click', () => startListening(detailInput, btn));
            const sendBtn = document.getElementById('detail-comment-send');
            if (sendBtn) detailInput.parentElement.insertBefore(btn, sendBtn);
        }
    }

    // Observer: Reagiert auf DOM-Aenderungen im Feed
    const obs = new MutationObserver(() => injectVoice());
    obs.observe(document.body, { childList: true, subtree: true });

    // Initial
    document.addEventListener('DOMContentLoaded', injectVoice);
    setTimeout(injectVoice, 500);

    // CSS fuer aktiven Zustand
    const style = document.createElement('style');
    style.textContent = `
        .voice-btn.voice-active {
            background: rgba(239,68,68,0.15) !important;
            animation: voice-pulse 1.2s ease-in-out infinite;
        }
        @keyframes voice-pulse {
            0%, 100% { box-shadow: 0 0 0 0 rgba(239,68,68,0.4); }
            50% { box-shadow: 0 0 0 8px rgba(239,68,68,0); }
        }
    `;
    document.head.appendChild(style);
})();
