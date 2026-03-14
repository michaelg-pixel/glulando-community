# KI-Telefonie — Implementierungsstatus

> Zuletzt aktualisiert: 2026-03-14

## Status: ✅ Feature-Complete — nur noch DSGVO-DPAs (rechtlich) vor Go-Live

---

## Architektur-Übersicht

```
Member                          Admin
  │                               │
  ├─ 📞 Chat-Button              ├─ Provider Config (Retell/Vapi/Bland)
  │   ├─ Consent-Dialog           ├─ Legal Notice (Erstaktivierung)
  │   ├─ Credit-Check             ├─ Test-Call
  │   └─ WebRTC Call (Retell)     ├─ Outbound Call (mit Consent-Check)
  │                               ├─ Batch-Calls (10 Leads)
  ├─ Profil > Consent-Panel      ├─ Scheduled Calls (Cron stündlich)
  │   ├─ 7 granulare Toggles     ├─ Call-Historie + Stats
  │   └─ Daten löschen (DSGVO)   └─ Consent-Übersicht aller Members
  │
  ├─ Onboarding: opt. Consent    Admin-Sidebar: "📞 Telefonie"
  └─ Anruf-Historie              Admin-Dashboard: Discovery-Widget
```

---

## ✅ ALLES ERLEDIGT

### Discovery Layer

| Komponente | Version | Commit |
|------------|---------|--------|
| `TelephonyDiscoveryService` | v1.0 | b76b0ae |
| `ChatController` | v4.7 | df7a262 |
| `WebinarWizardController` | v3.3 | 1794b89 |
| `LandingPageWizardController` | v8.4 | 079b57c |
| `CourseWizardController` | v3.2 | 76138a1 |
| `VslWizardController` | v3.3 | 441da56 |
| `sidebar-patches.js` | v21 | 5e7a348 |
| `member-onboarding-v2.js` | v2.1 | b7c0775 |

### Cron-Jobs

| Job | Frequenz | Commit |
|-----|----------|--------|
| `processScheduledCalls()` | Stündlich | 0b8d286 |
| `cleanupTelephonyData()` | Täglich | 0b8d286 |

### Frontend (komplett)

| Datei | Version | Commit | Funktion |
|-------|---------|--------|----------|
| `admin-telephony.js` | v2.1 | beb4914 | Provider-Config, Test-Call, Historie, **Legal Notice** |
| `sidebar-patches.js` | v21 | 5e7a348 | Sidebar + Dashboard-Widget + `/admin/telephony` Route |
| `member-telephony-consent.js` | v1.0 | — | 7 Toggles, DSGVO-Lösch-Button |
| `member-telephony-chat.js` | v1.1 | 892f57c | 📞 Button, Consent-Dialog, **Retell SDK lazy-load** |
| `member-onboarding-v2.js` | v2.1 | b7c0775 | Opt-in Telefonie-Consent |
| `pages.js` | v1.8 | 90cdc60 | **Consent-Panel im Member-Profil** |

### Backend

| Datei | Version |
|-------|---------|
| `TelephonyController.php` | v3.0 |
| `TelephonyDiscoveryService.php` | v1.0 |
| `RetellAdapter / VapiAdapter / BlandAdapter` | v1.0 |
| `src/cron/run.php` | v1.3 |

### Datenbank (3 Tabellen)

`telephony_calls`, `telephony_consents`, `telephony_scheduled_calls`

### Credit-Preise

22 Features, ~80% Marge (4-222 Credits pro Aktion)

---

## ⏳ NUR NOCH RECHTLICH (kein Code)

- [ ] DPAs mit Retell/Vapi/Bland abschließen
- [ ] AVV-Template aktualisieren
- [ ] Verarbeitungsverzeichnis aktualisieren
- [ ] Datenschutzerklärung um Telefonie-Abschnitt ergänzen

---

## Revenue-Projektion

| WebApps | Credits/Monat | Umsatz | Netto-Marge |
|---------|--------------|--------|-------------|
| 50 | ~500 Cr | €2.250 | ~€1.050 (47%) |
| 200 | ~500 Cr | €9.000 | ~€4.200 (47%) |
| 500 | ~500 Cr | €22.500 | ~€10.500 (47%) |
