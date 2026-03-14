/**
 * glulando.de — Visual Page Builder Sidebar v1.4
 * v1.4 — Footer-Editor Button in Sidebar
 */
window.LPBuilderSidebar = (function() {
    let targetSec = 0, targetCol = 0;

    const ELEMENTS = [
        { type: 'headline',      icon: 'fa-heading',          label: 'Ueberschrift',   cat: 'basic' },
        { type: 'text',          icon: 'fa-align-left',       label: 'Text',            cat: 'basic' },
        { type: 'image',         icon: 'fa-image',            label: 'Bild',            cat: 'basic' },
        { type: 'button',        icon: 'fa-mouse-pointer',    label: 'Button',          cat: 'basic' },
        { type: 'video',         icon: 'fa-play-circle',      label: 'Video',           cat: 'basic' },
        { type: 'divider',       icon: 'fa-minus',            label: 'Trennlinie',      cat: 'basic' },
        { type: 'spacer',        icon: 'fa-arrows-alt-v',     label: 'Abstand',         cat: 'basic' },
        { type: 'list',          icon: 'fa-list-ul',          label: 'Liste',           cat: 'content' },
        { type: 'testimonial',   icon: 'fa-quote-right',      label: 'Testimonial',     cat: 'content' },
        { type: 'price_box',     icon: 'fa-tag',              label: 'Preis-Box',       cat: 'content' },
        { type: 'faq',           icon: 'fa-question-circle',  label: 'FAQ',             cat: 'content' },
        { type: 'countdown',     icon: 'fa-clock',            label: 'Countdown',       cat: 'content' },
        { type: 'icon',          icon: 'fa-star',             label: 'Icon',            cat: 'content' },
        { type: 'email_optin',   icon: 'fa-envelope-open',    label: 'E-Mail Opt-in',   cat: 'conversion' },
        { type: 'order_bump',    icon: 'fa-cart-plus',        label: 'Order Bump',      cat: 'conversion' },
        { type: 'pricing_table', icon: 'fa-table',            label: 'Preistabelle',    cat: 'conversion' },
        { type: 'popup_button',  icon: 'fa-external-link-alt',label: 'Popup-Button',    cat: 'conversion' },
        { type: 'sticky_cta',    icon: 'fa-thumbtack',        label: 'Sticky CTA',      cat: 'conversion' },
        { type: 'trust_badges',  icon: 'fa-shield-alt',       label: 'Trust-Badges',    cat: 'trust' },
        { type: 'star_rating',   icon: 'fa-star-half-alt',    label: 'Bewertung',       cat: 'trust' },
        { type: 'logo_bar',      icon: 'fa-images',           label: 'Logo-Leiste',     cat: 'trust' },
        { type: 'counter',       icon: 'fa-sort-numeric-up',  label: 'Zaehler',         cat: 'trust' },
        { type: 'evergreen_timer',icon:'fa-hourglass-half',   label: 'Evergreen-Timer',  cat: 'scarcity' },
        { type: 'seats_counter', icon: 'fa-users',            label: 'Plaetze-Zaehler', cat: 'scarcity' },
        { type: 'progress_bar',  icon: 'fa-tasks',            label: 'Fortschritt',     cat: 'scarcity' },
        { type: 'tabs',          icon: 'fa-folder',           label: 'Tabs',            cat: 'layout' },
        { type: 'accordion',     icon: 'fa-layer-group',      label: 'Akkordeon',       cat: 'layout' },
        { type: 'carousel',      icon: 'fa-images',           label: 'Karussell',       cat: 'layout' },
        { type: 'alert_box',     icon: 'fa-exclamation-triangle',label:'Info-Box',       cat: 'layout' },
        { type: 'html',          icon: 'fa-code',             label: 'Custom HTML',     cat: 'advanced' },
        { type: 'cookie_banner', icon: 'fa-cookie-bite',      label: 'Cookie-Banner',   cat: 'advanced' },
    ];

    const LAYOUTS = [
        { key: '1',               label: 'Volle Breite',       cols: ['████████'] },
        { key: '1/2 1/2',         label: '2 gleich',           cols: ['████','████'] },
        { key: '1/3 2/3',         label: '1/3 + 2/3',         cols: ['██','█████'] },
        { key: '2/3 1/3',         label: '2/3 + 1/3',         cols: ['█████','██'] },
        { key: '1/3 1/3 1/3',     label: '3 gleich',           cols: ['██','██','██'] },
        { key: '1/4 1/2 1/4',     label: '1/4 + 1/2 + 1/4',   cols: ['█','████','█'] },
        { key: '1/4 1/4 1/4 1/4', label: '4 gleich',           cols: ['█','█','█','█'] },
        { key: '1/4 3/4',         label: '1/4 + 3/4',         cols: ['█','██████'] },
        { key: '3/4 1/4',         label: '3/4 + 1/4',         cols: ['██████','█'] },
    ];

    function init() { renderPalette(); }

    function renderPalette() {
        const sidebar = document.getElementById('builder-sidebar');
        if (!sidebar) return;
        const cats = { basic:'Grundlagen', content:'Inhalte', conversion:'Conversion', trust:'Trust & Proof', scarcity:'Scarcity', layout:'Layout', advanced:'Erweitert' };
        let html = '<div class="b-sb-header"><h3>Elemente</h3></div>';

        // Footer-Editor Button
        html += '<div style="padding:0 12px 8px"><button onclick="LPBuilderFooter.showPanel()" style="width:100%;padding:10px;border:1.5px dashed #8b5cf6;border-radius:10px;background:#f5f3ff;color:#7c3aed;font-weight:600;font-size:13px;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:8px;transition:all .15s" onmouseover="this.style.background=\'#ede9fe\'" onmouseout="this.style.background=\'#f5f3ff\'"><i class="fas fa-shoe-prints"></i> Footer bearbeiten</button></div>';

        html += '<div class="b-sb-search"><input type="text" placeholder="Element suchen..." oninput="LPBuilderSidebar.filter(this.value)"><i class="fas fa-search"></i></div>';
        for (const [cat, label] of Object.entries(cats)) {
            const items = ELEMENTS.filter(e => e.cat === cat);
            if (!items.length) continue;
            html += `<div class="b-sb-cat" data-cat="${cat}"><div class="b-sb-cat-label">${label}</div><div class="b-sb-grid">`;
            items.forEach(e => {
                html += `<div class="b-sb-item" draggable="true" data-type="${e.type}" ondragstart="LPBuilderSidebar.onDrag(event,'${e.type}')" onclick="LPBuilderSidebar.onClick('${e.type}')"><i class="fas ${e.icon}"></i><span>${e.label}</span></div>`;
            });
            html += '</div></div>';
        }
        sidebar.innerHTML = html;
    }

    function filter(query) {
        const q = query.toLowerCase();
        document.querySelectorAll('.b-sb-item').forEach(item => {
            const match = item.textContent.toLowerCase().includes(q) || item.dataset.type.includes(q);
            item.style.display = match ? '' : 'none';
        });
        document.querySelectorAll('.b-sb-cat').forEach(cat => {
            const vis = cat.querySelectorAll('.b-sb-item[style=""], .b-sb-item:not([style])');
            cat.style.display = vis.length ? '' : 'none';
        });
    }

    function onDrag(e, type) { e.dataTransfer.setData('element-type', type); e.dataTransfer.effectAllowed = 'copy'; }
    function onClick(type) { LPBuilder.addElement(targetSec, targetCol, type); closeMobileSheet(); }

    function showFor(secIdx, colIdx) {
        targetSec = secIdx;
        targetCol = colIdx;
        if (window.innerWidth < 768) {
            showMobileSheet();
        } else {
            const sidebar = document.getElementById('builder-sidebar');
            if (sidebar) {
                sidebar.scrollTop = 0;
                sidebar.classList.add('b-sb-highlight');
                setTimeout(() => sidebar.classList.remove('b-sb-highlight'), 1200);
            }
            const settings = document.getElementById('builder-settings');
            if (settings) settings.classList.remove('open');
        }
    }

    function showLayoutPicker(secIdx) {
        const modal = document.getElementById('builder-layout-modal');
        if (!modal) return;
        modal.dataset.secIdx = secIdx;
        let html = '<div class="b-layout-grid">';
        LAYOUTS.forEach(l => {
            html += `<button class="b-layout-opt" onclick="LPBuilderSidebar.pickLayout('${l.key}')"><div class="b-layout-preview">${l.cols.map(c => `<span style="flex:${c.length}">${c}</span>`).join('')}</div><span>${l.label}</span></button>`;
        });
        modal.querySelector('.b-modal-body').innerHTML = html;
        modal.classList.remove('hidden');
    }

    function pickLayout(key) {
        const modal = document.getElementById('builder-layout-modal');
        const secIdx = +(modal?.dataset.secIdx ?? 0);
        LPBuilder.setLayout(secIdx, key);
        modal?.classList.add('hidden');
    }

    function showMobileSheet() {
        const sheet = document.getElementById('builder-mobile-sheet');
        if (sheet) { sheet.classList.add('open'); renderPaletteInto(sheet.querySelector('.b-sheet-body')); }
    }
    function closeMobileSheet() { document.getElementById('builder-mobile-sheet')?.classList.remove('open'); }

    function renderPaletteInto(container) {
        if (!container) return;
        const cats = { basic:'Grundlagen', conversion:'Conversion', trust:'Trust', scarcity:'Scarcity', layout:'Layout', advanced:'Erweitert' };
        let html = '<div style="padding:8px 4px"><button onclick="LPBuilderFooter.showPanel();LPBuilderSidebar.closeMobileSheet()" style="width:100%;padding:10px;border:1.5px dashed #8b5cf6;border-radius:10px;background:#f5f3ff;color:#7c3aed;font-weight:600;font-size:13px;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:8px"><i class="fas fa-shoe-prints"></i> Footer</button></div>';
        for (const [cat, label] of Object.entries(cats)) {
            const items = ELEMENTS.filter(e => e.cat === cat);
            if (!items.length) continue;
            html += `<div class="b-sb-cat-label" style="padding:8px 4px;font-weight:600;font-size:12px;color:#6b7280">${label}</div><div class="b-sb-grid">`;
            items.forEach(e => { html += `<div class="b-sb-item" onclick="LPBuilderSidebar.onClick('${e.type}')"><i class="fas ${e.icon}"></i><span>${e.label}</span></div>`; });
            html += '</div>';
        }
        container.innerHTML = html;
    }

    return { init, renderPalette, filter, onDrag, onClick, showFor, showLayoutPicker, pickLayout, showMobileSheet, closeMobileSheet };
})();
