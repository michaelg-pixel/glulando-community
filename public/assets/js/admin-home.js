/**
 * glulando — Admin Home (Chat-First) v1.0
 * Route: /admin/home
 * Renders the KI-Bubble chat as full-page experience.
 * Sidebar shows stats + auto-pinned shortcuts.
 * Classic /admin dashboard stays untouched.
 */
(function() {
    if (typeof Router === 'undefined') return;

    Router.add('/admin/home', async function(params, el) {
        Layout.setTitle('KI-Home');

        el.innerHTML =
            '<div id="admin-home-wrap" style="display:flex;flex-direction:column;height:calc(100vh - 60px);height:calc(100dvh - 60px);overflow:hidden;position:relative;">' +
                '<div id="admin-home-chat" style="flex:1;overflow:hidden;"></div>' +
            '</div>';

        // Let BubbleAgent render into this container
        if (typeof BubbleAgent !== 'undefined' && BubbleAgent.renderHome) {
            // Wait a tick for DOM
            setTimeout(function() {
                var chatEl = document.getElementById('admin-home-chat');
                if (!chatEl) return;

                // Check if bubble-agent already has a container
                var existing = document.getElementById('bubble-agent');
                if (existing) {
                    // Move bubble into our container
                    existing.style.position = 'relative';
                    existing.style.height = '100%';
                    existing.style.borderRadius = '0';
                    existing.style.bottom = 'auto';
                    existing.style.right = 'auto';
                    existing.style.width = '100%';
                    existing.style.maxWidth = '100%';
                    existing.style.boxShadow = 'none';
                    chatEl.appendChild(existing);

                    // Force open state
                    existing.classList.add('open');
                    existing.classList.remove('collapsed');

                    // Hide the floating toggle button
                    var toggle = document.querySelector('.bubble-toggle');
                    if (toggle) toggle.style.display = 'none';
                } else {
                    // Fallback: render welcome message
                    chatEl.innerHTML =
                        '<div style="display:flex;flex-direction:column;align-items:center;justify-content:center;height:100%;gap:16px;padding:32px;text-align:center;">' +
                            '<div style="width:64px;height:64px;border-radius:50%;background:linear-gradient(135deg,#7c3aed,#4c1d95);display:flex;align-items:center;justify-content:center;">' +
                                '<span style="font-size:28px;color:#fff;">&#10024;</span>' +
                            '</div>' +
                            '<h2 style="font-size:20px;font-weight:600;">KI-Home</h2>' +
                            '<p style="color:var(--text-muted);max-width:400px;">Dein KI-Assistent wird geladen. Falls er nicht erscheint, nutze den Chat-Button unten rechts.</p>' +
                        '</div>';
                }
            }, 100);
        }

    }, { auth: true, admin: true });

    // Add "KI-Home" link to sidebar via sidebar-patches
    var _addHomeLink = setInterval(function() {
        var sidebar = document.querySelector('.sidebar-nav');
        if (!sidebar) return;
        var role = typeof State !== 'undefined' && State.user?.role;
        if (role !== 'admin') return;
        // Don't add if autopin sidebar is active (it has its own nav)
        if (sidebar.dataset.autopinActive) { clearInterval(_addHomeLink); return; }
        // Don't add duplicate
        if (sidebar.querySelector('a[href="/admin/home"]')) { clearInterval(_addHomeLink); return; }
        // Insert before /admin dashboard link
        var dashLink = sidebar.querySelector('a[href="/admin"]');
        if (!dashLink) return;
        var a = document.createElement('a');
        a.href = '/admin/home';
        a.setAttribute('data-link', '');
        a.innerHTML = '<span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/><circle cx="12" cy="10" r="1"/><circle cx="8" cy="10" r="1"/><circle cx="16" cy="10" r="1"/></svg></span> KI-Home';
        if (location.pathname === '/admin/home') a.classList.add('active');
        dashLink.parentNode.insertBefore(a, dashLink);
        clearInterval(_addHomeLink);
    }, 500);

    // When navigating away from /admin/home, restore bubble to floating mode
    var _restoreBubble = null;
    var _checkRestore = setInterval(function() {
        if (location.pathname === '/admin/home') {
            _restoreBubble = true;
            return;
        }
        if (_restoreBubble) {
            _restoreBubble = false;
            var bubble = document.getElementById('bubble-agent');
            if (bubble) {
                bubble.style.position = '';
                bubble.style.height = '';
                bubble.style.borderRadius = '';
                bubble.style.bottom = '';
                bubble.style.right = '';
                bubble.style.width = '';
                bubble.style.maxWidth = '';
                bubble.style.boxShadow = '';
                document.body.appendChild(bubble);
            }
            var toggle = document.querySelector('.bubble-toggle');
            if (toggle) toggle.style.display = '';
        }
    }, 300);
})();
