# 📋 CHANGELOG — Glulando Platform

---

## 20. März 2026 — Funnel Builder 3.0 (Vollständige Umsetzung)

### ✅ Phase 1: Datenbank + Backend-Grundstruktur

**DB-Tabellen angelegt:** `funnels`, `funnel_steps`, `funnel_connections`, `funnel_email_sequences`, `push_funnel_triggers`, `funnel_analysis_results`, `funnel_phone_logs`

**ALTER auf bestehende Tabellen:** `landing_pages` (+`funnel_id`, `funnel_step_id`), `webinars` (+`funnel_id`), `vsls` (+`funnel_id`), `courses` (+`funnel_id`)

**Neue Controller:** `FunnelController.php`, `FunnelStepController.php` (v1.7), `FunnelSplitTestController.php`, `FunnelPageTemplates.php` (v1.1), `BookingCheckoutController.php`

**Routen:** `routes-admin-funnels.php` — vollständige CRUD + neue Route `GET /admin/funnels/{id}/steps/{stepId}`

---

### ✅ Phase 2: Canvas-Frontend (Drag & Drop, Zoom, Pan, Verbindungen)

**Dateien:** `admin-funnel-canvas.js` (v2.4), `admin-funnels.js`, `admin-funnel-wizard.js`, `admin-funnel-wizard-ext.js`

