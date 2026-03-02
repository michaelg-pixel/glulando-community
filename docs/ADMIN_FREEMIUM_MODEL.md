# 🆓 Admin Freemium Model — Strategie + Technik

**Stand:** 02.03.2026
**Status:** Konzept — bereit zur Implementierung

---

## Strategische Grundidee

Bisher: Admin muss bezahlen (€49–199/M oder Lifetime €499–1.999) BEVOR er startet.
Neu: Admin startet komplett gratis → baut Community auf → schaltet Premium-Features per Abo frei.

**Warum das besser ist:**

- **Null Einstiegshürde:** Jeder Coach/Trainer kann sofort loslegen
- **Wert zuerst zeigen:** Admin erlebt die Plattform, baut erste Members auf, DANN kommt der Upgrade-Impuls
- **Virale Skalierung:** Mehr Admins = mehr Communities = mehr Members = mehr Upgrades
- **Self-Service Akquise:** Admins erstellen Webinare, VSLs, Landing Pages INNERHALB von glulando → bringen eigene Members mit → brauchen mehr Features → upgraden

---

## ⚙️ KASKADIERENDES KONFIGURATIONSSYSTEM

### Grundprinzip: Jede Ebene hat volle Kontrolle

```
SUPERADMIN (Michael)
│
│   Entscheidet GLOBAL:
│   ├── Gibt es einen Free-Plan für Admins? (ja/nein)
│   ├── Was ist im Free-Plan drin? (Features, Limits)
│   ├── Was kostet Starter/Pro/Enterprise?
│   ├── Welche Features sind in welchem Plan?
│   ├── Können Admins ihren Members Free-Zugang geben?
│   └── Globale Limits (max Members im Free-Plan etc.)
│
├── ADMIN (Kunde)
│   │
│   │   Entscheidet PRO WEBAPP:
│   │   ├── Biete ICH Free-Zugang für Members an? (ja/nein)
│   │   ├── Über welche Kanäle? (Webinar/VSL/Landing Page/Direkt)
│   │   ├── Was sehen Free-Members? Was ist gesperrt?
│   │   ├── Welche Kurse/Inhalte sind free vs. premium?
│   │   ├── Member-Registrierung offen oder nur auf Einladung?
│   │   └── Eigene Abo-Stufen für Members (free/member/premium)
│   │
│   └── MEMBER (Endkunde)
│       │
│       │   Sieht nur was der Admin freigegeben hat
│       └── Kann upgraden wenn der Admin es erlaubt
```

### Ebene 1 — SuperAdmin-Konfiguration (Plattform-weit)

Der SuperAdmin hat eine eigene Settings-Seite unter `/superadmin/settings/plans` wo er ALLES konfiguriert:

```
┌─────────────────────────────────────────────────────────────────┐
│ ⚙️ Plan-Konfiguration (Plattform-weit)                         │
│                                                                 │
│ ═══ Grundeinstellungen ═══════════════════════════════════════  │
│                                                                 │
│ [✅] Free-Plan für neue Admins aktiviert                        │
│      └── Neue Admins können ohne Bezahlung starten              │
│                                                                 │
│ [✅] Admins dürfen Free-Zugang für Members anbieten             │
│      └── Admins können öffentliche Registrierungsseiten nutzen  │
│                                                                 │
│ [✅] Öffentliche Webinar/VSL/Landing Pages erlaubt              │
│      └── Admins können Akquise-Seiten ohne Login erstellen      │
│                                                                 │
│ [ ] Nur auf Einladung (Closed Beta)                             │
│      └── Neue Admins brauchen Einladungscode                    │
│                                                                 │
│ ═══ Free-Plan Limits ═════════════════════════════════════════  │
│                                                                 │
│ Max Members im Free-Plan:     [50___]                           │
│ Max Webinare im Free-Plan:    [1____]                           │
│ Max VSLs im Free-Plan:        [1____]                           │
│ Max Kurse im Free-Plan:       [1____]                           │
│ Max Landing Pages:             [1____]                           │
│ KI-Coach Nachrichten/Tag:      [20___]                          │
│ Starter-Credits (einmalig):    [10___]                          │
│                                                                 │
│ ═══ Plan-Preise ══════════════════════════════════════════════  │
│                                                                 │
│ Starter:      Monat [€49__]  Lifetime [€499_]                  │
│ Professional: Monat [€99__]  Lifetime [€999_]                  │
│ Enterprise:   Monat [€199_]  Lifetime [€1999]                  │
│                                                                 │
│ ═══ Feature-Matrix pro Plan ══════════════════════════════════  │
│                                                                 │
│ Feature            │ Free │ Starter │ Pro  │ Enterprise │       │
│ ───────────────────┼──────┼─────────┼──────┼────────────│       │
│ Community Feed     │  ✅  │   ✅    │  ✅  │    ✅      │       │
│ Courses            │ 1    │   ∞     │  ∞   │    ∞       │       │
│ Webinars           │ 1    │   ∞     │  ∞   │    ∞       │       │
│ VSL                │ 1    │   ∞     │  ∞   │    ∞       │       │
│ Landing Pages      │ 1    │   ∞     │  ∞   │    ∞       │       │
│ Email Automation   │  ❌  │   ✅    │  ✅  │    ✅      │       │
│ Custom Domain      │  ❌  │   ❌    │  ✅  │    ✅      │       │
│ Voice Clone        │  ❌  │   ❌    │  ✅  │    ✅      │       │
│ RAG Knowledge      │  ❌  │   ❌    │  ✅  │    ✅      │       │
│ Auto-Pilot         │  ❌  │   ❌    │  ❌  │    ✅      │       │
│ White Label        │  ❌  │   ❌    │  ❌  │    ✅      │       │
│ ...                │      │         │      │            │       │
│                                                                 │
│ [Jede Zelle ist klickbar/editierbar]                            │
│                                                                 │
│ [Speichern]  [Zurücksetzen auf Standard]                        │
└─────────────────────────────────────────────────────────────────┘
```

**Wichtig:** Wenn der SuperAdmin den Free-Plan deaktiviert, müssen neue Admins direkt bezahlen (das bisherige Modell). Alles konfigurierbar, nichts hardcoded.

### Ebene 2 — Admin-Konfiguration (pro WebApp)

Jeder Admin hat unter `/admin/settings/access` eine eigene Konfigurationsseite:

