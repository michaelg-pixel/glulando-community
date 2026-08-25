# Autoresponder (Amazon SES) – Konzept

**Stand:** 25.08.2026 | **Branch:** `glulando-lite` | **Status:** Stufe 1 Backend gebaut
**Ersetzt:** Fassung August 2026 (Abschnitt 1, 6, 7, 8, 9 revidiert – Kundenbetrieb)
**Verwandt:** `HERMES_KONZEPT.md`, `AUTORESPONDER_PREISSTAFFEL.md`, `SAAS-ARCHITEKTUR.md`

---

## 1. Grundentscheidung

**Ein Modul der Glulando-Plattform – von Kunden eigenständig nutzbar.**

Kein separates SaaS mit eigener Codebasis, aber jeder Kunde bekommt einen
eigenen Zugang und betreibt seine eigene Liste. Die bestehende Mandantenstruktur
trägt das bereits: 14 Webapps, 13 Tenants, je eigene Subdomain.

| Einsatzort | Zugang | Pflicht? |
|---|---|---|
| **Eigenständiger Autoresponder** | Webapp im Autoresponder-Modus, eigene Subdomain | Standard |
| **Optin Pilot** | Bereich in der bestehenden Oberfläche | optional |
| **Glulando Community** | Space im Mitgliederbereich | optional |
| **Eigenversand** | Admin | – |

**Kein zweites Login-System.** Ein Kunde erhält eine Webapp mit Feature-Flag
`autoresponder` statt einer Community. Die Einbindung in Optin Pilot oder
Community ist eine Option des Kunden, keine Voraussetzung.

### Preis (Details in `AUTORESPONDER_PREISSTAFFEL.md`)

- **0–500 Kontakte / 2.500 Mails: kostenlos**
- darüber gestaffelt ab 19,90 €/Monat
- **Hermes: 49,90 €/Monat, immer** – auch im Free-Tier nicht enthalten

### Bei null anfangen – gilt für jeden Kunden

Alle Adressen entstehen über eigene Optin-Formulare mit Double-Opt-in.
**Kein Import fremder Listen.** Das grösste Reputationsrisiko verschwindet
strukturell – durch Systemdesign, nicht durch Regeln.

Falls Import später gewünscht wird: nur mit **Reaktivierungspflicht** – die Liste
geht nicht in den Versand, sondern erhält eine einzelne Bestätigungsmail.
Nur wer bestätigt, landet im Verteiler.

---

## 2. Bestand (DB-geprüft, August 2026)

| Tabelle | Zeilen |
|---|---|
| `contacts` (neu, 25.08.) | **1.994** (1.910 versandfähig) |
| `email_sequences` / `_steps` / `_enrollments` | 6 / 18 / 104 |
| `email_templates` | 44 |
| `contact_tags` / `contact_tag_assignments` | 8 / 377 |
| `mail_suppression` | 10 |
| `wlc_campaigns` / `wlc_recipients` | 2 / 5.330 |

Dazu: `MailService` v3.3, `BulkMailService`, Versandfenster (9–20 Uhr),
Drosselung (aktuell 150/h).

---

## 3. Der Blocker (gelöst am 25.08.2026)

**Alles hing an `user_id`.** `email_sequence_enrollments.user_id` war `NOT NULL`,
Tags kannten nur Nutzer. Ein Lead ohne Konto war nicht bespielbar.

Gelöst durch `contacts` + additive `contact_id`-Spalten. Details in §4.

---

## 4. Datenmodell (umgesetzt)

### 4.1 `contacts` – Single Source of Truth

