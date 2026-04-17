# Digistore24 einrichten

**Für Admins und Coaches:** So verkaufst du deine Kurse, Credit-Pakete und Learning Paths in deiner Glulando-Community automatisch über Digistore24.

Zeitaufwand: ca. 15 Minuten pro Produkt.

---

## 1. Zugangsdaten in Glulando eintragen

Gehe in deiner Admin-Oberfläche auf **`/admin/settings`** → Tab **💳 Payment** → Block **🛒 Digistore24**.

Dort trägst du drei Felder ein:

| Feld | Wert | Wo bekommst du das her? |
|---|---|---|
| **Vendor-ID** | z.B. `fmd2039` | Digistore24 → *Einstellungen → Kontozugriff* (oben rechts neben deinem Namen) |
| **API-Key** | z.B. `RjUExNJ...` | Digistore24 → *Einstellungen → API & Schnittstellen → API-Key* |
| **IPN-Passwort** | Zufällige Passphrase, mindestens 20 Zeichen | **Setzt du selbst** — muss auf beiden Seiten identisch sein (siehe Schritt 2) |

Nach dem Speichern werden die Daten verschlüsselt in der Datenbank abgelegt. Du siehst danach nur noch Sternchen (`••••••••`) — das ist korrekt.

**Tipp für die IPN-Passphrase:** Generiere eine zufällige mit einem Password-Manager oder im Terminal:
```bash
openssl rand -hex 24
```

---

## 2. Webhook-URL bei Digistore24 eintragen

Die Webhook-URL ist für jede Community individuell — sie enthält deine Subdomain.

**Deine Webhook-URL:**
```
https://DEINE-SUBDOMAIN.glulando.de/webhooks/digistore24
```

Beispiele:
- `https://lars-fitness.glulando.de/webhooks/digistore24`
- `https://coach-mueller.glulando.de/webhooks/digistore24`
- `https://community.glulando.de/webhooks/digistore24`  *(Glulando Insider)*

### So trägst du die URL bei Digistore24 ein

