/**
 * glulando — Agent Bubble v2.4
 * v2.4: Bubble fuer ALLE Rollen sichtbar (Admin, Member, SuperAdmin)
 * v2.3: + Bubble auf /dashboard sichtbar, Dashboard Quick Actions
 * v2.2: + Mood visual feedback (BubbleMood.show)
 * v2.1: /bubble/message (Coach-Persona + RAG), page_content scraping
 * v2.0: State Machine, Coach Avatar, 8 Zustaende, 3 UI-Modi
 */

const BubbleAgent = {
    state: 'idle',
    mode: 'feature',
    panelOpen: false,
    initialized: false,
    coach: { name: null, avatar: null, color: null, initials: 'KI' },

    STATES: ['idle','listening','thinking','planning','speaking','acting','success','proactive'],

    setState(s) {
        if (!this.STATES.includes(s)) return;
        const circle = document.querySelector('.bubble-circle');
        if (!circle) return;
        this.STATES.forEach(st => circle.classList.remove('bubble-state-' + st));
        circle.classList.add('bubble-state-' + s);
        this.state = s;
    },

    setMode(m) {
        const wrap = document.getElementById('gl-bubble-wrap');
        if (!wrap) return;
        wrap.classList.remove('mode-home', 'mode-feature');
        wrap.classList.add('mode-' + m);
        this.mode = m;
    },

    async loadCoach() {
        try {
            const r = await API.get('/bubble/config');
            if (r?.coach_name) this.coach.name = r.coach_name;
            if (r?.avatar_url) this.coach.avatar = r.avatar_url;
            if (r?.primary_color) this.coach.color = r.primary_color;
            if (this.coach.name) {
                const parts = this.coach.name.trim().split(/\s+/);
                this.coach.initials = parts.length > 1
                    ? (parts[0][0] + parts[parts.length-1][0]).toUpperCase()
                    : parts[0].substring(0,2).toUpperCase();
            }
        } catch(_) {}
    },

    avatarHTML(size) {
        const bg = this.coach.color || 'var(--bubble-idle)';
        if (this.coach.avatar) {
            return `<img class="bubble-avatar" src="${H.esc(this.coach.avatar)}" alt="${H.esc(this.coach.name||'Coach')}" style="width:${size}px;height:${size}px" onerror="this.style.display='none';this.nextElementSibling.style.display='flex'"/>` +
                   `<div class="bubble-initials" style="display:none;background:${bg};width:${size}px;height:${size}px">${H.esc(this.coach.initials)}</div>`;
        }
        return `<div class="bubble-initials" style="background:${bg};width:${size}px;height:${size}px">${H.esc(this.coach.initials)}</div>`;
    },

    render() {
        if (document.getElementById('gl-bubble-wrap')) return;
        const cn = this.coach.name || 'KI-Coach';
        const hasSR = 'SpeechRecognition' in window || 'webkitSpeechRecognition' in window;
        const wrap = document.createElement('div');
        wrap.id = 'gl-bubble-wrap';
        wrap.className = 'mode-feature';
        wrap.innerHTML = `
            <div class="bubble-circle bubble-state-idle" id="gl-bubble-circle">
                ${this.avatarHTML(52)}
                <div class="bubble-ring bubble-ring-1"></div>
                <div class="bubble-ring bubble-ring-2"></div>
                <div class="bubble-ring bubble-ring-3"></div>
                <div class="bubble-badge" id="gl-bubble-badge">1</div>
            </div>
            <div class="bubble-chips" id="gl-bubble-chips"></div>
            <div class="bubble-panel" id="gl-bubble-panel">
                <div class="bubble-panel-header">
                    ${this.coach.avatar ? `<img src="${H.esc(this.coach.avatar)}" alt="" onerror="this.style.display='none'"/>` : ''}
                    <div>
                        <div class="coach-name">${H.esc(cn)}</div>
                        <div class="coach-status">Online</div>
                    </div>
                    <button class="bubble-panel-close" id="gl-bubble-close">&times;</button>
                </div>
                <div class="bubble-quick-actions" id="gl-bubble-actions"></div>
                <div class="bubble-messages" id="gl-bubble-msgs">
                    <div class="bubble-msg bubble-msg-ai">Hey! Ich bin ${H.esc(cn)}. Wie kann ich dir helfen?</div>
                </div>
                <div class="bubble-input-row">
                    <input id="gl-bubble-input" placeholder="Frag mich was..." autocomplete="off"/>
                    ${hasSR ? '<button class="bubble-mic-btn" id="gl-bubble-mic" title="Spracheingabe">&#127908;</button>' : ''}
                    <button class="bubble-send-btn" id="gl-bubble-send">&#10148;</button>
                </div>
            </div>`;
        document.body.appendChild(wrap);
        if (this.coach.color) wrap.style.setProperty('--bubble-color', this.coach.color);
        this.bindEvents();
        this.initialized = true;
    },

    togglePanel() {
        this.panelOpen = !this.panelOpen;
        const panel = document.getElementById('gl-bubble-panel');
        if (this.panelOpen) {
            panel?.classList.add('open');
            document.getElementById('gl-bubble-input')?.focus();
            this.updateQuickActions();
            const msgs = document.getElementById('gl-bubble-msgs');
            if (msgs) msgs.scrollTop = msgs.scrollHeight;
        } else {
            panel?.classList.remove('open');
        }
    },

    showBadge(count) {
        const b = document.getElementById('gl-bubble-badge');
        if (!b) return;
        b.textContent = count || '1';
        this.setState('proactive');
    },

    addMessage(html, type) {
        const msgs = document.getElementById('gl-bubble-msgs');
        if (!msgs) return;
        const div = document.createElement('div');
        div.className = `bubble-msg bubble-msg-${type}`;
        div.innerHTML = html;
        msgs.appendChild(div);
        msgs.scrollTop = msgs.scrollHeight;
        return div;
    },

    showTyping() {
        const div = this.addMessage('<span class="bubble-typing"><span></span><span></span><span></span></span>', 'ai');
        if (div) div.id = 'gl-bubble-typing';
    },

    getPageContext() {
        const p = location.pathname;
        if (p === '/dashboard' || p === '/admin') return { type:'dashboard' };
        if (p.startsWith('/courses/')) return { type:'course' };
        if (p === '/courses' || p === '/admin/courses') return { type:'courses' };
        if (p.startsWith('/webinars/')) return { type:'webinar' };
        if (p === '/feed') return { type:'community' };
        if (p === '/credits' || p === '/admin/credits') return { type:'credits' };
        if (p.startsWith('/p/')) return { type:'landing_page', slug: p.replace('/p/','') };
        if (p.startsWith('/admin')) return { type:'admin' };
        return { type:'general' };
    },

    getPageContent() {
        const MAX = 3000, parts = [], seen = new Set();
        const add = (t, max) => {
            const c = (t||'').replace(/\s+/g,' ').trim();
            if (c.length < 5 || seen.has(c)) return;
            seen.add(c); parts.push(c.substring(0, max || 300));
        };
        const title = document.querySelector('h1,.hero-title,.page-title');
        if (title && !title.closest('#gl-bubble-wrap')) add('TITEL: ' + title.textContent, 200);
        document.querySelectorAll('h2,h3').forEach(h => {
            if (!h.closest('#gl-bubble-wrap')) add(h.tagName + ': ' + h.textContent, 200);
        });
        document.querySelectorAll('p,.text-content,.description').forEach(el => {
            if (!el.closest('#gl-bubble-wrap') && !el.closest('nav,footer'))
                add(el.textContent, 300);
        });
        let result = parts.join('\n');
        return result.length > MAX ? result.substring(0, MAX) : (result || null);
    },

    updateQuickActions() {
        const el = document.getElementById('gl-bubble-actions');
        if (!el) return;
        const ctx = this.getPageContext();
        const actions = this.actionsFor(ctx.type);
        el.innerHTML = actions.map(a =>
            `<button class="bubble-quick-btn" data-msg="${H.esc(a.msg)}">${a.label}</button>`
        ).join('');
    },

    actionsFor(type) {
        const base = [
            { label:'&#128172; Frage', msg:'Ich habe eine Frage' },
            { label:'&#128161; Tipp', msg:'Gib mir einen Tipp fuer heute' }
        ];
        switch(type) {
            case 'dashboard': return [
                { label:'&#127919; Heute', msg:'Was sollte ich heute als erstes machen?' },
                { label:'&#128200; Fortschritt', msg:'Wie ist mein aktueller Fortschritt?' },
                ...base
            ];
            case 'admin': return [
                { label:'&#128202; Analyse', msg:'Analysiere meine Community-Statistiken' },
                { label:'&#128161; Strategie', msg:'Gib mir eine Strategie fuer mehr Engagement' },
                ...base
            ];
            case 'course': return [
                { label:'&#10067; Zusammenfassung', msg:'Fasse die aktuelle Lektion zusammen' },
                { label:'&#128221; Aufgabe', msg:'Gib mir eine Aufgabe zu dieser Lektion' }, ...base
            ];
            case 'landing_page': return [
                { label:'&#128269; Analyse', msg:'Analysiere diese Seite' },
                { label:'&#127919; CTA', msg:'Wie kann ich den CTA verbessern?' }, ...base
            ];
            case 'community': return [
                { label:'&#128172; Post-Idee', msg:'Hilf mir einen Community-Post zu schreiben' }, ...base
            ];
            default: return base;
        }
    },

    async send(text) {
        if (!text?.trim() || this._sending) return;
        const input = document.getElementById('gl-bubble-input');
        if (input) input.value = '';
        this.addMessage(H.esc(text), 'user');
        this.showTyping();
        this.setState('thinking');
        this._sending = true;

        try {
            const ctx = this.getPageContext();
            const body = {
                message: text,
                context: { type: ctx.type, page: location.pathname, page_title: document.title, page_content: this.getPageContent() || '' }
            };
            if (ctx.slug) body.context.page_slug = ctx.slug;

            const res = await API.post('/bubble/message', body);
            document.getElementById('gl-bubble-typing')?.remove();

            if (res?.message) {
                this.setState('speaking');
                const html = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : H.esc(res.message);
                this.addMessage(html, 'ai');
                if (res.mood && typeof BubbleMood !== 'undefined') BubbleMood.show(res.mood);
                setTimeout(() => this.setState('idle'), 2000);
            } else {
                this.addMessage('<span style="opacity:.5">Keine Antwort erhalten.</span>', 'ai');
                this.setState('idle');
            }
        } catch(e) {
            document.getElementById('gl-bubble-typing')?.remove();
            this.addMessage('<span style="opacity:.5">Fehler beim Senden.</span>', 'ai');
            this.setState('idle');
        }
        this._sending = false;
    },

    bindEvents() {
        document.getElementById('gl-bubble-circle')?.addEventListener('click', () => this.togglePanel());
        document.getElementById('gl-bubble-close')?.addEventListener('click', () => this.togglePanel());
        document.getElementById('gl-bubble-send')?.addEventListener('click', () =>
            this.send(document.getElementById('gl-bubble-input')?.value));
        document.getElementById('gl-bubble-input')?.addEventListener('keydown', e => {
            if (e.key === 'Enter') this.send(e.target.value);
        });
        document.getElementById('gl-bubble-actions')?.addEventListener('click', e => {
            const btn = e.target.closest('.bubble-quick-btn');
            if (btn) this.send(btn.dataset.msg);
        });
        document.getElementById('gl-bubble-mic')?.addEventListener('click', () => BubbleVoice?.toggle?.());
    },

    destroy() {
        BubbleVoice?.stop?.();
        document.getElementById('gl-bubble-wrap')?.remove();
        this.initialized = false;
        this.panelOpen = false;
        this.state = 'idle';
    },

    async checkRoute() {
        const path = location.pathname;
        const isAuth = !!State.token;
        const isPublic = ['/login','/register','/signup','/forgot-password','/reset-password','/guest'].includes(path);
        const isHidden = ['/onboarding','/chat'].includes(path) || path.startsWith('/spaces');

        if (isAuth && !isPublic && !isHidden) {
            if (!this.initialized) { await this.loadCoach(); this.render(); }
            this.updateQuickActions();
        } else { this.destroy(); }
    }
};

const _origResolve2 = Router.resolve.bind(Router);
Router.resolve = async function() { await _origResolve2(); BubbleAgent.checkRoute(); };
