/**
 * admin-group-coaching-pricing.js
 * Patch: Pricing-Sektion (Kostenlos / Stripe / Digistore24) im Raum-Formular
 * + Bookings-Ansicht pro Session
 * Wird NACH admin-group-coaching-v2.js geladen
 */

(function() {

    // ═══════════════════════════════════════════════════
    // 1. Pricing-UI in Formular injizieren
    // ═══════════════════════════════════════════════════

    var origShowCreateForm2 = window.showCreateForm;
    window.showCreateForm = function() {
        origShowCreateForm2();
        setTimeout(injectPricingUI, 80);
    };

    var origShowEditForm = window.showEditForm;
    window.showEditForm = function(roomId) {
        origShowEditForm(roomId);
        setTimeout(function() { injectPricingUI(roomId); }, 80);
    };

    function injectPricingUI(roomId) {
        var body = document.querySelector('.modal-body');
        if (!body || document.getElementById('gc-pricing-section')) return;

        // Finde erste <hr> (nach Basis-Feldern) und injiziere davor
        var firstHr = body.querySelector('hr');
        if (!firstHr) return;

        // Lade bestehende Werte falls Edit
        var room = null;
        if (roomId && typeof rooms !== 'undefined') {
            room = (window._gcRoomsCache || []).find(function(r) { return r.id === roomId; });
        }

        var pt = room?.pricing_type || 'free';
        var html = '<div id="gc-pricing-section">';
        html += '<h3 style="margin-bottom:8px">💰 Preis & Verkauf</h3>';
        html += '<p class="text-sm text-muted mb-3">Entscheide ob diese Session kostenlos oder kostenpflichtig ist.</p>';

        // Pricing-Type Karten
        html += '<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px" id="gc-pricing-cards">';

        var types = [
            { key: 'free', icon: '🆓', label: 'Kostenlos', desc: 'Member treten direkt bei' },
            { key: 'stripe', icon: '💳', label: 'Stripe', desc: 'Kreditkarte, Apple/Google Pay' },
            { key: 'digistore24', icon: '🛒', label: 'Digistore24', desc: 'Affiliate-Tracking inklusive' }
        ];

        types.forEach(function(t) {
            var sel = t.key === pt;
            html += '<div class="card gc-pricing-card" data-type="' + t.key + '" '
                + 'onclick="selectPricingType(\'' + t.key + '\')" '
                + 'style="cursor:pointer;padding:12px;text-align:center;border:2px solid '
                + (sel ? 'var(--primary,#6366F1)' : 'var(--border,#E5E7EB)')
                + ';border-radius:8px">'
                + '<div style="font-size:22px">' + t.icon + '</div>'
                + '<div class="font-semibold" style="margin:4px 0;font-size:13px">' + t.label + '</div>'
                + '<div class="text-xs text-muted">' + t.desc + '</div></div>';
        });
        html += '</div>';
        html += '<input type="hidden" id="gc-pricing-type" value="' + pt + '">';

        // Preis-Felder (nur sichtbar wenn nicht kostenlos)
        var showPrice = pt !== 'free';
        html += '<div id="gc-price-fields" style="display:' + (showPrice ? 'block' : 'none') + ';margin-top:12px">';
        html += '<div class="flex gap-3">';
        html += '<div class="form-group" style="flex:1"><label>Preis (€)</label>';
        html += '<input class="form-input" type="number" id="gc-price-amount" min="0" step="0.01" '
            + 'value="' + (room?.price_amount || '') + '" placeholder="z.B. 49.00"></div>';
        html += '<div class="form-group" style="flex:1"><label>Währung</label>';
        html += '<select class="form-input" id="gc-price-currency">';
        html += '<option value="EUR"' + ((room?.price_currency || 'EUR') === 'EUR' ? ' selected' : '') + '>EUR</option>';
        html += '<option value="USD"' + (room?.price_currency === 'USD' ? ' selected' : '') + '>USD</option>';
        html += '<option value="CHF"' + (room?.price_currency === 'CHF' ? ' selected' : '') + '>CHF</option>';
        html += '</select></div></div>';

        // Digistore-spezifisch
        html += '<div id="gc-ds-fields" style="display:' + (pt === 'digistore24' ? 'block' : 'none') + '">';
        html += '<div class="form-group"><label>Digistore24 Produkt-ID</label>';
        html += '<input class="form-input" type="text" id="gc-ds-product-id" '
            + 'value="' + escHtml(room?.digistore_product_id || '') + '" placeholder="z.B. 123456">';
        html += '<div class="text-xs text-muted mt-1">Erstelle das Produkt zuerst in deinem Digistore24 Dashboard</div></div></div>';

        // Stripe-spezifisch
        html += '<div id="gc-stripe-fields" style="display:' + (pt === 'stripe' ? 'block' : 'none') + '">';
        html += '<div class="text-xs text-muted" style="padding:8px 12px;background:var(--bg-secondary);border-radius:6px">';
        html += '💡 Der Checkout wird automatisch über deine Stripe-Keys aus den <a href="#/admin/integrations#payment" style="color:var(--primary)">Integrationen</a> erstellt.</div></div>';

        // Verkaufstext
        html += '<div class="form-group mt-2"><label>Verkaufstext (optional)</label>';
        html += '<textarea class="form-textarea" id="gc-sales-text" rows="2" '
            + 'placeholder="Was erwartet die Teilnehmer? Wird auf der Buchungsseite angezeigt.">'
            + escHtml(room?.sales_page_text || '') + '</textarea></div>';

        html += '</div>'; // price-fields
        html += '<hr style="margin:16px 0;border-color:var(--border,#E5E7EB)"></div>';

        firstHr.insertAdjacentHTML('beforebegin', html);
    }

    window.selectPricingType = function(type) {
        document.getElementById('gc-pricing-type').value = type;

        document.querySelectorAll('.gc-pricing-card').forEach(function(c) {
            var sel = c.getAttribute('data-type') === type;
            c.style.borderColor = sel ? 'var(--primary,#6366F1)' : 'var(--border,#E5E7EB)';
        });

        var priceFields = document.getElementById('gc-price-fields');
        var dsFields = document.getElementById('gc-ds-fields');
        var stripeFields = document.getElementById('gc-stripe-fields');

        if (priceFields) priceFields.style.display = type === 'free' ? 'none' : 'block';
        if (dsFields) dsFields.style.display = type === 'digistore24' ? 'block' : 'none';
        if (stripeFields) stripeFields.style.display = type === 'stripe' ? 'block' : 'none';
    };

    // ═══════════════════════════════════════════════════
    // 2. saveRoom patchen — Pricing-Daten mitsenden
    // ═══════════════════════════════════════════════════

    var origSaveRoom2 = window.saveRoom;
    window.saveRoom = async function(existingId) {
        // Pricing-Felder in data injizieren bevor gespeichert wird
        var ptEl = document.getElementById('gc-pricing-type');
        if (ptEl) {
            var _origPost = API.post;
            var _origPatch = API.patch;
            var pricingData = {
                pricing_type: ptEl.value,
                price_amount: parseFloat(document.getElementById('gc-price-amount')?.value) || null,
                price_currency: document.getElementById('gc-price-currency')?.value || 'EUR',
                digistore_product_id: document.getElementById('gc-ds-product-id')?.value?.trim() || null,
                sales_page_text: document.getElementById('gc-sales-text')?.value?.trim() || null,
            };

            // Temporär API.post/patch wrappen um Pricing-Daten zu injizieren
            API.post = function(url, data) {
                if (url.includes('group-coaching')) Object.assign(data, pricingData);
                return _origPost.call(API, url, data);
            };
            API.patch = function(url, data) {
                if (url.includes('group-coaching')) Object.assign(data, pricingData);
                return _origPatch.call(API, url, data);
            };

            await origSaveRoom2(existingId);

            // Restore
            API.post = _origPost;
            API.patch = _origPatch;
        } else {
            await origSaveRoom2(existingId);
        }
    };

    // ═══════════════════════════════════════════════════
    // 3. Room-Cards patchen — Preis-Badge + Bookings-Button
    // ═══════════════════════════════════════════════════

    // Cache rooms für Edit-Form
    var origLoadRooms = window.loadRooms;
    if (typeof origLoadRooms === 'function') {
        window.loadRooms = async function() {
            await origLoadRooms();
            // Preis-Badges nachträglich injizieren
            setTimeout(injectPriceBadges, 100);
        };
    }

    function injectPriceBadges() {
        document.querySelectorAll('.admin-gc__grid .card').forEach(function(card) {
            // Preis aus dem Room-Objekt holen — wir lesen es aus den Card-Daten
            var statusBadge = card.querySelector('.badge');
            if (!statusBadge) return;

            // Room-ID aus onclick extrahieren
            var btns = card.querySelectorAll('button');
            btns.forEach(function(btn) {
                var onclick = btn.getAttribute('onclick') || '';
                var match = onclick.match(/openModeration\((\d+)\)|showEditForm\((\d+)\)|setRoomStatus\((\d+)/);
                if (match) {
                    var rid = match[1] || match[2] || match[3];
                    // Bookings-Button hinzufügen bei scheduled/live/ended
                    if (onclick.includes('openModeration') || onclick.includes('setRoomStatus')) {
                        var parent = btn.parentElement;
                        if (parent && !parent.querySelector('.gc-bookings-btn')) {
                            var bBtn = document.createElement('button');
                            bBtn.className = 'btn btn-ghost btn-sm gc-bookings-btn';
                            bBtn.textContent = '📊 Buchungen';
                            bBtn.onclick = function() { showBookings(parseInt(rid)); };
                            parent.appendChild(bBtn);
                        }
                    }
                }
            });
        });
    }

    // ═══════════════════════════════════════════════════
    // 4. Bookings-Modal
    // ═══════════════════════════════════════════════════

    window.showBookings = async function(roomId) {
        var modal = document.getElementById('gc-modal');
        if (!modal) return;

        modal.className = 'modal-backdrop';
        modal.innerHTML = '<div class="modal-content" style="max-width:650px;max-height:85vh;overflow-y:auto">'
            + '<div class="modal-body"><div class="skeleton" style="height:200px"></div></div></div>';

        try {
            var res = await API.get('/admin/group-coaching/' + roomId + '/bookings');
            var bookings = res.bookings || [];
            var stats = res.stats || {};

            var html = '<div class="modal-content" style="max-width:650px;max-height:85vh;overflow-y:auto">';
            html += '<div class="modal-header"><h3>📊 Buchungen</h3>';
            html += '<button class="btn btn-ghost btn-sm" onclick="closeModal()">✕</button></div>';
            html += '<div class="modal-body">';

            // Stats
            html += '<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-bottom:16px">';
            html += '<div class="card" style="padding:12px;text-align:center"><div class="text-sm text-muted">Gesamt</div><div class="font-semibold" style="font-size:20px">' + (stats.total || 0) + '</div></div>';
            html += '<div class="card" style="padding:12px;text-align:center"><div class="text-sm text-muted">Bezahlt</div><div class="font-semibold" style="font-size:20px;color:var(--success)">' + (stats.paid || 0) + '</div></div>';
            html += '<div class="card" style="padding:12px;text-align:center"><div class="text-sm text-muted">Umsatz</div><div class="font-semibold" style="font-size:20px;color:var(--primary)">€' + parseFloat(stats.revenue || 0).toFixed(2) + '</div></div>';
            html += '</div>';

            if (bookings.length === 0) {
                html += '<div style="text-align:center;padding:24px"><div style="font-size:32px;opacity:.4">📋</div>';
                html += '<p class="text-muted">Noch keine Buchungen</p></div>';
            } else {
                var statusLabels = {
                    completed: '<span class="badge badge-success">✅ Bezahlt</span>',
                    pending: '<span class="badge badge-warning">⏳ Ausstehend</span>',
                    failed: '<span class="badge badge-danger">❌ Fehlgeschlagen</span>',
                    refunded: '<span class="badge badge-neutral">↩ Erstattet</span>'
                };
                var providerIcons = { free: '🆓', stripe: '💳', digistore24: '🛒' };

                bookings.forEach(function(b) {
                    html += '<div class="flex justify-between items-center mb-2 pb-2" style="border-bottom:1px solid var(--border,#E5E7EB)">';
                    html += '<div><strong>' + escHtml(b.name || '—') + '</strong>';
                    html += '<div class="text-xs text-muted">' + escHtml(b.email || '') + '</div></div>';
                    html += '<div class="flex items-center gap-2">';
                    html += '<span>' + (providerIcons[b.payment_provider] || '') + '</span>';
                    if (b.amount > 0) html += '<span class="text-sm font-semibold">€' + parseFloat(b.amount).toFixed(2) + '</span>';
                    html += (statusLabels[b.payment_status] || b.payment_status);
                    html += '</div></div>';
                });
            }

            html += '</div></div>';
            modal.innerHTML = html;
        } catch(e) {
            modal.innerHTML = '';
            modal.className = 'modal-backdrop hidden';
            Toast.error(e.message || 'Fehler beim Laden');
        }
    };

    function escHtml(s) {
        if (!s) return '';
        return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

})();
