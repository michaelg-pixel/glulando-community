# WP-Plugin-Manager — Konzept & Umsetzungsplan

> Status: Planungsphase
> Erstellt: 2026-05-20
> Letzte Aktualisierung: 2026-05-20 (v2 — Setup-Token-Flow + Kurs-Verknüpfung)

## 1. Vision

Glulando-Superadmin wird zur zentralen **Plugin-Management-Plattform** für eigene
WordPress-Plugins. Erstes Plugin: **DigitalVault AI** (Mitgliederbereich mit
KI-Verkaufsseiten-Generator).

Alle Plugins:
- Werden über Glulando-Superadmin verwaltet (kein eigener Lizenzserver, keine Subdomain)
- Validieren sich gegen `glulando.de/api/v1/wp-plugin/validate`
- Werden über Digistore24 verkauft
- Lizenzkeys werden **erst nach vollständiger Community-Registrierung + Consent** aktiviert (DSGVO-konform)
- Käufer erhalten zusätzlich Zugang zu einem **verknüpften Videokurs** in der Community
- Updates erfolgen über Glulando (kein WordPress.org, kein GitHub)

---

## 2. Architektur-Übersicht

```
┌──────────────────────────────────────────────┐
│  glulando.de/superadmin                      │
│  ────────────────                            │
│  • Plugin-Manager (NEU)                      │
│    → Plugin anlegen, DS24-ID, verknüpfter    │
│      Kurs aus Community auswählen            │
│  • Lizenz-Manager (NEU)                      │
│    → Keys generieren, Status, Domains        │
└──────────────┬───────────────────────────────┘
               │
               │ /api/v1/wp-plugin/*
               ▼
┌──────────────────────────────────────────────┐
│  Kunden WordPress-Installation               │
│  ─────────────────────                       │
│  • Plugin als .zip installiert               │
│  • Lizenzkey + eigene KI-API-Keys            │
│  • Validiert täglich gegen Glulando          │
│  • Updates via Glulando Update-Server        │
└──────────────────────────────────────────────┘
```

---

## 3. Erstes Plugin: DigitalVault AI

### Konzept
WordPress-Plugin für Mitgliederbereich mit KI-Features.

### Kern-Features
- **Product Vault**: Digitale Produkte (Videokurse, PDFs) im geschützten Bereich
- **KI Launch Wizard**: Verkaufsseite + Dankeseite auf Knopfdruck per KI generieren
- **Cover-Generator**: Produkt-Cover via DALL-E 3
- **Beschreibungstext-Generator**: SEO-Text, Listing, E-Mail-Teaser, Social Caption
- **Payment Bridge**: Digistore24 Webhook → automatischer Zugang
- **Drip-Content**: Zeitgesteuerter Lektions-Zugang

### Lizenz-Modell
Kunde gibt eigene KI-API-Keys ein (Claude, OpenAI/DALL-E).
Wir haben null API-Kosten, kontrollieren nur die Lizenz.

| Plan | Preis | Limits |
|------|-------|--------|
| Starter | 47€ einmalig | 5 Produkte, keine KI |
| Pro | 97€/Jahr | Unlimited + alle KI-Features |
| Agency | 297€/Jahr | 10 WP-Instanzen, White Label |

Early-Bird-Strategie: 197€ Lifetime zum Launch.

---

## 4. Wiederverwendung bestehender Glulando-Infrastruktur

Großer Vorteil: Wir nutzen ca. 90% bestehender Komponenten.

### Bereits vorhandene DB-Tabellen — direkt nutzbar
- `courses` — Videokurse mit DS24-ID + Preis (du verwaltest sie weiterhin in der Community)
- `course_enrollments` mit `source='digistore24'` — automatische Freischaltung
- `pending_purchases` mit `setup_token` — DSGVO-konformer Onboarding-Flow
- `consent_log` — Vollständige Consent-Dokumentation (tos, datenschutz, ai_profiling, push, marketing, withdrawal_waiver)
- `users` / `tenants` — Käufer-Accounts
- `digistore_product_mappings` — DS24-Verknüpfung
- `audit_log` — Lizenz-Aktivitäten
- `feature_purchases` — Käufe

