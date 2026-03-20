/**
 * admin-funnel-templates.js v1.1
 * v1.1: FIX Umlaute korrekt (UTF-8)
 */
(function () {
    const TEMPLATES = {
        webinar: {
            icon: '\uD83D\uDCFA', label: 'Webinar-Funnel', desc: 'Evergreen-Webinar mit Email-Follow-up',
            color: '#8B5CF6', badge: 'Beliebt',
            flow: ['\uD83D\uDCE7 Registrierung', '\uD83D\uDCFA Webinar', '\uD83D\uDE80 Salespage', '\uD83D\uDCB3 Checkout', '\uD83C\uDF89 Danke', '\u2709\uFE0F 5 Follow-ups'],
            metrics: 'Benchmark: 28-35% Opt-in, 8-15% Conversion',
            best_for: 'Coaching, Beratung, Kurse ab 297\u20AC',
        },
        vsl: {
            icon: '\uD83C\uDFAC', label: 'VSL-Funnel', desc: 'Video Sales Letter mit Telefonie',
            color: '#EC4899', badge: 'High-Ticket',
            flow: ['\uD83C\uDFAC VSL Landing', '\uD83D\uDCE7 Opt-in', '\uD83D\uDCC5 Call-Buchung', '\uD83D\uDCDE KI-Anruf', '\uD83D\uDCB3 Checkout', '\uD83D\uDCE6 Upsell'],
            metrics: 'Benchmark: 40-55% Call-Rate bei qualifizierten Leads',
            best_for: 'Premium-Coaching, Agenturen, 1.500\u20AC+',
        },
        course: {
            icon: '\uD83C\uDF93', label: 'Videokurs-Funnel', desc: 'Freebie \u2192 Salespage \u2192 Kurs-Zugang',
            color: '#F97316', badge: 'Starter',
            flow: ['\uD83D\uDCE7 Freebie Opt-in', '\uD83D\uDE80 Kurs-Salespage', '\uD83D\uDCB3 Checkout', '\uD83C\uDF93 Kurs-Zugang', '\u2709\uFE0F Nurture-Mails'],
            metrics: 'Benchmark: 3-7% Cold Traffic Conversion',
            best_for: 'Online-Kurse, Workshops, 47-497\u20AC',
        },
        optin: {
            icon: '\uD83D\uDCE7', label: 'Opt-in Funnel', desc: 'Lead-Magnet \u2192 Follow-up \u2192 Vertrauen',
            color: '#10B981', badge: 'Einfach',
            flow: ['\uD83D\uDCE7 Lead-Magnet', '\uD83C\uDF89 Danke + Download', '\u2709\uFE0F Follow-up Serie', '\uD83D\uDD14 Push Erinnerung'],
            metrics: 'Benchmark: 25-45% Opt-in Rate',
            best_for: 'Listenaufbau, Freebie, Newsletter',
        },
        challenge: {
            icon: '\uD83C\uDFAF', label: 'Challenge-Funnel', desc: '5-Tage Challenge \u2192 Upsell',
            color: '#EAB308', badge: 'Engagement',
            flow: ['\uD83D\uDCE7 Challenge-Anmeldung', '\uD83D\uDCE9 Tag 1-5 Mails', '\uD83D\uDD14 Daily Push', '\uD83D\uDE80 Abschluss-Salespage', '\uD83D\uDCB3 Checkout'],
            metrics: 'Benchmark: 15-25% Kaufrate nach Challenge',
            best_for: 'Community-Aufbau, Fitness, Transformation',
        },
        tripwire: {
            icon: '\uD83D\uDCA1', label: 'Tripwire-Funnel', desc: 'G\u00fcnstiges Einstiegsangebot \u2192 Upsell',
            color: '#3B82F6', badge: 'E-Commerce',
            flow: ['\uD83D\uDCE7 Opt-in', '\uD83D\uDCB3 Tripwire (7-47\u20AC)', '\uD83D\uDCE6 Upsell', '\u2198\uFE0F Downsell', '\uD83C\uDF89 Danke'],
            metrics: 'Benchmark: Tripwire deckt Adkosten, Upsell = Gewinn',
            best_for: 'Digitale Produkte, E-Books, Mini-Kurse',
        },
    };

    if (!document.getElementById('fc-tpl-css')) {
        const s = document.createElement('style'); s.id = 'fc-tpl-css';
        s.textContent = `
.fc-tpl-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:12px}
.fc-tpl-card{border:2px solid #e2e8f0;border-radius:14px;overflow:hidden;cursor:pointer;transition:all .2s;background:#fff}
.fc-tpl-card:hover{border-color:var(--c);box-shadow:0 4px 20px rgba(0,0,0,.08);transform:translateY(-2px)}
.fc-tpl-header{padding:14px 16px;display:flex;align-items:center;gap:10px}
.fc-tpl-icon{font-size:24px;width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.fc-tpl-badge{font-size:9px;padding:2px 7px;border-radius:8px;font-weight:600;text-transform:uppercase;letter-spacing:.3px}
.fc-tpl-flow{padding:0 16px 12px;display:flex;flex-wrap:wrap;gap:4px}
.fc-tpl-step{font-size:10px;padding:3px 8px;border-radius:6px;background:#f8fafc;border:1px solid #e2e8f0;white-space:nowrap}
.fc-tpl-arrow{color:#cbd5e1;font-size:10px;line-height:24px}
.fc-tpl-meta{padding:8px 16px 14px;font-size:11px;color:#64748b;border-top:1px solid #f1f5f9}
.fc-tpl-meta strong{color:#334155}
@media(max-width:640px){.fc-tpl-grid{grid-template-columns:1fr}}
`;
        document.head.appendChild(s);
    }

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
                        ${t.flow.map((step, i) => `<span class="fc-tpl-step">${step}</span>${i < t.flow.length - 1 ? '<span class="fc-tpl-arrow">\u2192</span>' : ''}`).join('')}
                    </div>
                    <div class="fc-tpl-meta">
                        <div>${t.metrics}</div>
                        <div style="margin-top:4px"><strong>Ideal f\u00fcr:</strong> ${t.best_for}</div>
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
    };
})();
