/**
 * glulando — Guest Demo Preview v2.0
 * Zeigt eine visuell ansprechende Demo-Vorschau der Plattform
 * mit Fake-Content — kein API-Login nötig.
 */

(function () {

Router.add('/guest', async (_, el) => {
    const brandColor = '#1E40AF';

    el.innerHTML = `
    <div id="guest-demo" style="font-family:'Inter',-apple-system,sans-serif;background:#f8fafc;min-height:100vh;color:#1e293b;">

        <!-- HERO -->
        <div style="background:linear-gradient(135deg,${brandColor} 0%,#3B82F6 50%,#8B5CF6 100%);color:#fff;padding:3rem 1.5rem 2.5rem;text-align:center;position:relative;overflow:hidden;">
            <div style="position:absolute;inset:0;background:url('data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><circle cx=%2220%22 cy=%2230%22 r=%2240%22 fill=%22rgba(255,255,255,0.03)%22/><circle cx=%2280%22 cy=%2270%22 r=%2260%22 fill=%22rgba(255,255,255,0.04)%22/></svg>');"></div>
            <div style="position:relative;max-width:600px;margin:0 auto;">
                <div style="font-size:1.6rem;font-weight:800;letter-spacing:-.5px;margin-bottom:.5rem;"><span style="opacity:.7;">glu</span>lando</div>
                <h1 style="font-size:clamp(1.5rem,5vw,2.2rem);font-weight:700;margin:0 0 .75rem;line-height:1.2;">Deine KI-Business-Community</h1>
                <p style="opacity:.85;font-size:clamp(.9rem,3vw,1.05rem);line-height:1.5;margin:0 0 1.5rem;">Kurse, KI-Coach, Community & Tools — alles an einem Ort. Schau dir an, was dich erwartet.</p>
                <div style="display:flex;gap:.75rem;justify-content:center;flex-wrap:wrap;">
                    <a href="/register" data-link style="background:#fff;color:${brandColor};padding:.75rem 1.5rem;border-radius:10px;font-weight:700;text-decoration:none;font-size:.95rem;box-shadow:0 4px 14px rgba(0,0,0,.15);">Kostenlos starten</a>
                    <a href="/login" data-link style="border:2px solid rgba(255,255,255,.4);color:#fff;padding:.7rem 1.3rem;border-radius:10px;text-decoration:none;font-size:.9rem;">Anmelden</a>
                </div>
            </div>
        </div>

        <div style="max-width:800px;margin:0 auto;padding:0 1rem;">

        <!-- KPI PREVIEW -->
        <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:.75rem;margin:-1.5rem 0 2rem;position:relative;z-index:1;">
            ${[['247','Mitglieder','👥'],['18','Kurse','📚'],['1.2K','Chat-Nachrichten','💬'],['96%','Zufriedenheit','⭐']].map(([v,l,i])=>`
            <div style="background:#fff;border-radius:12px;padding:1rem .75rem;text-align:center;box-shadow:0 2px 12px rgba(0,0,0,.06);">
                <div style="font-size:1.2rem;margin-bottom:.25rem;">${i}</div>
                <div style="font-size:clamp(1.1rem,3vw,1.4rem);font-weight:800;color:${brandColor};">${v}</div>
                <div style="font-size:11px;color:#94a3b8;margin-top:2px;">${l}</div>
            </div>`).join('')}
        </div>

        <!-- SECTION: KI-COACH -->
        <div class="demo-section" style="margin-bottom:2rem;">
            <div style="display:flex;align-items:center;gap:.5rem;margin-bottom:1rem;">
                <span style="font-size:1.3rem;">🤖</span>
                <h2 style="margin:0;font-size:1.15rem;font-weight:700;">KI-Coach</h2>
                <span style="background:#DBEAFE;color:${brandColor};font-size:11px;padding:2px 8px;border-radius:20px;font-weight:600;">Live Demo</span>
            </div>
            <div style="background:#fff;border-radius:14px;overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,.06);">
                <div style="padding:1rem;display:flex;flex-direction:column;gap:.75rem;max-height:280px;">
                    <div style="display:flex;gap:.5rem;align-items:flex-start;">
                        <div style="width:32px;height:32px;border-radius:50%;background:#059669;color:#fff;display:flex;align-items:center;justify-content:center;font-size:14px;flex-shrink:0;">🤖</div>
                        <div style="background:#ECFDF5;border-left:3px solid #059669;padding:10px 14px;border-radius:0 12px 12px 12px;max-width:85%;font-size:.9rem;line-height:1.5;">
                            Hallo! Ich bin dein persönlicher Business-Coach. Ich helfe dir bei Marketing, Content-Strategie und Wachstum. Was beschäftigt dich gerade?
                        </div>
                    </div>
                    <div style="display:flex;gap:.5rem;justify-content:flex-end;">
                        <div style="background:${brandColor};color:#fff;padding:10px 14px;border-radius:12px 0 12px 12px;max-width:75%;font-size:.9rem;">
                            Wie kann ich mehr Leads über Instagram generieren?
                        </div>
                    </div>
                    <div style="display:flex;gap:.5rem;align-items:flex-start;">
                        <div style="width:32px;height:32px;border-radius:50%;background:#059669;color:#fff;display:flex;align-items:center;justify-content:center;font-size:14px;flex-shrink:0;">🤖</div>
                        <div style="background:#ECFDF5;border-left:3px solid #059669;padding:10px 14px;border-radius:0 12px 12px 12px;max-width:85%;font-size:.9rem;line-height:1.5;">
                            Super Frage! Hier sind 3 bewährte Strategien für deine Nische: <strong>1)</strong> Story-Polls für Engagement, <strong>2)</strong> Carousel-Posts mit konkretem Mehrwert, <strong>3)</strong> Reels mit Hook in den ersten 2 Sekunden...
                        </div>
                    </div>
                </div>
                <div style="padding:10px 1rem;border-top:1px solid #f1f5f9;background:#fafbfc;display:flex;gap:.5rem;">
                    <div style="flex:1;background:#f1f5f9;border-radius:8px;padding:10px 12px;font-size:13px;color:#94a3b8;">Nachricht eingeben...</div>
                    <div style="width:38px;height:38px;background:${brandColor};border-radius:8px;display:flex;align-items:center;justify-content:center;color:#fff;font-size:16px;">➤</div>
                </div>
            </div>
        </div>

        <!-- SECTION: KURSE -->
        <div class="demo-section" style="margin-bottom:2rem;">
            <div style="display:flex;align-items:center;gap:.5rem;margin-bottom:1rem;">
                <span style="font-size:1.3rem;">📚</span>
                <h2 style="margin:0;font-size:1.15rem;font-weight:700;">Videokurse</h2>
            </div>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:.75rem;">
                ${[
                    ['🚀','Instagram Masterclass','12 Videos • 4.2h','#3B82F6','Premium'],
                    ['💰','Funnel-Strategie A-Z','8 Videos • 2.8h','#10B981','Frei'],
                    ['🧠','Mindset für Unternehmer','6 Videos • 1.5h','#8B5CF6','Premium'],
                ].map(([emoji,title,meta,color,badge])=>`
                <div style="background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,.06);">
                    <div style="height:100px;background:linear-gradient(135deg,${color}20,${color}40);display:flex;align-items:center;justify-content:center;font-size:2.5rem;">${emoji}</div>
                    <div style="padding:.75rem 1rem;">
                        <h3 style="margin:0 0 .25rem;font-size:.9rem;font-weight:600;">${title}</h3>
                        <div style="display:flex;justify-content:space-between;align-items:center;">
                            <span style="font-size:12px;color:#94a3b8;">${meta}</span>
                            <span style="font-size:11px;padding:2px 8px;border-radius:20px;font-weight:600;${badge==='Premium'?`background:#FEF3C7;color:#D97706;`:`background:#D1FAE5;color:#059669;`}">${badge}</span>
                        </div>
                    </div>
                </div>`).join('')}
            </div>
        </div>

        <!-- SECTION: COMMUNITY FEED -->
        <div class="demo-section" style="margin-bottom:2rem;">
            <div style="display:flex;align-items:center;gap:.5rem;margin-bottom:1rem;">
                <span style="font-size:1.3rem;">💬</span>
                <h2 style="margin:0;font-size:1.15rem;font-weight:700;">Community Feed</h2>
            </div>
            ${[
                ['SM','Sarah M.','Gerade meinen ersten Funnel live geschaltet — 23 Leads am ersten Tag! 🎉 Danke an die Community für die Tipps!','vor 2 Std.','12','4','#E11D48'],
                ['TK','Tim K.','Hat jemand Erfahrung mit Webinar-Funnels? Bin am Überlegen ob sich das für meine Nische lohnt.','vor 5 Std.','8','7','#7C3AED'],
            ].map(([ini,name,text,ago,likes,comments,color])=>`
            <div style="background:#fff;border-radius:12px;padding:1rem;margin-bottom:.75rem;box-shadow:0 2px 12px rgba(0,0,0,.06);">
                <div style="display:flex;gap:.6rem;align-items:center;margin-bottom:.6rem;">
                    <div style="width:36px;height:36px;border-radius:50%;background:${color};color:#fff;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:600;">${ini}</div>
                    <div>
                        <div style="font-weight:600;font-size:.9rem;">${name}</div>
                        <div style="font-size:12px;color:#94a3b8;">${ago}</div>
                    </div>
                </div>
                <p style="margin:0 0 .6rem;font-size:.9rem;line-height:1.5;">${text}</p>
                <div style="display:flex;gap:1rem;font-size:13px;color:#94a3b8;">
                    <span>❤️ ${likes}</span>
                    <span>💬 ${comments}</span>
                </div>
            </div>`).join('')}
        </div>

        <!-- SECTION: FEATURES -->
        <div class="demo-section" style="margin-bottom:2rem;">
            <div style="display:flex;align-items:center;gap:.5rem;margin-bottom:1rem;">
                <span style="font-size:1.3rem;">⚡</span>
                <h2 style="margin:0;font-size:1.15rem;font-weight:700;">Was dich erwartet</h2>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:.6rem;">
                ${[
                    ['🤖','KI-Coach','Persönliche Beratung 24/7'],
                    ['📚','Videokurse','Schritt-für-Schritt lernen'],
                    ['🎥','Live-Webinare','Interaktive Sessions'],
                    ['📊','SmartCRM','Leads & Pipeline'],
                    ['📅','ContentFlow','Content-Kalender mit KI'],
                    ['🛠️','Tool Generator','KI-Tools für dein Business'],
                ].map(([i,t,d])=>`
                <div style="background:#fff;border-radius:10px;padding:.75rem;box-shadow:0 1px 8px rgba(0,0,0,.05);">
                    <div style="font-size:1.3rem;margin-bottom:.25rem;">${i}</div>
                    <div style="font-weight:600;font-size:.85rem;">${t}</div>
                    <div style="font-size:12px;color:#94a3b8;">${d}</div>
                </div>`).join('')}
            </div>
        </div>

        <!-- CTA BOTTOM -->
        <div style="background:linear-gradient(135deg,${brandColor},#3B82F6);border-radius:16px;padding:2rem 1.5rem;text-align:center;color:#fff;margin-bottom:2rem;box-shadow:0 8px 30px rgba(30,64,175,.25);">
            <h2 style="margin:0 0 .5rem;font-size:1.3rem;font-weight:700;">Bereit durchzustarten?</h2>
            <p style="opacity:.85;margin:0 0 1.25rem;font-size:.9rem;">Erstelle dein kostenloses Konto und starte sofort.</p>
            <a href="/register" data-link style="display:inline-block;background:#fff;color:${brandColor};padding:.8rem 2rem;border-radius:10px;font-weight:700;text-decoration:none;font-size:1rem;box-shadow:0 4px 14px rgba(0,0,0,.15);">Jetzt kostenlos registrieren</a>
            <p style="margin:.75rem 0 0;font-size:13px;opacity:.7;">Keine Kreditkarte nötig • Sofort Zugang</p>
        </div>

        </div><!-- /max-width container -->

        <!-- FOOTER -->
        <div style="text-align:center;padding:1.5rem;font-size:13px;color:#94a3b8;border-top:1px solid #e2e8f0;">
            <a href="/login" data-link style="color:${brandColor};text-decoration:none;">Anmelden</a> · 
            <a href="/register" data-link style="color:${brandColor};text-decoration:none;">Registrieren</a>
        </div>

    </div><!-- /guest-demo -->

    <style>
        #guest-demo *{box-sizing:border-box}
        @media(max-width:500px){
            #guest-demo [style*="grid-template-columns:repeat(4"]{grid-template-columns:repeat(2,1fr)!important}
        }
        .demo-section{animation:demoFadeUp .5s ease both}
        .demo-section:nth-child(2){animation-delay:.1s}
        .demo-section:nth-child(3){animation-delay:.2s}
        .demo-section:nth-child(4){animation-delay:.3s}
        .demo-section:nth-child(5){animation-delay:.4s}
        @keyframes demoFadeUp{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:none}}
    </style>`;
}, { auth: false });

})();
