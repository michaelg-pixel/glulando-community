/**
 * glulando — Community Avatar Patch v1.1
 * Zeigt avatar_url statt Initialen im Community Feed + Post-Detail.
 *
 * v1.1: Setzt class="avatar" am injizierten <img> und data-perk-slot="avatar"
 *       am Wrapper, damit member-perks-display.js den Avatar-Frame korrekt
 *       um den Avatar wickeln kann (Goldener/Blauer Rahmen aus Belohnungen).
 */

(function () {
    // Hilfs-Render: <img> + Wrapper-Markierung idempotent setzen
    function injectAvatar(wrapperEl, src) {
        if (!wrapperEl || !src) return;
        if (wrapperEl.dataset.avDone) return;
        wrapperEl.dataset.avDone = '1';
        // Wrapper als Avatar-Slot markieren — fuer member-perks-display.js
        wrapperEl.setAttribute('data-perk-slot', 'avatar');
        // Bestehenden Inhalt (Initialen) ersetzen
        wrapperEl.innerHTML =
            '<img class="avatar" src="' + src +
            '" style="width:100%;height:100%;object-fit:cover;border-radius:50%;display:block;" alt="">';
    }

    function patchFeedAvatars() {
        if (!['/feed', '/community'].includes(location.pathname) &&
            !location.pathname.startsWith('/posts/')) return;
        if (!window._glFeedPostsCache) return;

        const posts = window._glFeedPostsCache;
        document.querySelectorAll('.feed-post').forEach(card => {
            const pid = card.dataset.postId;
            const post = posts.find(p => String(p.id) === pid);
            if (!post || !post.author?.avatar) return;
            const avatarEl = card.querySelector('.post-header .avatar');
            injectAvatar(avatarEl, post.author.avatar);
        });
    }

    // API.get monkey-patch: Feed-Daten cachen + Avatare patchen
    if (typeof API !== 'undefined' && API.get) {
        const origApiGet = API.get.bind(API);
        API.get = async function (url, ...args) {
            const result = await origApiGet(url, ...args);
            if (url.startsWith('/feed') && result?.posts) {
                window._glFeedPostsCache = result.posts;
                setTimeout(patchFeedAvatars, 100);
            }
            if (url.startsWith('/posts/') && result?.post) {
                setTimeout(() => {
                    const av = result.post.author?.avatar;
                    if (!av) return;
                    const el = document.querySelector('.card-body .avatar');
                    injectAvatar(el, av);
                }, 150);
            }
            return result;
        };
    }

    // Periodisch nachpatchen (SPA-Reloads, Pagination, dynamisches Nachladen)
    setInterval(patchFeedAvatars, 1500);
})();
