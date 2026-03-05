# 💎 Credit-System — Checkout, Admin & Customer UX

## Übersicht

Dieses Dokument ergänzt CREDITS.md und beschreibt:
- SuperAdmin: Plattform-weite Credit-Übersicht
- Kunden-Admin: Credit-Pakete konfigurieren (Preise, Größen)
- Member: Credit-Anzeige + Nachkaufen
- Checkout-System: Stripe (primär) vs. Digistore24

---

## 🏗️ Wer kauft was?

```
❌ FALSCH (alt):  Admin kauft Credits und reicht sie durch
✅ RICHTIG (neu): Member kauft Credits DIREKT bei glulando

Admin-Rolle beim Credit-System:
  → Aktiviert Member-Credits in seinen WebApp-Einstellungen
  → Legt Paket-Größen fest (z.B. 100 Cr, 300 Cr, 1000 Cr)
  → Legt Preise pro Paket fest (innerhalb glulando-Limits)
  → Sieht Übersicht aller Member-Transaktionen
  → Kauft NUR eigene Abo-Credits nach (für Admin-Nutzung)

Member-Rolle:
  → Sieht verfügbare Credit-Pakete im Dashboard
  → Kauft direkt per Stripe (Apple Pay, Google Pay, Karte)
  → Credits sofort verfügbar nach Webhook-Bestätigung
```

---

## 👑 SUPERADMIN — Plattform-Übersicht Credits

```
Dashboard-Widget:
┌─────────────────────────────────────────────────────┐
│ 💎 Credits — Plattform-Übersicht                    │
│                                                     │
│ Gesamt verkauft heute:    +2.450 Credits  (+€220)   │
│ Gesamt verbraucht heute:  -1.820 Credits             │
│ Aktive WebApps mit < 50 Credits:  12 ⚠️             │
│                                                     │
│ [Vollständige Übersicht →]                          │
└─────────────────────────────────────────────────────┘
```

**SuperAdmin-Aktionen:**
- Credits manuell gutschreiben / abziehen (mit Audit Log)
- Transaktions-Historie je WebApp einsehen
- Warn-Emails manuell auslösen
- Credit-Kosten je Feature konfigurieren (plattformweit)

---

## 🛒 KUNDEN-ADMIN — Credit-Pakete konfigurieren

*Erreichbar unter: /admin/settings/credits*

```
Admin definiert die Pakete die seine Members kaufen können:

┌─────────────────────────────────────────────────┐
│ ⚙️ Credit-Pakete für meine Members              │
│                                                 │
│ Paket 1:  [ 100  ] Credits  für  [ €12 ]       │
│ Paket 2:  [ 300  ] Credits  für  [ €27 ]       │
│ Paket 3:  [ 1000 ] Credits  für  [ €75 ]       │
│                                                 │
│ ⚠️ Mindestpreis: €0,09/Credit (Plattform-Limit) │
│ [Pakete speichern]                              │
└─────────────────────────────────────────────────┘
```

Admin-Übersicht (read-only):
- Welche Members wie viele Credits haben
- Transaktionshistorie aller Members
- Gesamtumsatz über Credit-Verkäufe

---

## 🏠 MEMBER — Credit-Kauf UI

```
┌───────────────────────────────────────────────────┐
│ 💎 Credits nachkaufen                             │
│                                                   │
│  ○  100 Credits     €12   (€0,12/Cr)             │
│  ●  300 Credits     €27   (€0,09/Cr)  Beliebt    │
│  ○  1000 Credits    €75   (€0,075/Cr) Bestes P/L │
│                                                   │
│ Dein Guthaben: 12 Credits                         │
│                                                   │
│ [Jetzt kaufen — Stripe]                           │
│ 🔒 Sicher bezahlen mit Apple Pay / Google Pay     │
└───────────────────────────────────────────────────┘
```

**Automatische Warnungen an Member:**
- Guthaben < 50 Credits → gelbe Warnung im Dashboard
- Guthaben < 10 Credits → rote Warnung + Email
- Guthaben = 0 → Generierungen gesperrt + Kauf-CTA

---

## 💳 CHECKOUT — Stripe (primär)

**Vorteile Stripe:**
- Alle Pakete auf EINER Checkout-Seite auswählbar
- Direkte Gutschrift via Webhook (sofort verfügbar)
- Keine Provision an Digistore24 (spart 5–7%)
- Apple Pay / Google Pay out-of-the-box

**Empfohlene Lösung: Beide parallel**
- Stripe → primärer Checkout für Member
- Digistore24 → Fallback + Affiliate-Tracking

---

## 📍 Einordnung

Phase 6.2 — Credit-System (Woche 6–7):
- DB-Tabellen: webapp_credits, credit_transactions, credit_costs
- CreditService: deduct(), grant(), getBalance()
- Stripe Webhook: automatische Gutschrift nach Kauf
- Admin UI: Pakete konfigurieren
- Member UI: Guthaben + Kauf-Flow
- SuperAdmin: Plattform-Übersicht + manuelle Anpassung