### Bereits vorhandene Services — wiederverwendet
- **Digistore24 Webhook-System** → automatische pending_purchase-Erstellung
- **DoubleOptinService** → E-Mail-Bestätigung
- **PendingFeaturePurchaseResolver / PendingPlanPurchaseHelper** → Setup-Token-Auflösung
- **Mailjet Integration** → alle Mails (Setup-Link, Lizenzkey, Erinnerungen)
- **EncryptionService** → verschlüsselte Speicherung
- **OnboardingController + OnboardingSequenceService** → Registrierungs-Flow
- **AuthMiddleware + RoleMiddleware::superadmin()** → Schutz der Verwaltungsroutes

### Bereits vorhandene Routes unter `/api/v1/superadmin/`
- Dashboard, Tenants, Partners, Affiliates
- Platform Features Catalog
- Contracts, Credits, Billing, Payouts
- Mailjet, Compliance, Support, Domains

### Bereits vorhandene Controllers
- `SuperAdminController`
- `PlatformFeatureController`
- `FeatureLaunchController`
- `SuperAdminMailjetController`
- `BillingController`
- `OnboardingController`

### Bereits vorhandene Frontend-JS
- `superadmin-core.js`
- `superadmin-sidebar-v2.js`
- `superadmin-features-catalog.js`
- `superadmin-dashboard-v2.js`
- `member-register-consent.js`

---

## 5. Der DSGVO-konforme Kaufprozess

### Kern-Idee: Setup-Token statt Auto-Login

Bei Kauf wird **noch keine Lizenz und kein Enrollment** angelegt. Stattdessen:
ein `pending_purchase` mit Setup-Token. Erst wenn der Käufer sich vollständig
registriert hat und alle Consents akzeptiert hat, wird die Lizenz aktiviert.

### Ablauf

```
1. Kunde kauft Plugin auf glulando.de (Digistore24)
   ↓
2. DS24-Webhook → erkennt: ds24_product_id gehört zu einem wp_plugin
   ↓
3. Eintrag in pending_purchases:
   - setup_token (64 Zeichen, unique)
   - buyer_email, digistore_order_id
   - expires_at = +30 Tage
   - plan_key (z.B. 'pro')
   ↓
4. E-Mail an Käufer (via Mailjet):
   "Du hast DigitalVault AI gekauft.
    Schließe deine Anmeldung ab:
    https://glulando.de/setup-plugin?token=XXX"
   ↓
5. Kunde klickt → Setup-Seite zeigt Kauf-Info + Registrierungsformular
   ↓
6. Kunde durchläuft KOMPLETTE Registrierung mit allen Consents:
   ☐ E-Mail + Passwort
   ☐ Datenschutz                → consent_log (datenschutz)
   ☐ AGB                        → consent_log (tos)
   ☐ KI-Profilbildung           → consent_log (ai_profiling)
   ☐ KI-Offenlegung             → consent_log (ai_disclosure)
   ☐ Push-Nachrichten           → consent_log (push)
   ☐ Marketing-E-Mails (opt.)   → consent_log (marketing_email)
   ☐ Widerrufsverzicht          → consent_log (withdrawal_waiver)
   ↓
7. Double-Opt-In E-Mail-Bestätigung (DoubleOptinService)
   ↓
8. Nach Bestätigung wird automatisch ausgelöst:
   ✅ pending_purchase.used_at gesetzt
   ✅ User in users-Tabelle angelegt
   ✅ Lizenz in wp_plugin_licenses aktiviert
   ✅ Enrollment in course_enrollments (für linked_course_id)
   ✅ Welcome-Mail mit:
       • Lizenzkey
       • Link zum Schulungs-Videokurs
       • Plugin .zip Download-Link
   ↓
9. Kunde landet im Community-Dashboard:
   • Sieht Lizenzkey
   • Sieht den verknüpften Videokurs
   • Kann Plugin .zip herunterladen
```

### DSGVO-Nachweis

Für jeden Käufer ist im `consent_log` dokumentiert:

| Feld | Wert |
|------|------|
| user_id | 12345 |
| consent_type | `ai_profiling` |
| version | `2.1` |
| action | `accepted` |
| ip_address | `217.x.x.x` |
| user_agent | `Mozilla/5.0...` |
| created_at | `2026-05-20 14:23:01` |

