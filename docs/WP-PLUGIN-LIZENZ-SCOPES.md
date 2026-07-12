# WP-Plugin Lizenz-Scopes - "Ein Key fuer alles"

**Stand:** 12.07.2026 | **Controller:** `WpPluginLicenseController` v1.4

---

## Problem

35+ Pilot-Plugins. Ein Kunde, der mehrere kauft, haette bisher mehrere Lizenz-Keys
verwalten muessen - einen pro Plugin. Bei einem Suite-Abo waeren das 35 Keys.
Unzumutbar fuer den Kunden, Support-Hoelle fuer uns.

## Loesung

Die Lizenz weiss selbst, welche Plugins sie abdeckt. Ein einziger Key kann alles
freischalten. Gesteuert ueber `wp_plugin_licenses.scope`.

---

## Die drei Scopes

| Scope | Deckt ab | Neues Plugin automatisch dabei? |
|---|---|---|
| `single` | Nur `plugin_id` | - |
| `all` | **Alle Plugins** | **Ja** |
| `bundle` | Nur IDs in `scope_plugin_ids` | Nein (bewusst) |

**`all` ist der Kern.** Ein Suite-Kunde bekommt jedes kuenftige Plugin
automatisch - ohne dass irgendwer eine DB-Zeile anfassen muss. Das ist der
staerkste Grund, ein Jahresabo abzuschliessen statt Einzelkaeufe zu taetigen.

`bundle` ist fuer feste Pakete, die bewusst NICHT mitwachsen sollen
(z.B. ein "Affiliate-Paket" mit genau 5 Plugins zum Festpreis).

---

## Steuerung ueber das DS24-Produkt

Der Scope wird NICHT pro Lizenz gepflegt, sondern kommt aus `wp_plugins.plans`
des **gekauften Produkts**. Beim IPN liest `resolveScope()` das aus und schreibt
den Scope in die neue Lizenz.

### Suite (alles, auch kuenftiges)
```json
{"scope": "all", "max_domains": 3, "default_plan": "pro"}
```

### Festes Bundle
```json
{"scope": "bundle", "plugin_ids": [23, 24, 25], "max_domains": 1}
```

### Einzelprodukt
```json
null
```
Kein `plans`-JSON noetig - `single` ist der Default.

**Fail-safe:** `scope=bundle` ohne `plugin_ids` faellt automatisch auf `single`
zurueck (statt eine tote Lizenz zu erzeugen) und loggt eine WARN.

---

## Der zentrale Gate

```php
private function licenseCoversPlugin(object $lic, int $pluginId): bool
```

**Das ist die EINZIGE Stelle, an der ueber Zugriff entschieden wird.**
`verify()`, `checkUpdate()` und `download()` rufen ausschliesslich hier an.
Kein Sonderweg, kein Bypass. Wer den Gate aendert, aendert das Verhalten
aller drei Endpoints konsistent.

Wichtig: `verify()` loest das Plugin ueber den **Slug** aus dem Request auf -
nicht mehr ueber `lic.plugin_id`. Das war die Voraussetzung dafuer, dass ein
Key ueberhaupt mehrere Plugins bedienen kann.

---

## Was das Plugin (WP-Seite) bekommt

`verify()` liefert jetzt zusaetzlich:

```json
{
  "data": {
    "valid": true,
    "status": "active",
    "plan": "pro",
    "scope": "all",
    "expires_at": "2027-07-12 13:40:00",
    "expires_ts": 1815500400,
    "cancelled": false
  }
}
```

- `scope` - kann im Plugin-Backend angezeigt werden ("Pilot Suite - alle Plugins")
- `expires_ts` - harter Timestamp. Das Plugin kann lokal enforcen, auch ohne
  Netzverbindung. Verhindert Firewall-Bypass.
- `cancelled` - Kunde hat gekuendigt, Zugang laeuft aber noch bis `expires_at`.
  Gute Stelle fuer eine dezente Reaktivierungs-Notice.

---

## Pilot Suite in der DB

| Feld | Wert |
|---|---|
| `id` | 42 |
| `slug` | `pilot-suite` |
| `name` | Pilot Suite |
| `is_bundle` | 1 |
| `plans` | `{"scope":"all","max_domains":3,"default_plan":"pro"}` |
| `ds24_product_id` | **noch offen** |
| `status` | beta |

**Offen:** DS24-Produkt "Pilot Suite" anlegen, Produkt-ID in `ds24_product_id`
eintragen, dann `status='active'`.

---

## Migration / Abwaertskompatibilitaet

Bestehende Lizenzen haben `scope='single'` (Spalten-Default). Sie verhalten sich
exakt wie vorher. **Keine Datenmigration noetig.**

`plugin_id` ist jetzt `NULL`-faehig, weil eine `all`-Lizenz an keinem einzelnen
Plugin haengt. In der Praxis setzen wir sie trotzdem auf die Bundle-Zeile (42),
damit die Herkunft nachvollziehbar bleibt - die Zugriffsentscheidung faellt aber
ausschliesslich ueber `scope`.

---

## Schema-Aenderungen (bereits ausgefuehrt)

```sql
ALTER TABLE wp_plugin_licenses
  ADD COLUMN scope ENUM('single','bundle','all') NOT NULL DEFAULT 'single' AFTER plugin_id,
  ADD COLUMN scope_plugin_ids JSON NULL DEFAULT NULL AFTER scope,
  ADD COLUMN cancelled_at DATETIME NULL DEFAULT NULL AFTER activated_at,
  MODIFY COLUMN plugin_id INT NULL DEFAULT NULL;
```

---

## Preis-Logik (Empfehlung)

| Produkt | Preis/Jahr | Scope |
|---|---|---|
| Einzel-Plugin | 69 EUR | `single` |
| Pilot Suite | 299 EUR | `all` |

Ab dem 5. Plugin lohnt sich die Suite. Der eigentliche Hebel ist aber nicht der
Rabatt, sondern das Versprechen: **jedes neue Plugin ist schon bezahlt.** Das
macht aus einem Einmalkauf ein Abo, das der Kunde nicht kuendigen will.
