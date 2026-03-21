# GLULANDO — Autonome KI-Bubble: Finaler Plan v3.2

## 🎉 STATUS: ALLE 15 PHASEN KOMPLETT (21.03.2026)

| Phase | Status | Kern-Dateien |
|-------|--------|-------------|
| 1 — Bubble UI + Avatar + States | ✅ | bubble-agent.css, member-agent-bubble-v2.js, BubbleConfigController.php |
| 2 — RAG-Anbindung | ✅ | BubbleChatController.php v2.7 |
| 3 — EditorBridge + Co-Editor | ✅ | BubbleEditorBridge.php, BubbleEditorController.php, member-agent-bubble-editor.js |
| 4 — Mood-Detection + Lernverhalten | ✅ | MoodDetectorService.php, AgentLearningService.php |
| 5 — Voice Clone (TTS) | ✅ | BubbleVoiceController.php, member-agent-bubble-tts.js |
| 6 — Push-Intelligence + Session | ✅ | SessionContextService.php, SmartPushService.php |
| 7 — Intent-Router | ✅ | BubbleIntentRouter.php |
| 8 — Widget-System | ✅ | member-agent-bubble-widgets.js |
| 9 — Produkt-Empfehlungen | ✅ | ProductRecommendationService.php, BubbleRevenueController.php |
| 10 — Micro-Content-Engine | ✅ | MicroContentService.php, MicroContentCron.php |
| 11 — 7-Tage Onboarding | ✅ | OnboardingSequenceService.php, OnboardingAutoStart.php |
| 12 — Feed-Reactions + Buddy | ✅ | FeedReactionService.php, BuddyMatchService.php |
| 13 — Autopilot-Modus | ✅ | AutopilotService.php, AutopilotController.php |
| 14 — Revenue Dashboard | ✅ | SuperAdminBubbleController.php, admin-bubble-revenue.js |
| 15 — Multi-Language | ✅ | MultiLanguageService.php |

**Gesamt: ~30 PHP, ~14 JS, 1 CSS, 10 DB-Tabellen, 18 API-Endpoints, 5 Cron-Jobs**
**Routes:** routes-bubble.php v9, scripts.json v392, cron-hourly.php v1.4

### Deploy-Befehl
```bash
cd /home/glulando/htdocs/glulando.de && git pull origin main && composer dump-autoload && sudo systemctl restart php8.5-fpm
```

### Admin-Seiten
- `/admin/bubble-settings` — Coach-Name, Avatar, Farbe, Voice
- `/admin/bubble-revenue` — ROI, KPIs, Top-Produkte
- `/admin/autopilot` — Toggles, Budget, Live-Status

### System-Prompt Architektur (15 Schichten)
```
1.  Coach-Identität (Name, Stil, Persona)
2.  Intent-Router (navigate/quiz/summarize/recommend/...)
3.  Multi-Language Hint (wenn nicht DE)
4.  Mood-Hint (frustration → empathisch, excitement → feiern)
5.  Buddy-Match (wenn Frage + passender Buddy)
6.  Pending Buddies (nur wenn relevant)
7.  Onboarding-Kontext (Tag X/7, Fokus heute)
8.  Agent-Learnings (Community-Patterns, Confidence > 0.65)
9.  Session-Context (aufgeschobene Tasks, letzte Seite)
10. Member-Context (Kurs-Fortschritt, Quiz, Community)
11. Produkt-Empfehlung (wenn Relevanz > 0.5, max 1/Tag)
12. User-Name + Credits
13. Bubble-Regeln (100-250 Wörter, Chat-Format)
14. RAG-Chunks (Kurs-Wissen)
15. Seiten-Kontext (aktueller Content)
```

---

## Vision

