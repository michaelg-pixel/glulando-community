/**
 * admin-affiliate-setup-patch.js v1.0 (LITE) — 30.04.2026
 *
 * Haengt oben auf /admin/referral eine neue Card an:
 *  - DS24-Affiliate-ID Input
 *  - Niche-Dropdown (mit Vorschlaegen + Freitext)
 *  - Speichern-Button
 *
 * Backend: GET/PATCH /admin/affiliate/setup (AffiliateSetupController)
 */
(function () {
    'use strict';

    var INJECTED_FLAG = 'data-aff-setup-injected';

    function buildCardHtml(data) {
        var nicheOpts = (data.niche_options || []).map(function (n) {
            return '<option value="' + n.value + '"' +
                (n.value === data.niche ? ' selected' : '') + '>' + n.label + '</option>';
        }).join('');

        var customNiche = '';
        if (data.niche && !(data.niche_options || []).some(function (n) { return n.value === data.niche; })) {
            customNiche = data.niche;
        }

        return '' +
            '<div class="card mb-4" id="aff-setup-card" ' + INJECTED_FLAG + '="1" style="border-left:3px solid #00B67A">' +
            '<div class="card-body" style="padding:20px">' +
            '<div style="display:flex;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:16px">' +
            '<span style="font-size:28px;flex-shrink:0">&#128202;</span>' +
            '<div style="flex:1;min-width:200px">' +
            '<h3 style="margin:0 0 4px;font-size:18px">DS24-Affiliate-Setup</h3>' +
            '<p class="text-sm text-muted" style="margin:0">Deine KI-Experten posten automatisch passende DS24-Produkte aus deiner Nische &mdash; mit deiner Affiliate-ID hinterlegt. Du verdienst bei jedem Kauf.</p>' +
            '</div></div>' +

            '<div class="form-group" style="margin-bottom:14px">' +
            '<label class="form-label">&#127919; Nische deiner Community</label>' +
            '<select class="form-input" id="aff-niche-select" style="margin-bottom:6px">' +
            '<option value="">-- waehle eine Nische --</option>' +
            nicheOpts +
            '<option value="__custom__"' + (customNiche ? ' selected' : '') + '>&#9999;&#65039; Eigene Nische eingeben...</option>' +
            '</select>' +
            '<input class="form-input" id="aff-niche-custom" placeholder="z.B. Hundetraining, Gartenarbeit..." ' +
            'value="' + (customNiche ? esc(customNiche) : '') + '" ' +
            'style="display:' + (customNiche ? 'block' : 'none') + ';margin-top:6px" maxlength="100">' +
            '<div class="text-xs text-muted" style="margin-top:4px">Bestimmt welche DS24-Produkte deine KI empfiehlt.</div>' +
            '</div>' +

            '<div class="form-group" style="margin-bottom:14px">' +
            '<label class="form-label">&#128273; Deine DS24-Affiliate-ID</label>' +
            '<input class="form-input" id="aff-ds24-id" placeholder="z.B. 5512345" ' +
            'value="' + esc(data.ds24_affiliate_id || '') + '" maxlength="50" pattern="[a-zA-Z0-9_-]+">' +
            '<div class="text-xs text-muted" style="margin-top:4px">' +
            'Findest du in deinem <a href="https://www.digistore24.com/affiliate/profile" target="_blank" rel="noopener" style="color:var(--primary)">DS24-Affiliate-Profil</a>. ' +
            'Wird in jedem Affiliate-Link deiner KI-Experten verwendet.' +
            '</div>' +
            '</div>' +

            '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">' +
            '<button class="btn btn-primary" id="aff-save-btn">&#128190; Speichern</button>' +
            '<span class="text-sm" id="aff-save-status" style="color:var(--success);display:none">&#10004; Gespeichert</span>' +
            '</div>' +
            '</div></div>';
    }

    function esc(s) {
        var d = document.createElement('div');
        d.textContent = String(s == null ? '' : s);
        return d.innerHTML.replace(/"/g, '&quot;');
    }

    function bindEvents(card) {
        var sel = card.querySelector('#aff-niche-select');
        var custom = card.querySelector('#aff-niche-custom');
        var ds24 = card.querySelector('#aff-ds24-id');
        var btn = card.querySelector('#aff-save-btn');
        var status = card.querySelector('#aff-save-status');

        sel.addEventListener('change', function () {
            if (sel.value === '__custom__') {
                custom.style.display = 'block';
                custom.focus();
            } else {
                custom.style.display = 'none';
                custom.value = '';
            }
        });

        btn.addEventListener('click', async function () {
            var niche = sel.value === '__custom__' ? custom.value.trim() : sel.value;
            var affId = ds24.value.trim();

            if (affId && !/^[a-zA-Z0-9_-]{1,50}$/.test(affId)) {
                if (window.Toast) Toast.error('DS24-ID nur Buchstaben/Zahlen, max 50');
                return;
            }
            if (sel.value === '__custom__' && niche === '') {
                if (window.Toast) Toast.error('Eigene Nische darf nicht leer sein');
                return;
            }

            btn.disabled = true;
            btn.innerHTML = '&#9203;...';
            try {
                await API.patch('/admin/affiliate/setup', {
                    ds24_affiliate_id: affId,
                    niche: niche
                });
                status.style.display = 'inline';
                setTimeout(function () { status.style.display = 'none'; }, 2500);
                if (window.Toast) Toast.success('Affiliate-Setup gespeichert!');
            } catch (e) {
                if (window.Toast) Toast.error(e.message || 'Speichern fehlgeschlagen');
            } finally {
                btn.disabled = false;
                btn.innerHTML = '&#128190; Speichern';
            }
        });
    }

    async function injectCard() {
        if (location.pathname !== '/admin/referral') return;
        if (document.querySelector('[' + INJECTED_FLAG + ']')) return;

        // Warte bis Page-Content gerendert ist
        var pageRoot = document.querySelector('.page-content') || document.querySelector('main');
        if (!pageRoot) return;
        var firstCard = pageRoot.querySelector('h1, .page-title');
        if (!firstCard) return;

        try {
            var data = await API.get('/admin/affiliate/setup');
            var wrapper = document.createElement('div');
            wrapper.innerHTML = buildCardHtml(data || {});
            var card = wrapper.firstChild;

            // Direkt nach H1/page-title einfuegen
            firstCard.parentNode.insertBefore(card, firstCard.nextSibling);
            bindEvents(card);
        } catch (e) {
            console.error('[Aff-Setup] load error:', e);
        }
    }

    function init() {
        if (typeof Router === 'undefined' || !Router.resolve) {
            setTimeout(init, 80);
            return;
        }
        var orig = Router.resolve.bind(Router);
        Router.resolve = async function () {
            var r = await orig();
            if (location.pathname === '/admin/referral') {
                setTimeout(injectCard, 200);
                setTimeout(injectCard, 600);
            }
            return r;
        };

        // Erstinitialisierung
        if (location.pathname === '/admin/referral') {
            setTimeout(injectCard, 300);
            setTimeout(injectCard, 1200);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    console.log('[Aff-Setup] v1.0 geladen');
})();
