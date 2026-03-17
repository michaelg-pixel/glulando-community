# 💎 Member-Credits — Vollständige Dokumentation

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
  └── nutzt Credits aus dem Pool seines Admins
```

**Wichtig:** Michael verdient immer nur am Admin-Kauf. Was der Admin
danach mit den Credits macht (inklusive anbieten oder weiterverkaufen),
ist vollständig seine Entscheidung. Es gibt keinen direkten
Kauf-Flow von Member zu Michael.

---

## Was Members mit Credits bezahlen

Basis-Features sind für Members immer kostenlos — sie laufen über
den Admin-Pool ohne Credit-Abzug beim Member:

| Feature | Kosten für Member |
|---|---|
| Community Feed (Posts, Likes, Kommentare) | kostenlos |
| Kurse & Webinare ansehen | kostenlos |
| KI-Agent Chat (bis 20 Nachrichten/Tag) | kostenlos |
| Dashboard, Profil, Einstellungen | kostenlos |
| Buddy System Matching | kostenlos |
| Support-Tickets | kostenlos |

KI-intensive Features kosten Credits aus dem Member-Pool
(nur wenn Admin das Member-Credit-System aktiviert hat):

| Feature | Credits |
|---|---|
| KI-Agent Chat über 20 Nachrichten/Tag | 1 Credit / 5 Nachrichten |
| Zertifikat generieren (PDF) | 2 Credits |
| Persönliche Fortschritts-Analyse (KI) | 2 Credits |
| KI-Zusammenfassung nach Video | 1 Credit |
| Personalisierter Lernplan (KI) | 2 Credits |
| Quiz per KI generieren lassen | 2 Credits |
| Bild-Generierung für Community-Post | 1 Credit |
| Nischen- oder Business-Analyse (KI) | 3 Credits |

---

## Admin-Konfiguration

Der Admin entscheidet im Dashboard unter Einstellungen → Credits:

```
[ ] Member-Credit-System aktivieren

Wenn aktiviert:
  Startguthaben für neue Members:  [__] Credits
  Monatliche Gutschrift:           [__] Credits
  Member kann Credits nachkaufen:  [Ja / Nein]
```

### Option A — Credits inklusive (Empfehlung)

Admin deaktiviert den Member-Kauf. Credits werden monatlich
automatisch aus dem Admin-Pool gutgeschrieben.

```
Beispielkalkulation:
  Mitgliedspreis:      €97/Monat
  Credit-Budget/Member: 30 Credits/Monat = €2,70 Kosten bei Michael
  Marge bleibt beim Admin, KI-Kosten sind eingepreist.
```

### Option B — Member kauft Credits nach

Admin aktiviert den Member-Checkout. Member sieht in der App
einen "Credits kaufen" Button. Checkout läuft über Stripe des Admins.
Admin setzt Pakete und Preise selbst.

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

Bei jedem Credit-Verbrauch eines Members:
1. Member-Pool wird um X reduziert
2. Admin-Pool wird um X reduziert
3. Transaktion in `credit_transactions` mit `user_id` gespeichert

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

-- Monatliche Gutschriften-Konfiguration pro WebApp
ALTER TABLE webapps
    ADD COLUMN member_credits_enabled    BOOLEAN DEFAULT FALSE,
    ADD COLUMN member_credits_monthly    INT DEFAULT 0,
    ADD COLUMN member_credits_start      INT DEFAULT 0,
    ADD COLUMN member_credits_buyable    BOOLEAN DEFAULT FALSE;
```

### CreditService — Member-Deduction

```php
public function deductMember(int $userId, int $webappId, string $featureKey): bool
{
    $cost = $this->getCost($featureKey);

    DB::beginTransaction();
    try {
        // Member-Pool prüfen
        $member = DB::selectOne(
            "SELECT balance FROM member_credits WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        if (!$member || $member->balance < $cost) {
            DB::rollBack();
            return false;
        }

        // Member-Pool abziehen
        DB::update(
            "UPDATE member_credits SET balance = balance - ?, total_used = total_used + ?
             WHERE user_id = ? AND webapp_id = ? AND balance >= ?",
            [$cost, $cost, $userId, $webappId, $cost]
        );

        // Admin-Pool ebenfalls abziehen
        DB::update(
            "UPDATE webapp_credits SET balance = balance - ?, total_used = total_used + ?
             WHERE webapp_id = ? AND balance >= ?",
            [$cost, $cost, $webappId, $cost]
        );

        // Transaktion loggen
        DB::insert(
            "INSERT INTO credit_transactions
             (webapp_id, user_id, type, amount, feature_key, balance_after)
             VALUES (?, ?, 'member_usage', ?, ?, ?)",
            [$webappId, $userId, -$cost, $featureKey,
             $this->getMemberBalance($userId, $webappId)]
        );

        DB::commit();
        return true;
    } catch (Exception $e) {
        DB::rollBack();
        throw $e;
    }
}
```

### Monatliche Gutschrift (Cron)

```php
// Läuft am 1. des Monats, 00:00 Uhr
public function grantMonthlyToMembers(int $webappId): void
{
    $config = DB::selectOne(
        "SELECT member_credits_enabled, member_credits_monthly
         FROM webapps WHERE id = ?",
        [$webappId]
    );

    if (!$config->member_credits_enabled || $config->member_credits_monthly <= 0) {
        return;
    }

    $credits = $config->member_credits_monthly;

    // Alle aktiven Members dieser WebApp
    $members = DB::select(
        "SELECT user_id FROM member_credits WHERE webapp_id = ?",
        [$webappId]
    );

    foreach ($members as $m) {
        DB::update(
            "UPDATE member_credits
             SET balance = balance + ?, total_received = total_received + ?
             WHERE user_id = ? AND webapp_id = ?",
            [$credits, $credits, $m->user_id, $webappId]
        );

        // Admin-Pool informieren (kein Abzug — Admin hat bereits gezahlt)
        DB::insert(
            "INSERT INTO credit_transactions
             (webapp_id, user_id, type, amount, description, balance_after)
             VALUES (?, ?, 'member_monthly_grant', ?, 'Monatliche Gutschrift', ?)",
            [$webappId, $m->user_id, $credits,
             $this->getMemberBalance($m->user_id, $webappId)]
        );
    }
}
```

---

## UX — Member-Ansicht

### Credit-Badge in der Navigation

```
Normale Navigation (Member-Credits deaktiviert):
  Community | Kurse | KI-Coach | Profil

Navigation (Member-Credits aktiv):
  Community | Kurse | KI-Coach | 💎 47 | Profil
```

### Wenn Credits leer sind

```
┌───────────────────────────────────────────┐
│ ⚠️  Nicht genug Credits                  │
│                                           │
│ Für diese Aktion werden 2 Credits         │
│ benötigt. Dein Guthaben: 0               │
│                                           │
│ [Credits kaufen]      ← nur wenn Admin   │
│                          buyable = true  │
│                                           │
│ Oder wende dich an [Community-Name]      │
└───────────────────────────────────────────┘
```

---

## Zusammenfassung Verantwortlichkeiten

| Wer | Was |
|---|---|
| Michael | Bestimmt Credit-Preis (€0,09). Verdient an jedem Admin-Kauf. |
| Admin | Kauft Credits bei Michael. Entscheidet ob Members Credits brauchen, bekommen oder kaufen können. |
| Member | Nutzt Credits aus dem Pool seines Admins. Sieht nie glulando.de. |