- Vanilla-JS Canvas mit SVG-Connections, Snap-to-Grid (20px), Zoom + Pan
- 19 Node-Typen: optin, vsl, salespage, thankyou, downsell, webinar, course, podcast, email_sequence, push, wait, condition, checkout, upsell, phone_call, call_booking, sms, split_test, note, tag
- Dark Mode: hellere Stage (#1b1e2c), sichtbares Rastermuster (gridDot), hellere Node-Cards
- Footer/Zoom-Controls sichtbar, KI-Wizard-Bubble rechts unten auf Canvas-Seite
- Verbindungen mit grünen SVG-Linien, Hover zeigt roten X-Button zum Löschen
- `admin-funnel-conn-delete-fix.js` — Verbindungen korrekt löschbar
- `admin-funnel-canvas-nodes-ext.js` — erweiterte Node-Typen

---

### ✅ Phase 3: KI-Wizard (3 Modi)

**Dateien:** `admin-funnel-wizard.js`, `admin-funnel-wizard-ext.js`

- Modus 1: KI-Komplett — Ziel in einem Satz → KI baut kompletten Funnel
- Modus 2: Vorlage + KI — Template wählen → KI füllt Inhalte
- Modus 3: Manueller Canvas — volle Drag & Drop Kontrolle

---

### ✅ Phase 4: Page Builder Integration

**Dateien:** `FunnelPageTemplates.php` (v1.1), `FunnelStepController.php` (v1.2+)

- Korrekte Seitenstruktur: `sections[] → columns[] → elements[]`
- Salespage-Template mit 7 vollständigen Sections: Hero, Problem, Benefits, Social Proof, Preis, FAQ, Final CTA
- `autoCreatePage()` nutzt jetzt `FunnelPageTemplates::generate()` — einheitliches Format
- "Im Page Builder bearbeiten" Button auf jedem Step-Node

---

### ✅ Phase 5: Split-Test System

**Dateien:** `admin-funnel-split-test.js` (v1.1), `FunnelSplitTestController.php`

- Split-Test Node als Canvas-Element mit eigenem Editor-Panel
- Traffic-Slider (0–100% zwischen Variante A/B), Varianten-Namen editierbar
- Live-Ergebnisse: Impressionen, Klicks, Conversion pro Variante
- Bug fix: `funnelId()` prüft jetzt `location.hash` und `location.pathname`
- `variant`-Feld in `addConnection()` wird korrekt gespeichert

---

### ✅ Phase 6: Element-Editor-Panels (alle 19 Node-Typen)

**Dateien:** `admin-funnel-panels-v2.js` (NEU), `admin-funnel-email-panel.js`, `admin-funnel-phone-panel.js`, `admin-funnel-new-panels.js`, `admin-funnel-upsell-panel.js`

- Vorher: 12 Node-Typen bekamen nur generischen "Name + Delete" Panel
- Jetzt: Jeder Node-Typ hat passenden Editor

| Node | Editor-Funktionen |
|------|------------------|
| email_sequence | Autoresponder-Verbindung, Sequenz-Auswahl, Preview |
| phone_call | Provider (Retell/Vapi/Bland), Agent, Trigger-Logik |
| call_booking | Slot-Auswahl aus Booking-System |
| sms | Nachrichtentext, Versandzeitpunkt |
| push | Titel, Text, Icon, URL |
| wait | Wartezeit (Minuten/Stunden/Tage) |
| condition | Bedingungstyp, Operator, Vergleichswert |
| checkout | Produkt-Verknüpfung, Preis, Digistore/Stripe |
| webinar | Webinar-Auswahl, Datum/Zeit, Reminder-Emails |
| course | Kurs-Auswahl, Freischalt-Logik |
| upsell | Preis, Originalpreis (durchgestrichen), Button-Text, Bump-Offer Toggle |
| note | Freitext-Notiz für Admins |
| tag | Tag-Name, Aktion (hinzufügen/entfernen) |

- `FunnelStepController v1.7`: neue `getStep()` Methode liefert alle Felder inkl. `config`
- Route `GET /admin/funnels/{id}/steps/{stepId}` für Panel-Datenladen

---

### ✅ Phase 7: Funnel-Vorlagen (admin-funnel-templates.js v2.0)

**6 neue Templates** (bisher: 3 → jetzt: 9 Templates):

| Template | Beschreibung |
|----------|-------------|
| webinar | Evergreen-Webinar mit Email-Follow-up (vorher) |
| vsl | Video Sales Letter (vorher) |
| email | Email-Sequenz Funnel (vorher) |
| coaching | Termin-Buchung für Coaches, direkte Session-Buchung |
| high_ticket | High-Ticket mit Upsell + Downsell |
| membership | Membership-Funnel mit Stripe-Abo |
| launch | Produkt-Launch (3-Video-Serie) |
| replay | Webinar-Replay Funnel |
| downsell | Downsell-Funnel nach Checkout-Abbruch |

- **Split-Test standardmäßig in JEDE Vorlage eingebaut** (Position nach Opt-in)
- Benchmark-Metriken + "Best for"-Hinweise pro Template

---

### ✅ Phase 8: KI-Verbindungsvalidierung

**Dateien:** `admin-funnel-conn-validate.js` (v1.1)

- Validierungsmatrix für alle 19 Node-Typen: erlaubt / Warnung / blockiert
- Animierter Toast "KI-Prüfung" oben-mittig mit Erklärung
- v1.0 Bug: MutationObserver Infinite Loop → Browser-Freeze → in v1.1 gefixt
- Guard gegen doppelte Observer-Initialisierung

---

### ✅ Phase 9: Funnel Traffic Billing (Credits)

**Dateien:** `src/cron/run.php` (v2.1), `src/cron/funnel-traffic-billing.php`, `src/cron/migrate-funnel-credits.php`

- Traffic-Credit-Kosten: 100 Besucher/Monat gratis → dann gestaffelt nach Visitor-Bändern
- Billing läuft stündlich im bestehenden Hourly-Cron (kein neuer Cronjob)
- `billed_views` Spalte in `funnels`-Tabelle (via Migration)
- `funnel_traffic` Credit-Cost Eintrag in `credit_costs`

---

### ✅ Bugfixes & Stabilitäts-Fixes

- **BookingController + BookingCheckoutController** — `array $params = []` Pattern (Router v2.3) für alle 7 Methoden
- **scripts.json v356** — korrekte Ladereihenfolge aller Funnel-JS-Dateien
- **`admin-funnel-panels-v2.js` verschwunden** aus scripts.json → wieder eingefügt (v356)
- **Browser-Freeze** durch 4 MutationObserver-heavy Files (v348 temporär entfernt, v349+ sauber neu)

---

### 📦 Neue Dateien (20.03.2026)

**JS:** `admin-funnel-canvas.js`, `admin-funnel-wizard.js`, `admin-funnel-wizard-ext.js`, `admin-funnel-conn-delete-fix.js`, `admin-funnel-canvas-nodes-ext.js`, `admin-funnel-templates.js`, `admin-funnels.js`, `admin-funnel-split-test.js`, `admin-funnel-upsell-panel.js`, `admin-funnel-step-stats.js`, `admin-funnel-conn-validate.js`, `admin-funnel-email-panel.js`, `admin-funnel-phone-panel.js`, `admin-funnel-analysis-widget.js`, `admin-funnel-new-panels.js`, `admin-funnel-panels-v2.js`, `admin-funnel-credits-widget.js`, `admin-funnel-branding-patch.js`

**PHP:** `FunnelController.php`, `FunnelStepController.php`, `FunnelSplitTestController.php`, `FunnelPageTemplates.php`, `BookingCheckoutController.php`, `src/cron/funnel-traffic-billing.php`, `src/cron/migrate-funnel-credits.php`

**DB:** 7 neue Tabellen + 5 ALTER auf bestehenden Tabellen

**scripts.json:** v305 → v356 (51 Versionen in einem Tag)

---

## 19. März 2026 (Session 2)

### 📋 Strategie & Dokumentation — Finales Pricing + AI-First Shell

**Dateien:** `docs/PRICING.md`, `docs/MEMBER_CREDITS.md`, `docs/AI_FIRST_SHELL.md` (NEU), `docs/AGENT_SKILLS.md` (NEU)

#### Finales Pricing-Modell (PRICING.md + MEMBER_CREDITS.md)

- **Neues Abo-Modell:** Community-Größen-basiert statt Feature-basiert
  - Starter €19/M (bis 25 Members)
  - Growth €39/M (bis 100 Members)
  - Pro €69/M (bis 300 Members)
  - Scale €119/M (bis 1.000 Members)
- **KI ist vollständig optional** — kein Admin zahlt für KI die er nicht nutzt
- **KI-Chat-Regelung:** 5 Nachrichten/Tag gratis, ab 6. = 1 Credit pro 5 Nachrichten (über Admin-Credits)
- **Zwei Admin-Typen definiert:**
  - Typ A: Nur Plattform (€19–€119, keine KI, kein Credit-Verbrauch)
  - Typ B: KI-First Community (Abo + Credits nach Verbrauch)
- **KI-Feature-Toggles:** Admin aktiviert/deaktiviert einzeln (Begrüßung, Navigation, Chat, Presence)
- **Alle KI-Kosten laufen über Admin-Credits** — Member zahlt nie direkt

#### AI-First Shell — Conversational OS (AI_FIRST_SHELL.md)

- **Konzept:** Keine klassische Navigation — KI ist die UI, alles dahinter bleibt versteckt
- **Wave-Bubble:** Pulsierende Bubble mit konzentrischen Wellen die sich nach Agent-Zustand ändern
  - 9 Zustände: Idle, Hört zu, Denkt, Antwortet Text, Antwortet Voice, Aktion, Erfolg, Fehler, Proaktiv
  - Jeder Zustand = eigene Farbe + Geschwindigkeit + Wave-Muster
- **Coach-Foto/Avatar in der Bubble:** Admin lädt Foto oder Avatar hoch → erscheint im Bubble-Zentrum
- **3 Zustände der Bubble:** Home, Quickstart, Im Feature
- **Proaktive Meldungen:** nur Badge oder sanftes Pulsieren — niemals Popup
- **DSGVO:** Einwilligung beim ersten Login, klassische Navigation als Alternative

#### Agent Skills System (AGENT_SKILLS.md)

- **Zwei Skill-Ebenen:** SuperAdmin (Basis-Skills) + Admin (Community-spezifisch)
- **Hintergrund-Tasks:** Inaktivitäts-Erinnerungen, Begrüßungen, Kurs-Erinnerungen, monatliche Reports
- **Credit-Schutz:** Credit-Check vor jeder autonomen Aktion
- **Limits:** Max. 30 Skills, max. 500 Zeichen pro Skill, max. 4.000 Tokens gesamt

---

## 19. März 2026 (Session 1)

### ✅ Behavioral AI Engine — Proaktive KI-Reaktionen (5 Kategorien, 12 Trigger)

**Dateien:** `BehavioralEngineService.php` (NEU), `BehavioralController.php` (NEU), `admin-behavioral.js` (NEU), `routes-admin-engagement.php` v2.5, `run.php` v1.9, `sidebar-patches.js` v31, `scripts.json` v305

**DB-Tabellen:** `ai_reaction_rules`, `behavioral_notifications_sent`

- Engine läuft stündlich via Cron, prüft 12 Trigger-Typen in 5 Kategorien
- Kategorien: Inaktivität (3/7/14 Tage), Kurs-Verhalten, Community, Credits, Positive Verstärkung
- Kanäle: Push-Notification, Chat-Nachricht, E-Mail — pro Regel konfigurierbar
- Cooldown-System: individuelle Cooldowns gegen Spam
- Admin-UI `/admin/behavioral`: KPI-Dashboard, Kategorien-Cards, Inline-Editing
- One-Click Seeding: "12 Standard-Regeln aktivieren" für neue Admins

### ✅ Push Notifications — Bild-Upload statt URL

**Dateien:** `admin-push.js` v3, `scripts.json` v304

- Upload-Button statt URL-Feld, Live-Vorschau nach Upload

---

## 18. März 2026

### ✅ GitHub Actions Deploy-Pipeline gefixt

### ✅ Push Notifications — Komplett funktionsfähig

### ✅ SuperAdmin Credit Costs — Neuer Controller + Margen-Dashboard

### ✅ SuperAdmin Compliance, Contracts, Tenants — diverse Fixes

---

## 17. März 2026

### ✅ Community Spaces + KI-Auto-Reply

### ✅ Sidebar-Labels editierbar + Branding-Fixes

---

## 16. März 2026

### ✅ Admin Branding, Members v2.1, Chat Rooms, KI-Agent Bubble

---

## 13. März 2026

### ✅ Course Wizard v3.1, Digistore24 B2C Webhook