```
┌─────────────────────────────────────────────────────────────────┐
│ ⚙️ Zugangs-Einstellungen — Meine Community                     │
│                                                                 │
│ ═══ Member-Registrierung ═════════════════════════════════════  │
│                                                                 │
│ Wer kann sich registrieren?                                     │
│ (●) Offen — Jeder kann sich kostenlos registrieren              │
│ ( ) Nur über Einladungslink                                     │
│ ( ) Nur über Webinar/VSL/Landing Page                           │
│ ( ) Geschlossen — Nur Admin kann Members anlegen                │
│                                                                 │
│ ═══ Free-Member Einstellungen ════════════════════════════════  │
│                                                                 │
│ [✅] Free-Zugang für Members aktiviert                          │
│      └── Members können die Community kostenlos nutzen          │
│                                                                 │
│ Was sehen Free-Members?                                         │
│ [✅] Community Feed (lesen + kommentieren)                      │
│ [✅] Kurse mit access_level = 'free'                            │
│ [✅] KI-Coach (limitiert: 5 Nachr./Tag)                        │
│ [ ] Alle Kurse (auch member/premium)                            │
│ [ ] Webinar-Aufzeichnungen                                      │
│ [ ] Downloads / Ressourcen                                       │
│                                                                 │
│ ═══ Öffentliche Akquise-Seiten ═══════════════════════════════  │
│                                                                 │
│ [✅] Webinar-Registrierungsseiten aktiviert                     │
│      └── Members können sich über Webinar-Link registrieren     │
│                                                                 │
│ [✅] VSL-Landing-Pages aktiviert                                │
│      └── Öffentliche VSL-Seiten mit Registrierung               │
│                                                                 │
│ [✅] Landing Pages aktiviert                                    │
│      └── Eigene Opt-in / Registrierungsseiten                   │
│                                                                 │
│ [✅] Direkte Registrierung (/register) aktiviert                │
│      └── Einfaches Registrierungsformular                       │
│                                                                 │
│ ═══ Member-Abo (optional) ════════════════════════════════════  │
│                                                                 │
│ [✅] Bezahl-Zugang für Members aktiviert                        │
│      └── Members können auf Premium upgraden                    │
│                                                                 │
│ Free-Member:    Kostenlos (Basis-Zugang)                        │
│ Member:         €[29__]/Monat — Zugang zu allen Kursen          │
│ Premium-Member: €[97__]/Monat — VIP + 1:1 Coaching             │
│                                                                 │
│ Zahlungsanbieter: [Digistore24 ▾]                               │
│                                                                 │
│ ═══ Inhalte pro Access-Level ═════════════════════════════════  │
│                                                                 │
│ Kurs "Marketing Basics"        → [Free     ▾]                  │
│ Kurs "Advanced Funnels"        → [Member   ▾]                  │
│ Kurs "VIP Masterclass"         → [Premium  ▾]                  │
│ Webinar "Gratis Workshop"      → [Free     ▾]                  │
│ Webinar "Verkaufs-Strategie"   → [Member   ▾]                  │
│                                                                 │
│ [Speichern]                                                     │
└─────────────────────────────────────────────────────────────────┘
```

### Kaskaden-Logik: SuperAdmin überschreibt Admin

```
Beispiel 1: SuperAdmin deaktiviert "Öffentliche Seiten erlaubt"
→ Kein Admin kann Webinar/VSL/Landing Page öffentlich machen
→ Admin sieht in seinen Settings: "Von Plattform-Admin deaktiviert"
→ Grau/disabled, nicht klickbar

Beispiel 2: SuperAdmin erlaubt alles
→ Jeder Admin entscheidet selbst ob er Free-Members zulässt
→ Admin A: Offene Registrierung über Webinare
→ Admin B: Nur auf Einladung, kein Free-Tier
→ Admin C: Free-Tier mit Kurs-Zugang, Upgrade auf €29/M

Beispiel 3: Admin deaktiviert Free-Zugang
→ Registrierung nur über Digistore24-Kauf oder Einladung
→ Kein /register Endpoint, keine öffentlichen Seiten
→ VSLs/Webinare trotzdem erstellbar (intern für zahlende Members)
```

---

## Teil 1 — Was ist GRATIS vs. was ist BEZAHLT (Admin-Ebene)

### FREE Plan für Admins (€0/Monat — dauerhaft kostenlos)

*Aktivierbar/deaktivierbar durch SuperAdmin*

Der Free-Plan gibt dem Admin alles was er braucht um **eine Community aufzubauen und erste Members zu gewinnen**:

| Feature | Status | Details |
|---------|--------|---------|
| **Community Feed** | ✅ Gratis | Posts, Kommentare, Likes — unbegrenzt |
| **Member-Verwaltung** | ✅ Gratis | Bis 50 Members (konfigurierbar durch SuperAdmin) |
| **Eigene Subdomain** | ✅ Gratis | meinname.glulando.de |
| **1 Webinar erstellen** | ✅ Gratis | EverWebinar-Style, voll funktional |
| **1 VSL erstellen** | ✅ Gratis | Video Sales Letter mit CTA |
| **1 Landing Page** | ✅ Gratis | Opt-in/Registrierungsseite |
| **Basis KI-Coach** | ✅ Gratis | 20 Nachrichten/Tag, Gemini Flash |
| **10 Starter-Credits** | ✅ Gratis | Für erste KI-Generierungen |
| **Öffentliche Registrierung** | ✅ Gratis | Members über Webinar/VSL/LP gewinnen |
| **Design-Anpassung** | ✅ Gratis | Logo, Farben, Dark Mode |
| **1 Kurs erstellen** | ✅ Gratis | Bis 5 Videos |
| **Analytics (Basis)** | ✅ Gratis | Member-Wachstum, Post-Aktivität |

### Grenzen des Free-Plans (sichtbar, aber gesperrt)

