# 🔄 MASTER UPDATE — glulando.de
*Stand: Februar 2026 — Ergänzungen & Korrekturen*

---

## 📌 WIE DIESES DOKUMENT FUNKTIONIERT

Bei Konflikten gilt: **MASTER_UPDATE.md hat Vorrang.**

---

# 🔴 TEIL 1 — KORREKTUREN

---

## KORREKTUR 1 — E-Mail Provider
**Falsch überall:** Mailgun → **Korrekt:** Mailjet

```
- Transaktionale Emails:  Mailjet SMTP / API
- Marketing-Emails:       Mailjet Campaigns
- Webhook-Endpoint:       POST https://glulando.de/webhooks/mailjet
- DB-Feld:                mailjet_api_key in webapp_api_configs
```

---

## KORREKTUR 2 — Credit-Preise (korrigiert)

| Paket  | Credits | Preis  | Pro Credit |
|--------|---------|--------|------------|
| Small  | 100     | €12    | €0,12      |
| Medium | 300     | €27    | €0,09      |
| Large  | 1000    | €75    | €0,075     |
| XL     | 3000    | €189   | €0,063     |

**Credits sind immer ganzzahlig. Stripe nimmt 1,4% + €0,25 — Small €9 wäre defizitär.**

---

## KORREKTUR 3 — tenant_id vs. webapp_id — VOLLSTÄNDIGE MIGRATION

> ⚠️ **BLOCKER: Muss als ERSTES gelöst werden bevor weitere Features gebaut werden.**
> Alles andere baut auf dieser Grundlage auf.

### Klärung

```
tenant_id  = der KUNDE (Person die glulando gekauft hat)
             → Login, Rechnungen, Verträge, API-Keys
             → 1 Kunde kann mehrere WebApps haben

webapp_id  = die WEBAPP (das Produkt/Community des Kunden)
             → Alle Inhalte, Members, Credits, Settings

Tabellen mit tenant_id die auf webapp_id umgestellt werden müssen:
→ posts, courses, webinars, members, credits, sessions,
  ai_provider_configs, gamification, behavior_events — ALLE
  
Tabellen die tenant_id BEHALTEN:
→ tenants (= Kunden-Account)
→ users (user gehört zu tenant)
→ webapp_api_configs (API-Keys des Kunden)
```

### Migrations-SQL (einmalig ausführen)

```sql
-- SCHRITT 1: Sicherstellen dass webapp_id Spalte existiert wo sie fehlt
-- (bereits korrekte Tabellen überspringen)

-- SCHRITT 2: Bestehende tenant_id-Werte auf webapp_id mappen
-- (nur wenn Spalte noch tenant_id heißt)
-- Beispiel für 'posts' Tabelle:

ALTER TABLE posts
  ADD COLUMN webapp_id BIGINT NULL AFTER tenant_id,
  ADD INDEX idx_webapp (webapp_id);

-- Mapping: tenant → ihre erste webapp
UPDATE posts p
JOIN webapps w ON w.tenant_id = p.tenant_id
SET p.webapp_id = w.id
WHERE p.webapp_id IS NULL;

-- Nach Verifikation: NOT NULL setzen und alten Key droppen
ALTER TABLE posts
  MODIFY COLUMN webapp_id BIGINT NOT NULL,
  DROP INDEX IF EXISTS idx_tenant,
  DROP COLUMN tenant_id;

-- SCHRITT 3: Foreign Key setzen
ALTER TABLE posts
  ADD CONSTRAINT fk_posts_webapp
  FOREIGN KEY (webapp_id) REFERENCES webapps(id) ON DELETE CASCADE;
```

### Migrations-Checkliste

```
Für JEDE der folgenden Tabellen: Schritte 1-3 oben ausführen

[ ] posts
[ ] courses
[ ] course_lessons
[ ] course_enrollments
[ ] webinars
[ ] webinar_registrations
[ ] members / webapp_users
[ ] credit_ledger
[ ] credit_packages
[ ] ai_provider_configs
[ ] user_gamification
[ ] user_behavior_events
[ ] ai_reaction_rules
[ ] coach_memory
[ ] push_subscriptions
[ ] conversion_events
[ ] free_user_nurture
[ ] custom_domains

Tabellen die tenant_id BEHALTEN (nicht anfassen):
[x] tenants           ← das IST die Kunden-Tabelle
[x] users             ← user.tenant_id = welchem Kunden gehört der User
[x] webapp_api_configs ← API-Keys gehören zum Tenant, nicht zur WebApp
```

### PHP-Code-Änderung (überall im Backend)

```php
// FALSCH — wird überall gesucht und ersetzt:
WHERE tenant_id = ?

// RICHTIG:
WHERE webapp_id = ?

// Suche im Backend nach:
// grep -r "tenant_id" /var/www/glulando/app/ --include="*.php"
// → Jede Fundstelle einzeln prüfen:
//   - Feature-Tabelle → webapp_id
//   - User/Billing-Tabelle → tenant_id behalten
```

### Verifikation nach Migration

```sql
-- Check: Keine Feature-Tabelle hat noch tenant_id als Haupt-Key
SELECT TABLE_NAME, COLUMN_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'glulando'
  AND COLUMN_NAME = 'tenant_id'
  AND TABLE_NAME NOT IN ('tenants', 'users', 'webapp_api_configs');
-- Ergebnis sollte leer sein.

-- Check: Alle webapp_ids sind gültig (kein NULL, kein orphan)
SELECT COUNT(*) as orphans FROM posts
WHERE webapp_id NOT IN (SELECT id FROM webapps);
-- Ergebnis sollte 0 sein.
```

