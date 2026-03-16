/**
 * glulando — DM Button im Community Feed v1.0
 * Fuegt einen Chat-Button neben jedem Post-Autor ein
 */

(function() {
    // Nach jedem Feed-Render DM-Buttons einfuegen
    const observer = new MutationObserver(() => {
        document.querySelectorAll('.feed-post .post-header').forEach(header => {
            if (header.dataset.dmDone) return;
            header.dataset.dmDone = '1';

            const postCard = header.closest('.feed-post');
            const postId = postCard?.dataset?.postId;
            if (!postId) return;

            // Author-ID aus dem Like-Button extrahieren (immer vorhanden)
            // Alternativ: wir brauchen die author_id — holen wir aus dem data-Attribut
            // Dafuer patchen wir renderPost minimal
        });
    });

    // Besser: Globaler Click-Handler fuer DM-Buttons
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.cr-dm-btn');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        const uid = btn.dataset.uid;
        if (!uid) return;
        btn.disabled = true;
        btn.style.opacity = '.5';
        API.post('/chat-rooms/dm/' + uid).then(res => {
            if (res?.room_id) Router.navigate('/messages/' + res.room_id);
            else { btn.disabled = false; btn.style.opacity = '1'; }
        });
    });

    // Patch renderPost in PageFeedV2 um author_id + DM-Button einzufuegen
    const _origPageFeedV2 = window.PageFeedV2;
    if (!_origPageFeedV2) return;

    window.PageFeedV2 = async function(params, el) {
        await _origPageFeedV2(params, el);
        // Nachtraeglich DM-Buttons in alle Posts injizieren
        injectDmButtons();
    };

    // Auch bei Pagination / Reload
    const _origFeedNav = Router.navigate;

    function injectDmButtons() {
        // Warte kurz bis Feed gerendert ist
        setTimeout(() => {
            document.querySelectorAll('.feed-post').forEach(card => {
                if (card.dataset.dmInjected) return;
                card.dataset.dmInjected = '1';

                const header = card.querySelector('.post-header');
                if (!header) return;

                // Author-ID aus verstecktem data-attr holen (falls vorhanden)
                const authorId = card.dataset.authorId;
                if (!authorId || authorId == State.user?.id) return;

                // DM-Button neben den Aktions-Bereich
                const actionsDiv = header.querySelector('.flex.gap-1') || header.lastElementChild;
                if (!actionsDiv) return;

                const dmBtn = document.createElement('button');
                dmBtn.className = 'btn btn-ghost btn-sm cr-dm-btn';
                dmBtn.dataset.uid = authorId;
                dmBtn.title = 'Nachricht senden';
                dmBtn.innerHTML = '💬';
                dmBtn.style.cssText = 'font-size:16px;padding:4px 6px;min-height:32px;min-width:32px;';
                actionsDiv.prepend(dmBtn);
            });
        }, 200);
    }

    // Feed-Observer: auch bei dynamischen Reloads (Pagination, Like etc.)
    const feedObserver = new MutationObserver((mutations) => {
        for (const m of mutations) {
            if (m.addedNodes.length && document.querySelector('#feed-list .feed-post:not([data-dm-injected])')) {
                injectDmButtons();
                break;
            }
        }
    });

    // Starten wenn Feed sichtbar
    const startObserver = () => {
        const feedList = document.getElementById('feed-list');
        if (feedList) {
            feedObserver.observe(feedList, { childList: true, subtree: false });
            injectDmButtons();
        }
    };

    // Bei jeder Route-Aenderung pruefen
    const _origResolve3 = Router.resolve;
    Router.resolve = async function() {
        const result = await _origResolve3.apply(this, arguments);
        if (location.pathname === '/feed') setTimeout(startObserver, 300);
        return result;
    };
})();
