# MEMBER ONBOARDING — Magic Link + Email Integration
*Glulando Platform — Stand: 14. April 2026*

---

## Uebersicht

Dieses Dokument beschreibt das vollstaendige Member-Onboarding-System:
vom ersten Link-Klick bis zur Community-Mitgliedschaft — ohne klassische
Registrierung, ohne Passwort, DSGVO-konform dokumentiert.

---

## Warum dieses System?

| Klassische Registrierung | Magic Link Onboarding |
|---|---|
| Formular + Email-Bestaetigung | Ein Klick — sofort drin |
| 40-60% Abbruchrate | ~85-90% Completion |
| Double Opt-in Wartezeit | Sofortiger Zugang |
| Hohe Huerde fuer kalten Traffic | Niedrige Huerde — ideal fuer Ads |
| Kein Push moeglich vor Login | Push direkt beim Eintritt |

---

## Admin-Konfiguration

### Wo: Admin-Panel → Einstellungen → Onboarding

```
┌──────────────────────────────────────────────────┐
│  Onboarding-Einstellungen                        │
│                                                  │
│  Formular-Modus:                                 │
│  ● Magic Link  (nur Name + Checkboxen)           │
│  ○ Mit Email-Opt-in  (Name + Email + Checkboxen) │
│                                                  │
│  [Wenn Email-Opt-in gewaehlt:]                   │
│  Email-Anbieter: [KlickTipp         ▾]           │
│  API-Key:        [●●●●●●●●●●●●●●●●  ]            │
│  Listen-ID:      [12345             ]            │
│  Tag setzen:     [community_beitritt]            │
│                                                  │
│  [Speichern]                                     │
└──────────────────────────────────────────────────┘
```

### Invite Links verwalten: Admin-Panel → Members → Einladungslinks

```
┌──────────────────────────────────────────────────┐
│  Einladungslinks                    [+ Neu]      │
│                                                  │
│  Label           Link          Nutzung  Status   │
│  YouTube Kampagne [Kopieren]   142/∞    Aktiv ✅  │
│  Affiliate Max    [Kopieren]   38/∞     Aktiv ✅  │
│  Instagram Bio    [Kopieren]   67/∞     Aktiv ✅  │
│                                                  │
│  Jeder Link: [Statistiken] [Deaktivieren] [QR]  │
└──────────────────────────────────────────────────┘
```

---

## Technischer Flow

### Schritt 1 — Link-Aufruf

```
User klickt https://{subdomain}.glulando.de/join/{token}
        ↓
MagicLinkController::join()
        ↓
Token validieren:
├── Existiert in member_invite_links?
├── active = TRUE?
├── expires_at nicht ueberschritten?
└── use_count < max_uses (oder max_uses NULL)?
        ↓
Guest-Session in Cookie anlegen
        ↓
Community im Hintergrund sichtbar (verwischt)
Pop-up erscheint — nicht schliessbar
```

### Schritt 2 — Onboarding Pop-up

**Modus A (Magic Link):**
```
┌─────────────────────────────────────────┐
│  👋 Willkommen in der Community!        │
│                                         │
│  Dein Vorname:                          │
│  [_________________________________]    │
│                                         │
│  ☐ Ich akzeptiere die AGB             │ ← Pflicht
│  ☐ Ich stimme der KI-Analyse zu       │ ← Pflicht
│  ☐ Push Notifications aktivieren      │ ← Empfohlen
│                                         │
│  [Jetzt Community betreten →]          │
└─────────────────────────────────────────┘
```

**Modus B (Mit Email-Opt-in):**
```
┌─────────────────────────────────────────┐
│  👋 Willkommen in der Community!        │
│                                         │
│  Dein Vorname:                          │
│  [_________________________________]    │
│  Deine E-Mail:                          │
│  [_________________________________]    │
│                                         │
│  ☐ Ich akzeptiere die AGB             │ ← Pflicht
│  ☐ Ich stimme der KI-Analyse zu       │ ← Pflicht
│  ☐ Updates per E-Mail erhalten        │ ← Empfohlen
│  ☐ Push Notifications aktivieren      │ ← Empfohlen
│                                         │
│  [Jetzt Community betreten →]          │
└─────────────────────────────────────────┘
```

### Schritt 3 — Nach Klick auf Button

```
Pflichtfelder validieren (Name, AGB, KI-Consent)
        ↓
User-Account anlegen (name, invite_token, kein Passwort)
        ↓
Consent in member_consent_log speichern
(Timestamp + IP + User-Agent + was genau akzeptiert)
        ↓
[Wenn Push angehakt] → Browser-Push-Dialog triggern
[Wenn Email angehakt + Modus B] → EmailProviderService::subscribe()
        ↓
invite_links.use_count + 1
        ↓
Community vollstaendig sichtbar ✅
```

