/**
 * admin-funnel-templates.js v2.0
 * v2.0: Split-Test standardmaessig in jeder Vorlage, 6 neue Templates
 */
(function () {
    const TEMPLATES = {
        webinar: {
            icon: '\uD83D\uDCFA', label: 'Webinar-Funnel', desc: 'Evergreen-Webinar mit Email-Follow-up',
            color: '#8B5CF6', badge: 'Beliebt',
            flow: ['\uD83D\uDCE7 Registrierung', '\u26A1 A/B Split', '\uD83D\uDCFA Webinar', '\uD83D\uDE80 Salespage', '\uD83D\uDCB3 Checkout', '\uD83C\uDF89 Danke', '\u2709\uFE0F 5 Follow-ups'],
            split_test: { position: 1, hint: 'Teste 2 Registrierungsseiten gegeneinander' },
            metrics: 'Benchmark: 28-35% Opt-in, 8-15% Conversion',
            best_for: 'Coaching, Beratung, Kurse ab 297\u20AC',
        },
        vsl: {
            icon: '\uD83C\uDFAC', label: 'VSL-Funnel', desc: 'Video Sales Letter mit Telefonie',
            color: '#EC4899', badge: 'High-Ticket',
            flow: ['\uD83C\uDFAC VSL Landing', '\u26A1 A/B Split', '\uD83D\uDCE7 Opt-in', '\uD83D\uDCC5 Call-Buchung', '\uD83D\uDCDE KI-Anruf', '\uD83D\uDCB3 Checkout', '\uD83D\uDCE6 Upsell'],
            split_test: { position: 1, hint: 'Teste 2 VSL-Varianten (Hook / Laenge)' },
            metrics: 'Benchmark: 40-55% Call-Rate bei qualifizierten Leads',
            best_for: 'Premium-Coaching, Agenturen, 1.500\u20AC+',
        },
        course: {
            icon: '\uD83C\uDF93', label: 'Videokurs-Funnel', desc: 'Freebie \u2192 Salespage \u2192 Kurs-Zugang',
            color: '#F97316', badge: 'Starter',
            flow: ['\uD83D\uDCE7 Freebie Opt-in', '\u26A1 A/B Split', '\uD83D\uDE80 Kurs-Salespage', '\uD83D\uDCB3 Checkout', '\uD83C\uDF93 Kurs-Zugang', '\u2709\uFE0F Nurture-Mails'],
            split_test: { position: 1, hint: 'Teste Freebie A vs Freebie B' },
            metrics: 'Benchmark: 3-7% Cold Traffic Conversion',
            best_for: 'Online-Kurse, Workshops, 47-497\u20AC',
        },
        optin: {
            icon: '\uD83D\uDCE7', label: 'Opt-in Funnel', desc: 'Lead-Magnet \u2192 Follow-up \u2192 Vertrauen',
            color: '#10B981', badge: 'Einfach',
            flow: ['\u26A1 A/B Split', '\uD83D\uDCE7 Lead-Magnet', '\uD83C\uDF89 Danke + Download', '\u2709\uFE0F Follow-up Serie', '\uD83D\uDD14 Push Erinnerung'],
            split_test: { position: 0, hint: 'Teste 2 Opt-in Seiten (Headline / Design)' },
            metrics: 'Benchmark: 25-45% Opt-in Rate',
            best_for: 'Listenaufbau, Freebie, Newsletter',
        },
        challenge: {
            icon: '\uD83C\uDFAF', label: 'Challenge-Funnel', desc: '5-Tage Challenge \u2192 Upsell',
            color: '#EAB308', badge: 'Engagement',
            flow: ['\uD83D\uDCE7 Challenge-Anmeldung', '\u26A1 A/B Split', '\uD83D\uDCE9 Tag 1-5 Mails', '\uD83D\uDD14 Daily Push', '\uD83D\uDE80 Salespage', '\uD83D\uDCB3 Checkout'],
            split_test: { position: 1, hint: 'Teste 2 Anmeldeseiten' },
            metrics: 'Benchmark: 15-25% Kaufrate nach Challenge',
            best_for: 'Community-Aufbau, Fitness, Transformation',
        },
        tripwire: {
            icon: '\uD83D\uDCA1', label: 'Tripwire-Funnel', desc: 'Guenstiges Einstiegsangebot \u2192 Upsell',
            color: '#3B82F6', badge: 'E-Commerce',
            flow: ['\uD83D\uDCE7 Opt-in', '\u26A1 A/B Split', '\uD83D\uDCB3 Tripwire (7-47\u20AC)', '\uD83D\uDCE6 Upsell', '\u2198\uFE0F Downsell', '\uD83C\uDF89 Danke'],
            split_test: { position: 1, hint: 'Teste 2 Tripwire-Preise oder -Seiten' },
            metrics: 'Benchmark: Tripwire deckt Adkosten, Upsell = Gewinn',
            best_for: 'Digitale Produkte, E-Books, Mini-Kurse',
        },
        coaching: {
            icon: '\uD83D\uDCC5', label: 'Coaching-Buchung', desc: 'Terminbuchung mit Qualifizierung + Follow-up',
            color: '#06B6D4', badge: 'Coaches',
            flow: ['\uD83D\uDE80 Salespage', '\u26A1 A/B Split', '\uD83D\uDCC5 Termin buchen', '\uD83D\uDCDE KI-Vorab-Call', '\u2709\uFE0F Erinnerung', '\uD83C\uDF89 Danke + Vorbereitung'],
            split_test: { position: 1, hint: 'Teste 2 Salespage-Varianten' },
            metrics: 'Benchmark: 15-30% Buchungsrate, 70-85% Show-up',
            best_for: 'Coaches, Berater, Therapeuten, 1:1 Sessions',
        },
        highticket: {
            icon: '\uD83D\uDC8E', label: 'High-Ticket Funnel', desc: 'Qualifizierung \u2192 Call \u2192 Upsell \u2192 Downsell',
            color: '#7C3AED', badge: 'Premium',
            flow: ['\uD83D\uDCE7 Opt-in', '\uD83C\uDFAC VSL', '\u26A1 A/B Split', '\uD83D\uDCC5 Call buchen', '\uD83D\uDCDE Closer-Call', '\uD83D\uDCB3 Checkout', '\uD83D\uDCE6 Upsell', '\u2198\uFE0F Downsell'],
            split_test: { position: 2, hint: 'Teste VSL-Varianten vor dem Call' },
            metrics: 'Benchmark: 5-12% Close-Rate, 2.000-10.000\u20AC Ticketpreis',
            best_for: 'Premium-Programme, Masterminds, Agenturen',
        },
        membership: {
            icon: '\uD83D\uDD11', label: 'Membership-Funnel', desc: 'Gratis-Inhalt \u2192 Trial \u2192 Bezahl-Mitgliedschaft',
            color: '#059669', badge: 'Recurring',
            flow: ['\uD83D\uDCE7 Gratis-Content', '\u26A1 A/B Split', '\uD83C\uDF81 7-Tage Trial', '\uD83D\uDCB3 Membership Checkout', '\u2709\uFE0F Onboarding-Mails', '\uD83D\uDD14 Engagement Push'],
            split_test: { position: 1, hint: 'Teste 2 Gratis-Content Angebote' },
            metrics: 'Benchmark: 20-35% Trial-Start, 40-60% Trial-to-Paid',
            best_for: 'Communities, Memberships, Abo-Modelle 29-99\u20AC/Monat',
        },
        launch: {
            icon: '\uD83D\uDE80', label: 'Produkt-Launch', desc: 'Vorverkauf \u2192 Warteschleife \u2192 Launch \u2192 Upsell',
            color: '#DC2626', badge: 'Launch',
            flow: ['\uD83D\uDCE7 Warteliste', '\u26A1 A/B Split', '\u2709\uFE0F Launch-Sequenz', '\uD83D\uDD14 Push Countdown', '\uD83D\uDE80 Salespage', '\uD83D\uDCB3 Checkout', '\uD83D\uDCE6 Upsell', '\uD83C\uDF89 Willkommen'],
            split_test: { position: 1, hint: 'Teste 2 Wartelisten-Seiten' },
            metrics: 'Benchmark: 8-18% Conversion in Launch-Phase',
            best_for: 'Kurs-Launches, Produkt-Releases, Event-Tickets',
        },
        replay: {
            icon: '\uD83D\uDD01', label: 'Webinar-Replay', desc: 'Replay mit Verknappung + Upsell-Kette',
            color: '#9333EA', badge: 'Evergreen',
            flow: ['\uD83D\uDCE7 Opt-in', '\uD83D\uDCFA Replay-Seite', '\u26A1 A/B Split', '\u2B07\uFE0F Countdown', '\uD83D\uDCB3 Checkout', '\uD83D\uDCE6 Upsell', '\u2198\uFE0F Downsell', '\u2709\uFE0F Nachfass'],
            split_test: { position: 2, hint: 'Teste 2 Replay-Seiten (mit/ohne Countdown)' },
            metrics: 'Benchmark: 12-22% Replay-to-Sale',
            best_for: 'Evergreen-Systeme, automatisierter Verkauf 24/7',
        },
        application: {
            icon: '\uD83D\uDCCB', label: 'Bewerbungs-Funnel', desc: 'Bewerbung \u2192 Qualifizierung \u2192 Termin',
            color: '#0891B2', badge: 'Agentur',
            flow: ['\uD83D\uDE80 Salespage', '\u26A1 A/B Split', '\uD83D\uDCCB Bewerbung', '\uD83E\uDD16 KI-Scoring', '\uD83D\uDCC5 Termin buchen', '\uD83D\uDCDE Erstgespraech', '\u2709\uFE0F Follow-up'],
            split_test: { position: 1, hint: 'Teste 2 Salespage-Varianten' },
            metrics: 'Benchmark: 25-40% Bewerbungsrate, 60% qualifiziert',
            best_for: 'Agenturen, High-End Coaching, Done-for-you Services',
        },
    };

    // ─── CSS ─────────────────────────────────────────────────────────────────
    if (!document.getElementById('fc-tpl-css')) {
        const s = document.createElement('style'); s.id = 'fc-tpl-css';
        s.textContent = `
.fc-tpl-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:12px}
.fc-tpl-card{border:2px solid #e2e8f0;border-radius:14px;overflow:hidden;cursor:pointer;transition:all .2s;background:#fff}
.fc-tpl-card:hover{border-color:var(--c);box-shadow:0 4px 20px rgba(0,0,0,.08);transform:translateY(-2px)}
.fc-tpl-card.selected{border-color:var(--c);box-shadow:0 0 0 3px color-mix(in srgb,var(--c) 20%,transparent)}
.fc-tpl-header{padding:14px 16px;display:flex;align-items:center;gap:10px}
.fc-tpl-icon{font-size:24px;width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.fc-tpl-badge{font-size:9px;padding:2px 7px;border-radius:8px;font-weight:600;text-transform:uppercase;letter-spacing:.3px}
.fc-tpl-flow{padding:0 16px 10px;display:flex;flex-wrap:wrap;gap:4px}
.fc-tpl-step{font-size:10px;padding:3px 8px;border-radius:6px;background:#f8fafc;border:1px solid #e2e8f0;white-space:nowrap}
.fc-tpl-step.fc-tpl-split{background:rgba(99,102,241,.08);border-color:rgba(99,102,241,.3);color:#6366f1;font-weight:600}
.fc-tpl-arrow{color:#cbd5e1;font-size:10px;line-height:24px}
.fc-tpl-meta{padding:8px 16px 14px;font-size:11px;color:#64748b;border-top:1px solid #f1f5f9}
.fc-tpl-meta strong{color:#334155}
.fc-tpl-split-hint{padding:4px 16px 10px;font-size:10px;color:#6366f1;font-style:italic}
.fc-tpl-cats{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:14px}
.fc-tpl-cat{padding:6px 14px;border-radius:20px;font-size:12px;font-weight:500;cursor:pointer;border:1.5px solid #e2e8f0;background:#fff;color:#64748b;transition:all .15s}
.fc-tpl-cat:hover,.fc-tpl-cat.active{background:#6366f1;color:#fff;border-color:#6366f1}
@media(max-width:640px){.fc-tpl-grid{grid-template-columns:1fr}.fc-tpl-cats{gap:4px}.fc-tpl-cat{font-size:11px;padding:5px 10px}}
`;
        document.head.appendChild(s);
    }

    // ─── Kategorien ──────────────────────────────────────────────────────────
    const CATS = {
        all: 'Alle',
        coaching: 'Coaching',
        sales: 'Verkauf',
        leads: 'Leads',
        evergreen: 'Evergreen',
    };
    const CAT_MAP = {
        webinar: ['coaching','sales','evergreen'], vsl: ['sales','coaching'],
        course: ['sales','leads'], optin: ['leads'], challenge: ['leads','coaching'],
        tripwire: ['sales'], coaching: ['coaching'], highticket: ['sales','coaching'],
        membership: ['sales','evergreen'], launch: ['sales'],
        replay: ['sales','evergreen'], application: ['coaching','leads'],
    };

    let activeFilter = 'all';

    window.FunnelTemplateGallery = {
        render(container, onSelect) {
            const catBar = Object.entries(CATS).map(([k, v]) =>
                `<span class="fc-tpl-cat${k === activeFilter ? ' active' : ''}" data-cat="${k}">${v}</span>`
            ).join('');

            const renderCards = (filter) => {
                return Object.entries(TEMPLATES).filter(([key]) => {
                    if (filter === 'all') return true;
                    return (CAT_MAP[key] || []).includes(filter);
                }).map(([key, t]) => {
                    const flowHtml = t.flow.map((step, i) => {
                        const isSplit = step.includes('A/B Split');
                        return `<span class="fc-tpl-step${isSplit ? ' fc-tpl-split' : ''}">${step}</span>${i < t.flow.length - 1 ? '<span class="fc-tpl-arrow">\u2192</span>' : ''}`;
                    }).join('');
                    return `<div class="fc-tpl-card" data-tpl="${key}" style="--c:${t.color}">
                        <div class="fc-tpl-header">
                            <div class="fc-tpl-icon" style="background:${t.color}15;color:${t.color}">${t.icon}</div>
                            <div style="flex:1;min-width:0">
                                <div style="font-size:13px;font-weight:600;color:#1e293b">${t.label}</div>
                                <div style="font-size:11px;color:#64748b;margin-top:1px">${t.desc}</div>
                            </div>
                            <span class="fc-tpl-badge" style="background:${t.color}15;color:${t.color}">${t.badge}</span>
                        </div>
                        <div class="fc-tpl-flow">${flowHtml}</div>
                        ${t.split_test ? `<div class="fc-tpl-split-hint">\u26A1 ${t.split_test.hint}</div>` : ''}
                        <div class="fc-tpl-meta">
                            <div>${t.metrics}</div>
                            <div style="margin-top:4px"><strong>Ideal f\u00fcr:</strong> ${t.best_for}</div>
                        </div>
                    </div>`;
                }).join('');
            };

            container.innerHTML = `<div class="fc-tpl-cats">${catBar}</div><div class="fc-tpl-grid" id="fc-tpl-cards">${renderCards(activeFilter)}</div>`;

            // Kategorie-Filter
            container.querySelectorAll('.fc-tpl-cat').forEach(cat => {
                cat.addEventListener('click', () => {
                    activeFilter = cat.dataset.cat;
                    container.querySelectorAll('.fc-tpl-cat').forEach(c => c.classList.remove('active'));
                    cat.classList.add('active');
                    const grid = container.querySelector('#fc-tpl-cards');
                    if (grid) grid.innerHTML = renderCards(activeFilter);
                    bindCards();
                });
            });

            function bindCards() {
                container.querySelectorAll('.fc-tpl-card').forEach(card => {
                    card.addEventListener('click', () => {
                        container.querySelectorAll('.fc-tpl-card').forEach(c => c.classList.remove('selected'));
                        card.classList.add('selected');
                        if (onSelect) onSelect(card.dataset.tpl, TEMPLATES[card.dataset.tpl]);
                    });
                });
            }
            bindCards();
        },
        getTemplate(key) { return TEMPLATES[key] || null; },
        getAll() { return TEMPLATES; },
    };
})();