| Feature | Grenze | Upgrade-Hinweis |
|---------|--------|-----------------|
| Members | Max 50 (konfigurierbar) | "Upgrade für unbegrenzt" |
| Webinare | Max 1 | "Unbegrenzt ab Starter" |
| VSLs | Max 1 | "Unbegrenzt ab Starter" |
| Kurse | Max 1 (5 Videos) | "Unbegrenzt ab Starter" |
| Landing Pages | Max 1 | "Unbegrenzt ab Starter" |
| KI-Coach | 20 Nachr./Tag, nur Gemini | "Unbegrenzt + Claude ab Professional" |
| Credits | 10 einmalig | "Monatliche Credits ab Starter" |
| Custom Domain | ❌ | "Ab Professional" |
| Voice Clone | ❌ | "Ab Professional" |
| ContentFlow | ❌ | "Add-On" |
| SmartCRM | ❌ | "Add-On" |
| SmartBooking | ❌ | "Add-On" |
| Auto-Pilot | ❌ | "Ab Enterprise" |
| RAG/Wissensdatenbank | ❌ | "Ab Professional" |
| Support-System | ❌ | "Ab Professional" |
| Affiliate-System | ❌ | "Ab Professional" |
| Email-Automation | ❌ | "Ab Starter" |
| Erweiterte Analytics | ❌ | "Ab Professional" |
| White-Label | ❌ | "Ab Enterprise" |

### STARTER Plan (€49/Monat oder €499 Lifetime)

Alles aus Free PLUS: Unbegrenzte Members/Webinare/VSLs/Kurse/Landing Pages, 100 Credits/Monat, Email-Automation, Credit-Nachkauf.

### PROFESSIONAL Plan (€99/Monat oder €999 Lifetime)

Alles aus Starter PLUS: 300 Credits/Monat, KI-Coach unbegrenzt + Claude, Custom Domain (2x), Voice Clone, RAG-Wissensdatenbank, Support-System, Affiliate-System, Erweiterte Analytics, 3 Add-Ons inklusive.

### ENTERPRISE Plan (€199/Monat oder €1.999 Lifetime)

Alles aus Professional PLUS: 1.000 Credits/Monat, Auto-Pilot Mode, Alle Add-Ons, Prioritäts-Support, White-Label, API-Zugang.

---

## Teil 2 — Member-Akquise (Admin-konfigurierbar)

### Das Kernprinzip

Admins sollen Members gewinnen können OHNE externe Tools. Aber OB sie das tun, entscheidet jeder Admin selbst:

```
Admin-Einstellung: "Öffentliche Registrierung"
├── AN:  Jeder kann sich kostenlos registrieren
│        → Webinar/VSL/Landing Page Links funktionieren
│        → /register Seite ist aktiv
│        → Free-to-Paid Conversion Maschine greift
│
└── AUS: Nur zahlende Members oder Einladungen
         → Keine öffentlichen Seiten
         → Registrierung nur über Digistore24-Kauf
         → Oder Admin lädt Members manuell ein
```

### Öffentliche Seiten (kein Login nötig, Admin-konfigurierbar)

Wenn vom Admin aktiviert, hat jede WebApp öffentlich zugängliche Seiten:

```
https://meinname.glulando.de/w/webinar-slug    → Webinar-Registrierung
https://meinname.glulando.de/v/vsl-slug         → VSL-Seite
https://meinname.glulando.de/p/page-slug        → Landing Page
https://meinname.glulando.de/register           → Direkte Registrierung
```

### Registrierungs-Flow

```
Interessent gibt Name + Email ein
    ↓
System prüft: Ist öffentliche Registrierung aktiviert?
    ├── NEIN → "Registrierung nur über Einladung möglich"
    └── JA → Weiter
         ↓
System prüft: Member-Limit erreicht?
    ├── JA → "Community ist voll. Admin wird benachrichtigt."
    │        (→ Upgrade-Trigger für Admin!)
    └── NEIN → Weiter
         ↓
System prüft: Email existiert schon?
    ├── JA → Login-Link per Email
    └── NEIN → Neuen Free-Member anlegen
         ↓
    users Tabelle:
    - role = 'member'
    - access_level = 'free' (oder was der Admin konfiguriert hat)
    - source = 'webinar_123' / 'vsl_456' / 'page_789'
         ↓
    Willkommens-Email + Weiterleitung
         ↓
    Member sieht was der Admin freigegeben hat
```

### Admin steuert Member-Sichtbarkeit

```
Admin-Settings: "Was sehen Free-Members?"

Kurs "Marketing Basics"        → [Free     ▾]  ← Jeder sieht ihn
Kurs "Advanced Funnels"        → [Member   ▾]  ← Nur zahlende Members
Kurs "VIP Masterclass"         → [Premium  ▾]  ← Nur Premium-Abo
Webinar "Gratis Workshop"      → [Free     ▾]  ← Lockt neue Members an
Webinar "Verkaufs-Strategie"   → [Member   ▾]  ← Upgrade-Anreiz

Der Admin kann also gezielt entscheiden:
- Welche Kurse als "Appetizer" kostenlos sind
- Welche Webinare als Lead-Magneten dienen
- Welche Inhalte hinter der Paywall liegen
```

---

## Teil 3 — Admin Upgrade-Trigger (Free → Paid)

### Natürliche Upgrade-Momente

```
TRIGGER 1 — Member-Limit erreicht
"50 Members in deiner Community! 3 weitere wollen sich registrieren.
 Upgrade auf Starter für unbegrenzte Members."
→ 60-80% Conversion

TRIGGER 2 — Zweites Webinar gewünscht
"Dein erstes Webinar läuft super! Unbegrenzt Webinare ab Starter."
→ 40-60% Conversion

TRIGGER 3 — Credit-Erschöpfung
"Credits aufgebraucht. 100 monatliche Credits ab Starter."
→ 30-50% Conversion

TRIGGER 4 — Custom Domain gesucht
"Eigene Domain ab Professional. Plus: Voice-Clone, RAG, Support."
→ 20-40% Conversion

TRIGGER 5 — 30-Tage Report
"47 Members, 128 Posts, 89% aktiv. Mehr Kurse ab Starter."
→ 35-50% Conversion

TRIGGER 6 — Vergleich mit Paid-Admins
"Admins mit Starter haben 3x mehr Members und 2x mehr Engagement."
→ 15-25% Conversion
```

---

## Teil 4 — Technische Implementierung

### 4.1 — Neue Datenbank-Tabellen und Änderungen

