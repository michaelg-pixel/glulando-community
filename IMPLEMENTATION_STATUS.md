# 📊 IMPLEMENTATION STATUS — glulando Platform

> Letzte Aktualisierung: 27.02.2026, 21:10 Uhr
> Dieses Dokument wird nach jedem Arbeitsblock aktualisiert.

---

## 🖥️ Server-Infrastruktur

| Komponente | Pfad auf Server | Status |
|------------|----------------|--------|
| MCP Bridge (Node.js) | `/home/glulando-bridge/htdocs/bridge.glulando.de/mcp-bridge` | ✅ Läuft (pm2) |
| PHP Platform | `/home/glulando/htdocs/glulando.de` | ✅ Deployed & getestet |
| Database (MySQL) | srv1183920, DB: `glulandodb`, User: `bridgeglulando` | ✅ 36 Tabellen + Seed-Daten |
| Domain | `glulando.de` → PHP-App, `bridge.glulando.de` → MCP | ✅ Aktiv |

### Deployment
```bash
cd /home/glulando/htdocs/glulando.de && git pull origin main
```

---

## 📦 MVP Block-Status

### Block 1: Auth & Multi-Tenancy ✅ FERTIG + DEPLOYED
18 Dateien, 21 API-Endpunkte.

### Block 2: Onboarding-Flow ✅ CODE FERTIG
3 Dateien, 5 API-Endpunkte. 3-Fragen-Flow + 7-Tage-Plan + Quick Win.

### Block 3: KI-Coach Chat ✅ CODE FERTIG
2 Dateien, 7 API-Endpunkte. Agent-Switching + Coach Memory + Pro-Model.

### Block 4: Community Feed ✅ CODE FERTIG (27.02.2026)

**Was gebaut wurde:**

| Datei | Beschreibung | Status |
|-------|-------------|--------|
| `src/controllers/PostController.php` | Feed (paginiert), Post CRUD, Admin-Löschung | ✅ |
| `src/controllers/CommentController.php` | Verschachtelte Kommentare CRUD, Cascade-Delete | ✅ |
| `src/controllers/LikeController.php` | Toggle Like/Unlike mit Counter-Sync | ✅ |
| `src/routes/api.php` | 9 neue Community-Endpunkte | ✅ |

**Neue API-Endpunkte (Block 4):**

| Methode | Route | Auth | Beschreibung |
|---------|-------|------|-------------|
| GET | `/api/v1/feed?page=1&limit=20` | JWT | Paginierter Community Feed |
| POST | `/api/v1/posts` | JWT | Neuen Post erstellen (Text + optional Media) |
| GET | `/api/v1/posts/{id}` | JWT | Post-Detail mit allen Kommentaren |
| PATCH | `/api/v1/posts/{id}` | JWT | Post bearbeiten (nur eigene) |
| DELETE | `/api/v1/posts/{id}` | JWT | Post löschen (eigene oder Admin) |
| POST | `/api/v1/posts/{id}/like` | JWT | Like/Unlike Toggle |
| POST | `/api/v1/posts/{id}/comments` | JWT | Kommentar erstellen (optional verschachtelt) |
| PATCH | `/api/v1/comments/{id}` | JWT | Kommentar bearbeiten (nur eigene) |
| DELETE | `/api/v1/comments/{id}` | JWT | Kommentar löschen (eigene oder Admin) |

**Features:**
- **Paginierter Feed:** Chronologisch, 20 Posts/Seite, total_pages Berechnung
- **Like-Status:** Jeder Post zeigt `liked_by_me` + `likes_count`
- **Verschachtelte Kommentare:** `parent_id` für Antworten auf Kommentare
- **Ownership:** `is_mine` Flag auf Posts + Kommentaren für Frontend-Logik
- **Author-Info:** Name, Avatar, Rolle bei jedem Post/Kommentar
- **Admin-Rechte:** Admins können fremde Posts/Kommentare löschen
- **Cascade-Delete:** Post löschen → Kommentare + Likes werden mitgelöscht
- **Counter-Sync:** `likes_count` und `comments_count` werden atomar aktualisiert
- **Media-Support:** Posts können Bild-/Video-URLs enthalten
- **Validierung:** Max 5.000 Zeichen (Posts), 2.000 Zeichen (Kommentare)

---

### Block 5: Credits + Stripe ⏳ NÄCHSTER SCHRITT

**Geplant:**
- Stripe Checkout Integration
- Credit-Pakete (50/100/500 Credits)
- Webhook für Stripe-Events
- `CreditService` ist bereits fertig (Block 2)

---

### Block 6: Mailjet + Nurture ⏳

**Geplant:**
- `MailService.php` — Mailjet API Integration
- Willkommens-E-Mail bei Registrierung
- 7-Tage Nurture-Sequenz
- Credit-Warnung bei < 10 Credits

---

## 📊 Gesamtübersicht API-Endpunkte

| Block | Endpunkte | Status |
|-------|-----------|--------|
| Block 1: Auth & Multi-Tenancy | 21 | ✅ Deployed |
| Block 2: Onboarding | 5 | ✅ Code fertig |
| Block 3: KI-Coach Chat | 7 | ✅ Code fertig |
| Block 4: Community Feed | 9 | ✅ Code fertig |
| Block 5: Credits + Stripe | — | ⏳ |
| Block 6: Mailjet + Nurture | — | ⏳ |
| **GESAMT** | **42** | |

---

## 📁 Repo-Struktur (aktuell)

```
src/
├── config/          (app.php, auth.php, database.php)
├── core/            (Auth, Database, Response, Router)
├── controllers/
│   ├── AdminController.php
│   ├── AuthController.php
│   ├── ChatController.php          ← Block 3
│   ├── CommentController.php       ← Block 4
│   ├── FeatureController.php
│   ├── LikeController.php          ← Block 4
│   ├── OnboardingController.php    ← Block 2
│   ├── PostController.php          ← Block 4
│   ├── UserController.php
│   └── WebAppController.php
├── middleware/      (Auth, CORS, Role, Tenant)
├── services/
│   ├── AiService.php               ← Block 2
│   ├── CoachMemoryService.php      ← Block 3
│   └── CreditService.php           ← Block 2
└── routes/api.php
```

---

## ⚠️ Offene Punkte

1. **GEMINI_API_KEY fehlt in .env** — Muss vor Chat/Onboarding-Test gesetzt werden
2. **Block 2-4 noch nicht deployed** — `git pull` auf Server nötig
3. **Kein Frontend** — API steht, SPA fehlt noch
4. **Kein Rate Limiting** — Middleware fehlt
5. **APP_DEBUG=true** — Vor Launch auf `false` setzen
