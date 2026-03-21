/**
 * glulando — Agent Bubble v2.0
 * State Machine, Coach Avatar, 8 Zustaende, 3 UI-Modi
 * Max 300 Zeilen — Chat-Logik in separater Datei
 */

const BubbleAgent = {
    state: 'idle',
    mode: 'feature',
    panelOpen: false,
    initialized: false,
    coach: { name: null, avatar: null, color: null, initials: 'KI' },

    STATES: ['idle','listening','thinking','planning','speaking','acting','success','proactive'],

    /** Set bubble state with animation */
    setState(s) {
        if (!this.STATES.includes(s)) return;
        const circle = document.querySelector('.bubble-circle');
        if (!circle) return;
        this.STATES.forEach(st => circle.classList.remove('bubble-state-' + st));
        circle.classList.add('bubble-state-' + s);
        this.state = s;
    },

    /** Set UI mode: 'home' or 'feature' */
    setMode(m) {
        const wrap = document.getElementById('gl-bubble-wrap');
        if (!wrap) return;
        wrap.classList.remove('mode-home', 'mode-feature');
        wrap.classList.add('mode-' + m);
        this.mode = m;
    },

    /** Load coach config from webapp data */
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

    /** Build avatar HTML */
    avatarHTML(size) {
        const bg = this.coach.color || 'var(--bubble-idle)';
        if (this.coach.avatar) {
            return `<img class="bubble-avatar" src="${H.esc(this.coach.avatar)}" alt="${H.esc(this.coach.name||'Coach')}" style="width:${size}px;height:${size}px" onerror="this.style.display='none';this.nextElementSibling.style.display='flex'"/>` +
                   `<div class="bubble-initials" style="display:none;background:${bg};width:${size}px;height:${size}px">${H.esc(this.coach.initials)}</div>`;
        }
        return `<div class="bubble-initials" style="background:${bg};width:${size}px;height:${size}px">${H.esc(this.coach.initials)}</div>`;
    },

    /** Render the full bubble DOM */
    render() {
        if (document.getElementById('gl-bubble-wrap')) return;
        const coachName = this.coach.name || 'KI-Coach';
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
                        <div class="coach-name">${H.esc(coachName)}</div>
                        <div class="coach-status">Online</div>
                    </div>
                    <button class="bubble-panel-close" id="gl-bubble-close">&times;</button>
                </div>
                <div class="bubble-quick-actions" id="gl-bubble-actions"></div>
                <div class="bubble-messages" id="gl-bubble-msgs">
                    <div class="bubble-msg bubble-msg-ai">Hey! Ich bin ${H.esc(coachName)}. Wie kann ich dir helfen? 😊</div>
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

    /** Update avatar sizes when mode changes */
    updateAvatarSize() {
        const circle = document.getElementById('gl-bubble-circle');
        if (!circle) return;
        const imgs = circle.querySelectorAll('.bubble-avatar');
        const inits = circle.querySelectorAll('.bubble-initials');
        const size = this.mode === 'home' ? 130 : 52;
        imgs.forEach(i => { i.style.width = size+'px'; i.style.height = size+'px'; });
        inits.forEach(i => { i.style.width = size+'px'; i.style.height = size+'px'; });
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

    /** Show badge for proactive messages */
    showBadge(count) {
        const b = document.getElementById('gl-bubble-badge');
        if (!b) return;
        b.textContent = count || '1';
        this.setState('proactive');
    },

    hideBadge() {
        this.setState('idle');
    },

    /** Add message to chat */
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
        return div;
    },

    /** Get page context for the chat API */
    getPageContext() {
        const p = location.pathname;
        if (p.startsWith('/courses/')) return { type:'course', icon:'&#128218;' };
        if (p === '/courses') return { type:'courses', icon:'&#128218;' };
        if (p.startsWith('/webinars/')) return { type:'webinar', icon:'&#127909;' };
        if (p === '/feed') return { type:'community', icon:'&#128101;' };
        if (p === '/credits') return { type:'credits', icon:'&#128142;' };
        if (p.startsWith('/p/')) return { type:'landing_page', icon:'&#128196;', slug: p.replace('/p/','') };
        return { type:'general', icon:'&#128172;' };
    },

    /** Update quick action chips */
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
            { label:'&#128172; Frage stellen', msg:'Ich habe eine Frage' },
            { label:'&#128161; Tipp', msg:'Gib mir einen Tipp fuer heute' }
        ];
        switch(type) {
            case 'course': return [
                { label:'&#10067; Zusammenfassung', msg:'Fasse die aktuelle Lektion zusammen' },
                { label:'&#128221; Aufgabe', msg:'Gib mir eine Aufgabe zu dieser Lektion' }, ...base
            ];
            case 'landing_page': return [
                { label:'&#128269; Analyse', msg:'Analysiere diese Seite' },
                { label:'&#127919; CTA verbessern', msg:'Wie kann ich den CTA verbessern?' }, ...base
            ];
            default: return base;
        }
    },

    /** Send a message */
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
            const body = { message: text, agent:'coach',
                context: { type:ctx.type, page:location.pathname, page_title:document.title } };
            if (ctx.slug) body.context.page_slug = ctx.slug;
            const res = await API.post('/chat/message', body);
            document.getElementById('gl-bubble-typing')?.remove();
            if (res?.message) {
                this.setState('speaking');
                const html = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : H.esc(res.message);
                this.addMessage(html, 'ai');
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

    /** Auto-init on route change */
    async checkRoute() {
        const path = location.pathname;
        const isAuth = !!State.token;
        const isAdmin = path.startsWith('/admin') || path.startsWith('/superadmin');
        const isPublic = ['/login','/register','/signup','/forgot-password','/reset-password','/guest'].includes(path);
        const isMember = State.user?.role === 'member' || (!isAdmin && isAuth);
        const isHidden = ['/dashboard','/onboarding','/chat'].includes(path) || path.startsWith('/spaces');

        if (isAuth && isMember && !isPublic && !isAdmin && !isHidden) {
            if (!this.initialized) {
                await this.loadCoach();
                this.render();
            }
            this.updateQuickActions();
        } else {
            this.destroy();
        }
    }
};

/* Hook into Router */
const _origResolve2 = Router.resolve.bind(Router);
Router.resolve = async function() {
    await _origResolve2();
    BubbleAgent.checkRoute();
};
