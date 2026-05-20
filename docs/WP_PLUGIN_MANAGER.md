# WP-Plugin-Manager — Konzept & Umsetzungsplan

> Status: Planungsphase
> Erstellt: 2026-05-20
> Letzte Aktualisierung: 2026-05-20

## 1. Vision

Glulando-Superadmin wird zur zentralen **Plugin-Management-Plattform** für eigene
WordPress-Plugins. Erstes Plugin: **DigitalVault AI** (Mitgliederbereich mit
KI-Verkaufsseiten-Generator).

Alle Plugins:
- Werden über Glulando-Superadmin verwaltet (kein eigener Lizenzserver, keine Subdomain)
- Validieren sich gegen `glulando.de/api/v1/wp-plugin/validate`
- Werden über Digistore24 (glulando.de) verkauft
- Lizenzkeys werden automatisch bei Kauf generiert + per Mailjet versendet
- Updates erfolgen über Glulando (kein WordPress.org, kein GitHub)

---

## 2. Architektur-Übersicht

```
┌─────────────────────────────────────────┐
│  glulando.de/superadmin                 │
│  ─────────────────                      │
│  • Plugin-Manager (NEU)                 │
│    → Plugins anlegen, Versionen, Pläne  │
│  • Lizenz-Manager (NEU)                 │
│    → Keys generieren, Status, Domains   │
└──────────────┬──────────────────────────┘
               │
               │ /api/v1/wp-plugin/*
               ▼
┌─────────────────────────────────────────┐
│  Kunden WordPress-Installation          │
│  ─────────────────────                  │
│  • Plugin als .zip installiert          │
│  • Lizenzkey + eigene KI-API-Keys       │
│  • Validiert täglich gegen Glulando     │
│  • Updates via Glulando Update-Server   │
└─────────────────────────────────────────┘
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

Großer Vorteil: Wir nutzen ca. 80% bestehender Komponenten.

### Bereits vorhandene Routes unter `/api/v1/superadmin/`
- Dashboard, Tenants, Partners, Affiliates
- Platform Features Catalog (analog für Plugins nutzbar)
- Contracts, Credits, Billing, Payouts
- Mailjet, Compliance, Support, Domains
- Provider Routing, API Intelligence

### Bereits vorhandene Controllers
- `SuperAdminController`
- `PlatformFeatureController`
- `FeatureLaunchController`
- `SuperAdminMailjetController`
- `BillingController`

### Bereits vorhandene Frontend-JS
- `superadmin-core.js`
- `superadmin-sidebar-v2.js`
- `superadmin-features-catalog.js`
- `superadmin-dashboard-v2.js`

### Bereits nutzbare DB-Tabellen
- `tenants` / `users` — Plugin-Käufer
- `digistore_product_mappings` — DS24-Verknüpfung
- `audit_log` — Lizenz-Aktivitäten
- `feature_purchases` — analog für Plugin-Käufe nutzbar

### Wiederverwendete Services
- **Digistore24 Webhook-System** → automatischer Key-Versand bei Kauf
- **Mailjet Integration** → Lizenz-Mails
- **EncryptionService** → verschlüsselte Speicherung
- **AuthMiddleware** + `RoleMiddleware::superadmin()` → Schutz der Verwaltungsroutes

---

## 5. Was neu gebaut wird

### 5.1 Neue DB-Tabellen

```sql
-- Plugin-Katalog
CREATE TABLE wp_plugins (
  id INT AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(100) UNIQUE,           -- 'digitalvault-ai'
  name VARCHAR(255),                  -- 'DigitalVault AI'
  description TEXT,
  current_version VARCHAR(20),
  ds24_product_id VARCHAR(100),
  plans JSON,                         -- {"starter":{price:47}, "pro":{price:97}}
  status ENUM('active','disabled','beta') DEFAULT 'beta',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME ON UPDATE CURRENT_TIMESTAMP
);

-- Lizenzen
CREATE TABLE wp_plugin_licenses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  plugin_id INT,
  license_key VARCHAR(64) UNIQUE,     -- 'DVAI-XXXX-XXXX-XXXX'
  user_id BIGINT,                     -- FK zu users
  customer_email VARCHAR(255),
  plan VARCHAR(50),
  max_domains INT DEFAULT 1,
  domains JSON,                       -- registrierte Domains
  ds24_order_id VARCHAR(100),
  status ENUM('active','suspended','expired','refunded') DEFAULT 'active',
  purchased_at DATETIME,
  expires_at DATETIME NULL,           -- NULL = Lifetime
  last_check_at DATETIME,
  INDEX(license_key),
  INDEX(user_id),
  FOREIGN KEY (plugin_id) REFERENCES wp_plugins(id)
);

-- Validierungs-Log
CREATE TABLE wp_plugin_license_checks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  license_key VARCHAR(64),
  domain VARCHAR(255),
  ip VARCHAR(45),
  plugin_version VARCHAR(20),
  result ENUM('valid','invalid','expired','revoked'),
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
  file_path VARCHAR(500),             -- Server-Pfad zur .zip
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

### 5.2 Neue Controller