```sql
-- ═══════════════════════════════════════════════════════
-- 1. webapps: billing_plan um 'free' erweitern
-- ═══════════════════════════════════════════════════════
ALTER TABLE webapps
    MODIFY COLUMN billing_plan
    ENUM('free','starter','professional','enterprise')
    DEFAULT 'free';

ALTER TABLE webapps
    ADD COLUMN member_limit INT DEFAULT 50
    COMMENT 'NULL = unbegrenzt, vom Plan oder SuperAdmin gesetzt';

ALTER TABLE webapps
    ADD COLUMN signup_source VARCHAR(100) DEFAULT 'organic'
    COMMENT 'organic, referral, affiliate, ad_campaign';

-- ═══════════════════════════════════════════════════════
-- 2. SuperAdmin: Plattform-weite Plan-Konfiguration
-- ═══════════════════════════════════════════════════════
CREATE TABLE platform_plan_config (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    config_key VARCHAR(100) NOT NULL UNIQUE,
    config_value TEXT NOT NULL,
    description VARCHAR(255),
    updated_at TIMESTAMP DEFAULT NOW() ON UPDATE NOW()
);

INSERT INTO platform_plan_config (config_key, config_value, description) VALUES
    ('free_plan_enabled', 'true', 'Können neue Admins kostenlos starten?'),
    ('free_plan_member_limit', '50', 'Max Members im Free-Plan'),
    ('free_plan_webinar_limit', '1', 'Max Webinare im Free-Plan'),
    ('free_plan_vsl_limit', '1', 'Max VSLs im Free-Plan'),
    ('free_plan_course_limit', '1', 'Max Kurse im Free-Plan'),
    ('free_plan_landing_page_limit', '1', 'Max Landing Pages im Free-Plan'),
    ('free_plan_ai_daily_limit', '20', 'KI-Coach Nachrichten/Tag im Free-Plan'),
    ('free_plan_starter_credits', '10', 'Einmalige Starter-Credits'),
    ('public_pages_allowed', 'true', 'Dürfen Admins öffentliche Akquise-Seiten erstellen?'),
    ('admin_member_free_access_allowed', 'true', 'Dürfen Admins ihren Members Free-Zugang geben?'),
    ('registration_mode', 'open', 'open = jeder kann, invite_only = Einladungscode nötig'),
    ('starter_monthly_price', '49', 'Starter Monatspreis in EUR'),
    ('starter_lifetime_price', '499', 'Starter Lifetime-Preis in EUR'),
    ('professional_monthly_price', '99', 'Professional Monatspreis in EUR'),
    ('professional_lifetime_price', '999', 'Professional Lifetime-Preis in EUR'),
    ('enterprise_monthly_price', '199', 'Enterprise Monatspreis in EUR'),
    ('enterprise_lifetime_price', '1999', 'Enterprise Lifetime-Preis in EUR');

-- ═══════════════════════════════════════════════════════
-- 3. Plan-Feature-Defaults (SuperAdmin konfigurierbar)
-- ═══════════════════════════════════════════════════════
CREATE TABLE plan_feature_defaults (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    plan ENUM('free','starter','professional','enterprise') NOT NULL,
    feature VARCHAR(50) NOT NULL,
    enabled BOOLEAN NOT NULL DEFAULT FALSE,
    `limit` INT DEFAULT NULL COMMENT 'NULL = unbegrenzt',
    UNIQUE KEY unique_plan_feature (plan, feature)
);

-- Free-Plan Defaults
INSERT INTO plan_feature_defaults (plan, feature, enabled, `limit`) VALUES
    ('free', 'community_feed', TRUE, NULL),
    ('free', 'courses', TRUE, 1),
    ('free', 'webinars', TRUE, 1),
    ('free', 'vsl', TRUE, 1),
    ('free', 'landing_pages', TRUE, 1),
    ('free', 'ai_agent', TRUE, 20),
    ('free', 'smart_booking', FALSE, NULL),
    ('free', 'content_flow', FALSE, NULL),
    ('free', 'smart_crm', FALSE, NULL),
    ('free', 'auto_pilot', FALSE, NULL),
    ('free', 'support_system', FALSE, NULL),
    ('free', 'affiliate_system', FALSE, NULL),
    ('free', 'custom_domain', FALSE, NULL),
    ('free', 'voice_clone', FALSE, NULL),
    ('free', 'rag_knowledge', FALSE, NULL),
    ('free', 'email_automation', FALSE, NULL),
    ('free', 'advanced_analytics', FALSE, NULL),
    ('free', 'white_label', FALSE, NULL);

-- Starter-Plan Defaults
INSERT INTO plan_feature_defaults (plan, feature, enabled, `limit`) VALUES
    ('starter', 'community_feed', TRUE, NULL),
    ('starter', 'courses', TRUE, NULL),
    ('starter', 'webinars', TRUE, NULL),
    ('starter', 'vsl', TRUE, NULL),
    ('starter', 'landing_pages', TRUE, NULL),
    ('starter', 'ai_agent', TRUE, NULL),
    ('starter', 'smart_booking', FALSE, NULL),
    ('starter', 'content_flow', FALSE, NULL),
    ('starter', 'smart_crm', FALSE, NULL),
    ('starter', 'auto_pilot', FALSE, NULL),
    ('starter', 'support_system', FALSE, NULL),
    ('starter', 'affiliate_system', FALSE, NULL),
    ('starter', 'custom_domain', FALSE, NULL),
    ('starter', 'voice_clone', FALSE, NULL),
    ('starter', 'rag_knowledge', FALSE, NULL),
    ('starter', 'email_automation', TRUE, NULL),
    ('starter', 'advanced_analytics', FALSE, NULL),
    ('starter', 'white_label', FALSE, NULL);

-- Professional-Plan Defaults
INSERT INTO plan_feature_defaults (plan, feature, enabled, `limit`) VALUES
    ('professional', 'community_feed', TRUE, NULL),
    ('professional', 'courses', TRUE, NULL),
    ('professional', 'webinars', TRUE, NULL),
    ('professional', 'vsl', TRUE, NULL),
    ('professional', 'landing_pages', TRUE, NULL),
    ('professional', 'ai_agent', TRUE, NULL),
    ('professional', 'smart_booking', TRUE, NULL),
    ('professional', 'content_flow', TRUE, NULL),
    ('professional', 'smart_crm', TRUE, NULL),
    ('professional', 'auto_pilot', FALSE, NULL),
    ('professional', 'support_system', TRUE, NULL),
    ('professional', 'affiliate_system', TRUE, NULL),
    ('professional', 'custom_domain', TRUE, 2),
    ('professional', 'voice_clone', TRUE, NULL),
    ('professional', 'rag_knowledge', TRUE, NULL),
    ('professional', 'email_automation', TRUE, NULL),
    ('professional', 'advanced_analytics', TRUE, NULL),
    ('professional', 'white_label', FALSE, NULL);

-- Enterprise-Plan Defaults
INSERT INTO plan_feature_defaults (plan, feature, enabled, `limit`) VALUES
    ('enterprise', 'community_feed', TRUE, NULL),
    ('enterprise', 'courses', TRUE, NULL),
    ('enterprise', 'webinars', TRUE, NULL),
    ('enterprise', 'vsl', TRUE, NULL),
    ('enterprise', 'landing_pages', TRUE, NULL),
    ('enterprise', 'ai_agent', TRUE, NULL),
    ('enterprise', 'smart_booking', TRUE, NULL),
    ('enterprise', 'content_flow', TRUE, NULL),
    ('enterprise', 'smart_crm', TRUE, NULL),
    ('enterprise', 'auto_pilot', TRUE, NULL),
    ('enterprise', 'support_system', TRUE, NULL),
    ('enterprise', 'affiliate_system', TRUE, NULL),
    ('enterprise', 'custom_domain', TRUE, 2),
    ('enterprise', 'voice_clone', TRUE, NULL),
    ('enterprise', 'rag_knowledge', TRUE, NULL),
    ('enterprise', 'email_automation', TRUE, NULL),
    ('enterprise', 'advanced_analytics', TRUE, NULL),
    ('enterprise', 'white_label', TRUE, NULL);

-- ═══════════════════════════════════════════════════════
-- 4. Admin-Ebene: WebApp Access-Einstellungen
-- ═══════════════════════════════════════════════════════
CREATE TABLE webapp_access_settings (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id BIGINT NOT NULL UNIQUE,

    -- Member-Registrierung
    registration_mode ENUM('open','invite_only','funnel_only','closed') DEFAULT 'open',
    -- open = jeder kann sich registrieren
    -- invite_only = nur mit Einladungslink
    -- funnel_only = nur über Webinar/VSL/Landing Page
    -- closed = nur Admin kann Members anlegen

    -- Free-Member Einstellungen
    free_member_enabled BOOLEAN DEFAULT TRUE,
    free_member_chat_limit INT DEFAULT 5 COMMENT 'KI-Coach Nachrichten/Tag für Free-Members',
    free_member_credits INT DEFAULT 10 COMMENT 'Einmalige Starter-Credits für neue Members',

    -- Öffentliche Seiten
    public_webinar_pages BOOLEAN DEFAULT TRUE,
    public_vsl_pages BOOLEAN DEFAULT TRUE,
    public_landing_pages BOOLEAN DEFAULT TRUE,
    public_register_page BOOLEAN DEFAULT TRUE,

    -- Member-Abo (wenn Admin eigene Bezahl-Stufen anbietet)
    member_paid_enabled BOOLEAN DEFAULT FALSE,
    member_price_monthly DECIMAL(10,2) DEFAULT NULL,
    member_premium_price_monthly DECIMAL(10,2) DEFAULT NULL,
    member_payment_provider ENUM('stripe','digistore24') DEFAULT NULL,
    member_digistore_product_id VARCHAR(100) DEFAULT NULL,
    member_stripe_price_id VARCHAR(100) DEFAULT NULL,

    -- Double Opt-In (DSGVO)
    double_opt_in_required BOOLEAN DEFAULT TRUE,

    created_at TIMESTAMP DEFAULT NOW(),
    updated_at TIMESTAMP DEFAULT NOW() ON UPDATE NOW()
);

-- ═══════════════════════════════════════════════════════
-- 5. Öffentliche Akquise-Seiten (Public Pages)
-- ═══════════════════════════════════════════════════════
CREATE TABLE public_pages (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id BIGINT NOT NULL,
    type ENUM('webinar_registration','vsl_landing','landing_page','direct_register') NOT NULL,

    -- Verknüpfung mit Content
    linked_webinar_id BIGINT NULL,
    linked_vsl_id BIGINT NULL,

    -- Seiten-Konfiguration
    slug VARCHAR(100) NOT NULL,
    title VARCHAR(255),
    description TEXT,
    headline TEXT,
    subheadline TEXT,
    cta_text VARCHAR(100) DEFAULT 'Jetzt kostenlos starten',
    thank_you_text TEXT,
    redirect_after_signup VARCHAR(500) NULL,

    -- Design
    background_color VARCHAR(7) DEFAULT '#FFFFFF',
    text_color VARCHAR(7) DEFAULT '#1A1A1A',
    button_color VARCHAR(7) DEFAULT '#1E40AF',
    hero_image_url VARCHAR(500),
    template VARCHAR(50) DEFAULT 'default',

    -- Opt-in Felder
    collect_phone BOOLEAN DEFAULT FALSE,
    collect_company BOOLEAN DEFAULT FALSE,
    custom_fields JSON NULL,

    -- DSGVO
    privacy_text TEXT,
    double_opt_in BOOLEAN DEFAULT TRUE,

    -- Tracking
    visits_count INT DEFAULT 0,
    signups_count INT DEFAULT 0,

    -- Status
    status ENUM('draft','published') DEFAULT 'draft',
    created_at TIMESTAMP DEFAULT NOW(),
    updated_at TIMESTAMP DEFAULT NOW() ON UPDATE NOW(),

    UNIQUE KEY unique_webapp_slug (webapp_id, slug),
    INDEX idx_webapp_type (webapp_id, type, status)
);

-- ═══════════════════════════════════════════════════════
-- 6. User-Tracking: Woher kommen Members
-- ═══════════════════════════════════════════════════════
ALTER TABLE users
    ADD COLUMN signup_source_type ENUM('direct','webinar','vsl','landing_page','invite','api') DEFAULT 'direct',
    ADD COLUMN signup_source_id BIGINT NULL COMMENT 'ID der public_page oder invite',
    ADD COLUMN signup_utm_source VARCHAR(100) NULL,
    ADD COLUMN signup_utm_medium VARCHAR(100) NULL,
    ADD COLUMN signup_utm_campaign VARCHAR(100) NULL;
```

