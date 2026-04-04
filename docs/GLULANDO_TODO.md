# GLULANDO — Vollstaendige TODO-Liste
## Stand: 05. April 2026

> Letztes Update: **Premium Spaces + Push-System + Autonomer Space-Creator** (05.04.2026)

---

## SEIT LETZTEM UPDATE ERLEDIGT (04.–05.04.2026)

### Premium Spaces — Kostenpflichtige Community-Raeume
- Paid Spaces als exklusive KI-Content-Kanaele implementiert
- Stripe Checkout (Abo + Einmalzahlung) via `SpaceCheckoutController`
- `SpacePaymentService` verarbeitet Stripe Webhooks (Zugang/Kuendigung/Zahlung)
- Members duerfen in Paid Spaces nur kommentieren, nicht posten
- `PremiumContentGuard` v1.2 — 3-Stufen Quality Gate + Sicherheitsluecke in PostController geschlossen
- Admin-Modal erweitert: Quality-Settings (Min. Zeichen, KI-Check, Admin-Freigabe)
- Teaser-Seite mit Blurred Posts, Social Proof, Benefits-Checkmarks, Stripe CTA
- Moderation-Queue: Admin kann Posts genehmigen/ablehnen

### Autonomer Space-Creator
- KI erkennt Themen-Chancen aus Posts, Kommentaren, Coach-Memory, Engagement-Hotspots
- Erstellt Paid Spaces autonom: Name, Beschreibung, Teaser, Benefits, Preis
- 4 Initial-Posts (Willkommen gepinnt, Anleitung, Fallstudie, These)
- Ankuendigung im Haupt-Feed
- Safeguards: Min 10 Members, Max 5 Paid Spaces, 7-Tage Cooldown
- Entscheidungs-Log in `space_auto_proposals`

### PremiumSpaceContentEngine
- Hourly Cron: Automatische KI-Posts fuer Paid Spaces
- Text-Posts (70%): 150-400 Woerter, Praxis-Tipps, Fallstudien, Strategien
- Video-Posts (30%): ReelGenerator → fal.ai + TTS + FFmpeg → Bunny.net Upload
- Max 2 Posts/Tag, 8-21 Uhr, 50% Chance/Stunde

### Push-System komplett ueberarbeitet
- `CommunityPushService` v1.1 — 4 neue Trigger:
  - Coach postet im Feed → Push an alle Members
  - Gamification-Punkte verdient → Push an den Member
  - Reaction auf Post → Push an Post-Autor (gruppiert)
  - Neuer Space-Post → Push an Space-Members
- `SpaceNotificationService` v1.1 — Member-Push + Teaser-Upsell
- Duplikat-Schutz via `community_push_log` (auto-created)
- Ersetzt separaten `space-push-runner`

### Bugfixes
- PremiumContentGuard AI mit webapp_id=0 → v1.2 korrektes resolveModel
- PostController POST /posts ohne Guard → v3.9 PremiumContentGuard eingefuegt
- CommunityPush Coach-Post Log user_id=0 → v1.1 Log per User
- SpaceNotification 4x kaputte Unicode-Escapes → v1.1 UTF-8 Bytes
- CommunityPush Gamification Umlaut-Escape → v1.1 ASCII-safe

### Dateien (04.–05.04.2026)
- PHP Neu (8): SpaceCheckoutController, SpacePaymentService, PremiumContentGuard, PremiumSpaceContentEngine, AutonomousSpaceCreator, SpaceNotificationService, CommunityPushService, SpaceRecommendationContext
- PHP Aktualisiert (6): SpacesController v3.2, PostController v3.9, BillingController v2.2, SpaceSeedingService v2.0, AgentSystemPromptBuilder v2.2, cron-hourly/daily/minutely
- JS Neu (2): member-spaces-paid-guard.js, member-spaces-premium.js v1.1
- JS Aktualisiert (1): admin-spaces.js v1.3
- DB: 5 Migrationen (community_spaces, community_space_members, posts, space_auto_proposals, community_push_log)
- scripts.json: v975 → v976

---

## VORHER ERLEDIGT (03.04.2026)

### Login-Blocker gefixt
- `routes-gc-autopilot.php` String-Format → Array-Format

### Admin Home v4.1 — 3 Bugs
- Umsatz: purchase_30d statt usage_30d
- Voice: echte SpeechRecognition API
- Community-Switch: CustomEvent dispatch