Bei Streit kannst du jederzeit nachweisen: *„Der Kunde hat am Datum X von IP Y
die Version 2.1 der KI-Profiling-Einwilligung akzeptiert."*

### Edge Cases

- **Kunde registriert sich nicht**: `pending_purchases.expires_at` läuft nach 30 Tagen ab. Erinnerungs-Mails nach 7 / 14 / 21 Tagen.
- **Refund vor Registrierung**: pending_purchase wird gelöscht, nie eine Lizenz erstellt.
- **Refund nach Registrierung**: Lizenz wird auf `status='refunded'` gesetzt, Plugin deaktiviert sich beim nächsten Validate-Call. Course-Enrollment bleibt (oder wird optional widerrufen).
- **Kunde existiert bereits in Community**: Setup-Flow erkennt das, fragt nur fehlende Consents ab, gleicher User-Account.

---

## 6. Verknüpfung Plugin ↔ Videokurs

### Konzept

Du legst Videokurse weiterhin in deiner Community (glulando.de) an —
über das bestehende Kurs-System in der `courses`-Tabelle.

Im Plugin-Manager wählst du dann beim Anlegen eines neuen Plugins
**aus der Liste deiner existierenden Kurse** den Schulungs-/Bonus-Kurs aus,
der dazu passt. Dieser wird im Feld `wp_plugins.linked_course_id` gespeichert.

### Vorteile