### 4.2 — Backend: PlanGuard Middleware (kaskadierende Prüfung)

```php
/**
 * PlanGuard — kaskadierende Feature-Prüfung
 *
 * Prüfreihenfolge:
 * 1. SuperAdmin platform_plan_config → Feature global erlaubt?
 * 2. feature_flags (individuell pro WebApp überschrieben?) → ja = nutzen
 * 3. plan_feature_defaults (Plan-basierter Default) → Fallback
 *
 * Verwendung:
 * $router->post('/admin/webinars', [WebinarController::class, 'store'])
 *         ->middleware(PlanGuard::check('webinars'));
 */
class PlanGuard
{
    public static function check(string $feature): Closure
    {
        return function ($request, $next) use ($feature) {
            $webappId = $request->webapp_id;

            // 1. SuperAdmin: Feature global erlaubt?
            $globalConfig = self::getPlatformConfig();
            if (!($globalConfig['free_plan_enabled'] ?? true)
                && self::getWebappPlan($webappId) === 'free') {
                return response()->json([
                    'error' => 'free_plan_disabled',
                    'message' => 'Der kostenlose Plan ist derzeit nicht verfügbar.',
                    'upgrade_url' => '/admin/upgrade'
                ], 403);
            }

            // Public Pages global deaktiviert?
            if (in_array($feature, ['public_webinar_pages','public_vsl_pages','public_landing_pages'])
                && !($globalConfig['public_pages_allowed'] ?? true)) {
                return response()->json([
                    'error' => 'feature_disabled_by_platform',
                    'message' => 'Diese Funktion wurde vom Plattform-Betreiber deaktiviert.'
                ], 403);
            }

            $webapp = DB::selectOne(
                "SELECT billing_plan FROM webapps WHERE id = ?",
                [$webappId]
            );
            if (!$webapp) return response()->json(['error' => 'WebApp nicht gefunden'], 404);

            // 2. Individuelle Feature-Flags (SuperAdmin-Override pro WebApp)
            $flag = DB::selectOne(
                "SELECT enabled, `limit` FROM feature_flags WHERE webapp_id = ? AND feature = ?",
                [$webappId, $feature]
            );

            // 3. Fallback: Plan-basierte Defaults
            if (!$flag) {
                $flag = DB::selectOne(
                    "SELECT enabled, `limit` FROM plan_feature_defaults WHERE plan = ? AND feature = ?",
                    [$webapp->billing_plan, $feature]
                );
            }

            if (!$flag || !$flag->enabled) {
                return response()->json([
                    'error' => 'feature_locked',
                    'feature' => $feature,
                    'current_plan' => $webapp->billing_plan,
                    'required_plan' => self::getRequiredPlan($feature),
                    'upgrade_url' => '/admin/upgrade',
                    'message' => "Dieses Feature ist ab dem "
                        . ucfirst(self::getRequiredPlan($feature)) . "-Plan verfügbar."
                ], 403);
            }

            // Limit prüfen
            if ($flag->limit !== null
                && in_array($feature, ['courses','webinars','vsl','landing_pages'])) {
                $count = self::getCurrentCount($webappId, $feature);
                if ($count >= $flag->limit) {
                    return response()->json([
                        'error' => 'limit_reached',
                        'feature' => $feature,
                        'current_count' => $count,
                        'limit' => $flag->limit,
                        'current_plan' => $webapp->billing_plan,
                        'upgrade_url' => '/admin/upgrade',
                        'message' => "Maximum ({$flag->limit}) erreicht. Upgrade für unbegrenzt."
                    ], 403);
                }
            }

            return $next($request);
        };
    }

    private static function getPlatformConfig(): array
    {
        $rows = DB::select("SELECT config_key, config_value FROM platform_plan_config");
        $config = [];
        foreach ($rows as $row) {
            $val = $row->config_value;
            // Boolean-Werte konvertieren
            if ($val === 'true') $val = true;
            elseif ($val === 'false') $val = false;
            elseif (is_numeric($val)) $val = (int)$val;
            $config[$row->config_key] = $val;
        }
        return $config;
    }

    private static function getWebappPlan(int $webappId): string
    {
        return DB::selectOne(
            "SELECT billing_plan FROM webapps WHERE id = ?",
            [$webappId]
        )?->billing_plan ?? 'free';
    }

    private static function getCurrentCount(int $webappId, string $feature): int
    {
        $map = [
            'courses'       => "SELECT COUNT(*) as cnt FROM courses WHERE webapp_id = ?",
            'webinars'      => "SELECT COUNT(*) as cnt FROM webinars WHERE webapp_id = ?",
            'vsl'           => "SELECT COUNT(*) as cnt FROM vsls WHERE webapp_id = ?",
            'landing_pages' => "SELECT COUNT(*) as cnt FROM public_pages WHERE webapp_id = ? AND type = 'landing_page'",
        ];
        if (!isset($map[$feature])) return 0;
        return DB::selectOne($map[$feature], [$webappId])?->cnt ?? 0;
    }

    private static function getRequiredPlan(string $feature): string
    {
        $planMap = [
            'community_feed'     => 'free',
            'courses'            => 'free',
            'webinars'           => 'free',
            'vsl'                => 'free',
            'landing_pages'      => 'free',
            'ai_agent'           => 'free',
            'email_automation'   => 'starter',
            'smart_booking'      => 'professional',
            'content_flow'       => 'professional',
            'smart_crm'          => 'professional',
            'custom_domain'      => 'professional',
            'voice_clone'        => 'professional',
            'rag_knowledge'      => 'professional',
            'support_system'     => 'professional',
            'affiliate_system'   => 'professional',
            'advanced_analytics' => 'professional',
            'auto_pilot'         => 'enterprise',
            'white_label'        => 'enterprise',
        ];
        return $planMap[$feature] ?? 'starter';
    }
}
```

