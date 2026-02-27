# 🗺️ Glulando — Vollständige Roadmap
*Stand: Feb 2026*

---

## ✅ ABGESCHLOSSEN

| Was | Status |
|-----|--------|
| MCP Bridge (bridge.glulando.de) | ✅ Live |
| GitHub MCP, Database MCP, Bunny.net MCP, Digistore24 MCP | ✅ |
| Domains + SSL (*.glulando.de) | ✅ |
| CI/CD Pipeline (GitHub Actions → SSH → PM2) | ✅ |

---

## 🟡 Q1 2026 — MVP & Launch (Woche 1–9)

| Phase | Inhalt |
|-------|--------|
| Phase 1 | DB-Schema, Auth, Design-System, Custom Domains |
| Phase 2 | Community Feed + Notifications |
| Phase 3 | KI-Agents (Coach, Support, Onboarding, Sales) + RAG |
| Phase 3b | Behavioral AI Engine + Coach Memory |
| Phase 4 | Video-Kurse + KI-Generator + eigene Video-Uploads |
| Phase 5 | Webinar-Raum (EverWebinar-Style) + VSL |
| Phase 5b | Custom Domain System (CNAME + SSL) |
| Phase 6 | Billing + Digistore24 + Feature-Flags + Credits |
| Phase 6b | Affiliate-Programm (Digistore24 + Link-Generator) |
| Phase 7A | SuperAdmin (Verträge, Revenue, Affiliate) |
| Phase 7B | KundenAdmin (APIs, Skills, Webinar, Email, Support) |
| Phase 7C | Support-System (KI-Tickets, Eskalation) |
| Phase 8 | DSGVO + Launch-Vorbereitung |
| 🚀 | **LAUNCH — Ziel: 200 Founder-Kunden** |

---

## 🔵 Q2 2026 — Conversion & Intelligence (Woche 10–22)

### Quick Wins direkt nach Launch

| Feature | Quelle | Aufwand |
|---------|--------|---------|
| Voice-Input für KI-Coach (Web Speech API + Whisper Fallback) | FEATURE_VOICE_AND_DEVICE_INTELLIGENCE.md | 2-3 Tage |
| Device Intelligence (Mobile vs. Desktop Routing) | FEATURE_VOICE_AND_DEVICE_INTELLIGENCE.md | 1 Tag |
| Nischen-Radar (wöchentlicher Trend-Report) | KI_ERWEITERUNGEN.md | 2-3 Tage |
| Results-to-Proof Pipeline (Auto-Testimonials) | KI_ERWEITERUNGEN.md | 2-3 Tage |
| Content Repurposing Engine (1 Webinar → 8 Formate) | SKILL_CONTENT_REPURPOSING.md | 3-4 Tage |
| Gamification: XP + Streaks + Badges | MASTER_UPDATE.md | 3-5 Tage |
| Nachbar-Erfolge Push-Notifications | MASTER_UPDATE.md | 2-3 Tage |
| **KI-Rechtstext-Generator (Impressum, AGB, DSGVO, AVV)** | ZUKUNFT_RADIKAL_VOL2.md | 2-3 Tage |
| **Live Social Proof Wall (Echtzeit-Aktivitäten)** | ZUKUNFT_RADIKAL_VOL2.md | 2-3 Tage |
| **Micro-Learning: tägliche 5-Min-Lektionen** | ZUKUNFT_RADIKAL_VOL2.md | 3-4 Tage |

### Conversion & Analytics

| Feature | Quelle | Aufwand |
|---------|--------|---------|
| Conversion Intelligence (Tracking-Pixel + KI-Analyse) | SKILL_CONVERSION_INTELLIGENCE.md | 1 Woche |
| Webinar Intelligence Engine (Minute-by-Minute Analyse) | KI_ERWEITERUNGEN.md | 1 Woche |
| Business Intelligence Dashboard (alles auf einen Blick) | KI_ERWEITERUNGEN.md | 1 Woche |
| Living Page System (wöchentliche KI-Optimierung) | KI_ERWEITERUNGEN.md | 1 Woche |
| Invisible A/B Testing | KI_ERWEITERUNGEN.md | 1 Woche |
| **KI-SEO-Autopilot (automatische Blog-Artikel)** | ZUKUNFT_RADIKAL_VOL2.md | 1 Woche |
| **Dynamic Pricing Engine (KI-Preisempfehlungen)** | ZUKUNFT_RADIKAL_VOL2.md | 1 Woche |
| **KI-Wettbewerbsanalyse (Wettbewerber-Tracking)** | ZUKUNFT_RADIKAL_VOL2.md | 3-4 Tage |

