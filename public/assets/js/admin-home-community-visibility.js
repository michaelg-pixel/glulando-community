/**
 * admin-home-community-visibility.js v2.1
 * v2.1 27.06.2026: + Zahlungsart 'yearly' (Abo jaehrl.) im Dropdown. Backend
 *      CommunityListController v2.14 akzeptiert payment_type='yearly'.
 * v2.0 21.05.2026: + Payment-Felder bei 'paid' (Preis, Zahlungsart, DS24-
 *      Produkt-ID, Stripe-Price-ID). Aktuelle Werte werden via
 *      GET /admin/communities/{id} vorbefuellt und im PUT mitgesendet.
 *      Backend (CommunityListController v2.10) speichert + synct
 *      webapp_access_settings. Validierung: paid braucht mind. eine
 *      Provider-ID, sonst lehnt das Backend mit 422 ab (Half-Paid-Schutz).
 * v1.1: Fix API.put -> API.request('PUT',...)
 * Lets admin change community visibility (public/paid/secret).
 * Subdomain is shown as read-only (cannot change).
 */
(function(){
'use strict';

var VIS = [
    {key:'public', ico:'\uD83C\uDF0D', label:'\u00D6ffentlich',  desc:'Jeder kann beitreten und die Community entdecken.'},
    {key:'paid',   ico:'\uD83D\uDCB0', label:'Kostenpflichtig',  desc:'Sichtbar, aber Beitritt kostet Geld.'},
    {key:'secret', ico:'\uD83D\uDD12', label:'Geheim',           desc:'Unsichtbar f\u00fcr andere. Nur per Einladung erreichbar.'}
];

window.__ahcOpenVisibility = function(webappId, currentVis, subdomain, onDone) {
    if (document.getElementById('ahc-vis-modal')) return;
    var selected = currentVis || 'public';
    var pay = { price:'', payment_type:'one_time', ds24:'', stripe:'' };
    var dirty = false;   // sobald User Payment-Felder anfasst -> kein Ueberschreiben durch spaeten Fetch

    var ov = document.createElement('div');
    ov.id = 'ahc-vis-modal'; ov.className = 'modal-overlay';
    ov.addEventListener('click', function(e){ if(e.target===ov) ov.remove(); });
    document.body.appendChild(ov);
    draw();

    /* Aktuelle Payment-Werte laden (Vorbefuellung) */
    if (typeof API !== 'undefined' && API.get) {
        API.get('/admin/communities/' + webappId).then(function(d){
            var c = d && d.community ? d.community : null;
            if (c && !dirty) {
                if (c.join_price_eur != null) pay.price = String(parseFloat(c.join_price_eur));
                if (c.payment_type) pay.payment_type = c.payment_type;
                if (c.digistore_product_id) pay.ds24 = c.digistore_product_id;
                if (c.stripe_price_id) pay.stripe = c.stripe_price_id;
                if (selected === 'paid') draw();
            }
        }).catch(function(){});
    }

    function savePay(){
        var p = document.getElementById('ahcv-price');  if (p)  pay.price = p.value;
        var t = document.getElementById('ahcv-ptype');  if (t)  pay.payment_type = t.value;
        var ds = document.getElementById('ahcv-ds24');  if (ds) pay.ds24 = ds.value.trim();
        var s = document.getElementById('ahcv-stripe'); if (s)  pay.stripe = s.value.trim();
    }

    function paidSection(){
        return '<div style="padding:14px;border-radius:12px;border:1px solid #f59e0b44;background:#f59e0b0a;margin-top:12px">' +
            '<div style="font-weight:700;font-size:13px;margin-bottom:10px">\uD83D\uDCB3 Zahlungs-Einstellungen</div>' +
            '<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">' +
            '<div><label style="font-size:12px;font-weight:600;display:block;margin-bottom:4px">Preis (\u20AC)</label>' +
            '<input class="form-input" id="ahcv-price" type="number" min="1" step="0.01" placeholder="z.B. 29.00" value="' + H.esc(pay.price) + '" style="font-size:13px"></div>' +
            '<div><label style="font-size:12px;font-weight:600;display:block;margin-bottom:4px">Zahlungsart</label>' +
            '<select class="form-select" id="ahcv-ptype" style="font-size:13px">' +
            '<option value="one_time"' + (pay.payment_type==='one_time'?' selected':'') + '>Einmalig</option>' +
            '<option value="recurring"' + (pay.payment_type==='recurring'?' selected':'') + '>Abo (monatl.)</option>' +
            '<option value="yearly"' + (pay.payment_type==='yearly'?' selected':'') + '>Abo (j\u00E4hrl.)</option></select></div></div>' +
            '<div style="margin-top:10px"><label style="font-size:12px;font-weight:600;display:block;margin-bottom:4px">Digistore24 Produkt-ID <span style="color:#ef4444">*</span></label>' +
            '<input class="form-input" id="ahcv-ds24" placeholder="z.B. 123456" value="' + H.esc(pay.ds24) + '" style="font-size:13px"></div>' +
            '<div style="margin-top:8px"><label style="font-size:12px;font-weight:600;display:block;margin-bottom:4px">Stripe Price ID <span style="font-weight:400;color:var(--text-muted)">(alternativ)</span></label>' +
            '<input class="form-input" id="ahcv-stripe" placeholder="price_..." value="' + H.esc(pay.stripe) + '" style="font-size:13px"></div>' +
            '<div style="font-size:11px;color:var(--text-muted);margin-top:8px">\uD83D\uDD11 Mind. eine Produkt-ID ist Pflicht. IPN-URL f\u00fcr DS24:<br>' +
            '<code style="font-size:10px;word-break:break-all">https://' + H.esc(subdomain||'') + '.glulando.de/api/v1/webhooks/digistore24/member</code></div>' +
            '</div>';
    }

    function draw() {
        var inner = '<div class="modal" style="max-width:460px;max-height:90vh;overflow-y:auto">' +
            '<div class="modal-header"><h3>Sichtbarkeit \u00E4ndern</h3>' +
            '<button class="btn btn-ghost btn-sm" id="ahcv-close">&#10005;</button></div>' +
            '<div class="modal-body" style="padding:20px 24px">' +
            '<div style="display:flex;align-items:center;gap:8px;padding:10px 14px;border-radius:10px;background:var(--bg-hover,#f1f5f9);margin-bottom:16px">' +
            '<span style="font-size:14px">\uD83C\uDF10</span>' +
            '<span style="font-size:13px;font-weight:600;color:var(--text,#1e293b)">' + H.esc(subdomain || '') + '.glulando.de</span>' +
            '<span style="margin-left:auto;font-size:11px;color:var(--text-muted,#94a3b8);font-style:italic">nicht \u00E4nderbar</span></div>' +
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
            (selected === 'paid' ? paidSection() : '') +
            '<div id="ahcv-warn" style="margin-top:12px;padding:10px 14px;border-radius:10px;background:#fef2f2;border:1px solid #fecaca;font-size:12px;color:#b91c1c;display:' + (selected==='secret'?'block':'none') + '">' +
            '\u26A0\uFE0F <strong>Geheim</strong> bedeutet: Mitglieder sehen im Dashboard keine anderen Communities, keinen Entdecken-Tab. Nur per Einladung erreichbar.</div>' +
            '<button class="btn btn-primary" id="ahcv-save" style="width:100%;margin-top:16px">Speichern</button>' +
            '</div></div>';
        ov.innerHTML = inner;
        bind();
    }

    function bind() {
        document.getElementById('ahcv-close')?.addEventListener('click', function(){ ov.remove(); });

        ov.querySelectorAll('.ahcv-opt').forEach(function(el){
            el.addEventListener('click', function(){
                if (selected === 'paid') savePay();   // typed values behalten
                selected = el.dataset.v;
                draw();
            });
        });

        ['ahcv-price','ahcv-ptype','ahcv-ds24','ahcv-stripe'].forEach(function(fid){
            var f = document.getElementById(fid);
            if (f) f.addEventListener('input', function(){ dirty = true; });
        });

        document.getElementById('ahcv-save')?.addEventListener('click', async function(){
            if (selected === 'paid') savePay();

            var payload = { visibility: selected };
            if (selected === 'paid') {
                if (!pay.ds24 && !pay.stripe) {
                    Toast.error('DS24-Produkt-ID oder Stripe-Price-ID ist Pflicht');
                    return;
                }
                if (pay.price) payload.join_price_eur = parseFloat(pay.price);
                payload.payment_type = pay.payment_type;
                if (pay.ds24) payload.digistore_product_id = pay.ds24;
                if (pay.stripe) payload.stripe_price_id = pay.stripe;
            }

            var btn = document.getElementById('ahcv-save');
            btn.disabled = true; btn.textContent = 'Speichern...';
            try {
                var res = await API.request('PUT', '/admin/communities/' + webappId + '/visibility', payload);
                if (res) {
                    Toast.success('Gespeichert: ' + VIS.find(function(v){return v.key===selected;}).label);
                    ov.remove();
                    if (typeof onDone === 'function') onDone(selected);
                } else {
                    btn.disabled = false; btn.textContent = 'Speichern';
                }
            } catch(e) {
                Toast.error(e?.message || 'Fehler beim Speichern');
                btn.disabled = false; btn.textContent = 'Speichern';
            }
        });
    }
};
})();
