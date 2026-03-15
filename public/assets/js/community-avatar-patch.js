/**
 * glulando — Community Avatar Patch v1.0
 * Zeigt avatar_url statt Initialen im Community Feed + Post-Detail
 * Patcht die DOM-Avatare nach dem Rendern
 */

(function () {
    function patchAvatars() {
        if (!['/feed', '/community'].includes(location.pathname) && !location.pathname.startsWith('/posts/')) return;

        document.querySelectorAll('.feed-post .post-header .avatar, .flex .avatar').forEach(el => {
            if (el.dataset.avatarPatched) return;
            el.dataset.avatarPatched = '1';

            // Finde den zugehörigen Post/Kommentar
            const post = el.closest('[data-post-id]');
            if (!post) return;
        });
    }

    // Globaler Override: renderPost Avatar-Logik patchen
    // Wir überschreiben die Avatar-Generierung im Feed
    const origRenderPost = window.renderPost;

    // Stattdessen patchen wir die DOM-Elemente nachträglich
    // Der Feed speichert Author-Daten nicht am DOM, also müssen wir
    // die Avatare über einen MutationObserver patchen wenn Posts geladen werden

    // Patch: Alle .avatar Elemente im Feed mit echten Bildern ersetzen
    function patchFeedAvatars() {
        if (!['/feed', '/community'].includes(location.pathname) && !location.pathname.startsWith('/posts/')) return;

        // Feed-Posts haben author.avatar in den API-Daten
        // Wir cachen die Posts-Daten beim Laden
        if (!window._glFeedPostsCache) return;

        const posts = window._glFeedPostsCache;
        document.querySelectorAll('.feed-post').forEach(card => {
            const pid = card.dataset.postId;
            const post = posts.find(p => String(p.id) === pid);
            if (!post || !post.author?.avatar) return;

            const avatarEl = card.querySelector('.post-header .avatar');
            if (!avatarEl || avatarEl.dataset.avDone) return;
            avatarEl.dataset.avDone = '1';
            avatarEl.innerHTML = `<img src="${post.author.avatar}" style="width:100%;height:100%;object-fit:cover;border-radius:50%;">`;
        });
    }

    // Monkey-patch API.get um Feed-Daten zu cachen
    const origApiGet = API.get.bind(API);
    API.get = async function (url, ...args) {
        const result = await origApiGet(url, ...args);
        if (url.startsWith('/feed') && result?.posts) {
            window._glFeedPostsCache = result.posts;
            setTimeout(patchFeedAvatars, 100);
        }
        if (url.startsWith('/posts/') && result?.post) {
            // Detail-Seite: Patch Avatar
            setTimeout(() => {
                const av = result.post.author?.avatar;
                if (!av) return;
                const el = document.querySelector('.card-body .avatar');
                if (el && !el.dataset.avDone) {
                    el.dataset.avDone = '1';
                    el.innerHTML = `<img src="${av}" style="width:100%;height:100%;object-fit:cover;border-radius:50%;">`;
                }
                // Kommentar-Avatare
                (result.comments || []).forEach(c => {
                    if (!c.author?.avatar) return;
                    // Kommentare sind schwerer zu matchen, wir nutzen den Index
                });
            }, 150);
        }
        return result;
    };

    // Regelmäßig patchen (für dynamisch nachgeladene Inhalte)
    setInterval(patchFeedAvatars, 1500);
})();
