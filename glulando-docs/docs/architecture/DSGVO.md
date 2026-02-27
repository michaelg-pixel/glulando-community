# 🔒 DSGVO — Datenschutz & Rechtliches

*Gilt für die gesamte glulando.de Plattform — Stand: Feb 2026*

---

## ⚠️ Warum DSGVO hier besonders wichtig ist

glulando.de trackt Nutzerverhalten umfassend um ein personalisiertes
KI-Coaching-Erlebnis zu ermöglichen. Das ist unser stärkstes
Alleinstellungsmerkmal — macht uns aber auch zu einem Unternehmen
das besonders sorgfältig mit personenbezogenen Daten umgeht.

Drei Bereiche sind besonders sensibel:
1. Behavioral Tracking (alle Aktivitäten des Kunden)
2. KI-Verarbeitung (Daten gehen an externe KI-Anbieter)
3. Coach Memory (dauerhaftes Gedächtnis pro Kunde)

---

## 📋 Rechtsgrundlagen

### Behavioral Tracking + Coach Memory

**Primäre Grundlage: Einwilligung (Art. 6 Abs. 1 lit. a DSGVO)**

Der Kunde stimmt beim Onboarding aktiv zu.
Einwilligung ist freiwillig, jederzeit widerrufbar.
Wer nicht zustimmt bekommt die Plattform ohne persistentes Tracking.

**Ergänzend: Vertragserfüllung (Art. 6 Abs. 1 lit. b DSGVO)**

Grundlegendes Nutzungsverhalten (Login, Kursfortschritt) ist
notwendig zur Erbringung der vertraglich zugesicherten Leistung.

### Zahlungsdaten

**Grundlage: Vertragserfüllung + gesetzliche Aufbewahrungspflicht**
Digistore24 / Stripe verarbeiten Zahlungsdaten als eigenverantwortliche
Verantwortliche — eigene Datenschutzerklärungen gelten.

---

## 🖊️ Einwilligungs-Flow beim Onboarding

*Direkt nach den 3 Onboarding-Fragen, vor dem ersten Quick Win*

### Screen-Text (einfache Sprache, kein Juristendeutsch)

```
┌─────────────────────────────────────────────────────────────┐
│  🤖 Damit ich dein persönlicher Coach sein kann             │
│                                                             │
│  Damit ich dich wirklich kennenlernen und gezielt           │
│  begleiten kann, merke ich mir:                             │
│                                                             │
│  ✓ Welche Kurse und Videos du dir angeschaut hast           │
│  ✓ Welche Aufgaben du erledigt hast                         │
│  ✓ Wie dein Fortschritt sich entwickelt                     │
│  ✓ Was du mir im Chat erzählst (deine Ziele, Herausforde-   │
│    rungen, Erfolge)                                         │
│                                                             │
│  Diese Daten nutze ich ausschließlich dafür, dir zur        │
│  richtigen Zeit den richtigen nächsten Schritt zu zeigen.   │
│  Sie werden nicht verkauft und nicht für Werbung genutzt.   │
│                                                             │
│  Du kannst diese Einwilligung jederzeit in deinem Profil    │
│  widerrufen — dann arbeite ich nur mit dem was du mir       │
│  im aktuellen Gespräch sagst.                               │
│                                                             │
│  ☐ Ich stimme zu, dass mein KI-Coach meine Aktivitäten      │
│    speichert um mein Coaching zu personalisieren.           │
│    [Datenschutzerklärung lesen]                             │
│                                                             │
│  [Zustimmen & loslegen →]     [Ohne Personalisierung]       │
└─────────────────────────────────────────────────────────────┘
```

### Was passiert bei "Ohne Personalisierung"

```
- Kein Behavioral Tracking (user_behavior_events nicht befüllt)
- Kein Coach Memory (coach_memory Tabelle leer)
- KI-Coach arbeitet nur mit dem aktuellen Chat-Kontext
- Kursfortschritt wird trotzdem gespeichert (Vertragserfüllung)
- Kunde kann jederzeit nachträglich zustimmen (Profil → Datenschutz)
```

### Datenbank

```sql
ALTER TABLE users
    ADD COLUMN coaching_tracking_consent BOOLEAN DEFAULT FALSE,
    ADD COLUMN coaching_tracking_consent_at TIMESTAMP NULL,
    ADD COLUMN coaching_tracking_consent_version VARCHAR(20) NULL;
    -- Version wichtig: wenn Einwilligung sich ändert → neu einholen
```

---

## 🤖 KI-Anbieter — Auftragsverarbeitung

Folgende externe KI-Anbieter verarbeiten personenbezogene Daten
im Auftrag von glulando. AVV muss mit jedem abgeschlossen sein.

