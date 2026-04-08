# 💎 Credit-System

> **Stand April 2026:** Das Admin-seitige Credit-System wurde abgeschafft.
> Glulando läuft auf **BYOK (Bring Your Own Key)** — €67/Monat Flat.
> Admins tragen ihre eigenen API-Kosten. Kein Credit-Tracking, keine Kontingente.

---

## Optionales Member-Credit-System

Admins können **für ihre eigenen Members** ein Credit-System aktivieren.
Das ist ein separates Feature — nicht mit dem Plattform-Zugang verknüpft.

### Wie es funktioniert

```
Admin aktiviert Member-Credits → legt Preis + Kontingent fest
Members kaufen Credits direkt beim Admin (via Stripe des Admins)
Credits steuern was Members mit dem KI-Agenten machen dürfen
```

### Admin-Einstellungen (`/admin/member-credits`)

- Member-Credit-System aktivieren / deaktivieren
- Freikontingent pro Member (z.B. 20 Credits/Monat gratis)
- Credit-Pakete definieren (Preis + Menge)
- Verbrauchskosten pro Feature festlegen

### Credit-Anzeige für Members

```
Navigation: 💎 47 Credits  [+ Kaufen]

Vor jeder KI-Aktion:
┌──────────────────────────────────┐
│ ⚡ Diese Aktion kostet 2 Credits │
│ Dein Guthaben: 47 Credits        │
│ [Weiter]   [Abbrechen]           │
└──────────────────────────────────┘
```

---

## Was komplett entfernt wurde

- ~~Admin-Credit-Kontingente (Starter/Pro/Enterprise)~~
- ~~Credit-Checkout für Admins~~
- ~~SuperAdmin Credit-Übersicht~~
- ~~Credit-Guards für Admin-Features~~
- ~~1 Credit = €0,09 Abrechnungsmodell~~
