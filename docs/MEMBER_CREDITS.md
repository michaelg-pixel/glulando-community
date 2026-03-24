# 💎 Member-Credits — Vollständige Dokumentation

## Kernprinzip (Final)

```
Monatsbeitrag = Plattform mieten (Community-Größe)
Credits       = KI nutzen (Admin zahlt, optional)

Der Member zahlt NIE direkt für KI.
Der Admin trägt alle KI-Kosten seiner Community.
```

---

## Grundprinzip & Geldfluss

```
Michael (SuperAdmin)
  └── verkauft Credits an Admin
        1 Credit = €0,09 (Michaels Preis, Michaels Marge)

Admin
  └── kauft Credits bei Michael
        Option A: rechnet Kosten in seinen Mitgliedspreis ein
                  → Members bekommen Credits inklusive, zahlen nichts extra
        Option B: verkauft Credits an seine Members weiter
                  → Admin setzt seinen eigenen Preis (seine Entscheidung)

Member
  └── nutzt KI aus dem Admin-Pool — zahlt selbst nichts
```

---

## Was Members kostet (finale Regelung)

### Immer kostenlos für Members

| Feature | Kosten |
|---|---|
| Community Feed (Posts, Likes, Kommentare) | kostenlos |
| Kurse & Webinare ansehen | kostenlos |
| KI-Agent Chat (bis 5 Nachrichten/Tag) | kostenlos |
| Dashboard, Profil, Einstellungen | kostenlos |
| Buddy System Matching | kostenlos |
| Support-Tickets | kostenlos |

### KI-Chat Regelung

```
Bis 5 Nachrichten/Tag pro Member  → kostenlos (inklusive im Admin-Abo)
Ab 6. Nachricht                   → 1 Credit pro 5 Nachrichten
                                    → läuft über Admin-Credits
                                    → Member merkt nichts davon
```

### Weitere KI-Features (laufen über Admin-Credits)

| Feature | Admin-Credits |
|---|---|
| KI-Begrüßung neuer Members | 1 Credit |
| KI-Navigation (pulsierende Bubble) | 1 Credit/Interaktion |
| KI-Presence (Erinnerungen, Check-ins) | 1 Credit/Aktion |
| KI-Kommentare auf Posts | 1 Credit |
| KI-Zusammenfassung nach Video | 1 Credit |
| Zertifikat generieren (PDF) | 2 Credits |
| Persönliche Fortschritts-Analyse | 2 Credits |
| Personalisierter Lernplan | 2 Credits |
| Bild-Generierung für Post | 1 Credit |

---

## KI-Features im Admin aktivieren/deaktivieren

```
Admin-Einstellungen → KI für meine Community:

KI-Begrüßung neuer Members    [OFF] ←→ [ON]
KI-Navigation (Bubble)        [OFF] ←→ [ON]
KI-Chat für Members           [OFF] ←→ [ON]
KI-Presence (Erinnerungen)    [OFF] ←→ [ON]

⚠️ Aktivierte KI-Features verbrauchen Admin-Credits
```

---

## Zwei Admin-Typen

**Typ A — Nur Plattform**
Kein KI aktiviert. Zahlt nur Monatsbeitrag.
Klassische Navigation. Members sehen kein KI-Interface.

**Typ B — KI-First Community**
Aktiviert Bubble + KI-Features.
Zahlt Monatsbeitrag + Credits nach Verbrauch.
Members werden persönlich durch die Community geführt —
in der Stimme des Coaches, 24/7.

---

## Kalkulation — 100 Members, alle KI aktiv

```
Täglich aktive Members (30%):    30 Members × 12 Nachrichten/Tag
  Gratis:                        5 Nachrichten
  Kostenpflichtig:               7 Nachrichten → 2 Credits/Tag
  Monat:                         30 × 2 × 30 = 1.800 Credits

Wöchentlich aktive (40%):       40 Members × 8 Nachrichten wenn aktiv
  Kostenpflichtig:               3 Nachrichten → 1 Credit
  Monat:                         40 × 1 × 12 Tage = 480 Credits

KI-Presence + Begrüßungen:      ~210 Credits/Monat

GESAMT:                          ~2.490 Credits/Monat
Admin zahlt:                     ~€224 an Credits
Deine Marge:                     ~€199 (89%)
```

---

## 🎁 Empfehlungs-Bonus (Referral)

Ein Admin bekommt **100 Credits** gutgeschrieben, wenn er einen neuen Admin
auf die Plattform bringt — aber **erst beim ersten Credit-Kauf** des geworbenen Admins.

```
Flow:
  Admin A teilt seinen Referral-Link
  → Admin B registriert sich über diesen Link
  → Admin B tätigt seinen ersten Credit-Kauf
  → Admin A bekommt automatisch 100 Credits gutgeschrieben
```

### Warum erst bei erstem Kauf?

