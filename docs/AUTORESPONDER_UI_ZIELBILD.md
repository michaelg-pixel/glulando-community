# Autoresponder — Zielbild der Oberfläche

**Stand:** 25.08.2026 | **Ergänzung zu:** `AUTORESPONDER_SES_KONZEPT.md` §5
**Referenz:** Quentn (Screenshots vom 25.08.2026)
**Status:** Zielbild, Umsetzung schrittweise

---

## 1. Zweck

Konkretisiert Stufe 2 und 3 aus dem Hauptkonzept. Das Datenmodell steht dort;
hier steht, was der Kunde sieht.

**Grundsatz:** Alles, was der Builder kann, muss auch ohne ihn gehen —
manuell über Listen und Formulare. Der Builder ist eine Ansicht auf dasselbe
Datenmodell, kein zweiter Weg. Ein Kunde, der nur eine Sequenz braucht, soll
nicht durch einen Canvas müssen.

---

## 2. Navigation

Der Autoresponder ist ein eigener Arbeitsbereich mit eigener Navigation —
nicht eine Seite im Mitgliederbereich. Sobald Sequenzen, Vorlagen,
Automationen und Absender dazukommen, trägt eine einzelne Ansicht das nicht.

### Desktop

Linke Spalte, gruppiert:

```
ÜBERSICHT
  Start            KPIs, letzte Kampagnen
  Kontakte         Liste, Suche, Tags
  Sequenzen
  Automationen
  Statistiken

EINSTELLUNGEN
  Absender         Adressen + Domain-Verifizierung
  Abmeldethemen
  Vorlagen
```

### Mobil

**Keine Seitenspalte.** Die Startseite ist gleichzeitig das Menü: KPI-Block
oben, darunter Kacheln zu den Bereichen. Zurück führt immer zur Startseite.

Begründung: Ein aufklappbares Seitenmenü auf dem Telefon kostet zwei
Berührungen je Bereichswechsel und verdeckt den Inhalt. Kacheln sind ein
Tap und zeigen nebenbei, was es überhaupt gibt.

---

## 3. Startseite (KPIs)

Erste Ansicht nach dem Öffnen. Zeigt den Zustand der Liste, nicht nur ihre Größe.

### Immer sichtbar

| Kennzahl | Quelle |
|---|---|
| Kontakte gesamt / Kontingent | `contacts`, `autoresponder_accounts.contacts_limit` |
| Neu (7 / 30 Tage) | `contacts.created_at` |
| Bestätigt / offen | `contacts.status` |
| Abmeldungen (30 Tage) | `contacts.status = unsubscribed` |
| Unzustellbar (30 Tage) | `contacts.status IN (bounced, complained)` |
| Verlauf Neuzugänge | Tageswerte, 30 Tage |

### Erst sobald über das System versendet wird

Versendet, Öffnungsrate, Klickrate, Bounce-Quote, Beschwerdequote,
letzte Kampagnen mit Einzelwerten.

> **Keine Platzhalterzahlen.** Solange kein Versand über das System läuft,
> stehen dort keine Nullen und keine Beispielwerte, sondern ein Hinweis.
> Eine Kennzahl, die aussieht wie eine Messung, aber keine ist, zerstört das
> Vertrauen in alle anderen Zahlen daneben.

### Warnschwellen

Bounce-Quote über 5 % oder Beschwerdequote über 0,1 % werden hervorgehoben,
nicht nur angezeigt. Das sind die Werte, ab denen AWS eingreift — der Kunde
muss sie sehen, bevor wir ihn abschalten müssen.

---

## 4. Bereiche

| Bereich | Inhalt | Stufe |
|---|---|---|
| **Start** | KPIs, Verlauf, letzte Kampagnen | 1 |
| **Kontakte** | Liste, Suche, Filter, Tags, Detail | 1 ✅ |
| **Sequenzen** | Schritte, Wartezeiten, Betreff, Inhalt | 1 |
| **Vorlagen** | Eigene + mitgelieferte + Entwürfe | 2 |
| **Automationen** | Ereignis → Aktion, Liste und Canvas | 2 / 3 |
| **Statistiken** | Öffnungen, Klicks, Bounces, Abmeldungen | 2 |
| **Absender** | Adressen, Domain-Verifizierung, DKIM-Status | 2 |
| **Abmeldethemen** | Themenbezogene Abmeldung | 2 |

---

## 5. Elementkatalog

Direkt aus dem Datenmodell in `AUTORESPONDER_SES_KONZEPT.md` §5.2 ableitbar.
`trigger_type` bzw. `action_type` als Schlüssel, `*_config` als JSON.

### 5.1 Ereignisse (Trigger)

| Element | Auslöser |
|---|---|
| Start | Einstiegspunkt einer Automation |
| Formular abgeschickt | Optin-Formular / Optin Pilot |
| Double-Opt-in bestätigt | `contacts.consent_at` gesetzt |
| Tag gesetzt / entfernt | `contact_tag_assignments` |
| E-Mail geöffnet | Tracking-Pixel |
| Link geklickt | Klick-Weiterleitung |
| Digistore24-Ereignis | Kauf, Erstattung, Rückbuchung |
| Sequenz abgeschlossen | letzter Schritt versendet |
| API / Webhook empfangen | eingehender Aufruf |
| Community-Ereignis | Kurs abgeschlossen, Punkte erreicht |

