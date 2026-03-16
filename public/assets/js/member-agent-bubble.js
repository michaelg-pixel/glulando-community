/**
 * glulando — Floating Agent Bubble v1.5
 * v1.5: Voice input (Web Speech API) + newest message on top
 * v1.4: Also hide on /chat
 * v1.3: Hide on /dashboard and /onboarding
 * v1.2: Improved scraper
 */

const AgentBubble = {
    isOpen: false,
    isLoading: false,
    messages: [],
    initialized: false,
    isRecording: false,
    recognition: null,

    getPageContext() {
        const path = location.pathname;
        if (path.startsWith('/p/')) return { type: 'landing_page', label: 'Landing Page', icon: '📄', page_slug: path.replace('/p/', '') };
        if (path.startsWith('/courses/')) return { type: 'course', label: 'Kurs', icon: '📚' };
        if (path === '/courses') return { type: 'courses', label: 'Kurse', icon: '📚' };
        if (path.startsWith('/webinars/')) return { type: 'webinar', label: 'Webinar', icon: '🎥' };
        if (path === '/webinars') return { type: 'webinars', label: 'Webinare', icon: '🎥' };
        if (path.startsWith('/vsl/')) return { type: 'vsl', label: 'VSL', icon: '🎬' };
        if (path === '/feed') return { type: 'community', label: 'Community', icon: '👥' };
        if (path === '/credits') return { type: 'credits', label: 'Credits', icon: '💎' };
        if (path === '/content') return { type: 'content', label: 'Content', icon: '📅' };
        if (path === '/crm') return { type: 'crm', label: 'CRM', icon: '🎯' };
        if (path === '/dashboard') return { type: 'dashboard', label: 'Dashboard', icon: '🏠' };
        if (path === '/affiliate') return { type: 'affiliate', label: 'Affiliate', icon: '🤝' };
        return { type: 'general', label: 'Seite', icon: '💬' };
    },

    getPageContent() {
        const MAX = 3500;
        const parts = [];
        const seen = new Set();
        const add = (label, text, maxLen) => {
            if (!text || text.length < 3) return;
            const clean = text.replace(/\s+/g, ' ').trim();
            if (seen.has(clean)) return;
            seen.add(clean);
            parts.push(label + clean.substring(0, maxLen || 300));
        };
        const title = document.querySelector('h1, .hero-title, .page-title, [data-title]');
        if (title) add('TITEL: ', title.textContent, 200);
        const meta = document.querySelector('meta[name="description"]');
        if (meta?.content) add('META: ', meta.content, 300);
        const lpWrap = document.getElementById('lp-wrap') || document.getElementById('lp-body');
        if (lpWrap) {
            lpWrap.querySelectorAll('section').forEach((sec, si) => {
                add('SEKTION ' + (si + 1) + ': ', '', 0);
                sec.querySelectorAll('h1, h2, h3, h4').forEach(h => { add(h.tagName + ': ', h.textContent, 200); });
                sec.querySelectorAll('div').forEach(d => {
                    if (d.closest('#gl-agent-bubble-wrap') || d.children.length > 3) return;
                    if (d.querySelector('h1,h2,h3,h4,section,ul,ol,details,iframe')) return;
                    const directText = Array.from(d.childNodes)
                        .filter(n => n.nodeType === 3 || ['SPAN','STRONG','EM','B','I','A','BR'].includes(n.nodeName))
                        .map(n => n.textContent?.trim()).join(' ').trim();
                    if (directText.length > 8) add('TEXT: ', directText, 300);
                });
                sec.querySelectorAll('ul, ol').forEach(list => {
                    const items = Array.from(list.querySelectorAll('li')).map(li => li.textContent?.trim().replace(/\s+/g, ' ')).filter(t => t && t.length > 2);
                    if (items.length) add('LISTE: ', items.join(' | '), 400);
                });
                sec.querySelectorAll('details').forEach(d => {
                    const q = d.querySelector('summary')?.textContent?.trim();
                    const a = Array.from(d.children).filter(c => c.tagName !== 'SUMMARY').map(c => c.textContent?.trim()).join(' ');
                    if (q) add('FAQ: ', q + ' → ' + (a || '').substring(0, 150), 300);
                });
                sec.querySelectorAll('a, button').forEach(el => {
                    if (el.closest('#gl-agent-bubble-wrap')) return;
                    const txt = el.textContent?.trim();
                    const style = el.getAttribute('style') || '';
                    const isBtn = el.tagName === 'BUTTON' || style.includes('inline-block') || style.includes('border-radius') || el.classList.contains('btn');
                    if (isBtn && txt && txt.length > 1 && txt.length < 100) add('BUTTON: ', txt, 100);
                });
                sec.querySelectorAll('div').forEach(d => {
                    const italic = d.querySelector('p[style*="italic"], span[style*="italic"]');
                    const author = d.querySelector('div[style*="font-weight:600"], div[style*="font-weight: 600"]');
                    if (italic && author) add('BEWERTUNG: ', italic.textContent?.trim() + ' — ' + author.textContent?.trim(), 250);
                });
                sec.querySelectorAll('div').forEach(d => {
                    const style = d.getAttribute('style') || '';
                    const txt = d.textContent?.trim() || '';
                    if ((style.includes('font-size:36') || style.includes('font-size: 36')) && /[\d€$]/.test(txt)) add('PREIS: ', txt, 150);
                });
            });
        }
        if (!lpWrap || parts.length < 3) {
            document.querySelectorAll('h1, h2, h3').forEach(el => { if (!el.closest('#gl-agent-bubble-wrap')) add(el.tagName + ': ', el.textContent, 200); });
            document.querySelectorAll('p, .text-content, .description').forEach(el => { if (!el.closest('#gl-agent-bubble-wrap')) add('', el.textContent, 300); });
        }
        document.querySelectorAll('img[alt]').forEach(el => { if (!el.closest('#gl-agent-bubble-wrap') && el.alt?.trim().length > 3) add('BILD: ', el.alt, 100); });
        let result = parts.filter(p => p.length > 0).join('\n');
        if (result.length > MAX) result = result.substring(0, MAX) + '\n[...gekuerzt]';
        return result || null;
    },

    render() {
        if (document.getElementById('gl-agent-bubble-wrap')) return;
        const hasSR = 'SpeechRecognition' in window || 'webkitSpeechRecognition' in window;
        const wrap = document.createElement('div');
        wrap.id = 'gl-agent-bubble-wrap';
        wrap.innerHTML = `
        <button class="gl-bubble-btn" id="gl-bubble-toggle" title="KI-Assistent">
            <span class="gl-bubble-icon">🤖</span>
            <span class="gl-bubble-pulse"></span>
        </button>
        <div class="gl-bubble-panel hidden" id="gl-bubble-panel">
            <div class="gl-bubble-header">
                <span>🤖 KI-Assistent</span>
                <button class="gl-bubble-close" id="gl-bubble-close">✕</button>
            </div>
            <div class="gl-bubble-actions" id="gl-bubble-actions"></div>
            <div class="gl-bubble-messages gl-bubble-msgs-reverse" id="gl-bubble-msgs">
                <div class="gl-bmsg gl-bmsg-ai">Hey! Brauchst du Hilfe? Ich bin auf jeder Seite fuer dich da. 😊</div>
            </div>
            <div class="gl-bubble-input-row">
                <input id="gl-bubble-input" placeholder="Frag mich was…" autocomplete="off" />
                ${hasSR ? '<button id="gl-bubble-mic" class="gl-bubble-mic" title="Spracheingabe">🎤</button>' : ''}
                <button id="gl-bubble-send">➤</button>
            </div>
        </div>`;
        document.body.appendChild(wrap);
        this.injectBubbleStyles();
        this.bindEvents();
        this.updateQuickActions();
        this.initialized = true;
    },

    injectBubbleStyles() {
        if (document.getElementById('gl-bubble-voice-css')) return;
        const style = document.createElement('style');
        style.id = 'gl-bubble-voice-css';
        style.textContent = `
.gl-bubble-msgs-reverse{display:flex;flex-direction:column-reverse;overflow-y:auto}
.gl-bubble-mic{background:none;border:none;font-size:18px;cursor:pointer;padding:4px 6px;border-radius:50%;transition:all .2s}
.gl-bubble-mic.recording{background:#ef4444;animation:gl-mic-pulse 1s ease-in-out infinite}
.gl-bubble-mic.recording::after{content:'⏹';font-size:16px}
.gl-bubble-mic:not(.recording)::after{content:'🎤';font-size:16px}
.gl-bubble-mic>*{display:none}
@keyframes gl-mic-pulse{0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,.4)}50%{box-shadow:0 0 0 8px rgba(239,68,68,0)}}
.gl-bmsg-typing span{display:inline-block;width:6px;height:6px;background:rgba(255,255,255,.5);border-radius:50%;margin:0 2px;animation:gl-dot-bounce .6s ease-in-out infinite}
.gl-bmsg-typing span:nth-child(2){animation-delay:.15s}
.gl-bmsg-typing span:nth-child(3){animation-delay:.3s}
@keyframes gl-dot-bounce{0%,100%{transform:translateY(0)}50%{transform:translateY(-4px)}}`;
        document.head.appendChild(style);
    },

    toggleVoice() {
        if (this.isRecording) { this.stopVoice(); return; }
        const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!SR) return;
        this.recognition = new SR();
        this.recognition.lang = 'de-DE';
        this.recognition.interimResults = false;
        this.recognition.maxAlternatives = 1;
        const micBtn = document.getElementById('gl-bubble-mic');
        this.recognition.onstart = () => { this.isRecording = true; micBtn?.classList.add('recording'); };
        this.recognition.onresult = (e) => {
            const transcript = e.results[0][0].transcript;
            document.getElementById('gl-bubble-input').value = transcript;
            this.sendMessage(transcript);
        };
        this.recognition.onerror = (e) => {
            if (e.error === 'not-allowed') Toast?.error?.('Mikrofon-Zugriff verweigert');
            this.stopVoice();
        };
        this.recognition.onend = () => this.stopVoice();
        try { this.recognition.start(); } catch(_) { Toast?.error?.('Mikrofon nicht verfuegbar'); }
    },

    stopVoice() {
        this.isRecording = false;
        try { this.recognition?.stop(); } catch(_) {}
        this.recognition = null;
        document.getElementById('gl-bubble-mic')?.classList.remove('recording');
    },

    updateQuickActions() {
        const ctx = this.getPageContext();
        const el = document.getElementById('gl-bubble-actions');
        if (!el) return;
        const actions = this.getActionsForContext(ctx);
        el.innerHTML = actions.map(a =>
            `<button class="gl-quick-chip" data-msg="${H.esc(a.msg)}">${a.icon} ${a.label}</button>`
        ).join('');
    },

    getActionsForContext(ctx) {
        const base = [
            { icon: '📸', label: 'Instagram Post', msg: 'Erstelle mir einen Instagram-Post fuer meine Nische' },
            { icon: '📧', label: 'E-Mail', msg: 'Schreibe mir eine Marketing-E-Mail fuer mein Angebot' },
        ];
        switch (ctx.type) {
            case 'landing_page': return [
                { icon: '🔍', label: 'Seite analysieren', msg: 'Analysiere diese Landing Page und gib mir konkrete Verbesserungsvorschlaege' },
                { icon: '✍️', label: 'Texte verbessern', msg: 'Verbessere die Texte auf dieser Seite fuer mehr Conversions' },
                { icon: '🎯', label: 'CTA optimieren', msg: 'Wie kann ich den Call-to-Action auf dieser Seite staerker machen?' },
                { icon: '📊', label: 'Conversion-Check', msg: 'Mach einen Conversion-Check: Was fehlt auf dieser Seite?' },
            ];
            case 'course': case 'courses': return [
                { icon: '❓', label: 'Zusammenfassung', msg: 'Fasse die aktuelle Lektion zusammen' },
                { icon: '📝', label: 'Aufgabe', msg: 'Gib mir eine praktische Aufgabe zu dieser Lektion' },
                ...base
            ];
            case 'webinar': return [
                { icon: '🔍', label: 'Webinar analysieren', msg: 'Analysiere dieses Webinar und gib mir Feedback' },
                { icon: '📝', label: 'Notizen', msg: 'Erstelle Notizen zum aktuellen Webinar-Inhalt' },
                ...base
            ];
            case 'vsl': return [
                { icon: '🔍', label: 'VSL analysieren', msg: 'Analysiere diese VSL-Seite und gib mir Verbesserungstipps' },
                { icon: '🎯', label: 'Hook verbessern', msg: 'Wie kann ich den Hook dieser VSL-Seite staerker machen?' },
                ...base
            ];
            case 'content': return [
                { icon: '💡', label: '10 Ideen', msg: 'Gib mir 10 Content-Ideen fuer diese Woche' },
                { icon: '📅', label: 'Wochenplan', msg: 'Erstelle mir einen Content-Plan fuer die naechste Woche' },
                ...base
            ];
            case 'crm': return [
                { icon: '✉️', label: 'Follow-up', msg: 'Schreibe eine Follow-up Nachricht fuer meine Leads' },
                { icon: '🎯', label: 'Pitch', msg: 'Hilf mir meinen Elevator Pitch zu verbessern' },
                ...base
            ];
            case 'credits': return [{ icon: '🧮', label: 'Was kann ich?', msg: 'Was kann ich alles mit meinen Credits machen?' }, ...base];
            default: return base;
        }
    },

    addMessage(html, type) {
        const msgs = document.getElementById('gl-bubble-msgs');
        if (!msgs) return;
        const div = document.createElement('div');
        div.className = `gl-bmsg gl-bmsg-${type}`;
        div.innerHTML = html;
        // Newest on top: prepend (flex-direction: column-reverse shows first child at bottom,
        // so we prepend to show newest at visual top)
        msgs.prepend(div);
        msgs.scrollTop = 0;
        return div;
    },

    showTyping() {
        const div = this.addMessage('<span></span><span></span><span></span>', 'ai gl-bmsg-typing');
        if (div) div.id = 'gl-btyping';
        return div;
    },

    async sendMessage(text) {
        if (!text?.trim() || this.isLoading) return;
        const input = document.getElementById('gl-bubble-input');
        if (input) input.value = '';
        this.addMessage(H.esc(text), 'user');
        this.showTyping();
        this.isLoading = true;

        const ctx = this.getPageContext();
        const body = {
            message: text, agent: 'coach',
            context: { type: ctx.type, page: location.pathname, page_title: document.title || '', page_content: this.getPageContent() || '' }
        };
        if (ctx.page_slug) body.context.page_slug = ctx.page_slug;

        const res = await API.post('/chat/message', body);
        document.getElementById('gl-btyping')?.remove();
        this.isLoading = false;

        if (res?.message) {
            const html = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : H.esc(res.message);
            this.addMessage(html, 'ai');
        } else {
            this.addMessage('<span style="opacity:.5">Keine Antwort erhalten.</span>', 'ai');
        }
    },

    toggle() {
        this.isOpen = !this.isOpen;
        const panel = document.getElementById('gl-bubble-panel');
        const btn = document.getElementById('gl-bubble-toggle');
        if (this.isOpen) {
            panel?.classList.remove('hidden');
            btn?.classList.add('gl-bubble-active');
            document.getElementById('gl-bubble-input')?.focus();
            this.updateQuickActions();
        } else {
            panel?.classList.add('hidden');
            btn?.classList.remove('gl-bubble-active');
        }
    },

    bindEvents() {
        document.getElementById('gl-bubble-toggle')?.addEventListener('click', () => this.toggle());
        document.getElementById('gl-bubble-close')?.addEventListener('click', () => this.toggle());
        document.getElementById('gl-bubble-send')?.addEventListener('click', () => {
            this.sendMessage(document.getElementById('gl-bubble-input')?.value);
        });
        document.getElementById('gl-bubble-input')?.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') this.sendMessage(e.target.value);
        });
        document.getElementById('gl-bubble-actions')?.addEventListener('click', (e) => {
            const chip = e.target.closest('.gl-quick-chip');
            if (chip) this.sendMessage(chip.dataset.msg);
        });
        document.getElementById('gl-bubble-mic')?.addEventListener('click', () => this.toggleVoice());
    },

    destroy() {
        this.stopVoice();
        document.getElementById('gl-agent-bubble-wrap')?.remove();
        this.initialized = false;
        this.isOpen = false;
    }
};

const _origResolve = Router.resolve.bind(Router);
Router.resolve = async function() {
    await _origResolve();
    const path = location.pathname;
    const isAuth = !!State.token;
    const isAdmin = path.startsWith('/admin') || path.startsWith('/superadmin');
    const isImmersive = document.body.classList.contains('gl-immersive');
    const isPublic = ['/login','/register','/signup','/forgot-password','/reset-password','/guest'].includes(path);
    const isMember = State.user?.role === 'member' || (!isAdmin && isAuth);
    const isHiddenPage = ['/dashboard', '/onboarding', '/chat'].includes(path);

    if (isAuth && isMember && !isImmersive && !isPublic && !isAdmin && !isHiddenPage) {
        if (!AgentBubble.initialized) AgentBubble.render();
        else AgentBubble.updateQuickActions();
    } else {
        AgentBubble.destroy();
    }
};
