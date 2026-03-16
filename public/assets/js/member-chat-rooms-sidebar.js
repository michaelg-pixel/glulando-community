/**
 * glulando — Chat Rooms Sidebar Patch v1.0
 * Fuegt "Nachrichten" in die Member-Sidebar ein + Unread-Badge
 */

(function() {
    const _origShell = Layout.shell;
    Layout.shell = function() {
        let html = _origShell.call(this);
        // "Nachrichten" nach "Community" einfuegen (Member-Nav)
        const communityLink = `href="/feed" data-link`;
        const msgLink = `<a href="/messages" data-link class="${Router.current === '/messages' || Router.current?.startsWith('/messages/') ? 'active' : ''}">${icon('chat')} Nachrichten <span id="cr-unread-badge"></span></a>`;
        html = html.replace(
            new RegExp(`(<a[^>]*${communityLink.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}[^>]*>[^<]*</a>)`),
            '$1' + msgLink
        );
        return html;
    };

    // Unread-Badge aktualisieren
    async function updateCrBadge() {
        if (!State.token) return;
        const data = await API.get('/chat-rooms/unread-count');
        const badge = document.getElementById('cr-unread-badge');
        if (!badge) return;
        const count = data?.unread || 0;
        if (count > 0) {
            badge.innerHTML = `<span class="badge badge-danger" style="font-size:10px;min-width:18px;padding:1px 5px;margin-left:4px;">${count}</span>`;
        } else {
            badge.innerHTML = '';
        }
    }

    // Badge alle 15s aktualisieren
    const _origResolve2 = Router.resolve;
    Router.resolve = async function() {
        const result = await _origResolve2.apply(this, arguments);
        setTimeout(updateCrBadge, 500);
        return result;
    };
    setInterval(updateCrBadge, 15000);
})();
