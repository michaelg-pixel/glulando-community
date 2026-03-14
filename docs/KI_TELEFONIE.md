# KI-Telefonie — Implementierungsstatus

> Zuletzt aktualisiert: 2026-03-14

## Status: ✅ Backend komplett, Discovery in allen Wizards + Agent aktiv

---

## Architektur-Übersicht

```
Member                          Admin
  │                               │
  ├─ 📞 Chat-Button              ├─ Provider Config (Retell/Vapi/Bland)
  │   ├─ Consent-Dialog           ├─ Test-Call
  │   ├─ Credit-Check             ├─ Outbound Call (mit Consent-Check)
  │   └─ WebRTC Call              ├─ Batch-Calls (10 Leads)
  │                               ├─ Scheduled Calls
  ├─ Profil > Datenschutz        ├─ Call-Historie + Stats
  │   ├─ 7 granulare Toggles     └─ Consent-Übersicht aller Members
  │   └─ Daten löschen (DSGVO)
  │
  └─ Anruf-Historie
```

---

## ✅ ERLEDIGT

### Discovery Layer (Telefonie wird kontextuell sichtbar)

| Komponente | Version | Commit | Was passiert |
|------------|---------|--------|-------------|
| `TelephonyDiscoveryService` | v1.0 | b76b0ae | Zentraler Service: `isConfigured()`, `getWizardHint()`, `getWizardPromptBlock()` |
| `ChatController` | v4.7 | df7a262 | KI-Agent weiß über Telefonie Bescheid (Coach/Sales/Support-Rollen) |
| `WebinarWizardController` | v3.3 | 1794b89 | Telefonie-Hint in Summary + Prompt-Injection in `aiInterpret()`/`aiRespond()` |
| `LandingPageWizardController` | v8.4 | 079b57c | Telefonie-Hint in Summary (KI-Sales-Hotline auf LP) |
| `CourseWizardController` | v3.2 | 76138a1 | Telefonie-Hint in Voice-Transition + Prompt-Injection in `aiRespond()` |
| `VslWizardController` | v3.3 | 441da56 | Telefonie-Hint in Final-Confirm + Prompt-Injection in `aiRespond()` |

**Prinzip:** Telefonie ist kein separates Feature zum Suchen. Es wird kontextuell dort sichtbar wo es Sinn ergibt. SuperAdmin richtet es ein → KI entdeckt es → Admins/Members nutzen es.

**Wizard-Hints (nur 1x pro Durchlauf, nur wenn konfiguriert):**
- Webinar: "Follow-Up-Anrufe an Nicht-Käufer steigern Conversion um 30%"
- Landing Page: "KI-Sales-Hotline auf deiner LP kann Besucher direkt beraten"
- Kurs: "Feedback-Anrufe nach Kursabschluss steigern Zufriedenheit"
- VSL: "Exit-Intent-Anrufe an VSL-Abbrecher holen verlorene Leads zurück"

### Datenbank (3 Tabellen)

| Tabelle | Status | Spalten |
|---------|--------|---------|
| `telephony_calls` | ✅ Live | direction, call_type (13 ENUMs), sentiment, consent_verified, recording_url, cost_provider, purpose (14 ENUMs) |
| `telephony_consents` | ✅ Live | 7 consent_types (inbound_calls, outbound_reminder, outbound_followup, outbound_sales, outbound_accountability, call_recording, call_transcript) |
| `telephony_scheduled_calls` | ✅ Live | 10 call_types, status inkl. 'no_consent', retry_count |

### Credit-Preise (22 Features, ~80% Marge)

