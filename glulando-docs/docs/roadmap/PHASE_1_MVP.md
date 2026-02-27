# 📦 Phase 1: MVP — Launch-Definition

*Stand: Feb 2026 — v2 (Scope radikal reduziert)*

---

## ⚠️ MVP-FIREWALL

```
REGEL: Alles was NICHT in dieser Liste steht kommt NICHT vor dem Launch.
Kein "schnell noch". Kein "dauert nur 1 Tag".
Erst launchen. Dann erweitern.

Grund: Jedes zusätzliche Feature vor dem Launch verschiebt den
Launch — und damit den ersten Euro Umsatz.
```

---

## ✅ WAS IN DEN LAUNCH MUSS (MVP-Core)

```
Diese 6 Blöcke. Nicht mehr. Nicht weniger.

BLOCK 1 — AUTH & MULTI-TENANCY
├── Tenant anlegen (Kunden-Account)
├── WebApp anlegen + Subdomain zuweisen
├── User-Login (Tenant-Admin + Member)
├── Rollen: superadmin / tenant_admin / member
└── tenant_id/webapp_id korrekt in allen Tabellen ✅

BLOCK 2 — ONBOARDING-FLOW
├── KI-Coach begrüßt neuen User
├── 3 Fragen (Ziel, Nische, Erfahrung)
├── 90-Tage-Plan generieren (sichtbar, gesperrt)
├── Quick Win in Minute 10-15
└── 10 Gratis-Credits gutschreiben

BLOCK 3 — KI-COACH CHAT
├── Chat-Interface (WebApp-Member ↔ KI)
├── Coach Memory (letzte 10 Sessions gespeichert)
├── Provider-Auswahl: Gemini Flash als Default
├── Free-User: 5 Nachrichten/Tag
└── Paid-User: unbegrenzt (mit Credit-Verbrauch)

BLOCK 4 — COMMUNITY-FEED
├── Posts erstellen + kommentieren
├── Bild-Upload (via Bunny.net)
├── Erfolge posten (mit KI-Erkennung für Trigger 3)
└── Feed sortiert nach: Neu / Trending

BLOCK 5 — CREDITS + CHECKOUT
├── Credit-Pakete (Small €12 / Medium €27 / Large €75 / XL €189)
├── Stripe Checkout (Einmalzahlung)
├── Credit-Gutschrift nach Zahlung (Webhook)
├── Credit-Verbrauch pro KI-Aktion (Tabelle in CREDITS.md)
└── Dashboard: Credits-Stand sichtbar

BLOCK 6 — MAILJET + BASICS
├── Willkommens-Email bei Registrierung
├── Credit-Kauf Bestätigung
├── Day-7-Nurture-Email (Free-User)
└── Admin-Dashboard (Tenants, WebApps, Credits verwalten)
```

---

## ❌ WAS NICHT IN DEN LAUNCH KOMMT

```
Diese Features kommen NACH dem Launch als Feature-Releases.
Nicht verhandelbar.

❌ Video-Kurse (komplex, Bunny.net Setup, Whisper)
❌ Webinar-System (komplex, Rechtsfragen, Modi)
❌ Voice-Clone / ElevenLabs (eigenes Onboarding nötig)
❌ Behavioral AI Engine (braucht Datenmasse)
❌ Gamification / XP / Streaks
❌ Nachbar-Erfolge Benachrichtigung
❌ ContentFlow Add-On
❌ SmartCRM Add-On
❌ Auto-Pilot Mode
❌ Buddy-System
❌ Custom Domains (Phase 2)
❌ Web Push Notifications (Phase 2)
❌ Success Pattern Recognition (Phase 3)
❌ Remotion Video Studio (Phase 3)
```

> 💡 **Warum das nicht schmerzt beim Launch:**
> Die Kunden kaufen den Lifetime Deal wegen des KI-Coaches
> und der Vision — nicht wegen Video-Kursen. Kajabi hat
> Videos. Glulando hat den intelligenten Coach.
> Das ist die Differenzierung die verkauft.

