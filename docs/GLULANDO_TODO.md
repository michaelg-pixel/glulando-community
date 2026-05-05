# GLULANDO — Vollstaendige TODO-Liste
## Stand: 14. April 2026

> Letztes Update: **Magic Link + Email Provider Integration + weitere Vorschlaege** (14.04.2026)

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

### 5. Member Magic Link + Onboarding Flow + Email Integration (Launch-Blocker!)

**Hintergrund:**
Aktuell muessen sich alle Member klassisch registrieren und einloggen.
Fuer den Launch-Funnel ist das ein Conversion-Killer. Zusaetzlich soll der
Admin waehlen koennen ob neue Member automatisch in seinen eigenen
Email-Anbieter uebertragen werden — parallel zum Magic Link Onboarding.

---

#### A) Admin — Einladungslink Generator

```
Admin-Panel → Members → "Einladungslink kopieren"
→ Generiert: https://{subdomain}.glulando.de/join/{token}
→ Token: UUID, 30 Tage gueltig, unbegrenzte Nutzung
→ Admin kann Link jederzeit deaktivieren oder neu generieren
→ Separate Links moeglich pro Kampagne (Tracking)
```

DB:
```sql
CREATE TABLE member_invite_links (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id INT NOT NULL,
    token VARCHAR(64) NOT NULL UNIQUE,
    label VARCHAR(255),
    created_by INT NOT NULL,
    expires_at TIMESTAMP NULL,
    max_uses INT NULL,
    use_count INT DEFAULT 0,
    active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT NOW()
);
```

---

#### B) Onboarding Pop-up (beim ersten Link-Aufruf)

Der Admin kann im Panel konfigurieren ob sein Onboarding-Formular
als reines Magic-Link-Pop-up laeuft ODER als eigenes Registrierungsformular
mit Email-Feld (fuer Email-Anbieter-Integration):

**Modus A — Magic Link (kein Email-Pflichtfeld):**
```
┌─────────────────────────────────────┐
│  Willkommen in der Community!       │
│  Dein Vorname: [_______________]    │
│  ☐ Ich akzeptiere die AGB          │  ← Pflicht
│  ☐ Ich stimme der KI-Analyse zu    │  ← Pflicht
│  ☐ Push Notifications erhalten     │  ← Empfohlen, nicht Pflicht
│  [Jetzt Community betreten →]      │
└─────────────────────────────────────┘
```

**Modus B — Mit Email-Opt-in (Admin hat Email-Anbieter konfiguriert):**
```
┌─────────────────────────────────────┐
│  Willkommen in der Community!       │
│  Dein Vorname: [_______________]    │
│  Deine E-Mail: [_______________]    │  ← Pflicht wenn Modus B
│  ☐ Ich akzeptiere die AGB          │  ← Pflicht
│  ☐ Ich stimme der KI-Analyse zu    │  ← Pflicht
│  ☐ Ich moechte Updates per Email   │  ← Empfohlen, nicht Pflicht (DSGVO)
│  ☐ Push Notifications erhalten     │  ← Empfohlen, nicht Pflicht (DSGVO)
│  [Jetzt Community betreten →]      │
└─────────────────────────────────────┘
```

Admin-Einstellung im Panel:
```
Einstellungen → Onboarding
├── Formular-Modus: [Magic Link] / [Mit Email-Opt-in]
├── Email-Anbieter: [Dropdown — nur wenn Modus B]
└── Listen-ID / Tag: [Eingabefeld]
```

---

#### C) Email-Anbieter Integration (Modus B)

Wenn Member Email eingibt + Email-Checkbox aktiviert:

```
Member klickt "Community betreten"
        ↓
Account wird angelegt
        ↓
Glulando sendet per API an Email-Anbieter des Admins:
- Name + Email → wird in konfigurierte Liste eingetragen
- Tag wird gesetzt (z.B. "community_beitritt")
        ↓
Member landet in Email-Sequenz des Admins
(Sequenz laeuft komplett im externen Tool — Glulando triggert nur den Opt-in)
```

Unterstuetzte Anbieter (DACH-Fokus):

| Anbieter | API | Double Opt-in |
|---|---|---|
| KlickTipp | REST | Automatisch via API |
| Quentn | REST | Konfigurierbar |
| ActiveCampaign | REST | Konfigurierbar |
| GetResponse | REST | Konfigurierbar |
| Brevo/Sendinblue | REST | Konfigurierbar |
| Mailchimp | REST | Konfigurierbar |
| Custom Webhook | POST | Manuell |

DSGVO-Hinweis: Email-Einwilligung muss separat von AGB-Checkbox sein.
Double Opt-in wird pro Anbieter automatisch ausgeloest wenn konfiguriert.
Email-Consent wird im member_consent_log mitgeloggt.

DB-Erweiterung:
```sql
ALTER TABLE member_consent_log ADD COLUMN consent_email BOOLEAN DEFAULT FALSE;
ALTER TABLE member_consent_log ADD COLUMN email_provider VARCHAR(50) NULL;
```

Admin-Settings DB:
```sql
ALTER TABLE webapp_settings ADD COLUMN onboarding_mode ENUM('magic_link','email_optin') DEFAULT 'magic_link';
ALTER TABLE webapp_settings ADD COLUMN email_provider_slug VARCHAR(50) NULL;
ALTER TABLE webapp_settings ADD COLUMN email_provider_list_id VARCHAR(255) NULL;
ALTER TABLE webapp_settings ADD COLUMN email_provider_tag VARCHAR(255) NULL;
```

---

#### D) Consent Log (DSGVO-Nachweis)

