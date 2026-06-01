# Digistore24 einrichten

**Für Admins und Coaches:** So verkaufst du deine Kurse, Credit-Pakete, Learning Paths und Upsells in deiner Glulando-Community automatisch über Digistore24.

Zeitaufwand: ca. 15 Minuten für den einmaligen Setup + 2 Minuten pro neuem Produkt.

---

## 1. Zugangsdaten in Glulando eintragen

Gehe in deiner Admin-Oberfläche auf **`/admin/settings`** → Tab **💳 Payment** → Block **🛒 Digistore24**.

Dort trägst du drei Felder ein:

| Feld | Wert | Wo bekommst du das her? |
|---|---|---|
| **Vendor-ID** | z.B. `fmd2039` | Digistore24 → *Einstellungen → Kontozugriff* (oben rechts neben deinem Namen) |
| **API-Key** | z.B. `RjUExNJ...` | Digistore24 → *Einstellungen → API & Schnittstellen → API-Key* (falls nicht sichtbar: *Einstellungen → Kontozugriff → API-Key*) |
| **IPN-Passwort** | Zufällige Passphrase, mindestens 20 Zeichen | **Setzt du selbst** — siehe Schritt 2 |

Nach dem Speichern werden die Daten verschlüsselt in der Datenbank abgelegt. Du siehst danach nur noch Sternchen (`••••••••`) — das ist korrekt.

---

## 2. IPN-Passwort festlegen

Das IPN-Passwort ist **ein globales Passwort** in deinem Digistore-Konto. Es gilt für alle IPN-Anbindungen gleichzeitig — du setzt es nur einmal.

### In Digistore24

