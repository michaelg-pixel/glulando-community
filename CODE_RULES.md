# 📏 Code-Längen-Regeln — glulando Entwicklung

> WICHTIG: Diese Regeln gelten für alle Dateien im Projekt.

## Maximale Dateilänge

| Dateityp | Max. Zeilen | Grund |
|----------|-------------|-------|
| **JS Frontend** | 300 Zeilen | Sonst nicht mehr per MCP bearbeitbar |
| **PHP Controller** | 400 Zeilen | github_update_file hat Content-Limit |
| **PHP Service** | 400 Zeilen | Gleicher Grund |
| **CSS** | 500 Zeilen | Weniger kritisch |
| **SQL Migrations** | 200 Zeilen | Pro Migration-File |

## Strategie: Aufteilen statt Aufblähen

### Frontend JS — Getrennte Dateien pro Funktion:

```
public/assets/js/
├── app.js                    ← Core SPA (Router, API, Auth, Layout)
├── pages.js                  ← Login, Register, 404
├── member-pages.js           ← Dashboard, Chat, Community, Kurse
├── admin-editors.js          ← Modals: Kurs-Editor, Webinar, VSL
├── admin-pages.js            ← Admin-Seiten (Tabellen, Settings)
├── admin-patches.js          ← Button-Overrides (Modals statt prompt())
├── settings-patches.js       ← Settings-Erweiterungen (Logo Upload, Bunny)
├── superadmin-pages.js       ← SA-Seiten
└── superadmin-dashboard-v2.js← SA-Dashboard
```

### Neue Features → Neue Datei

Wenn ein Feature hinzugefügt wird:
1. **NICHT** bestehende Datei aufblähen
2. **NEUE** Datei erstellen (z.B. `admin-contentflow.js`)
3. In `app.php` einbinden (Reihenfolge beachten!)
4. Lade-Reihenfolge: Helpers → Pages → Patches

### PHP Backend — Ein Controller pro Domäne:

```
src/controllers/
├── AuthController.php        ← Login, Register, Token
├── ChatController.php        ← KI-Chat (max 400 Zeilen)
├── CourseController.php      ← Kurse CRUD
├── WebinarController.php     ← Webinare CRUD
├── VslController.php         ← VSLs CRUD
├── UploadController.php      ← File Uploads
├── CustomerAdminController.php ← Admin Settings
└── ...
```

### Wenn Controller zu lang wird:
1. Service-Klasse extrahieren (z.B. `AiService.php`)
2. Helper-Traits nutzen
3. Shared Code in `src/helpers/`

## Lade-Reihenfolge (app.php)

```
1. app.js           ← Router, API, Auth, Layout, Toast, H (Helpers)
2. pages.js         ← Öffentliche Seiten
3. member-pages.js  ← Member-Seiten
4. admin-editors.js ← Modals + Upload Helper (MUSS vor admin-pages)
5. admin-pages.js   ← Admin-Seiten (nutzt Modals aus editors)
6. admin-patches.js ← Patcht admin-pages Buttons
7. settings-patches.js ← Patcht Settings-Tab
8. superadmin-*.js  ← SuperAdmin
```

## Bunny CDN — Admin hinterlegt eigene Keys

Der Admin-Kunde hat KEINEN Bunny-Account von uns. Er muss:
1. Eigenen Bunny.net Account erstellen
2. Stream Library anlegen
3. API Key, Library ID, CDN URL in `/admin/settings#keys` eintragen
4. Danach nutzt UploadController automatisch Bunny statt lokal

Ohne Bunny-Keys: Uploads landen lokal unter `/public/uploads/{webapp_id}/`
