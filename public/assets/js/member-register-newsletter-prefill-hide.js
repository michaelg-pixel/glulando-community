/**
 * glulando — Register Newsletter Prefill-Hide v1.0
 *
 * Zweck: Kommt ein User ueber die Freebie-Kampagne (/register?email=...),
 * liegt der Newsletter-Consent bereits ueber den Freebie-DOI vor. Die
 * separate Newsletter-Checkbox ist dann ueberfluessig und kostet Conversion.
 *
 * Verhalten:
 *  - NUR wenn URL-Param ?email= gesetzt ist:
 *      → Newsletter-Label (#reg-newsletter) wird visuell ausgeblendet
 *      → Checkbox .checked = true gesetzt (Consent kam via Freebie-DOI)
 *        → bestehender Submit-Handler liest checkbox.checked → marketing_optin=true
 *      → dezenter Hinweis eingeblendet (Transparenz)
 *  - Ohne ?email= (Direkt/Affiliate/organisch): Checkbox bleibt sichtbar+optional.
 *
 * Push-Checkbox (#reg-push) bleibt IMMER sichtbar — eigener Kanal, eigener Consent.
 *
 * Kein Eingriff in member-register-consent.js (additiv, gl-Prefix, mobil-safe).
 */
(function () {
    'use strict';
    if (location.pathname !== '/register') return;

    var params = new URLSearchParams(location.search);
    var preEmail = (params.get('email') || '').trim();
    if (!preEmail) return; // Direkt-Traffic → Checkbox bleibt sichtbar

    var maxTries = 15;
    var tries = 0;

    function apply() {
        tries++;
        var cb = document.getElementById('reg-newsletter');
        if (!cb) {
            if (tries < maxTries) setTimeout(apply, 200);
            return;
        }
        if (cb.getAttribute('data-gl-prefill-hidden') === '1') return; // schon erledigt

        // Consent liegt via Freebie-DOI vor → Opt-in als true senden
        cb.checked = true;
        cb.setAttribute('data-gl-prefill-hidden', '1');

        // Umschliessendes <label> ausblenden (Struktur aus member-register-consent.js)
        var label = cb.closest('label');
        if (label) label.style.display = 'none';

        // Dezenter Transparenz-Hinweis statt der Checkbox
        if (!document.getElementById('gl-nl-prefill-note') && label && label.parentNode) {
            var note = document.createElement('div');
            note.id = 'gl-nl-prefill-note';
            note.style.cssText = 'font-size:11px;color:var(--text-muted);line-height:1.5;margin-bottom:12px;display:flex;align-items:flex-start;gap:8px;';
            note.innerHTML = '<span style="font-size:14px;line-height:1;">\uD83D\uDCE7</span>' +
                '<span>Du erh\u00e4ltst bereits unsere News und Updates per E-Mail. ' +
                'Abmeldung jederzeit \u00fcber den Link in jeder E-Mail m\u00f6glich.</span>';
            label.parentNode.insertBefore(note, label);
        }
    }

    setTimeout(apply, 0);
    setTimeout(apply, 250);
    if (document.readyState === 'complete') setTimeout(apply, 600);
    else window.addEventListener('load', function () { setTimeout(apply, 150); });
})();
