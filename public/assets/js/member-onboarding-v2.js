/**
 * glulando — Member Onboarding v2.1 (Chat-basiert)
 * v2.1: + Optionaler Telefonie-Consent Schritt (wenn konfiguriert)
 * v2.0: KI-Gespräch statt statisches 3-Schritte Onboarding
 */

Router.add('/onboarding', async function PageOnboardingV2(_, el) {
    Layout.setTitle('Willkommen!');

    const status = await API.get('/onboarding/status');
    if (status?.completed) { Router.navigate('/dashboard', true); return; }

    await API.post('/onboarding/start').catch(() => {});

    el.innerHTML = `
    <div class="gl-onboard-chat">
        <div class="gl-onboard-header">
            <div style="font-size:48px;margin-bottom:8px">🚀</div>
            <h1>Willkommen bei deiner Community!</h1>
            <p>Lass uns in 2 Minuten herausfinden, wie ich dir am besten helfe.</p>
        </div>
        <div class="gl-onboard-msgs" id="ob-msgs"></div>
        <div id="ob-interaction"></div>
    </div>`;

    const msgs = document.getElementById('ob-msgs');
    const inter = document.getElementById('ob-interaction');
    const obData = {};
    let step = 0;

    function addMsg(text, isUser = false) {
        const cls = isUser ? 'gl-bmsg gl-bmsg-user' : 'gl-bmsg gl-bmsg-ai';
        msgs.innerHTML += `<div class="${cls}">${isUser ? H.esc(text) : text}</div>`;
        msgs.scrollTop = msgs.scrollHeight;
    }

    function showChips(options, callback) {
        inter.innerHTML = `<div class="gl-onboard-chips">${
            options.map(o => `<button class="gl-onboard-chip" data-val="${H.esc(o.value)}">${o.icon || ''} ${o.label}</button>`).join('')
        }</div>`;
        inter.querySelectorAll('.gl-onboard-chip').forEach(btn => {
            btn.addEventListener('click', () => {
                const val = btn.dataset.val;
                const label = btn.textContent.trim();
                addMsg(label, true);
                inter.innerHTML = '';
                callback(val);
            });
        });
    }

    function showInput(placeholder, callback) {
        inter.innerHTML = `<div class="gl-onboard-input-row">
            <input id="ob-text" placeholder="${placeholder}" autofocus />
            <button id="ob-send">➤</button>
        </div>`;
        const send = () => {
            const val = document.getElementById('ob-text')?.value?.trim();
            if (!val) return;
            addMsg(val, true);
            inter.innerHTML = '';
            callback(val);
        };
        document.getElementById('ob-send')?.addEventListener('click', send);
        document.getElementById('ob-text')?.addEventListener('keydown', e => { if (e.key === 'Enter') send(); });
        document.getElementById('ob-text')?.focus();
    }

    function showLoading(text = 'Wird vorbereitet...') {
        inter.innerHTML = `<div style="text-align:center;padding:20px;"><div class="spinner-sm" style="display:inline-block;margin-right:8px"></div><span class="text-muted">${text}</span></div>`;
    }

    function showFinish() {
        addMsg('Dein Onboarding ist abgeschlossen! 🎉<br><br>Ich bin ab jetzt <strong>überall</strong> für dich da — klick einfach auf den 🤖 Button unten rechts.');
        inter.innerHTML = `<div style="text-align:center;padding:16px;">
            <button class="btn btn-primary btn-lg" onclick="Router.navigate('/dashboard')" style="padding:14px 40px;font-size:16px;">
                🚀 Zum Dashboard — Loslegen!
            </button>
        </div>`;
    }

    // ─── STEP 1: Begrüßung + Nische ───
    setTimeout(() => {
        addMsg('Hey! Ich bin dein persönlicher KI-Coach. 🤖<br><br>Damit ich dir wirklich helfen kann, erzähl mir kurz: <strong>Was ist dein Business oder worum geht es bei dir?</strong>');
        showInput('z.B. Fitness-Coaching, Online-Shop, Beratung...', async (val) => {
            obData.niche = val;
            await API.post('/onboarding/message', { step: 1, answer: val }).catch(() => {});
            stepLevel();
        });
    }, 600);

    // ─── STEP 2: Level ───
    function stepLevel() {
        setTimeout(() => {
            addMsg(`Cool, <strong>${H.esc(obData.niche)}</strong> — spannende Nische! 💪<br><br>Wo stehst du gerade?`);
            showChips([
                { icon: '🌱', label: 'Ganz am Anfang', value: 'beginner' },
                { icon: '📈', label: 'Hab schon Erfahrung', value: 'intermediate' },
                { icon: '🚀', label: 'Profi — will skalieren', value: 'advanced' },
            ], async (val) => {
                obData.level = val;
                await API.post('/onboarding/message', { step: 2, answer: val }).catch(() => {});
                stepGoal();
            });
        }, 500);
    }

    // ─── STEP 3: Ziel ───
    function stepGoal() {
        const levelMap = { beginner: 'Perfekt, dann zeige ich dir die Grundlagen!', intermediate: 'Super, du hast schon eine Basis!', advanced: 'Top, lass uns skalieren!' };
        setTimeout(() => {
            addMsg(`${levelMap[obData.level] || 'Verstanden!'}<br><br>Was willst du als Erstes erreichen?`);
            showChips([
                { icon: '📝', label: 'Content erstellen', value: 'content' },
                { icon: '🎯', label: 'Kunden gewinnen', value: 'funnel' },
                { icon: '📚', label: 'Kurse durcharbeiten', value: 'learn' },
                { icon: '💰', label: 'Produkt verkaufen', value: 'sell' },
            ], async (val) => {
                obData.goal = val;
                stepQuickWin(val);
            });
        }, 500);
    }

    // ─── STEP 4: KI generiert Quick-Win (Credits!) ───
    async function stepQuickWin(goal) {
        showLoading('Ich erstelle deinen ersten Quick-Win...');

        const goalPrompts = {
            content: `Gib mir 5 konkrete Content-Ideen für die Nische "${obData.niche}". Format: nummerierte Liste mit Emoji + Titel + 1-Satz-Beschreibung.`,
            funnel: `Beschreibe in 5 Schritten einen einfachen Funnel für die Nische "${obData.niche}". Format: nummerierte Liste mit Emoji + Schritt + Erklärung.`,
            learn: `Erstelle einen Lernplan mit 5 Meilensteinen für jemanden in der Nische "${obData.niche}" der ${obData.level === 'beginner' ? 'ganz am Anfang steht' : 'fortgeschritten ist'}. Format: nummerierte Liste.`,
            sell: `Nenne 3 Produktideen die jemand in der Nische "${obData.niche}" sofort verkaufen könnte. Mit geschätztem Preis und Zielgruppe. Format: nummerierte Liste.`,
        };

        try {
            const res = await API.post('/chat/message', {
                message: goalPrompts[goal] || goalPrompts.content,
                agent: 'coach',
                context: { type: 'onboarding', goal }
            });

            if (res?.message) {
                const html = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : H.esc(res.message);
                addMsg(`Hier ist dein erster Quick-Win! 🎁<br><br>${html}`);
            } else {
                addMsg('Ich konnte gerade keinen Quick-Win generieren — aber keine Sorge, wir holen das nach! 😊');
            }
        } catch(e) {
            addMsg('Kleiner Fehler — macht nichts, wir starten trotzdem durch! 💪');
        }

        await API.post('/onboarding/quick-win', { type: goal }).catch(() => {});
        await API.post('/onboarding/complete', obData).catch(() => {});

        // v2.1: Prüfe ob Telefonie verfügbar → optionaler Consent-Schritt
        setTimeout(() => stepTelephonyConsent(), 800);
    }

    // ─── STEP 5 (optional): Telefonie-Consent ───
    async function stepTelephonyConsent() {
        try {
            const consents = await API.get('/member/telephony/consents');
            // Wenn Endpoint 404/Fehler → Telefonie nicht konfiguriert → überspringen
            if (!consents || consents.error) { showFinish(); return; }
            // Wenn bereits Consent vorhanden → überspringen
            const existing = consents.consents || [];
            if (existing.some(c => c.consent_type === 'inbound_calls' && c.granted)) {
                showFinish(); return;
            }
        } catch(e) {
            showFinish(); return;
        }

        addMsg('Noch eine Sache! 📞<br><br>In dieser Community gibt es einen <strong>KI-Telefon-Coach</strong>. Wenn du magst, kann ich dich anrufen um dich zu motivieren oder dir persoenlich zu helfen.<br><br><em>Das ist voellig freiwillig — du kannst es jederzeit in deinem Profil aendern.</em>');

        showChips([
            { icon: '📞', label: 'Klingt gut — aktivieren', value: 'yes' },
            { icon: '⏭️', label: 'Vielleicht spaeter', value: 'skip' },
        ], async (val) => {
            if (val === 'yes') {
                try {
                    await API.post('/member/telephony/consents', {
                        consents: {
                            inbound_calls: true,
                            outbound_reminder: true,
                            outbound_accountability: true,
                        }
                    });
                    addMsg('Perfekt, Telefonie ist aktiviert! 📞✅<br>Du kannst jederzeit unter Profil > Datenschutz alles aendern.');
                } catch(e) {
                    addMsg('Konnte Telefonie gerade nicht aktivieren — kein Problem, du kannst es spaeter in deinem Profil machen.');
                }
            } else {
                addMsg('Kein Problem! Du findest die Option jederzeit unter Profil > Datenschutz.');
            }
            setTimeout(() => showFinish(), 600);
        });
    }

}, { auth: true });
