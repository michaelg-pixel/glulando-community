# 📋 CHANGELOG — Glulando Platform

---

## 17. März 2026

### ✅ Community Spaces — Neues Feature

**Dateien:** `SpacesController.php` v1.6, `PostController.php`, `member-spaces.js`, `member-spaces-enhance.js`, `member-sidebar-minimal.js` v2.2, `member-agent-bubble.js` v1.9, `routes-member.php`, `scripts.json` v278

- Admin kann eigene Spaces (Kategorien) anlegen mit Name, Icon, Farbe, Beschreibung
- Space-Feed ist vollständig isoliert — nur Posts mit `space_id = X`, kein Merge mit Community-Feed
- `PostController::create()` speichert jetzt `space_id` aus dem Request-Body (vorher ignoriert)
- `PostController::feed()` zeigt nur Posts mit `space_id IS NULL` (kein Overlap in Community)
- Upload-Routen `POST /upload/image` + `POST /upload/media` für Members hinzugefügt (vorher 403)
- Textarea `autoGrow()` — wächst dynamisch mit dem Text, kein Max-Limit, kein Scrollbalken
- `/spaces` in Member-Sidebar `alwaysShow`-Liste aufgenommen
- KI-Agent-Bubble auf `/spaces/*` ausgeblendet (Community-Fokus, nicht KI-Fokus)

### ✅ KI-Auto-Reply in Spaces

**Dateien:** `CommunityAiController.php`, `CommentController.php`, `cli/cron-minutely.php` (NEU), `cli/cron-hourly.php` (NEU), `cli/cron-daily.php` (NEU), `cli/cron-weekly.php` (NEU), `scripts.json` v281

- Nach Member-Post → KI antwortet automatisch als Kommentar wenn `ai_auto_reply = 1` im Space
- KI kennt: Post-Inhalt, Space-Kontext, Coach-Persona, RAG-Wissensbasis, Member-Name + Profil
- Typing-Indikator (animierte Punkte) erscheint sofort, Polling alle 15s bis Antwort da
- Queue-basiert: `community_ai_reply_queue` Tabelle, Status `pending → processing → done`
- 4 Cron-Dateien mit Lock-Files gegen Überlappung

**CloudPanel Cron-Einträge (noch anlegen!):**
```
Jede Minute:    /usr/bin/php /home/glulando/htdocs/glulando.de/cli/cron-minutely.php
Jede Stunde:    /usr/bin/php /home/glulando/htdocs/glulando.de/cli/cron-hourly.php
Täglich 03:00:  /usr/bin/php /home/glulando/htdocs/glulando.de/cli/cron-daily.php
Montags 04:00:  /usr/bin/php /home/glulando/htdocs/glulando.de/cli/cron-weekly.php
```

### ✅ Admin-Avatar bei Coach-Antworten

**Dateien:** `community-avatar-patch.js` (NEU), `scripts.json`

- Coach-Antworten im Space und Community-Feed zeigen das Avatar-Bild des Admins
- Fallback-Kette: `users.avatar_url` → Webapp-Logo → Initialen-Kreis

### ✅ Sidebar-Labels editierbar (`sidebar-label-edit.js`)

**Dateien:** `sidebar-label-edit.js` (NEU), `scripts.json` v277

- Admin kann jeden Sidebar-Link-Text per Hover → ✏️ → `prompt()` umbenennen
- Änderungen sofort gespeichert, Members sehen die neuen Labels automatisch
- Auch Kategorie-Überschriften (ADMIN, COMMUNITY) editierbar

### ✅ Branding-Seite überarbeitet (`/admin/branding`)

**Dateien:** `admin-branding.js` v3.2, `BrandingController.php`, `scripts.json` v260

- **Bug gefixt:** Logo-Upload schlug fehl — JS sendete `fd.append('image', ...)`, Controller erwartete `$_FILES['file']`
- Admin kann Plattform-Name ("Glulando Community") durch eigenes Branding ersetzen
- Speichern-Button jetzt unter jeder Box (nicht nur oben rechts)
- Domain-Verknüpfung aus `/admin/domains` in `/admin/branding` integriert
- Dark Mode + Mobile Optimierung

### ✅ Branding für Members live (`boot-fix.js`)

**Dateien:** `boot-fix.js` (NEU), `member-branding.js`, `scripts.json` v260

- **Problem:** Logo/Farben nicht sichtbar für Members — `Layout.shell()` überschrieb Branding bei jeder SPA-Navigation
- **Fix:** Shell wird nur beim ersten Load gebaut, bei Navigation nur `#page-content` geleert
- CSS-Variablen (Farben, Font) bleiben dauerhaft gesetzt

