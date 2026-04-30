/**
 * admin-integrations-lite-patch.js v1.0 (LITE)
 * 30.04.2026: Entfernt Payment-Tab, Agent-Tools-Tab und KI-Briefing-Block
 * aus /admin/integrations. In Lite zahlt der Admin nur sein Abo via DS24
 * (kein eigener Stripe/DS24 als Verkaeufer-Provider noetig).
 *
 * Stripe + DS24-Vendor-ID Eingabe sind raus.
 * Affiliate-ID-Eingabe kommt separat unter /admin/referral.
 */
(function () {
    'use strict';

    var BLOCKED_TABS = ['payment', 'tools'];

    function cleanupTabs() {
        var tabBar = document.getElementById('int-tabs');
        if (!tabBar) return;
        var modified = false;
        BLOCKED_TABS.forEach(function (key) {
            var tab = tabBar.querySelector('[data-tab="' + key + '"]');
            if (tab) {
                tab.remove();
                modified = true;
            }
        });
        return modified;
    }

    function cleanupBriefingBlock() {
        // Block "KI-Model fuer Briefings & Coaching" entfernen
        // Sucht nach Container mit Coaching/Briefings-Text
        var content = document.getElementById('int-tab-content');
        if (!content) return;
        var headers = content.querySelectorAll('h2, h3, .card-header, .section-title, strong');
        headers.forEach(function (h) {
            var txt = (h.textContent || '').toLowerCase();
            if (txt.indexOf('briefing') > -1 || txt.indexOf('coaching') > -1) {
                var card = h.closest('.card, [data-section]');
                if (card) card.style.display = 'none';
            }
        });
    }

    function ensureValidTab() {
        // Falls aktiver Tab geblockt war, auf 'active' switchen
        var activeBtn = document.querySelector('#int-tabs .tab.active');
        if (!activeBtn) {
            var firstTab = document.querySelector('#int-tabs .tab');
            if (firstTab) firstTab.click();
        }
    }

    var observer = null;
    function startObserver() {
        if (observer) return;
        observer = new MutationObserver(function () {
            if (location.pathname !== '/admin/integrations') return;
            cleanupTabs();
            cleanupBriefingBlock();
            ensureValidTab();
        });
        observer.observe(document.body, { childList: true, subtree: true });
    }

    function init() {
        startObserver();
        // Mehrere Fallbacks weil Tab-Render asynchron ist
        setTimeout(function () {
            if (location.pathname === '/admin/integrations') {
                cleanupTabs();
                cleanupBriefingBlock();
                ensureValidTab();
            }
        }, 100);
        setTimeout(function () {
            if (location.pathname === '/admin/integrations') {
                cleanupTabs();
                cleanupBriefingBlock();
            }
        }, 500);
        setTimeout(function () {
            if (location.pathname === '/admin/integrations') {
                cleanupTabs();
                cleanupBriefingBlock();
            }
        }, 1500);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    console.log('[Integrations-Lite] v1.0 — Payment+Tools+Briefings raus');
})();
