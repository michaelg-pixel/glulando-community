/**
 * glulando — DM Button im Community Feed v1.1
 * Injiziert DM-Buttons in Feed-Posts via author-id aus Feed-API
 * Patcht loadPage um author_id auf Posts zu setzen
 */

(function() {
    const myId = () => State.user?.id;

    // Globaler Click-Handler fuer DM-Buttons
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
            else { btn.disabled = false; btn.style.opacity = '1'; Toast.error('DM konnte nicht erstellt werden'); }
        });
    });

    // Patch: API.get('/feed...') Response abfangen um author_id auf Cards zu setzen
    const _origGet = API.get;
    API.get = async function(url) {
        const result = await _origGet.apply(this, arguments);
        // Nach Feed-Load: author_id auf DOM-Elemente setzen
        if (typeof url === 'string' && url.startsWith('/feed')) {
            setTimeout(() => {
                if (result?.posts) {
                    result.posts.forEach(p => {
                        if (!p.author?.id) return;
                        const card = document.querySelector(`.feed-post[data-post-id="${p.id}"]`);
                        if (card && !card.dataset.authorId) {
                            card.dataset.authorId = p.author.id;
                        }
                    });
                }
                injectDmButtons();
            }, 150);
        }
        return result;
    };

    function injectDmButtons() {
        document.querySelectorAll('.feed-post[data-author-id]').forEach(card => {
            if (card.dataset.dmDone) return;
            card.dataset.dmDone = '1';

            const authorId = card.dataset.authorId;
            if (!authorId || authorId == myId()) return;

            const header = card.querySelector('.post-header, .flex.items-center.gap-3.mb-3');
            if (!header) return;

            // Finde den Actions-Bereich (letztes flex gap-1 im Header)
            const actionsDiv = header.querySelector('.flex.gap-1');
            if (!actionsDiv) return;

            const dmBtn = document.createElement('button');
            dmBtn.className = 'btn btn-ghost btn-sm cr-dm-btn';
            dmBtn.dataset.uid = authorId;
            dmBtn.title = 'Nachricht senden';
            dmBtn.textContent = '\uD83D\uDCAC';
            dmBtn.style.cssText = 'font-size:16px;padding:4px 6px;min-height:32px;min-width:32px;';
            actionsDiv.prepend(dmBtn);
        });
    }
})();
