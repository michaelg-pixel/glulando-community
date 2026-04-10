/**
 * glulando.de — ContentFlow Buttons Patch v7.0
 * v7.0: Reel/Story/Toolkit/Pipeline entfernt — Upload & Repurpose ersetzt alles
 * Buttons: Upload, KI-Content, Vorlagen, Brand Kit, Neu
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

        const btns = [
            { id:'acf-upload', label:'\u2B06\uFE0F Upload', bg:'linear-gradient(135deg,#10B981,#3B82F6)', fn:()=>window.ContentRepurpose?.open() },
            { id:'acf-ki-content', label:'\uD83D\uDE80 KI-Content', bg:'linear-gradient(135deg,#8B5CF6,#EC4899)', fn:()=>window.KiContentCreator?.open() },
        ];

        btns.forEach(cfg => {
            if (document.getElementById(cfg.id)) return;
            const b = document.createElement('button');
            b.id = cfg.id; b.className = 'btn btn-sm';
            b.style.cssText = `background:${cfg.bg};color:#fff;border:0;`;
            b.innerHTML = cfg.label;
            b.addEventListener('click', cfg.fn);
            newBtn.parentNode.insertBefore(b, newBtn);
        });

        // Secondary row: Vorlagen, Brand Kit
        const header = el.querySelector('.flex.justify-between');
        if (header && !document.getElementById('acf-sec-row')) {
            const secRow = document.createElement('div');
            secRow.id = 'acf-sec-row';
            secRow.className = 'flex gap-2 flex-wrap mb-2';
            secRow.style.cssText = 'margin-top:-8px;';
            secRow.innerHTML = `
                <button class="btn btn-ghost btn-sm" id="acf-captions">\uD83D\uDCDD Vorlagen</button>
                <button class="btn btn-ghost btn-sm" id="acf-brandkit">\uD83C\uDFA8 Brand Kit</button>`;
            header.after(secRow);
            document.getElementById('acf-captions').onclick = () => window.CaptionTemplates?.open();
            document.getElementById('acf-brandkit').onclick = () => window.ContentBrandKit?.open();
        }

        // Inject Repost + Score buttons into content list items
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
