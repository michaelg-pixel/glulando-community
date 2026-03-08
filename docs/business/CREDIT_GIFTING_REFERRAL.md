# 🎁 Credit-Gifting & Referral-System

## Grundprinzip

Zwei sich ergänzende Wachstumsmechaniken die virales Wachstum erzeugen —
ohne Werbebudget und ohne dass Michael direkt akquirieren muss.

---

## Mechanik 1 — Coach verschenkt Credits an Members

### Was passiert

Der Coach kauft Credits bei Glulando und verteilt sie als
Willkommensgeschenk an seine Members.

```
Coach kauft 500 Credits bei Glulando     → Michael verdient
Coach verteilt Ø 20 Credits pro Member   → Member erlebt KI sofort
Member nutzt Credits                     → kauft nach wenn leer
```

### Warum das funktioniert

- Coach positioniert sich als großzügig gegenüber seiner Community
- Member erlebt den KI-Coach ohne eigenes Risiko
- Erste Erfahrung ist positiv → höhere Bereitschaft nachzukaufen
- Coach hat aktives Interesse daran Credits zu kaufen — nicht nur für sich

### Technische Umsetzung

```
Admin-Dashboard → "Credits an Members verteilen"
  Optionen:
    A) Alle Members gleichmäßig (z.B. 20 Credits pro Member)
    B) Neuen Members automatisch bei Registrierung (z.B. 10 Credits)
    C) Manuell an einzelne Members

Quelle: immer das Credit-Konto des Admins
→ Admin kauft Credits → verteilt sie → Glulando verdient
```

### Credit-Abzug

```
Admin hat 500 Credits
Verteilt 20 Credits × 25 Members = 500 Credits abgezogen
Admin-Konto: 0 Credits → muss nachkaufen
```

---

## Mechanik 2 — Member wirbt Member (Referral)

### Was passiert

Jeder Member bekommt einen persönlichen Einladungslink.
Wenn ein geworbener Member beitritt und Credits kauft —
bekommt der werbende Member Bonus-Credits.

```
Member A teilt seinen Link
→ Member B tritt über den Link bei
→ Member B kauft erstes Credit-Paket (€9)
→ Member A bekommt automatisch 10 Bonus-Credits
→ Member B bekommt 5 Willkommens-Credits extra
```

### Wichtig — wer zahlt die Bonus-Credits?

```
NICHT Michael direkt.

Die Bonus-Credits kommen aus dem Credit-Budget des Admins
ODER Michael gibt einen kleinen Anteil des Verkaufserlöses zurück.

Empfehlung:
  Member B kauft 100 Credits für €9,00
  → Michael behält €8,10 (90%)
  → 10 Bonus-Credits (€0,90) gehen an Member A
  → kostet Michael maximal 10% des Erlöses
  → generiert aber einen neuen zahlenden Member
```

### Warum das funktioniert

- Member A hat aktiven Anreiz die Community zu empfehlen
- Coach wächst organisch ohne eigenen Aufwand
- Jeder neue Member durch Referral ist bereits warm — kein Kaltakquise
- Kosten für Michael minimal — nur bei erfolgreichem Kauf

### Technische Umsetzung

```sql
-- Referral-Tracking Tabelle
CREATE TABLE member_referrals (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    referrer_id     BIGINT NOT NULL,   -- Member der geworben hat
    referred_id     BIGINT NOT NULL,   -- neu geworbener Member
    webapp_id       BIGINT NOT NULL,
    bonus_granted   BOOLEAN DEFAULT FALSE,
    bonus_credits   INT DEFAULT 10,
    created_at      TIMESTAMP DEFAULT NOW(),
    converted_at    TIMESTAMP NULL     -- wann erster Kauf erfolgte
);
```

```
Einladungslink: lars-fitness.glulando.de/register?ref=ABC123

Bei Registrierung:
  → referrer_id in member_referrals speichern

Bei erstem Credit-Kauf des geworbenen Members:
  → Bonus-Credits automatisch an Referrer gutschreiben
  → member_referrals.bonus_granted = TRUE
  → member_referrals.converted_at = NOW()
```

---

## Der kombinierte Effekt

```
Coach verschenkt 20 Credits an 50 Members
→ 50 Members erleben KI → 20 kaufen nach (40%)
→ 20 Members teilen Referral-Link
→ 40 neue Members kommen rein
→ 15 davon kaufen Credits
→ 15 × €9 = €135 neuer Umsatz
→ Referrer bekommen je 10 Bonus-Credits (kostet Michael ~€13,50)
→ Netto-Umsatz: ~€121,50 ohne einen Euro Werbung
```

---

## Viraler Loop

```
Coach kauft Credits → verschenkt an Members
        ↓
Members erleben KI → kaufen selbst Credits
        ↓
Members werben neue Members → Referral-Bonus
        ↓
Neue Members erleben KI → kaufen Credits
        ↓
Coach hat mehr aktive Members → verkauft mehr Kurse
        ↓
Coach kauft mehr Credits für neuen Content
        ↓
Loop beginnt von vorne
```

---

## UX — Admin-Sicht

```
Admin-Dashboard → Bereich "Community wachsen lassen"

┌─────────────────────────────────────────────────────┐
│ 🎁 Credits verschenken                              │
│                                                     │
│ Dein Guthaben: 847 Credits                          │
│                                                     │
│ Neuen Members automatisch geben:  [10 Credits ▾]   │
│ Allen aktiven Members jetzt geben: [20 Credits ▾]  │
│                                                     │
│ [Jetzt verteilen — kostet 500 Credits]              │
└─────────────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────┐
│ 🔗 Referral-Programm                               │
│                                                     │
│ Deine Members werben gerade:                        │
│ 12 aktive Referral-Links                            │
│ 8 neue Members diese Woche gewonnen                 │
│ 3 davon haben bereits Credits gekauft               │
│                                                     │
│ Bonus pro erfolgreichem Referral: 10 Credits        │
│ [Einstellungen anpassen]                            │
└─────────────────────────────────────────────────────┘
```

---

## UX — Member-Sicht

```
Member-Dashboard → "Freunde einladen"

┌─────────────────────────────────────────────────────┐
│ 🎁 Lade Freunde ein — beide gewinnen               │
│                                                     │
│ Dein Link:                                          │
│ lars-fitness.glulando.de/register?ref=XYZ789        │
│ [Link kopieren]  [WhatsApp]  [Instagram]            │
│                                                     │
│ Dein Freund bekommt: 5 Bonus-Credits beim Start     │
│ Du bekommst:         10 Credits wenn er kauft       │
│                                                     │
│ Bereits eingeladen: 3 Freunde · 1 hat gekauft ✅   │
│ Verdient:           10 Credits                      │
└─────────────────────────────────────────────────────┘
```

---

## Einordnung in die Umsetzungs-Reihenfolge

```
Phase 7 — Nach Launch (Wachstum):
  ├── 7.1 Credit-Gifting (Admin verteilt Credits)
  │       DB: webapp_credits Abzug bei Verteilung
  │       Frontend: Admin-Widget "Credits verschenken"
  │       Logic: Auto-Gift bei Member-Registrierung (optional)
  │
  └── 7.2 Referral-System
          DB: member_referrals Tabelle
          Logic: Referral-Link generieren bei Registrierung
          Logic: Bonus-Gutschrift bei erstem Kauf des Geworbenen
          Frontend: Member-Widget "Freunde einladen"
          Frontend: Admin-Stats "Referral-Übersicht"
```