1. Login bei [digistore24.com](https://www.digistore24.com) als **Vendor**
2. Linke Sidebar: **Einstellungen → Kontozugriff** (nicht *Integrationen (IPN) konfigurieren* — eine Ebene anders)
3. Feld **IPN-Passwort** → Trag deine selbst gewählte Passphrase ein
4. Speichern

**Tipp:** Generiere eine zufällige Passphrase. Terminal:
```bash
openssl rand -hex 24
```

Oder via Password-Manager. **Nicht** einen Geburtstag oder ähnliches — das ist der Secret, mit dem Digistore deine Webhooks signiert.

### In Glulando

Gehe zurück zu **`/admin/settings` → Payment-Tab → 🛒 Digistore24 → Feld IPN-Passwort** → **exakt dieselbe Passphrase** eintragen → *Digistore speichern*.

> ⚠️ Wichtig: Die Passphrase muss **zeichengenau identisch** sein. Kein Leerzeichen am Ende, keine Groß-/Klein-Unterschiede. Sonst schlägt die Signaturprüfung fehl und du bekommst `403 Ungueltige Signatur` beim Webhook-Test.

---

## 3. Webhook-URL bei Digistore24 eintragen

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

1. Digistore24 → *Einstellungen → Integrationen (IPN) konfigurieren*
2. Klicke *Anbindung hinzufügen → Webhook*
3. Fülle aus:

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
| **IPN-Timing** | *Eilig — sofort senden* ⚠️ siehe Hinweis unten |
| **Aktiv** | Ja |
| **E-Mail bei Fehlern** | *Deine E-Mail-Adresse* |

4. *Speichern* → *Verbindung testen*. Wenn der Test grün ist: fertig.

> 💡 Bei grünem Test wird eine Dummy-Anfrage an Glulando geschickt. Signatur wird geprüft — wenn dein IPN-Passwort in beiden Systemen identisch ist, bekommst du `HTTP 200 OK` zurück.

> ⚡ **Warum IPN-Timing „Eilig / sofort"?** Bei Kurs-Käufen leitet Digistore den Käufer direkt nach dem Kauf auf deine Thank-You-URL (Schritt 5A) weiter. Damit der Käufer dort **sofort** seinen Zugang bekommt (Auto-Login direkt in den Kurs), muss der IPN-Webhook **vor** dem Browser-Redirect bei Glulando ankommen — also auf „Eilig/sofort" stehen. Bei „Verzögert" kann der Käufer die Seite öffnen, bevor sein Konto angelegt ist; er sieht dann zunächst nur den Login-Hinweis und kommt erst über den Link aus der Zugangs-Mail rein. Funktioniert beides, aber „Eilig" ist der reibungslose Weg.

---

## 4. Produkte aus Digistore laden & verknüpfen

Statt Produkt-IDs händisch zu kopieren, kannst du deine Digistore-Produkte jetzt direkt in der UI laden:

1. Gehe zu `/admin/settings` → Payment-Tab
2. Scroll ganz runter zum Block **📥 Deine Digistore-Produkte**
3. Klick **📥 Produkte laden**
4. Liste zeigt alle deine Vendor-Produkte mit Name, Produkt-ID, Preis und Abo-Status
5. Pro Produkt:
   - **📋** Kopiert die Produkt-ID (zum Einfügen in Kurs-Editor etc.)
   - **+ Verknüpfen** öffnet Modal: Label + Zugangslevel (Free/Member/Premium) wählen → erstellt automatisches Mapping
6. Bereits verknüpfte Produkte sind mit grünem **✅ verknüpft**-Badge markiert

---

## 5. Produkt-Mapping-Typen

Je nachdem, was du verkaufst, läuft die Verknüpfung unterschiedlich. Fünf Fälle:

### A) Kurs direkt verkaufen

1. **In Digistore24:** Produkt anlegen, Produkt-ID merken — z.B. `552987`
2. **In Glulando:** *Kurse → Kurs auswählen → Einstellungen → Digistore-Produkt-ID*: Trage `552987` ein
3. **In Digistore24 Produkt-Editor:** *Danach-Seite → Custom Parameter*: `custom` = `course_{kurs-id}` (z.B. `course_42`)
4. **Thank-You-URL (Danke-Seite) hinterlegen** — so kommt der Käufer direkt in den Kurs:
   - Glulando erzeugt im Kurs-Editor automatisch die passende URL:
     ```
     https://DEINE-SUBDOMAIN.glulando.de/kurs/danke/{kurs-slug}
     ```
     (im Kurs-Editor sichtbar als **🔗 DS24 Thank-You-URL** mit Kopieren-Button)
   - Diese URL in Digistore24 unter *Produkt-Editor → Danke-Seite → eigene URL* eintragen.
   - **Empfohlen:** die Digistore-Order-ID anhängen, damit der Direkt-Login auch ohne Wartezeit klappt:
     ```
     https://DEINE-SUBDOMAIN.glulando.de/kurs/danke/{kurs-slug}?order_id={orderid}
     ```
     `{orderid}` ist ein Digistore-Platzhalter, den Digistore beim Redirect automatisch ersetzt.

> 🔐 **Was der Käufer auf der Danke-Seite sieht:** Beim ersten Zugang bestätigt er einmalig kurz die **Einwilligungen** (AGB, Datenschutz, KI-Hinweis = Pflicht; Newsletter + Push = optional) — DSGVO-konform mit Nachweis (IP, Zeit, Version). Danach geht es per Auto-Login direkt in den Kurs und die Community. Kein separater Registrierungs-Schritt nötig — das Konto wurde durch den Kauf bereits angelegt. Zusätzlich erhält der Käufer eine **Zugangs-Mail** mit einem Direkt-Link (gültig 7 Tage) als Backup, falls er die Danke-Seite schließt.

### B) Credit-Paket verkaufen

1. **In Digistore24:** Produkt anlegen, Produkt-ID merken
2. **In Glulando:** *Einstellungen → Credits → Pakete → Paket bearbeiten*: Trage die Digistore-Produkt-ID ein
3. Kein Custom-Parameter nötig — Mapping läuft rein über die Produkt-ID

### C) Learning Path verkaufen

1. **In Digistore24:** Produkt anlegen
2. **In Digistore24 Produkt-Editor:** *custom* = `lp_{learning-path-id}` (z.B. `lp_7`)

### D) Booking-Checkout verkaufen

1. **In Glulando:** Booking-Slot anlegen
2. **In Digistore24 Produkt-Editor:** *custom* = `booking_{booking-id}`

### E) Generisches Mapping (Zugangslevel)

Alternativ — in `/admin/settings` → Payment → **📥 Deine Digistore-Produkte** → *+ Verknüpfen* → Zugangslevel wählen (Free/Member/Premium). Sinnvoll, wenn ein Produkt nicht direkt einen Kurs freischaltet, sondern den Member generell hochstuft.

---

## 6. Upsells & Downsells

Upsells funktionieren **automatisch**. Digistore24 sendet für jedes Produkt im Warenkorb einen eigenen Webhook — Main-Produkt + jeden Upsell + jeden Downsell:

```
Warenkorb: [Main-Kurs 100 EUR] + [Upsell: Premium-Addon 49 EUR] + [Upsell: Coaching 297 EUR]

→ Digistore sendet 3 Webhooks:
  1. IPN: product_id=MAIN → Glulando schaltet Haupt-Kurs frei
  2. IPN: product_id=UPSELL_1 → Glulando schaltet Premium-Addon frei
  3. IPN: product_id=UPSELL_2 → Glulando schaltet Coaching frei
```

### Was du tun musst

Damit ein Upsell-Produkt beim Käufer freigeschaltet wird, muss es in Glulando genauso gemappt sein wie ein Hauptprodukt (siehe Schritt 5). Drei Wege:

1. **Kurs als Upsell:** Upsell-Produkt in Digistore anlegen → Produkt-ID im Kurs eintragen → Custom-Parameter `course_{id}` setzen
2. **Credits als Upsell:** Credit-Paket → Produkt-ID eintragen
3. **Zugangslevel-Upgrade als Upsell:** Generisches Mapping → Premium-Level

### Upsell-Konfiguration bei Digistore

Digistore-seitig musst du Upsells im Produkt-Editor einrichten: *Produkt → Upsell-Formular → Upsell-Produkt auswählen*. Das ist eine reine Digistore-Einstellung — Glulando muss darüber nichts wissen.

### Technischer Hinweis

Glulando dedupliziert Webhooks per `event:order_id:product_id`. Das bedeutet:

- ✅ Main + Upsell mit **gleicher** `order_id` aber unterschiedlichen `product_id` → beide werden verarbeitet
- ✅ Digistore-Retries (gleicher Event + gleiche IDs) → sauber geblockt
- ✅ Jeder Upsell wird als separater Kauf in der Audit-Log mit `upsell: true` markiert

---

## 7. Testen

Digistore24 bietet einen Test-Modus:

1. *Produkt-Editor → Einstellungen → Test-Modus aktivieren*
2. Test-Kauf durchführen (1 €-Testkauf oder Gratis-Gutschein)
3. In Glulando prüfen:
   - Wurde der Member angelegt? → `/admin/members`
   - Wurde der Kurs-Zugang freigeschaltet? → Member-Detail → Kurse
   - IPN-Log: `/admin/settings` → Payment-Tab → 🛒 Digistore24 → unten die letzten 10 IPN-Events

**Häufige Fehler:**

| Fehler | Ursache | Lösung |
|---|---|---|
| `403 Ungueltige Signatur` | IPN-Passwort stimmt nicht überein | Passwort in Glulando *und* in Digistore neu setzen, achte auf Leerzeichen |
| `400 Tenant nicht erkannt` | Webhook-URL falsch, Subdomain passt nicht | URL-Pfad prüfen, muss mit deiner Subdomain beginnen |
| Member wird nicht angelegt | Produkt-ID-Mapping fehlt | Schritt 4 oder 5 noch nicht ausgeführt |
| Upsell wird nicht freigeschaltet | Upsell-Produkt nicht gemappt | Auch für Upsells musst du das Mapping machen |
| Käufer landet auf Danke-Seite, aber sieht nur „Login" statt Auto-Login | IPN kam noch nicht an (IPN-Timing auf „Verzögert") | IPN-Timing auf **„Eilig/sofort"** stellen (Schritt 3). Notfalls nutzt der Käufer den Direkt-Link aus der Zugangs-Mail. |