### Emotionale Bindung & Retention (WOW-Features — Prio nach Launch)

> Diese Features erzeugen Loyalität die kein Pricing-Modell brechen kann.
> Vollständige Beschreibung: `docs/FUTURE_IDEAS_POOL.md`

| Feature | Kernidee | Aufwand |
|---------|----------|---------|
| **"Dein Zukunfts-Ich" Projektion** | KI berechnet Echtzeit-Projektion basierend auf echtem Nutzertempo: "€800/M in 63 Tagen wenn du so weitermachst." | 3-4 Tage |
| **"Zeitkapsel" — Brief an dich selbst** | Nutzer schreibt in Onboarding Brief an sich in 90 Tagen. KI schickt ihn zurück. Menschen kündigen nicht bevor sie ihren Brief gelesen haben. | 2-3 Tage |
| **"Ghost Mode"** | Nach 7+ Tagen Inaktivität hört Coach auf zu schreiben. Beim nächsten Login nur: "Wo warst du?" — Wie ein Freund, nicht ein Tool. | 1-2 Tage |
| **Predictive Churn** | KI erkennt 14 Tage vor Kündigung Warnsignale. Automatische Save Campaign. Das Problem das alle haben aber niemand löst. | 1 Woche |
| **Content Karma Score** | Mitglieder die helfen, teilen, kommentieren bekommen mehr Features + günstigere Credits. Community wird selbst zum Kanal. | 3-4 Tage |
| **"Nacht-Modus"** | Nach 22 Uhr + emotionale Marker → Coach wechselt in menschlichen Präsenz-Modus. Kein Upsell, kein Strategie-Push. | 1-2 Tage |

### Add-Ons (Umsatz)

| Add-On | Preis | Beschreibung |
|--------|-------|--------------|
| SmartBooking | €9/M | Google Calendar, Auto-Reminder, Buchungsseite |
| ContentFlow | €19/M | Content-Kalender, Multi-Platform, KI-Vorschläge |
| SmartCRM | €15/M | Lead-Pipeline, KI-Scoring, Email-Integration |
| **AutoPilot** | €50/M | KI baut Business in 30 Tagen komplett auf |

### Skalierung DACH

- Ziel: 1.000 aktive WebApps
- flenski → erste glulando-WebApp (White-Label Showcase)
- Affiliate-Kampagne innerhalb flenski (30% Provision)
- Kajabi-Migrations-Kampagne (kostenlose Migration + 3 Monate €1/M)

---

## 🟣 Q3 2026 — Advanced Features & English Market Vorbereitung

| Feature | Quelle | Beschreibung |
|---------|--------|--------------|
| Remotion Video Studio | REMOTION.md | Automatische Social-Media-Videos |
| Milestone Memory Videos | KI_ERWEITERUNGEN.md | Personalisierte Erfolgs-Videos via Remotion |
| Live-Assist Modus | KI_ERWEITERUNGEN.md | Co-Pilot für Webinar-Chats + Community |
| Buddy System | BUDDY_SYSTEM.md | KI-Matching zwischen Members |
| Success Pattern Recognition | SUCCESS_PATTERN_RECOGNITION.md | KI lernt aus Community-Erfolgen |
| White-Label + Agency-Deal | UMSETZUNG.md | {kunde}.eigene-domain.de |
| **Agency White-Label Program (Reseller)** | ZUKUNFT_RADIKAL_VOL2.md | Agenturen verkaufen Glulando unter eigenem Namen |
| **KI-Avatar: Video ohne Kamera (HeyGen)** | ZUKUNFT_RADIKAL_VOL2.md | Faceless Content für Coaches |
| **KI Sales Call Simulator** | ZUKUNFT_RADIKAL_VOL2.md | Voice-Roleplay für Verkaufsgespräche |
| **Story-Zertifikate (personalisiert + Video)** | ZUKUNFT_RADIKAL_VOL2.md | Zertifikate die wirklich geteilt werden |
| **Glulando Academy (YouTube mit eigenen Tools)** | ZUKUNFT_VISION.md | Virales Meta-Marketing |
| **EN-Markt: Infrastruktur vorbereiten** | ZUKUNFT_VISION.md | Multi-Language, Stripe global, Compliance |