### Schritt 4 — Verzoegerter Push Prompt

Fuer Member die Push beim Onboarding NICHT aktiviert haben:

```
Trigger 1: 5 Minuten nach erstem Login (einmalig)
Trigger 2: Beim 2. Login-Tag (wenn Trigger 1 ignoriert)
Trigger 3: Wenn neuer Content erscheint (max. 1x pro Woche)

Pop-up:
┌────────────────────────────────────────┐
│  🔔 Du verpasst gerade etwas          │
│                                        │
│  Heute wurde ein neuer Einblick        │
│  gepostet — du hast ihn nicht          │
│  gesehen.                              │
│                                        │
│  Aktiviere Push Notifications und      │
│  verpasse nie wieder neue Inhalte.     │
│                                        │
│  [Jetzt aktivieren]  [Spaeter]        │
└────────────────────────────────────────┘
```

---

## Email-Anbieter Integration

### Unterstuetzte Anbieter

| Anbieter | Prioritaet | DACH-Relevanz | Double Opt-in |
|---|---|---|---|
| KlickTipp | ⭐⭐⭐ Hoch | Marktfuehrer DACH | Automatisch via API |
| Quentn | ⭐⭐⭐ Hoch | Coaches/Infopreneure | Konfigurierbar |
| ActiveCampaign | ⭐⭐ Mittel | International | Konfigurierbar |
| GetResponse | ⭐⭐ Mittel | International | Konfigurierbar |
| Brevo/Sendinblue | ⭐⭐ Mittel | Guenstig + DSGVO | Konfigurierbar |
| Mailchimp | ⭐ Niedrig | Wenig DACH | Konfigurierbar |
| Custom Webhook | Flexibel | Alle anderen | Manuell |

### Was Glulando sendet (pro Anbieter)

```
Name + Email → Eintrag in konfigurierte Liste
Tag setzen → z.B. "community_beitritt", "launch_juni_2026"
Source setzen → "glulando_magic_link"
```

Glulando ist **nur der Ausloeser** — die Email-Sequenz laeuft
vollstaendig im externen Tool des Admins. Keine Emails werden
von Glulando selbst verschickt (ausser System-Mails).

---

## Invite Link Statistiken

### Pro Link sichtbar im Admin-Panel

```
┌──────────────────────────────────────────────────────┐
│  Statistiken — "YouTube Kampagne"                    │
│                                                      │
│  Klicks gesamt:      847                             │
│  Beitritte:          142   → Conversion: 16,8%       │
│  Push aktiviert:     89    → 62,7% der Beitritte     │
│  Email opt-in:       71    → 50,0% der Beitritte     │
│                                                      │
│  Verlauf (letzte 30 Tage):  [Linien-Chart]           │
│                                                      │
│  Top-Tage: Mo 14.04 (23), Sa 12.04 (18), ...        │
└──────────────────────────────────────────────────────┘
```

---

## QR-Code Generator

Jeder Invite Link kann als QR-Code heruntergeladen werden.

**Anwendungsfaelle:**
- Offline-Events und Workshops
- Visitenkarten des Admins
- Praesentation Slides (letzter Slide mit QR)
- Instagram Story als Sticker-Ersatz

```
Admin-Panel → Einladungslinks → [QR]
→ PNG Download (1000x1000px, weisser Hintergrund)
→ SVG Download (skalierbar)
→ Mit Logo-Option (Admin-Logo in QR-Mitte)
```

---

## Member Account Upgrade

Member die ueber Magic Link beigetreten sind haben kein Passwort.
Sie koennen ihren Account spaeter "upgraden":

```
Member-Profil → "Account sichern"
→ Email-Adresse eingeben (falls noch nicht vorhanden)
→ Passwort setzen
→ Bestaetigung per Email
→ Account ist nun vollstaendig — kann sich auch klassisch einloggen
```

**Warum wichtig:** Retention. Member ohne Passwort koennen
die Community nur ueber ihren Browser/Cookie erreichen.
Nach Cookie-Loeschung ist der Zugang weg — frustrierend.

---

## Webhook bei Member-Beitritt (fuer externe Tools)

Fuer Admins die Tools nutzen die nicht auf der Anbieter-Liste stehen:

```
Admin-Panel → Einstellungen → Onboarding → Webhook URL
→ [https://mein-tool.de/webhook/glulando  ]
→ [Speichern + Testen]
```

