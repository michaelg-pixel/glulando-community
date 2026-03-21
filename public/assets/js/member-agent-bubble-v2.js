/**
 * glulando — Agent Bubble v3.0 — KI-FIRST SHELL (wave-bubble-v2 Design)
 * v3.0: Home-Mode = Fullpage (Bubble + Greeting + Chips + Input inline)
 *       Feature-Mode = kleine Bubble bottom-right mit Panel
 */

const BubbleAgent = {
    state: 'idle',
    mode: 'feature',
    panelOpen: false,
    initialized: false,
    _sending: false,
    coach: { name: null, avatar: null, color: null, initials: 'KI' },
    STATES: ['idle','listening','thinking','planning','speaking','acting','success','proactive'],

    setState(s) {
        if (!this.STATES.includes(s)) return;
        document.querySelectorAll('.ba-circle').forEach(function(c) {
            BubbleAgent.STATES.forEach(function(st) { c.classList.remove('ba-s-' + st); });
            c.classList.add('ba-s-' + s);
        });
        this.state = s;
    },

    async loadCoach() {
        try {
            var r = await API.get('/bubble/config');
            if (r?.coach_name) this.coach.name = r.coach_name;
            if (r?.avatar_url) this.coach.avatar = r.avatar_url;
            if (r?.primary_color) this.coach.color = r.primary_color;
            if (this.coach.name) {
                var parts = this.coach.name.trim().split(/\s+/);
                this.coach.initials = parts.length > 1
                    ? (parts[0][0] + parts[parts.length-1][0]).toUpperCase()
                    : parts[0].substring(0,2).toUpperCase();
            }
        } catch(_) {}
    },

    avatarInner(size) {
        var bg = this.coach.color || '#4f7cff';
        if (this.coach.avatar) {
            return '<img src="' + H.esc(this.coach.avatar) + '" style="width:100%;height:100%;object-fit:cover;border-radius:50%" onerror="this.style.display=\'none\';this.nextElementSibling.style.display=\'flex\'"/>' +
                   '<div class="ba-initials" style="display:none;background:' + bg + '">' + H.esc(this.coach.initials) + '</div>';
        }
        return '<div class="ba-initials" style="background:' + bg + '">' + H.esc(this.coach.initials) + '</div>';
    },

    isHomePage() {
        var p = location.pathname;
        return p === '/dashboard' || p === '/admin' || p === '/superadmin';
    },

    // ===================== HOME MODE =====================
    renderHome() {
        var content = document.getElementById('page-content');
        if (!content) return;
        // Sidebar + Topbar verstecken
        document.querySelector('.sidebar')?.classList.add('ba-hide');
        document.querySelector('.topbar')?.classList.add('ba-hide');
        var main = document.querySelector('.main-content');
        if (main) main.classList.add('ba-fullscreen');

        var cn = this.coach.name || 'KI-Coach';
        var name = H.userName(State.user) || '';
        var hour = new Date().getHours();
        var greet = hour < 12 ? 'Guten Morgen' : hour < 18 ? 'Hallo' : 'Guten Abend';
        var hasSR = 'SpeechRecognition' in window || 'webkitSpeechRecognition' in window;

        content.innerHTML =
            '<div class="ba-home">' +
                '<div class="ba-circle ba-circle-home ba-s-idle" id="ba-home-circle">' +
                    '<div class="ba-wave"></div><div class="ba-wave"></div><div class="ba-wave"></div>' +
                    '<div class="ba-inner">' + this.avatarInner(150) + '</div>' +
                '</div>' +
                '<div class="ba-greet">' + greet + (name ? ', ' + H.esc(name) : '') + '!</div>' +
                '<div class="ba-sub">Ich bin ' + H.esc(cn) + '. Was moechtest du tun?</div>' +
                '<div class="ba-chips" id="ba-home-chips"></div>' +
                '<div id="ba-home-messages"></div>' +
                '<div class="ba-input-bar">' +
                    '<input id="ba-home-input" placeholder="Was soll ich tun?" autocomplete="off"/>' +
                    (hasSR ? '<button class="ba-mic" id="ba-home-mic">&#127908;</button>' : '') +
                    '<button class="ba-send" id="ba-home-send">&#10148;</button>' +
                '</div>' +
            '</div>';

        this.renderHomeChips();
        this.bindHomeEvents();
        this.mode = 'home';
        if (this.coach.color) {
            content.querySelector('.ba-home')?.style.setProperty('--ba-color', this.coach.color);
        }
    },

    renderHomeChips() {
        var el = document.getElementById('ba-home-chips');
        if (!el) return;
        var chips = [
            { icon:'&#128218;', label:'Kurse', msg:'Zeig mir meine Kurse' },
            { icon:'&#128101;', label:'Community', msg:'Oeffne die Community' },
            { icon:'&#128200;', label:'Fortschritt', msg:'Wie ist mein Fortschritt?' },
            { icon:'&#128161;', label:'Tipp', msg:'Gib mir einen Tipp fuer heute' }
        ];
        var role = State.user?.role;
        if (role === 'admin' || role === 'superadmin') {
            chips = [
                { icon:'&#128202;', label:'Analytics', msg:'Analysiere meine Community-Statistiken' },
                { icon:'&#128101;', label:'Members', msg:'Zeig mir meine Mitglieder' },
                { icon:'&#128218;', label:'Kurse', msg:'Zeig mir meine Kurse' },
                { icon:'&#128161;', label:'Strategie', msg:'Gib mir eine Strategie fuer mehr Engagement' }
            ];
        }
        el.innerHTML = chips.map(function(c) {
            return '<button class="ba-chip" data-msg="' + H.esc(c.msg) + '">' + c.icon + ' ' + c.label + '</button>';
        }).join('');
    },

    bindHomeEvents() {
        var self = this;
        document.getElementById('ba-home-send')?.addEventListener('click', function() {
            self.sendHome(document.getElementById('ba-home-input')?.value);
        });
        document.getElementById('ba-home-input')?.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') self.sendHome(e.target.value);
        });
        document.getElementById('ba-home-chips')?.addEventListener('click', function(e) {
            var btn = e.target.closest('.ba-chip');
            if (btn) self.sendHome(btn.dataset.msg);
        });
        document.getElementById('ba-home-mic')?.addEventListener('click', function() {
            if (typeof BubbleVoice !== 'undefined') BubbleVoice.toggle();
        });
    },

    async sendHome(text) {
        if (!text?.trim() || this._sending) return;
        var input = document.getElementById('ba-home-input');
        if (input) input.value = '';
        var msgs = document.getElementById('ba-home-messages');
        if (msgs) msgs.innerHTML += '<div class="ba-msg ba-msg-user">' + H.esc(text) + '</div>';
        // Typing indicator
        if (msgs) msgs.innerHTML += '<div class="ba-msg ba-msg-ai ba-typing" id="ba-typing"><span></span><span></span><span></span></div>';
        msgs?.scrollIntoView({ behavior:'smooth', block:'end' });
        this.setState('thinking');
        this._sending = true;

        try {
            var res = await API.post('/bubble/message', {
                message: text,
                context: { type:'dashboard', page: location.pathname, page_title: document.title, page_content: '' }
            });
            document.getElementById('ba-typing')?.remove();
            if (res?.message) {
                this.setState('speaking');
                var html = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : H.esc(res.message);
                if (msgs) msgs.innerHTML += '<div class="ba-msg ba-msg-ai">' + html + '</div>';
                if (res.mood && typeof BubbleMood !== 'undefined') BubbleMood.show(res.mood);
                setTimeout(function() { BubbleAgent.setState('idle'); }, 2000);
            } else {
                if (msgs) msgs.innerHTML += '<div class="ba-msg ba-msg-ai" style="opacity:.5">Keine Antwort erhalten.</div>';
                this.setState('idle');
            }
        } catch(e) {
            document.getElementById('ba-typing')?.remove();
            if (msgs) msgs.innerHTML += '<div class="ba-msg ba-msg-ai" style="opacity:.5">Fehler beim Senden.</div>';
            this.setState('idle');
        }
        this._sending = false;
        msgs?.scrollIntoView({ behavior:'smooth', block:'end' });
    },

    // ===================== FEATURE MODE =====================
    renderFeature() {
        // Sidebar + Topbar wiederherstellen
        document.querySelector('.sidebar')?.classList.remove('ba-hide');
        document.querySelector('.topbar')?.classList.remove('ba-hide');
        document.querySelector('.main-content')?.classList.remove('ba-fullscreen');
        document.getElementById('page-content')?.classList.remove('bubble-home-bg');

        if (document.getElementById('ba-feature-wrap')) return;
        var cn = this.coach.name || 'KI-Coach';
        var hasSR = 'SpeechRecognition' in window || 'webkitSpeechRecognition' in window;
        var wrap = document.createElement('div');
        wrap.id = 'ba-feature-wrap';
        wrap.innerHTML =
            '<div class="ba-circle ba-circle-feat ba-s-idle" id="ba-feat-circle">' +
                '<div class="ba-wave"></div><div class="ba-wave"></div><div class="ba-wave"></div>' +
                '<div class="ba-inner">' + this.avatarInner(52) + '</div>' +
            '</div>' +
            '<div class="ba-panel" id="ba-panel">' +
                '<div class="ba-panel-head">' +
                    '<div><div class="ba-panel-name">' + H.esc(cn) + '</div><div class="ba-panel-status">Online</div></div>' +
                    '<button class="ba-panel-close" id="ba-panel-close">&times;</button>' +
                '</div>' +
                '<div class="ba-panel-msgs" id="ba-panel-msgs">' +
                    '<div class="ba-msg ba-msg-ai">Hey! Wie kann ich dir helfen?</div>' +
                '</div>' +
                '<div class="ba-panel-input">' +
                    '<input id="ba-feat-input" placeholder="Frag mich was..." autocomplete="off"/>' +
                    (hasSR ? '<button class="ba-mic" id="ba-feat-mic">&#127908;</button>' : '') +
                    '<button class="ba-send" id="ba-feat-send">&#10148;</button>' +
                '</div>' +
            '</div>';
        document.body.appendChild(wrap);
        this.bindFeatureEvents();
        this.mode = 'feature';
    },

    bindFeatureEvents() {
        var self = this;
        document.getElementById('ba-feat-circle')?.addEventListener('click', function() { self.togglePanel(); });
        document.getElementById('ba-panel-close')?.addEventListener('click', function() { self.togglePanel(); });
        document.getElementById('ba-feat-send')?.addEventListener('click', function() {
            self.sendFeature(document.getElementById('ba-feat-input')?.value);
        });
        document.getElementById('ba-feat-input')?.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') self.sendFeature(e.target.value);
        });
        document.getElementById('ba-feat-mic')?.addEventListener('click', function() {
            if (typeof BubbleVoice !== 'undefined') BubbleVoice.toggle();
        });
    },

    togglePanel() {
        this.panelOpen = !this.panelOpen;
        var panel = document.getElementById('ba-panel');
        if (this.panelOpen) {
            panel?.classList.add('open');
            document.getElementById('ba-feat-input')?.focus();
        } else {
            panel?.classList.remove('open');
        }
    },

    async sendFeature(text) {
        if (!text?.trim() || this._sending) return;
        var input = document.getElementById('ba-feat-input');
        if (input) input.value = '';
        var msgs = document.getElementById('ba-panel-msgs');
        if (msgs) msgs.innerHTML += '<div class="ba-msg ba-msg-user">' + H.esc(text) + '</div>';
        if (msgs) msgs.innerHTML += '<div class="ba-msg ba-msg-ai ba-typing" id="ba-typing2"><span></span><span></span><span></span></div>';
        if (msgs) msgs.scrollTop = msgs.scrollHeight;
        this.setState('thinking');
        this._sending = true;

        try {
            var p = location.pathname;
            var ctx = { type:'general', page: p, page_title: document.title, page_content: '' };
            var res = await API.post('/bubble/message', { message: text, context: ctx });
            document.getElementById('ba-typing2')?.remove();
            if (res?.message) {
                this.setState('speaking');
                var html = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : H.esc(res.message);
                if (msgs) msgs.innerHTML += '<div class="ba-msg ba-msg-ai">' + html + '</div>';
                if (msgs) msgs.scrollTop = msgs.scrollHeight;
                setTimeout(function() { BubbleAgent.setState('idle'); }, 2000);
            }
        } catch(e) {
            document.getElementById('ba-typing2')?.remove();
            this.setState('idle');
        }
        this._sending = false;
    },

    addMessage(html, type) {
        // Hook fuer TTS etc.
        var msgs = this.mode === 'home' ? document.getElementById('ba-home-messages') : document.getElementById('ba-panel-msgs');
        if (!msgs) return null;
        var div = document.createElement('div');
        div.className = 'ba-msg ba-msg-' + type;
        div.innerHTML = html;
        msgs.appendChild(div);
        return div;
    },

    destroy() {
        if (typeof BubbleVoice !== 'undefined') BubbleVoice.stop?.();
        document.getElementById('ba-feature-wrap')?.remove();
        document.querySelector('.sidebar')?.classList.remove('ba-hide');
        document.querySelector('.topbar')?.classList.remove('ba-hide');
        document.querySelector('.main-content')?.classList.remove('ba-fullscreen');
        this.initialized = false;
        this.panelOpen = false;
        this.mode = 'feature';
        this.state = 'idle';
    },

    async checkRoute() {
        var path = location.pathname;
        var isAuth = !!State.token;
        var isPublic = ['/login','/register','/signup','/forgot-password','/reset-password','/guest'].includes(path);
        var isHidden = ['/onboarding','/chat'].includes(path) || path.startsWith('/spaces');

        if (isAuth && !isPublic && !isHidden) {
            if (!this.initialized) { await this.loadCoach(); this.initialized = true; }

            if (this.isHomePage()) {
                document.getElementById('ba-feature-wrap')?.remove();
                this.panelOpen = false;
                this.renderHome();
            } else {
                this.renderFeature();
            }
        } else {
            this.destroy();
        }
    }
};

var _origResolve2 = Router.resolve.bind(Router);
Router.resolve = async function() { await _origResolve2(); BubbleAgent.checkRoute(); };