| Anbieter | Zweck | AVV | Datentransfer |
|----------|-------|-----|---------------|
| Anthropic (Claude) | KI-Coach, Content-Erstellung | ✅ Pflicht | USA (Standard-Vertragsklauseln) |
| Google (Gemini) | Video-Analyse, Bild-Generierung | ✅ Pflicht | USA (Standard-Vertragsklauseln) |
| ElevenLabs | Voice-Clone, TTS | ✅ Pflicht | USA (Standard-Vertragsklauseln) |
| OpenAI | Embeddings, TTS-Fallback | ✅ Pflicht | USA (Standard-Vertragsklauseln) |
| Replicate | Video/Bild-Generierung | ✅ Pflicht | USA (Standard-Vertragsklauseln) |
| Bunny.net | Video-Hosting | ✅ Pflicht | EU ✅ |

### Was an KI-Anbieter gesendet wird

```
AN CLAUDE / GEMINI (pro Chat-Anfrage):
- Verdichtetes Coach-Profil des Nutzers (anonymisierbar)
- Aktuelle Chat-Nachricht
- Letzte Behavior-Events (anonymisiert mit user_id, kein Name)
- Kein: Klarnamen, Emails, Zahlungsdaten

MINIMIERUNGSPRINZIP (Art. 5 Abs. 1 lit. c DSGVO):
- Nur was für die KI-Antwort notwendig ist wird gesendet
- Keine vollständigen Rohdaten-Dumps
- Pseudonymisierung wo möglich (user_id statt Name)
```

### Wichtig für die Datenschutzerklärung

Alle KI-Anbieter müssen namentlich genannt werden mit:
- Firmensitz (USA)
- Zweck der Verarbeitung
- Rechtsgrundlage für Drittland-Transfer (SCC)
- Link zu deren eigener Datenschutzerklärung

---

## ⏱️ Speicherdauer

| Datentyp | Speicherdauer | Begründung |
|----------|---------------|------------|
| user_behavior_events (Rohdaten) | 12 Monate | Ausreichend für Coach-Kontext |
| coach_memory | Solange Account aktiv + 30 Tage | Kern-Coaching-Daten |
| Verdichtetes Coach-Profil | Solange Account aktiv | Notwendig für Leistung |
| Chat-Verläufe | 6 Monate | Support + Qualitätssicherung |
| Zahlungsdaten | 10 Jahre | Gesetzliche Aufbewahrungspflicht (HGB/AO) |
| Logs (technisch) | 30 Tage | Sicherheit + Debugging |

### Automatische Löschung (Cron-Job)

```sql
-- Täglich ausführen:
DELETE FROM user_behavior_events
WHERE created_at < DATE_SUB(NOW(), INTERVAL 12 MONTH);

DELETE FROM chat_messages
WHERE created_at < DATE_SUB(NOW(), INTERVAL 6 MONTH);
```

---

## 👤 Betroffenenrechte — Technische Umsetzung

Alle Rechte müssen innerhalb von **30 Tagen** erfüllt werden.

### Recht auf Auskunft (Art. 15)

```
Button im Profil: "Meine Daten herunterladen"
→ System generiert ZIP mit:
   - Alle user_behavior_events als CSV
   - Coach Memory als JSON
   - Chat-Verläufe als TXT
   - Kursfortschritt als CSV
   - Zahlungshistorie als PDF
→ Download-Link per Email (gilt 24h)
→ Umsetzung: SuperAdmin kann auch manuell auslösen
```

### Recht auf Löschung (Art. 17)

```
Button im Profil: "Account und alle Daten löschen"
→ Bestätigung per Email-Code
→ Sofortige Löschung:
   - user_behavior_events
   - coach_memory
   - Chat-Verläufe
→ Anonymisierung (nicht Löschung) von:
   - Zahlungsdaten (gesetzliche Aufbewahrung)
   - Anonymisierte Statistiken (kein Personenbezug mehr)
→ Bestätigungs-Email an Nutzer
→ Audit-Log für SuperAdmin (Löschung dokumentiert)
```

### Recht auf Einschränkung (Art. 18) + Widerruf der Einwilligung

```
Button im Profil: "Personalisiertes Coaching deaktivieren"
→ coaching_tracking_consent = FALSE
→ Alle bestehenden Behavior-Events + Coach Memory löschen (optional)
→ Ab sofort: kein neues Tracking, Coach nur Chat-basiert
→ Keine Deaktivierung des Accounts nötig
```

### Recht auf Datenübertragbarkeit (Art. 20)

```
Gleicher Download-Button wie Auskunft (Art. 15)
Format: maschinenlesbar (JSON/CSV), nicht nur PDF
```

---

## 📄 Pflicht-Dokumente auf der Plattform

### Bei Registrierung (alle Pflicht, Zustimmung dokumentiert)

