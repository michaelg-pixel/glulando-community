/**
 * member-post-boost-slots-patch.js v1.0
 *
 * Erweitert das bestehende .m-pb-modal (aus member-post-boost.js) um:
 *  - Sichtbare Slot-Anzeige (3 Kreise: belegt/frei)
 *  - FIFO-Warnung wenn alle 3 Slots belegt sind
 *    ("Dein Boost verdraengt den aeltesten Post – der Member erhaelt
 *     automatisch einen Voucher zurueck.")
 *
 * Non-invasiv: bestehende Files (member-post-boost.js, *-cf-patch.js,
 * *-badge-fix.js) bleiben unangetastet. MutationObserver fuegt die
 * Slot-Info bei Modal-Erscheinen dynamisch ein.
 *
 * Laedt NACH member-post-boost.js und member-post-boost-badge-fix.js.
 */
(function () {
    'use strict';
    if (typeof API === 'undefined') return;
    if (document.getElementById('m-pb-slots-css')) return;

    // ─── CSS ───────────────────────────────────────────────
    function injectCSS() {
        var s = document.createElement('style');
        s.id = 'm-pb-slots-css';
        s.textContent = [
            '.m-pb-slots{margin:0 0 14px;padding:12px;border-radius:10px;',
            'background:#FFF8E7;border:1px solid #FFE5A0;text-align:center}',
            '.m-pb-slots-row{display:flex;gap:8px;justify-content:center;',
            'align-items:center;margin-bottom:8px}',
            '.m-pb-slot{width:30px;height:30px;border-radius:50%;',
            'display:inline-flex;align-items:center;justify-content:center;',
            'background:#fff;border:1.5px solid #FFD700;font-size:14px;',
            'color:#bca85a;transition:transform .15s ease}',
            '.m-pb-slot.filled{background:linear-gradient(135deg,#FFD700,#FFA500);',
            'border-color:transparent;color:#5a3a00;',
            'box-shadow:0 2px 6px rgba(255,165,0,.4)}',
            '.m-pb-slot.me{transform:scale(1.15);outline:2px solid #16A34A;',
            'outline-offset:2px}',
            '.m-pb-slots-text{font-size:13px;color:#5a3a00;line-height:1.45}',
            '.m-pb-slots-text strong{font-weight:700}',
            '.m-pb-slots-warn{background:#FEF2E7;border-color:#FDBA74;}',
            '.m-pb-slots-warn .m-pb-slots-text{color:#9A3412}',
            '.m-pb-slots-warn-icon{font-size:18px;margin-right:4px}',
            // Mobile: kompakter
            '@media (max-width:480px){',
            '.m-pb-slots{padding:10px;margin-bottom:12px}',
            '.m-pb-slot{width:26px;height:26px;font-size:12px}',
            '.m-pb-slots-text{font-size:12px}',
            '}',
        ].join('');
        document.head.appendChild(s);
    }

    // ─── Slot-Status laden ─────────────────────────────────
    async function fetchSlots() {
        try {
            var data = await API.get('/me/boost-status');
            return {
                active: parseInt((data && data.active_boost_count) || 0, 10),
                max:    parseInt((data && data.max_slots) || 3, 10),
                free:   parseInt((data && data.free_slots) || 0, 10),
            };
        } catch (e) {
            return { active: 0, max: 3, free: 3 };
        }
    }

    // ─── Slot-Visualisierung rendern ───────────────────────
    function renderSlots(active, max, myNewPos) {
        var html = '';
        for (var i = 0; i < max; i++) {
            var filled = i < active;
            var isMe = (i + 1) === myNewPos;
            var cls = 'm-pb-slot' + (filled ? ' filled' : '') + (isMe ? ' me' : '');
            var icon = filled ? '\u{1F451}' : (isMe ? '\u{1F451}' : '\u25CB');
            html += '<span class="' + cls + '" aria-hidden="true">' + icon + '</span>';
        }
        return html;
    }

    // ─── Modal erweitern ───────────────────────────────────
    async function enhanceModal(modal) {
        if (modal.getAttribute('data-slots-enhanced')) return;
        modal.setAttribute('data-slots-enhanced', '1');

        var inner = modal.querySelector('.m-pb-modal-inner');
        if (!inner) return;
        var actions = inner.querySelector('.m-pb-actions');
        if (!actions) return;

        var slots = await fetchSlots();
        var slotBox = document.createElement('div');
        slotBox.className = 'm-pb-slots';

        if (slots.free > 0) {
            // Freier Slot – Member belegt naechsten Platz
            var newPos = slots.active + 1;
            slotBox.innerHTML =
                '<div class="m-pb-slots-row">' +
                    renderSlots(slots.active, slots.max, newPos) +
                '</div>' +
                '<div class="m-pb-slots-text">' +
                    '<strong>' + slots.active + ' von ' + slots.max + ' Plaetzen belegt</strong>' +
                    '<br>Dein Boost belegt Platz ' + newPos + ' von ' + slots.max + '.' +
                '</div>';
        } else {
            // Alle belegt – FIFO-Warnung
            slotBox.className = 'm-pb-slots m-pb-slots-warn';
            slotBox.innerHTML =
                '<div class="m-pb-slots-row">' +
                    renderSlots(slots.max, slots.max, 0) +
                '</div>' +
                '<div class="m-pb-slots-text">' +
                    '<span class="m-pb-slots-warn-icon">\u26A0\uFE0F</span>' +
                    '<strong>Alle ' + slots.max + ' Plaetze belegt</strong><br>' +
                    'Dein Boost verdraengt den aeltesten aktiven Boost. Der ' +
                    'betroffene Member erhaelt automatisch einen Voucher zurueck.' +
                '</div>';
        }

        actions.parentNode.insertBefore(slotBox, actions);
    }

    // ─── DOM-Observer ──────────────────────────────────────
    function startObserver() {
        var obs = new MutationObserver(function (mutations) {
            mutations.forEach(function (m) {
                m.addedNodes.forEach(function (node) {
                    if (node.nodeType !== 1) return;
                    if (node.classList && node.classList.contains('m-pb-modal')) {
                        enhanceModal(node);
                    } else if (node.querySelector) {
                        var inner = node.querySelector('.m-pb-modal');
                        if (inner) enhanceModal(inner);
                    }
                });
            });
        });
        obs.observe(document.body, { childList: true, subtree: false });
    }

    // ─── Init ──────────────────────────────────────────────
    function init() {
        injectCSS();
        if (document.body) {
            startObserver();
        } else {
            document.addEventListener('DOMContentLoaded', startObserver);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
