/**
 * admin-funnel-templates.js v1.0
 * Visuelle Funnel-Vorlagen-Galerie mit Flow-Diagramm-Vorschau.
 * Patcht den "Neuer Funnel" Modal in admin-funnels.js.
 */
(function () {
    const TEMPLATES = {
        webinar: {
            icon: '&#x1F4FA;', label: 'Webinar-Funnel', desc: 'Evergreen-Webinar mit Email-Follow-up',
            color: '#8B5CF6', badge: 'Beliebt',
            flow: ['&#x1F4E7; Registrierung', '&#x1F4FA; Webinar', '&#x1F680; Salespage', '&#x1F4B3; Checkout', '&#x1F389; Danke', '&#x2709;&#xFE0F; 5 Follow-ups'],
            metrics: 'Benchmark: 28-35% Opt-in, 8-15% Conversion',
            best_for: 'Coaching, Beratung, Kurse ab 297&#x20AC;',
        },
        vsl: {
            icon: '&#x1F3AC;', label: 'VSL-Funnel', desc: 'Video Sales Letter mit Telefonie',
            color: '#EC4899', badge: 'High-Ticket',
            flow: ['&#x1F3AC; VSL Landing', '&#x1F4E7; Opt-in', '&#x1F4C5; Call-Buchung', '&#x1F4DE; KI-Anruf', '&#x1F4B3; Checkout', '&#x1F4E6; Upsell'],
            metrics: 'Benchmark: 40-55% Call-Rate bei qualifizierten Leads',
            best_for: 'Premium-Coaching, Agenturen, 1.500&#x20AC;+',
        },
        course: {
            icon: '&#x1F393;', label: 'Videokurs-Funnel', desc: 'Freebie → Salespage → Kurs-Zugang',
            color: '#F97316', badge: 'Starter',
            flow: ['&#x1F4E7; Freebie Opt-in', '&#x1F680; Kurs-Salespage', '&#x1F4B3; Checkout', '&#x1F393; Kurs-Zugang', '&#x2709;&#xFE0F; Nurture-Mails'],
            metrics: 'Benchmark: 3-7% Cold Traffic Conversion',
            best_for: 'Online-Kurse, Workshops, 47-497&#x20AC;',
        },
        optin: {
            icon: '&#x1F4E7;', label: 'Opt-in Funnel', desc: 'Lead-Magnet → Follow-up → Vertrauen',
            color: '#10B981', badge: 'Einfach',
            flow: ['&#x1F4E7; Lead-Magnet', '&#x1F389; Danke + Download', '&#x2709;&#xFE0F; Follow-up Serie', '&#x1F514; Push Erinnerung'],
            metrics: 'Benchmark: 25-45% Opt-in Rate',
            best_for: 'Listenaufbau, Freebie, Newsletter',
        },
        challenge: {
            icon: '&#x1F3AF;', label: 'Challenge-Funnel', desc: '5-Tage Challenge → Upsell',
            color: '#EAB308', badge: 'Engagement',
            flow: ['&#x1F4E7; Challenge-Anmeldung', '&#x1F4E9; Tag 1-5 Mails', '&#x1F514; Daily Push', '&#x1F680; Abschluss-Salespage', '&#x1F4B3; Checkout'],
            metrics: 'Benchmark: 15-25% Kaufrate nach Challenge',
            best_for: 'Community-Aufbau, Fitness, Transformation',
        },
        tripwire: {
            icon: '&#x1F4A1;', label: 'Tripwire-Funnel', desc: 'Guenstiges Einstiegsangebot → Upsell',
            color: '#3B82F6', badge: 'E-Commerce',
            flow: ['&#x1F4E7; Opt-in', '&#x1F4B3; Tripwire (7-47&#x20AC;)', '&#x1F4E6; Upsell', '&#x2198;&#xFE0F; Downsell', '&#x1F389; Danke'],
            metrics: 'Benchmark: Tripwire deckt Adkosten, Upsell = Gewinn',
            best_for: 'Digitale Produkte, E-Books, Mini-Kurse',
        },
    };

    // CSS injizieren
    if (!document.getElementById('fc-tpl-css')) {
        const s = document.createElement('style'); s.id = 'fc-tpl-css';
        s.textContent = `
.fc-tpl-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:12px;padding:16px}
.fc-tpl-card{border:2px solid #e2e8f0;border-radius:14px;overflow:hidden;cursor:pointer;transition:all .2s;background:#fff}
.fc-tpl-card:hover{border-color:var(--c);box-shadow:0 4px 20px rgba(0,0,0,.08);transform:translateY(-2px)}
.fc-tpl-card.selected{border-color:var(--c);box-shadow:0 0 0 3px color-mix(in srgb, var(--c) 20%, transparent)}
.fc-tpl-header{padding:14px 16px;display:flex;align-items:center;gap:10px}
.fc-tpl-icon{font-size:24px;width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.fc-tpl-badge{font-size:9px;padding:2px 7px;border-radius:8px;font-weight:600;text-transform:uppercase;letter-spacing:.3px}
.fc-tpl-flow{padding:0 16px 12px;display:flex;flex-wrap:wrap;gap:4px}
.fc-tpl-step{font-size:10px;padding:3px 8px;border-radius:6px;background:#f8fafc;border:1px solid #e2e8f0;white-space:nowrap}
.fc-tpl-arrow{color:#cbd5e1;font-size:10px;line-height:24px}
.fc-tpl-meta{padding:8px 16px 14px;font-size:11px;color:#64748b;border-top:1px solid #f1f5f9}
.fc-tpl-meta strong{color:#334155}
@media(max-width:640px){.fc-tpl-grid{grid-template-columns:1fr;padding:12px}}
`;
        document.head.appendChild(s);
    }

    // Globale Funktion: Template-Galerie rendern
    window.FunnelTemplateGallery = {
        render(container, onSelect) {
            container.innerHTML = `<div class="fc-tpl-grid">${Object.entries(TEMPLATES).map(([key, t]) => `
                <div class="fc-tpl-card" data-tpl="${key}" style="--c:${t.color}">
                    <div class="fc-tpl-header">
                        <div class="fc-tpl-icon" style="background:${t.color}15;color:${t.color}">${t.icon}</div>
                        <div style="flex:1;min-width:0">
                            <div style="font-size:13px;font-weight:600;color:#1e293b">${t.label}</div>
                            <div style="font-size:11px;color:#64748b;margin-top:1px">${t.desc}</div>
                        </div>
                        <span class="fc-tpl-badge" style="background:${t.color}15;color:${t.color}">${t.badge}</span>
                    </div>
                    <div class="fc-tpl-flow">
                        ${t.flow.map((step, i) => `<span class="fc-tpl-step">${step}</span>${i < t.flow.length - 1 ? '<span class="fc-tpl-arrow">&rarr;</span>' : ''}`).join('')}
                    </div>
                    <div class="fc-tpl-meta">
                        <div>${t.metrics}</div>
                        <div style="margin-top:4px"><strong>Ideal fuer:</strong> ${t.best_for}</div>
                    </div>
                </div>
            `).join('')}</div>`;

            container.querySelectorAll('.fc-tpl-card').forEach(card => {
                card.addEventListener('click', () => {
                    container.querySelectorAll('.fc-tpl-card').forEach(c => c.classList.remove('selected'));
                    card.classList.add('selected');
                    if (onSelect) onSelect(card.dataset.tpl, TEMPLATES[card.dataset.tpl]);
                });
            });
        },

        getTemplate(key) { return TEMPLATES[key] || null; },
        getAllKeys() { return Object.keys(TEMPLATES); },
    };

    // Patch: "Neuer Funnel" Modal erweitern
    const origAppend = document.body.appendChild.bind(document.body);
    const observer = new MutationObserver(() => {
        const tplList = document.getElementById('tpl-list');
        if (!tplList || tplList.dataset.enhanced) return;
        tplList.dataset.enhanced = '1';

        // Original-Buttons durch Galerie ersetzen
        const wizard = tplList.querySelector('[data-tpl="wizard"]');
        const divider = tplList.querySelector('.border-t');
        // Alles nach dem Divider durch die Galerie ersetzen
        const oldBtns = tplList.querySelectorAll('[data-tpl]:not([data-tpl="wizard"])');
        oldBtns.forEach(b => b.remove());
        if (divider) divider.remove();

        const gallery = document.createElement('div');
        gallery.id = 'tpl-gallery';
        gallery.style.cssText = 'border-top:1px solid #e2e8f0;margin-top:8px';
        tplList.appendChild(gallery);

        FunnelTemplateGallery.render(gallery, (key, tpl) => {
            // Trigger den vorhandenen Create-Flow
            const form = tplList.parentElement.querySelector('#tpl-form');
            const list = tplList;
            if (form && list) {
                list.classList.add('hidden');
                form.classList.remove('hidden');
                form.querySelector('#new-funnel-title')?.focus();
                // Template-Key merken
                form.dataset.selectedTpl = key;
            }
        });
    });
    observer.observe(document.body, { childList: true, subtree: true });
})();
