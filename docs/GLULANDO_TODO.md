# GLULANDO — Vollstaendige TODO-Liste
## Stand: 14. April 2026

> Letztes Update: **Member Magic Link + Onboarding Flow dokumentiert** (14.04.2026)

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
- `CommunityPushService` v1.1 — 4 neue Trigger
- `SpaceNotificationService` v1.1 — Member-Push + Teaser-Upsell
- Duplikat-Schutz via `community_push_log`
- Ersetzt separaten `space-push-runner`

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

### 5. Member Magic Link + Onboarding Flow (Launch-Blocker!)

**Hintergrund:**
Aktuell muessen sich alle Member (und Admins als Tester) klassisch registrieren und einloggen.
Fuer den Launch-Funnel ist das ein Conversion-Killer. Der komplette Traffic
(YouTube Ads, Affiliates, Social Media, eigene Bestandskunden) soll per Link
direkt in die Community kommen — ohne Registrierungsformular, ohne Passwort.

**Was gebaut werden muss:**

#### A) Admin — Einladungslink Generator
```
Admin-Panel → Members → "Einladungslink kopieren"
→ Generiert: https://{subdomain}.glulando.de/join/{token}
→ Token: UUID, 30 Tage gueltig, unbegrenzte Nutzung
→ Admin kann Link jederzeit deaktivieren oder neu generieren
→ Separate Links moeglich pro Kampagne (Tracking)
```

DB-Erweiterung:
```sql
CREATE TABLE member_invite_links (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id INT NOT NULL,
    token VARCHAR(64) NOT NULL UNIQUE,
    label VARCHAR(255),              -- z.B. "YouTube Kampagne", "Affiliate"
    created_by INT NOT NULL,         -- admin user_id
    expires_at TIMESTAMP NULL,       -- NULL = kein Ablauf
    max_uses INT NULL,               -- NULL = unbegrenzt
    use_count INT DEFAULT 0,
    active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT NOW()
);
```

#### B) Onboarding Pop-up (beim ersten Link-Aufruf)

Flow:
```
User klickt /join/{token}
        ↓
Token validieren (existiert, aktiv, nicht abgelaufen)
        ↓
Auto-Session anlegen (guest_id in Cookie)
        ↓
Community ist SICHTBAR aber verwischt im Hintergrund
        ↓
Pop-up erscheint (nicht schliessbar):

┌─────────────────────────────────────┐
│  Willkommen in der Community!       │
│                                     │
│  Dein Vorname: [_______________]    │
│                                     │
│  ☐ Ich akzeptiere die AGB          │  ← Pflicht
│  ☐ Ich stimme der KI-Analyse zu    │  ← Pflicht
│  ☐ Push Notifications erhalten     │  ← Empfohlen, NICHT Pflicht (DSGVO)
│                                     │
│  [Jetzt Community betreten →]      │
└─────────────────────────────────────┘
```

Nach Klick:
- User-Account wird angelegt (name + invite_token, kein Passwort)
- Consent wird mit Timestamp + IP + User-Agent geloggt
- Push Checkbox angehakt → Browser-Dialog wird getriggert
- Community ist sofort vollstaendig sichtbar

DB-Erweiterung:
```sql
-- Consent Log (DSGVO-Nachweis)
CREATE TABLE member_consent_log (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    user_id BIGINT NOT NULL,
    webapp_id INT NOT NULL,
    invite_token VARCHAR(64),
    consent_agb BOOLEAN DEFAULT FALSE,
    consent_ki_tracking BOOLEAN DEFAULT FALSE,
    consent_push BOOLEAN DEFAULT FALSE,
    ip_address VARCHAR(45),
    user_agent TEXT,
    consented_at TIMESTAMP DEFAULT NOW()
);
```

#### C) Push Prompt — verzoegert nach Beitritt

Fuer Member die Push beim Onboarding NICHT aktiviert haben:

```
Trigger 1: 5 Minuten nach erstem Login
Trigger 2: Beim 2. Login-Tag
Trigger 3: Wenn neuer Content erscheint

Pop-up Text:
"Du verpasst gerade etwas 🔔
Heute wurde ein neuer Einblick gepostet.
Aktiviere Push Notifications um nichts mehr zu verpassen."

[Jetzt aktivieren]   [Spaeter]
```

DB-Flag:
```sql
ALTER TABLE users ADD COLUMN push_prompted_at TIMESTAMP NULL;
ALTER TABLE users ADD COLUMN push_prompt_count INT DEFAULT 0;
```

#### D) Neue Routes

```
GET  /join/{token}                    → MagicLinkController::join()
POST /join/{token}/complete           → MagicLinkController::complete()
GET  /admin/members/invite-links      → AdminInviteController::index()
POST /admin/members/invite-links      → AdminInviteController::create()
POST /admin/members/invite-links/{id}/toggle → AdminInviteController::toggle()
```

#### E) Neue PHP-Dateien

```
src/controllers/MagicLinkController.php     (~150 Zeilen)
src/controllers/AdminInviteController.php   (~120 Zeilen)
public/views/join/onboarding.php            (~80 Zeilen)
public/assets/js/magic-link-onboarding.js  (~200 Zeilen)
public/assets/js/push-prompt.js            (~80 Zeilen)
```

**DSGVO-Hinweis:**
Push Notifications duerfen gemaess Art. 7 Abs. 4 DSGVO (Kopplungsverbot) NICHT
als Pflichtbedingung fuer den Community-Zugang gesetzt werden. Push-Checkbox
ist "empfohlen" — Community-Zugang muss auch ohne Push moeglich sein.
Einwilligung muss freiwillig, informiert und dokumentiert sein.
Empfehlung: Rechtstexte (AGB-Text, KI-Consent-Formulierung) einmalig von
einem Datenschutzanwalt pruefen lassen vor Launch (ca. 300-500 EUR).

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
| 8 | Consent-Log fuer Magic Link Onboarding | TODO (mit Feature #5) |
| 9 | Rechtstexte Anwaltspruefung (AGB + KI-Consent) | TODO vor Launch |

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
| 8 | Email Marketing Integration (KlickTipp, ActiveCampaign etc.) | Q2 |

---

## ZUSAMMENFASSUNG (Stand 14.04.2026)

| Kategorie | Gesamt | Erledigt | Offen |
|-----------|--------|----------|-------|
| Kritische Fixes | 5 | 0 | 5 |
| Offene Bugs | 6 | 0 | 6 |
| DSGVO-Massnahmen | 9 | 1 | 8 |
| Server/Deployment | 1 | 0 | 1 |
| Nach Launch | 8 | 0 | 8 |
| **GESAMT** | **29** | **1** | **28** |