```
1. Nutzungsbedingungen (AGB)
   → Zustimmung mit Timestamp + IP + Version speichern

2. Datenschutzerklärung
   → Zustimmung mit Timestamp + IP + Version speichern

3. Auftragsverarbeitungsvertrag (AVV)
   → Für Kunden-Admins die selbst Daten ihrer Members verarbeiten
   → Digitale Signatur + PDF-Archivierung

4. Dienstleistungsvertrag
   → Digitale Signatur + PDF-Archivierung
```

### Datenschutzerklärung muss enthalten

```
- Verantwortlicher (glulando / Michael)
- Kontakt Datenschutzbeauftragter (falls erforderlich)
- Alle verarbeiteten Datenkategorien
- Alle KI-Anbieter mit Drittland-Transfer-Hinweis
- Behavioral Tracking — was, wie, warum
- Coach Memory — was, wie lange, warum
- Alle Betroffenenrechte mit Kontaktweg
- Cookie-Hinweis
- Änderungsvorbehalt + Versionierung
```

---

## 🍪 Cookies + Tracking

```
Technisch notwendige Cookies (keine Einwilligung nötig):
├── Session-Cookie (JWT)
├── CSRF-Token
└── Dark-Mode-Präferenz

Einwilligungspflichtige Cookies:
├── Analytics (falls eingesetzt — Matomo empfohlen, selbstgehostet)
└── Marketing-Pixel (falls eingesetzt)

Empfehlung: Matomo selbstgehostet auf glulando-Server
→ Kein Drittland-Transfer
→ IP-Anonymisierung aktivieren
→ Kein Cookie-Banner nötig wenn "Opt-out" angeboten wird
```

---

## 🏢 Kunden-Admins — Ihre DSGVO-Pflichten

Kunden-Admins die ihre eigene WebApp betreiben sind
**eigenverantwortliche Verantwortliche** für die Daten ihrer Members.

```
glulando stellt bereit:
├── AVV zwischen glulando und Kunden-Admin (Pflicht bei Registrierung)
├── Technische Lösch- und Export-Funktionen
├── Einwilligungs-Mechanismus (gleicher Flow wie oben)
└── Hinweis in Onboarding-Dokumentation

Kunden-Admin ist selbst verantwortlich für:
├── Eigene Datenschutzerklärung auf seiner WebApp
├── Impressum auf seiner WebApp
├── Einholung der Einwilligungen seiner Members
├── Beantwortung von Betroffenenanfragen seiner Members
└── Eigene AVVs mit seinen Drittanbietern (Digistore24, Stripe)

glulando haftet NICHT für DSGVO-Verstöße der Kunden-Admins.
Das muss im Dienstleistungsvertrag klar geregelt sein.
```

---

## ✅ DSGVO Launch-Checklist

```
Vor Launch zwingend erledigt:

LEGAL:
☐ Datenschutzerklärung erstellt + juristisch geprüft
☐ AGB / Nutzungsbedingungen erstellt + geprüft
☐ AVV-Template für Kunden-Admins erstellt
☐ Dienstleistungsvertrag-Template erstellt
☐ AVV mit Anthropic abgeschlossen
☐ AVV mit Google abgeschlossen
☐ AVV mit ElevenLabs abgeschlossen
☐ Impressum vorhanden

TECHNISCH:
☐ Einwilligungs-Screen im Onboarding implementiert
☐ consent_at + consent_version in DB gespeichert
☐ "Daten herunterladen" Button im Profil
☐ "Account löschen" Button im Profil
☐ "Tracking deaktivieren" Button im Profil
☐ Automatische Lösch-Cronjobs aktiv
☐ Alle Verträge als PDF archiviert (SuperAdmin)
☐ Double-Opt-in für Email-Anmeldungen

NACH LAUNCH:
☐ Prozess für Betroffenenanfragen definiert (wer antwortet, wie schnell)
☐ Datenpannen-Prozess definiert (72h Meldepflicht an Aufsichtsbehörde)
```

---

## 📞 Bei Datenpannen (Art. 33/34 DSGVO)

```
Frist: 72 Stunden nach Bekanntwerden → Meldung an Aufsichtsbehörde

Zuständige Behörde DACH:
Deutschland:  Landesbeauftragte je nach Bundesland
Österreich:   Datenschutzbehörde Wien
Schweiz:      EDÖB Bern

Interner Prozess:
1. Datenpanne entdeckt → sofort an Michael melden
2. Ausmaß einschätzen: Welche Daten, wie viele Nutzer
3. Wenn personenbezogene Daten betroffen → 72h-Uhr läuft
4. Betroffene Nutzer informieren (falls hohes Risiko)
5. Maßnahmen dokumentieren
6. Meldung an Behörde
```
