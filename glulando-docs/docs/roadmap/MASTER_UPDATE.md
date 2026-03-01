# 🔄 MASTER UPDATE — glulando.de
*Stand: 01. Maerz 2026 — Ergaenzungen & Korrekturen*

---

## 📌 WIE DIESES DOKUMENT FUNKTIONIERT

Bei Konflikten gilt: **MASTER_UPDATE.md hat Vorrang.**

---

# 🔴 TEIL 1 — KORREKTUREN

---

## KORREKTUR 1 — E-Mail Provider
**Falsch ueberall:** Mailgun → **Korrekt:** Mailjet

```
- Transaktionale Emails:  Mailjet SMTP / API
- Marketing-Emails:       Mailjet Campaigns
- Webhook-Endpoint:       POST https://glulando.de/webhooks/mailjet
- DB-Feld:                mailjet_api_key in webapp_api_configs
```

---

## KORREKTUR 2 — Credit-Preise (korrigiert)

| Paket  | Credits | Preis  | Pro Credit |
|--------|---------|--------|------------|
| Small  | 100     | €12    | €0,12      |
| Medium | 300     | €27    | €0,09      |
| Large  | 1000    | €75    | €0,075     |
| XL     | 3000    | €189   | €0,063     |

**Credits sind immer ganzzahlig. Stripe nimmt 1,4% + €0,25 — Small €9 waere defizitaer.**

---

## KORREKTUR 3 — tenant_id vs. webapp_id — VOLLSTAENDIGE MIGRATION

> ⚠️ **BLOCKER: Muss als ERSTES geloest werden bevor weitere Features gebaut werden.**

### Klaerung

```
tenant_id  = der KUNDE (Person die glulando gekauft hat)
             → Login, Rechnungen, Vertraege, API-Keys
             → 1 Kunde kann mehrere WebApps haben

webapp_id  = die WEBAPP (das Produkt/Community des Kunden)
             → Alle Inhalte, Members, Credits, Settings

Tabellen die tenant_id BEHALTEN:
→ tenants, users, webapp_api_configs
```

---

## KORREKTUR 4 — Custom Domain SSL

```
acme.sh → Let's Encrypt Einzel-Zertifikat → Nginx-Config dynamisch → Cronjob Renewal
```

---

## KORREKTUR 5 — Webinar-Modi (Rechtssicherheit DACH)

```
MODUS 1: Aufzeichnung (ehrlich)
MODUS 2: Just-in-Time Session (Standard)
MODUS 3: Live-aehnliches Erlebnis (Pflicht-Disclaimer)
```

---

# 🟡 TEIL 2 — ERGAENZUNGEN

---

## ERGAENZUNG 1 — Kernphilosophie
Glulando ist KEIN Kurs-Tool — universeller Online-Business-Builder.

## ERGAENZUNG 2 — Google TTS (dritte Voice-Option)

| Feature       | ElevenLabs | OpenAI TTS | Google TTS |
|---------------|------------|------------|------------|
| 10 Min Voice  | 6 Credits  | 3 Credits  | 1 Credit   |
| 30 Min Voice  | 28 Credits | 8 Credits  | 4 Credits  |

## ERGAENZUNG 3 — Behavioral AI Engine
Benoetigt kritische Datenmasse → Phase 3b nach Launch.

## ERGAENZUNG 4 — Coach Memory
Persistentes Gedaechtnis ueber Sessions — implementiert in `coach_memory` Tabelle.

## ERGAENZUNG 5 — Web Push (eigener VAPID-Key)
Kein Drittanbieter, DSGVO-konform, kostenlos.

## ERGAENZUNG 6 — Onboarding-Flow
KI-gefuehrt, max. 3 Fragen, Quick Win in 15 Minuten.

## ERGAENZUNG 8 — Gamification (Post-Launch)

## ERGAENZUNG 9 — Nachbar-Erfolge Benachrichtigung (Post-Launch)

## ERGAENZUNG 10 — Free Credits als Acquisition-Tool
10 Gratis-Credits bei Registrierung.

## ERGAENZUNG 11 — Eigene Video-Uploads
Upload → Bunny.net → Whisper Untertitel → Gemini Analyse.

---

# 🟢 TEIL 3 — NEUE FEATURES (Implementiert)

---

## FEATURE: Gruppen-Coaching Live-Sessions (01.03.2026)

**Status:** ✅ Vollstaendig implementiert und ins Repo integriert.

### Was wurde gebaut