1. Login bei [digistore24.com](https://www.digistore24.com) als **Vendor**
2. Gehe zu *Einstellungen → Integrationen (IPN) konfigurieren*
3. Klicke *Anbindung hinzufügen → Webhook*
4. Fülle aus:

| Feld | Wert |
|---|---|
| **Name** | `Glulando` (frei wählbar) |
| **Für Produkte** | Alle (oder nur die, die du über Glulando verkaufst) |
| **Für Add-ons** | Ja |
| **Sende Benachrichtigungen bei** | ✅ Kunden-Bestellungen |
| **Für Bestell-Ereignisse** | ✅ Zahlung, Rückgabe, Rücklastschrift, Ausgefallene Abozahlung, Abo/Ratenzahlung gekündigt, Abo/Ratenzahlung wieder aufgenommen, Bezahlte Zeit zu Ende |
| **Webhook-URL** | *Deine URL (siehe oben)* |
| **Auch für Folge-Zahlungen** | Nein (Standard) |
| **Erfolgsprüfung** | *per HTTP-Code: Erwartet wird 2xx (Standard)* |
| **IPN-Timing** | *Verzögert — ohne dass der User warten muss* |
| **Aktiv** | Ja |
| **E-Mail bei Fehlern** | *Deine E-Mail-Adresse* |

5. *Speichern* → *Verbindung testen*. Wenn der Test grün ist: fertig.

### IPN-Passphrase auch bei Digistore24 eintragen

Die gleiche Passphrase, die du in Schritt 1 in Glulando gespeichert hast, musst du auch in Digistore24 eintragen — sonst schlägt die Signatur-Prüfung fehl.

1. Digistore24 → *Einstellungen → Integrationen (IPN) konfigurieren → Einstellungen* (nicht im Webhook-Edit, sondern eine Ebene höher im IPN-Menü)
2. Feld **IPN-Passphrase**: Trage hier die gleiche Passphrase ein wie in Glulando
3. Speichern

---

## 3. Produkt anlegen und mit Glulando verknüpfen

Je nachdem, was du verkaufst, läuft das Mapping unterschiedlich. Drei häufige Fälle:

### A) Kurs verkaufen

1. **In Digistore24:** Produkt anlegen (Name, Preis, Beschreibung), Produkt-ID merken — z.B. `552987`
2. **In Glulando Admin:** *Kurse → Kurs auswählen → Einstellungen → Digistore-Produkt-ID*: Trage `552987` ein
3. **In Digistore24 Produkt-Editor:** Im Bereich *Danach-Seite → Custom Parameter*: Setze `custom` auf `course_{kurs-id}` (z.B. `course_42`)

Wenn ein Kunde kauft:
- Digistore sendet IPN an deine Webhook-URL
- Glulando legt (falls neu) automatisch einen Member-Account an
- Zugang zum Kurs wird freigeschaltet
- Der Member bekommt eine E-Mail mit Login-Daten

### B) Credit-Paket verkaufen (für Member-Features wie KI-Chat)

1. **In Digistore24:** Produkt anlegen, Produkt-ID merken
2. **In Glulando Admin:** *Einstellungen → Credits → Pakete → Paket bearbeiten*: Trage die Digistore-Produkt-ID ein
3. **Kein Custom-Parameter nötig** — Mapping läuft rein über die Produkt-ID

### C) Learning Path verkaufen

1. **In Digistore24:** Produkt anlegen
2. **In Digistore24 Produkt-Editor:** *custom* = `lp_{learning-path-id}` (z.B. `lp_7`)

### D) Generisches Produkt-Mapping (Zugangslevel)

Alternativ kannst du in der Payment-UI unter *🛒 Digistore24 → 📦 Produkt-Mappings → + Produkt* eine Digistore-Produkt-ID einem Zugangslevel (Free/Member/Premium) zuordnen. Das ist sinnvoll, wenn ein Produkt nicht direkt einen Kurs freischaltet, sondern den Member generell auf Premium hochstuft.

---

## 4. Testen

Digistore24 bietet einen Test-Modus:

1. *Produkt-Editor → Einstellungen → Test-Modus aktivieren*
2. Test-Kauf durchführen (1 €-Testkauf oder Gratis-Gutschein)
3. In Glulando prüfen: Wurde der Member angelegt? Wurde der Kurs-Zugang freigeschaltet?
4. Log-Check: Das IPN-Log findest du unter *Admin → Settings → Payment → 🛒 Digistore24* (ganz unten werden die letzten 10 IPN-Events angezeigt)

**Häufige Fehler:**
- `403 Ungueltige Signatur` → IPN-Passphrase auf beiden Seiten identisch? Keine Leerzeichen am Ende? Wirklich gespeichert in Glulando (Payment-Tab checken)?
- `400 Tenant nicht erkannt` → Webhook-URL falsch, Subdomain passt nicht
- Member wurde nicht angelegt → Produkt-ID-Mapping fehlt oder Produkt nicht `status='published'`

---

## 5. Auf Produktion schalten

Sobald der Test durchgelaufen ist:

1. **Test-Modus aus** im Digistore24-Produkt-Editor
2. **Webhook aktiv** lassen
3. **Bestell-Link** (aus Digistore24) in deine Verkaufsseite / Landing Page / E-Mail einbauen
4. Optional: **Affiliate-Link** generieren und an deine Partner verteilen

---

## Für SuperAdmins (Plattform-Verkäufe)

Wenn du *Glulando selbst* als Plattform verkaufst (Lifetime-Deals, B2B-Abos an Coaches), brauchst du einen **zweiten Webhook** mit anderer URL und anderem Controller:

```
https://glulando.de/api/v1/webhooks/digistore24
```

Dieser läuft über den `BillingController` und legt bei jedem Kauf automatisch Tenant + Admin-User + WebApp an. Konfiguriere dazu separat:

- Produkt-IDs in `platform_settings`: `digistore_product_starter_lifetime`, `digistore_product_professional_lifetime`, `digistore_product_enterprise_lifetime` (und die Monthly-Varianten)
- IPN-Passphrase in ENV (`DIGISTORE_IPN_PASSWORD` in `.env`)

---

## FAQ

**Kann ich mehrere Produkte mit einem Webhook verbinden?**
Ja. Ein Webhook pro Community reicht — Digistore sendet für alle Produkte an dieselbe URL. Das Mapping passiert in Glulando über die Produkt-ID.

**Was passiert bei Refund / Rückgabe?**
Der Kurs-Zugang wird automatisch entzogen, bei Credit-Paketen werden die Credits abgezogen.

**Kann ich Abos verkaufen?**
Ja. Digistore sendet bei jeder Zahlung einen `subscription_payment`-Event. Glulando verlängert den Zugang entsprechend.

**Muss ich für jeden Affiliate einen eigenen Webhook einrichten?**
Nein. Affiliate-Tracking läuft automatisch über den `affiliate`-Parameter, den Digistore mit dem Webhook mitschickt.

**Wie schütze ich meine Webhook-URL vor Missbrauch?**
Über die IPN-Passphrase (siehe Schritte 1 und 2). Ohne gültige SHA1-Signatur wird jede Anfrage mit `403` abgewiesen.

**Wo sehe ich die IPN-Events, die reinkommen?**
In der Payment-UI unter *Admin → Settings → Payment → 🛒 Digistore24* — unten findest du das IPN-Log mit den letzten 10 Events.

---

*Fragen? support@glulando.de*
