/**
 * glulando.de — ContentFlow Mobile Optimization v2.0
 * v2.0: Fix horizontal overflow, kein negativer Margin mehr
 */

(function() {
    const style = document.createElement('style');
    style.id = 'acf-mobile-css';
    style.textContent = `
    @media (max-width: 768px) {
        /* ★ Verhindere horizontalen Overflow auf der ganzen Seite */
        #app, #app > div, .page-content, main {
            overflow-x: hidden !important;
            max-width: 100vw !important;
        }

        /* Header: Titel + Buttons untereinander */
        .acf-header {
            flex-direction: column !important;
            align-items: stretch !important;
            gap: 8px !important;
        }
        .acf-header .page-title {
            font-size: 20px !important;
        }

        /* Button-Strip: scrollbar OHNE negative Margins */
        #acf-btn-strip {
            display: flex !important;
            gap: 6px;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            padding: 2px 0 8px 0;
            scrollbar-width: none;
            width: 100%;
        }
        #acf-btn-strip::-webkit-scrollbar { display: none; }
        #acf-btn-strip .btn {
            flex-shrink: 0;
            font-size: 12px !important;
            padding: 7px 12px !important;
            white-space: nowrap;
            border-radius: 20px !important;
        }

        /* KPI Grid: 2x2 */
        #acf-stats.kpi-grid {
            display: grid !important;
            grid-template-columns: 1fr 1fr !important;
            gap: 8px !important;
        }
        #acf-stats .kpi-card { padding: 10px !important; }
        #acf-stats .kpi-value { font-size: 22px !important; }
        #acf-stats .kpi-label { font-size: 11px !important; }

        /* Status Tabs: horizontal scroll, volle Breite */
        #acf-status-tabs {
            display: flex !important;
            gap: 4px !important;
            overflow-x: auto !important;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: none;
            width: 100% !important;
        }
        #acf-status-tabs::-webkit-scrollbar { display: none; }
        #acf-status-tabs .tab {
            font-size: 12px !important;
            padding: 6px 10px !important;
            white-space: nowrap;
            flex-shrink: 0;
        }

        /* Filter-Zeile: untereinander */
        #acf-view-toggle { width: 100%; }
        #acf-view-toggle .btn { flex: 1; font-size: 12px !important; }
        #acf-platform { max-width: none !important; width: 100% !important; }

        /* Content Cards: kein Overflow */
        #acf-list .card { overflow: hidden; }

        /* Modals: Bottom-Sheet */
        .modal-overlay .modal {
            max-width: 100% !important;
            width: 100% !important;
            margin: 0 !important;
            border-radius: 16px 16px 0 0 !important;
            max-height: 94vh !important;
            position: fixed !important;
            bottom: 0 !important;
            left: 0 !important;
            right: 0 !important;
        }
        .modal .grid-2 { grid-template-columns: 1fr !important; }

        /* Toolkit Tabs in Modal */
        #ct-tabs {
            overflow-x: auto !important;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: none;
            gap: 2px !important;
        }
        #ct-tabs::-webkit-scrollbar { display: none; }
        #ct-tabs .tab { font-size: 12px !important; white-space: nowrap; flex-shrink: 0; padding: 6px 10px !important; }
    }

    @media (max-width: 380px) {
        #acf-btn-strip .btn { font-size: 11px !important; padding: 6px 10px !important; }
        #acf-status-tabs .tab { font-size: 11px !important; padding: 5px 8px !important; }
    }
    `;
    document.head.appendChild(style);

    // ═══ Button-Layout auf Mobile umstrukturieren ═══
    const origPage = window.PageAdminContentFlow;
    if (!origPage) return;

    window.PageAdminContentFlow = async function(params, el) {
        await origPage(params, el);
        if (window.innerWidth > 768) return;

        // Header-Klasse
        const header = el.querySelector('.flex.justify-between.items-center.mb-4');
        if (header) header.classList.add('acf-header');

        // Button-Container finden
        const btnContainer = header?.querySelector('.flex.gap-2.flex-wrap');
        if (!btnContainer) return;

        // Strip erstellen (OHNE negative Margins)
        const strip = document.createElement('div');
        strip.id = 'acf-btn-strip';

        // Alle Buttons einsammeln (original + dynamisch hinzugefuegte)
        const allBtns = [];
        btnContainer.querySelectorAll('.btn').forEach(b => allBtns.push(b));
        ['acf-reel', 'acf-story', 'acf-toolkit'].forEach(id => {
            const b = document.getElementById(id);
            if (b && !allBtns.includes(b)) allBtns.push(b);
        });

        allBtns.forEach(b => strip.appendChild(b));
        btnContainer.replaceWith(strip);
    };

    if (typeof Router !== 'undefined') Router.add('/admin/content', window.PageAdminContentFlow, {auth: true, admin: true});
})();
