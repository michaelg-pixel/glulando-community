/**
 * glulando.de — ContentFlow Mobile Optimization v1.0
 * Mobil-optimierte Button-Leiste, KPI-Grid, Tabs und Cards
 */

(function() {
    // CSS fuer Mobile Optimierung injizieren
    const style = document.createElement('style');
    style.id = 'acf-mobile-css';
    style.textContent = `
    /* ═══ ContentFlow Mobile ═══ */

    /* Action-Buttons: scrollbare Leiste auf Mobile */
    @media (max-width: 768px) {
        /* Button-Container horizontal scrollbar */
        #acf-btn-strip {
            display: flex !important;
            gap: 6px;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            padding-bottom: 6px;
            scrollbar-width: none;
            margin: 0 -16px;
            padding-left: 16px;
            padding-right: 16px;
        }
        #acf-btn-strip::-webkit-scrollbar { display: none; }
        #acf-btn-strip .btn {
            flex-shrink: 0;
            font-size: 12px !important;
            padding: 6px 10px !important;
            white-space: nowrap;
        }

        /* Header kompakt */
        .acf-header {
            flex-direction: column !important;
            align-items: flex-start !important;
            gap: 8px !important;
        }
        .acf-header .page-title {
            font-size: 20px !important;
        }

        /* KPI Grid: 2x2 statt 4 Spalten */
        #acf-stats.kpi-grid {
            display: grid !important;
            grid-template-columns: 1fr 1fr !important;
            gap: 8px !important;
        }
        #acf-stats .kpi-card {
            padding: 10px !important;
        }
        #acf-stats .kpi-value {
            font-size: 22px !important;
        }
        #acf-stats .kpi-label {
            font-size: 11px !important;
        }

        /* Status Tabs: scrollbar, kompakter */
        #acf-status-tabs {
            gap: 2px !important;
            margin: 0 -16px;
            padding: 0 16px;
        }
        #acf-status-tabs .tab {
            font-size: 12px !important;
            padding: 6px 10px !important;
            white-space: nowrap;
            flex-shrink: 0;
        }

        /* View Toggle + Platform Select: volle Breite */
        #acf-view-toggle {
            width: 100%;
        }
        #acf-view-toggle .btn {
            flex: 1;
            font-size: 12px !important;
        }
        #acf-platform {
            max-width: none !important;
            width: 100% !important;
        }

        /* Content Cards: kompakter */
        .acf-card-img {
            width: 52px !important;
            height: 52px !important;
        }
        .acf-card-title {
            font-size: 14px !important;
        }

        /* Editor Modal: fast Fullscreen */
        .modal-overlay .modal {
            max-width: 100% !important;
            width: 100% !important;
            margin: 0 !important;
            border-radius: 12px 12px 0 0 !important;
            max-height: 95vh !important;
            position: fixed !important;
            bottom: 0 !important;
        }

        /* Grid-2 in Modals: Stack auf kleinen Screens */
        .modal .grid-2 {
            grid-template-columns: 1fr !important;
        }
    }

    /* Sehr kleine Screens (< 380px) */
    @media (max-width: 380px) {
        #acf-btn-strip .btn {
            font-size: 11px !important;
            padding: 5px 8px !important;
        }
        #acf-status-tabs .tab {
            font-size: 11px !important;
            padding: 5px 8px !important;
        }
    }
    `;
    document.head.appendChild(style);

    // ═══ Button-Layout umstrukturieren ═══
    const origPage = window.PageAdminContentFlow;
    if (!origPage) return;

    window.PageAdminContentFlow = async function(params, el) {
        await origPage(params, el);

        // Nur auf Mobile umstrukturieren
        if (window.innerWidth > 768) return;

        // Header-Klasse hinzufuegen
        const header = el.querySelector('.flex.justify-between.items-center.mb-4');
        if (header) header.classList.add('acf-header');

        // Alle Action-Buttons in einen scrollbaren Strip sammeln
        const btnContainer = header?.querySelector('.flex.gap-2.flex-wrap');
        if (!btnContainer) return;

        // Neuen Strip erstellen
        const strip = document.createElement('div');
        strip.id = 'acf-btn-strip';

        // Bestehende Buttons in Strip verschieben
        const btns = btnContainer.querySelectorAll('.btn');
        btns.forEach(btn => strip.appendChild(btn));

        // Auch die dynamisch hinzugefuegten Buttons (Reel, Story, Toolkit)
        ['acf-reel', 'acf-story', 'acf-toolkit'].forEach(id => {
            const b = document.getElementById(id);
            if (b && !strip.contains(b)) strip.appendChild(b);
        });

        // Strip anstelle des alten Containers einsetzen
        btnContainer.replaceWith(strip);

        // Scroll-Hint: leicht nach rechts scrollen und zurueck
        setTimeout(() => {
            if (strip.scrollWidth > strip.clientWidth) {
                strip.scrollTo({ left: 40, behavior: 'smooth' });
                setTimeout(() => strip.scrollTo({ left: 0, behavior: 'smooth' }), 600);
            }
        }, 500);
    };

    if (typeof Router !== 'undefined') Router.add('/admin/content', window.PageAdminContentFlow, {auth: true, admin: true});
})();
