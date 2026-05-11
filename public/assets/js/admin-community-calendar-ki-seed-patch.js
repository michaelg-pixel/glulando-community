/**
 * glulando — admin-community-calendar KI-Seeding-Patch v1.0 (11.05.2026)
 *
 * Erweitert admin-community-calendar.js um:
 *   1. Lila-Faerbung fuer KI-generierte Posts (is_ai_generated=1) via CSS-Marker
 *   2. Header-Button "🗑️ Alle KI-Posts loeschen" — erscheint nur wenn KI-Posts
 *      im aktuellen Monat existieren. Bulk-DELETE-Aufruf an
 *      DELETE /admin/scheduled-posts/bulk?source=signup_30day_seed.
 *   3. Toast-Hinweis beim ersten Oeffnen des Kalenders (localStorage-Flag).
 *
 * Implementierung als isolierter Patch — modifiziert NICHT die Core-Datei.
 * Hookt sich an API.get('/admin/scheduled-posts?month=...') und markiert dann
 * DOM-Posts via data-ai-seeded="1". Reagiert auch via MutationObserver fuer
 * Edge-Cases (Drag&Drop-Refresh ohne neuen API-Call).
 *
 * Laedt nach admin-community-calendar.js (Reihenfolge in scripts.json).
 */
(function(){
    if (window.__glCalKiSeedPatchLoaded) return;
    window.__glCalKiSeedPatchLoaded = true;

    // ─── CSS injizieren ───
    if (!document.getElementById('gl-cal-ki-seed-style')) {
        const style = document.createElement('style');
        style.id = 'gl-cal-ki-seed-style';
        style.textContent = ''
            + '.cal-post[data-ai-seeded="1"]{background:rgba(168,85,247,.18)!important;border-left-color:#a855f7!important}'
            + '.cal-post[data-ai-seeded="1"]:hover{background:rgba(168,85,247,.28)!important}'
            + '.cal-post[data-ai-seeded="1"]::before{content:"🤖 "}'
            + '.btn-cal-ki-bulk-del{background:rgba(239,68,68,.08)!important;color:#dc2626!important;border:1px solid rgba(239,68,68,.2)!important;border-radius:10px}'
            + '.btn-cal-ki-bulk-del:hover{background:rgba(239,68,68,.15)!important}'
            + '@media(max-width:768px){.btn-cal-ki-bulk-del{font-size:11px!important;padding:5px 8px!important}}';
        document.head.appendChild(style);
    }

    // ─── State pro Monat ───
    let kiPostIds = new Set();         // alle KI-Post-IDs (auch published)
    let kiPendingCount = 0;            // nur scheduled/draft — Anzahl fuer Loesch-Button

    // ─── API-Hook: GET /admin/scheduled-posts?month=YYYY-MM ───
    if (window.API && typeof window.API.get === 'function' && !window.API.__glCalKiHooked) {
        const origGet = window.API.get.bind(window.API);
        window.API.get = function(path) {
            const args = Array.prototype.slice.call(arguments);
            const isCalEp = typeof path === 'string' && path.indexOf('/admin/scheduled-posts?month=') === 0;
            const p = origGet.apply(null, args);
            if (!isCalEp || !p || typeof p.then !== 'function') return p;
            return p.then(function(res){
                try {
                    kiPostIds = new Set();
                    kiPendingCount = 0;
                    const cal = (res && res.calendar) || {};
                    Object.keys(cal).forEach(function(day){
                        (cal[day] || []).forEach(function(post){
                            const isKi = post && (post.is_ai_generated === 1
                                || (typeof post.seeding_source === 'string' && post.seeding_source.indexOf('signup_30day_seed') === 0));
                            if (!isKi) return;
                            kiPostIds.add(String(post.id));
                            if (post.status === 'scheduled' || post.status === 'draft') kiPendingCount++;
                        });
                    });
                    setTimeout(applyKiMarkers, 30);
                    setTimeout(applyKiMarkers, 200);
                    setTimeout(injectBulkDeleteBtn, 80);
                    setTimeout(maybeShowFirstTimeToast, 500);
                } catch (e) { /* silent */ }
                return res;
            });
        };
        window.API.__glCalKiHooked = true;
    }

    // ─── DOM-Markierung ───
    function applyKiMarkers(){
        const posts = document.querySelectorAll('.cal-post[data-id]');
        posts.forEach(function(el){
            const id = String(el.getAttribute('data-id') || '');
            if (kiPostIds.has(id)) el.setAttribute('data-ai-seeded', '1');
            else if (el.hasAttribute('data-ai-seeded')) el.removeAttribute('data-ai-seeded');
        });
    }

    // ─── Bulk-Delete-Button ───
    function injectBulkDeleteBtn(){
        const headerBtns = document.querySelector('.cal-header-btns');
        if (!headerBtns) return;
        let btn = document.getElementById('cal-ki-bulk-del');
        if (kiPendingCount > 0) {
            if (!btn) {
                btn = document.createElement('button');
                btn.id = 'cal-ki-bulk-del';
                btn.type = 'button';
                btn.className = 'btn btn-sm btn-cal-ki-bulk-del';
                btn.title = 'Loescht alle noch nicht veroeffentlichten KI-Posts. Bereits gepostete bleiben.';
                btn.addEventListener('click', onBulkDelete);
                const newPostBtn = document.getElementById('cal-new-post');
                if (newPostBtn && newPostBtn.parentNode === headerBtns) {
                    headerBtns.insertBefore(btn, newPostBtn);
                } else {
                    headerBtns.appendChild(btn);
                }
            }
            btn.innerHTML = '🗑️ KI-Posts loeschen (' + kiPendingCount + ')';
        } else if (btn) {
            btn.remove();
        }
    }

    function onBulkDelete(){
        const count = kiPendingCount;
        if (count === 0) return;
        const msg = 'Moechtest du wirklich alle ' + count + ' noch nicht veroeffentlichten KI-Posts loeschen?'
                  + '\n\nBereits veroeffentlichte Beitraege bleiben unangetastet.';
        if (!confirm(msg)) return;
        const btn = document.getElementById('cal-ki-bulk-del');
        if (btn) { btn.disabled = true; btn.innerHTML = '⏳ Loesche...'; }
        if (!window.API || typeof window.API.del !== 'function') {
            if (window.Toast) Toast.error('API nicht verfuegbar');
            return;
        }
        window.API.del('/admin/scheduled-posts/bulk?source=signup_30day_seed').then(function(res){
            const deleted = (res && typeof res.deleted === 'number') ? res.deleted : count;
            if (window.Toast) Toast.success('✅ ' + deleted + ' KI-Posts geloescht');
            // Monat-Reload via Prev+Next-Trick (loest loadMonth() im Original-Code aus)
            const prev = document.getElementById('cal-prev');
            const next = document.getElementById('cal-next');
            if (prev && next) {
                prev.click();
                setTimeout(function(){ next.click(); }, 80);
            } else if (window.Router && typeof Router.navigate === 'function') {
                Router.navigate('/admin/community-calendar');
            } else {
                location.reload();
            }
        }).catch(function(err){
            if (btn) { btn.disabled = false; btn.innerHTML = '🗑️ KI-Posts loeschen (' + count + ')'; }
            if (window.Toast) Toast.error('Fehler: ' + ((err && err.message) || 'Loeschen fehlgeschlagen'));
        });
    }

    // ─── Toast beim ersten Oeffnen ───
    function maybeShowFirstTimeToast(){
        if (kiPendingCount === 0) return;
        const key = 'gl_cal_ki_hint_seen_v1';
        try {
            if (localStorage.getItem(key)) return;
            localStorage.setItem(key, '1');
        } catch(_) {}
        if (window.Toast && typeof Toast.info === 'function') {
            Toast.info('📅 Deine ersten 30 Tage Posts sind vorbereitet — die lila Eintraege sind KI-generiert. Klick einen Post an um ihn anzupassen, bevor er live geht.');
        }
    }

    // ─── MutationObserver: Drag&Drop-Refresh ohne API-Call abfangen ───
    let obsTimer = null;
    const obs = new MutationObserver(function(muts){
        let touched = false;
        for (let i = 0; i < muts.length; i++) {
            const m = muts[i];
            for (let j = 0; j < m.addedNodes.length; j++) {
                const n = m.addedNodes[j];
                if (n.nodeType !== 1) continue;
                if ((n.classList && n.classList.contains('cal-post'))
                    || (n.querySelector && n.querySelector('.cal-post'))) {
                    touched = true; break;
                }
            }
            if (touched) break;
        }
        if (!touched) return;
        if (obsTimer) clearTimeout(obsTimer);
        obsTimer = setTimeout(function(){
            applyKiMarkers();
            injectBulkDeleteBtn();
        }, 60);
    });
    obs.observe(document.body, { childList: true, subtree: true });
})();