### Weitere Wow-Features Q3

| Feature | Kernidee | Aufwand |
|---------|----------|---------|
| **"Erfolgs-DNA Reverse Engineering"** | Nutzer gibt Konkurrenten-URL ein → KI liefert persönlichen Angriffsplan: "Was du übernehmen kannst. Was dein Vorteil ist. Dein 30-Tage-Plan." | 1 Woche |
| **"Mirror Moment" — 90-Tage Selbstbild** | Nach 90 Tagen: KI analysiert alle Gespräche und zeigt dem Nutzer seine eigenen Verhaltensmuster. Menschen teilen sowas. Wird viral. | 1 Woche |
| **"Emotional Signature"** | Nach 4 Wochen kennt die KI die emotionale Uhr des Nutzers. Antwortet freitagabends anders als montagmorgens. Kann kein menschlicher Coach. | 1-2 Wochen |
| **"Stiller Beobachter"** | Coach lädt echte 1:1-Call-Aufzeichnungen hoch (anonymisiert). KI lernt wie er Widerstand auflöst, confrontiert, Ausweichen erkennt. | 2 Wochen |

---

## 🌍 Q4 2026 — International Expansion (English Market)

Vollständige Dokumentation: **ZUKUNFT_VISION.md + ZUKUNFT_RADIKAL_VOL2.md**

| Meilenstein | Beschreibung |
|-------------|--------------|
| Plattform EN-ready | Komplettes Interface auf Englisch |
| KI-Coach EN | Alle Agents auf Englisch, US/UK-Nischen-Daten |
| Zahlungen global | Stripe international, PayPal, Apple Pay |
| Compliance | CCPA (Kalifornien), UK GDPR, CAN-SPAM |
| Positioning EN | Gegen Kajabi, Teachable, Thinkific, Circle.so, Skool |
| Launch-Strategie EN | Product Hunt, AppSumo, YouTube-Creator-Markt |
| **WhatsApp KI-Coach (EN-Markt)** | ZUKUNFT_RADIKAL_VOL2.md — 95% Open-Rate vs. 20% Push |
| **Automatischer Podcast-Kanal** | ZUKUNFT_RADIKAL_VOL2.md — Voice Clone → wöchentliche Episoden automatisch |

---

## 🚀 2027 — Vision & Moonshots

Vollständige Dokumentation: **ZUKUNFT_VISION.md + ZUKUNFT_RADIKAL_VOL2.md**

| Idee | Quelle |
|------|--------|
| KI-Coach Marktplatz (Coaches verkaufen KI-Agenten) | ZUKUNFT_VISION.md |
| Predictive Business Score | ZUKUNFT_VISION.md |
| Cross-Community Intelligence | ZUKUNFT_VISION.md |
| Glulando für Unternehmen (B2B) | ZUKUNFT_VISION.md |
| Emotionaler KI-Coach (EQ-Layer) | ZUKUNFT_VISION.md |
| VIP-Coach: KI-zu-Mensch-Eskalation | ZUKUNFT_RADIKAL_VOL2.md |
| Kollaborative Gruppen-KI (Mastermind) | ZUKUNFT_RADIKAL_VOL2.md |
| Peer-to-Peer Wissenstransfer | ZUKUNFT_VISION.md |
| B2B: HR-Abteilungen als Kunden | FUTURE_IDEAS_POOL.md |
| "Done-With-You" Agency Co-Pilot Modus | FUTURE_IDEAS_POOL.md |
| Memory Transfer beim Coach-Wechsel | FUTURE_IDEAS_POOL.md |

---

## 🌐 2028 — Globale Dominanz

| Idee | Quelle |
|------|--------|
| Automatische Übersetzungs-Engine (DE → 4 Sprachen) | ZUKUNFT_RADIKAL_VOL2.md |
| KI-Franchise-Ansatz (globale WebApp-Netzwerke) | ZUKUNFT_VISION.md |
| Autonome WebApp (Zero-Input Business) | ZUKUNFT_VISION.md |