### ✅ CRM für Members ausgeblendet

**Dateien:** `crm-admin-only-patch.js` (NEU), `scripts.json` v265

- `/crm` war im Member-Menü sichtbar — jetzt nur noch Admin/SuperAdmin
- Route bekommt `admin: true`, Sidebar-Link bei Members entfernt

### ✅ Credits-Pakete Fix

**Dateien:** `CreditController.php`, `credits-patch.js` v2, `MemberDigistoreController.php` v2, `scripts.json` v266

- Members sahen 8 Pakete (Plattform-Defaults + Tenant-eigene gemischt)
- Fix: Wenn Tenant eigene Pakete hat → nur die zeigen, sonst Fallback auf Plattform-Defaults
- Pakete mit `digistore_product_id` öffnen DS24-Kauflink, sonst Stripe Checkout
- DS24-IPN prüft ob `product_id` einem Credit-Paket entspricht → Credits automatisch gutschreiben
- Credits-History immer sichtbar

### ✅ Chat-Rooms: Doppelte Nachrichten + Zeitfehler gefixt

**Dateien:** `member-chat-rooms-media.js` v3.2, `member-chat-rooms-voice.js`, `timezone-fix.js` (NEU), `scripts.json` v283

- **Bug:** Bild-Upload und Sprachnachricht erschienen doppelt nach dem Senden
- **Ursache:** `window.__crUpdateLastId()` wurde nach POST nie aufgerufen → Polling holte dieselbe Nachricht nochmal
- **Zeitzone-Fix:** `timezone-fix.js` patcht `H.ago()` — hängt `Z` an Datumsstrings ohne Timezone an, damit JS UTC korrekt parst (z.B. "vor 25 Min." statt "vor 1 Stunde")

### 🔧 Nächste offene Punkte

- Cron-Jobs in CloudPanel anlegen (s. oben)
- Stripe Setup (`STRIPE_SECRET_KEY` + `STRIPE_WEBHOOK_SECRET` in `.env`)
- Digistore24 `digistore_product_id` in Credit-Paketen hinterlegen (Admin-Dashboard)

---

## 16. März 2026

### ✅ Admin Branding v1.1 — Eigenes Branding für Member-Bereich

**Dateien:** `admin-branding.js` (NEU/UPDATE), `BrandingController.php`, `CustomDomainController.php`

- Admin-Seite `/admin/branding` mit Live-Preview
- Logo-Upload, Favicon, 3 Farben (Primary, Secondary, Accent)
- Footer-Links (JSON-Feld, eigene Links wie Impressum, Social Media)
- Font-Auswahl (Google Fonts)
- Custom Domain Verwaltung (max 2 Domains, DNS-Check, SSL-Ausstellung)
- "Powered by Glulando" Toggle
- DB-Spalten: `webapps` erweitert um `secondary_color`, `accent_color`, `favicon_url`, `footer_links`, `custom_css`, `font_family`, `powered_by_visible`

### ✅ Admin Members v2.1 — Erweiterte Mitglieder-Verwaltung

**Dateien:** `admin-members-v2.js`, `admin-member-actions.js` (NEU), `MemberActionsController.php` (NEU), `routes-admin-core.php`, `admin-members-responsive.css`

- Detail-Modal mit 4 Tabs: Credits (+/-), Einstellungen (Level/Status/PW-Reset), Notizen, Quick-Mail
- `member_notes` Tabelle (Lazy-Migration)
- 6 neue API-Routen für Member-Aktionen
- Responsive CSS für Members-Tabelle (Mobile-optimiert)
- **Dark Mode Fix** (v1.1): Labels, Inputs, Placeholders, Focus-States, Select-Options korrekt für Dark Mode

### ✅ Chat Rooms — Bugfixes & Features

**Dateien:** `ChatRoomController.php` v1.3, `ChatRoomMessageController.php`, `ChatRoomInviteController.php` (NEU), `member-chat-rooms.js` v1.2, `member-chat-rooms-delete.js` (NEU), `member-chat-rooms-mobile.js` (NEU), `member-chat-rooms-invite.js` (NEU)

