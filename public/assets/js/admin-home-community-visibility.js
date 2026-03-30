/**
 * admin-home-community-visibility.js v1.0
 * Lets admin change community visibility (public/paid/secret)
 * from the community list context menu or settings.
 * Subdomain is shown as read-only (cannot change).
 */
(function(){
'use strict';

var VIS = [
    {key:'public', ico:'\uD83C\uDF0D', label:'\u00D6ffentlich',  desc:'Jeder kann beitreten und die Community entdecken.'},
    {key:'paid',   ico:'\uD83D\uDCB0', label:'Kostenpflichtig',  desc:'Sichtbar, aber Beitritt kostet Geld.'},
    {key:'secret', ico:'\uD83D\uDD12', label:'Geheim',           desc:'Unsichtbar f\u00fcr andere. Nur per Einladung erreichbar.'}
];

/**
 * Open visibility editor modal
 * @param {number} webappId
 * @param {string} currentVis - current visibility value
 * @param {string} subdomain  - read-only display
 * @param {function} onDone   - callback after save
 */
window.__ahcOpenVisibility = function(webappId, currentVis, subdomain, onDone) {
    if (document.getElementById('ahc-vis-modal')) return;
    var selected = currentVis || 'public';

    var ov = document.createElement('div');
    ov.id = 'ahc-vis-modal'; ov.className = 'modal-overlay';
    ov.addEventListener('click', function(e){ if(e.target===ov) ov.remove(); });
    document.body.appendChild(ov);
    draw();

    function draw() {
        ov.innerHTML = '<div class="modal" style="max-width:440px;max-height:90vh;overflow-y:auto">' +
            '<div class="modal-header"><h3>Sichtbarkeit \u00E4ndern</h3>' +
            '<button class="btn btn-ghost btn-sm" id="ahcv-close">&#10005;</button></div>' +
            '<div class="modal-body" style="padding:20px 24px">' +

            /* Subdomain read-only */
            '<div style="display:flex;align-items:center;gap:8px;padding:10px 14px;border-radius:10px;background:var(--bg-hover,#f1f5f9);margin-bottom:16px">' +
            '<span style="font-size:14px">\uD83C\uDF10</span>' +
            '<span style="font-size:13px;font-weight:600;color:var(--text,#1e293b)">' + H.esc(subdomain || '') + '.glulando.de</span>' +
            '<span style="margin-left:auto;font-size:11px;color:var(--text-muted,#94a3b8);font-style:italic">nicht \u00E4nderbar</span></div>' +

            /* Visibility options */
            '<div style="display:flex;flex-direction:column;gap:8px">' +
            VIS.map(function(v){
                var sel = selected === v.key;
                var border = sel ? '2px solid #22c55e' : '1px solid var(--border,#e2e8f0)';
                var bg = sel ? 'rgba(34,197,94,0.06)' : 'transparent';
                return '<div class="ahcv-opt" data-v="' + v.key + '" style="display:flex;align-items:center;gap:12px;padding:12px 14px;border-radius:12px;border:' + border + ';background:' + bg + ';cursor:pointer;transition:all .15s">' +
                    '<span style="font-size:24px;flex-shrink:0">' + v.ico + '</span>' +
                    '<div style="flex:1;min-width:0"><div style="font-weight:600;font-size:14px;color:var(--text,#1e293b)">' + v.label + '</div>' +
                    '<div style="font-size:12px;color:var(--text-muted,#64748b);margin-top:2px">' + v.desc + '</div></div>' +
                    (sel ? '<svg style="width:20px;height:20px;flex-shrink:0;color:#22c55e" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>' : '<div style="width:20px;height:20px;border-radius:50%;border:2px solid var(--border,#d1d5db);flex-shrink:0"></div>') +
                    '</div>';
            }).join('') + '</div>' +

            /* Secret warning */
            '<div id="ahcv-warn" style="margin-top:12px;padding:10px 14px;border-radius:10px;background:#fef2f2;border:1px solid #fecaca;font-size:12px;color:#b91c1c;display:' + (selected==='secret'?'block':'none') + '">' +
            '\u26A0\uFE0F <strong>Geheim</strong> bedeutet: Mitglieder sehen im Dashboard keine anderen Communities, keinen Entdecken-Tab. Die Community ist nur per direktem Link oder Einladung erreichbar.</div>' +

            '<button class="btn btn-primary" id="ahcv-save" style="width:100%;margin-top:16px">' +
            (selected === currentVis ? 'Keine \u00C4nderung' : 'Speichern') + '</button>' +
            '</div></div>';

        bind();
    }

    function bind() {
        document.getElementById('ahcv-close')?.addEventListener('click', function(){ ov.remove(); });
        ov.querySelectorAll('.ahcv-opt').forEach(function(el){
            el.addEventListener('click', function(){
                selected = el.dataset.v;
                draw();
            });
        });
        document.getElementById('ahcv-save')?.addEventListener('click', async function(){
            if (selected === currentVis) { ov.remove(); return; }
            var btn = document.getElementById('ahcv-save');
            btn.disabled = true; btn.textContent = 'Speichern...';
            try {
                await API.put('/admin/communities/' + webappId + '/visibility', {visibility: selected});
                Toast.success('Sichtbarkeit ge\u00E4ndert: ' + VIS.find(function(v){return v.key===selected;}).label);
                ov.remove();
                if (typeof onDone === 'function') onDone(selected);
            } catch(e) {
                Toast.error(e?.message || 'Fehler beim Speichern');
                btn.disabled = false; btn.textContent = 'Speichern';
            }
        });
    }
};
})();