Glulando sendet bei jedem Beitritt:
```json
{
  "event": "member_joined",
  "timestamp": "2026-06-11T19:03:42Z",
  "webapp_id": 42,
  "member": {
    "name": "Max Mustermann",
    "email": "max@example.com",
    "invite_token": "abc123",
    "invite_label": "YouTube Kampagne",
    "push_subscribed": true,
    "email_opted_in": true
  }
}
```

---

## Datenbankschema

```sql
-- Invite Links
CREATE TABLE member_invite_links (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id INT NOT NULL,
    token VARCHAR(64) NOT NULL UNIQUE,
    label VARCHAR(255),
    created_by INT NOT NULL,
    expires_at TIMESTAMP NULL,
    max_uses INT NULL,
    use_count INT DEFAULT 0,
    active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT NOW()
);

-- Consent Log (DSGVO-Nachweis)
CREATE TABLE member_consent_log (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    user_id BIGINT NOT NULL,
    webapp_id INT NOT NULL,
    invite_token VARCHAR(64) NULL,
    consent_agb BOOLEAN DEFAULT FALSE,
    consent_ki_tracking BOOLEAN DEFAULT FALSE,
    consent_push BOOLEAN DEFAULT FALSE,
    consent_email BOOLEAN DEFAULT FALSE,
    email_provider VARCHAR(50) NULL,
    ip_address VARCHAR(45),
    user_agent TEXT,
    consented_at TIMESTAMP DEFAULT NOW()
);

-- Push Prompt Tracking
ALTER TABLE users ADD COLUMN push_prompted_at TIMESTAMP NULL;
ALTER TABLE users ADD COLUMN push_prompt_count INT DEFAULT 0;

-- Admin Onboarding Settings
ALTER TABLE webapp_settings ADD COLUMN onboarding_mode
    ENUM('magic_link','email_optin') DEFAULT 'magic_link';
ALTER TABLE webapp_settings ADD COLUMN email_provider_slug VARCHAR(50) NULL;
ALTER TABLE webapp_settings ADD COLUMN email_provider_list_id VARCHAR(255) NULL;
ALTER TABLE webapp_settings ADD COLUMN email_provider_tag VARCHAR(255) NULL;
ALTER TABLE webapp_settings ADD COLUMN onboarding_webhook_url VARCHAR(500) NULL;
```

---

## Neue Dateien (Uebersicht)

```
src/controllers/
    MagicLinkController.php         (~150 Zeilen)
    AdminInviteController.php       (~120 Zeilen)

src/services/
    EmailProviderService.php        (~200 Zeilen)
    InviteStatsService.php          (~80 Zeilen)

public/views/join/
    onboarding.php                  (~80 Zeilen)

public/assets/js/
    magic-link-onboarding.js       (~200 Zeilen)
    push-prompt.js                 (~80 Zeilen)
    admin-invite-links.js          (~150 Zeilen)
```

---

## Neue Routes

```
GET  /join/{token}                          → MagicLinkController::join()
POST /join/{token}/complete                 → MagicLinkController::complete()
GET  /admin/members/invite-links            → AdminInviteController::index()
POST /admin/members/invite-links            → AdminInviteController::create()
POST /admin/members/invite-links/{id}/toggle → AdminInviteController::toggle()
GET  /admin/members/invite-links/{id}/stats → AdminInviteController::stats()
GET  /admin/members/invite-links/{id}/qr   → AdminInviteController::qr()
```

---

## DSGVO-Hinweise

1. **Kopplungsverbot (Art. 7 Abs. 4 DSGVO):** Push und Email-Einwilligung
   duerfen NICHT als Pflichtbedingung fuer den Community-Zugang gesetzt werden.
   Beide Checkboxen sind "empfohlen" — Zugang muss auch ohne moeglich sein.

2. **Einwilligung muss freiwillig sein:** Separate Checkboxen pro Zweck.
   Keine vorausgefuellten Checkboxen. Aktives Opt-in Pflicht.

3. **Dokumentationspflicht:** Jede Einwilligung wird mit Timestamp,
   IP-Adresse und User-Agent in member_consent_log gespeichert.

4. **Widerruf:** Member koennen Push jederzeit im Browser deaktivieren.
   Email-Abmeldung ueber Abmeldelink im externen Email-Tool des Admins.

5. **Empfehlung:** AGB-Text und KI-Consent-Formulierung einmalig von einem
   Datenschutzanwalt pruefen lassen vor Launch (ca. 300-500 EUR).
