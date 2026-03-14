# KI-Telefonie — Implementierungsstatus

> Zuletzt aktualisiert: 2026-03-14

## Status: ✅ Feature-Complete — nur noch DSGVO-DPAs + Frontend-Feinschliff vor Go-Live

---

## Architektur-Übersicht

```
Member                          Admin
  │                               │
  ├─ 📞 Chat-Button              ├─ Provider Config (Retell/Vapi/Bland)
  │   ├─ Consent-Dialog           ├─ Test-Call
  │   ├─ Credit-Check             ├─ Outbound Call (mit Consent-Check)
  │   └─ WebRTC Call              ├─ Batch-Calls (10 Leads)
  │                               ├─ Scheduled Calls (Cron stündlich)
  ├─ Profil > Datenschutz        ├─ Call-Historie + Stats
  │   ├─ 7 granulare Toggles     └─ Consent-Übersicht aller Members
  │   └─ Daten löschen (DSGVO)
  │
  ├─ Onboarding: opt. Consent    Admin-Sidebar: "📞 Telefonie"
  └─ Anruf-Historie              Admin-Dashboard: Discovery-Widget
```

---

## ✅ ERLEDIGT

### Discovery Layer

| Komponente | Version | Commit | Was passiert |
|------------|---------|--------|-------------|
| `TelephonyDiscoveryService` | v1.0 | b76b0ae | `isConfigured()`, `getWizardHint()`, `getWizardPromptBlock()` |
| `ChatController` | v4.7 | df7a262 | KI-Agent weiß über Telefonie (Coach/Sales/Support) |
| `WebinarWizardController` | v3.3 | 1794b89 | Hint in Summary + Prompt-Injection |
| `LandingPageWizardController` | v8.4 | 079b57c | Hint in Summary |
| `CourseWizardController` | v3.2 | 76138a1 | Hint in Voice-Transition + Prompt-Injection |
| `VslWizardController` | v3.3 | 441da56 | Hint in Final-Confirm + Prompt-Injection |
| `sidebar-patches.js` | v21 | 5e7a348 | Admin-Sidebar "📞 Telefonie" + Dashboard-Widget + `/admin/telephony` Route |
| `member-onboarding-v2.js` | v2.1 | b7c0775 | Optionaler Telefonie-Consent nach Quick-Win |

### Cron-Jobs

| Job | Frequenz | Commit | Was passiert |
|-----|----------|--------|-------------|
| `processScheduledCalls()` | Stündlich | 0b8d286 | Pending Calls: Consent→Credit→Provider→Execute (max 20/Stunde, 3 Retries) |
| `cleanupTelephonyData()` | Täglich | 0b8d286 | Recordings NULL nach 30d, Transcripts NULL nach 90d, Widerrufene Consents sofort |

### Datenbank (3 Tabellen)

| Tabelle | Spalten |
|---------|---------|
| `telephony_calls` | direction, call_type (13), sentiment, consent_verified, recording_url, transcript, cost_provider, purpose (14) |
| `telephony_consents` | 7 consent_types, granted, revoked_at |
| `telephony_scheduled_calls` | 10 call_types, status (pending/executed/failed/no_consent), retry_count, max 3 |

### Credit-Preise (22 Features, ~80% Marge)

| Feature | Credits | Marge |
|---------|---------|-------|
| phone_call_min | 5 | 81% |
| phone_call_inbound/outbound | 4/5 | 81% |
| phone_followup | 12 | 81% |
| phone_lead_qualify | 17 | 81% |
| phone_appointment | 20 | 81% |
| phone_batch_10 | 45 | 81% |
| phone_coaching_15/30 | 112/222 | 81% |
| phone_number_monthly | 112 | 80% |
| (+ 12 weitere) | 1-167 | 80-81% |

### Backend

| Datei | Version |
|-------|---------|
| `TelephonyController.php` | v3.0 |
| `TelephonyDiscoveryService.php` | v1.0 |
| `RetellAdapter.php` / `VapiAdapter.php` / `BlandAdapter.php` | v1.0 |
| `src/cron/run.php` | v1.3 |

### Frontend

| Datei | Version | Funktion |
|-------|---------|----------|
| `admin-telephony.js` | v2.0 | Provider-Config, Test-Call, Historie |
| `sidebar-patches.js` | v21 | Sidebar + Dashboard-Widget + Route |
| `member-telephony-consent.js` | v1.0 | 7 Toggles, DSGVO-Lösch-Button |
| `member-telephony-chat.js` | v1.0 | 📞 Button, Consent-Dialog, Retell WebRTC |
| `member-onboarding-v2.js` | v2.1 | Opt-in Telefonie-Consent |

### Routes

**Admin:** config, test, call, batch, schedule, agents, calls, costs, stats, consents
**Member:** consents, call, my-calls, delete-data
**Webhooks:** retell, vapi, bland

---

## ⏳ VOR GO-LIVE

### Frontend-Feinschliff
- [ ] Consent-Panel in Member-Profil einbinden
- [ ] Retell Web SDK laden (`<script>`)
- [ ] Admin: Rechtlicher Hinweis beim erstmaligen Aktivieren

### DSGVO
- [ ] DPAs mit Retell/Vapi/Bland abschließen
- [ ] AVV-Template aktualisieren
- [ ] Verarbeitungsverzeichnis aktualisieren

---

## Revenue-Projektion

| WebApps | Credits/Monat | Umsatz | Netto-Marge |
|---------|--------------|--------|-------------|
| 50 | ~500 Cr | €2.250 | ~€1.050 (47%) |
| 200 | ~500 Cr | €9.000 | ~€4.200 (47%) |
| 500 | ~500 Cr | €22.500 | ~€10.500 (47%) |
