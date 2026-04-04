# CHANGELOG — Glulando Platform

---

## 4.–5. April 2026 — Premium Spaces + Push-System + Autonomer Space-Creator

> Kostenpflichtige Spaces als exklusive KI-Content-Kanaele: Stripe Checkout, automatische KI-Posts + Videos,
> autonome Space-Erstellung durch KI, Quality Gate, Admin-Moderation, Push-Benachrichtigungen fuer
> Coach-Posts, Gamification, Reactions und Space-Events. 15+ PHP-Dateien, 3 JS-Dateien, 5 DB-Migrationen.

---

### Premium Spaces — Kostenpflichtige Community-Raeume

**Konzept:** In Paid Spaces postet nur der KI-Coach automatisch. Members lesen + kommentieren.
Zugang via Stripe (Abo/Einmal). KI entscheidet autonom ob neue Spaces erstellt werden.

**Backend (11 PHP-Dateien):**
- `SpacesController.php` v3.2 — Quality Gate, Moderation Queue, Pre-Check Endpoint
- `SpaceCheckoutController.php` v1.0 — Stripe Checkout Session (payment + subscription)
- `SpacePaymentService.php` v1.1 — Webhook: checkout.completed, subscription.deleted, invoice Events
- `PremiumContentGuard.php` v1.2 — 3-Stufen Gate (Regeln + KI + Admin) + Member-Block in Paid Spaces
- `PremiumSpaceContentEngine.php` v1.1 — Hourly: KI-Text (70%) + Video-Reels (30%) + Push
- `AutonomousSpaceCreator.php` v1.0 — Daily: Signal-Erkennung → KI-Analyse → Space + 4 Posts + Ankuendigung
- `SpaceNotificationService.php` v1.1 — Push an Members + Teaser-Upsell an Nicht-Mitglieder
- `SpaceRecommendationContext.php` v1.0 — BubbleAgent empfiehlt Spaces dynamisch im Chat
- `PostController.php` v3.9 — PremiumContentGuard Sicherheitsluecke geschlossen
- `BillingController.php` v2.2 — SpacePaymentService dispatch im Stripe Webhook
- `SpaceSeedingService.php` v2.0 — KI-Agent postet nicht mehr in Spaces, nur Kommentare

**Frontend (3 JS-Dateien):**
- `member-spaces-premium.js` v1.1 — Gold-Badge, Teaser-Seite, Blurred Posts, Stripe Redirect
- `member-spaces-paid-guard.js` v1.0 — Composer versteckt + Info-Banner in Paid Spaces
- `admin-spaces.js` v1.3 — Quality Settings (Min. Zeichen, KI-Check, Admin-Freigabe)

**DB-Migrationen:**
- `community_spaces` +teaser_text, +teaser_benefits, +quality_min_chars/ai_check/admin_approval
- `community_space_members` +stripe_subscription_id, +stripe_customer_id, +payment_status, +payment_type
- `posts` +moderation_status (approved/pending/rejected), +quality_score
- `space_auto_proposals` neue Tabelle (12 Spalten) — Entscheidungs-Log
- `community_push_log` auto-created — Push-Duplikat-Schutz

**Routes:**
- `routes-member-spaces.php` v1.5: +checkout, +quality-check
- `routes-admin-engagement.php` v2.9: +moderate/{postId}

### Zentrales Push-System — CommunityPushService

**4 neue Push-Trigger (minutely Cron):**

| Trigger | An wen | Push-Beispiel |
|---------|--------|--------------|
| Coach postet im Feed | Alle Members | "Michael hat gepostet: Heute zeige ich euch..." |
| Punkte verdient | Der Member | "+50 Pinke verdient! Community-Aktivitaet" |
| Reaction auf Post | Post-Autor | "Lisa und 3 weitere haben reagiert" |
| Neuer Space-Post | Space-Members | "Exklusiv: Masterclass — Neuer Premium-Beitrag" |

**Zusaetzlich:** Teaser-Push an Nicht-Mitglieder (max 1x/Woche pro Space).

**Schutzmechanismen:** Max 1 Push pro Typ/Tag/User, Reactions gruppiert, Admins ausgeschlossen.

**Dateien:**
- `CommunityPushService.php` v1.1 — Zentraler Service
- `community-push-runner.php` — Cron Runner (ersetzt space-push-runner)
- `cron-minutely.php` v1.2, `cron-hourly.php` v1.5, `cron-daily.php` v1.1

### Autonomer Space-Creator

