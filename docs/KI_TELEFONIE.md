# KI-Telefonie — Implementierungsstatus

> Zuletzt aktualisiert: 2026-03-14

## Status: ✅ Backend komplett, Frontend Basis steht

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
- `call()`: Consent-Check VOR Anruf + Pflicht-KI-Ansage ("Hallo, hier ist X, ein KI-Assistent")
- `schedule()`: Consent-Check für geplante Anrufe
- `memberUpdateConsent()` / `memberGetConsents()`: Member verwaltet eigene Einwilligungen
- `memberStartCall()`: Inbound mit Consent + Credit-Check
- `memberDeleteData()`: Art. 17 DSGVO (Transkripte + Recordings löschen)

Admin-Features:
- Provider-Config (Retell, Vapi, Bland)
- Test-Call, Agent-Liste
- Outbound Call mit Consent-Check
- Batch-Calls (10 Leads)
- Scheduled Calls (planen, stornieren)
- Stats (Sentiment, By-Type, Credits)
- Consent-Übersicht aller Members

### Routes

**Admin** (`routes-admin-engagement.php` v1.1):
```
GET    /telephony/providers
GET    /telephony/agents
GET    /telephony/config
POST   /telephony/config
POST   /telephony/test
POST   /telephony/call
GET    /telephony/calls
POST   /telephony/batch
GET    /telephony/costs
GET    /telephony/stats
POST   /telephony/schedule
GET    /telephony/scheduled
DELETE /telephony/scheduled/{id}
GET    /telephony/consents
```

**Member** (`routes-member.php` v2.6):
```
GET    /telephony/consents
POST   /telephony/consents
POST   /telephony/call
GET    /telephony/my-calls
POST   /telephony/delete-data
```

**Webhooks** (`routes-public.php` v5.1):
```
POST   /webhooks/retell
POST   /webhooks/vapi
POST   /webhooks/bland
```

### Provider-Adapter

| Datei | Provider |
|-------|----------|
| `src/services/Adapters/RetellAdapter.php` | Retell AI |
| `src/services/Adapters/VapiAdapter.php` | Vapi AI |
| `src/services/Adapters/BlandAdapter.php` | Bland AI |

### Frontend

| Datei | Funktion |
|-------|----------|
| `admin-telephony.js` | Provider-Karten, Config-Formular, Test-Call, Anruf-Historie |
| `member-telephony-consent.js` | 7 granulare Toggle-Switches, DSGVO-Lösch-Button |
| `member-telephony-chat.js` | 📞 Button im Chat, Consent-Dialog, Call-Timer-Bar, Retell WebRTC |

---

## ⏳ NOCH OFFEN

### Frontend-Verfeinerungen
- [ ] Consent-Panel in Member-Profil einbinden (Container `telephony-consent-panel` muss in Profil-Page gerendert werden)
- [ ] Retell Web SDK laden (`<script src="retell-web-sdk">`)
- [ ] Admin: Rechtlicher Hinweis-Dialog beim erstmaligen Aktivieren der Telefonie
- [ ] Admin: Datenschutzerklärungs-Template zum Download

### Discovery-Touchpoints
- [ ] Admin-Dashboard Widget: "📞 Telefonie einrichten"
- [ ] Admin-Sidebar: Eigener Menüpunkt "Telefonie"
- [ ] KI-Coach System-Prompt: Agent weiß über Telefonie Bescheid
- [ ] Member-Onboarding: Telefonie-Consent als optionaler Schritt

### Cron-Jobs
- [ ] Scheduled Calls ausführen (telephony_scheduled_calls WHERE status='pending' AND scheduled_at <= NOW())
- [ ] DSGVO-Löschfristen (Transkripte nach 90 Tagen, Recordings nach 30 Tagen)

### DSGVO Checkliste (vor Go-Live)
- [ ] DPAs mit Retell/Vapi/Bland abschließen
- [ ] AVV-Template für Admins aktualisieren
- [ ] Verarbeitungsverzeichnis aktualisieren

---

## Revenue-Projektion

| WebApps | Credits/Monat | Umsatz | Netto-Marge |
|---------|--------------|--------|-------------|
| 50 | ~500 Cr | €2.250 | ~€1.050 (47%) |
| 200 | ~500 Cr | €9.000 | ~€4.200 (47%) |
| 500 | ~500 Cr | €22.500 | ~€10.500 (47%) |

---

## Consent-Flow (DSGVO-Kern)

```
OUTBOUND (KI ruft Member an):
1. Admin will Anruf starten → Controller prüft CONSENT_MAP
2. call_type = 'followup' → braucht 'outbound_followup' Consent
3. hasConsent(userId, 'outbound_followup') → telephony_consents Tabelle
4. Kein Consent → 403 "Member hat keine Einwilligung"
5. Consent vorhanden → Anruf startet mit Pflicht-Ansage

INBOUND (Member ruft KI an):
1. Member klickt 📞 im Chat
2. Prüfung: Hat Consent 'inbound_calls'?
3. Nein → Consent-Dialog (Checkbox + DSGVO-Text)
4. Member stimmt zu → Consent gespeichert + Anruf startet
5. Credit-Check → 4 Cr/Min

CONSENT WIDERRUFEN:
1. Member → Profil > Datenschutz > KI-Telefonie
2. Toggle auf OFF → revoked_at wird gesetzt
3. Geplante Anrufe → status = 'no_consent'
4. "Alle Daten löschen" → Transkripte + Recordings = NULL
```