### 4.3 — Backend: PublicPageController (Admin-konfigurierbar)

```php
/**
 * Öffentlich zugängliche Seiten — KEIN Auth
 * Prüft ob der Admin öffentliche Seiten aktiviert hat
 *
 * Routes:
 * GET  /public/{subdomain}/w/{slug}  → Webinar-Registrierung
 * GET  /public/{subdomain}/v/{slug}  → VSL-Landing
 * GET  /public/{subdomain}/p/{slug}  → Landing Page
 * POST /public/{subdomain}/register  → Member-Registrierung
 */
class PublicPageController
{
    public function show(string $subdomain, string $type, string $slug)
    {
        $webapp = DB::selectOne(
            "SELECT w.id, w.name, w.primary_color, w.logo_url, w.dark_mode_default
             FROM webapps w WHERE w.subdomain = ? AND w.status = 'active'",
            [$subdomain]
        );
        if (!$webapp) return response()->json(['error' => 'Community nicht gefunden'], 404);

        // Prüfen: Hat der Admin diese Art von öffentlicher Seite aktiviert?
        $accessSettings = DB::selectOne(
            "SELECT * FROM webapp_access_settings WHERE webapp_id = ?",
            [$webapp->id]
        );

        $typeMap = ['w' => 'webinar_registration', 'v' => 'vsl_landing', 'p' => 'landing_page'];
        $pageType = $typeMap[$type] ?? null;
        if (!$pageType) return response()->json(['error' => 'Ungültiger Seitentyp'], 400);

        // Admin-Einstellung prüfen
        $accessMap = [
            'webinar_registration' => 'public_webinar_pages',
            'vsl_landing'          => 'public_vsl_pages',
            'landing_page'         => 'public_landing_pages',
        ];
        $settingKey = $accessMap[$pageType] ?? null;

        if ($accessSettings && $settingKey && !$accessSettings->$settingKey) {
            return response()->json([
                'error' => 'page_type_disabled',
                'message' => 'Diese Seitenart ist nicht aktiviert.'
            ], 403);
        }

        // SuperAdmin-Einstellung prüfen
        $platformConfig = DB::selectOne(
            "SELECT config_value FROM platform_plan_config WHERE config_key = 'public_pages_allowed'"
        );
        if ($platformConfig && $platformConfig->config_value === 'false') {
            return response()->json([
                'error' => 'public_pages_disabled_by_platform',
                'message' => 'Öffentliche Seiten sind derzeit plattformweit deaktiviert.'
            ], 403);
        }

        $page = DB::selectOne(
            "SELECT * FROM public_pages
             WHERE webapp_id = ? AND slug = ? AND type = ? AND status = 'published'",
            [$webapp->id, $slug, $pageType]
        );
        if (!$page) return response()->json(['error' => 'Seite nicht gefunden'], 404);

        DB::update("UPDATE public_pages SET visits_count = visits_count + 1 WHERE id = ?", [$page->id]);

        return response()->json(['page' => $page, 'webapp' => $webapp]);
    }

    public function register(Request $request, string $subdomain)
    {
        $webapp = DB::selectOne(
            "SELECT id, billing_plan, member_limit, tenant_id
             FROM webapps WHERE subdomain = ? AND status = 'active'",
            [$subdomain]
        );
        if (!$webapp) return response()->json(['error' => 'Community nicht gefunden'], 404);

        // Admin-Settings prüfen: Registrierung erlaubt?
        $access = DB::selectOne(
            "SELECT * FROM webapp_access_settings WHERE webapp_id = ?",
            [$webapp->id]
        );
        if ($access && $access->registration_mode === 'closed') {
            return response()->json([
                'error' => 'registration_closed',
                'message' => 'Registrierung ist geschlossen.'
            ], 403);
        }

        // SuperAdmin: Free-Zugang für Members erlaubt?
        $memberFreeAllowed = DB::selectOne(
            "SELECT config_value FROM platform_plan_config
             WHERE config_key = 'admin_member_free_access_allowed'"
        );
        $adminAllowsFree = !$access || $access->free_member_enabled;

        if (($memberFreeAllowed && $memberFreeAllowed->config_value === 'false') || !$adminAllowsFree) {
            // Registrierung nur über Bezahlung
            return response()->json([
                'error' => 'paid_registration_only',
                'message' => 'Zugang nur über Kauf möglich.',
                'purchase_url' => $access->member_digistore_product_id
                    ? "https://www.digistore24.com/product/{$access->member_digistore_product_id}"
                    : null
            ], 403);
        }

        // Member-Limit prüfen
        $memberCount = DB::selectOne(
            "SELECT COUNT(*) as cnt FROM users WHERE tenant_id = ? AND role = 'member'",
            [$webapp->tenant_id]
        )?->cnt ?? 0;

        if ($webapp->member_limit !== null && $memberCount >= $webapp->member_limit) {
            return response()->json([
                'error' => 'member_limit_reached',
                'message' => 'Diese Community hat das Member-Limit erreicht.',
                'limit' => $webapp->member_limit
            ], 403);
        }

        $name = $request->input('name');
        $email = $request->input('email');
        $sourceType = $request->input('source_type', 'direct');
        $sourceId = $request->input('source_id');

        // Existiert schon?
        $existing = DB::selectOne(
            "SELECT id FROM users WHERE tenant_id = ? AND email = ?",
            [$webapp->tenant_id, $email]
        );

        if ($existing) {
            return response()->json([
                'status' => 'existing_user',
                'message' => 'Du hast bereits einen Account. Login-Link wurde gesendet.'
            ]);
        }

        // Neuen Member anlegen
        $userId = DB::insertGetId(
            "INSERT INTO users (tenant_id, email, name, role, access_level,
                signup_source_type, signup_source_id,
                signup_utm_source, signup_utm_medium, signup_utm_campaign,
                created_at)
             VALUES (?, ?, ?, 'member', 'free', ?, ?, ?, ?, ?, NOW())",
            [
                $webapp->tenant_id, $email, $name, $sourceType, $sourceId,
                $request->input('utm_source'),
                $request->input('utm_medium'),
                $request->input('utm_campaign')
            ]
        );

        if ($sourceId) {
            DB::update(
                "UPDATE public_pages SET signups_count = signups_count + 1 WHERE id = ?",
                [$sourceId]
            );
        }

        // Redirect bestimmen
        $redirectUrl = '/dashboard';
        if ($sourceId) {
            $page = DB::selectOne(
                "SELECT redirect_after_signup, linked_webinar_id, linked_vsl_id
                 FROM public_pages WHERE id = ?",
                [$sourceId]
            );
            if ($page?->redirect_after_signup) $redirectUrl = $page->redirect_after_signup;
            elseif ($page?->linked_webinar_id) $redirectUrl = "/webinars/{$page->linked_webinar_id}";
            elseif ($page?->linked_vsl_id) $redirectUrl = "/vsl/{$page->linked_vsl_id}";
        }

        return response()->json([
            'status' => 'registered',
            'message' => 'Willkommen in der Community!',
            'redirect_url' => $redirectUrl,
            'user_id' => $userId
        ], 201);
    }
}
```