---

## 📅 Realistischer Zeitplan (6 Wochen)

```
WOCHE 1 — Blocker lösen
├── tenant_id → webapp_id Migration (SQL aus MASTER_UPDATE)
├── Mailjet einbauen (ersetzt Mailgun überall)
├── Auth-System finalisieren (alle Rollen korrekt)
└── Subdomain-Routing (*.glulando.de)

WOCHE 2 — KI-Coach Core
├── Chat-Interface (Frontend)
├── Gemini Flash Integration (Backend)
├── Coach Memory Tabelle + lesen/schreiben
└── Free-User Limit (5/Tag) implementieren

WOCHE 3 — Onboarding + Community
├── Onboarding-Flow (3 Fragen → Plan-Reveal)
├── 90-Tage-Plan Generator (KI-Output)
├── Community-Feed (Posts, Kommentare, Bilder)
└── Gratis-Credits (10 bei Registrierung)

WOCHE 4 — Credits + Stripe
├── Credit-Pakete in DB + UI
├── Stripe Checkout Session (Einmalzahlung)
├── Webhook: Zahlung → Credit-Gutschrift
└── Credit-Verbrauch pro KI-Call

WOCHE 5 — Mailjet + Trigger
├── Willkommens-Email
├── Day-7-Email (Free-User Nurture)
├── Credit-Kauf Bestätigung
└── Conversion-Event Tracking (Tabelle)

WOCHE 6 — Testing + Admin + Launch-Vorbereitung
├── Admin-Dashboard (SuperAdmin + Tenant-Admin)
├── End-to-End Tests (Registrierung → Credit → Chat → Zahlung)
├── DSGVO-Texte (Impressum, Datenschutz, AGB)
├── Digistore24 Webhook (Lifetime Deal Käufer freischalten)
└── Soft-Launch: flenski-Community als erste Tester
```

---

## 🎯 Launch-Kriterien (Definition of Done)

```
Der Launch passiert wenn ALLE diese Punkte erfüllt sind:

[ ] Neuer Tenant kann sich registrieren und WebApp erstellen
[ ] KI-Coach Chat funktioniert (Gemini Flash) mit Memory
[ ] Onboarding durchläuft ohne Fehler
[ ] Community: Post erstellen, kommentieren, Bild hochladen
[ ] Credit-Kauf via Stripe funktioniert End-to-End
[ ] Digistore24-Webhook: LTD-Kauf schaltet Account frei
[ ] Willkommens-Email kommt an (Mailjet)
[ ] Day-7-Email läuft automatisch
[ ] Admin kann Tenants, WebApps und Credits verwalten
[ ] Mobile-responsive (PWA-ready)
[ ] DSGVO-konforme Texte vorhanden

Wenn 1 Punkt fehlt: KEIN LAUNCH.
Wenn alle erfüllt: SOFORTIGER LAUNCH.
```

---

## 📦 Phase 2 — Direkt nach Launch (Woche 7-12)

```
Wenn Geld reinkommt und Feedback vorliegt:

Priorität nach Kunden-Feedback:
1. Web Push Notifications (VAPID)
2. Video-Kurse (Upload + Bunny.net + Whisper)
3. Custom Domains (acme.sh)
4. Gamification (XP, Streaks, Badges)
5. Nachbar-Erfolge Notification
6. Webinar-System (Modi 1-3)
```

---

## 📦 Phase 3 — Skalierung (Q2-Q3 2026)

```
1. Behavioral AI Engine (braucht Datenmasse aus Phase 1+2)
2. Voice-Clone (ElevenLabs Integration)
3. Auto-Pilot Mode (30 Tage KI-Übernahme)
4. ContentFlow Add-On
5. SmartCRM Add-On
6. Success Pattern Recognition
7. Remotion Video Studio
8. White-Label für Agenturen
```
