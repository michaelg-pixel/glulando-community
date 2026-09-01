# Promo-Sequenz Blueprint (WLC)

Stand: 01.09.2026
Gilt fuer `wlc_campaigns` / `WlcRunnerService` v1.2

Anlass: Kampagne 5 ("Lifestyle Rebell", 01.09.2026) lief einstufig — eine Mail,
Erstkontakt und Kaufaufforderung im selben Moment. Ergebnis: 2,7 % Klickrate.
Dieses Dokument haelt fest, wie eine Promo stattdessen aufgebaut wird.

---

## 1. Vorbereitung

- **Campaignkey** im DS24-Link vergeben (Muster `glu0109`). Ohne eigenen Key
  ist der Umsatz spaeter keiner Kampagne zuzuordnen.
- **Segment**: nur Adressen mit Mailkontakt in den letzten 90 Tagen. Aeltere
  Adressen als separate Kampagne mit niedrigerem `hourly_limit`.
- **Drosselung**: `hourly_limit = 250`, `send_from_hour = 18`,
  `send_to_hour = 23`. Hoehere Raten an kalte Adressen fuehren bei GMX/Web.de
  in den Spam-Ordner und beschaedigen auch die transaktionalen Mails der
  Plattform.
- **Alle Schritte vor dem Start anlegen.** Nachtraegliches Erweitern erfordert
  einen Reset bereits abgeschlossener Empfaenger (Abschnitt 5).

---

## 2. Der Aufbau

| # | Rolle      | offset_hours | only_if  | Link |
|---|------------|--------------|----------|------|
| 1 | Problem    | 0            | always   | nein |
| 2 | Beleg      | 24           | always   | ja   |
| 3 | Angebot    | 48           | always   | ja   |
| 4 | Einwand    | 96           | no_click | ja   |
| 5 | Abschluss  | 144          | no_click | ja   |

**1 — Problem.** Das Thema aufmachen, ohne Produkt und ohne Link. Wirkt wie ein
verschenkter Versand, traegt aber die restliche Sequenz: Wer hier zustimmt,
liest Mail 3 als Antwort statt als Werbung.

**2 — Beleg.** Konkreter Fall, eigene Zahl, Kundenergebnis. Erster Link,
beilaeufig gesetzt.

**3 — Angebot.** Vollstaendig: was enthalten ist, fuer wen es gedacht ist, was
es kostet, was es ausdruecklich nicht leistet.

**4 — Einwand.** Den einen Haupteinwand aufgreifen und ehrlich beantworten.

**5 — Abschluss.** Kurz, ohne Druck. Keine erfundene Frist — ohne echte Aktion
kostet Verknappung mehr Vertrauen als sie einbringt.

---

## 3. Regeln aus dem Runner

Diese Punkte ergeben sich aus `WlcRunnerService` und sind nicht optional.

- **Ab dem ersten bedingten Schritt die Bedingung durchziehen.**
  Ein uebersprungener Schritt setzt `next_send_at = UTC_TIMESTAMP()`, der
  Empfaenger rueckt also *sofort* vor. Mischt man `no_click` und `always`,
  bekommt ein Klicker die naechste Mail unmittelbar hinterher.

- **`no_open` derzeit nicht verwenden.** Die Open-Events des Mailjet-
  Sub-Accounts (Werbung, `MAILJET_API_KEY_MARKETING`) erreichen den Webhook
  nicht — die Notification-URL ist nur im Haupt-Account eingetragen. Solange
  das so ist, hat jeder Empfaenger `opens = 0` und gilt als Nicht-Oeffner.
  Verlaesslich ist allein `clicks` aus dem eigenen Redirect `/wlc/go`.

- **Schritt 1–3 auf `always`.** Vor dem ersten Link existiert kein
  Klicksignal, auf das gefiltert werden koennte.

- **Offsets absolut ab Sequenzstart angeben.** Der Runner bildet selbst die
  Differenz zum vorherigen Schritt. Bei Versandfenster 18–23 Uhr immer
  Vielfache von 24 waehlen, sonst verschiebt sich der Rhythmus taeglich.

- **`stop_on_register`**: bei Promo-Kampagnen ohne Webinar-Bezug auf `0`
  setzen. Andernfalls markiert der Abgleich gegen `webinar_registrations`
  Empfaenger als `converted`, bevor eine Mail rausgeht.

---

## 4. Messung

- **Klicks** je Schritt aus `wlc_recipients` (`clicks`, `last_sent_at`, `step`).
- **Verkaeufe** ausschliesslich im DS24-Affiliate-Dashboard ueber den
  Campaignkey.
- **`converted_count` bleibt bei Fremdprodukten dauerhaft 0** — bei einem
  Affiliate-Link ist glulando nicht Vendor, es kommt kein IPN. Die Spalte ist
  dort kein Signal und darf nicht als eines gelesen werden.

**Erwartungswert.** Bei rund 2–3 % Klickrate und 1–3 % Verkaufsquote auf der
Zielseite liegt eine Einzelmail an 2.000 Adressen bei 0–2 Verkaeufen. Eine
vollstaendige Sequenz erreicht erfahrungsgemaess das Drei- bis Fuenffache —
der Hebel liegt in Schritt 1 und 2, nicht in zusaetzlichen Kaufaufforderungen.

---

## 5. Sequenz nachtraeglich erweitern

Wurde eine Kampagne einstufig gestartet, lassen sich Schritte ergaenzen, ohne
Code anzufassen:

```sql
-- Schritte anhaengen, ohne bestehende zu ueberschreiben
UPDATE wlc_campaigns
SET steps = JSON_ARRAY_APPEND(steps, '$', CAST(? AS JSON), '$', CAST(? AS JSON))
WHERE id = ?;

-- Bereits abgeschlossene Empfaenger in den neuen Schritt zurueckholen
UPDATE wlc_recipients
SET status = 'pending', attempts = 0, error = NULL,
    next_send_at = DATE_ADD(last_sent_at, INTERVAL 24 HOUR)
WHERE campaign_id = ? AND status = 'done' AND step = 1
  AND last_sent_at IS NOT NULL;
```

`JSON_ARRAY_APPEND` statt Neuschreiben des gesamten Arrays — sonst geht der
bestehende Schritt verloren. Das gestaffelte `next_send_at` aus `last_sent_at`
verhindert, dass alle zurueckgesetzten Empfaenger gleichzeitig faellig werden.

Empfaenger mit `clicks > 0` ueberspringen die `no_click`-Schritte automatisch
und landen direkt auf `done`.

---

## 6. Offener Punkt

**Webhook im Mailjet-Sub-Account (Werbung) eintragen**, damit `open`, `spam`
und `bounce` wieder ankommen:

`https://glulando.de/api/webhooks/mailjet?secret=<MAILJET_WEBHOOK_SECRET>`

Ohne das fehlen die Oeffnungsraten und — gewichtiger — Spam-Beschwerden landen
nicht in `mail_suppression`. Betroffene bleiben in der Liste und erhalten die
naechste Kampagne erneut.

Entfaellt, sobald der Versand auf KlickTipp umgestellt wird.
