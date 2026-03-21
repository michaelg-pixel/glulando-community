/**
 * glulando — Agent Bubble v2.5 — KI-FIRST SHELL
 * v2.5: Home-Mode auf Dashboard (gross, zentriert, Sidebar versteckt)
 * v2.4: Bubble fuer alle Rollen
 * v2.2: Mood visual feedback
 * v2.1: /bubble/message endpoint
 * v2.0: State Machine, Coach Avatar, 8 Zustaende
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

        // Home-Mode: Sidebar + Topbar verstecken, Fullscreen
        if (m === 'home') {
            document.querySelector('.sidebar')?.classList.add('bubble-hidden');
            document.querySelector('.topbar')?.classList.add('bubble-hidden');
            const main = document.querySelector('.main-content');
            if (main) main.classList.add('bubble-fullscreen');
            const content = document.getElementById('page-content');
            if (content) content.classList.add('bubble-home-bg');
        } else {
            document.querySelector('.sidebar')?.classList.remove('bubble-hidden');
            document.querySelector('.topbar')?.classList.remove('bubble-hidden');
            const main = document.querySelector('.main-content');
            if (main) main.classList.remove('bubble-fullscreen');
            const content = document.getElementById('page-content');
            if (content) content.classList.remove('bubble-home-bg');
        }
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
            return '<img class="bubble-avatar" src="' + H.esc(this.coach.avatar) + '" alt="' + H.esc(this.coach.name||'Coach') + '" style="width:' + size + 'px;height:' + size + 'px" onerror="this.style.display=\'none\';this.nextElementSibling.style.display=\'flex\'"/>' +
                   '<div class="bubble-initials" style="display:none;background:' + bg + ';width:' + size + 'px;height:' + size + 'px">' + H.esc(this.coach.initials) + '</div>';
        }
        return '<div class="bubble-initials" style="background:' + bg + ';width:' + size + 'px;height:' + size + 'px">' + H.esc(this.coach.initials) + '</div>';
    },

    render() {
        if (document.getElementById('gl-bubble-wrap')) return;
        var cn = this.coach.name || 'KI-Coach';
        var hasSR = 'SpeechRecognition' in window || 'webkitSpeechRecognition' in window;
        var wrap = document.createElement('div');
        wrap.id = 'gl-bubble-wrap';
        wrap.className = 'mode-feature';
        wrap.innerHTML =
            '<div class="bubble-circle bubble-state-idle" id="gl-bubble-circle">' +
                this.avatarHTML(52) +
                '<div class="bubble-ring bubble-ring-1"></div>' +
                '<div class="bubble-ring bubble-ring-2"></div>' +
                '<div class="bubble-ring bubble-ring-3"></div>' +
                '<div class="bubble-badge" id="gl-bubble-badge">1</div>' +
            '</div>' +
            '<div class="bubble-greeting" id="gl-bubble-greeting"></div>' +
            '<div class="bubble-chips" id="gl-bubble-chips"></div>' +
            '<div class="bubble-panel" id="gl-bubble-panel">' +
                '<div class="bubble-panel-header">' +
                    (this.coach.avatar ? '<img src="' + H.esc(this.coach.avatar) + '" alt="" onerror="this.style.display=\'none\'"/>' : '') +
                    '<div><div class="coach-name">' + H.esc(cn) + '</div><div class="coach-status">Online</div></div>' +
                    '<button class="bubble-panel-close" id="gl-bubble-close">&times;</button>' +
                '</div>' +
                '<div class="bubble-quick-actions" id="gl-bubble-actions"></div>' +
                '<div class="bubble-messages" id="gl-bubble-msgs">' +
                    '<div class="bubble-msg bubble-msg-ai">Hey! Ich bin ' + H.esc(cn) + '. Wie kann ich dir helfen?</div>' +
                '</div>' +
                '<div class="bubble-input-row">' +
                    '<input id="gl-bubble-input" placeholder="Frag mich was..." autocomplete="off"/>' +
                    (hasSR ? '<button class="bubble-mic-btn" id="gl-bubble-mic" title="Spracheingabe">&#127908;</button>' : '') +
                    '<button class="bubble-send-btn" id="gl-bubble-send">&#10148;</button>' +
                '</div>' +
            '</div>';
        document.body.appendChild(wrap);
        if (this.coach.color) wrap.style.setProperty('--bubble-color', this.coach.color);
        this.bindEvents();
        this.initialized = true;
    },

    togglePanel() {
        this.panelOpen = !this.panelOpen;
        var panel = document.getElementById('gl-bubble-panel');
        if (this.panelOpen) {
            panel?.classList.add('open');
            document.getElementById('gl-bubble-input')?.focus();
            this.updateQuickActions();
            var msgs = document.getElementById('gl-bubble-msgs');
            if (msgs) msgs.scrollTop = msgs.scrollHeight;
        } else {
            panel?.classList.remove('open');
        }
    },

    showBadge(count) {
        var b = document.getElementById('gl-bubble-badge');
        if (!b) return;
        b.textContent = count || '1';
        this.setState('proactive');
    },

    addMessage(html, type) {
        var msgs = document.getElementById('gl-bubble-msgs');
        if (!msgs) return;
        var div = document.createElement('div');
        div.className = 'bubble-msg bubble-msg-' + type;
        div.innerHTML = html;
        msgs.appendChild(div);
        msgs.scrollTop = msgs.scrollHeight;
        return div;
    },

    showTyping() {
        var div = this.addMessage('<span class="bubble-typing"><span></span><span></span><span></span></span>', 'ai');
        if (div) div.id = 'gl-bubble-typing';
    },

    isHomePage() {
        var p = location.pathname;
        return p === '/dashboard' || p === '/admin' || p === '/superadmin';
    },

    getPageContext() {
        var p = location.pathname;
        if (this.isHomePage()) return { type:'dashboard' };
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
        var MAX = 3000, parts = [], seen = new Set();
        var add = function(t, max) {
            var c = (t||'').replace(/\s+/g,' ').trim();
            if (c.length < 5 || seen.has(c)) return;
            seen.add(c); parts.push(c.substring(0, max || 300));
        };
        var title = document.querySelector('h1,.hero-title,.page-title');
        if (title && !title.closest('#gl-bubble-wrap')) add('TITEL: ' + title.textContent, 200);
        document.querySelectorAll('h2,h3').forEach(function(h) {
            if (!h.closest('#gl-bubble-wrap')) add(h.tagName + ': ' + h.textContent, 200);
        });
        document.querySelectorAll('p,.text-content,.description').forEach(function(el) {
            if (!el.closest('#gl-bubble-wrap') && !el.closest('nav,footer'))
                add(el.textContent, 300);
        });
        var result = parts.join('\n');
        return result.length > MAX ? result.substring(0, MAX) : (result || null);
    },

    updateQuickActions() {
        var el = document.getElementById('gl-bubble-actions');
        if (!el) return;
        var ctx = this.getPageContext();
        var actions = this.actionsFor(ctx.type);
        el.innerHTML = actions.map(function(a) {
            return '<button class="bubble-quick-btn" data-msg="' + H.esc(a.msg) + '">' + a.label + '</button>';
        }).join('');
    },

    updateGreeting() {
        var el = document.getElementById('gl-bubble-greeting');
        if (!el) return;
        if (this.mode !== 'home') { el.innerHTML = ''; return; }
        var name = H.userName(State.user) || '';
        var hour = new Date().getHours();
        var greet = hour < 12 ? 'Guten Morgen' : hour < 18 ? 'Hallo' : 'Guten Abend';
        var cn = this.coach.name || 'KI-Coach';
        el.innerHTML = '<div class="bubble-home-greeting">' + greet + (name ? ', ' + H.esc(name) : '') + '!</div>' +
                        '<div class="bubble-home-sub">Ich bin ' + H.esc(cn) + '. Was moechtest du tun?</div>';
    },

    actionsFor(type) {
        var base = [
            { label:'&#128172; Frage', msg:'Ich habe eine Frage' },
            { label:'&#128161; Tipp', msg:'Gib mir einen Tipp fuer heute' }
        ];
        switch(type) {
            case 'dashboard': return [
                { label:'&#127919; Heute', msg:'Was sollte ich heute als erstes machen?' },
                { label:'&#128200; Fortschritt', msg:'Wie ist mein aktueller Fortschritt?' },
                { label:'&#128218; Kurse', msg:'Zeig mir meine Kurse' },
                { label:'&#128172; Community', msg:'Oeffne die Community' }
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
        var input = document.getElementById('gl-bubble-input');
        if (input) input.value = '';

        // Panel oeffnen wenn im Home-Mode und geschlossen
        if (this.mode === 'home' && !this.panelOpen) this.togglePanel();

        this.addMessage(H.esc(text), 'user');
        this.showTyping();
        this.setState('thinking');
        this._sending = true;

        try {
            var ctx = this.getPageContext();
            var body = {
                message: text,
                context: { type: ctx.type, page: location.pathname, page_title: document.title, page_content: this.getPageContent() || '' }
            };
            if (ctx.slug) body.context.page_slug = ctx.slug;

            var res = await API.post('/bubble/message', body);
            document.getElementById('gl-bubble-typing')?.remove();

            if (res?.message) {
                this.setState('speaking');
                var html = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : H.esc(res.message);
                this.addMessage(html, 'ai');
                if (res.mood && typeof BubbleMood !== 'undefined') BubbleMood.show(res.mood);
                setTimeout(function() { BubbleAgent.setState('idle'); }, 2000);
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
        var self = this;
        document.getElementById('gl-bubble-circle')?.addEventListener('click', function() { self.togglePanel(); });
        document.getElementById('gl-bubble-close')?.addEventListener('click', function() { self.togglePanel(); });
        document.getElementById('gl-bubble-send')?.addEventListener('click', function() {
            self.send(document.getElementById('gl-bubble-input')?.value);
        });
        document.getElementById('gl-bubble-input')?.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') self.send(e.target.value);
        });
        document.getElementById('gl-bubble-actions')?.addEventListener('click', function(e) {
            var btn = e.target.closest('.bubble-quick-btn');
            if (btn) self.send(btn.dataset.msg);
        });
        document.getElementById('gl-bubble-mic')?.addEventListener('click', function() { BubbleVoice?.toggle?.(); });
    },

    destroy() {
        BubbleVoice?.stop?.();
        this.setMode('feature'); // Sidebar wiederherstellen
        document.getElementById('gl-bubble-wrap')?.remove();
        this.initialized = false;
        this.panelOpen = false;
        this.state = 'idle';
    },

    async checkRoute() {
        var path = location.pathname;
        var isAuth = !!State.token;
        var isPublic = ['/login','/register','/signup','/forgot-password','/reset-password','/guest'].includes(path);
        var isHidden = ['/onboarding','/chat'].includes(path) || path.startsWith('/spaces');

        if (isAuth && !isPublic && !isHidden) {
            if (!this.initialized) { await this.loadCoach(); this.render(); }
            // Home-Mode auf Dashboard-Seiten
            if (this.isHomePage()) {
                this.setMode('home');
                this.updateGreeting();
                // Dashboard-Content durch leeren Hintergrund ersetzen
                var content = document.getElementById('page-content');
                if (content && !content.querySelector('#gl-bubble-wrap')) {
                    content.innerHTML = '';
                }
            } else {
                this.setMode('feature');
            }
            this.updateQuickActions();
        } else { this.destroy(); }
    }
};

// Inject Home-Mode Styles
(function() {
    var s = document.createElement('style');
    s.id = 'bubble-home-css';
    s.textContent =
        '.bubble-hidden{display:none!important}' +
        '.bubble-fullscreen{margin:0!important;padding:0!important;max-width:100%!important}' +
        '.bubble-home-bg{display:flex;align-items:center;justify-content:center;min-height:100vh;min-height:100dvh;background:var(--bg-primary,#0F172A);}' +
        '.bubble-home-greeting{font-size:28px;font-weight:700;color:var(--text-primary,#F1F5F9);text-align:center;margin-top:24px;}' +
        '.bubble-home-sub{font-size:15px;color:var(--text-muted,#64748B);text-align:center;margin-top:6px;}' +
        '#gl-bubble-greeting{text-align:center;pointer-events:none;}' +
        '.mode-home #gl-bubble-greeting{display:block;}' +
        '.mode-feature #gl-bubble-greeting{display:none;}' +
        '.mode-home .bubble-circle{width:130px!important;height:130px!important;}' +
        '.mode-home .bubble-initials{font-size:36px!important;}' +
        '.mode-home .bubble-avatar{width:130px!important;height:130px!important;}' +
        '.mode-home .bubble-panel{bottom:auto!important;right:auto!important;left:50%!important;top:50%!important;transform:translate(-50%,-30%) scale(.95)!important;width:400px;max-height:500px;}' +
        '.mode-home .bubble-panel.open{transform:translate(-50%,-30%) scale(1)!important;}' +
        '@media(max-width:768px){' +
            '.mode-home .bubble-circle{width:110px!important;height:110px!important;}' +
            '.mode-home .bubble-initials{font-size:30px!important;}' +
            '.mode-home .bubble-avatar{width:110px!important;height:110px!important;}' +
            '.mode-home .bubble-panel{width:calc(100vw - 32px)!important;transform:translate(-50%,-20%) scale(.95)!important;}' +
            '.mode-home .bubble-panel.open{transform:translate(-50%,-20%) scale(1)!important;}' +
            '.bubble-home-greeting{font-size:22px;}' +
        '}';
    document.head.appendChild(s);
})();

var _origResolve2 = Router.resolve.bind(Router);
Router.resolve = async function() { await _origResolve2(); BubbleAgent.checkRoute(); };
