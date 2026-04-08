# 🎁 Gifting & Referral-System

## Überblick

Zwei Wachstumsmechaniken ohne Werbebudget:

1. **Admin-Referral** — Admin wirbt neuen Admin → bekommt 30 Tage gratis
2. **Member-Referral** — Member wirbt Member → Bonus-Credits (nur wenn Admin Member-Credits aktiviert hat)

---

## Mechanik 1 — Admin wirbt Admin (Referral)

Jeder Admin bekommt einen persönlichen Referral-Link.

```
Admin A teilt seinen Referral-Link
→ Admin B registriert sich darüber
→ Admin B startet bezahltes Abo (€67/Monat)
→ Admin A bekommt automatisch 30 Tage kostenlos gutgeschrieben
```

### Warum das funktioniert

- Coaches kennen andere Coaches — natürliches Netzwerk
- 30 Tage gratis = fast €67 Wert — starker Anreiz
- Kein Budget nötig — läuft automatisch

### UX — Admin-Sicht

```
Admin-Dashboard → "Glulando empfehlen"

┌─────────────────────────────────────────────────────┐
│ 🔗 Empfehle Glulando — du bekommst 30 Tage gratis  │
│                                                     │
│ Dein Link: glulando.de/register?ref=ABC123          │
│ [Link kopieren]  [WhatsApp]  [Email]                │
│                                                     │
│ Bereits geworben: 2 Admins · 1 aktiv bezahlend ✅  │
│ Gutgeschrieben:   30 Tage kostenlos                 │
└─────────────────────────────────────────────────────┘
```

---

## Mechanik 2 — Member wirbt Member (nur mit Member-Credit-System)

Nur relevant wenn der Admin das optionale Member-Credit-System aktiviert hat.

```
Member A teilt seinen Einladungslink
→ Member B tritt über den Link bei
→ Member B kauft erstes Credit-Paket
→ Member A bekommt automatisch Bonus-Credits
→ Member B bekommt Willkommens-Credits extra
```

### Kosten für den Admin

```
Member B kauft Credits beim Admin
→ Admin zahlt Bonus-Credits aus seinem Budget an Member A
→ Admin konfiguriert selbst wie viele Bonus-Credits vergeben werden
→ Michael verdient nur am monatlichen Abo — nicht an Member-Credit-Käufen
```

### UX — Member-Sicht

```
┌─────────────────────────────────────────────────────┐
│ 🎁 Lade Freunde ein — beide gewinnen               │
│                                                     │
│ Dein Link: lars-fitness.glulando.de/join?ref=XYZ789 │
│ [Link kopieren]  [WhatsApp]  [Instagram]            │
│                                                     │
│ Dein Freund bekommt: 5 Bonus-Credits beim Start     │
│ Du bekommst:         10 Credits wenn er kauft       │
│                                                     │
│ Bereits eingeladen: 3 · 1 hat gekauft ✅            │
└─────────────────────────────────────────────────────┘
```

---

## DB — Referral-Tracking

```sql
-- Admin-Referrals
CREATE TABLE admin_referrals (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    referrer_id     BIGINT NOT NULL,
    referred_id     BIGINT NOT NULL,
    bonus_granted   BOOLEAN DEFAULT FALSE,
    created_at      TIMESTAMP DEFAULT NOW(),
    converted_at    TIMESTAMP NULL
);

-- Member-Referrals (nur wenn Member-Credit-System aktiv)
CREATE TABLE member_referrals (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    referrer_id     BIGINT NOT NULL,
    referred_id     BIGINT NOT NULL,
    webapp_id       BIGINT NOT NULL,
    bonus_granted   BOOLEAN DEFAULT FALSE,
    bonus_credits   INT DEFAULT 10,
    created_at      TIMESTAMP DEFAULT NOW(),
    converted_at    TIMESTAMP NULL
);
```
