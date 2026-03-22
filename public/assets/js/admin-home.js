/**
 * glulando — Admin Home (Chat-First) v2.0
 * v2.0: Own chat UI in page-content — no BubbleAgent.renderHome() conflict
 *        Uses BubbleAgent.send() pipeline for AI, own rendering for UI
 * Route: /admin/home — KI chat as regular page (sidebar stays visible)
 */
(function() {
    if (typeof Router === 'undefined') return;

    Router.add('/admin/home', async function(params, el) {
        Layout.setTitle('KI-Home');

        // Load coach info
        var coach = {name:'KI-Coach',avatar:null,initials:'KI'};
        if (typeof BubbleAgent !== 'undefined') {
            if (!BubbleAgent.initialized) { await BubbleAgent.loadCoach(); BubbleAgent.initialized = true; }
            if (BubbleAgent.coach.name) coach.name = BubbleAgent.coach.name;
            if (BubbleAgent.coach.avatar) coach.avatar = BubbleAgent.coach.avatar;
            if (BubbleAgent.coach.initials) coach.initials = BubbleAgent.coach.initials;
        }

        var userName = typeof H !== 'undefined' ? H.userName(State.user) : '';
        var hour = new Date().getHours();
        var greet = hour < 12 ? 'Guten Morgen' : hour < 18 ? 'Hallo' : 'Guten Abend';
        var avatarHtml = coach.avatar
            ? '<img src="' + coach.avatar + '" style="width:100%;height:100%;object-fit:cover;border-radius:50%">'
            : '<span style="font-size:24px;font-weight:700;color:#a78bfa">' + coach.initials + '</span>';

        var role = State.user?.role;
        var chips = (role === 'admin' || role === 'superadmin')
            ? [{i:'&#127916;',l:'Webinar',m:'Webinar erstellen'},{i:'&#128218;',l:'Kurs',m:'Kurs erstellen'},{i:'&#128202;',l:'Analytics',m:'Analytics anzeigen'},{i:'&#128101;',l:'Members',m:'Mitglieder anzeigen'},{i:'&#128279;',l:'Funnel',m:'Funnel erstellen'},{i:'&#128196;',l:'Landing Page',m:'Landing Page erstellen'}]
            : [{i:'&#128218;',l:'Kurse',m:'Zeig mir meine Kurse'},{i:'&#128101;',l:'Community',m:'Community oeffnen'},{i:'&#128200;',l:'Fortschritt',m:'Wie ist mein Fortschritt?'},{i:'&#128161;',l:'Tipp',m:'Gib mir einen Tipp'}];

        el.innerHTML =
            '<div id="ah-wrap">' +
                '<div id="ah-top">' +
                    '<div id="ah-avatar">' + avatarHtml + '</div>' +
                    '<div id="ah-greet">' + greet + (userName ? ', ' + userName : '') + '!</div>' +
                    '<div id="ah-sub">Ich bin ' + coach.name + '. Was moechtest du tun?</div>' +
                '</div>' +
                '<div id="ah-chips">' + chips.map(function(c) {
                    return '<button class="ah-chip" data-msg="' + c.m + '">' + c.i + ' ' + c.l + '</button>';
                }).join('') + '</div>' +
                '<div id="ah-msgs"></div>' +
                '<div id="ah-input-wrap">' +
                    '<input id="ah-input" placeholder="Was soll ich tun?" autocomplete="off">' +
                    '<button id="ah-send">&#10148;</button>' +
                '</div>' +
            '</div>';

        // Inject CSS
        if (!document.getElementById('ah-css')) {
            var s = document.createElement('style');
            s.id = 'ah-css';
            s.textContent = [
                '#ah-wrap{display:flex;flex-direction:column;height:calc(100vh - 64px);height:calc(100dvh - 64px);overflow:hidden}',
                '#ah-top{text-align:center;padding:24px 16px 8px;flex-shrink:0;transition:all .3s}',
                '#ah-top.compact{padding:10px 16px 4px}',
                '#ah-top.compact #ah-avatar{width:40px;height:40px}',
                '#ah-top.compact #ah-greet{font-size:14px;margin:4px 0 0}',
                '#ah-top.compact #ah-sub{display:none}',
                '#ah-avatar{width:80px;height:80px;border-radius:50%;margin:0 auto 8px;display:flex;align-items:center;justify-content:center;overflow:hidden;border:2px solid #f97316}',
                '.dark #ah-avatar{background:#1a1d2e}',
                'body:not(.dark) #ah-avatar{background:#e0e7ff}',
                '#ah-greet{font-size:20px;font-weight:600}',
                '.dark #ah-greet{color:#fff}',
                '#ah-sub{font-size:13px;margin-top:4px}',
                '.dark #ah-sub{color:#888}',
                'body:not(.dark) #ah-sub{color:#64748b}',
                '#ah-chips{display:flex;gap:8px;padding:12px 16px;overflow-x:auto;flex-shrink:0;justify-content:center;flex-wrap:wrap}',
                '#ah-chips::-webkit-scrollbar{display:none}',
                '.ah-chip{padding:6px 14px;border-radius:20px;font-size:12px;cursor:pointer;border:none;transition:all .2s;white-space:nowrap}',
                '.dark .ah-chip{background:rgba(255,255,255,0.06);color:#ccc;border:1px solid rgba(255,255,255,0.1)}',
                'body:not(.dark) .ah-chip{background:#f1f5f9;color:#475569;border:1px solid #e2e8f0}',
                '.ah-chip:hover{border-color:#f97316;color:#f97316}',
                '#ah-msgs{flex:1;overflow-y:auto;padding:12px 16px}',
                '.ah-msg{display:flex;gap:10px;margin-bottom:14px;animation:ahFade .3s ease}',
                '.ah-msg-u{justify-content:flex-end}',
                '.ah-bub{border-radius:14px;padding:10px 14px;max-width:70%;font-size:13px;line-height:1.6}',
                '.ah-msg-ai .ah-bub{border-top-left-radius:3px}',
                '.dark .ah-msg-ai .ah-bub{background:rgba(168,85,247,0.08);border:1px solid rgba(168,85,247,0.15);color:#e0e0e0}',
                'body:not(.dark) .ah-msg-ai .ah-bub{background:rgba(124,58,237,0.05);border:1px solid rgba(124,58,237,0.1);color:#334155}',
                '.ah-msg-u .ah-bub{border-top-right-radius:3px;color:#fff}',
                '.dark .ah-msg-u .ah-bub{background:#f97316}',
                'body:not(.dark) .ah-msg-u .ah-bub{background:#1E40AF}',
                '.ah-ki-dot{width:28px;height:28px;border-radius:50%;flex-shrink:0}',
                '.dark .ah-ki-dot{background:radial-gradient(circle at 35% 35%,#c084fc,#7c3aed)}',
                'body:not(.dark) .ah-ki-dot{background:radial-gradient(circle at 35% 35%,#818cf8,#4f46e5)}',
                '.ah-typing span{display:inline-block;width:6px;height:6px;border-radius:50%;margin:0 2px;animation:ahDot 1.2s ease-in-out infinite}',
                '.dark .ah-typing span{background:#a78bfa}',
                'body:not(.dark) .ah-typing span{background:#818cf8}',
                '.ah-typing span:nth-child(2){animation-delay:.15s}',
                '.ah-typing span:nth-child(3){animation-delay:.3s}',
                '@keyframes ahDot{0%,60%,100%{transform:translateY(0)}30%{transform:translateY(-5px)}}',
                '@keyframes ahFade{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}',
                '#ah-input-wrap{display:flex;gap:8px;padding:12px 16px;flex-shrink:0}',
                '.dark #ah-input-wrap{border-top:1px solid rgba(255,255,255,0.06)}',
                'body:not(.dark) #ah-input-wrap{border-top:1px solid #e2e8f0}',
                '#ah-input{flex:1;border-radius:22px;padding:10px 16px;font-size:13px;outline:none;border:none}',
                '.dark #ah-input{background:rgba(255,255,255,0.06);border:1px solid rgba(255,255,255,0.1);color:#fff}',
                'body:not(.dark) #ah-input{background:#f1f5f9;border:1px solid #e2e8f0;color:#1e293b}',
                '#ah-input:focus{border-color:#f97316}',
                '#ah-send{width:40px;height:40px;border-radius:50%;border:none;cursor:pointer;font-size:16px;color:#fff;flex-shrink:0}',
                '.dark #ah-send{background:#f97316}',
                'body:not(.dark) #ah-send{background:#1E40AF}',
                '#ah-send:hover{transform:scale(1.05)}',
                '@media(max-width:768px){#ah-top{padding:16px 12px 4px}#ah-avatar{width:60px;height:60px}#ah-greet{font-size:16px}#ah-chips{justify-content:flex-start;flex-wrap:nowrap;padding:8px 12px}.ah-bub{max-width:85%}}'
            ].join('\n');
            document.head.appendChild(s);
        }

        // Hide floating bubble on this page
        var floatingBubble = document.getElementById('ba-feature-wrap');
        if (floatingBubble) floatingBubble.style.display = 'none';
        var bubbleToggle = document.querySelector('.bubble-toggle');
        if (bubbleToggle) bubbleToggle.style.display = 'none';

        // Bind events
        var sending = false;
        var sendMsg = async function(text) {
            if (!text?.trim() || sending) return;
            sending = true;
            var input = document.getElementById('ah-input');
            if (input) input.value = '';

            // Compact header after first message
            var top = document.getElementById('ah-top');
            if (top) top.classList.add('compact');

            var msgs = document.getElementById('ah-msgs');
            // User message
            msgs.innerHTML += '<div class="ah-msg ah-msg-u"><div class="ah-bub">' + H.esc(text) + '</div></div>';
            // Typing indicator
            msgs.innerHTML += '<div class="ah-msg ah-msg-ai" id="ah-typing"><div class="ah-ki-dot"></div><div class="ah-bub"><span class="ah-typing"><span></span><span></span><span></span></span></div></div>';
            msgs.scrollTop = msgs.scrollHeight;

            // Check intent first (local navigation)
            if (typeof BubbleAgent !== 'undefined') {
                var intent = BubbleAgent.detectIntent(text);
                if (intent) {
                    document.getElementById('ah-typing')?.remove();
                    if (intent.type === 'route') {
                        msgs.innerHTML += '<div class="ah-msg ah-msg-ai"><div class="ah-ki-dot"></div><div class="ah-bub">Oeffne Seite... &#128640;</div></div>';
                        msgs.scrollTop = msgs.scrollHeight;
                        setTimeout(function() { Router.navigate(intent.to); }, 400);
                        sending = false;
                        return;
                    }
                    if (intent.type === 'wizard') {
                        msgs.innerHTML += '<div class="ah-msg ah-msg-ai"><div class="ah-ki-dot"></div><div class="ah-bub">KI-Wizard oeffnet... &#9889;</div></div>';
                        msgs.scrollTop = msgs.scrollHeight;
                        setTimeout(function() { if (window[intent.fn]) window[intent.fn].open(); }, 400);
                        sending = false;
                        return;
                    }
                    if (intent.type === 'choice') {
                        msgs.innerHTML += '<div class="ah-msg ah-msg-ai"><div class="ah-ki-dot"></div><div class="ah-bub">Wie moechtest du dein <strong>' + intent.choice.label + '</strong> erstellen?<div style="display:flex;gap:8px;margin-top:8px"><button class="ah-chip ah-choice" data-a="ki" style="background:#f97316;color:#fff;border-color:#f97316">&#9889; Mit KI</button><button class="ah-chip ah-choice" data-a="manual">&#9998; Manuell</button></div></div></div>';
                        msgs.scrollTop = msgs.scrollHeight;
                        msgs.querySelectorAll('.ah-choice').forEach(function(btn) {
                            btn.addEventListener('click', function() {
                                var act = btn.dataset.a === 'ki' ? intent.choice.ki : intent.choice.manual;
                                if (act.type === 'wizard' && window[act.fn]) window[act.fn].open();
                                else if (act.type === 'route') Router.navigate(act.to);
                            });
                        });
                        sending = false;
                        return;
                    }
                }
            }

            // AI call
            try {
                var ctx = {type:'admin_dashboard',page:'/admin/home',page_title:'KI-Home',page_content:''};
                if (typeof BubbleAgent !== 'undefined' && BubbleAgent._getPageContent) {
                    ctx.page_content = BubbleAgent._getPageContent();
                }
                var res = await API.post('/bubble/message', {message: text, context: ctx});
                document.getElementById('ah-typing')?.remove();
                if (res?.message) {
                    var html = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : H.esc(res.message);
                    msgs.innerHTML += '<div class="ah-msg ah-msg-ai"><div class="ah-ki-dot"></div><div class="ah-bub">' + html + '</div></div>';
                } else {
                    msgs.innerHTML += '<div class="ah-msg ah-msg-ai"><div class="ah-ki-dot"></div><div class="ah-bub" style="opacity:.5">Keine Antwort erhalten.</div></div>';
                }
            } catch(e) {
                document.getElementById('ah-typing')?.remove();
                msgs.innerHTML += '<div class="ah-msg ah-msg-ai"><div class="ah-ki-dot"></div><div class="ah-bub" style="opacity:.5">Fehler bei der Anfrage.</div></div>';
            }
            msgs.scrollTop = msgs.scrollHeight;
            sending = false;
        };

        document.getElementById('ah-send')?.addEventListener('click', function() { sendMsg(document.getElementById('ah-input')?.value); });
        document.getElementById('ah-input')?.addEventListener('keydown', function(e) { if (e.key === 'Enter') sendMsg(e.target.value); });
        document.querySelectorAll('.ah-chip[data-msg]').forEach(function(c) { c.addEventListener('click', function() { sendMsg(c.dataset.msg); }); });
        document.getElementById('ah-input')?.focus();

    }, { auth: true, admin: true });

    // Restore floating bubble when leaving /admin/home
    var _wasOnHome = false;
    setInterval(function() {
        var onHome = location.pathname === '/admin/home';
        if (!onHome && _wasOnHome) {
            var fw = document.getElementById('ba-feature-wrap');
            if (fw) fw.style.display = '';
            var bt = document.querySelector('.bubble-toggle');
            if (bt) bt.style.display = '';
        }
        _wasOnHome = onHome;
    }, 300);

    // Patch isHomePage so BubbleAgent doesn't render feature-wrap on /admin/home
    var _p = setInterval(function() {
        if (typeof BubbleAgent === 'undefined') return;
        clearInterval(_p);
        var _orig = BubbleAgent.isHomePage.bind(BubbleAgent);
        BubbleAgent.isHomePage = function() {
            if (location.pathname === '/admin/home') return true;
            return _orig();
        };
    }, 50);
})();