Die KI-Bubble ist der **persoenliche Coach-Clone** des Admins. Sie kennt sein gesamtes Wissen (RAG), spricht in seiner Stimme (Voice Clone), zeigt sein Foto als Avatar, lernt aus Verhalten, handelt autonom als Navigator, Ueberwacher, Co-Editor, sendet intelligente Push-Nachrichten, empfiehlt Produkte, erkennt Emotionen, erstellt Micro-Content, reagiert im Feed und kann im Autopilot-Modus die komplette Community managen.

**Kein Chatbot. Ein lernender, sprechender, verkaufender, empathischer Coach-Klon.**

---

## Die 11 Kernfaehigkeiten

| # | Faehigkeit | Beschreibung |
|---|-----------|-------------|
| 1 | **NAVIGATOR** | Einzige Navigation. Kein Menue. User sagt was er will. |
| 2 | **UEBERWACHER** | Liest DOM, kennt Kontext, erkennt Fehler in Echtzeit. |
| 3 | **CO-EDITOR** | Greift direkt in Editoren ein. Texte verbessern, erweitern, formulieren. |
| 4 | **WISSENS-COACH** | RAG-gestuetzt. Beantwortet im Stil des Coaches. |
| 5 | **SPRECHENDER AVATAR** | Voice Clone (ElevenLabs). Coach-Foto als Avatar. |
| 6 | **PUSH-INTELLIGENCE** | Erinnert, motiviert, begleitet — zur richtigen Zeit. |
| 7 | **PRODUKT-BERATER** | Empfiehlt eigene + Affiliate-Produkte kontextbezogen. |
| 8 | **MOOD-DETECTOR** | Erkennt Frustration, Motivation, Unsicherheit — passt Ton an. |
| 9 | **MICRO-CONTENT-ENGINE** | Generiert Daily Nuggets, Quiz, Zusammenfassungen aus RAG. |
| 10 | **AUTOPILOT** | Admin uebergibt — Bubble managed die Community autonom. |
| 11 | **COMMUNITY-PERSONA** | Reagiert im Feed, begruesst neue Members, matched Buddys. |

---

## Credit-System

| Aktion | Credits | Wer zahlt |
|--------|---------|-----------|
| Navigation | 0 | Kostenlos |
| Proaktive Nachricht (Text) | 0 | Kostenlos |
| Chat bis 5/Tag | 0 | Kostenlos |
| Chat ab 6. Nachricht | 1 pro 5 | Admin-Pool |
| KI-Text generieren | 1-2 | Admin |
| Voice Output (TTS) | 1-2 | Admin-Pool |
| Daily Nugget | 1 | Admin-Pool |
| Quiz des Tages | 1 | Admin-Pool |
| Wochen-Report | 1 | Admin-Pool |
| Feed-Reaktion | 1 | Admin-Pool |
| Onboarding 7 Tage | 5 | Admin-Pool |
| Autopilot/Tag | 15-25 | Admin |
| Buddy-Match | 0 | Kostenlos |
| Mood-Anpassung | 0 | Kein Aufpreis |

---

## Wettbewerbs-Vergleich

| Feature | Skool | Kajabi | Circle | glulando |
|---------|-------|--------|--------|----------|
| KI-Navigation | ❌ | ❌ | ❌ | ✅ |
| Voice Clone | ❌ | ❌ | ❌ | ✅ |
| RAG aus Coach-Wissen | ❌ | ❌ | ❌ | ✅ |
| Mood-Detection | ❌ | ❌ | ❌ | ✅ |
| Auto Micro-Content | ❌ | ❌ | ❌ | ✅ |
| Autopilot-Modus | ❌ | ❌ | ❌ | ✅ |
| 7-Tage KI-Onboarding | ❌ | ❌ | ❌ | ✅ |
| Buddy-Match | ❌ | ❌ | ❌ | ✅ |
| Feed-Reactions als Coach | ❌ | ❌ | ❌ | ✅ |
| KI-ROI Dashboard | ❌ | ❌ | ❌ | ✅ |
| Multi-Language auto | ❌ | ❌ | ❌ | ✅ |
| Credit-basiert | ❌ | ❌ | ❌ | ✅ |
