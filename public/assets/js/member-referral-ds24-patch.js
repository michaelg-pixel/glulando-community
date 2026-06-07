/**
 * glulando SPA — Member Referral DS24-Provision Patch v1.1
 * v1.1: DOM-Poller statt Funktions-Wrap (robust, kein Router-Referenz-Bug).
 *
 * Erweitert die /referral-Seite um eine optionale Karte:
 * Member hinterlegt seinen Digistore24-Affiliate-Namen, um zusaetzlich
 * 10% Provision auf Kaeufe seiner geworbenen Mitglieder zu erhalten.
 * Ohne Verknuepfung: nur Punkte (Standard).
 *
 * Backend: GET /referral/ds24-status, POST /referral/ds24-link.
 */
(function () {
    'use strict';
    if (typeof API === 'undefined') return;

    var CARD_ID = 'ds24-prov-card';

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function findReferralRoot() {
        // Die Referral-View rendert <h1 class="page-title">... Freunde einladen</h1>
        var titles = document.querySelectorAll('h1.page-title');
        for (var i = 0; i < titles.length; i++) {
            if ((titles[i].textContent || '').indexOf('Freunde einladen') !== -1) {
                // Container = naechster gemeinsamer Eltern-Knoten mit den Karten
                return titles[i].parentNode;
            }
        }
        return null;
    }

    async function tryInject() {
        var root = findReferralRoot();
        if (!root) return;
        if (document.getElementById(CARD_ID)) return;       // schon da
        if (!root.querySelector('.kpi-grid')) return;        // disabled-State -> nichts

        var status = await API.get('/referral/ds24-status').catch(function () { return null; });
        if (!status) return;
        if (document.getElementById(CARD_ID)) return;        // Race-Schutz

        var linked = !!status.is_linked;
        var cur = status.ds24_affiliate_id || '';

        var card = document.createElement('div');
        card.className = 'card mb-4';
        card.id = CARD_ID;
        card.innerHTML =
            '<div class="card-body">' +
                '<div style="display:flex;align-items:center;gap:8px;margin-bottom:6px;flex-wrap:wrap;">' +
                    '<h3 style="margin:0;">\uD83D\uDCB0 10% Provision verdienen</h3>' +
                    '<span id="ds24-state-badge" class="badge ' + (linked ? 'badge-success' : 'badge-neutral') + '" style="font-size:11px;">' +
                        (linked ? '\u2705 Verkn\u00fcpft' : 'Optional') +
                    '</span>' +
                '</div>' +
                '<p class="text-sm text-muted mb-3" style="line-height:1.5;">' +
                    'Hinterlege deinen <strong>Digistore24-Affiliate-Namen</strong>, um zus\u00e4tzlich ' +
                    'zu den Punkten <strong>10% Provision</strong> auf K\u00e4ufe deiner geworbenen ' +
                    'Mitglieder zu erhalten \u2014 ausgezahlt direkt \u00fcber Digistore24. ' +
                    'Ohne Verkn\u00fcpfung sammelst du weiterhin Punkte.' +
                '</p>' +
                '<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">' +
                    '<input id="ds24-input" type="text" inputmode="latin" placeholder="z.B. deinname123" ' +
                        'value="' + esc(cur) + '" autocomplete="off" autocapitalize="off" spellcheck="false" ' +
                        'class="form-input" style="flex:1;min-width:0;padding:10px 14px;border-radius:8px;font-size:14px;">' +
                    '<button id="ds24-save" class="btn btn-primary" style="white-space:nowrap;">Speichern</button>' +
                    (linked ? '<button id="ds24-remove" class="btn btn-outline btn-sm" style="white-space:nowrap;">Entfernen</button>' : '') +
                '</div>' +
                '<p class="text-xs text-muted" style="margin:8px 0 0;">' +
                    'Du hast noch keinen Digistore24-Account? ' +
                    '<a href="https://www.digistore24.com/signup/affiliate" target="_blank" rel="noopener" style="color:var(--primary);">Kostenlos erstellen \u2192</a>' +
                '</p>' +
            '</div>';

        // Vor dem "So funktioniert's"-Block einfuegen.
        var anchor = null;
        var cards = root.querySelectorAll('.card.mb-4');
        for (var i = 0; i < cards.length; i++) {
            if ((cards[i].textContent || '').indexOf('So funktioniert') !== -1) { anchor = cards[i]; break; }
        }
        if (anchor) anchor.parentNode.insertBefore(card, anchor);
        else root.appendChild(card);

        bind(card);
    }

    function setBadge(card, linked) {
        var b = card.querySelector('#ds24-state-badge');
        if (!b) return;
        b.className = 'badge ' + (linked ? 'badge-success' : 'badge-neutral');
        b.innerHTML = linked ? '\u2705 Verkn\u00fcpft' : 'Optional';
    }

    function bind(card) {
        var input = card.querySelector('#ds24-input');
        var saveBtn = card.querySelector('#ds24-save');
        var removeBtn = card.querySelector('#ds24-remove');

        if (saveBtn) saveBtn.addEventListener('click', async function () {
            var val = (input.value || '').trim();
            saveBtn.disabled = true;
            var label = saveBtn.textContent;
            saveBtn.innerHTML = '<span class="spinner-sm"></span>';
            var res = await API.post('/referral/ds24-link', { ds24_affiliate_id: val }).catch(function () { return null; });
            saveBtn.disabled = false; saveBtn.textContent = label;
            if (!res) {
                if (typeof Toast !== 'undefined') Toast.error('Ung\u00fcltiger Name oder Fehler. Erlaubt: 3-100 Zeichen, Buchstaben/Zahlen/_/-');
                return;
            }
            if (typeof Toast !== 'undefined') Toast.success(res.message || 'Gespeichert.');
            setBadge(card, res.is_linked);
        });

        if (removeBtn) removeBtn.addEventListener('click', async function () {
            removeBtn.disabled = true;
            var res = await API.post('/referral/ds24-link', { ds24_affiliate_id: '' }).catch(function () { return null; });
            removeBtn.disabled = false;
            if (!res) { if (typeof Toast !== 'undefined') Toast.error('Fehler beim Entfernen.'); return; }
            input.value = '';
            if (typeof Toast !== 'undefined') Toast.success('Verkn\u00fcpfung entfernt.');
            setBadge(card, false);
            removeBtn.style.display = 'none';
        });
    }

    // Boot: warten bis User da ist, dann periodisch pruefen.
    var boot = setInterval(function () {
        if (typeof State !== 'undefined' && State.user) {
            clearInterval(boot);
            setInterval(function () { tryInject().catch(function () {}); }, 800);
        }
    }, 500);
})();