### 4.4 — API-Routen (Zusammenfassung)

```
ÖFFENTLICH (kein Auth):
GET  /public/{subdomain}/w/{slug}        → Webinar-Registrierungsseite
GET  /public/{subdomain}/v/{slug}        → VSL-Landing
GET  /public/{subdomain}/p/{slug}        → Landing Page
POST /public/{subdomain}/register        → Member-Registrierung

ADMIN (Auth + Admin-Rolle):
GET  /admin/plan                         → Aktueller Plan + Limits + Nutzung
GET  /admin/plan/features                → Alle Features mit Status
GET  /admin/upgrade                      → Upgrade-Optionen + Preise
POST /admin/upgrade                      → Upgrade starten → Stripe/Digistore24
GET  /admin/access-settings              → Zugangs-Einstellungen laden
PATCH /admin/access-settings             → Zugangs-Einstellungen speichern
GET  /admin/public-pages                 → Alle öffentlichen Seiten
POST /admin/public-pages                 → Neue Seite erstellen
PATCH /admin/public-pages/{id}           → Bearbeiten
DELETE /admin/public-pages/{id}          → Löschen
PATCH /admin/public-pages/{id}/publish   → Veröffentlichen
GET  /admin/public-pages/{id}/stats      → Visits, Signups, Conversion

SUPERADMIN (Auth + SuperAdmin-Rolle):
GET  /superadmin/plan-config             → Alle Plan-Einstellungen
PATCH /superadmin/plan-config            → Plan-Einstellungen ändern
GET  /superadmin/plan-features           → Feature-Matrix (alle Pläne)
PATCH /superadmin/plan-features          → Feature-Matrix bearbeiten
GET  /superadmin/plans/stats             → Verteilung Free/Starter/Pro/Enterprise
GET  /superadmin/plans/conversions       → Free→Paid Conversion-Rate
PATCH /superadmin/webapps/{id}/plan      → Plan manuell ändern
```

