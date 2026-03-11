/**
 * glulando.de — Pricing Toggle Element v1.0
 * Toggle switch that controls all price_box elements in the same section
 * Switches between monthly/yearly pricing with save badge
 */
(function() {
    var E = window.LPBuilderElements, S = window.LPBuilderSettings;
    if (!E || !S) return;

    // ─── Register create ───
    var _create = E.create;
    E.create = function(type) {
        if (type !== 'pricing_toggle') return _create(type);
        return {
            id: 'e_' + Math.random().toString(36).substr(2, 6), type: 'pricing_toggle',
            content: {
                label_left: 'Monatlich', label_right: 'Jaehrlich',
                save_badge: 'Spare 20%', default_mode: 'monthly'
            }, styles: {}
        };
    };

    // ─── Render ───
    var _render = E.render;
    E.render = function(el) {
        if (el.type !== 'pricing_toggle') return _render(el);
        var c = el.content || {};
        var isYearly = c.default_mode === 'yearly';
        var badge = c.save_badge ? '<span style="background:#10b981;color:#fff;font-size:11px;font-weight:700;padding:3px 10px;border-radius:20px;margin-left:8px">' + esc(c.save_badge) + '</span>' : '';

        return '<div style="display:flex;align-items:center;justify-content:center;gap:12px;padding:16px 0">'
            + '<span class="pt-label-left" style="font-size:15px;font-weight:' + (isYearly ? '400' : '700') + ';color:' + (isYearly ? '#94a3b8' : '#1f2937') + '">' + esc(c.label_left || 'Monatlich') + '</span>'
            + '<div style="width:52px;height:28px;border-radius:14px;background:' + (isYearly ? 'var(--primary,#8b5cf6)' : '#cbd5e1') + ';position:relative;cursor:pointer;transition:background .3s">'
            + '<div style="width:22px;height:22px;border-radius:50%;background:#fff;position:absolute;top:3px;' + (isYearly ? 'right:3px' : 'left:3px') + ';box-shadow:0 1px 4px rgba(0,0,0,.2);transition:all .3s"></div></div>'
            + '<span class="pt-label-right" style="font-size:15px;font-weight:' + (isYearly ? '700' : '400') + ';color:' + (isYearly ? '#1f2937' : '#94a3b8') + '">' + esc(c.label_right || 'Jaehrlich') + badge + '</span>'
            + '<div style="font-size:11px;color:#94a3b8;margin-top:4px;text-align:center;width:100%"><i class="fas fa-toggle-on"></i> Steuert alle Preis-Boxen in dieser Section</div>'
            + '</div>';
    };

    // ─── Settings ───
    var _show = S.showElement;
    S.showElement = function(el, si, ci, ei) {
        if (el.type !== 'pricing_toggle') return _show(el, si, ci, ei);
        var c = el.content || {};
        S._cur = { si: si, ci: ci, ei: ei, el: el };
        var panel = document.querySelector('#builder-settings .b-set-body');
        var h = document.querySelector('#builder-settings .b-set-header');
        if (h) h.innerHTML = '<i class="fas fa-toggle-on"></i> Pricing Toggle <button onclick="document.getElementById(\'builder-settings\').classList.remove(\'open\')"><i class="fas fa-times"></i></button>';
        if (!panel) return;

        var html = tf('Label links', c.label_left || 'Monatlich', 'label_left')
            + tf('Label rechts', c.label_right || 'Jaehrlich', 'label_right')
            + tf('Spar-Badge', c.save_badge || '', 'save_badge')
            + '<div class="b-set-group"><label>Standard</label><select onchange="PricingToggle.upd(\'default_mode\',this.value)">'
            + '<option value="monthly"' + (c.default_mode !== 'yearly' ? ' selected' : '') + '>Monatlich</option>'
            + '<option value="yearly"' + (c.default_mode === 'yearly' ? ' selected' : '') + '>Jaehrlich</option>'
            + '</select></div>';

        panel.innerHTML = html;
    };

    function tf(l, v, k) { return '<div class="b-set-group"><label>' + l + '</label><input type="text" value="' + esc(v) + '" onchange="PricingToggle.upd(\'' + k + '\',this.value)"></div>'; }
    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    function getEl() { var c = S._cur; if (!c) return null; var d = LPBuilder.getData(); return d.sections[c.si] && d.sections[c.si].columns[c.ci] && d.sections[c.si].columns[c.ci].elements[c.ei]; }
    function refresh() { var c = S._cur; if (c) S.showElement(c.el, c.si, c.ci, c.ei); LPBuilder.render(); }

    window.PricingToggle = {
        upd: function(k, v) { var el = getEl(); if (el) { el.content[k] = v; refresh(); } }
    };

    // ─── Add to sidebar ───
    if (window.LPBuilderSidebar) {
        var sb = window.LPBuilderSidebar;
        var origInit = sb.init;
        sb.init = function() {
            origInit();
            // Inject toggle item after price_box in content category
            var grids = document.querySelectorAll('.b-sb-cat[data-cat="conversion"] .b-sb-grid');
            if (grids.length) {
                var item = document.createElement('div');
                item.className = 'b-sb-item';
                item.draggable = true;
                item.dataset.type = 'pricing_toggle';
                item.setAttribute('ondragstart', "LPBuilderSidebar.onDrag(event,'pricing_toggle')");
                item.setAttribute('onclick', "LPBuilderSidebar.onClick('pricing_toggle')");
                item.innerHTML = '<i class="fas fa-toggle-on"></i><span>Preis-Toggle</span>';
                grids[0].appendChild(item);
            }
        };
    }
})();
