/**
 * admin-courses-bundle-points-patch.js v1.0
 *
 * Ergaenzt das Bundle-Modal (/admin/courses, admin-courses.js) um das Feld
 * "⭐ Mit Punkten freischalten" — analog zum Kurs-Modal (points_unlock_cost).
 * Wird ueber den eigenen Endpoint gespeichert, damit admin-courses.js
 * unveraendert bleibt:
 *   GET  /admin/bundle-points/{id}
 *   POST /admin/bundle-points/{id}   { points_unlock_cost }
 *
 * Nur beim BEARBEITEN eines Bundles (neues Bundle hat noch keine ID).
 * Kein MutationObserver — Click-Delegation + kurzer Retry.
 * Mobile-optimiert.
 */
(function () {
    'use strict';

    var INPUT_ID = 'gl-bpa-input';
    var GROUP_ID = 'gl-bpa-group';

    function inject(bundleId, tries) {
        tries = tries || 0;
        if (document.getElementById(INPUT_ID)) return;

        var price = document.getElementById('bm-price');
        if (!price) {
            if (tries < 12) setTimeout(function () { inject(bundleId, tries + 1); }, 100);
            return;
        }

        // Grid-Container (Preis + DS24-ID) als Anker
        var grid = price.closest('.form-group');
        grid = (grid && grid.parentNode) ? grid.parentNode : null;
        if (!grid) return;

        var html =
            '<div class="form-group" id="' + GROUP_ID + '" style="background:var(--bg-secondary);border:1px solid var(--border);border-radius:8px;padding:12px">' +
                '<label class="form-label" style="display:flex;align-items:center;gap:6px;margin-bottom:4px">⭐ Mit Punkten freischalten</label>' +
                '<p class="text-xs text-muted" style="margin:0 0 8px">Member können das <strong>komplette Bundle</strong> mit gesammelten Punkten freischalten — alle enthaltenen Kurse werden dauerhaft freigeschaltet. <strong>0 = aus.</strong></p>' +
                '<input class="form-input" type="number" min="0" step="1" id="' + INPUT_ID + '" value="0" placeholder="z.B. 5000">' +
            '</div>';
        grid.insertAdjacentHTML('afterend', html);

        // aktuellen Wert laden
        (async function () {
            try {
                var res = await API.get('/admin/bundle-points/' + bundleId);
                var inp = document.getElementById(INPUT_ID);
                if (res && inp) inp.value = parseInt(res.points_unlock_cost, 10) || 0;
            } catch (e) { /* fail-silent: Feld bleibt 0 */ }
        })();

        bindSave(bundleId);
    }

    function bindSave(bundleId) {
        var btn = document.getElementById('bm-save');
        if (!btn || btn.dataset.glBpaBound === '1') return;
        btn.dataset.glBpaBound = '1';

        btn.addEventListener('click', function () {
            var inp = document.getElementById(INPUT_ID);
            if (!inp) return;
            var name = (document.getElementById('bm-name') || {}).value || '';
            if (!name.trim()) return; // Haupt-Save bricht ohnehin ab
            var cost = Math.max(0, parseInt(inp.value, 10) || 0);
            API.post('/admin/bundle-points/' + bundleId, { points_unlock_cost: cost })
                .catch(function () { try { Toast.error('Punkte-Kosten nicht gespeichert'); } catch (e) {} });
        }, true); // capture: laeuft vor dem Schliessen des Modals
    }

    document.addEventListener('click', function (e) {
        var t = e.target;
        if (!t || !t.closest) return;
        var edit = t.closest('.b-edit');
        if (!edit) return;
        var id = parseInt(edit.dataset.id, 10) || 0;
        if (id > 0) setTimeout(function () { inject(id, 0); }, 0);
    }, true);
})();