| Controller | Zweck |
|-----------|-------|
| `WpPluginController` | Superadmin: Plugins CRUD, Versionen hochladen |
| `WpLicenseController` | Superadmin: Lizenz-Liste, manuell Key generieren, sperren |
| `WpPluginPublicController` | Public API: validate, update-check, download |

### 5.3 Neue Routes

```php
// Superadmin (geschützt)
$r->group('/api/v1/superadmin/wp-plugins', function ($r) {
    $r->get('/',                [WpPluginController::class, 'index']);
    $r->post('/',               [WpPluginController::class, 'create']);
    $r->get('/{id}',            [WpPluginController::class, 'show']);
    $r->patch('/{id}',          [WpPluginController::class, 'update']);
    $r->delete('/{id}',         [WpPluginController::class, 'destroy']);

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

// Webhook (Erweiterung des bestehenden DS24-Handlers)
// In DigistoreLegalHelper o.ä. integriert:
// → erkennt Plugin-Käufe anhand wp_plugins.ds24_product_id
// → erstellt Lizenz-Key
// → versendet Mail mit Key + Download-Link
```

### 5.4 Neue Superadmin-Frontend-JS

| Datei | Zweck |
|-------|-------|
| `superadmin-wp-plugins.js` | Plugin-Liste, neuer Plugin-Dialog |
| `superadmin-wp-plugin-detail.js` | Detail-View: Versionen, Stats |
| `superadmin-wp-licenses.js` | Lizenz-Liste, Suche, manuell anlegen |

### 5.5 Sidebar-Erweiterung

Neuer Menüpunkt **"WP-Plugins"** in `public/assets/js/superadmin-sidebar-v2.js`:
```
🔌 WP Plugins
   ├── Plugin-Katalog
   ├── Lizenzen
   └── Statistiken
```

---

## 6. Public-API-Spezifikation (für WordPress-Plugins)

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

**Query-Parameter:**
- `license_key`
- `plugin_slug`
- `current_version`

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

## 7. WordPress-Plugin-Seite (digitalvault-ai)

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

## 8. Umsetzungsphasen

### Phase 1 — DB + Plugin-Katalog (1–2 Tage)
- Migration: 5 neue Tabellen anlegen
- `WpPluginController` CRUD
- Superadmin-UI: Plugin-Liste + Anlegen-Dialog
- Sidebar-Eintrag "WP Plugins"

### Phase 2 — Lizenz-System (2–3 Tage)
- `WpLicenseController` + Key-Generator
- DS24-Webhook erweitern (erkennt Plugin-Käufe via `wp_plugins.ds24_product_id`)
- Public API: `/validate`, `/activate`
- Mailjet-Template für Lizenz-Mail

### Phase 3 — Update- & Download-System (1–2 Tage)
- Versions-Upload via Superadmin (.zip-Upload)
- Lizenz-geschützter Download-Endpoint
- `/update-check` API

### Phase 4 — DigitalVault AI Plugin (2–3 Wochen)
- WordPress-Plugin als .zip:
  - Lizenz-Validierung (Client-Side)
  - Verschlüsselte API-Key-Speicherung
  - CPTs: Produkt, Lektion
  - Member-Bereich + Zugriffsschutz
  - KI Launch Wizard (Verkaufsseite + Dankeseite)
  - Cover-Generator (DALL-E)
  - DS24-Webhook für Kundenzugang

### Phase 5 — Launch (1 Woche)
- Verkaufsseite auf glulando.de/digitalvault-ai
- Early-Bird-Aktion (197€ Lifetime)
- Dokumentation (PDF + Video-Walkthrough)
- Onboarding-E-Mail-Sequenz

**Gesamt: ca. 4–6 Wochen bis zum ersten verkauften Plugin.**

---

## 9. Skalierung — Plugin #2, #3, …

Die Architektur ist von Anfang an für mehrere Plugins ausgelegt:
- `wp_plugins` Tabelle hält beliebig viele Plugins
- Eine Public-API für alle Plugins (`/api/v1/wp-plugin/*`)
- Ein DS24-Webhook erkennt automatisch welches Plugin gekauft wurde
- Plugin #2 erfordert nur:
  - Neuen Eintrag in `wp_plugins`
  - Neue .zip-Datei
  - DS24-Produkt anlegen + verknüpfen

→ **Glulando wird zur Plugin-Publishing-Plattform**.

---

## 10. Offene Entscheidungen

- [ ] Pluginname final (DigitalVault AI?)
- [ ] Early-Bird-Preis final festlegen (197€ Lifetime vorgeschlagen)
- [ ] Cover-Generator: nur DALL-E oder auch Stable Diffusion / Fal.ai?
- [ ] Gutenberg-only oder Classic Editor auch unterstützen?
- [ ] WooCommerce-Fallback für Agency-Plan?

---

## 11. Nächster Schritt

**Phase 1 starten:** DB-Migration + `WpPluginController` + Superadmin-UI für Plugin-Katalog.
Sobald die Plugin-Verwaltung im Superadmin steht, können wir Lizenzen anlegen
und das eigentliche WordPress-Plugin gegen die API entwickeln.