**Nicht übernehmen:** Zapier, Make, Shopify, WooCommerce, Calendly, eTermin
als eigene Elemente. Ein generisches **Webhook empfangen** deckt alle ab.
Ein Dutzend Logos in der Seitenleiste sieht nach Leistungsumfang aus, ist aber
zwölfmal Pflege für dieselbe Funktion.

### 5.2 Aktionen

| Element | Wirkung |
|---|---|
| E-Mail senden | einmalige Nachricht |
| Bestätigungsmail (DOI) | inkl. Dankeschönseite im selben Element |
| Sequenz starten / stoppen | `email_sequence_enrollments` |
| Tag setzen / entfernen | `contact_tag_assignments` |
| Bedingung | Verzweigung nach Tag, Feld, Status |
| Wartezeit | feste Dauer oder bis Uhrzeit |
| Feld schreiben | `contacts.meta` |
| Webhook senden | ausgehender Aufruf |
| Benachrichtigen | Push / interne Nachricht an den Kunden |
| Punkte gutschreiben | Gamification (nur mit Community) |
| Hermes-Aufgabe erzeugen | nur mit Hermes-Abo |

---

## 6. Übernehmen — und was bewusst anders

### 6.1 Übernehmen

**Abmeldethemen.** Abmeldung je Thema statt alles-oder-nichts
(z. B. „Angebote" abbestellen, „Kurs-Updates" behalten). Rechtlich sauberer,
und der Kontakt bleibt erreichbar statt vollständig verloren.
Der vollständige Widerruf bleibt daneben **immer** in einem Klick erreichbar —
sonst wird aus der Themenwahl eine Hürde.

**DOI-Element mit Dankeschönseite.** Bestätigungsmail und Zielseite in einem
Element. Getrennt konfiguriert entsteht der häufigste Anfängerfehler:
bestätigte Adresse, aber Fehlerseite.

**Statusmodus.** Ansicht, die zeigt, wie viele Kontakte gerade an welchem
Element stehen. Ohne das ist eine Automation eine Blackbox.

### 6.2 Bewusst anders

**Absenderdomain: immer beim Kunden.** Die Referenz vergibt eine Adresse auf
eigener Versanddomain mit Zufallspräfix. Das senkt die Einstiegshürde, verlagert
die Reputation aber zum Anbieter. **Entscheidung: eigene Domain mit DKIM ab der
ersten Mail, auch im Free-Tier** (siehe `AUTORESPONDER_PREISSTAFFEL.md` §3).
Beschwerden treffen dann den Versender, nicht die Plattform — und wer eine
Domain verifiziert, legt keinen Wegwerf-Account an.

**Elemente benennen sich selbst.** In der Referenz heißen alle Elemente
„Unbenanntes Element" — bei zwanzig Elementen ist der Ablauf unlesbar.
Ein Element leitet seinen Namen aus der Konfiguration ab
(„Bestätigungsmail", „Tag: gekauft", „Warten: 3 Tage"), überschreibbar.

**Kein Canvas auf dem Telefon.** Drag-and-drop auf einem 380-px-Bildschirm
ist unbenutzbar. Mobil: vertikale Liste derselben Kette mit Einrückung,
Canvas nur auf dem Desktop. Beide lesen dieselbe JSON-Struktur.

**Weniger Elemente, klarer benannt.** Die Referenz zeigt über 30 Elemente,
mehrere davon ausgegraut oder tarifgebunden. Ein ausgegrautes Element ist
eine Werbefläche im Arbeitsbereich. Entweder das Element ist verfügbar oder
es steht nicht da.

---

## 7. KI-Kampagnengenerator (Stufe 3)

**Eingabe:** Zielgruppe (Tag-Segment), Ziel („Freebie ausliefern und zum
Workshop einladen"), optional die Verkaufsseite als URL.

**Ausgabe:** fertige Automation mit Betreffzeilen, Texten, Wartezeiten und
Tags — als **Entwurf**, nicht veröffentlicht.

### Regeln

- **Nie automatisch scharf schalten.** Der Kunde prüft und veröffentlicht
  selbst. Eine KI, die ungefragt an echte Adressen sendet, ist ein Haftungsfall.
- **Auf dem Datenmodell aus Stufe 2 erzeugen**, nicht als freier Text. Was der
  Generator baut, muss im Builder editierbar sein.
- **Bestehende Bausteine wiederverwenden:** `SeoGeneratorService`-Muster,
  `AiKeyResolver`, `AiSellingComplianceGuard`, `AdvertLabelEnforcer`.
- **Werbekennzeichnung und Heilversprechen-Prüfung** laufen über die
  vorhandenen Guards — nicht neu bauen.
- **EU AI Act Art. 50:** KI-erzeugte Inhalte sind als solche auszuweisen.

---

## 8. Offene Punkte

- [ ] Umfang der mitgelieferten Vorlagen zum Start
- [ ] Statistiken: eigene Erfassung oder SES-Events über SNS
- [ ] Klick-Tracking: eigene Weiterleitungsdomain nötig
- [ ] Abmeldethemen: Datenmodell festlegen (Themen-Tabelle je Mandant)
