# Glulando WP-Plugin Boilerplate

Wiederverwendbare Klasse für WordPress-Plugins, die über Glulando/DS24 verkauft werden.

## Was die Boilerplate macht

- **Settings-Seite** unter *Einstellungen → [Plugin] Lizenz* mit Lizenz-Key-Feld
- **Automatischer Check** beim Speichern + täglich via wp-cron
- **Admin-Notices** bei ungültiger/abgelaufener Lizenz
- **Soft-Fail** bei Netzwerk-Problemen (alter Status bleibt aktiv)
- **Domain-Tracking** server-seitig in `wp_plugin_licenses.domains`
- **Helper:** `Glulando_License_Check::is_valid()` für Feature-Gates

## Verwendung

### 1. Datei kopieren

```bash
cp docs/wp-plugin-boilerplate/license-check.php \
   wp-content/plugins/mein-plugin/includes/class-glulando-license-check.php
```

### 2. Konstanten anpassen (oben in der Klasse)

```php
const PLUGIN_SLUG    = 'mein-plugin-slug';   // muss zu wp_plugins.slug im Glulando-Dashboard passen
const PLUGIN_NAME    = 'Mein Plugin';
const PLUGIN_VERSION = '1.0.0';
```

### 3. Im Plugin-Hauptfile einbinden

```php
require_once __DIR__ . '/includes/class-glulando-license-check.php';
add_action('init', ['Glulando_License_Check', 'init']);
register_deactivation_hook(__FILE__, ['Glulando_License_Check', 'on_deactivate']);
```

### 4. Features hinter Lizenz sperren

```php
if (!Glulando_License_Check::is_valid()) {
    return; // oder Hinweis anzeigen
}
// Feature-Code hier
```

## Server-Endpoint

`POST https://glulando.de/api/v1/wp-plugin/verify`

**Request:**
```json
{
  "license_key": "GLPL-XXXX-XXXX-XXXX-XXXX",
  "domain": "kunde-site.de",
  "plugin_slug": "mein-plugin-slug",
  "plugin_version": "1.0.0"
}
```

**Response:**
```json
{
  "success": true,
  "data": {
    "valid": true,
    "status": "active",
    "max_domains": 1,
    "domains_used": 1,
    "expires_at": null,
    "plan": "standard",
    "plugin_slug": "mein-plugin-slug",
    "plugin_name": "Mein Plugin"
  }
}
```

## Status-Werte

| Status | Bedeutung |
|---|---|
| `active` | Lizenz gültig, Plugin freigeschaltet |
| `no_key` | Noch kein Key hinterlegt |
| `invalid` | Key unbekannt oder Plugin-Slug-Mismatch |
| `expired` | Ablaufdatum überschritten |
| `refunded` | Käufer hat Refund über DS24 erhalten |
| `suspended` | Manuell durch SuperAdmin deaktiviert |
| `domain_limit` | Lizenz auf max. X Domains limitiert |
| `error` | Server-Fehler (Soft-Fail, alter Status bleibt) |

## Checkliste für neue Plugins

- [ ] `PLUGIN_SLUG` matched `wp_plugins.slug` im Glulando-Dashboard
- [ ] DS24-Produkt-ID im Glulando-Plugin-Modal hinterlegt
- [ ] DS24 Thank-You-URL: `https://glulando.de/plugin/danke/{slug}`
- [ ] Plugin testet auf Staging mit Test-Lizenz-Key
- [ ] `is_valid()`-Check vor allen Premium-Features
