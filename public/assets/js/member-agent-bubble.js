/**
 * glulando — Floating Agent Bubble v1.1
 * v1.1: Page content scraping — agent sees actual page content
 * v1.0: Context-aware floating assistant on every member page
 */

const AgentBubble = {
    isOpen: false,
    isLoading: false,
    messages: [],
    initialized: false,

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

    /**
     * v1.1: Scrapt sichtbaren Seiteninhalt aus dem DOM
     * Extrahiert Headlines, Texte, Buttons, Bilder-Alt-Texte
     * Max 3500 Zeichen um API-Limits nicht zu sprengen
     */
    getPageContent() {
        const MAX = 3500;
        const parts = [];

        // Seitentitel
        const title = document.querySelector('h1, .hero-title, .page-title, [data-title]');
        if (title) parts.push('TITEL: ' + title.textContent.trim());

        // Meta-Description
        const meta = document.querySelector('meta[name="description"]');
        if (meta?.content) parts.push('META: ' + meta.content);

        // Alle sichtbaren Sektionen durchgehen
        const selectors = [
            'h1', 'h2', 'h3',
            '.hero-section, .gl-section, [data-section]',
            '.benefit, .testimonial, .faq-item',
            '.price-box, .cta-button, .countdown',
            'p', '.text-content, .description'
        ];

        const seen = new Set();
        for (const sel of selectors) {
            document.querySelectorAll(sel).forEach(el => {
                // Unsichtbare und Agent-Bubble selbst ignorieren
                if (el.closest('#gl-agent-bubble-wrap')) return;
                if (el.offsetParent === null && !el.closest('body')) return;

                const text = el.textContent?.trim().replace(/\s+/g, ' ');
                if (!text || text.length < 3 || seen.has(text)) return;
                seen.add(text);

                const tag = el.tagName.toLowerCase();
                if (tag.startsWith('h')) {
                    parts.push(tag.toUpperCase() + ': ' + text.substring(0, 200));
                } else if (el.classList.contains('price-box') || el.closest('.price-box')) {
                    parts.push('PREIS: ' + text.substring(0, 300));
                } else if (el.classList.contains('testimonial') || el.closest('.testimonial')) {
                    parts.push('BEWERTUNG: ' + text.substring(0, 200));
                } else if (el.classList.contains('faq-item') || el.closest('.faq-item')) {
                    parts.push('FAQ: ' + text.substring(0, 200));
                } else if (tag === 'p' || el.classList.contains('text-content')) {
                    parts.push(text.substring(0, 300));
                }
            });
        }

        // Buttons / CTAs
        document.querySelectorAll('a.btn, button.btn, .cta-button, [data-cta]').forEach(el => {
            if (el.closest('#gl-agent-bubble-wrap')) return;
            const text = el.textContent?.trim();
            if (text && text.length > 1 && !seen.has(text)) {
                seen.add(text);
                parts.push('BUTTON: ' + text.substring(0, 100));
            }
        });

        // Bilder mit Alt-Text
        document.querySelectorAll('img[alt]').forEach(el => {
            if (el.closest('#gl-agent-bubble-wrap')) return;
            const alt = el.alt?.trim();
            if (alt && alt.length > 3 && !seen.has(alt)) {
                seen.add(alt);
                parts.push('BILD: ' + alt.substring(0, 100));
            }
        });

        let result = parts.join('\n');
        if (result.length > MAX) result = result.substring(0, MAX) + '\n[...gekuerzt]';
        return result || null;
    },

    render() {
        if (document.getElementById('gl-agent-bubble-wrap')) return;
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
            <div class="gl-bubble-messages" id="gl-bubble-msgs">
                <div class="gl-bmsg gl-bmsg-ai">Hey! Brauchst du Hilfe? Ich bin auf jeder Seite fuer dich da. 😊</div>
            </div>
            <div class="gl-bubble-input-row">
                <input id="gl-bubble-input" placeholder="Frag mich was…" autocomplete="off" />
                <button id="gl-bubble-send">➤</button>
            </div>
        </div>`;
        document.body.appendChild(wrap);
        this.bindEvents();
        this.updateQuickActions();
        this.initialized = true;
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
            case 'landing_page':
                return [
                    { icon: '🔍', label: 'Seite analysieren', msg: 'Analysiere diese Landing Page und gib mir konkrete Verbesserungsvorschlaege' },
                    { icon: '✍️', label: 'Texte verbessern', msg: 'Verbessere die Texte auf dieser Seite fuer mehr Conversions' },
                    { icon: '🎯', label: 'CTA optimieren', msg: 'Wie kann ich den Call-to-Action auf dieser Seite staerker machen?' },
                    { icon: '📊', label: 'Conversion-Check', msg: 'Mach einen Conversion-Check: Was fehlt auf dieser Seite?' },
                ];
            case 'course': case 'courses':
                return [
                    { icon: '❓', label: 'Zusammenfassung', msg: 'Fasse die aktuelle Lektion zusammen' },
                    { icon: '📝', label: 'Aufgabe', msg: 'Gib mir eine praktische Aufgabe zu dieser Lektion' },
                    ...base
                ];
            case 'webinar':
                return [
                    { icon: '🔍', label: 'Webinar analysieren', msg: 'Analysiere dieses Webinar und gib mir Feedback' },
                    { icon: '📝', label: 'Notizen', msg: 'Erstelle Notizen zum aktuellen Webinar-Inhalt' },
                    ...base
                ];
            case 'vsl':
                return [
                    { icon: '🔍', label: 'VSL analysieren', msg: 'Analysiere diese VSL-Seite und gib mir Verbesserungstipps' },
                    { icon: '🎯', label: 'Hook verbessern', msg: 'Wie kann ich den Hook dieser VSL-Seite staerker machen?' },
                    ...base
                ];
            case 'content':
                return [
                    { icon: '💡', label: '10 Ideen', msg: 'Gib mir 10 Content-Ideen fuer diese Woche' },
                    { icon: '📅', label: 'Wochenplan', msg: 'Erstelle mir einen Content-Plan fuer die naechste Woche' },
                    ...base
                ];
            case 'crm':
                return [
                    { icon: '✉️', label: 'Follow-up', msg: 'Schreibe eine Follow-up Nachricht fuer meine Leads' },
                    { icon: '🎯', label: 'Pitch', msg: 'Hilf mir meinen Elevator Pitch zu verbessern' },
                    ...base
                ];
            case 'credits':
                return [
                    { icon: '🧮', label: 'Was kann ich?', msg: 'Was kann ich alles mit meinen Credits machen?' },
                    ...base
                ];
            case 'dashboard':
                return [
                    { icon: '🚀', label: 'Tagesplan', msg: 'Was sollte ich heute als Erstes tun?' },
                    { icon: '💡', label: 'Business-Tipp', msg: 'Gib mir einen konkreten Business-Tipp fuer heute' },
                    ...base
                ];
            default: return base;
        }
    },

    async sendMessage(text) {
        if (!text?.trim() || this.isLoading) return;
        const msgs = document.getElementById('gl-bubble-msgs');
        const input = document.getElementById('gl-bubble-input');
        if (input) input.value = '';
        msgs.innerHTML += `<div class="gl-bmsg gl-bmsg-user">${H.esc(text)}</div>`;
        msgs.innerHTML += `<div class="gl-bmsg gl-bmsg-ai gl-bmsg-typing" id="gl-btyping">●●●</div>`;
        msgs.scrollTop = msgs.scrollHeight;
        this.isLoading = true;

        const ctx = this.getPageContext();
        const body = {
            message: text,
            agent: 'coach',
            context: {
                type: ctx.type,
                page: location.pathname,
                page_title: document.title || '',
                page_content: this.getPageContent() || '',
            }
        };
        // Landing Page: slug mitsenden fuer DB-Anreicherung
        if (ctx.page_slug) body.context.page_slug = ctx.page_slug;

        const res = await API.post('/chat/message', body);

        document.getElementById('gl-btyping')?.remove();
        this.isLoading = false;

        if (res?.message) {
            const html = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : H.esc(res.message);
            msgs.innerHTML += `<div class="gl-bmsg gl-bmsg-ai">${html}</div>`;
        } else {
            msgs.innerHTML += `<div class="gl-bmsg gl-bmsg-ai" style="opacity:.5">Keine Antwort erhalten.</div>`;
        }
        msgs.scrollTop = msgs.scrollHeight;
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
    },

    destroy() {
        document.getElementById('gl-agent-bubble-wrap')?.remove();
        this.initialized = false;
        this.isOpen = false;
    }
};

// Inject auf jeder authentifizierten Seite (nicht admin, nicht immersive)
const _origResolve = Router.resolve.bind(Router);
Router.resolve = async function() {
    await _origResolve();
    const path = location.pathname;
    const isAuth = !!State.token;
    const isAdmin = path.startsWith('/admin') || path.startsWith('/superadmin');
    const isImmersive = document.body.classList.contains('gl-immersive');
    const isPublic = ['/login','/register','/signup','/forgot-password','/reset-password','/guest'].includes(path);
    const isMember = State.user?.role === 'member' || (!isAdmin && isAuth);

    if (isAuth && isMember && !isImmersive && !isPublic && !isAdmin) {
        if (!AgentBubble.initialized) AgentBubble.render();
        else AgentBubble.updateQuickActions();
    } else {
        AgentBubble.destroy();
    }
};
