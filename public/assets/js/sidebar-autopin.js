/**
 * glulando — Sidebar Auto-Pin v1.2
 * v1.2: Patch immediately (no setTimeout), prevent flash of old sidebar
 * v1.1: Flag sidebar.dataset.autopinActive to prevent sidebar-patches override
 * v1.0: Dynamic sidebar with auto-pins
 */
const SidebarAutoPin = {
    STORE_KEY: 'gl_sidebar_pins',
    VISITS_KEY: 'gl_page_visits',
    MAX_PINS: 10,
    AUTO_THRESHOLD: 1,

    PIN_MAP: {
        '/admin':              {icon:'&#128202;',label:'Dashboard',color:'#f97316'},
        '/admin/members':      {icon:'&#128101;',label:'Members',color:'#3B82F6'},
        '/admin/courses':      {icon:'&#128218;',label:'Kurse',color:'#8B5CF6'},
        '/admin/webinars':     {icon:'&#127916;',label:'Webinare',color:'#06B6D4'},
        '/admin/vsls':         {icon:'&#127910;',label:'VSLs',color:'#F59E0B'},
        '/admin/analytics':    {icon:'&#128202;',label:'Analytics',color:'#10B981'},
        '/admin/funnels':      {icon:'&#128279;',label:'Funnels',color:'#EC4899'},
        '/admin/landing-pages':{icon:'&#128196;',label:'Landing Pages',color:'#F97316'},
        '/admin/credits':      {icon:'&#128142;',label:'Credits',color:'#6366F1'},
        '/admin/support':      {icon:'&#127915;',label:'Support',color:'#EF4444'},
        '/admin/push':         {icon:'&#128276;',label:'Push',color:'#14B8A6'},
        '/admin/branding':     {icon:'&#127912;',label:'Branding',color:'#D946EF'},
        '/admin/quizzes':      {icon:'&#10067;',label:'Quizze',color:'#F59E0B'},
        '/admin/coaching':     {icon:'&#129302;',label:'Coaching',color:'#8B5CF6'},
        '/admin/booking':      {icon:'&#128197;',label:'Booking',color:'#06B6D4'},
        '/admin/referral':     {icon:'&#128279;',label:'Referral',color:'#10B981'},
        '/admin/gamification': {icon:'&#127942;',label:'Gamification',color:'#F97316'},
        '/admin/telephony':    {icon:'&#128222;',label:'Telefonie',color:'#3B82F6'},
        '/admin/spaces':       {icon:'&#128300;',label:'Spaces',color:'#EC4899'},
        '/admin/integrations': {icon:'&#128268;',label:'Integrationen',color:'#14B8A6'},
        '/admin/rag':          {icon:'&#128218;',label:'Wissen (RAG)',color:'#6366F1'},
        '/admin/content':      {icon:'&#128197;',label:'ContentFlow',color:'#D946EF'},
        '/admin/settings':     {icon:'&#9881;',label:'Einstellungen',color:'#64748B'},
        '/admin/bubble-settings':{icon:'&#128172;',label:'Bubble',color:'#8B5CF6'},
        '/admin/email-settings':{icon:'&#9993;',label:'E-Mail',color:'#3B82F6'},
        '/admin/products':     {icon:'&#128230;',label:'Produkte',color:'#F59E0B'},
        '/admin/domains':      {icon:'&#127760;',label:'Domains',color:'#06B6D4'},
        '/admin/legal':        {icon:'&#128737;',label:'Legal/DSGVO',color:'#64748B'},
    },

    getPinned() {
        try { return JSON.parse(localStorage.getItem(this.STORE_KEY) || '[]'); }
        catch(_) { return []; }
    },
    savePinned(arr) { localStorage.setItem(this.STORE_KEY, JSON.stringify(arr)); },

    addPin(route, auto) {
        var pins = this.getPinned();
        if (pins.some(function(p){ return p.route === route; })) return false;
        if (!this.PIN_MAP[route]) return false;
        if (pins.length >= this.MAX_PINS) pins.shift();
        pins.push({ route: route, auto: !!auto, added: Date.now() });
        this.savePinned(pins);
        return true;
    },

    removePin(route) {
        this.savePinned(this.getPinned().filter(function(p){ return p.route !== route; }));
    },

    isPinned(route) {
        return this.getPinned().some(function(p){ return p.route === route; });
    },

    matchRoute(path) {
        if (this.PIN_MAP[path]) return path;
        for (var r in this.PIN_MAP) { if (path.startsWith(r) && r !== '/admin') return r; }
        return null;
    },

    trackVisit(path) {
        var route = this.matchRoute(path);
        if (!route || route === '/admin') return;
        var visits = {};
        try { visits = JSON.parse(localStorage.getItem(this.VISITS_KEY) || '{}'); } catch(_){}
        if (!visits[route]) visits[route] = { count: 0, first: Date.now() };
        visits[route].count++;
        visits[route].last = Date.now();
        localStorage.setItem(this.VISITS_KEY, JSON.stringify(visits));
        if (visits[route].count >= this.AUTO_THRESHOLD && !this.isPinned(route)) {
            if (this.addPin(route, true)) {
                this.renderNav();
                this.showPinToast(this.PIN_MAP[route].label);
            }
        }
    },

    showPinToast(label) {
        var toast = document.getElementById('sp-toast');
        if (!toast) return;
        toast.innerHTML = '&#10003; "' + label + '" gepinnt';
        toast.classList.add('show');
        setTimeout(function(){ toast.classList.remove('show'); }, 2500);
    },

    async fetchStats() {
        try { return await API.get('/admin/dashboard'); } catch(_) { return null; }
    },

    renderStats(data) {
        var el = document.getElementById('sp-stats');
        if (!el) return;
        var m = (data && data.members) || {};
        var cr = (data && data.credits) || {};
        var eng = (data && data.engagement) || {};
        var bal = cr.balance || 0;
        var balStr = bal >= 1000 ? (bal / 1000).toFixed(1) + 'K' : String(bal);
        var usage = cr.usage_30d || 0;
        var rev = (usage * 0.09).toFixed(0);
        el.innerHTML =
            '<div class="sidebar-stat"><div class="sidebar-stat-label">Credits</div><div class="sidebar-stat-value stat-orange">' + balStr + '</div><div class="sidebar-stat-sub">' + usage + ' verbr.</div></div>' +
            '<div class="sidebar-stat"><div class="sidebar-stat-label">Members</div><div class="sidebar-stat-value">' + (m.total || 0) + '</div><div class="sidebar-stat-sub">+' + (m.new_today || 0) + ' heute</div></div>' +
            '<div class="sidebar-stat"><div class="sidebar-stat-label">Support</div><div class="sidebar-stat-value">' + (eng.posts_24h || 0) + '</div><div class="sidebar-stat-sub">offen</div></div>' +
            '<div class="sidebar-stat"><div class="sidebar-stat-label">Umsatz</div><div class="sidebar-stat-value">' + rev + '</div><div class="sidebar-stat-sub">EUR/Mo</div></div>';
    },

    renderNav() {
        var area = document.getElementById('sp-nav');
        if (!area) return;
        var pins = this.getPinned();
        var cur = location.pathname;
        var self = this;

        if (!pins.length) {
            area.innerHTML =
                '<div class="sidebar-empty">' +
                '<div class="sidebar-empty-icon">&#9776;</div>' +
                '<div class="sidebar-empty-text">Noch keine Shortcuts.<br>Nutze den Chat &mdash; besuchte Seiten erscheinen hier automatisch.</div>' +
                '<div class="sidebar-empty-hint">Sag z.B. &bdquo;Zeig mir meine Kurse&ldquo;</div>' +
                '</div>';
            return;
        }

        area.innerHTML = pins.map(function(p, i) {
            var info = self.PIN_MAP[p.route];
            if (!info) return '';
            var isActive = cur === p.route || (cur.startsWith(p.route) && p.route !== '/admin');
            var cls = 'sidebar-pin-item' + (isActive ? ' active' : '') + (p.auto ? ' pin-new' : '');
            return '<div class="' + cls + '" data-route="' + p.route + '" style="--pin-color:' + info.color + ';animation-delay:' + (i * 0.06) + 's">' +
                '<span class="sidebar-pin-dot" style="background:' + info.color + '"></span>' +
                '<span class="sidebar-pin-label">' + info.label + '</span>' +
                (p.auto ? '<span class="sidebar-pin-badge">auto</span>' : '') +
                '<span class="sidebar-pin-remove" data-rm="' + p.route + '">&times;</span>' +
                '</div>';
        }).join('');

        area.querySelectorAll('.sidebar-pin-item').forEach(function(el) {
            el.addEventListener('click', function(e) {
                if (e.target.closest('.sidebar-pin-remove')) return;
                Router.navigate(el.dataset.route);
            });
        });
        area.querySelectorAll('.sidebar-pin-remove').forEach(function(el) {
            el.addEventListener('click', function(e) {
                e.stopPropagation();
                var item = el.closest('.sidebar-pin-item');
                item.style.opacity = '0';
                item.style.transform = 'translateX(-16px)';
                item.style.transition = 'all .2s';
                setTimeout(function() {
                    self.removePin(el.dataset.rm);
                    self.renderNav();
                    Toast.success('Shortcut entfernt');
                }, 200);
            });
        });
    },

    patchSidebar() {
        var role = State.user && State.user.role;
        if (role !== 'admin') return;
        var navEl = document.querySelector('.sidebar-nav');
        if (!navEl) return;
        // Already patched this render cycle
        if (navEl.dataset.autopinActive) return;
        navEl.dataset.autopinActive = '1';
        navEl.innerHTML =
            '<div class="sidebar-stats" id="sp-stats"></div>' +
            '<div class="sidebar-pin-divider"></div>' +
            '<div class="sidebar-pin-toast" id="sp-toast"></div>' +
            '<div class="sidebar-pin-area" id="sp-nav"></div>';
        this.renderNav();
        this.fetchStats().then(function(data) { SidebarAutoPin.renderStats(data); });
    },

    hookRouter() {
        var self = this;
        var _origResolve = Router.resolve.bind(Router);
        Router.resolve = async function() {
            await _origResolve();
            var role = State.user && State.user.role;
            if (role === 'admin' || role === 'superadmin') {
                var path = location.pathname;
                if (path.startsWith('/admin/') && path !== '/admin') {
                    self.trackVisit(path);
                }
            }
            // Patch IMMEDIATELY — no setTimeout to prevent old sidebar flash
            if (role === 'admin') {
                self.patchSidebar();
            }
        };
    },

    hookPinButton() {
        var self = this;
        if (typeof BubbleAgent !== 'undefined' && BubbleAgent.renderFeature) {
            var _origInject = BubbleAgent.renderFeature.bind(BubbleAgent);
            BubbleAgent.renderFeature = function() {
                _origInject();
                setTimeout(function() {
                    var route = self.matchRoute(location.pathname);
                    if (!route) return;
                    var existing = document.getElementById('ba-pin-btn');
                    if (existing) {
                        existing.onclick = function() {
                            if (self.isPinned(route)) {
                                self.removePin(route);
                                Toast.success('Shortcut entfernt');
                            } else {
                                self.addPin(route, false);
                                Toast.success('Shortcut hinzugefuegt');
                            }
                            self.renderNav();
                            existing.innerHTML = self.isPinned(route) ? '&#10003;' : '&#43;';
                        };
                    }
                }, 150);
            };
        }
    },

    init() {
        var role = State.user && State.user.role;
        if (!role || role === 'superadmin') return;
        this.hookRouter();
        if (role === 'admin') {
            this.hookPinButton();
            // Patch immediately on init too
            this.patchSidebar();
        }
    }
};

(function() {
    var _check = setInterval(function() {
        if (typeof State !== 'undefined' && State.user) {
            clearInterval(_check);
            SidebarAutoPin.init();
        }
    }, 300);
})();
