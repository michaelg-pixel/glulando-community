/**
 * glulando — Bubble Voice Input v1
 * Speech recognition fuer BubbleAgent
 * Continuous mode, 5s silence timeout
 */

const BubbleVoice = {
    recognition: null,
    isRecording: false,
    _final: '',
    silenceTimer: null,
    TIMEOUT: 5000,

    toggle() {
        this.isRecording ? this.finish() : this.start();
    },

    start() {
        const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!SR) return;

        this.recognition = new SR();
        this.recognition.lang = 'de-DE';
        this.recognition.continuous = true;
        this.recognition.interimResults = true;
        this._final = '';

        const input = document.getElementById('gl-bubble-input');
        const mic = document.getElementById('gl-bubble-mic');

        this.recognition.onstart = () => {
            this.isRecording = true;
            mic?.classList.add('recording');
            if (input) input.placeholder = '🎤 Sprich...';
            BubbleAgent.setState('listening');
            this._resetTimer();
        };

        this.recognition.onresult = (e) => {
            let interim = '';
            for (let i = e.resultIndex; i < e.results.length; i++) {
                const t = e.results[i][0].transcript;
                e.results[i].isFinal ? (this._final += t) : (interim = t);
            }
            if (input) input.value = this._final + interim;
            this._resetTimer();
        };

        this.recognition.onerror = (e) => {
            if (e.error === 'no-speech') { this._resetTimer(); return; }
            if (e.error === 'not-allowed') Toast?.error?.('Mikrofon-Zugriff verweigert');
            this.stop();
        };

        this.recognition.onend = () => {
            if (this.isRecording) {
                try { this.recognition.start(); } catch(_) { this.finish(); }
            }
        };

        try { this.recognition.start(); } catch(_) { Toast?.error?.('Mikrofon nicht verfuegbar'); }
    },

    _resetTimer() {
        clearTimeout(this.silenceTimer);
        this.silenceTimer = setTimeout(() => this.finish(), this.TIMEOUT);
    },

    finish() {
        clearTimeout(this.silenceTimer);
        const text = this._final?.trim();
        this.stop();
        if (text) BubbleAgent.send(text);
    },

    stop() {
        this.isRecording = false;
        clearTimeout(this.silenceTimer);
        try { this.recognition?.stop(); } catch(_) {}
        this.recognition = null;
        this._final = '';
        const mic = document.getElementById('gl-bubble-mic');
        const input = document.getElementById('gl-bubble-input');
        mic?.classList.remove('recording');
        if (input) { input.placeholder = 'Frag mich was...'; input.value = ''; }
        if (BubbleAgent.state === 'listening') BubbleAgent.setState('idle');
    }
};