| Feature | Credits | API-Kosten | Marge |
|---------|---------|-----------|-------|
| phone_call_min | 5 | €0,085 | 81% |
| phone_call_inbound | 4 | €0,07 | 81% |
| phone_call_outbound | 5 | €0,085 | 81% |
| phone_call_3min | 15 | €0,255 | 81% |
| phone_followup | 12 | €0,21 | 81% |
| phone_lead_qualify | 17 | €0,29 | 81% |
| phone_appointment | 20 | €0,35 | 81% |
| phone_batch_10 | 45 | €0,80 | 81% |
| phone_webinar_followup | 14 | €0,25 | 81% |
| phone_vsl_exit | 8 | €0,13 | 81% |
| phone_winback | 14 | €0,25 | 81% |
| phone_accountability | 6 | €0,10 | 81% |
| phone_feedback | 14 | €0,25 | 81% |
| phone_group_warmup | 4 | €0,07 | 81% |
| phone_sales_hotline | 8 | €0,13 | 81% |
| phone_coaching_15 | 112 | €2,00 | 81% |
| phone_coaching_30 | 222 | €4,00 | 81% |
| phone_number_monthly | 112 | €2,00 | 80% |
| phone_accountability_30d | 167 | €3,00 | 80% |
| phone_reminder | 4 | €0,07 | 81% |
| phone_scheduled | 1 | €0,01 | ~80% |
| phone_transcript | 2 | €0,03 | ~80% |

### Backend — TelephonyController v3.0

**Datei:** `src/controllers/TelephonyController.php`

DSGVO-Features:
- `CONSENT_MAP`: Jeder Call-Type → required consent_type
- `hasConsent()`: Prüft telephony_consents vor jedem Outbound
- `call()`: Consent-Check VOR Anruf + Pflicht-KI-Ansage
- `schedule()`: Consent-Check für geplante Anrufe
- `memberUpdateConsent()` / `memberGetConsents()`: Member verwaltet eigene Einwilligungen
- `memberStartCall()`: Inbound mit Consent + Credit-Check
- `memberDeleteData()`: Art. 17 DSGVO

### Routes

**Admin** (`routes-admin-engagement.php` v1.1):
```
GET/POST /telephony/config, /telephony/test, /telephony/call
GET      /telephony/providers, /telephony/agents, /telephony/calls, /telephony/costs, /telephony/stats, /telephony/consents
POST     /telephony/batch, /telephony/schedule
GET      /telephony/scheduled
DELETE   /telephony/scheduled/{id}
```

**Member** (`routes-member.php` v2.6):
```
GET/POST /telephony/consents, /telephony/call
GET      /telephony/my-calls
POST     /telephony/delete-data
```

**Webhooks** (`routes-public.php` v5.1):
```
POST /webhooks/retell, /webhooks/vapi, /webhooks/bland
```

### Frontend

| Datei | Funktion |
|-------|----------|
| `admin-telephony.js` | Provider-Karten, Config, Test-Call, Historie |
| `member-telephony-consent.js` | 7 granulare Toggles, DSGVO-Lösch-Button |
| `member-telephony-chat.js` | 📞 Button, Consent-Dialog, Call-Timer, Retell WebRTC |

---

## ⏳ NOCH OFFEN

### Frontend-Verfeinerungen
- [ ] Consent-Panel in Member-Profil einbinden
- [ ] Retell Web SDK laden
- [ ] Admin: Rechtlicher Hinweis-Dialog beim erstmaligen Aktivieren

### Discovery-Touchpoints (verbleibend)
- [x] ~~KI-Agent System-Prompt~~ → ChatController v4.7
- [x] ~~Wizard-Hints (alle 4 Wizards)~~ → v3.2/v3.3/v8.4
- [ ] Admin-Dashboard Widget: "📞 Telefonie einrichten"
- [ ] Admin-Sidebar: Eigener Menüpunkt "Telefonie"
- [ ] Member-Onboarding: Telefonie-Consent als optionaler Schritt

### Cron-Jobs
- [ ] Scheduled Calls ausführen
- [ ] DSGVO-Löschfristen (Transkripte 90d, Recordings 30d)

### DSGVO (vor Go-Live)
- [ ] DPAs mit Retell/Vapi/Bland
- [ ] AVV-Template aktualisieren
- [ ] Verarbeitungsverzeichnis aktualisieren

---

## Revenue-Projektion

| WebApps | Credits/Monat | Umsatz | Netto-Marge |
|---------|--------------|--------|-------------|
| 50 | ~500 Cr | €2.250 | ~€1.050 (47%) |
| 200 | ~500 Cr | €9.000 | ~€4.200 (47%) |
| 500 | ~500 Cr | €22.500 | ~€10.500 (47%) |