**Pipeline (daily Cron):**
1. Signal-Erkennung: Posts, Kommentare, Coach-Memory, Engagement-Hotspots
2. KI-Analyse: Confidence >= 60%, Themen-Cluster, Preisempfehlung
3. Space erstellen (Name, Beschreibung, Teaser, Benefits, Preis)
4. 4 Premium-Posts generieren (Willkommen gepinnt, Anleitung, Fallstudie, These)
5. Ankuendigung im Haupt-Feed

**Safeguards:** Min 10 Members, Max 5 Paid Spaces, 7-Tage Cooldown, Duplikat-Check

### Bugfixes (aus Bug-Check)

| Bug | Fix |
|-----|-----|
| PremiumContentGuard AI mit webapp_id=0 | v1.2: Korrektes resolveModel mit webappId |
| PostController POST /posts ohne Guard | v3.9: PremiumContentGuard in create() |
| CommunityPush Coach-Post Log user_id=0 | v1.1: Log per User + Post-Level getrennt |
| SpaceNotification 4x kaputte Unicode-Escapes | v1.1: UTF-8 Byte-Sequenzen |
| CommunityPush Gamification Umlaut-Escape | v1.1: ASCII-safe Fallback |

### scripts.json: v975 → v976

---

## 27. Maerz 2026 — Mobile Admin UX Fix + AutoPost Autopilot

> Mobile Bugs behoben (Sidebar-Backdrop blockierte Klicks, Burger-Menue zeigte altes Layout).
> Neue Mobile-Sidebar mit identischer Navigation wie Desktop-Rail.
> AutoPost-Seite: Obere Box auf Mobile versteckt, Chat groesser.
> NEUES FEATURE: KI-Autopilot fuer AutoPost — KI analysiert Community-Daten und waehlt selbstaendig den besten Kampagnen-Modus.

---

### Mobile Admin: Sidebar-Backdrop blockierte alles (Bug-Fix)

**Dateien:** `admin-layout-rail.js` (v1.2 → v1.3)

- **Root Cause:** `.sidebar-backdrop` wurde im Mobile-Media-Query mit `display:block!important` erzwungen — ein unsichtbares Fullscreen-Overlay (position:fixed, inset:0, z-index:45, opacity:0) lag UEBER der Topbar (z-index:30) und fing saemtliche Klicks + Touch-Scroll ab
- **Fix:** `pointer-events:none;opacity:0` default, `pointer-events:all;opacity:1` nur bei `.visible`-Klasse
- Behebt gleichzeitig: Burger-Menue nicht klickbar + Chat nicht scrollbar

### Mobile Admin: Neue Sidebar-Navigation (Feature)

**Dateien:** `admin-mobile-sidebar-sync.js` (NEU, v2.1)

- Mobile Sidebar zeigte altes Layout (Quizze, Landing Pages, Webinare etc. aus `Layout.shell()`)
- v2.0: Eigenes `#ams-nav` Element als Ersatz — originale `.sidebar-nav` wird per CSS `display:none` versteckt
- v2.1: SmartCRM hinzugefuegt
- Gleiche 18 Menue-Eintraege wie Desktop-Rail

### Mobile Admin Home: AutoPost-Box oben versteckt

**Dateien:** `admin-home-mobile-autopost-hide.js` (NEU, v1.1)

### AutoPost KI-Autopilot (Neues Feature)

**Dateien:** `AutoPostAutopilotController.php` (NEU), `admin-autopost-autopilot.js` (NEU), `routes-admin-content.php` (v1.6)

**scripts.json:** v733 → v740

---

## 23. Maerz 2026 — Vision Dual-Provider + BubbleConfigController Restore + RAG-Speicherung

## 22. Maerz 2026 — KI-Bubble UX Overhaul + Streaming + Security

## 21. Maerz 2026 (Abend) — DSGVO-Pseudonymisierung + Chat-Aktionen + Memory-Fix

## 21. Maerz 2026 — KI-Bubble v3.2 (15 Phasen KOMPLETT)

## 20. Maerz 2026 — Funnel Builder 3.0

## 19. Maerz 2026 — Behavioral AI + Push + Pricing + AI-First Shell

## 18. Maerz 2026 — GitHub Actions + Push + SuperAdmin Credit Costs + Compliance

## 17. Maerz 2026 — Community Spaces + KI-Auto-Reply + Sidebar-Labels

## 16. Maerz 2026 — Admin Branding + Members v2.1 + Chat Rooms + KI-Agent Bubble

## 13. Maerz 2026 — Course Wizard v3.1 + Digistore24 B2C Webhook
