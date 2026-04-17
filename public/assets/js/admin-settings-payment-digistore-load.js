/**
 * admin-settings-payment-digistore-load.js v1.0
 *
 * Erweitert den Payment-Tab unter /admin/settings um einen Button
 * "Produkte laden", der via API die Digistore24-Produkte des Vendors holt
 * und in einer Liste anzeigt. Jedes Produkt hat einen Copy-Button fuer die
 * Produkt-ID und zeigt an, ob es bereits verknuepft ist.
 *
 * Laedt sich selbststaendig wenn der Payment-Tab aktiv ist. Nicht invasiv
 * gegenueber admin-settings-payment.js.
 */
(function(){
'use strict';

var _mounted = false;
var _loading = false;

function isPaymentActive(){
    if (location.pathname !== '/admin/settings') return false;
    var active = document.querySelector('.tab.active[data-tab="payment"]');
    return !!active;
}

function mount(){
    if (_mounted) return;
    if (!isPaymentActive()) return;

    // Wir haengen uns unter die Produkt-Mappings-Section
    var tc = document.getElementById('tab-content');
    if (!tc) return;
    if (document.getElementById('ds-products-panel')) { _mounted = true; return; }

    // Section nur zeigen wenn Digistore-API-Key konfiguriert ist
    // (erkennen wir daran dass der "Digistore speichern" Button existiert
    //  und nicht als "Nicht eingerichtet" markiert)

    var panel = document.createElement('div');
    panel.id = 'ds-products-panel';
    panel.className = 'card';
    panel.style.marginTop = '16px';
    panel.innerHTML =
        '<div style="display:flex;justify-content:space-between;align-items:center;padding:14px 16px;border-bottom:1px solid var(--border,#e2e8f0);flex-wrap:wrap;gap:8px">' +
          '<div>' +
            '<div style="font-weight:700;font-size:15px">\uD83D\uDCE5 Deine Digistore-Produkte</div>' +
            '<div style="font-size:12px;color:var(--text-muted);margin-top:2px">Produkte direkt aus deinem Digistore24-Konto — keine IDs mehr manuell kopieren.</div>' +
          '</div>' +
          '<button class="btn btn-primary btn-sm" id="ds-load-products">\uD83D\uDCE5 Produkte laden</button>' +
        '</div>' +
        '<div id="ds-products-body" style="padding:12px 16px">' +
          '<div style="font-size:13px;color:var(--text-muted);text-align:center;padding:16px 0">Klicke auf \u201eProdukte laden\u201c um deine Digistore-Produkte abzurufen.</div>' +
        '</div>';

    tc.appendChild(panel);

    document.getElementById('ds-load-products').addEventListener('click', loadProducts);
    _mounted = true;
}

async function loadProducts(){
    if (_loading) return;
    _loading = true;

    var body = document.getElementById('ds-products-body');
    var btn = document.getElementById('ds-load-products');
    if (!body || !btn) { _loading = false; return; }

    btn.disabled = true;
    btn.innerHTML = '\u23F3 Laden...';
    body.innerHTML = '<div style="padding:16px 0;text-align:center"><div class="skeleton" style="height:48px;margin-bottom:8px"></div><div class="skeleton" style="height:48px;margin-bottom:8px"></div><div class="skeleton" style="height:48px"></div></div>';

    try {
        var res = await API.get('/admin/settings/digistore/products-list');
        var products = res?.products || [];
        var linked = res?.linked_product_ids || [];
        renderProducts(body, products, linked);
    } catch (e) {
        var msg = e?.message || 'Unbekannter Fehler';
        body.innerHTML =
            '<div class="card" style="border-left:3px solid #ef4444;padding:12px 14px;margin:0">' +
              '<div style="font-size:13px;color:#ef4444;font-weight:600;margin-bottom:4px">Konnte Produkte nicht laden</div>' +
              '<div style="font-size:12px;color:var(--text-muted);margin-bottom:8px">' + H.esc(msg) + '</div>' +
              '<div style="font-size:12px;color:var(--text-muted)">Pr\u00fcfe: API-Key in Digistore24 Block gespeichert? Key gueltig?</div>' +
            '</div>';
    } finally {
        btn.disabled = false;
        btn.innerHTML = '\uD83D\uDD04 Neu laden';
        _loading = false;
    }
}

function renderProducts(body, products, linkedIds){
    if (!products || !products.length) {
        body.innerHTML = '<div style="text-align:center;padding:24px 0;color:var(--text-muted);font-size:13px">Keine Produkte in deinem Digistore24-Konto gefunden.</div>';
        return;
    }

    var linkedSet = {};
    linkedIds.forEach(function(id){ linkedSet[String(id)] = true; });

    var rows = products.map(function(p){
        var isLinked = linkedSet[String(p.product_id)];
        var priceLabel = p.price !== null && p.price !== undefined
            ? (Number(p.price).toLocaleString('de-DE', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' ' + (p.currency || 'EUR'))
            : '\u2014';
        var subHint = p.is_subscription ? '<span style="font-size:11px;padding:1px 6px;border-radius:10px;background:#6366f118;color:#6366f1;margin-left:6px">Abo</span>' : '';
        var linkedBadge = isLinked
            ? '<span style="font-size:11px;padding:2px 8px;border-radius:10px;background:#22c55e18;color:#22c55e;font-weight:600">\u2705 verkn\u00fcpft</span>'
            : '<span style="font-size:11px;padding:2px 8px;border-radius:10px;background:#f1f5f9;color:#64748b">offen</span>';

        return '<div style="display:flex;align-items:center;gap:10px;padding:10px 12px;border:1px solid var(--border,#e2e8f0);border-radius:8px;margin-bottom:6px;flex-wrap:wrap">' +
            '<div style="flex:1;min-width:160px">' +
              '<div style="font-size:13px;font-weight:600;color:var(--text-primary,#1e293b)">' + H.esc(p.name) + subHint + '</div>' +
              '<div style="display:flex;align-items:center;gap:8px;margin-top:4px">' +
                '<code style="font-size:11px;background:var(--bg-secondary,#f1f5f9);padding:2px 6px;border-radius:4px">' + H.esc(p.product_id) + '</code>' +
                '<span style="font-size:12px;color:var(--text-muted)">' + priceLabel + '</span>' +
              '</div>' +
            '</div>' +
            '<div style="display:flex;align-items:center;gap:6px;flex-shrink:0">' +
              linkedBadge +
              '<button class="btn btn-ghost btn-sm ds-copy-id" data-pid="' + H.esc(p.product_id) + '" title="Produkt-ID kopieren">\uD83D\uDCCB</button>' +
              '<button class="btn btn-secondary btn-sm ds-link-product" data-pid="' + H.esc(p.product_id) + '" data-name="' + H.esc(p.name) + '" title="Mit Zugangslevel verkn\u00fcpfen">+ Verkn\u00fcpfen</button>' +
            '</div>' +
        '</div>';
    }).join('');

    body.innerHTML =
        '<div style="font-size:12px;color:var(--text-muted);margin-bottom:10px">' +
          products.length + ' Produkte gefunden. Kopiere eine Produkt-ID oder verkn\u00fcpfe sie direkt mit einem Zugangslevel.' +
        '</div>' +
        rows;

    // Events
    body.querySelectorAll('.ds-copy-id').forEach(function(b){
        b.addEventListener('click', function(){
            navigator.clipboard?.writeText(b.dataset.pid);
            Toast.success('Produkt-ID kopiert: ' + b.dataset.pid);
        });
    });
    body.querySelectorAll('.ds-link-product').forEach(function(b){
        b.addEventListener('click', function(){
            openLinkModal(b.dataset.pid, b.dataset.name);
        });
    });
}

function openLinkModal(productId, productName){
    var ov = document.createElement('div'); ov.className = 'modal-overlay';
    ov.innerHTML = '<div class="modal" style="max-width:420px">' +
        '<div class="modal-header"><h3>\uD83D\uDD17 Produkt verkn\u00fcpfen</h3>' +
        '<button class="btn btn-ghost btn-sm" id="dl-close">\u2715</button></div>' +
        '<div class="modal-body" style="padding:16px 20px">' +
          '<div style="font-size:13px;margin-bottom:12px;color:var(--text-muted)">' +
            '<strong>' + H.esc(productName) + '</strong><br>' +
            '<code style="font-size:11px">' + H.esc(productId) + '</code>' +
          '</div>' +
          '<div class="form-group"><label class="form-label">Label (intern)</label>' +
            '<input class="form-input" id="dl-label" value="' + H.esc(productName) + '"></div>' +
          '<div class="form-group"><label class="form-label">Zugangslevel nach Kauf</label>' +
            '<select class="form-select" id="dl-level">' +
              '<option value="free">\uD83C\uDD93 Free</option>' +
              '<option value="member" selected>\uD83D\uDC64 Member</option>' +
              '<option value="premium">\u2B50 Premium</option>' +
            '</select></div>' +
          '<div style="font-size:11px;color:var(--text-muted);padding:8px;background:var(--bg-secondary,#f1f5f9);border-radius:6px">' +
            '\u2139\uFE0F Fuer kursspezifische Verkn\u00fcpfung (statt nur Level): Kopiere die ID und trage sie im Kurs-Editor unter "Digistore-Produkt-ID" ein.' +
          '</div>' +
        '</div>' +
        '<div style="padding:0 20px 16px;display:flex;gap:8px">' +
          '<button class="btn btn-secondary" id="dl-cancel" style="flex:1">Abbrechen</button>' +
          '<button class="btn btn-primary" id="dl-submit" style="flex:2">Verkn\u00fcpfen</button>' +
        '</div></div>';
    document.body.appendChild(ov);

    var close = function(){ ov.remove(); };
    ov.addEventListener('click', function(e){ if (e.target === ov) close(); });
    document.getElementById('dl-close').addEventListener('click', close);
    document.getElementById('dl-cancel').addEventListener('click', close);
    document.getElementById('dl-submit').addEventListener('click', async function(){
        this.disabled = true; this.textContent = '\u23F3...';
        try {
            await API.post('/admin/settings/digistore/products', {
                product_id: productId,
                label: document.getElementById('dl-label').value.trim(),
                access_level: document.getElementById('dl-level').value
            });
            Toast.success('Produkt verkn\u00fcpft!');
            close();
            loadProducts();
        } catch (e) {
            Toast.error(e?.message || 'Verkn\u00fcpfung fehlgeschlagen.');
            this.disabled = false; this.textContent = 'Verkn\u00fcpfen';
        }
    });
}

// Polling — mount sobald Payment-Tab aktiv
var _lp = '';
setInterval(function(){
    var p = location.pathname;
    if (p !== _lp) { _lp = p; _mounted = false; }
    if (p !== '/admin/settings') { _mounted = false; return; }
    if (!_mounted && isPaymentActive()) setTimeout(mount, 100);
}, 500);

// Auch bei Tab-Wechsel innerhalb der Settings
document.addEventListener('click', function(e){
    var tab = e.target.closest('.tab[data-tab]');
    if (!tab) return;
    if (location.pathname !== '/admin/settings') return;
    _mounted = false;
    if (tab.dataset.tab === 'payment') setTimeout(mount, 150);
});
})();
