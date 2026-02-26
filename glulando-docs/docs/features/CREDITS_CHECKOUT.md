# 💎 Credit-System — Checkout, Admin & Customer UX

## Übersicht

Dieses Dokument ergänzt CREDITS.md und beschreibt:
- SuperAdmin: Plattform-weite Credit-Übersicht
- Kunden-Admin: Credit-Verwaltung pro WebApp
- End-User: Credit-Anzeige + Nachkaufen
- Checkout-System: Stripe (empfohlen) vs. Digistore24

---

## 💳 CHECKOUT — Empfehlung: Stripe (primär)

**Vorteile Stripe:**
- Alle Pakete auf EINER Checkout-Seite auswählbar
- Direkte Gutschrift via Webhook
- Keine Provision an Digistore24 (spart 5–7%)
- Apple Pay / Google Pay out-of-the-box

**Empfohlene Lösung: Beide parallel**
- Stripe → primärer Checkout
- Digistore24 → Fallback + Affiliate-Tracking

---

## 🔔 Automatische Warnungen

- Guthaben < 50 Credits → gelbe Warnung + Email
- Guthaben < 10 Credits → rote Warnung + dringende Email
- Guthaben = 0 → Features gesperrt

---

## 📍 Einordnung

Phase 6.2 — Credit-System (Woche 6–7)
