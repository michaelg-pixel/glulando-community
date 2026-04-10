/**
 * glulando.de — ContentFlow Buttons Patch v8.0
 * v8.0: KI-Content Planner entfernt — nur Upload + Neu
 * Upload & Repurpose ist der einzige Content-Erstellungs-Flow
 */

(function() {
    const orig = window.PageAdminContentFlow;
    if (!orig) return;

    window.PageAdminContentFlow = async function(params, el) {
        await orig(params, el);

        const stratBtn = document.getElementById('acf-strategy');
        const apBtn = document.getElementById('acf-autopilot');
        if (stratBtn) stratBtn.style.display = 'none';
        if (apBtn) apBtn.style.display = 'none';

        const newBtn = document.getElementById('acf-new');
        if (!newBtn) return;

        if (!document.getElementById('acf-upload')) {
            const b = document.createElement('button');
            b.id = 'acf-upload'; b.className = 'btn btn-sm';
            b.style.cssText = 'background:linear-gradient(135deg,#10B981,#3B82F6);color:#fff;border:0;';
            b.innerHTML = '\u2B06\uFE0F Upload';
            b.addEventListener('click', () => window.ContentRepurpose?.open());
            newBtn.parentNode.insertBefore(b, newBtn);
        }

        // Repost + Score in Liste
        setTimeout(() => {
            document.querySelectorAll('#acf-list .card').forEach(card => {
                const editBtn = card.querySelector('.acf-edit');
                if (!editBtn || card.querySelector('.acf-repost')) return;
                const id = editBtn.dataset.id;
                const actionsCol = editBtn.parentNode;

                const repostBtn = document.createElement('button');
                repostBtn.className = 'btn btn-ghost btn-sm acf-repost';
                repostBtn.dataset.id = id;
                repostBtn.title = 'Repost';
                repostBtn.textContent = '\u267B\uFE0F';
                repostBtn.onclick = () => window.ContentRepost?.open(id);

                const scoreBtn = document.createElement('button');
                scoreBtn.className = 'btn btn-ghost btn-sm acf-score';
                scoreBtn.dataset.id = id;
                scoreBtn.title = 'Score';
                scoreBtn.textContent = '\uD83D\uDCCA';
                scoreBtn.onclick = () => window.ContentScore?.score(id);

                actionsCol.insertBefore(scoreBtn, editBtn);
                actionsCol.insertBefore(repostBtn, editBtn);
            });
        }, 500);
    };

    if (typeof Router !== 'undefined') Router.add('/admin/content', window.PageAdminContentFlow, {auth:true, admin:true});
})();
