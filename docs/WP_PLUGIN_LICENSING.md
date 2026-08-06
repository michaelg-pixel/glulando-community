# WP-Plugin-Lizenzierung — Single Source of Truth

**Stand: 06.08.2026** · Branch `glulando-lite`

> Diese Datei ersetzt alle Aussagen in älteren lokalen Notizen
> (z. B. `GLULANDO-PLUGIN-ROADMAP.md`, Stand 11.06.). Die dort behauptete
> „fehlende Abo-Verlängerung" ist **seit 06.08.2026 implementiert**.
> Bei Widersprüchen gilt diese Datei.

---

## Modell

**Jahreslizenz, kein Abo.** Kein Rebill, keine Subscription bei DS24 nötig.

| Ereignis | Wirkung |
|---|---|
| Kauf über DS24 | Lizenz `active`, `expires_at = purchased_at + 12 Monate` |
| 12 Monate um | Status wird `expired` → Plugin sperrt sich selbst |
| Kunde kauft dasselbe Produkt erneut | **Bestehender Key** wird um 12 Monate verlängert + reaktiviert |
| Refund | Status `refunded` → dauerhaft gesperrt, keine Verlängerung möglich |
| Trial (7 Tage) | `plan = 'trial'`, von Verlängerung ausgeschlossen |

**Wichtig:** Bei der Verlängerung entsteht **kein neuer Lizenz-Key**. Der Kunde
muss in WordPress nichts ändern — nur einmal „Jetzt erneut prüfen" klicken
(oder max. 24 h auf den wp-cron-Check warten).

---

## Server-Komponenten

| Datei | Rolle |
|---|---|
| `src/services/WpPluginRenewalService.php` | Verlängerung, Laufzeit-Garantie, Ablauf-Cron-Helper |
| `src/services/WpPluginPaymentService.php` | DS24-IPN-Delegate: **erst Renewal, dann Create** |
| `src/services/WpPluginLicenseService.php` | Erstkauf, Bundle, Trial, Mails |
| `src/controllers/WpPluginLicenseController.php` | `POST /api/v1/wp-plugin/verify` |

### Ablauf im IPN
```
DS24 IPN → WpPluginPaymentService::activateFromDs24()
  1. Plugin über ds24_product_id finden
  2. tryRenew()  → bestehende Lizenz(en) vorhanden? → +12 Monate, fertig
  3. sonst createLicense() → neuer Key
  4. ensureTermByOrder() → garantiert expires_at (Einzelkauf + Bundle)
```

### Bundle-Regel
Ein Bundle wird **nur dann** verlängert, wenn der Käufer bereits eine Lizenz
für **jedes** enthaltene Plugin besitzt. Fehlt auch nur eine, läuft der
reguläre Kauf-Pfad, damit die fehlenden Item-Lizenzen entstehen.

### Idempotenz
- Gleiche `order_id` verlängert nie zweimal (`last_renewal_order_id`).
- IPN-Retry des Erstkaufs wird als `initial_order` erkannt → kein Renewal.

---

## DB-Felder (`wp_plugin_licenses`)

| Feld | Bedeutung |
|---|---|
| `expires_at` | Ablauf der Jahreslizenz (NULL nur bei Altbestand/Sonderfall) |
| `renewed_at` | Zeitpunkt der letzten Verlängerung |
| `renewal_count` | Anzahl Verlängerungen |
| `last_renewal_order_id` | DS24-Order der letzten Verlängerung (Idempotenz) |

Index: `idx_plugin_email (plugin_id, customer_email)` — Lookup für Renewal.

**Backfill 06.08.2026:** 17 Bestandslizenzen ohne `expires_at` bekamen
`purchased_at + 12 Monate` (alle Käufe ab Juni 2026 → Ablauf ab Juni 2027).

---

## Client-Seite (`docs/wp-plugin-boilerplate/license-check.php`, v1.2)

- Speichert `expires_at` lokal (`glulando_license_expires`).
- `is_valid()` prüft **Status + Domain-Pin + lokales Ablaufdatum**
  (48 h Kulanz gegen Zeitzonen-/Uhr-Abweichung).
  → Ein geblockter Verify-Server verlängert die Nutzung **nicht** unbegrenzt.
- Bei `expired`: Admin-Notice + Einstellungsseite zeigen
  **„Jetzt verlängern →"** auf `RENEW_URL` (DS24-Checkout, pro Plugin setzen).
- Pflicht-Konstanten pro Plugin: `PLUGIN_SLUG`, `PLUGIN_NAME`,
  `PLUGIN_VERSION`, **`RENEW_URL`**.

---

## Statuswerte

`pending` · `active` · `suspended` · `expired` · `refunded`

Der Verify-Endpoint setzt `expired` **lazy**: Läuft eine Lizenz ab und pingt
die Site erneut, wird der Status beim Check korrigiert.

---

## Offen / optional

- `WpPluginRenewalService::expireDueLicenses()` ist gebaut, aber **noch in
  keinem Cron registriert**. Nur kosmetisch für die Admin-Übersicht — die
  funktionale Sperre läuft über den Verify-Endpoint und die lokale Prüfung.
- Erinnerungs-Mails vor Ablauf (T-14 / T-3) noch nicht gebaut.
- `RENEW_URL` muss in jedem ausgelieferten Plugin gesetzt werden, sonst
  Fallback auf `glulando.de/plugin/{slug}`.