```sql
CREATE TABLE contacts (
  id            BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  webapp_id     BIGINT NOT NULL DEFAULT 1,
  email         VARCHAR(190) NOT NULL,
  name          VARCHAR(150) NULL,
  user_id       BIGINT NULL,                   -- gesetzt, sobald registriert
  status        ENUM('pending','confirmed','unsubscribed','bounced','complained')
                NOT NULL DEFAULT 'pending',
  consent_proof ENUM('doi','member','legacy') NULL,
  consent_at    DATETIME NULL,
  consent_ip    VARCHAR(45) NULL,
  source        VARCHAR(60) NULL,
  source_detail VARCHAR(190) NULL,
  meta          JSON NULL,
  created_at    DATETIME NOT NULL,
  updated_at    DATETIME NOT NULL,
  UNIQUE KEY uq_contact (webapp_id, email),
  KEY idx_status (webapp_id, status),
  KEY idx_user (user_id),
  KEY idx_source (webapp_id, source)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

`UNIQUE(webapp_id, email)` ist der Kern: eine Adresse, ein Datensatz je Mandant.

**Trennung von `status` und `consent_proof`:** `status` beantwortet "darf
angeschrieben werden", `consent_proof` beantwortet "womit ist das belegt".
Notwendig, weil der WLC-Altbestand (1.807 Adressen) bespielbar ist, aber keinen
dokumentierten Nachweis besitzt. Eine einzelne Spalte müsste dafür etwas
behaupten, das nicht belegbar ist.

### 4.2 Additive Änderungen (umgesetzt)

| Tabelle | Änderung |
|---|---|
| `email_sequence_enrollments` | `contact_id` ergänzt, `user_id` auf NULL gelockert, `uq_enroll_contact` |
| `contact_tag_assignments` | `contact_id` ergänzt, `uq_tag_contact` |

Eigene UNIQUE-Keys je Bezugsart, weil MySQL beliebig viele NULLs in einem
UNIQUE-Index zulässt – ohne zweiten Key gäbe es keinen Doppelschutz.

### 4.3 Backfill-Ergebnis

1.994 Kontakte aus `wlc_recipients`, `users`, `seo_leads`, `email_opt_ins`,
`crm_leads`. 1.406 bereits anonymisierte `.invalid`-Adressen bewusst **nicht**
übernommen. Abmeldungen und Sperren beim Backfill sofort gezogen.

---

## 5. Umsetzung in drei Stufen

### Stufe 1 – Fundament: Kontakte, Tags, Sequenzen

Backend **gebaut** (25.08.2026):
- `ContactService` – upsert, confirm, unsubscribe, suppress, tag, untag, linkUser
- `ContactQueryService` – segment, counts, search
- `ContactController` + `routes-admin-contacts.php`
- CSV-Export inkl. Nachweisspalten (DSGVO Art. 20)

Offen: Admin-UI (Kontaktliste, Filter, Detail, mobil-first).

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

Regeln: `automation_runs` mit UNIQUE-Key gegen Doppelauslösung (Muster wie
`ki_auto_tasks`). Rekursionsschutz. Rate-Limit je Mandant am Webhook-Endpoint.

### Stufe 3 – Visueller Builder

Kampagnenverlauf als Diagramm: Knoten für Trigger, Aktion, Bedingung, Wartezeit.
Reine Oberfläche auf dem Datenmodell aus Stufe 2.

**Mobil:** Kein Drag-and-drop-Canvas auf dem Telefon. Dort vertikale Listenansicht
derselben Kette mit Einrückung; der Canvas ist Desktop-only. Beides liest dieselbe
JSON-Struktur.

**Nicht vorziehen.** Ein Builder ohne funktionierende Engine ist eine Attrappe.

---

## 6. Versand-Architektur bei Kundenbetrieb

### 6.1 Provider-Trennung (verbindlich)

| Zweck | Provider | Absender |
|---|---|---|
| **Transaktional** (Zugänge, Passwort-Reset, Auslieferung) | **Mailjet** | `kontakt@glulando.de` |
| **Kampagnen / Marketing** | **Amazon SES** | Domain des jeweiligen Kunden |

**Umsetzung:** `MailProvider`-Interface, Implementierungen `MailjetProvider` und
`SesProvider`. Der SES-Adapter kommt **additiv** hinzu, der Mailjet-Pfad bleibt
unverändert.

### 6.2 Reputations-Isolation – Voraussetzung, nicht Option

Sobald Kunden senden, ist **SES-Tenants** Pflicht (siehe `SAAS-ARCHITEKTUR.md` §1.1):

- eigene Identitäten, Configuration Sets und Reputationsmetriken je Tenant
- eigene Suppression-Liste je Tenant
- AWS pausiert bei einem Problem **nur den Verursacher**, nicht das Konto

Ohne das reisst ein einziger Kunde mit schlechter Liste alle anderen mit – und
den eigenen Versand gleich dazu.

### 6.3 Eigene Absenderdomain je Kunde – ab der ersten Mail

Auch im Free-Tier. Beschwerden landen dann auf der Domain des Versenders, nicht
auf `glulando.de`. Gleichzeitig die wirksamste Missbrauchsbremse: wer eine Domain
mit DKIM verifiziert, legt keinen Wegwerf-Account an.

**Ein Kundenkonto darf nie unter einer gemeinsamen Absenderidentität senden.**

### 6.4 Offener Befund: Suppression ist global

`MailSuppressionService::isSuppressed()` fragt ohne `webapp_id`:

```sql
SELECT scope FROM mail_suppression WHERE email = ?
```

Die Spalte `webapp_id` existiert, wird beim Lesen aber ignoriert. Solange nur ein
Absender existiert, ist das korrekt. **Bei Kundenbetrieb ist es ein Fehler:** meldet
sich jemand bei Kunde A ab, wäre er auch bei Kunde B gesperrt – obwohl er dort
separat eingewilligt hat.

Umstellung vor dem ersten Kunden:

| Ebene | Geltung |
|---|---|
| **Hard Bounce / invalid** | global – eine tote Adresse ist überall tot |
| **Abmeldung / Beschwerde** | nur im betreffenden Tenant |

**Status SES:** eu-central-1, Domain `news.michael-gluska.de`,
Support-Case 178749975500044 – noch Sandbox. In der Sandbox lässt sich der
Adapter gegen verifizierte Adressen vollständig testen.

---

## 7. Zustellbarkeit – technische Pflichten

| Massnahme | Zweck |
|---|---|
| **Domain-Warmup** | Klein starten, über Wochen steigern. Wärmt Domain/IP, **nicht** die Liste |
| **SPF / DKIM / DMARC** | Auf jeder Absenderdomain, vor dem ersten Versand |
| **SNS-Verarbeitung** | Bounces + Complaints automatisch in `mail_suppression` |
| **Automatischer Stopp** | Complaints >0,1 % oder Bounces >5 % → Versand pausiert |
| **Kontingentprüfung** | Kontakte UND Mails/Monat je Stufe (§ Preisstaffel) |

> Ohne SNS-Verarbeitung merkt man gar nicht, dass es kritisch wird.
> Das ist keine Option, sondern Voraussetzung.

---

## 8. Rechtliches – Auftragsverarbeitung wird Pflicht

*Keine Rechtsberatung – Fachanwalt konsultieren.*

Sobald fremde Kontaktdaten gehostet werden, ist Glulando **Auftragsverarbeiter**
(Art. 28 DSGVO). Das gilt ab dem ersten Kunden, auch im Free-Tier.

**Vor dem ersten Kundenkonto vorhanden:**

- [ ] **AVV-Vorlage** zum Download im Kundenkonto, Abschluss beim Onboarding
- [ ] **TOM-Dokument** (Verschlüsselung, Zugriffskontrolle, Backups, Löschkonzept)
- [ ] **Unterauftragsverarbeiter-Liste** (AWS, Hostinger, KI-Provider) mit Änderungsanzeige
- [ ] **Löschkonzept** je Kontakt (Auskunft, Löschung)

Laufend gültig:

- **§ 7 UWG:** Jede Werbe-Mail braucht nachweisbare Einwilligung → `consent_at`,
  `consent_ip`, `consent_proof` in `contacts`
- **Double-Opt-in** für jede Adresse, Nachweis dauerhaft speichern
- **Abmeldelink** in jeder Kampagnenmail, sofort wirksam
- **Impressum** in jeder Mail
- **Region `eu-central-1`** für SES und DB, kein Umweg über US-Regionen
- **Datenportabilität:** Kontakt-Export offensiv anbieten (bereits gebaut)

Deutsche Kunden fragen das im ersten Gespräch. Fertige Dokumente sind ein
Verkaufsargument, kein Kostenpunkt.

---

## 9. Reihenfolge

| Phase | Inhalt | Braucht SES? |
|---|---|---|
| 1 | Stufe 1 Backend ✅ (25.08.2026) | nein |
| 2 | Admin-UI Kontakte, mobil-first | nein |
| 3 | SES-Adapter + SNS-Endpoint, WLC-Kampagne umstellen | ja |
| 4 | Stufe 2 (Automation-Engine) | nein |
| 5 | Suppression tenant-lokal umbauen | nein |
| 6 | SES-Tenants, Domain-Onboarding je Kunde, Kontingente | ja |
| 7 | Rechtsdokumente (AVV, TOM, UAV-Liste) | nein |
| 8 | **Erster Kunde** – erst wenn 5, 6 und 7 stehen | ja |
| 9 | Stufe 3 (visueller Builder) | nein |

**Phase 5–7 sind die Sperre vor Phase 8.** Nachträglich sind das Umbauten am
Herzstück unter Last – und im Fall der Suppression ein Datenschutzproblem.

---

## 10. Offene Punkte

- [ ] SES-Produktionsfreigabe + Tageslimit (Case 178749975500044)
- [ ] Aktuellen SES-Preis vor finaler Kalkulation verifizieren
- [ ] Onboarding-Wizard: Domain, DKIM-CNAMEs anzeigen, Status pollen
- [ ] Feature-Flag `autoresponder` für Webapps ohne Community definieren
- [ ] Kontingentzähler (`usage_monthly`) für Kontakte und Mails
- [ ] Verwaiste Altdaten aufräumen: 95 Enrollments und 124 Tag-Zuweisungen
      zeigen auf gelöschte Nutzer
- [ ] Entscheidung: `wlc_recipients` durch `contacts` ersetzen oder als
      Kampagnen-Verlaufstabelle behalten
