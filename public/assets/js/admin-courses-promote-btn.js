/**
 * glulando — Admin Courses Promote Button v1.2
 * v1.2: + Mini-Menue: "Als Admin posten" oder "KI-Experte empfiehlt"
 * v1.1: Sucht nach .c-edit/.b-edit Buttons als Anker
 */
(function () {
    if (window.__glAdminCoursePromoBtn) return;
    window.__glAdminCoursePromoBtn = true;

    const FLAG = 'data-gl-promote-added';

    function showMenu(btn, kind, id) {
        // Existierendes Menu schließen
        document.querySelectorAll('.gl-promote-menu').forEach(m => m.remove());

        const rect = btn.getBoundingClientRect();
        const menu = document.createElement('div');
        menu.className = 'gl-promote-menu';
        menu.style.cssText = `position:fixed;top:${rect.bottom + 6}px;left:${Math.max(8, rect.left - 120)}px;background:var(--bg-card,#fff);border:1px solid var(--border,#e5e7eb);border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,.12);z-index:9999;min-width:220px;overflow:hidden`;
        menu.innerHTML = `
            <button class="gl-promo-opt" data-mode="admin" style="width:100%;text-align:left;background:none;border:none;padding:10px 14px;font-size:13px;cursor:pointer;display:flex;align-items:center;gap:10px;color:var(--text);font-family:inherit">
                <span style="font-size:18px">👤</span>
                <div><strong style="display:block;font-size:13px">Als Admin posten</strong><span style="font-size:11px;color:var(--text-muted)">Mit deinem Namen</span></div>
            </button>
            <button class="gl-promo-opt" data-mode="expert" style="width:100%;text-align:left;background:none;border:none;padding:10px 14px;font-size:13px;cursor:pointer;display:flex;align-items:center;gap:10px;color:var(--text);font-family:inherit;border-top:1px solid var(--border,#e5e7eb)">
                <span style="font-size:18px">🤖</span>
                <div><strong style="display:block;font-size:13px">KI-Experte empfiehlt</strong><span style="font-size:11px;color:var(--text-muted)">Organischer Post (max. 3/Woche)</span></div>
            </button>
        `;
        document.body.appendChild(menu);

        menu.querySelectorAll('.gl-promo-opt').forEach(opt => {
            opt.onmouseover = () => opt.style.background = 'var(--bg-hover,#f3f4f6)';
            opt.onmouseout = () => opt.style.background = 'none';
            opt.onclick = async () => {
                const mode = opt.dataset.mode;
                menu.remove();
                await runPromote(btn, kind, id, mode);
            };
        });

        // Klick außerhalb schließt
        setTimeout(() => {
            const closer = (e) => {
                if (!menu.contains(e.target) && e.target !== btn) {
                    menu.remove();
                    document.removeEventListener('click', closer);
                }
            };
            document.addEventListener('click', closer);
        }, 50);
    }

    async function runPromote(btn, kind, id, mode) {
        const label = kind === 'bundle' ? 'Bundle' : 'Kurs';
        const isExpert = mode === 'expert';
        const confirmMsg = isExpert
            ? `Soll ein KI-Experte aus deiner Community diesen ${label} im Feed empfehlen?\n\nLimit: max. 3 KI-Empfehlungen pro Woche.`
            : `Diesen ${label} als Verkaufs-Post im Community-Feed veröffentlichen?`;
        if (!confirm(confirmMsg)) return;

        btn.disabled = true;
        const orig = btn.innerHTML;
        btn.innerHTML = '⏳';

        const base = kind === 'bundle' ? `/admin/courses/bundles/${id}` : `/admin/courses/${id}`;
        const path = isExpert ? `${base}/promote-by-expert` : `${base}/promote`;

        try {
            const res = await API.post(path, {});
            if (res && (res.post_id || res.data?.post_id)) {
                btn.innerHTML = '✓';
                btn.style.background = 'rgba(16,185,129,.1)';
                btn.style.borderColor = 'rgba(16,185,129,.3)';
                btn.style.color = '#10b981';
                if (window.Toast) {
                    const expertName = res.expert_name || res.data?.expert_name;
                    Toast.success(isExpert && expertName
                        ? `🤖 ${expertName} hat den ${label} empfohlen`
                        : 'Im Community-Feed veröffentlicht');
                }
                setTimeout(() => {
                    btn.disabled = false;
                    btn.innerHTML = orig;
                    btn.style.background = 'rgba(79,70,229,.08)';
                    btn.style.borderColor = 'rgba(79,70,229,.2)';
                    btn.style.color = '#4f46e5';
                }, 3500);
            } else {
                btn.disabled = false;
                btn.innerHTML = orig;
                if (window.Toast) Toast.error(res?.message || 'Fehler');
            }
        } catch (err) {
            btn.disabled = false;
            btn.innerHTML = orig;
            const msg = err?.message || err?.data?.message || 'Fehler beim Veröffentlichen';
            if (window.Toast) Toast.error(msg);
        }
    }

    function makeBtn(kind, id) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-ghost gl-promote-btn';
        btn.dataset.id = String(id);
        btn.title = 'Im Community-Feed veröffentlichen';
        btn.style.cssText = 'padding:6px 8px;font-size:12px;background:rgba(79,70,229,.08);border:1px solid rgba(79,70,229,.2);color:#4f46e5';
        btn.innerHTML = '📣';
        btn.onclick = (e) => {
            e.preventDefault();
            e.stopPropagation();
            showMenu(btn, kind, id);
        };
        return btn;
    }

    function scan(root = document) {
        root.querySelectorAll('.c-edit[data-id]').forEach(editBtn => {
            const actions = editBtn.parentElement;
            if (!actions || actions.hasAttribute(FLAG)) return;
            const id = parseInt(editBtn.dataset.id, 10);
            if (!id) return;
            const delBtn = actions.querySelector('.c-del[data-id]');
            const promo = makeBtn('course', id);
            if (delBtn) actions.insertBefore(promo, delBtn);
            else actions.appendChild(promo);
            actions.setAttribute(FLAG, '1');
        });
        root.querySelectorAll('.b-edit[data-id]').forEach(editBtn => {
            const actions = editBtn.parentElement;
            if (!actions || actions.hasAttribute(FLAG)) return;
            const id = parseInt(editBtn.dataset.id, 10);
            if (!id) return;
            const delBtn = actions.querySelector('.b-del[data-id]');
            const promo = makeBtn('bundle', id);
            if (delBtn) actions.insertBefore(promo, delBtn);
            else actions.appendChild(promo);
            actions.setAttribute(FLAG, '1');
        });
    }

    function init() {
        scan();
        new MutationObserver(muts => {
            for (const m of muts) {
                m.addedNodes.forEach(n => {
                    if (n.nodeType !== 1) return;
                    scan(n);
                });
            }
        }).observe(document.body, { childList: true, subtree: true });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