---

## 8. Auf Produktion schalten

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

Dieser läuft über den `BillingController` und legt bei jedem Kauf automatisch Tenant + Admin-User + WebApp an. Separate Konfiguration nötig:

- Produkt-IDs in `platform_settings`: `digistore_product_starter_lifetime`, `digistore_product_professional_lifetime`, `digistore_product_enterprise_lifetime` (und die Monthly-Varianten)
- IPN-Passphrase in ENV (`DIGISTORE_IPN_PASSWORD` in `.env` — das gleiche Passwort wie in Digistore24)

Du kannst **dasselbe IPN-Passwort für beide Webhooks** verwenden — das ist empfohlen und reduziert Verwaltungsaufwand.

---

## FAQ

**Muss ich für jeden Kurs einen eigenen Webhook anlegen?**
Nein. Ein Webhook pro Community reicht. Digistore sendet für alle Produkte an dieselbe URL. Das Mapping passiert in Glulando über die Produkt-ID.

**Wie kommt der Käufer nach dem Kauf in den Kurs / die Community?**
Über die Thank-You-URL (Schritt 5A). Der Kauf legt das Konto automatisch an (per IPN), auf der Danke-Seite bestätigt der Käufer einmalig die Einwilligungen (AGB/Datenschutz/KI Pflicht, Newsletter/Push optional) und wird dann per Auto-Login direkt in den Kurs und als Community-Mitglied weitergeleitet. Ein separater Registrierungs-Schritt entfällt. Als Backup bekommt er zusätzlich eine Zugangs-Mail mit Direkt-Link (7 Tage gültig).

