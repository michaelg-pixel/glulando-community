/**
 * glulando — Floating Agent Bubble v1.2
 * v1.2: Improved scraper — detects Page Builder HTML (sections, inline styles, a-tags)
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
     * v1.2: Scrapes Page Builder output + classic pages
     * Builder renders sections > divs with inline styles, no CSS classes
     * Strategy: walk #lp-wrap sections first, then fallback to generic selectors
     */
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

        // Page title
        const title = document.querySelector('h1, .hero-title, .page-title, [data-title]');
        if (title) add('TITEL: ', title.textContent, 200);

        const meta = document.querySelector('meta[name="description"]');
        if (meta?.content) add('META: ', meta.content, 300);

        // === Page Builder content (#lp-wrap or #lp-body) ===
        const lpWrap = document.getElementById('lp-wrap') || document.getElementById('lp-body');
        if (lpWrap) {
            // Walk all sections in order
            lpWrap.querySelectorAll('section').forEach((sec, si) => {
                add('SEKTION ' + (si + 1) + ': ', '', 0);

                // Headlines
                sec.querySelectorAll('h1, h2, h3, h4').forEach(h => {
                    add(h.tagName + ': ', h.textContent, 200);
                });

                // Text divs — builder renders text as <div style="...">content</div>
                // Pick divs that have text content but aren't layout containers
                sec.querySelectorAll('div').forEach(d => {
                    if (d.closest('#gl-agent-bubble-wrap')) return;
                    // Skip layout containers (have many child elements)
                    if (d.children.length > 3) return;
                    // Skip if it just contains other block elements
                    if (d.querySelector('h1,h2,h3,h4,section,ul,ol,details,iframe')) return;
                    const txt = d.textContent?.trim();
                    if (!txt || txt.length < 10) return;
                    // Check it has direct text or inline children (span, strong, em)
                    const directText = Array.from(d.childNodes)
                        .filter(n => n.nodeType === 3 || ['SPAN','STRONG','EM','B','I','A','BR'].includes(n.nodeName))
                        .map(n => n.textContent?.trim()).join(' ').trim();
                    if (directText.length > 8) add('TEXT: ', directText, 300);
                });

                // Lists (ul, ol)
                sec.querySelectorAll('ul, ol').forEach(list => {
                    const items = Array.from(list.querySelectorAll('li'))
                        .map(li => li.textContent?.trim().replace(/\s+/g, ' '))
                        .filter(t => t && t.length > 2);
                    if (items.length) add('LISTE: ', items.join(' | '), 400);
                });

                // FAQ (details/summary)
                sec.querySelectorAll('details').forEach(d => {
                    const q = d.querySelector('summary')?.textContent?.trim();
                    const a = Array.from(d.children).filter(c => c.tagName !== 'SUMMARY').map(c => c.textContent?.trim()).join(' ');
                    if (q) add('FAQ: ', q + ' → ' + (a || '').substring(0, 150), 300);
                });

                // Buttons / CTAs — builder renders as <a style="...display:inline-block...">
                sec.querySelectorAll('a, button').forEach(el => {
                    if (el.closest('#gl-agent-bubble-wrap')) return;
                    const txt = el.textContent?.trim();
                    const style = el.getAttribute('style') || '';
                    const isBtn = el.tagName === 'BUTTON'
                        || style.includes('inline-block')
                        || style.includes('border-radius')
                        || el.classList.contains('btn');
                    if (isBtn && txt && txt.length > 1 && txt.length < 100) {
                        add('BUTTON: ', txt, 100);
                    }
                });

                // Testimonials — builder renders as div with italic quote
                sec.querySelectorAll('div').forEach(d => {
                    const italic = d.querySelector('p[style*="italic"], span[style*="italic"]');
                    const author = d.querySelector('div[style*="font-weight:600"], div[style*="font-weight: 600"]');
                    if (italic && author) {
                        add('BEWERTUNG: ', italic.textContent?.trim() + ' — ' + author.textContent?.trim(), 250);
                    }
                });

                // Price — detect by font-size:36px or large bold numbers with €/$
                sec.querySelectorAll('div').forEach(d => {
                    const style = d.getAttribute('style') || '';
                    const txt = d.textContent?.trim() || '';
                    if ((style.includes('font-size:36') || style.includes('font-size: 36')) && /[\d€$]/.test(txt)) {
                        add('PREIS: ', txt, 150);
                    }
                });
            });
        }

        // === Fallback: generic selectors for non-builder pages ===
        if (!lpWrap || parts.length < 3) {
            document.querySelectorAll('h1, h2, h3').forEach(el => {
                if (el.closest('#gl-agent-bubble-wrap')) return;
                add(el.tagName + ': ', el.textContent, 200);
            });
            document.querySelectorAll('p, .text-content, .description').forEach(el => {
                if (el.closest('#gl-agent-bubble-wrap')) return;
                add('', el.textContent, 300);
            });
            document.querySelectorAll('.price-box, .testimonial, .faq-item').forEach(el => {
                if (el.closest('#gl-agent-bubble-wrap')) return;
                add('INHALT: ', el.textContent, 300);
            });
        }

        // Images with alt
        document.querySelectorAll('img[alt]').forEach(el => {
            if (el.closest('#gl-agent-bubble-wrap')) return;
            if (el.alt?.trim().length > 3) add('BILD: ', el.alt, 100);
        });

        let result = parts.filter(p => p.length > 0).join('\n');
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
