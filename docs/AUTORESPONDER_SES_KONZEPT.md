# Autoresponder (Amazon SES) – Konzept

**Stand:** August 2026 | **Branch:** `glulando-lite` | **Status:** Konzept, Umsetzung Stufe 1 freigegeben
**Ersetzt:** Fassung vom August 2026 (Abschnitt 1 und 8 revidiert)
**Verwandt:** `HERMES_KONZEPT.md`, `HERMES_LEBENSZYKLUS.md`, `AUTORESPONDER_PREISSTAFFEL.md`

---

## 1. Grundentscheidung

**Kein Standalone-Produkt. Ein Modul der Glulando-Plattform.**

Der Autoresponder wird nicht als eigenes SaaS mit eigenem Login, eigener Abrechnung
und eigenen Rechtsdokumenten ausgeliefert. Er ist ein Modul, das an drei Stellen
derselben Codebasis erscheint:

| Einsatzort | Zugang | Zweck |
|---|---|---|
| **Glulando Community** | Space im Mitgliederbereich (Hermes-Abo) | Kunde bespielt seine eigene Liste |
| **Optin Pilot** | Bereich in der bestehenden Oberfläche | Leads, die dort entstehen, direkt anschreiben |
| **Eigenversand** | Admin | WLC-Kampagnen, Funnel-Mails, Community-Mails |

**Warum kein Standalone:**

- Zweites Login, zweite Abrechnung, zweiter Support-Kanal – dreifacher Aufwand
  ohne zusätzliches Produkt
- Standalone bedeutet Auftragsverarbeitung als Hauptgeschäft: AVV, TOM,
  Unterauftragsverarbeiter-Liste, Löschkonzept als Pflichtprogramm ab Kunde 1
- Der Wert liegt in der Verkettung: Optin Pilot erzeugt → Autoresponder versendet →
  Hermes steuert. Losgelöst ist es ein weiterer Anbieter unter vielen
- Als Modul ist es Bindungsfaktor, nicht Wettbewerbsprodukt gegen KlickTipp/Quentn

> Technisch bleibt die Tür offen: Das Modul ist mandantenfähig (`webapp_id`).
> Ein Standalone-Zugang wäre später ein Feature-Flag, kein Umbau.

### Weiterhin gültig: bei null anfangen

Alle Adressen entstehen über eigene Optin-Formulare mit Double-Opt-in.
**Kein Import fremder Listen.** Damit verschwindet das grösste Reputationsrisiko
strukturell – durch Systemdesign, nicht durch Regeln.

Falls Import später gewünscht wird: nur mit **Reaktivierungspflicht** – die Liste
geht nicht in den Versand, sondern erhält eine einzelne Bestätigungsmail.
Nur wer bestätigt, landet im Verteiler.

---

## 2. Bestand (DB-geprüft, August 2026)

| Tabelle | Zeilen |
|---|---|
| `email_sequences` / `_steps` / `_enrollments` | 6 / 18 / 104 |
| `email_templates` | 44 |
| `contact_tags` / `contact_tag_assignments` | 8 / 377 |
| `email_opt_ins` (DOI) | 4 |
| `email_unsubscribes` | 75 |
| `mail_suppression` | 10 |
| `mail_rate_limits` | 102 |
| `bulk_mail_campaigns` / `_recipients` | 4 / 142 |
| `wlc_campaigns` / `wlc_recipients` | 2 / 5.521 |

Dazu: `MailService` v3.3, `BulkMailService`, Versandfenster (9–20 Uhr),
Drosselung (aktuell 150/h).

**Schätzung: ~70 % gebaut.** Was fehlt, ist kein neues Produkt.

---

## 3. Der eine echte Blocker

**Alles hängt an `user_id`.**

- `email_sequence_enrollments.user_id` ist `NOT NULL`
- `contact_tag_assignments.user_id` – kein Kontaktbezug, nur Nutzerbezug
- Leads liegen verstreut in `wlc_recipients`, `seo_leads`, `crm_leads`,
  `builder_leads`, `funnel_leads`, `leadtabo_leads`

Ein Autoresponder ist **kontakt-zentriert**, nicht nutzer-zentriert. Solange ein
Empfänger erst existiert, wenn er sich registriert hat, lässt sich kein einziger
Lead bespielen. Das ist die Ursache, nicht ein Symptom – und deshalb der erste
Bauschritt.

---

## 4. Datenmodell

### 4.1 `contacts` – Single Source of Truth