- **Gruppe erstellen Fix:** `credit_transactions` INSERT korrigiert (`feature_key` statt `action_type`, `type = 'usage'` statt `'debit'`)
- **Doppel-Send Fix:** `lastId` wird nach erfolgreichem Send aus Server-Response aktualisiert
- **Nachrichten löschen:** Hover-Button (Desktop) / Always-visible (Mobile), Inline-Confirm
- **Mobile-Optimierung:** Bilder responsive (max 300px), Touch-Scroll, Input-Bar sticky, Sidebar als Overlay
- **Einlade-Links:** Token-basierte Gruppen-Einladung (generieren/kopieren/revoken/beitreten)
- **JS-Namenskonflikt behoben:** `appendMsg()` in `coaching-room.js` umbenannt zu `appendCoachMsg()` etc.
- **ChatRoomController.php wiederhergestellt** nach versehentlicher Datenverlust durch partielle `github_update_file`

### ✅ KI-Agent Bubble v1.4 — Voice + Fixes

**Dateien:** `member-agent-bubble.js` v1.4

- Spracheingabe: `continuous: true`, `interimResults: true`, 5s Silence-Timeout
- Gesprächsreihenfolge korrigiert: `appendChild` statt `insertBefore`, `scrollTop = scrollHeight`
- Quick-Actions Chips über Input
- Ausgeblendet auf `/chat` (redundant mit KI-Coach)

### ✅ Community Feed — Mobile & Dark Mode

**Dateien:** `app.css`, `community-enhance.js`

- Kommentarfeld Mobile vergrößert
- Emoji-Reaktionen kleiner auf Mobile
- Dark Mode: Elemente heller/auffälliger (Badges, Cards, Borders)

### ✅ Member Dashboard — DB Fix

**Dateien:** DB Migration

- `course_progress` Tabelle: `progress_percent` (DECIMAL 5,2) + `updated_at` (TIMESTAMP) hinzugefügt
- Dashboard SQL-Fehler behoben

### ✅ Cron Setup v2.0

**Dateien:** `scripts/setup-crons.sh` v2.0

- Minutely Cron für Community Auto-Reply Queue (45s Delay)
- Hourly/Daily/Weekly als direkte PHP-Crons
- Separate Log-Dateien pro Modus
- Migration `038_community_auto_reply.sql`

### 🔧 Infrastruktur

- `scripts.json` v233 → v249 (diverse Cache-Busts)
- `toast-fix.js` (NEU): Patcht `Toast.show()` mit verwaisten Container-Check nach SPA-Navigation
- Emoji v3.0: Inline `onclick` statt Event-Delegation (robustester Ansatz)

---

## 13. März 2026

### ✅ Course Wizard v3.1 — Modul-Struktur (Masterclass-Kurse)

**Dateien:** `CourseWizardController.php`, `CourseGeneratorPipeline.php`, `CourseGeneratorController.php`

- Masterclass-Option: 3-6 Module × 3-5 Lektionen = bis 30 Videos
- Modulare Outline-Generierung per KI
- Pipeline speichert `course_modules` + `course_videos.module_id`
- Limit 15 → 30, Timeout 1200s
- Bei 10+ Lektionen automatische Modul-Aufteilung

### ✅ Course Wizard v3.0 — Sales-Phasen

**Dateien:** `CourseWizardSalesController.php` (NEU), `CourseWizardController.php`, `admin-course-wizard.js`

- Neue Phasen: price → salespage → final_confirm
- Preisauswahl (47/97/197/custom), Boni, Digistore-URL
- KI generiert Salespage + Dankeseite Texte
- Erstellt 2 Landing Pages in DB, verknüpft via `courses.salespage_id` + `thankyou_page_id`
- Route: `POST /course-wizard/create-pages`

### ✅ Digistore24 B2C Webhook — Member-Kurs-Kauf

**Dateien:** `MemberDigistoreController.php` (NEU), `routes-public.php` v5.0

- Member kauft Kurs via DS24 → Auto-Zugang + Zugangsdaten-Mail
- User anlegen (Argon2) oder bestehenden upgraden
- access_level Upgrade (free → member → premium)
- Refund → Zugang entziehen
- IPN pro Admin aus `webapp_api_integrations` (Slug `digistore24_ipn`)
- URLs: `https://{subdomain}.glulando.de/webhooks/digistore24`

### Nächste Schritte

1. Deploy + Cache-Bust (scripts.json v249)
2. Stripe Setup (`STRIPE_SECRET_KEY` + `STRIPE_WEBHOOK_SECRET` in `.env`)
3. Digistore24 Admin-UI (Settings-Tab, Produkt-Mappings)
4. Cronjobs aktivieren (`sudo bash scripts/setup-crons.sh`)
5. Migration 038 ausführen
6. Verbleibende Page Builder Elemente (Tabs, Accordion, Before/After, Carousel)
7. Cookie Banner als globales Feature
8. Email-Marketing Kampagne (~400 Webinar No-Shows)
