/**
 * glulando — Member Course Certificate Patch v1.0
 *
 * Zeigt im Course-Player (/courses/{slug}/learn) einen "Zertifikat
 * herunterladen"-Button sobald der Member alle Lektionen abgeschlossen hat
 * UND fuer den Kurs ein Zertifikat aktiviert ist.
 *
 * Strategy: MutationObserver beobachtet Player-Page. Bei Fortschritt 100%
 * wird ein POST /courses/{slug}/certificate getriggert und das Zertifikat
 * in neuem Tab geoeffnet (= Print-View).
 *
 * Mobile-optimiert
 */
(function () {
    if (window.__glMemberCourseCertPatch) return;
    window.__glMemberCourseCertPatch = true;

    function getSlugFromUrl() {
        // Routen-Pattern: /courses/{slug}/learn  (Hash- oder Path-basiert)
        const path = window.location.hash || window.location.pathname;
        const m = path.match(/\/courses\/([^\/]+)\/learn/);
        return m ? decodeURIComponent(m[1]) : null;
    }

    function findProgressEl() {
        // Suche nach Progress-Anzeige (gemeinsamer Selektor in member-course-player.js)
        return document.querySelector('[data-course-progress], .course-progress-pct, .player-progress-pct');
    }

    function getProgressPercent() {
        const el = findProgressEl();
        if (el) {
            const v = parseInt(el.dataset.progress || el.textContent || '0', 10);
            if (!isNaN(v)) return v;
        }
        // Fallback: zaehle completed-Lektionen im DOM
        const total = document.querySelectorAll('[data-lesson-id]').length;
        if (total === 0) return 0;
        const done = document.querySelectorAll('[data-lesson-id].completed, [data-lesson-completed="1"]').length;
        return Math.round(done / total * 100);
    }

    let injecting = false;
    let injected = false;

    async function maybeInject() {
        if (injecting || injected) return;
        const slug = getSlugFromUrl();
        if (!slug) return;
        const pct = getProgressPercent();
        if (pct < 100) return;

        injecting = true;
        try {
            const res = await API.post(`/courses/${encodeURIComponent(slug)}/certificate`, {});
            if (res && (res.url || res.data?.url)) {
                injectButton(res.url || res.data.url, !!(res.already_issued || res.data?.already_issued));
                injected = true;
            }
        } catch (e) {
            // Wenn 422 "alle Lektionen abschliessen" - kein Fehler-Toast (kommt nochmal beim nächsten Polling)
            console.warn('[Cert] not ready', e);
        }
        injecting = false;
    }

    function injectButton(url, alreadyIssued) {
        if (document.querySelector('.gl-cert-cta')) return;

        // Wo plazieren? Oben im Player-Container oder unter Progress
        const anchor = document.querySelector('.course-player, .player-container, #course-player, [data-course-player]')
            || document.querySelector('main')
            || document.body;

        const banner = document.createElement('div');
        banner.className = 'gl-cert-cta';
        banner.style.cssText = 'background:linear-gradient(135deg,#fef3c7,#fde68a);border:1px solid #fcd34d;border-radius:12px;padding:16px 18px;margin:12px 0;display:flex;align-items:center;gap:14px;flex-wrap:wrap;animation:glFadeIn .4s ease';
        banner.innerHTML = `
            <div style="font-size:34px;line-height:1">🎓</div>
            <div style="flex:1;min-width:200px">
                <div style="font-weight:700;font-size:15px;color:#78350f;margin-bottom:2px">Glueckwunsch!</div>
                <div style="font-size:13px;color:#92400e">Du hast den Kurs abgeschlossen. Hol dir jetzt dein Zertifikat.</div>
            </div>
            <a href="${url}" target="_blank" rel="noopener" style="background:#92400e;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none;font-weight:600;font-size:14px;white-space:nowrap;display:inline-flex;align-items:center;gap:6px">
                📄 Zertifikat ${alreadyIssued ? 'anzeigen' : 'anfordern'}
            </a>
        `;

        // Style-Injection einmalig
        if (!document.getElementById('gl-cert-anim')) {
            const s = document.createElement('style');
            s.id = 'gl-cert-anim';
            s.textContent = '@keyframes glFadeIn{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:translateY(0)}}';
            document.head.appendChild(s);
        }

        // Vorne im Anchor einfuegen
        if (anchor.firstChild) anchor.insertBefore(banner, anchor.firstChild);
        else anchor.appendChild(banner);
    }

    function watch() {
        // Initial-Check + Re-Check bei jeder DOM-Aenderung im Player
        maybeInject();
        const obs = new MutationObserver(() => {
            // Reset wenn URL geaendert (z.B. zu anderem Kurs)
            const currentSlug = getSlugFromUrl();
            if (currentSlug !== window.__glCertCurSlug) {
                window.__glCertCurSlug = currentSlug;
                injected = false;
                const existing = document.querySelector('.gl-cert-cta');
                if (existing) existing.remove();
            }
            maybeInject();
        });
        obs.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-progress', 'data-lesson-completed'] });

        // Hash-Wechsel als Trigger
        window.addEventListener('hashchange', () => {
            injected = false;
            const existing = document.querySelector('.gl-cert-cta');
            if (existing) existing.remove();
            setTimeout(maybeInject, 300);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', watch);
    } else {
        watch();
    }
})();