---

## KORREKTUR 4 — Custom Domain SSL

```
Kunden-eigene Domains brauchen Einzel-Zertifikate:
- acme.sh getriggert für spezifische Domain
- Let's Encrypt Einzel-Zertifikat (~60 Sekunden)
- Nginx-Config dynamisch generiert
- Cronjob für Renewal alle 60 Tage
```

---

## KORREKTUR 5 — Webinar-Modi (Rechtssicherheit DACH)

```
MODUS 1: Aufzeichnung (ehrlich, kein Risiko)
MODUS 2: Just-in-Time Session (Standard — startet alle X Stunden neu)
MODUS 3: Live-ähnliches Erlebnis (Pflicht-Disclaimer im Footer)
```

---

# 🟡 TEIL 2 — ERGÄNZUNGEN

---

## ERGÄNZUNG 1 — Kernphilosophie
Glulando ist KEIN Kurs-Tool — universeller Online-Business-Builder.
KI analysiert jede Idee und setzt sie mit verfügbaren APIs um.

## ERGÄNZUNG 2 — Google TTS (dritte Voice-Option)

| Feature       | ElevenLabs | OpenAI TTS | Google TTS |
|---------------|------------|------------|------------|
| 10 Min Voice  | 6 Credits  | 3 Credits  | 1 Credit   |
| 30 Min Voice  | 28 Credits | 8 Credits  | 4 Credits  |

## ERGÄNZUNG 3 — Behavioral AI Engine
KI reagiert automatisch auf Verhalten (Video abgebrochen, inaktiv, etc.)
Benötigt kritische Datenmasse → Phase 3b nach Launch.

## ERGÄNZUNG 4 — Coach Memory
Persistentes Gedächtnis über Sessions:
```sql
CREATE TABLE coach_memory (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    user_id BIGINT NOT NULL,
    webapp_id BIGINT NOT NULL,         -- webapp_id, NICHT tenant_id
    memory_key VARCHAR(100) NOT NULL,
    memory_value TEXT,
    created_at TIMESTAMP DEFAULT NOW(),
    updated_at TIMESTAMP DEFAULT NOW() ON UPDATE NOW(),
    INDEX idx_user_webapp (user_id, webapp_id)
);
```

## ERGÄNZUNG 5 — Web Push (eigener VAPID-Key)
Kein Drittanbieter, DSGVO-konform, kostenlos.

## ERGÄNZUNG 6 — Onboarding-Flow
KI-geführt, max. 3 Fragen, Quick Win in 15 Minuten.

## ERGÄNZUNG 8 — Gamification (Post-Launch)
XP, Streaks, Badges, Leaderboard — nach Launch als Feature-Release.

## ERGÄNZUNG 9 — Nachbar-Erfolge Benachrichtigung (Post-Launch)
"Sarah aus deiner Nische hat heute ihren ersten Kurs verkauft."
Psychologisch extrem wirksam. Kein Wettbewerber hat das.

## ERGÄNZUNG 10 — Free Credits als Acquisition-Tool
10 Gratis-Credits bei Registrierung (Midjourney-Modell).

## ERGÄNZUNG 11 — Eigene Video-Uploads
Ohne Upload-Option keine Wettbewerbsfähigkeit vs. Kajabi.
Flow: Upload → Bunny.net → Whisper Untertitel → Gemini Analyse.

---

# 🟢 TEIL 3 — NEUE DB-TABELLEN (Zusammenfassung)

```sql
CREATE TABLE user_behavior_events (...);   -- Behavioral AI Engine
CREATE TABLE ai_reaction_rules (...);      -- Automatische KI-Reaktionen
CREATE TABLE coach_memory (...);           -- Persistentes Gedächtnis
CREATE TABLE push_subscriptions (...);     -- Web Push VAPID
CREATE TABLE user_gamification (...);      -- Gamification

ALTER TABLE webapp_api_configs
  ADD COLUMN mailjet_api_key VARCHAR(255) NULL,
  ADD COLUMN mailjet_api_secret VARCHAR(255) NULL,
  ADD COLUMN google_tts_key VARCHAR(255) NULL,
  ADD COLUMN stripe_publishable_key VARCHAR(255) NULL,
  ADD COLUMN stripe_secret_key VARCHAR(255) NULL,
  ADD COLUMN stripe_webhook_secret VARCHAR(255) NULL;
```

---

# 🎯 TEIL 4 — PRIORITÄTEN

```
REIHENFOLGE (Blocker zuerst):

🔴 BLOCKER (vor allem anderen):
1. Mailjet einbauen (ersetzt Mailgun — sonst gehen keine Emails)
2. tenant_id → webapp_id Migration ausführen (Anleitung oben)

🟡 PHASE 1 MVP (vor Launch):
3. Onboarding-Flow
4. Coach Memory Tabelle + Integration
5. Stripe + Credit-Checkout live
6. Web Push VAPID einrichten

🟢 POST-LAUNCH (Feature-Releases):
7. Behavioral AI Engine
8. Google TTS dritte Option
9. Gamification XP + Streaks
10. Nachbar-Erfolge Benachrichtigung
11. Eigene Video-Uploads
```