---

## 📁 Dokumenten-Übersicht (alle relevanten Dateien)

### Architektur & Technologie
| Datei | Inhalt |
|-------|--------|
| TECH_STACK.md | Technologie-Stack vollständig |
| MIGRATIONS.md | Datenbank-Migrationen |
| DEPLOY.md | Deployment-Prozess |
| REST_API.md | API-Dokumentation |
| WEBHOOKS.md | Webhook-Integration |
| MCP_INTEGRATION.md | MCP Bridge Server |
| SECURITY.md | Sicherheitskonzept |
| DOMAIN_SETUP.md | Custom Domain System |

### Features & Planung
| Datei | Inhalt |
|-------|--------|
| PHASE_1_MVP.md | MVP Implementierungsplan |
| UMSETZUNG_GLULANDO_V3-1.md | Vollständiger Phasenplan |
| MASTER_UPDATE.md | Behavioral AI Engine, Gamification |
| CONTENTFLOW.md | ContentFlow Add-On |
| SMARTCRM.md | SmartCRM Add-On |
| AUTO_PILOT_MODE.md | Auto-Pilot Feature |
| BUDDY_SYSTEM.md | Buddy System |
| SUCCESS_PATTERN_RECOGNITION.md | Success Patterns |
| REMOTION.md | Remotion Video Studio |
| CUSTOM_SKILL_BUILDER.md | Skill-Builder für Kunden-Admins |
| API_INTEGRATIONS.md | Alle API-Integrationen |
| FEATURE_VOICE_AND_DEVICE_INTELLIGENCE.md | Voice Input + Device Intelligence ✅ NEU |

### KI-Skills
| Datei | Inhalt |
|-------|--------|
| SKILL.md | RAG-System + Style-Aware RAG |
| SKILL_DSGVO.md | DSGVO-Compliance Skill |
| SKILL_CONVERSION_INTELLIGENCE.md | Performance-Tracking Skill ✅ NEU |
| SKILL_CONTENT_REPURPOSING.md | Content-Weiterverwertung Skill ✅ NEU |
| SKILL_VOICE_INPUT.md | Sprach-Eingabe Skill ✅ NEU |

### Monetarisierung
| Datei | Inhalt |
|-------|--------|
| CREDITS.md | Credit-System |
| CREDITS_CHECKOUT.md | Checkout-Flow |
| PRICING.md | Preismodell |
| REVENUE.md | Revenue-Strategie |
| LAUNCH.md | Launch-Plan |

### Strategie & Wettbewerb
| Datei | Inhalt |
|-------|--------|
| COMPETITIVE_DOMINATION.md | Wettbewerbs-Strategie ✅ NEU |
| FREE_TO_PAID.md | Conversion-Maschine ✅ NEU |
| KI_ERWEITERUNGEN.md | KI-Wow-Features ✅ NEU |
| ZUKUNFT_VISION.md | Vol. 1 — 10 Moonshots + EN-Markt ✅ NEU |
| ZUKUNFT_RADIKAL_VOL2.md | Vol. 2 — 15 radikale neue Ideen ✅ NEU |
| FUTURE_IDEAS_POOL.md | Brainstorming Pool — Wow-Faktor + Psychologie ✅ NEU |

### DSGVO & Rechtliches
| Datei | Inhalt |
|-------|--------|
| DSGVO.md | Vollständiges DSGVO-Konzept |

---

## 💰 Revenue-Projektion

| Zeitpunkt | Einnahmen | Treiber |
|-----------|-----------|---------|
| Launch Woche 9 | ~€140K | 200 Lifetime Deals |
| Monat 3 (Q2 2026) | ~€49K/M | 1.000 WebApps × €49 |
| Monat 6 (Q2 2026) | ~€70K+/M | Add-Ons + Multi-WebApp |
| Monat 12 (Q4 2026) | ~€120K+/M | + EN-Markt Einstieg |
| 2027 | ~€300K+/M | DACH + EN + Agency Reseller |
| 2028 | ~€1M+/M | Global + B2B + Franchise |
