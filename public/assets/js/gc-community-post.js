/**
 * glulando.de — Group Coaching Community Post Patch v2.6
 * v2.6: + Media SYNC vor dem Card-Render (kein Race mit fillMedia mehr)
 *        + Cached rsvp-status pro Room (verhindert doppelte API-Calls)
 *        + fillMedia nutzt querySelector auf Card statt getElementById (robuster bei DOM-Re-Renders)
 * v2.5: + Vimeo + YouTube Smart-Embed in Promo-Card-Vorschau
 * v2.4: Self-Healing — Karten ohne gc-card-media werden neu gerendert
 * v2.3: + Cover-Bild + Promo-Video oben in Card
 */

(function() {

    // ─── Status-Cache pro Room (Sync-Render statt Race) ───
    const _statusCache = {};
    const _pendingFetches = {};

    function escH(s) {
        if (!s) return '';
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    function renderMd(text) {
        return text.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>').replace(/\n/g, '<br>');
    }

    function buildVideoEmbed(url, posterUrl) {
        if (!url) return '';
        const u = String(url).trim();

        const vimeoMatch = u.match(/vimeo\.com\/(?:video\/)?(\d+)/) || u.match(/player\.vimeo\.com\/video\/(\d+)/);
        if (vimeoMatch) {
            return `<div style="position:relative;padding-top:56.25%;background:#000;border-radius:10px;overflow:hidden">
                <iframe src="https://player.vimeo.com/video/${vimeoMatch[1]}?playsinline=1"
                    allow="autoplay;fullscreen;picture-in-picture" allowfullscreen
                    style="position:absolute;inset:0;width:100%;height:100%;border:0"></iframe></div>`;
        }

        const ytMatch = u.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/)([\w-]{11})/);
        if (ytMatch) {
            return `<div style="position:relative;padding-top:56.25%;background:#000;border-radius:10px;overflow:hidden">
                <iframe src="https://www.youtube.com/embed/${ytMatch[1]}?playsinline=1&rel=0"
                    allow="autoplay;encrypted-media;fullscreen;picture-in-picture" allowfullscreen
                    style="position:absolute;inset:0;width:100%;height:100%;border:0"></iframe></div>`;
        }

        return `<video src="${escH(u)}" ${posterUrl ? `poster="${escH(posterUrl)}"` : ''}
            controls preload="metadata" playsinline
            style="width:100%;max-height:280px;display:block;background:#000;border-radius:10px;object-fit:cover"></video>`;
    }

    function buildMediaHtml(status) {
        if (!status) return '';
        const thumb = status.thumbnail_url;
        const video = status.evergreen_video_url;
        const poster = status.evergreen_video_thumbnail || thumb;
        if (video) return buildVideoEmbed(video, poster);
        if (thumb) return `<img src="${escH(thumb)}" alt="" style="width:100%;max-height:280px;display:block;object-fit:cover;border-radius:10px" loading="lazy">`;
        return '';
    }

    // ★ v2.6: Card mit (optionalem) Media direkt zur Render-Zeit
    function buildCard(roomId, mode, contextText, status) {
        const isLive = mode === 'join';
        const accentBg = isLive ? 'rgba(239,68,68,.08)' : 'rgba(99,102,241,.06)';
        const btnBg = isLive
            ? 'linear-gradient(135deg,#EF4444,#DC2626)'
            : 'linear-gradient(135deg,#10B981,#059669)';
        const btnLabel = isLive ? '🔴 Jetzt beitreten' : '✅ Platz reservieren';
        const pulseClass = isLive ? 'gc-card-pulse' : '';

        const mediaHtml = buildMediaHtml(status);
        const mediaStyle = mediaHtml ? '' : 'display:none';

        return `<div class="gc-card ${pulseClass}" data-gc-id="${roomId}" data-gc-mode="${mode}"
            style="border:1px solid var(--border,#e5e7eb);border-radius:14px;background:${accentBg};
            padding:14px;margin:10px 0;display:flex;flex-direction:column;gap:10px;overflow:hidden;">
            <div class="gc-card-media" style="${mediaStyle};border-radius:10px;overflow:hidden;margin:-4px -4px 4px -4px">${mediaHtml}</div>
            ${contextText ? `<div class="gc-card-meta" style="font-size:13px;color:var(--text-secondary,#6b7280);line-height:1.45;">${contextText}</div>` : ''}
            <button class="gc-card-btn" onclick="GcPostActions.${isLive ? 'goJoin' : 'register'}(${roomId}, this)"
                style="background:${btnBg};color:#fff;border:0;padding:11px 16px;border-radius:10px;
                font-size:14px;font-weight:600;cursor:pointer;width:100%;
                box-shadow:0 2px 8px rgba(0,0,0,.06);transition:transform .15s;">
                ${btnLabel}
            </button>
            <div class="gc-card-foot" style="text-align:center;font-size:12px;color:var(--text-muted,#9ca3af);">
                <span class="gc-count" data-gc-count="${roomId}">…</span>
            </div>
        </div>`;
    }

    // ★ v2.6: Robust — querySelector auf Card-Container (überlebt DOM-Re-Renders)
    function fillMedia(roomId, status) {
        const cards = document.querySelectorAll('.gc-card[data-gc-id="' + roomId + '"]');
        cards.forEach(card => {
            const el = card.querySelector('.gc-card-media');
            if (!el) return;
            if (el.querySelector('iframe, img, video')) return; // schon befüllt
            const html = buildMediaHtml(status);
            if (html) {
                el.innerHTML = html;
                el.style.display = 'block';
            }
        });
    }

    function removeSalespageBadge(contentEl) {
        const card = contentEl.closest('.cf-card, .feed-post, .post, [data-post-id]');
        if (!card) return;
        card.querySelectorAll('a[href^="/coaching/"], a[href*="/coaching/"]').forEach(a => {
            if (a.closest('.gc-card')) return;
            const wrap = a.parentElement;
            if (wrap && wrap.tagName === 'DIV' && wrap.children.length === 1) wrap.remove();
            else a.remove();
        });
    }

    // ★ v2.6: Status fetchen + cachen
    async function fetchStatus(roomId) {
        if (_statusCache[roomId]) return _statusCache[roomId];
        if (_pendingFetches[roomId]) return _pendingFetches[roomId];
        _pendingFetches[roomId] = (async () => {
            try {
                const res = await API.get('/group-coaching/' + roomId + '/rsvp-status');
                if (res) _statusCache[roomId] = res;
                return res;
            } catch (e) { return null; }
            finally { delete _pendingFetches[roomId]; }
        })();
        return _pendingFetches[roomId];
    }

    function patchCoachingPosts() {
        document.querySelectorAll('.post-content, .feed-post-content, [class*="post"] p, .card-body').forEach(el => {
            if (el.dataset.gcPatched) return;
            if (el.dataset.gcPatching) return;
            const html = el.innerHTML || '';

            const matchRsvp = html.match(/\[gc-rsvp:(\d+)\]/);
            const matchJoin = html.match(/\[gc-join:(\d+)\]/);
            const match = matchRsvp || matchJoin;
            if (!match) return;

            const roomId = match[1];
            const mode = matchJoin ? 'join' : 'rsvp';
            const contextRaw = html.replace(/\[gc-(rsvp|join):\d+\]/g, '').trim();
            const contextText = renderMd(contextRaw);

            // ★ v2.6: Status SYNC fetch — erst mit Daten rendern
            el.dataset.gcPatching = '1';

            const renderWithStatus = (status) => {
                el.innerHTML = buildCard(roomId, mode, contextText, status);
                el.dataset.gcPatched = '1';
                delete el.dataset.gcPatching;
                setTimeout(() => removeSalespageBadge(el), 0);
                if (status) updateCardCounter(roomId, status, mode);
            };

            // Cached → sofort sync
            if (_statusCache[roomId]) {
                renderWithStatus(_statusCache[roomId]);
                return;
            }

            // Nicht cached → Skeleton + async fetch + render
            el.innerHTML = buildCard(roomId, mode, contextText, null);
            el.dataset.gcPatched = '1';
            setTimeout(() => removeSalespageBadge(el), 0);

            fetchStatus(roomId).then(status => {
                delete el.dataset.gcPatching;
                if (!status) return;
                fillMedia(roomId, status);
                updateCardCounter(roomId, status, mode);
            });
        });
    }

    function updateCardCounter(roomId, status, mode) {
        const block = document.querySelector('.gc-card[data-gc-id="' + roomId + '"]');
        if (!block) return;
        const countEl = block.querySelector('[data-gc-count="' + roomId + '"]');
        const max = status.max_participants > 0 ? status.max_participants : '∞';
        const label = mode === 'rsvp' ? 'angemeldet' : 'dabei';
        if (countEl) countEl.textContent = `${status.participant_count}/${max} ${label}`;

        if (mode !== 'rsvp') return;
        const btn = block.querySelector('.gc-card-btn');
        if (!btn) return;
        if (status.room_status === 'live') {
            block.classList.add('gc-card-pulse');
            btn.innerHTML = '🔴 Jetzt beitreten';
            btn.style.background = 'linear-gradient(135deg,#EF4444,#DC2626)';
            btn.onclick = () => Router.navigate('/group-coaching/' + roomId);
        } else if (status.registered) {
            btn.innerHTML = '✅ Angemeldet — abmelden';
            btn.style.background = 'var(--bg-secondary,#f3f4f6)';
            btn.style.color = 'var(--text-primary,#111827)';
            btn.style.border = '1.5px solid var(--success,#10B981)';
            btn.onclick = () => GcPostActions.unregister(roomId, btn);
        }
    }

    function patchPlainLinks() {
        document.querySelectorAll('.post-content, .feed-post-content, .card-body').forEach(el => {
            if (el.dataset.gcLinkPatched) return;
            const html = el.innerHTML || '';
            if (html.includes('/group-coaching/') && !html.includes('gc-card') && !html.includes('href')) {
                el.innerHTML = html.replace(/(?:👉\s*)?(?:Jetzt beitreten:\s*)?\/group-coaching\/(\d+)/g, (_, id) =>
                    `<a href="#" onclick="Router.navigate('/group-coaching/${id}');return false;"
                        style="display:inline-block;background:var(--primary);color:#fff;padding:8px 14px;border-radius:8px;text-decoration:none;font-weight:600;margin-top:4px;">
                        👉 Zur Session</a>`
                );
                el.dataset.gcLinkPatched = '1';
            }
        });
    }

    window.GcPostActions = {
        async loadStatus(roomId) {
            // Cache invalidieren — wir wollen aktuelle Daten
            delete _statusCache[roomId];
            const res = await fetchStatus(roomId);
            if (!res) return;
            fillMedia(roomId, res);
            updateCardCounter(roomId, res, 'rsvp');
        },

        async register(roomId, btn) {
            btn.disabled = true;
            const orig = btn.innerHTML;
            btn.innerHTML = '⏳ ...';
            const res = await API.post('/group-coaching/' + roomId + '/register');
            if (res && res.success !== false) {
                Toast.success(res.waitlisted ? `Auf Warteliste (Pos. ${res.position})` : 'Platz reserviert!');
                this.loadStatus(roomId);
            } else {
                Toast.error((res && (res.message || res.error)) || 'Fehler');
                btn.disabled = false;
                btn.innerHTML = orig;
            }
        },

        async unregister(roomId, btn) {
            if (!confirm('Platz wirklich aufgeben?')) return;
            btn.disabled = true;
            btn.innerHTML = '⏳ ...';
            await API.del('/group-coaching/' + roomId + '/register');
            Toast.success('Abgemeldet');
            this.loadStatus(roomId);
        },

        goJoin(roomId) {
            Router.navigate('/group-coaching/' + roomId);
        }
    };

    const style = document.createElement('style');
    style.textContent = `
        @keyframes gc-card-pulse-anim {
            0%,100% { box-shadow: 0 0 0 0 rgba(239,68,68,.35); }
            50%     { box-shadow: 0 0 0 8px rgba(239,68,68,0); }
        }
        .gc-card-pulse { animation: gc-card-pulse-anim 2s infinite; }
        .gc-card-btn:hover { transform: translateY(-1px); }
        .gc-card-btn:active { transform: translateY(0); }
        @media (max-width: 480px) {
            .gc-card { padding: 12px; }
            .gc-card-btn { font-size: 14px; padding: 12px 14px; }
            .gc-card-media video, .gc-card-media img { max-height: 200px !important; }
        }
    `;
    document.head.appendChild(style);

    function runAll() {
        patchCoachingPosts();
        patchPlainLinks();
    }

    const obs = new MutationObserver(runAll);
    obs.observe(document.body, { childList: true, subtree: true });

    setTimeout(runAll, 500);
    if (typeof Router !== 'undefined' && Router.afterEach) {
        Router.afterEach(() => setTimeout(runAll, 300));
    }

})();
