# 📋 CHANGELOG — Glulando Platform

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
  - Option A: Eigenes Foto (min. 400×400px)
  - Option B: KI-Avatar
  - Option C: Initialen-Fallback (automatisch aus Branding-Farbe)
  - Upload-Flow mit Live-Vorschau im Admin-Dashboard
- **3 Zustände der Bubble:**
  - Home: Bubble zentral, wartet auf Intent
  - Quickstart: `+` Button zeigt persönliche Widgets
  - Im Feature: Bubble wandert bottom-right, bleibt dezent präsent
- **Proaktive Meldungen:** nur Badge oder sanftes Pulsieren — niemals Popup
- **Voice:** Wellen pulsieren in Echtzeit mit geklonter Coach-Stimme
- **DSGVO:** Einwilligung beim ersten Login, klassische Navigation als Alternative
- **Quickstart-Widgets:** Admin + Member konfigurieren max. 6 Widgets per Drag & Drop

#### Agent Skills System (AGENT_SKILLS.md)

- **Zwei Skill-Ebenen:**
  - SuperAdmin: Plattform-weite Basis-Skills (Sicherheit, DSGVO, Compliance) — nicht deaktivierbar
  - Admin: Community-spezifische Skills (Coach-Stil, Nische, Methoden)
- **Hintergrund-Tasks:** Agent arbeitet autonom auch wenn Admin offline ist
  - Inaktivitäts-Erinnerungen (3 Tage)
  - Neue-Member-Begrüßung (innerhalb 5 Min)
  - Kurs-Erinnerungen (5+ Tage Pause)
  - Wöchentliche Content-Vorschläge für Admin
  - Monatlicher Community-Report
- **Credit-Schutz:** Vor jeder autonomen Aktion → Credit-Check → bei 0 Credits: Pause + Admin-Info
- **Skill-Builder:** Admin erstellt Skills per Chat-Interview, keine technischen Kenntnisse nötig
- **Skill-Lücken-Erkennung:** System erkennt automatisch wo Skills fehlen → schlägt neue vor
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
