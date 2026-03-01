# Gruppen-Coaching Feature — Integrations-Doku

## Uebersicht
Vollstaendiges Multi-User Live-Coaching mit KI-Agent, Voice Clone, User-Kontext und Admin-Moderation.

## Dateien im Repo

| Datei | Pfad | Beschreibung |
|-------|------|--------------|
| Migration | `migrations/008_group_coaching.sql` | 6 Tabellen |
| Controller | `src/controllers/GroupCoachingController.php` | 15 API-Endpoints |
| Routes | `src/routes/api.php` | Integriert (v3.1) |
| Member JS | `public/assets/js/group-coaching-room.js` | Raumliste + Live-Raum |
| Admin JS | `public/assets/js/admin-group-coaching.js` | Verwaltung + Moderation |
| Sidebar | `public/assets/js/sidebar-patches.js` | v9 mit Gruppen-Coaching |
| app.php | `public/views/app.php` | Script-Tags + CSS (v41) |

## API-Endpoints

### Member (Auth required)
```
GET    /api/v1/group-coaching                        → Verfuegbare Raeume
POST   /api/v1/group-coaching/{id}/join              → Raum beitreten
POST   /api/v1/group-coaching/{id}/leave             → Raum verlassen
POST   /api/v1/group-coaching/{id}/messages          → Nachricht senden (+ KI-Antwort)
GET    /api/v1/group-coaching/{id}/messages           → Polling (after_id)
POST   /api/v1/group-coaching/{id}/hand-raise        → Hand heben
DELETE /api/v1/group-coaching/{id}/hand-raise         → Hand senken
```

### Admin (Auth + Admin required)
```
GET    /api/v1/admin/group-coaching                   → Alle Raeume
POST   /api/v1/admin/group-coaching                   → Raum erstellen
PATCH  /api/v1/admin/group-coaching/{id}              → Raum bearbeiten
PATCH  /api/v1/admin/group-coaching/{id}/status       → Status aendern
GET    /api/v1/admin/group-coaching/{id}/participants → Teilnehmer + Hand-Raises
PATCH  /api/v1/admin/group-coaching/{id}/participants/{userId}/status → Mute/Kick
PATCH  /api/v1/admin/group-coaching/{id}/hand-raises/{raiseId}       → Approve/Dismiss
PATCH  /api/v1/admin/group-coaching/{id}/moderation/{messageId}      → Approve/Reject
```

## Deployment auf Server

```bash
cd /var/www/html
git pull origin main

# Migration ausfuehren
mysql -u root glulando < migrations/008_group_coaching.sql

# Cache busten (Browser-Refresh durch v41)
# Fertig — kein weiterer Schritt noetig
```

## Features

1. **KI-Agent mit Multi-Provider** (Gemini/Claude/OpenAI) — konfigurierbar pro Raum
2. **Voice Clone** (ElevenLabs/OpenAI TTS) — Audio-Antworten mit Voice-ID
3. **User-Kontext** — coach_memory pro Teilnehmer im System-Prompt
4. **Moderation** — Open/Hand-Raise/Moderated Modi, Mute/Kick, Message-Approval
5. **Auto-Summary** — Session-Zusammenfassung mit Key Topics + Action Items bei Ende
