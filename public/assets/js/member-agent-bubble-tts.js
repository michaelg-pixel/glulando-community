/**
 * glulando — Bubble Voice Playback v1.0
 * Fuegt Play-Buttons an KI-Antworten an wenn Voice aktiviert.
 * Ruft /bubble/voice auf und spielt Audio ab.
 */

const BubbleVoicePlay = {
    _enabled: null,
    _audio: null,
    _playing: false,

    async init() {
        try {
            const res = await API.get('/bubble/voice/status');
            this._enabled = res?.enabled || false;
        } catch(_) { this._enabled = false; }
    },

    /** Play-Button an eine AI-Nachricht anhaengen */
    addPlayButton(msgEl) {
        if (!this._enabled || !msgEl) return;
        if (msgEl.querySelector('.bubble-voice-play')) return;

        const text = msgEl.textContent?.trim();
        if (!text || text.length < 20) return;

        const btn = document.createElement('button');
        btn.className = 'bubble-voice-play';
        btn.title = 'Vorlesen';
        btn.style.cssText = 'background:none;border:none;color:var(--text-muted,#94A3B8);cursor:pointer;font-size:14px;padding:4px;margin-top:4px;opacity:.5;transition:opacity .2s;display:block;';
        btn.innerHTML = '&#128264; Vorlesen';
        btn.addEventListener('mouseenter', () => btn.style.opacity = '1');
        btn.addEventListener('mouseleave', () => btn.style.opacity = '.5');
        btn.addEventListener('click', () => this.play(text, btn));
        msgEl.appendChild(btn);
    },

    async play(text, btn) {
        if (this._playing) { this.stop(); return; }

        btn.innerHTML = '&#9203; Laden...';
        btn.style.opacity = '1';
        this._playing = true;
        BubbleAgent.setState('speaking');

        try {
            const res = await API.post('/bubble/voice', { text: text.substring(0, 2000) });
            if (!res?.audio_url) { throw new Error('Keine Audio-URL'); }

            this._audio = new Audio(res.audio_url);
            btn.innerHTML = '&#9209; Stopp';

            this._audio.onplay = () => BubbleAgent.setState('speaking');
            this._audio.onended = () => {
                this._playing = false;
                btn.innerHTML = '&#128264; Vorlesen';
                btn.style.opacity = '.5';
                BubbleAgent.setState('idle');
            };
            this._audio.onerror = () => {
                this._playing = false;
                btn.innerHTML = '&#128264; Vorlesen';
                BubbleAgent.setState('idle');
                Toast?.error?.('Audio konnte nicht abgespielt werden');
            };

            await this._audio.play();
        } catch(e) {
            this._playing = false;
            btn.innerHTML = '&#128264; Vorlesen';
            btn.style.opacity = '.5';
            BubbleAgent.setState('idle');
            if (e.message !== 'Keine Audio-URL') Toast?.error?.('Sprachausgabe fehlgeschlagen');
        }
    },

    stop() {
        if (this._audio) {
            this._audio.pause();
            this._audio.currentTime = 0;
            this._audio = null;
        }
        this._playing = false;
        BubbleAgent.setState('idle');
    }
};

// Hook: Play-Button an neue AI-Nachrichten anhaengen
const _origAddMsg = BubbleAgent.addMessage.bind(BubbleAgent);
BubbleAgent.addMessage = function(html, type) {
    const el = _origAddMsg(html, type);
    if (type === 'ai' && el && BubbleVoicePlay._enabled) {
        setTimeout(() => BubbleVoicePlay.addPlayButton(el), 100);
    }
    return el;
};

// Init beim Bubble-Start
const _origCheckRoute5 = BubbleAgent.checkRoute.bind(BubbleAgent);
BubbleAgent.checkRoute = async function() {
    await _origCheckRoute5();
    if (BubbleAgent.initialized && BubbleVoicePlay._enabled === null) {
        BubbleVoicePlay.init();
    }
};
