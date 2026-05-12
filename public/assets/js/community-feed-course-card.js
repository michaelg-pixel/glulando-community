/**
 * glulando — Community Feed Course Card v1.0
 *
 * Erweitert Feed-Posts mit linked_type='course' bzw. 'course_bundle' um eine
 * schicke Verkaufs-Karte (Thumbnail, Headline, Bullets, Preis, CTA).
 *
 * Strategie: Lokaler Cache aller publizierten Kurse + Bundles (einmaliger
 * Fetch via /courses), kein zusaetzlicher API-Hit pro Post. MutationObserver
 * faengt nachgeladene Posts (infinite scroll, /feed-Patch).
 *
 * Mobile-optimiert
 */
(function () {
    if (window.__glCourseCardInit) return;
    window.__glCourseCardInit = true;

    let cache = null;
    let cacheTime = 0;
    let cachePromise = null;
    const CACHE_TTL = 60 * 1000; // 60s

    async function loadCache() {
        const now = Date.now();
        if (cache && (now - cacheTime) < CACHE_TTL) return cache;
        if (cachePromise) return cachePromise;
        cachePromise = (async () => {
            try {
                const res = await API.get('/courses');
                cache = {
                    courses: {},
                    bundles: {},
                };
                (res?.courses || []).forEach(c => { cache.courses[c.id] = c; });
                (res?.bundles || []).forEach(b => { cache.bundles[b.id] = b; });
                cacheTime = Date.now();
            } catch (e) {
                cache = { courses: {}, bundles: {} };
            }
            cachePromise = null;
            return cache;
        })();
        return cachePromise;
    }

    function fmtPrice(eur) {
        const n = parseFloat(eur) || 0;
        return n.toLocaleString('de-DE', { style: 'currency', currency: 'EUR' });
    }

    function escapeHtml(s) {
        if (window.H && typeof H.esc === 'function') return H.esc(s);
        return String(s).replace(/[&<>"']/g, c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]));
    }

    function renderCard(item, isBundle, hasAccess) {
        const id = item.id;
        const slug = item.slug || '';
        const title = item.title || (isBundle ? 'Bundle' : 'Kurs');
        const headline = !isBundle ? (item.sales_headline || '') : '';
        const thumb = item.thumbnail_url || '';
        const price = parseFloat(item.price || 0);
        const bullets = (() => {
            if (!item.sales_bullets) return [];
            try { return typeof item.sales_bullets === 'string' ? JSON.parse(item.sales_bullets) : item.sales_bullets; }
            catch { return []; }
        })();

        const detailUrl = isBundle ? `#/bundles/${encodeURIComponent(slug)}` : `#/courses/${encodeURIComponent(slug)}`;
        const learnUrl = `#/courses/${encodeURIComponent(slug)}/learn`;
        const ctaLabel = hasAccess ? '▶ Kurs öffnen' : (price > 0 ? `🎓 Jetzt für ${fmtPrice(price)} kaufen →` : '🎓 Jetzt starten →');
        const ctaHref = hasAccess ? learnUrl : detailUrl;

        const thumbHtml = thumb
            ? `<img src="${escapeHtml(thumb)}" alt="" style="width:100%;height:160px;object-fit:cover;display:block">`
            : `<div style="height:160px;background:linear-gradient(135deg,#4f46e5,#8b5cf6);display:flex;align-items:center;justify-content:center;font-size:42px;color:#fff">${isBundle ? '📦' : '🎓'}</div>`;

        const bundleBadge = isBundle ? '<div style="position:absolute;top:10px;left:10px;background:#f59e0b;color:#fff;padding:3px 10px;border-radius:12px;font-size:11px;font-weight:700;letter-spacing:.3px">BUNDLE</div>' : '';
        const accessBadge = hasAccess ? '<div style="position:absolute;top:10px;right:10px;background:rgba(16,185,129,.95);color:#fff;padding:3px 10px;border-radius:12px;font-size:11px;font-weight:700">✓ Gekauft</div>' : '';

        const bulletsHtml = bullets.length > 0
            ? `<ul style="margin:8px 0 12px;padding:0;list-style:none;font-size:13px;line-height:1.6">
                ${bullets.slice(0, 4).map(b => `<li style="padding:2px 0 2px 20px;position:relative">
                    <span style="position:absolute;left:0;color:#10b981;font-weight:bold">✓</span>${escapeHtml(b)}
                </li>`).join('')}
            </ul>` : '';

        return `<div class="gl-course-card" style="margin:10px 0 4px;border:1px solid var(--border,#e5e7eb);border-radius:12px;overflow:hidden;background:var(--bg-card,#fff)">
            <a href="${ctaHref}" data-link style="text-decoration:none;color:inherit;display:block;position:relative">
                ${thumbHtml}
                ${bundleBadge}
                ${accessBadge}
            </a>
            <div style="padding:12px 14px">
                <a href="${ctaHref}" data-link style="text-decoration:none;color:inherit">
                    <strong style="font-size:15px;display:block;line-height:1.3;color:var(--text,#1f2937)">${escapeHtml(title)}</strong>
                    ${headline ? `<div style="font-size:13px;color:var(--text-muted,#6b7280);margin-top:3px;line-height:1.4">${escapeHtml(headline)}</div>` : ''}
                </a>
                ${bulletsHtml}
                <a href="${ctaHref}" data-link style="display:block;text-align:center;padding:12px 16px;background:var(--primary,#4f46e5);color:#fff;border-radius:8px;text-decoration:none;font-weight:600;font-size:14px;margin-top:4px">
                    ${ctaLabel}
                </a>
            </div>
        </div>`;
    }

    async function enhancePost(card) {
        if (card.dataset.glCourseEnhanced === '1') return;

        // linked_type aus dem Post-Object lesen
        // Strategie: prüfe DOM nach existierendem Salespage-Badge oder via API
        // Hier: Wir holen die Post-Daten aus dem nächsten /posts/{id} bedarf,
        // ABER: zur Effizienz nutzen wir das salespage-anchor des renderSalespageBadge
        // als Indikator. Stattdessen: pruefe ob Post bereits linked_type-Info hat.

        const postId = card.dataset.postId || card.querySelector('[data-post-id]')?.dataset.postId;
        if (!postId) return;

        // Suche ein evtl. schon vorhandenes linked-Badge (renderSalespageBadge)
        // Bestes Signal: post-content enthaelt Hinweis oder linked_type ist als data-Attribut da
        let linkedType = card.dataset.linkedType;
        let linkedId = card.dataset.linkedId;

        // Fallback: Post via API holen (selten - nur fuer Posts ohne data-Attribute)
        if (!linkedType) {
            try {
                const r = await API.get(`/posts/${postId}`);
                linkedType = r?.linked_type;
                linkedId = r?.linked_id;
                if (linkedType) {
                    card.dataset.linkedType = linkedType;
                    card.dataset.linkedId = String(linkedId);
                }
            } catch { return; }
        }

        if (linkedType !== 'course' && linkedType !== 'course_bundle') {
            card.dataset.glCourseEnhanced = '1';
            return;
        }

        const data = await loadCache();
        const isBundle = linkedType === 'course_bundle';
        const item = isBundle ? data.bundles[linkedId] : data.courses[linkedId];
        if (!item) { card.dataset.glCourseEnhanced = '1'; return; }

        // Pruefen ob Member Zugang hat (nur fuer Kurse, nicht Bundles)
        const hasAccess = !isBundle && !!item.has_access;

        // Bestehendes Salespage-Badge entfernen (falls vorhanden)
        const oldBadge = card.querySelector('a[data-link][style*="linear-gradient"]')?.closest('div');
        if (oldBadge && oldBadge.parentNode) {
            // Vorsichtig: nur entfernen wenn es wirklich der Salespage-Badge ist (LINKED_ICONS)
            const txt = oldBadge.textContent || '';
            if (txt.includes('Zum Kurs') || txt.includes('Zum Bundle')) oldBadge.remove();
        }

        // Card-Render hinzufuegen NACH dem Content, vor den Stats
        const stats = card.querySelector('.cf-card-stats');
        const cardHtml = renderCard(item, isBundle, hasAccess);
        const wrap = document.createElement('div');
        wrap.innerHTML = cardHtml;
        if (stats) {
            stats.parentNode.insertBefore(wrap.firstElementChild, stats);
        } else {
            card.appendChild(wrap.firstElementChild);
        }

        card.dataset.glCourseEnhanced = '1';
    }

    function scanAndEnhance(root = document) {
        const cards = root.querySelectorAll('.cf-card.feed-post:not([data-gl-course-enhanced])');
        cards.forEach(c => enhancePost(c));
    }

    // Initial-Scan + Observer fuer nachgeladene Posts
    function init() {
        scanAndEnhance();
        const feedList = document.querySelector('#cf-feed-list, .cf-feed-list, .feed-list');
        if (feedList) {
            new MutationObserver(muts => {
                for (const m of muts) {
                    m.addedNodes.forEach(n => {
                        if (n.nodeType === 1) {
                            if (n.classList?.contains('feed-post')) enhancePost(n);
                            else scanAndEnhance(n);
                        }
                    });
                }
            }).observe(feedList, { childList: true, subtree: true });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    // Nach jedem Route-Wechsel (SPA) erneut scannen
    if (window.Router && Router.afterRoute) {
        Router.afterRoute(() => setTimeout(scanAndEnhance, 200));
    } else {
        // Fallback: alle 2s scannen (sehr leichtgewichtig durch :not-Selector)
        setInterval(scanAndEnhance, 2000);
    }
})();