```
Keine Fake-Registrierungen ausnutzbar.
Kein Bonus ohne echten Mehrwert für die Plattform.
Implementiert in AffiliateRewardService::processAfterPurchase()
  → Check 4 stellt sicher: reward_type = 'first_purchase', nur einmal pro User
```

### Werte & Konfiguration

| Parameter | Wert | Speicherort |
|---|---|---|
| Bonus-Credits bei erstem Kauf | **100 Credits** | `platform_settings.affiliate_credit_reward_purchase` |
| Registrierungs-Bonus (ohne Kauf) | 10 Credits | `platform_settings.affiliate_credit_reward_signup` |
| Aktiv | ja | `platform_settings.affiliate_credit_reward_active = 1` |
| Anpassbar pro Admin-Webapp | ja | Tabelle `referral_settings` überschreibt Plattform-Wert |

### Wirtschaftlichkeit

```
100 Credits = €9 wahrgenommener Wert für den werbenden Admin
Reale API-Kosten: ~€3 (nur bei Verbrauch, verteilt sich über Zeit)
Gewonnener Admin: zahlt im Schnitt X €/Monat an Credits → langfristig positiv
```

### 6 Anti-Fraud-Checks (implementiert)

```
1. Email des neuen Admins muss verifiziert sein
2. IP des Käufers darf nicht mit IP des Affiliate-Klicks übereinstimmen
3. Max. 5 Rewards pro Tag pro Affiliate
4. Nur einmal pro geworbenen User (first_purchase unique)
5. Kein Self-Referral
6. Mehr als 5 inaktive Referrals in 7 Tagen → pending_review
```

### DB-Eintrag bei Gutschrift

```sql
-- Typ in credit_transactions:
type = 'referral_reward'
description = 'Referral-Belohnung (User #XYZ)'
amount = 100

-- Bei Admin: geht direkt in webapp_credits
-- Bei Member: geht in user_credits, wird aus Admin-Pool abgezogen
```

---

## Admin-Konfiguration (Optional: Member-Credit-System)

Der Admin kann zusätzlich ein eigenes Member-Credit-System aktivieren,
wenn er seinen Members direkt Credits verkaufen möchte:

```
[ ] Member-Credit-System aktivieren

Wenn aktiviert:
  Startguthaben für neue Members:  [__] Credits
  Monatliche Gutschrift:           [__] Credits
  Member kann Credits nachkaufen:  [Ja / Nein]
```

**Option A — Credits inklusive im Mitgliedspreis**
Admin deaktiviert den Member-Kauf. KI-Kosten sind im Mitgliedspreis eingerechnet.

**Option B — Member kauft Credits nach**
Admin aktiviert Member-Checkout. Member kauft direkt beim Admin.
Admin setzt eigene Preise. Checkout läuft über Stripe des Admins.

```
Beispiel:
  Admin kauft bei Michael: 1.000 Credits für €69 (€0,069/Credit)
  Admin verkauft an Members: 100 Credits für €12 (€0,12/Credit)
  → Admin-Marge: +74% auf Credits
```

---

## Technische Umsetzung

### Credit-Pool-Hierarchie

```
webapp_credits (Admin-Pool)
  └── member_credits (Member-Pool, optional)
        → wird befüllt aus Admin-Pool
        → Admin-Pool wird bei jedem Member-Verbrauch belastet
        → Admin-Pool kann nie unter 0 sinken
```

### DB-Tabellen

```sql
CREATE TABLE member_credits (
    id             BIGINT PRIMARY KEY AUTO_INCREMENT,
    user_id        BIGINT NOT NULL,
    webapp_id      BIGINT NOT NULL,
    balance        INT NOT NULL DEFAULT 0,
    total_received INT NOT NULL DEFAULT 0,
    total_used     INT NOT NULL DEFAULT 0,
    created_at     TIMESTAMP DEFAULT NOW(),
    updated_at     TIMESTAMP DEFAULT NOW() ON UPDATE NOW(),
    UNIQUE KEY uq_member_credits (user_id, webapp_id)
);

ALTER TABLE webapps
    ADD COLUMN member_credits_enabled    BOOLEAN DEFAULT FALSE,
    ADD COLUMN member_credits_monthly    INT DEFAULT 0,
    ADD COLUMN member_credits_start      INT DEFAULT 0,
    ADD COLUMN member_credits_buyable    BOOLEAN DEFAULT FALSE;
```

---

## Zusammenfassung Verantwortlichkeiten

| Wer | Was |
|---|---|
| Michael | Bestimmt Credit-Preis (€0,09). Verdient an jedem Admin-Kauf. |
| Admin | Kauft Credits. Aktiviert KI-Features nach Wahl. Trägt alle KI-Kosten. |
| Member | Nutzt KI kostenlos (bis Freigrenze). Sieht nie glulando.de direkt. |
