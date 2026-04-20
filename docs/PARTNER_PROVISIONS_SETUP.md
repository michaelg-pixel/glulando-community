# Partner-Provisions-Setup — Schritt-für-Schritt

**Stand: April 2026**

Das Plattform-Tracking ist fertig und permanent verankert. Damit Partner tatsächlich
**30 % Provision** auf jeden Kauf in der Community bekommen, sind noch 3 Dinge im
**Digistore24-Vendor-Account** zu erledigen. Einmalig pro Produkt.

---

## 1. Affiliate-Programm im Digistore-Produkt aktivieren

Für **jedes** Produkt, das über Community-Käufe verkauft werden soll
(Hauptkauf + alle 4 Upsells + Credit-Pakete):

1. Digistore24-Dashboard → **Produkte** → Produkt wählen
2. Tab **„Provisionen für Vermarkter"** (oder **„Affiliate-Programm"**)
3. **Aktivieren** → Provisionssatz auf **30 %** setzen
4. **Cookie-Haltbarkeit:** 365 Tage (oder länger, je nach Launch-Zyklus)
5. **Sparen / Aktivieren**

Wiederholen für:
- Hauptkauf — Glulando Starter
- Upsell 1 — Wissens-Datenbank
- Upsell 2 — KI-Verkaufsagent
- Upsell 3 — Unlimitierte Communities
- Upsell 4 — Auto-Upgrades Lifetime
- Alle Credit-Pakete

---

## 2. Checkout-Links in der Plattform nutzen den Helper

Ab sofort reichert `DigistoreCheckoutHelper::buildUrl()` alle Digistore-Links
automatisch mit dem Partner-Identifier an. Beispiel:

```php
// In Controllern / Services, wo Checkout-Links generiert werden
use Glulando\Helpers\DigistoreCheckoutHelper;

$checkoutUrl = DigistoreCheckoutHelper::buildUrl(
    $course->digistore_checkout_url,  // z.B. https://www.digistore24.com/product/12345
    $user->id,                         // User-ID (fuer referral-Lookup)
    "course_{$course->id}"            // Optional: custom-Parameter fuer IPN-Webhook
);

// Ergebnis (wenn User referral_digistore_id='fmd2039' hat):
// https://www.digistore24.com/product/12345?affiliate=fmd2039&custom=course_42
```

**Wichtig:** Der Helper arbeitet idempotent — vorhandene `?affiliate=`-Parameter
werden nicht überschrieben. Nicht-Digistore-URLs (Stripe etc.) werden unverändert
zurückgegeben.

---

## 3. IPN-Webhook funktioniert doppelt

Der Webhook `/api/v1/webhooks/digistore24/member` protokolliert ab v3.2:

1. **Primary:** URL-Parameter `?affiliate=fmd2039` (vom Checkout-Link)
2. **Fallback:** Email-Match gegen `users.referral_digistore_id` (falls URL-Param
   fehlt — z.B. weil User den Link manuell verändert hat)

Bei **Mismatch** (URL-Param ≠ gespeicherter Wert) wird `MISMATCH` geloggt —
das heißt, jemand hat über einen anderen Partner-Link gekauft als dem, mit
dem er sich registriert hat. Dann gewinnt der URL-Param (Digistore-Regel),
aber wir haben es auditiert.

---

## 4. Tests

### Test 1: Direkt-Link mit Affiliate-Param
```
https://www.digistore24.com/product/12345?affiliate=fmd2039
```
→ Kauf durchführen → Im Digistore-Vendor-Dashboard unter **„Provisionen"**
muss der Verkauf mit Affiliate `fmd2039` auftauchen.

### Test 2: Community-Kauf mit verankerter ID
1. `https://glulando.de/r/fmd2039` → Register → DOI bestätigen
2. Login → Community-Feature kaufen (der Button nutzt intern `DigistoreCheckoutHelper`)
3. Digistore-Kauf abschließen
4. Log prüfen:
   ```bash
   tail -50 /home/glulando/htdocs/glulando.de/storage/logs/php-error.log | grep Affiliate-Attribution
   ```
   Soll zeigen: `URL=fmd2039 Fallback=fmd2039` (kein Mismatch).

### Test 3: Log-Check im Digistore-Vendor-Backend
Digistore-Dashboard → **Vertriebsstatistik** → Filter nach Datum → Verkauf
muss dem Affiliate mit dem Promotion-Link zugeordnet sein.

---

## 5. Für Partner: Auszahlung

Partner erhalten ihre Provision **direkt von Digistore24** — nicht von uns.
Auszahlungs-Rhythmus und -Methode steuern sie in ihrem eigenen Digistore-Konto
unter **Einstellungen → Auszahlungen**.

Üblich: wöchentliche oder monatliche SEPA-Überweisung.

---

## 6. Troubleshooting

| Symptom | Ursache | Fix |
|---|---|---|
| `URL=- Fallback=fmd2039` im Log | User kaufte ohne `?affiliate=`-Param | Helper nicht überall integriert — prüfen welcher Button den Link generiert |
| `MISMATCH` im Log | User kaufte über einen anderen Partner-Link | Normal wenn Kunde vor Kauf einen neuen Link bekommen hat; Digistore-Regel gewinnt |
| Keine Provision im Digistore-Dashboard | Affiliate-Programm am Produkt deaktiviert | Siehe Schritt 1 oben |
| Partner fragt nach Provision, die fehlt | Cookie abgelaufen / Browser-Privacy | Cookie-Laufzeit im Digistore-Produkt erhöhen (365 Tage) |

---

## Zusammenfassung

- ✅ Plattform-seitig: `referral_digistore_id` permanent an jedem User verankert
- ✅ Plattform-seitig: `DigistoreCheckoutHelper` hängt `?affiliate=...` an alle Digistore-Checkout-URLs
- ✅ Plattform-seitig: IPN-Webhook loggt Attribution doppelt (URL + Email-Fallback)
- ⚠️ **Noch zu tun:** Schritt 1 (Affiliate-Programm in Digistore-Produkten aktivieren)
- ⚠️ **Noch zu tun:** `DigistoreCheckoutHelper::buildUrl()` an allen Stellen einsetzen, wo Checkout-Links für User generiert werden (siehe nächste Phase)