### Kurs-Pipeline v1.5
- Language dynamisch DE/EN
- SRT Untertitel + Bunny Upload
- Enhanced Video (Pexels Stock + fal.ai KI-Bilder + Ken Burns)

---

## KRITISCH — Muss vor Launch gefixt werden

### 1. Auth und Token-System — Refresh-Mismatch
**Problem:** Backend liest Refresh-Token aus HttpOnly-Cookie, Frontend sendet per POST-Body.
**Loesung:** Frontend auf Cookie umstellen — fetch mit `credentials: 'include'`.

### 2. SuperAdmin Route-Absicherung
**Problem:** Kein separates `superadmin`-Flag im Router.
**Loesung:** `{ superadmin: true }` Flag + Pruefung in `Router.resolve()`.

### 3. Stripe B2B-Plan Setup (Launch-Blocker!)
`STRIPE_SECRET_KEY` + `STRIPE_WEBHOOK_SECRET` in `.env`. Space-Checkout ist fertig, B2B-Plan Checkout braucht Price-IDs.

### 4. DSGVO: DPAs mit KI-Providern
Keine Auftragsverarbeitungsvertraege mit Google (Gemini), OpenAI, Anthropic.

---

## OFFENE BUGS (Prioritaet)

| # | Bug | Datei | Prioritaet |
|---|-----|-------|-----------|
| A | FFmpeg Index-Mismatch Multi-Slide | EnhancedVideoRenderer.php | HOCH |
| B | 1 Kurs/Cron-Run → 8h fuer 100 Kurse | CourseGenerationQueueHandler.php | MITTEL |
| C | 3 fal.ai Bilder/Lektion = teuer | CourseGeneratorPipeline.php | MITTEL |
| D | Pexels ohne Rate-Limit | PexelsService.php | NIEDRIG |
| E | member-spaces-paid-guard.js redundanter API-Call | member-spaces-paid-guard.js | NIEDRIG |
| F | AutonomousSpaceCreator tote Variable $engine | AutonomousSpaceCreator.php | NIEDRIG |

---

## DSGVO-MASSNAHMEN

| # | Massnahme | Status |
|---|-----------|--------|
| 1 | PromptAnonymizerService (PII) | Erledigt |
| 2 | DPA Google (Gemini) | TODO |
| 3 | DPA OpenAI | TODO |
| 4 | DPA Anthropic (Claude) | TODO |
| 5 | Datenschutzerklaerung KI-Hinweis | TODO |
| 6 | Consent-Banner Chat | TODO |
| 7 | EU AI Act Compliance (Deadline 02.08.2026) | TODO |

---

## PENDING DEPLOY (04.–05.04.2026)

```bash
cd /home/glulando/htdocs/glulando.de
git pull origin main
composer dump-autoload
sudo systemctl restart php8.5-fpm
```

- community_push_log Tabelle wird beim ersten Cron-Lauf auto-created
- Stripe-Keys muessen fuer Space-Checkout konfiguriert sein
- "masterclass" Space (id=1) braucht Teaser-Text + Benefits + Preis im Admin

---

## NACH LAUNCH

| # | Feature | Prioritaet |
|---|---------|-----------|
| 1 | English-Market Infrastructure (Hetzner Ashburn) | Q2 |
| 2 | Avatar-Videos (MuseTalk + RunPod) | Q3 |
| 3 | Live Avatar 1:1 (Tavus CVI) | Q4 |
| 4 | Ad Analytics (Google Ads + GA4) | Q2 |
| 5 | Parallele Kursproduktion (Worker-Pool) | Q2 |
| 6 | Custom Domains (White-Label) | Q3 |
| 7 | Funnel-Marktplatz | Q2 |

---

## ZUSAMMENFASSUNG (Stand 05.04.2026)

| Kategorie | Gesamt | Erledigt | Offen |
|-----------|--------|----------|-------|
| Kritische Fixes | 4 | 0 | 4 |
| Offene Bugs | 6 | 0 | 6 |
| DSGVO-Massnahmen | 7 | 1 | 6 |
| Server/Deployment | 1 | 0 | 1 |
| Nach Launch | 7 | 0 | 7 |
| **GESAMT** | **25** | **1** | **24** |
