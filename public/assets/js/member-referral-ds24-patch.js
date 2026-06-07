/**
 * glulando SPA — Werbelink DS24-Provision Patch v2.1
 * v2.1: Superadmin-Ausschluss entfernt (Button erschien nicht beim Testen
 *       der eigenen Community als SuperAdmin).
 * v2.0: Dockt am "Mein Werbelink"-Widget (my_referral) an, NICHT an einer
 *       /referral-Seite (die es im Member-Flow nicht gibt). Fuegt einen
 *       "Provision aktivieren"-Button in die Widget-Karte und oeffnet ein
 *       Modal zum Eintragen des Digistore24-Affiliate-Namens.
 *
 * Member traegt optional seine DS24-ID ein -> 10% Provision auf Kaeufe
 * seiner geworbenen Mitglieder (via Ds24VendorLinkTagger). Ohne ID: nur Punkte.
 *
 * Backend: GET /referral/ds24-status, POST /referral/ds24-link.
 * Mechanik: DOM-Poller (Widget wird staendig per innerHTML neu gerendert) +
 *           Event-Delegation auf document (ueberlebt Re-Renders).
 */
(function () {
    'use strict';
    if (typeof API === 'undefined') return;

    var BTN_CLASS = 'ds24-prov-btn';
    var cachedStatus = null;   // {is_linked, ds24_affiliate_id}
    var statusLoaded = false;

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function injectCSS() {
        if (document.getElementById('ds24-prov-css')) return;
        var s = document.createElement('style');
        s.id = 'ds24-prov-css';
        s.textContent = [
            '.ds24-prov-btn{display:flex;align-items:center;justify-content:center;gap:6px;width:100%;',
            'margin-top:6px;padding:7px;border-radius:8px;border:1px solid #e2e8f0;background:#fff;',
            'color:#0f172a;font-size:11px;font-weight:600;cursor:pointer;transition:all .15s}',
            '.ds24-prov-btn:hover{border-color:#00a884;color:#00a884;background:#f0fdf6}',
            '.ds24-prov-btn.is-on{background:#f0fdf6;border-color:#00a884;color:#00a884}',
            '.ds24-modal{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:70;display:flex;',
            'align-items:center;justify-content:center;padding:16px}',
            '.ds24-modal-inner{background:#fff;border-radius:14px;max-width:420px;width:100%;color:#1e293b}',
            '.ds24-modal-head{padding:14px 18px;border-bottom:1px solid #e2e8f0;display:flex;',
            'justify-content:space-between;align-items:center}',
            '.ds24-modal-head h3{margin:0;font-size:16px;font-weight:700}',
            '.ds24-modal-body{padding:16px 18px 18px}',
            '.ds24-modal-x{background:none;border:none;font-size:22px;cursor:pointer;color:#64748b;line-height:1}',
            '.ds24-inp{width:100%;padding:10px 12px;border:1px solid #e2e8f0;border-radius:8px;',
            'font-size:14px;box-sizing:border-box;outline:none;margin-bottom:12px}',
            '.ds24-inp:focus{border-color:#00a884}',
            '.ds24-cta{display:block;width:100%;padding:10px;background:#00a884;color:#fff;border:none;',
            'border-radius:8px;font-size:13px;font-weight:600;cursor:pointer}',
            '.ds24-cta:hover{background:#008f70}',
            '.ds24-rm{display:block;width:100%;padding:8px;margin-top:8px;background:none;border:none;',
            'color:#ef4444;font-size:12px;cursor:pointer}',
            '.ds24-note{font-size:12px;color:#64748b;line-height:1.5;margin:0 0 14px}',
            '.ds24-note a{color:#00a884}',
        ].join('');
        document.head.appendChild(s);
    }

    async function loadStatus(force) {
        if (statusLoaded && !force) return cachedStatus;
        var s = await API.get('/referral/ds24-status').catch(function () { return null; });
        if (s) { cachedStatus = s; statusLoaded = true; }
        return cachedStatus;
    }

    // Findet alle my_referral-Widget-Karten ohne Button.
    // Erkennung: .cw-card, die einen "Link kopieren"-CTA enthaelt.
    function injectButtons() {
        var cards = document.querySelectorAll('.cw-card');
        for (var i = 0; i < cards.length; i++) {
            var card = cards[i];
            if (card.querySelector('.' + BTN_CLASS)) continue;
            var cta = card.querySelector('.cw-cta');
            if (!cta) continue;
            if ((cta.textContent || '').indexOf('Link kopieren') === -1) continue;

            var linked = cachedStatus && cachedStatus.is_linked;
            var btn = document.createElement('button');
            btn.className = BTN_CLASS + (linked ? ' is-on' : '');
            btn.type = 'button';
            btn.innerHTML = linked
                ? '\uD83D\uDCB0 Provision aktiv \u00b7 bearbeiten'
                : '\uD83D\uDCB0 10% Provision aktivieren';
            // nach dem CTA einfuegen
            if (cta.nextSibling) cta.parentNode.insertBefore(btn, cta.nextSibling);
            else cta.parentNode.appendChild(btn);
        }
    }

    function openModal() {
        if (document.getElementById('ds24-modal')) return;
        var linked = cachedStatus && cachedStatus.is_linked;
        var cur = (cachedStatus && cachedStatus.ds24_affiliate_id) || '';

        var wrap = document.createElement('div');
        wrap.className = 'ds24-modal';
        wrap.id = 'ds24-modal';
        wrap.innerHTML =
            '<div class="ds24-modal-inner">' +
                '<div class="ds24-modal-head">' +
                    '<h3>\uD83D\uDCB0 10% Provision verdienen</h3>' +
                    '<button class="ds24-modal-x" id="ds24-x">&times;</button>' +
                '</div>' +
                '<div class="ds24-modal-body">' +
                    '<p class="ds24-note">Hinterlege deinen <strong>Digistore24-Affiliate-Namen</strong>, ' +
                    'um zus\u00e4tzlich zu den Punkten <strong>10% Provision</strong> auf K\u00e4ufe deiner ' +
                    'geworbenen Mitglieder zu erhalten \u2014 ausgezahlt direkt \u00fcber Digistore24. ' +
                    'Ohne Verkn\u00fcpfung sammelst du weiterhin Punkte.<br><br>' +
                    'Noch kein Account? <a href="https://www.digistore24.com/signup/affiliate" target="_blank" rel="noopener">Kostenlos erstellen \u2192</a></p>' +
                    '<input id="ds24-inp" class="ds24-inp" type="text" inputmode="latin" placeholder="z.B. deinname123" ' +
                        'value="' + esc(cur) + '" autocomplete="off" autocapitalize="off" spellcheck="false">' +
                    '<button class="ds24-cta" id="ds24-save">Speichern</button>' +
                    (linked ? '<button class="ds24-rm" id="ds24-remove">Verkn\u00fcpfung entfernen</button>' : '') +
                '</div>' +
            '</div>';
        document.body.appendChild(wrap);

        wrap.addEventListener('click', function (e) { if (e.target === wrap) closeModal(); });
        document.getElementById('ds24-x').onclick = closeModal;

        document.getElementById('ds24-save').onclick = async function () {
            var btn = this;
            var val = (document.getElementById('ds24-inp').value || '').trim();
            btn.disabled = true; var lbl = btn.textContent; btn.textContent = 'Speichern\u2026';
            var res = await API.post('/referral/ds24-link', { ds24_affiliate_id: val }).catch(function () { return null; });
            btn.disabled = false; btn.textContent = lbl;
            if (!res) { if (typeof Toast !== 'undefined') Toast.error('Ung\u00fcltiger Name. Erlaubt: 3-100 Zeichen, Buchstaben/Zahlen/_/-'); return; }
            cachedStatus = { is_linked: !!res.is_linked, ds24_affiliate_id: res.ds24_affiliate_id || null };
            if (typeof Toast !== 'undefined') Toast.success(res.message || 'Gespeichert.');
            refreshButtons();
            closeModal();
        };

        var rm = document.getElementById('ds24-remove');
        if (rm) rm.onclick = async function () {
            this.disabled = true;
            var res = await API.post('/referral/ds24-link', { ds24_affiliate_id: '' }).catch(function () { return null; });
            this.disabled = false;
            if (!res) { if (typeof Toast !== 'undefined') Toast.error('Fehler beim Entfernen.'); return; }
            cachedStatus = { is_linked: false, ds24_affiliate_id: null };
            if (typeof Toast !== 'undefined') Toast.success('Verkn\u00fcpfung entfernt.');
            refreshButtons();
            closeModal();
        };

        setTimeout(function () { var inp = document.getElementById('ds24-inp'); if (inp) inp.focus(); }, 50);
    }

    function closeModal() {
        var m = document.getElementById('ds24-modal');
        if (m) m.remove();
    }

    function refreshButtons() {
        // bestehende Buttons neu beschriften (Status hat sich geaendert)
        var btns = document.querySelectorAll('.' + BTN_CLASS);
        var linked = cachedStatus && cachedStatus.is_linked;
        for (var i = 0; i < btns.length; i++) {
            btns[i].className = BTN_CLASS + (linked ? ' is-on' : '');
            btns[i].innerHTML = linked
                ? '\uD83D\uDCB0 Provision aktiv \u00b7 bearbeiten'
                : '\uD83D\uDCB0 10% Provision aktivieren';
        }
    }

    // Event-Delegation: ueberlebt jedes Widget-Re-Render.
    document.addEventListener('click', function (e) {
        var t = e.target;
        while (t && t !== document.body) {
            if (t.classList && t.classList.contains(BTN_CLASS)) {
                e.preventDefault();
                openModal();
                return;
            }
            t = t.parentNode;
        }
    });

    // Boot: Status laden, dann periodisch Buttons injizieren.
    var boot = setInterval(function () {
        if (typeof State !== 'undefined' && State.user) {
            clearInterval(boot);
            injectCSS();
            loadStatus(false).then(function () {
                setInterval(injectButtons, 800);
            });
        }
    }, 500);
})();
