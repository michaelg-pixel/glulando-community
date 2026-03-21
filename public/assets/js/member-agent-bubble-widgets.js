/**
 * glulando — Bubble Widget System v1.0
 * Quickstart-Widgets im Grid um die Bubble (Home-Modus).
 * Konfigurierbar pro WebApp. Max 6 Widgets sichtbar.
 *
 * Default-Widgets: Kurse, Community, Quiz, Tipp, Credits, Coach-Chat
 * Jedes Widget hat: icon, label, action (route oder bubble-message)
 */

const BubbleWidgets = {
    _rendered: false,

    DEFAULTS: [
        { id:'courses', icon:'&#128218;', label:'Kurse', action:'route', target:'/courses' },
        { id:'community', icon:'&#128101;', label:'Community', action:'route', target:'/feed' },
        { id:'quiz', icon:'&#10067;', label:'Quiz', action:'message', target:'Gib mir ein Quiz!' },
        { id:'tipp', icon:'&#128161;', label:'Tipp', action:'message', target:'Gib mir einen Tipp fuer heute' },
        { id:'credits', icon:'&#128142;', label:'Credits', action:'route', target:'/credits' },
        { id:'coach', icon:'&#128172;', label:'Frage', action:'open_chat', target:'' },
    ],

    /** Render Widgets im Home-Modus */
    render() {
        if (this._rendered) return;
        const wrap = document.getElementById('gl-bubble-wrap');
        if (!wrap || !wrap.classList.contains('mode-home')) return;

        let grid = document.getElementById('bubble-widget-grid');
        if (grid) return;

        grid = document.createElement('div');
        grid.id = 'bubble-widget-grid';
        grid.style.cssText = 'position:absolute;bottom:-100px;left:50%;transform:translateX(-50%);display:grid;grid-template-columns:repeat(3,1fr);gap:10px;width:280px;z-index:3;';

        this.DEFAULTS.forEach(w => {
            const btn = document.createElement('button');
            btn.className = 'bubble-widget-btn';
            btn.dataset.action = w.action;
            btn.dataset.target = w.target;
            btn.style.cssText = 'display:flex;flex-direction:column;align-items:center;gap:4px;padding:12px 8px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1);border-radius:12px;color:#e2e8f0;cursor:pointer;transition:all .2s;backdrop-filter:blur(8px);font-size:11px;border:none;';
            btn.innerHTML = '<span style="font-size:20px;">' + w.icon + '</span><span>' + w.label + '</span>';
            btn.addEventListener('mouseenter', () => { btn.style.background = 'rgba(255,255,255,.12)'; });
            btn.addEventListener('mouseleave', () => { btn.style.background = 'rgba(255,255,255,.06)'; });
            grid.appendChild(btn);
        });

        // Nach der Bubble einfuegen
        const circle = document.getElementById('gl-bubble-circle');
        if (circle) circle.parentNode.insertBefore(grid, circle.nextSibling);

        // Click Handler
        grid.addEventListener('click', (e) => {
            const btn = e.target.closest('.bubble-widget-btn');
            if (!btn) return;
            const action = btn.dataset.action;
            const target = btn.dataset.target;

            switch(action) {
                case 'route':
                    if (typeof Router !== 'undefined') Router.navigate(target);
                    else location.pathname = target;
                    break;
                case 'message':
                    BubbleAgent.togglePanel();
                    setTimeout(() => BubbleAgent.send(target), 300);
                    break;
                case 'open_chat':
                    BubbleAgent.togglePanel();
                    break;
            }
        });

        this._rendered = true;
    },

    destroy() {
        document.getElementById('bubble-widget-grid')?.remove();
        this._rendered = false;
    },

    /** Widgets nur im Home-Modus zeigen */
    update() {
        const wrap = document.getElementById('gl-bubble-wrap');
        if (wrap?.classList.contains('mode-home')) {
            this.render();
        } else {
            this.destroy();
        }
    }
};

/* Mobile: Widget-Grid responsive */
const _widgetStyle = document.createElement('style');
_widgetStyle.textContent = `
@media(max-width:768px){
  #bubble-widget-grid{width:240px!important;gap:8px!important;bottom:-90px!important;}
  .bubble-widget-btn{padding:10px 6px!important;font-size:10px!important;}
  .bubble-widget-btn span:first-child{font-size:18px!important;}
}`;
document.head.appendChild(_widgetStyle);