Multi-User Live-Coaching-Sessions mit 4 Kern-Features:

1. **KI-Agent mit Multi-Provider** — Gemini (Default), Claude, OpenAI pro Raum konfigurierbar. System-Prompt mit Session-Kontext, Teilnehmerliste und User-spezifischem Wissen. Max 200 Woerter, adressiert fragenden User direkt.

2. **Voice Clone Ausgabe** — ElevenLabs (Clone), OpenAI TTS, Google TTS. Audio-Dateien in /uploads/voice/, Voice Queue mit Status-Tracking. Auto-Play optional.

3. **User-Kontext Loading** — Laedt coach_memory pro fragendem Teilnehmer. Top-N Memories nach importance_score. Fallback auf user_intent_profiles. Snapshot wird pro Nachricht gespeichert.

4. **Admin-Steuerung** — Drei Modi: Open, Hand-Raise, Moderated. Teilnehmer Mute/Kick. Hand-Raise Queue mit Position + Frage-Vorschau. Message Approval/Reject. Auto-Summary bei Session-Ende.

### Neue DB-Tabellen (Migration 008)

```
group_coaching_rooms          — Raum-Config (AI, Voice, Moderation, Limits)
group_coaching_participants   — Aktive Teilnehmer + Status
group_coaching_messages       — Chat-History (User + AI + System)
group_coaching_voice_queue    — TTS Job-Queue
group_coaching_hand_raises    — Wortmelde-Queue
group_coaching_summaries      — Auto-Zusammenfassungen
```

### API-Endpoints (15 neue)

**Member (7):**
```
GET    /group-coaching
POST   /group-coaching/{id}/join
POST   /group-coaching/{id}/leave
POST   /group-coaching/{id}/messages
GET    /group-coaching/{id}/messages
POST   /group-coaching/{id}/hand-raise
DELETE /group-coaching/{id}/hand-raise
```

**Admin (8):**
```
GET    /admin/group-coaching
POST   /admin/group-coaching
PATCH  /admin/group-coaching/{id}
PATCH  /admin/group-coaching/{id}/status
GET    /admin/group-coaching/{id}/participants
PATCH  /admin/group-coaching/{id}/participants/{userId}/status
PATCH  /admin/group-coaching/{id}/hand-raises/{raiseId}
PATCH  /admin/group-coaching/{id}/moderation/{messageId}
```

### Dateien

```
migrations/008_group_coaching.sql
src/controllers/GroupCoachingController.php
src/routes/api.php (v3.1 — Routes integriert)
public/assets/js/group-coaching-room.js (Member: Liste + Live-Raum)
public/assets/js/admin-group-coaching.js (Admin: Verwaltung + Moderation)
public/assets/js/sidebar-patches.js (v9 — Sidebar-Eintraege)
public/views/app.php (v41 — Scripts + CSS)
docs/GROUP_COACHING.md
```

### Frontend-Routen

```
/group-coaching          → Raumliste (Member)
/group-coaching/:id      → Live-Raum (Member)
/admin/group-coaching    → Verwaltung + Moderation (Admin)
```

### Technische Details

- Polling statt WebSocket (3s Member, 5s Admin-Moderation)
- Voice Queue verhindert Blocking bei TTS-Generierung
- Status-Uebergaenge: draft → scheduled/live → ended → archived
- Session-Summary: KI generiert JSON mit key_topics + action_items
- Gesamt-DB: 58 Tabellen, 222+ API-Endpoints

---

# 🎯 TEIL 4 — PRIORITAETEN

```
REIHENFOLGE (Blocker zuerst):

🔴 BLOCKER (vor allem anderen):
1. Mailjet einbauen (ersetzt Mailgun)
2. tenant_id → webapp_id Migration

✅ ERLEDIGT:
- 1:1 Coaching (Chat, Sessions, Admin)
- Gruppen-Coaching (Live, KI-Agent, Voice Clone, Moderation)
- Skill Builder + Agent-Tools
- Credit-System + Kalkulator
- API-Integrationen
- Support-Tickets
- DSGVO-Compliance

🟡 PHASE 1 MVP (vor Launch):
3. Onboarding-Flow
4. Stripe + Credit-Checkout live
5. Web Push VAPID einrichten

🟢 POST-LAUNCH (Feature-Releases):
6. Behavioral AI Engine
7. Gamification XP + Streaks
8. Nachbar-Erfolge Benachrichtigung
9. Eigene Video-Uploads
10. Remotion Video Studio
```