**Was passiert bei Refund / Rückgabe?**
Der Kurs-Zugang wird automatisch entzogen, bei Credit-Paketen werden die Credits abgezogen. Funktioniert auch für Upsells (einzeln pro Produkt-ID).

**Kann ich Abos verkaufen?**
Ja. Digistore sendet bei jeder Zahlung einen `subscription_payment`-Event. Glulando verlängert den Zugang entsprechend. Bei Kündigung (`subscription_cancelled`) passiert nichts automatisch — du kannst in einem Folge-Release eine Grace-Period konfigurieren.

**Muss ich für jeden Affiliate einen eigenen Webhook einrichten?**
Nein. Affiliate-Tracking läuft automatisch über den `affiliate`-Parameter, den Digistore mit dem Webhook mitschickt.

**Wie schütze ich meine Webhook-URL vor Missbrauch?**
Über die IPN-Passphrase (Schritt 2). Ohne gültige SHA1-Signatur wird jede Anfrage mit `403` abgewiesen.

**Wo sehe ich die IPN-Events, die reinkommen?**
`/admin/settings` → Payment-Tab → 🛒 Digistore24 → unten im Block siehst du die letzten 10 IPN-Events mit Timestamp und Event-Typ.

**Wie teste ich ohne Echtgeld?**
Digistore-Produkt in den Test-Modus setzen, dann mit einem 0-Euro-Gutschein oder 1-€-Test-Kauf. Der Webhook wird identisch wie bei Live-Käufen ausgeführt.

**Funktioniert auch Digistore's "Payment Plan" (Ratenzahlung)?**
Ja. Jede Rate triggert einen `subscription_payment`-Event. Glulando hält den Zugang aufrecht, solange Zahlungen eingehen.

**Was passiert wenn eine Rate ausfällt?**
Digistore sendet einen `payment_missed`-Event (in der aktuellen Implementierung: als `subscription_cancelled` behandelt falls nach X Retries keine Zahlung kommt). Zugang bleibt bis Digistore das Abo final kündigt.

---

*Fragen? support@glulando.de*
