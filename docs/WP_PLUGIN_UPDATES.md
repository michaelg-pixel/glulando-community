# WP-Plugin Updates & WordPress-Kompatibilität

**Stand: 06.08.2026** · Branch `glulando-lite`
Ergänzt `docs/WP_PLUGIN_LICENSING.md` (Lizenz-Logik dort).

---

## 1. Nativer Update-Mechanismus

Kunden sehen Updates jetzt unter **WordPress → Plugins → „Jetzt aktualisieren"**.
Kein manueller ZIP-Download mehr.

| Komponente | Datei |
|---|---|
| Server-Endpoint | `src/controllers/WpPluginUpdateController.php` |
| Route | `POST /api/v1/wp-plugin/update-check` |
| Client | `docs/wp-plugin-boilerplate/updater.php` |

### Ablauf
```
WP prüft Updates → POST /api/v1/wp-plugin/update-check
   { plugin_slug, installed_version, license_key, domain }
→ Server vergleicht mit wp_plugins.current_version
→ Antwort mit package-URL (nur bei gültiger Lizenz)
→ WP zeigt Update-Button, lädt ZIP über den lizenzgebundenen Download
```

### Sicherheitsregel
Bei **ungültiger oder abgelaufener Lizenz** meldet der Server bewusst
`update_available: false` — statt ein Update anzuzeigen, dessen Download
scheitert. Sonst läuft der Kunde in eine Endlosschleife aus Fehlversuchen.

Versionsinfo ist öffentlich (steht ohnehin im Changelog), die **Paket-URL
nicht**. Der ZIP-Download prüft die Lizenz zusätzlich selbst.

### Cache
Client-seitig 12 h Transient pro Plugin, 1 h Negativ-Cache bei Serverfehlern.
Nach jedem Update wird der Cache geleert (`upgrader_process_complete`).

---

## 2. Release-Workflow

`WpPluginReleaseService::release()` macht bereits:
1. `current_version` + `changelog` in `wp_plugins` schreiben
2. Push an alle aktiven Lizenz-Inhaber
3. Feed-Post im Q&A-Space

**Neu ab 06.08.2026:** Sobald Schritt 1 läuft, greift der Update-Checker
automatisch — die neue ZIP muss also **vor** dem Release hochgeladen sein
(`zip_path`). Ohne ZIP antwortet der Endpoint `reason: kein_paket` und
meldet kein Update.

---

## 3. WordPress-Kompatibilität

### Neue Spalten in `wp_plugins`

| Feld | Default | Bedeutung |
|---|---|---|
| `requires_wp` | `6.0` | Mindest-WordPress-Version |
| `tested_wp` | `6.8` | Getestet bis (Pflege-Aufgabe!) |
| `requires_php` | `7.4` | Mindest-PHP-Version |

Diese Werte gehen an WordPress und müssen mit den Headern im Plugin-Hauptfile
übereinstimmen:
```
 * Requires at least: 6.0
 * Tested up to:      6.8
 * Requires PHP:      7.4
```

### Was bei WP-Updates realistisch bricht

WordPress ist stark rückwärtskompatibel — der Core selbst bricht selten.
Die tatsächlichen Risiken, nach Häufigkeit:

1. **PHP-Versionssprung beim Hoster** — nicht WordPress, sondern PHP 8.x
   macht aus früheren Notices Fatal Errors. Größte reale Fehlerquelle.
2. **jQuery / veraltete JS-Abhängigkeiten** — WP entfernt schrittweise
   jQuery-Migrate. Betrifft Admin-UI von Plugins.
3. **Block-Editor / React-Versionen** — nur relevant, wenn ein Plugin
   eigene Blöcke registriert.
4. **Deprecated Hooks** — laufen meist noch Jahre mit Warnung weiter.

### Pflege-Routine pro WP-Major-Release (ca. 3×/Jahr)
- [ ] Ein Plugin auf einer Staging-Site gegen die neue WP-Version testen
- [ ] `tested_wp` in `wp_plugins` + Header hochziehen
- [ ] Bei PHP-Sprung: `requires_php` prüfen, Deprecation-Log durchsehen

**Wichtig:** `tested_wp` ist reine Deklaration. Ein veralteter Wert sperrt
nichts, sorgt aber für eine Kompatibilitätswarnung im WP-Backend.

### Boilerplate-Mindestanforderung
`license-check.php` v1.3.1 und `updater.php` v1.0 sind **PHP 7.0+**
kompatibel — bewusst konservativ, damit kein Kunden-Host ausfällt.

---

## 4. Einbindung im Plugin-Hauptfile

```php
require_once __DIR__ . '/includes/class-glulando-license-check.php';
require_once __DIR__ . '/includes/class-glulando-updater.php';

add_action('init', function () {
    Glulando_License_Check::register([
        'slug'      => 'memberpilot',
        'name'      => 'MemberPilot',
        'version'   => '1.0.0',
        'renew_url' => 'https://www.digistore24.com/product/700807',
    ]);
    Glulando_Plugin_Updater::register([
        'slug'        => 'memberpilot',
        'plugin_file' => __FILE__,
        'version'     => '1.0.0',
        'name'        => 'MemberPilot',
    ]);
});
register_deactivation_hook(__FILE__, ['Glulando_License_Check', 'on_deactivate']);
```

**Die Version muss an drei Stellen identisch sein:** Plugin-Header,
`register()`-Aufrufe und `wp_plugins.current_version` beim Release.

---

## 5. Offen

- `tested_wp` aktuell pauschal `6.8` für alle 44 Plugins — beim nächsten
  WP-Release einmal prüfen und hochziehen.
- Kein Admin-UI für `requires_wp` / `tested_wp` / `requires_php` —
  aktuell nur per SQL pflegbar.