```sql
CREATE TABLE contacts (
  id            BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  webapp_id     INT UNSIGNED NOT NULL,
  email         VARCHAR(190) NOT NULL,
  name          VARCHAR(120) NULL,
  user_id       BIGINT UNSIGNED NULL,          -- gesetzt, sobald registriert
  status        ENUM('pending','confirmed','unsubscribed','bounced','complained')
                NOT NULL DEFAULT 'pending',
  source        VARCHAR(60) NULL,              -- optinpilot, seo, wlc, community, ds24
  source_detail VARCHAR(190) NULL,             -- Formular-/Seiten-Kennung
  consent_at    DATETIME NULL,                 -- DOI-Bestaetigung
  consent_ip    VARBINARY(16) NULL,
  meta          JSON NULL,
  created_at    DATETIME NOT NULL,
  updated_at    DATETIME NOT NULL,
  UNIQUE KEY uq_contact (webapp_id, email),
  KEY idx_status (webapp_id, status),
  KEY idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

`UNIQUE(webapp_id, email)` ist der Kern: eine Adresse, ein Datensatz je Mandant.
Alle Quellen schreiben per `INSERT ... ON DUPLICATE KEY UPDATE`.

### 4.2 Additive Änderungen am Bestand

| Tabelle | Änderung | Regel |
|---|---|---|
| `email_sequence_enrollments` | `contact_id` NULL ergänzen, `user_id` auf NULL lockern | Backfill über `user_id` → `contacts` |
| `contact_tag_assignments` | `contact_id` NULL ergänzen | `user_id` bleibt vorerst befüllt |

**Nichts löschen, nichts umbenennen.** Bestehende Pfade laufen unverändert weiter,
neue Pfade nutzen `contact_id`. Erst wenn alles migriert ist, wird `user_id`
dort optional aufgeräumt.

### 4.3 Quellen-Anbindung

Reihenfolge des Backfills: `wlc_recipients` (grösster Bestand) → `users` →
`seo_leads` → `email_opt_ins` → Rest. Doppelte Adressen kollabieren automatisch
über den UNIQUE-Key.

---

## 5. Umsetzung in drei Stufen

### Stufe 1 – Fundament: Kontakte, Tags, Sequenzen

- `contacts` anlegen, Backfill, Dubletten prüfen
- `contact_id` additiv in Enrollments und Tag-Zuweisungen
- `ContactService`: `upsert()`, `tag()`, `untag()`, `unsubscribe()`, `suppress()`
- DOI-Bestätigung schreibt `consent_at` + `consent_ip`
- Admin-UI: Kontaktliste (Suche, Filter nach Tag/Status), Detailansicht,
  Sequenzen-Verwaltung – mobil-first
- Sequenz-Versand läuft ab hier auch für nicht registrierte Kontakte

**Ergebnis:** Der bestehende Autoresponder wird nutzbar für Leads. Das allein löst
die WSF-Lücke und den Optin-Pilot-Upsell-Pfad.

### Stufe 2 – Automation-Engine

Das eigentliche Unterscheidungsmerkmal gegenüber einer reinen Sequenzliste.

```
automations          (id, webapp_id, name, trigger_type, trigger_config, active)
automation_actions   (id, automation_id, sort_order, action_type, action_config)
automation_runs      (id, automation_id, contact_id, status, created_at)
```

| Trigger | Aktionen |
|---|---|
| DOI bestätigt | Tag setzen / entfernen |
| Tag gesetzt / entfernt | Sequenz starten / stoppen |
| Digistore24-Kauf (Produkt-ID) | Kontakt-Feld setzen |
| Link in Mail geklickt | Webhook auslösen |
| Sequenz abgeschlossen | Punkte gutschreiben (Gamification) |
| Community-Ereignis | Hermes-Aufgabe erzeugen |

Regeln: `automation_runs` mit UNIQUE-Key gegen Doppelauslösung (Muster wie
`ki_auto_tasks`). Rekursionsschutz – eine Automation darf sich nicht selbst
erneut auslösen. Rate-Limit je Mandant am Webhook-Endpoint.

### Stufe 3 – Visueller Builder

Kampagnenverlauf als Diagramm: Knoten für Trigger, Aktion, Bedingung, Wartezeit.
Baut ausschliesslich auf dem Datenmodell aus Stufe 2 auf – reine Oberfläche,
kein neues Backend.

**Mobil:** Kein Drag-and-drop-Canvas auf dem Telefon. Dort vertikale Listenansicht
derselben Kette mit Einrückung; der Canvas ist Desktop-only. Beides liest dieselbe
JSON-Struktur.

**Nicht vorziehen.** Ein Builder ohne funktionierende Engine ist eine Attrappe.

---

## 6. Provider-Trennung (unverändert verbindlich)

| Zweck | Provider | Absender |
|---|---|---|
| **Transaktional** (Zugänge, Passwort-Reset, Auslieferung, Verify) | **Mailjet** | `kontakt@glulando.de` |
| **Kampagnen / Marketing** | **Amazon SES** | eigene Versand-Subdomain |

AWS suspendiert Konten bei >5 % Bounces oder >0,1 % Complaints. Ohne Trennung würde
ein Marketing-Problem auch Zugänge, Passwort-Resets, Optin-Pilot-Auslieferung und
Workshop-Funnel lahmlegen.

**Umsetzung:** `MailProvider`-Interface, Implementierungen `MailjetProvider` und
`SesProvider`. Der SES-Adapter kommt **additiv** hinzu, der Mailjet-Pfad bleibt
unverändert. Kein Umbau am Herzstück unter Last.

**Status SES:** eu-central-1 eingerichtet, Domain `news.michael-gluska.de`,
Support-Case 178749975500044 – noch Sandbox, Produktionsfreigabe und Tageslimit
ausstehend. In der Sandbox lässt sich der Adapter gegen verifizierte Adressen
vollständig testen.

---

## 7. Zustellbarkeit – technische Pflichten

| Massnahme | Zweck |
|---|---|
| **Domain-Warmup** | Klein starten, über Wochen steigern. Wärmt Domain/IP, **nicht** die Liste |
| **SPF / DKIM / DMARC** | Auf der Versand-Subdomain, vor dem ersten Versand |
| **SNS-Verarbeitung** | Bounces + Complaints automatisch in `mail_suppression` |
| **Automatischer Stopp** | Complaints >0,1 % oder Bounces >5 % → Versand pausiert |
| **Suppression global** | Einmal abgemeldet oder gebounct = nie wieder anschreiben |

> Ohne SNS-Verarbeitung merkst du gar nicht, dass es kritisch wird.
> Das ist keine Option, sondern Voraussetzung.

---

## 8. Rechtliches

*Keine Rechtsberatung – Fachanwalt konsultieren.*

- **§ 7 UWG:** Jede Werbe-Mail braucht nachweisbare Einwilligung
  (Zeitstempel, IP, Herkunft). Versender haftet mit → Felder in `contacts`
- **Double-Opt-in** für jede Adresse, Nachweis dauerhaft speichern
- **Abmeldelink** in jeder Kampagnenmail, sofort wirksam
- **Impressum** in jeder Mail
- **DSGVO:** AV-Vertrag mit AWS (Auftragsverarbeiter), Region `eu-central-1`
- **Datenportabilität:** Kontakt-Export offensiv anbieten. Wenn die Liste nur beim
  Anbieter liegt, wird das als Einsperren empfunden – eine Kaufhürde

Da **kein Standalone**, entfällt vorerst das volle Auftragsverarbeiter-Programm
für Fremdkunden. Sobald Hermes-Kunden eigene Kontakte hosten, greift es dennoch:
AVV-Vorlage, TOM-Dokument, Unterauftragsverarbeiter-Liste. Siehe
`SAAS-ARCHITEKTUR.md` §7.

---

## 9. Reihenfolge

| Phase | Inhalt | Abhängig von SES? |
|---|---|---|
| 1 | Stufe 1 (Kontakte, Tags, Sequenzen) | nein – sofort baubar |
| 2 | SES-Adapter + SNS-Endpoint, WLC-Kampagne auf SES umstellen | ja |
| 3 | Stufe 2 (Automation-Engine) | nein |
| 4 | 3 Monate Zustellbarkeit beobachten, Warmup abschliessen | ja |
| 5 | Stufe 3 (visueller Builder) | nein |
| 6 | Für Hermes-Kunden öffnen | ja |

**Begründung Phase 1 zuerst:** Sie hängt nicht an der Sandbox-Freigabe. Warten
kostet Zeit ohne Gegenwert.

---

## 10. Offene Punkte

- [ ] Versand-Subdomain endgültig festlegen (`news.michael-gluska.de` bestätigen)
- [ ] SES-Produktionsfreigabe + Tageslimit (Case 178749975500044)
- [ ] Aktuellen SES-Preis vor finaler Kalkulation verifizieren
- [ ] Rate-Limit-Wert für DS24-Webhook-Endpoint festlegen
- [ ] Backfill-Reihenfolge der Lead-Tabellen prüfen (Dubletten, Altlasten)
- [ ] Entscheidung: `wlc_recipients` langfristig durch `contacts` ersetzen
      oder als Kampagnen-Zwischentabelle behalten