```sql
CREATE TABLE member_consent_log (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    user_id BIGINT NOT NULL,
    webapp_id INT NOT NULL,
    invite_token VARCHAR(64),
    consent_agb BOOLEAN DEFAULT FALSE,
    consent_ki_tracking BOOLEAN DEFAULT FALSE,
    consent_push BOOLEAN DEFAULT FALSE,
    consent_email BOOLEAN DEFAULT FALSE,
    email_provider VARCHAR(50) NULL,
    ip_address VARCHAR(45),
    user_agent TEXT,
    consented_at TIMESTAMP DEFAULT NOW()
);
```

---

#### E) Verzoegerter Push Prompt

Fuer Member die Push beim Onboarding NICHT aktiviert haben:

```
Trigger 1: 5 Minuten nach erstem Login
Trigger 2: Beim 2. Login-Tag
Trigger 3: Wenn neuer Content erscheint

Pop-up: "Du verpasst gerade etwas 🔔
Heute wurde ein neuer Einblick gepostet.
[Jetzt aktivieren]   [Spaeter]"
```

```sql
ALTER TABLE users ADD COLUMN push_prompted_at TIMESTAMP NULL;
ALTER TABLE users ADD COLUMN push_prompt_count INT DEFAULT 0;
```

---

#### F) Neue Routes + Dateien

Routes:
```
GET  /join/{token}                         → MagicLinkController::join()
POST /join/{token}/complete                → MagicLinkController::complete()
GET  /admin/members/invite-links           → AdminInviteController::index()
POST /admin/members/invite-links           → AdminInviteController::create()
POST /admin/members/invite-links/{id}/toggle → AdminInviteController::toggle()
```

Neue PHP-Dateien:
```
src/controllers/MagicLinkController.php       (~150 Zeilen)
src/controllers/AdminInviteController.php     (~120 Zeilen)
src/services/EmailProviderService.php         (~200 Zeilen, alle Anbieter)
public/views/join/onboarding.php              (~80 Zeilen)
public/assets/js/magic-link-onboarding.js    (~200 Zeilen)
public/assets/js/push-prompt.js              (~80 Zeilen)
```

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
| 8 | Consent-Log Magic Link + Email Opt-in | TODO (mit Feature #5) |
| 9 | Rechtstexte Anwaltspruefung (AGB + KI-Consent) | TODO vor Launch |

---

## NACH LAUNCH

| # | Feature | Prioritaet | Begruendung |
|---|---------|-----------|-------------|
| 1 | English-Market Infrastructure (Hetzner Ashburn) | Q2 | Skalierung USA/UK/AU |
| 2 | Avatar-Videos (MuseTalk + RunPod) | Q3 | KI-Praesenz |
| 3 | Live Avatar 1:1 (Tavus CVI) | Q4 | Premium Feature |
| 4 | Ad Analytics (Google Ads + GA4) | Q2 | Admin-Mehrwert |
| 5 | Parallele Kursproduktion (Worker-Pool) | Q2 | Performance |
| 6 | Custom Domains (White-Label) | Q3 | Enterprise |
| 7 | Funnel-Marktplatz | Q2 | Upsell |
| 8 | Invite Link Statistiken (Klicks pro Link, Conversion pro Kampagne) | Q2 | Admin-Transparenz |
| 9 | Member kann spaeter Passwort setzen (Account upgraden) | Q2 | Retention |
| 10 | Magic Link per QR-Code generierbar | Q2 | Offline/Events |
| 11 | Webhook fuer externe Systeme bei Member-Beitritt | Q2 | Flexibilitaet |
| 12 | Gemini Webhooks (Veo Video-Gen + Batch-Content) | Q3 | Pflicht sobald Veo Auto-Post-Videos einfuehrt — synchroner Call nicht moeglich |

### Detail #12 — Gemini Webhooks Integration

**Hintergrund:**
Gemini API unterstuetzt seit 05/2026 Webhooks (Standard Webhooks Spec)
fuer Batch-Jobs und lange Generierungen (z.B. Veo Video).
Nicht relevant fuer aktuelle synchrone Text-Posts (Gemini Flash 2-5 Sek).

**Wann pflicht:**
- Sobald Veo-Videos fuer Auto-Posts eingefuehrt werden (Generierung dauert Minuten)
- Bei Batch-Content-Generierung fuer 30-Tage-Kalender ueber viele Tenants

**Implementierung (~250 Zeilen total):**
```
Endpoint:  https://glulando.de/api/webhooks/gemini
Security:  HMAC-Signatur-Verifizierung (Standard Webhooks Spec)
Retry:     "at-least-once" Delivery mit Backoff vom Provider
```

DB:
```sql
CREATE TABLE gemini_jobs (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    job_id VARCHAR(255) NOT NULL UNIQUE,
    tenant_id INT NOT NULL,
    job_type ENUM('video','batch','agent') NOT NULL,
    status ENUM('pending','processing','done','failed') DEFAULT 'pending',
    payload JSON NULL,
    result_url VARCHAR(500) NULL,
    created_at TIMESTAMP DEFAULT NOW(),
    completed_at TIMESTAMP NULL
);
```

Routen + Files:
```
POST /api/webhooks/gemini  → GeminiWebhookController::handle()
src/controllers/GeminiWebhookController.php  (~150 Zeilen)
src/services/GeminiJobService.php            (~100 Zeilen)
```

---

## ZUSAMMENFASSUNG (Stand 14.04.2026)

| Kategorie | Gesamt | Erledigt | Offen |
|-----------|--------|----------|-------|
| Kritische Fixes | 5 | 0 | 5 |
| Offene Bugs | 6 | 0 | 6 |
| DSGVO-Massnahmen | 9 | 1 | 8 |
| Server/Deployment | 1 | 0 | 1 |
| Nach Launch | 12 | 0 | 12 |
| **GESAMT** | **33** | **1** | **32** |