---

## Teil 5 — Umsetzungs-Reihenfolge

| # | Aufgabe | Priorität | Abhängigkeit |
|---|---------|-----------|--------------|
| 1 | DB: `billing_plan` um 'free' erweitern | 🔴 HOCH | Keine |
| 2 | DB: `platform_plan_config` Tabelle + Daten | 🔴 HOCH | Keine |
| 3 | DB: `plan_feature_defaults` Tabelle + Daten | 🔴 HOCH | #1 |
| 4 | DB: `webapp_access_settings` Tabelle | 🔴 HOCH | Keine |
| 5 | DB: `public_pages` Tabelle | 🔴 HOCH | Keine |
| 6 | DB: `users` um signup_source Felder erweitern | 🟡 MITTEL | Keine |
| 7 | DB: `member_limit` Feld in webapps | 🔴 HOCH | #1 |
| 8 | Backend: PlanGuard Middleware (kaskadierend) | 🔴 HOCH | #2, #3 |
| 9 | Backend: PlanGuard in alle Admin-Routes | 🔴 HOCH | #8 |
| 10 | Backend: PublicPageController | 🔴 HOCH | #4, #5 |
| 11 | Backend: Admin Access-Settings API | 🔴 HOCH | #4 |
| 12 | Backend: SuperAdmin Plan-Config API | 🔴 HOCH | #2, #3 |
| 13 | Backend: Admin-Registrierung (Free-Plan) | 🔴 HOCH | #1, #3 |
| 14 | Frontend: SuperAdmin Plan-Konfiguration | 🟡 MITTEL | #12 |
| 15 | Frontend: Admin Zugangs-Einstellungen | 🟡 MITTEL | #11 |
| 16 | Frontend: Öffentliche Registrierungsseiten | 🔴 HOCH | #10 |
| 17 | Frontend: Upgrade-Page (/admin/upgrade) | 🟡 MITTEL | #8 |
| 18 | Frontend: Lock-Overlays für gesperrte Features | 🟡 MITTEL | #8 |
| 19 | Frontend: Admin Public Pages Verwaltung | 🟡 MITTEL | #10 |
| 20 | Backend: Upgrade-Trigger (Notifications) | 🟢 NIEDRIG | #17 |
| 21 | Backend: Conversion-Tracking (SuperAdmin) | 🟢 NIEDRIG | #13 |

---

## Teil 6 — Revenue-Impact

### Konservative Projektion

```
Monat 1-3 (mit Freemium):
- 500 Free-Admin-Registrierungen (niedrige Hürde!)
- 25% upgraden in 30 Tagen = 125 Paid-Admins
- Mix: 60% Starter (€49) + 30% Pro (€99) + 10% Enterprise (€199)
- MRR: ~€9.925/M

Monat 4-6 (Compound-Effekt):
- 1.500 Free-Admins total
- 30% Conversion
- MRR: ~€35.000/M
```

### Warum Freemium langfristig besser ist

```
OHNE Freemium:                          MIT Freemium:
├── Hohe Einstiegshürde                 ├── Null Einstiegshürde
├── Wenige Admins                       ├── Viele Admins → Netzwerkeffekt
├── Langsames Wachstum                  ├── Virales Wachstum
├── Linear skalierend                   └── Exponentiell skalierend
```

---

## Zusammenfassung: Das kaskadierendes Kontrollsystem

```
┌─────────────────────────────────────────────────────────────┐
│ SUPERADMIN (Michael)                                         │
│ "Soll es einen Free-Plan geben? Was ist drin?"              │
│                                                             │
│  ✅ Free-Plan AN/AUS                                        │
│  ✅ Feature-Matrix konfigurierbar                           │
│  ✅ Preise konfigurierbar                                   │
│  ✅ Limits konfigurierbar                                   │
│  ✅ Öffentliche Seiten erlauben AN/AUS                      │
│  ✅ Member-Free-Zugang erlauben AN/AUS                      │
│  ✅ Kann alles pro WebApp individuell überschreiben          │
├─────────────────────────────────────────────────────────────┤
│ ADMIN (Kunde)                                               │
│ "Biete ICH Free-Zugang an? Über welche Kanäle?"            │
│                                                             │
│  ✅ Free-Members AN/AUS (wenn SuperAdmin erlaubt)           │
│  ✅ Registrierungsmodus wählen (offen/einladung/funnel)     │
│  ✅ Öffentliche Seiten pro Typ AN/AUS                       │
│  ✅ Inhalte pro Access-Level zuweisen                       │
│  ✅ Eigene Member-Preise setzen                             │
│  ❌ Kann NICHT über SuperAdmin-Einstellungen hinausgehen     │
├─────────────────────────────────────────────────────────────┤
│ MEMBER (Endkunde)                                           │
│ "Was kann ich sehen? Was kostet Upgrade?"                   │
│                                                             │
│  Sieht nur was Admin freigegeben hat                        │
│  Upgrade-Optionen vom Admin konfiguriert                    │
│  Free-to-Paid Triggers aktiv wenn Admin es erlaubt          │
└─────────────────────────────────────────────────────────────┘
```