- Du nutzt dein bestehendes Kurs-Tooling (Lektionen, Videos, Drip, etc.)
- Kein doppeltes System
- Ein Kurs kann zu mehreren Plugins gehören (z.B. allgemeiner „Marketing-Basics"-Kurs)
- Plugin-Lizenz und Kurs-Zugang sind aber separat verwaltbar

### Im Superadmin-UI

```
[ + Neues WP-Plugin anlegen ]

Name:             [ DigitalVault AI                  ]
Slug:             [ digitalvault-ai                  ]
DS24 Produkt-ID:  [ 567890                           ]
Verknüpfter Kurs: [ ▼ Beziehungen ab 80 (id: 63)     ]
                    aus deiner Community auswählen
Pläne:            [ Starter 47€ ] [ Pro 97€ ]
Aktuelle Version: [ 1.0.0                            ]
```

---

## 7. Was neu gebaut wird

### 7.1 Neue DB-Tabellen

```sql
-- Plugin-Katalog
CREATE TABLE wp_plugins (
  id INT AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(100) UNIQUE,             -- 'digitalvault-ai'
  name VARCHAR(255),                    -- 'DigitalVault AI'
  description TEXT,
  current_version VARCHAR(20),
  ds24_product_id VARCHAR(100),         -- für Plugin-Verkauf
  linked_course_id BIGINT NULL,         -- FK zu courses.id (Schulungs-/Bonus-Kurs)
  plans JSON,                           -- {"starter":{price:47}, "pro":{price:97,billing:'yearly'}}
  status ENUM('active','disabled','beta') DEFAULT 'beta',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME ON UPDATE CURRENT_TIMESTAMP,
  INDEX(ds24_product_id),
  INDEX(linked_course_id)
);

-- Lizenzen (erst aktiv nach Setup-Token-Auflösung)
CREATE TABLE wp_plugin_licenses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  plugin_id INT,
  license_key VARCHAR(64) UNIQUE,       -- 'DVAI-XXXX-XXXX-XXXX'
  user_id BIGINT,                       -- FK zu users (NULL solange pending)
  pending_purchase_id BIGINT NULL,      -- FK zu pending_purchases (während Setup)
  customer_email VARCHAR(255),
  plan VARCHAR(50),
  max_domains INT DEFAULT 1,
  domains JSON,                         -- registrierte Domains
  ds24_order_id VARCHAR(100),
  status ENUM('pending','active','suspended','expired','refunded') DEFAULT 'pending',
  purchased_at DATETIME,
  activated_at DATETIME NULL,           -- wenn Setup abgeschlossen
  expires_at DATETIME NULL,             -- NULL = Lifetime
  last_check_at DATETIME,
  INDEX(license_key),
  INDEX(user_id),
  INDEX(pending_purchase_id),
  FOREIGN KEY (plugin_id) REFERENCES wp_plugins(id)
);

-- Validierungs-Log
CREATE TABLE wp_plugin_license_checks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  license_key VARCHAR(64),
  domain VARCHAR(255),
  ip VARCHAR(45),
  plugin_version VARCHAR(20),
  result ENUM('valid','invalid','expired','revoked','pending'),
  checked_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX(license_key),
  INDEX(checked_at)
);

-- Versionen (für Auto-Updates)
CREATE TABLE wp_plugin_versions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  plugin_id INT,
  version VARCHAR(20),
  changelog TEXT,
  file_path VARCHAR(500),               -- Server-Pfad zur .zip
  is_stable TINYINT(1) DEFAULT 1,
  min_wp_version VARCHAR(20),
  min_php_version VARCHAR(20),
  released_at DATETIME,
  FOREIGN KEY (plugin_id) REFERENCES wp_plugins(id),
  UNIQUE KEY (plugin_id, version)
);

-- Download-Tracking
CREATE TABLE wp_plugin_downloads (
  id INT AUTO_INCREMENT PRIMARY KEY,
  license_key VARCHAR(64),
  plugin_id INT,
  version VARCHAR(20),
  ip VARCHAR(45),
  downloaded_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX(license_key),
  INDEX(plugin_id)
);
```

### 7.2 Neue Controller

| Controller | Zweck |
|-----------|-------|
| `WpPluginController` | Superadmin: Plugins CRUD, Versionen hochladen, Kurs verknüpfen |
| `WpLicenseController` | Superadmin: Lizenz-Liste, manuell anlegen, sperren |
| `WpPluginPublicController` | Public API: validate, update-check, download |
| `WpPluginSetupController` | Setup-Token-Auflösung nach Registrierung (Lizenz + Enrollment aktivieren) |

### 7.3 Neue Routes

```php
// Superadmin (geschützt)
$r->group('/api/v1/superadmin/wp-plugins', function ($r) {
    $r->get('/',                [WpPluginController::class, 'index']);
    $r->post('/',               [WpPluginController::class, 'create']);
    $r->get('/{id}',            [WpPluginController::class, 'show']);
    $r->patch('/{id}',          [WpPluginController::class, 'update']);
    $r->delete('/{id}',         [WpPluginController::class, 'destroy']);

    // Hilfsroute: Kurse für Dropdown laden
    $r->get('/courses-available', [WpPluginController::class, 'availableCourses']);

    // Versionen
    $r->post('/{id}/versions',  [WpPluginController::class, 'uploadVersion']);
    $r->get('/{id}/versions',   [WpPluginController::class, 'listVersions']);

    // Lizenzen
    $r->get('/licenses',        [WpLicenseController::class, 'index']);
    $r->post('/licenses',       [WpLicenseController::class, 'create']);
    $r->patch('/licenses/{id}', [WpLicenseController::class, 'update']);
    $r->post('/licenses/{id}/revoke', [WpLicenseController::class, 'revoke']);
}, [new AuthMiddleware(), RoleMiddleware::superadmin()]);

// Public API (für WordPress-Plugins)
$r->group('/api/v1/wp-plugin', function ($r) {
    $r->post('/validate',         [WpPluginPublicController::class, 'validate']);
    $r->post('/activate',         [WpPluginPublicController::class, 'activate']);
    $r->post('/deactivate',       [WpPluginPublicController::class, 'deactivate']);
    $r->get('/update-check',      [WpPluginPublicController::class, 'updateCheck']);
    $r->get('/download/{key}',    [WpPluginPublicController::class, 'download']);
});

// Setup-Flow (Public, aber tokenbasiert)
$r->get('/setup-plugin',          [WpPluginSetupController::class, 'showSetup']);
$r->post('/setup-plugin/complete', [WpPluginSetupController::class, 'completeSetup']);

// DS24-Webhook wird in bestehendem Webhook-Handler erweitert
// → erkennt anhand ds24_product_id ob Plugin-Kauf
// → erstellt pending_purchase + sendet Setup-Mail
```

### 7.4 Neue Superadmin-Frontend-JS

| Datei | Zweck |
|-------|-------|
| `superadmin-wp-plugins.js` | Plugin-Liste, neuer Plugin-Dialog |
| `superadmin-wp-plugin-detail.js` | Detail-View: Versionen, Stats, Lizenzen |
| `superadmin-wp-licenses.js` | Lizenz-Liste, Suche, manuell anlegen |

### 7.5 Sidebar-Erweiterung

Neuer Menüpunkt **„WP-Plugins"** in `public/assets/js/superadmin-sidebar-v2.js`:
```
🔌 WP Plugins
   ├── Plugin-Katalog
   ├── Lizenzen
   └── Statistiken
```

---

## 8. Public-API-Spezifikation (für WordPress-Plugins)

### POST `/api/v1/wp-plugin/validate`

Plugin meldet sich täglich für Lizenz-Validierung.

**Request:**
```json
{
  "license_key": "DVAI-XXXX-XXXX-XXXX",
  "domain": "kundenwebsite.de",
  "plugin_slug": "digitalvault-ai",
  "plugin_version": "1.2.0"
}
```

**Response (valide):**
```json
{
  "valid": true,
  "plan": "pro",
  "expires_at": "2026-12-31T23:59:59Z",
  "features": ["basic_vault", "video_courses", "ai_sales_page", "cover_generator"],
  "max_products": null,
  "checked_at": "2026-05-20T10:00:00Z"
}
```

**Response (Setup nicht abgeschlossen):**
```json
{
  "valid": false,
  "reason": "pending_setup",
  "message": "Bitte schließe zuerst deine Anmeldung in der Glulando-Community ab.",
  "setup_url": "https://glulando.de/setup-plugin?token=XXX"
}
```

**Response (invalid):**
```json
{
  "valid": false,
  "reason": "expired" | "revoked" | "not_found" | "domain_mismatch",
  "message": "Diese Lizenz ist abgelaufen."
}
```

### POST `/api/v1/wp-plugin/activate`

Erste Aktivierung — registriert Domain in `domains` JSON-Feld.

### GET `/api/v1/wp-plugin/update-check`

Prüft ob neuere Version verfügbar.

**Response:**
```json
{
  "update_available": true,
  "new_version": "1.3.0",
  "changelog": "...",
  "download_url": "https://glulando.de/api/v1/wp-plugin/download/DVAI-XXXX-...",
  "min_wp_version": "6.0",
  "min_php_version": "8.0"
}
```

### GET `/api/v1/wp-plugin/download/{license_key}`

Lizenz-geschützter Download der .zip.
Liefert direkt die Datei, prüft Lizenz vor Auslieferung.

---

## 9. WordPress-Plugin (digitalvault-ai)

Das eigentliche WP-Plugin als .zip mit folgender Struktur:

```
digitalvault-ai/
├── digitalvault-ai.php              # Main entry point
├── includes/
│   ├── class-license.php            # Lizenzvalidierung gegen Glulando
│   ├── class-settings.php           # Verschlüsselte Settings (KI-Keys)
│   ├── class-product.php            # CPT + Produktlogik
│   ├── class-access-control.php     # Zugriffsschutz
│   ├── class-ai-generator.php       # Claude API (Verkaufstext)
│   ├── class-cover-generator.php    # DALL-E API
│   ├── class-payment-bridge.php     # DS24 + Stripe
│   └── class-updater.php            # Auto-Updates via Glulando
├── admin/
│   ├── settings.php                 # Settings-Page (Lizenz + API-Keys)
│   ├── wizard.php                   # KI Launch Wizard
│   └── dashboard.php
├── templates/
│   ├── sales-page.php
│   ├── thank-you-page.php
│   ├── member-area.php
│   └── product-card.php
└── assets/
    ├── css/
    └── js/
```

### Lizenz-Settings-Page im Plugin

```
WP-Admin → DigitalVault AI → Einstellungen

🔑 LIZENZ
  License Key: [DVAI-XXXX-XXXX-XXXX  ]
  Status: ✅ Aktiv (Pro) bis 31.12.2026
  Domain: meineshop.de ✅ registriert

🤖 KI-API KEYS (eigene Keys des Kunden)
  Claude API Key:  [sk-ant-............]
  OpenAI API Key:  [sk-................]

💳 PAYMENT
  Digistore24 IPN Secret: [...........]
```

---

## 10. Umsetzungsphasen

### Phase 1 — DB + Plugin-Katalog (1–2 Tage)
- Migration: 5 neue Tabellen anlegen
- `WpPluginController` CRUD
- Endpoint `/courses-available` für Kurs-Dropdown
- Superadmin-UI: Plugin-Liste + Anlegen-Dialog mit Kurs-Auswahl
- Sidebar-Eintrag „WP Plugins"

### Phase 2 — Lizenz-System + DS24-Integration (2–3 Tage)
- `WpLicenseController` + Key-Generator
- DS24-Webhook erweitern: erkennt Plugin-Käufe via `wp_plugins.ds24_product_id` → erstellt `pending_purchase`
- Mailjet-Template für Setup-Mail
- `WpPluginSetupController` (Setup-Token-Auflösung)
  - Aktiviert Lizenz
  - Legt Course-Enrollment an (für `linked_course_id`)
  - Speichert alle Consents in `consent_log`
- Public API: `/validate`, `/activate`

### Phase 3 — Update- & Download-System (1–2 Tage)
- Versions-Upload via Superadmin (.zip-Upload)
- Lizenz-geschützter Download-Endpoint
- `/update-check` API
- Erinnerungs-Mails bei `pending_purchase` (nach 7/14/21 Tagen)

### Phase 4 — DigitalVault AI Plugin (2–3 Wochen)
- WordPress-Plugin als .zip:
  - Lizenz-Validierung (Client-Side)
  - Verschlüsselte API-Key-Speicherung
  - CPTs: Produkt, Lektion
  - Member-Bereich + Zugriffsschutz
  - KI Launch Wizard (Verkaufsseite + Dankeseite)
  - Cover-Generator (DALL-E)
  - DS24-Webhook für Kundenzugang (für die Endkunden des Plugin-Käufers)

### Phase 5 — Launch (1 Woche)
- Verkaufsseite auf glulando.de/digitalvault-ai
- Verknüpfter Schulungs-Videokurs in der Community erstellen
- Early-Bird-Aktion (197€ Lifetime)
- Dokumentation (PDF + Video-Walkthrough)
- Onboarding-E-Mail-Sequenz

**Gesamt: ca. 4–6 Wochen bis zum ersten verkauften Plugin.**

---

## 11. Skalierung — Plugin #2, #3, …

Die Architektur ist von Anfang an für mehrere Plugins ausgelegt:
- `wp_plugins` Tabelle hält beliebig viele Plugins
- Eine Public-API für alle Plugins (`/api/v1/wp-plugin/*`)
- Ein DS24-Webhook erkennt automatisch welches Plugin gekauft wurde
- Ein Setup-Flow für alle Plugins
- Plugin #2 erfordert nur:
  - Neuen Eintrag in `wp_plugins`
  - Neue .zip-Datei
  - DS24-Produkt anlegen + verknüpfen
  - Optional: zugehörigen Schulungs-Kurs in Community erstellen

→ **Glulando wird zur Plugin-Publishing-Plattform**.

---

## 12. Offene Entscheidungen

- [ ] Pluginname final (DigitalVault AI?)
- [ ] Early-Bird-Preis final festlegen (197€ Lifetime vorgeschlagen)
- [ ] Cover-Generator: nur DALL-E oder auch Stable Diffusion / Fal.ai?
- [ ] Gutenberg-only oder Classic Editor auch unterstützen?
- [ ] WooCommerce-Fallback für Agency-Plan?
- [ ] Welche Webapp/Community-Tenant ID nutzen wir für die WP-Plugin-Käufer? (vermutlich Haupt-Community von Glulando)
- [ ] Setup-Token-Gültigkeit: 30 Tage Standard ok?

---

## 13. Nächster Schritt

**Phase 1 starten:** DB-Migration + `WpPluginController` + Superadmin-UI für Plugin-Katalog
mit Kurs-Dropdown.

Sobald die Plugin-Verwaltung im Superadmin steht, gehen wir zu Phase 2 (Lizenz-System
+ DSGVO-konformer Setup-Token-Flow) und können das eigentliche WordPress-Plugin
gegen die API entwickeln.
