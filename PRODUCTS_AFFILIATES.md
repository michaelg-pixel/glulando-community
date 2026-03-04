# 🛒 PRODUCTS & AFFILIATES — Admin Produkt-Katalog

*KI-Agent greift automatisch auf diesen Katalog zu wenn Purchase-Intent erkannt wird*

---

## 🎯 KONZEPT

```
Admin pflegt seinen Produkt-Katalog (eigene Produkte + Affiliate-Empfehlungen)
KI-Agent analysiert Member-Gespräch laufend auf Purchase-Intent-Signale
Ab Score >= 3 → Agent empfiehlt das passende Produkt kontextuell
Cooldown verhindert wiederholte Empfehlungen desselben Produkts
```

---

## 🗄️ DATENBANK

```sql
-- Produkt-Katalog des Admins
CREATE TABLE admin_products (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id       BIGINT NOT NULL,
    type            ENUM('own','affiliate') NOT NULL,
    -- own       = eigenes Produkt (Stripe / Digistore24)
    -- affiliate = Partnerprodukt mit Provision
    name            VARCHAR(255) NOT NULL,
    description     TEXT,
    price_eur       DECIMAL(10,2) NULL,         -- NULL = Preis variabel / auf Anfrage
    currency        VARCHAR(10) DEFAULT 'EUR',
    buy_url         VARCHAR(500) NOT NULL,       -- Checkout- oder Affiliate-Link
    commission_pct  DECIMAL(5,2) NULL,           -- nur bei type=affiliate
    tags            JSON,
    -- Tags = Keywords für Agent-Matching
    -- z.B. ["kurs","email-liste","traffic","ads","instagram"]
    pitch_mode      ENUM('soft','hard') DEFAULT 'soft',
    -- soft = kurz erwähnen, nicht aufdringlich
    -- hard = aktiv empfehlen mit CTA
    cooldown_days   INT DEFAULT 3,
    active          BOOLEAN DEFAULT TRUE,
    sort_order      INT DEFAULT 0,
    created_at      TIMESTAMP DEFAULT NOW(),
    updated_at      TIMESTAMP DEFAULT NOW() ON UPDATE NOW(),
    INDEX idx_webapp (webapp_id),
    INDEX idx_type   (type)
);

-- Purchase-Intent Tracking pro Member
CREATE TABLE member_purchase_intent (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    user_id         BIGINT NOT NULL,
    webapp_id       BIGINT NOT NULL,
    product_id      BIGINT NOT NULL,
    intent_score    INT DEFAULT 0,
    -- Score steigt bei Intent-Signalen (max 10)
    last_signal_at  TIMESTAMP NULL,
    recommended_at  TIMESTAMP NULL,     -- wann zuletzt empfohlen
    clicked_at      TIMESTAMP NULL,     -- hat Member auf Link geklickt?
    converted_at    TIMESTAMP NULL,     -- hat Member gekauft? (Webhook)
    created_at      TIMESTAMP DEFAULT NOW(),
    updated_at      TIMESTAMP DEFAULT NOW() ON UPDATE NOW(),
    UNIQUE KEY uq_intent (user_id, product_id),
    INDEX idx_webapp_user (webapp_id, user_id)
);
```

---

## 📊 INTENT-SCORE SIGNALE

```
Der KI-Agent erhöht den Score wenn der Member diese Signale zeigt:

+1 = Frage nach Preis/Kosten eines Themas
+1 = Nennung von Tool/Produkt/Kurs im Gespräch
+1 = Frage nach Empfehlung ("was würdest du empfehlen?")
+1 = Frustration mit aktuellem Setup / Tool
+2 = Direkte Kaufabsicht ("ich will kaufen", "wie bekomme ich")
+2 = Vergleich von Optionen ("was ist besser: X oder Y?")
+3 = Explizite Nachfrage nach dem Produkt selbst

Empfehlung wird ausgelöst wenn:
  intent_score >= 3
  UND recommended_at > cooldown_days Tage alt (oder NULL)
  UND Produkt-Tags matchen mit Kontext der letzten 5 Nachrichten
```

---

## 🤖 KI-AGENT INTEGRATION

### System-Prompt Erweiterung (wird automatisch geladen)

```
Der Agent erhält beim Chat-Start automatisch den Produkt-Katalog
des Admins als Kontext — formatiert und komprimiert.

API-Endpunkt: GET /api/v1/agent/products-context
→ gibt komprimiertes JSON zurück: id, name, description, tags, pitch_mode, buy_url
→ wird in den Agent-System-Prompt als Sektion "VERFÜGBARE PRODUKTE" eingefügt
→ max. 2000 Tokens — bei vielen Produkten: nur aktive + nach sort_order
```

### Intent-Detection im AgentController

```php
// AgentController::detectPurchaseIntent()

private function detectPurchaseIntent(int $userId, int $webappId, string $message): void
{
    $signals = [
        'preis|kosten|wie viel|was kostet|wie teuer'  => 1,
        'empfehlung|empfiehlst du|was ist gut'         => 1,
        'problem|klappt nicht|frustriert|nervt'        => 1,
        'kaufen|bestellen|wie bekomme ich|zugang'      => 2,
        'vergleich|besser.*oder|unterschied zwischen'  => 2,
    ];

    $scoreAdd = 0;
    foreach ($signals as $pattern => $points) {
        if (preg_match("/$pattern/iu", $message)) {
            $scoreAdd += $points;
        }
    }

    if ($scoreAdd > 0) {
        $this->productService->updateIntentScore($userId, $webappId, $scoreAdd, $message);
    }
}
```

### Empfehlung erzeugen (weich / hart)

```
SOFT PITCH (pitch_mode = 'soft'):
  Agent erwähnt Produkt beiläufig am Ende der Antwort:
  "Nebenbei: [Name] könnte für dich interessant sein → [Link]"

HARD PITCH (pitch_mode = 'hard'):
  Agent baut Empfehlung aktiv in Antwort ein:
  "Für genau dieses Problem gibt es eine Lösung die ich dir empfehle:
   [Name] — [Description]. Hier kannst du direkt starten: [Link]"
  + Card-UI mit Name, Preis, CTA-Button
```

---

## 🖥️ ADMIN FRONTEND — /admin/products

### Tab 1 — Eigene Produkte

```
+----------------------------------------------------+
| [+ Produkt hinzufügen]                             |
+----------------------------------------------------+
| Name          Preis    Link  Tags  Modus   Aktiv   |
| -------------------------------------------------- |
| Kurs: E-Mail  €197     [🔗]  [📌]  Soft    [✅] ✏ 🗑|
| Coaching 1:1  €997     [🔗]  [📌]  Hard    [✅] ✏ 🗑|
| Ebook Bundle  €47      [🔗]  [📌]  Soft    [✅] ✏ 🗑|
+----------------------------------------------------+
```

### Tab 2 — Affiliate-Programme

```
+----------------------------------------------------+
| [+ Affiliate hinzufügen]                           |
+----------------------------------------------------+
| Name         Provision  Link  Tags  Modus   Aktiv  |
| -------------------------------------------------- |
| Builderall   30%        [🔗]  [📌]  Soft    [✅] ✏ 🗑|
| GetResponse  25%        [🔗]  [📌]  Hard    [✅] ✏ 🗑|
+----------------------------------------------------+
```

### Produkt-Formular (Modal — max. 2 Spalten auf Desktop, 1 auf Mobile)

```
Name:                 [_______________________________]
Beschreibung:         [_______________________________]
Typ:                  ( ) Eigenes Produkt  ( ) Affiliate
Preis (€):            [_______]  leer = "auf Anfrage"
Provision (%):        [_______]  nur bei Affiliate
Kauflink:             [_______________________________]
Tags (Komma):         [kurs, email-liste, traffic ...]
Pitch-Modus:          ( ) Soft — subtil erwähnen
                      (•) Hard — aktiv empfehlen + CTA
Cooldown-Tage:        [3]
Aktiv:                [✓]
[Speichern]  [Abbrechen]
```

### Tab 3 — Intent Analytics

```
Produkt           Empfohlen  Geklickt  Konversionen
-------------------------------------------------
Kurs: E-Mail      47x        23x       8  (17%)
Coaching 1:1      12x         7x       2  (17%)
Builderall        31x        14x       5  (16%)
```

---

## 🔌 API-ENDPUNKTE

```
Admin — CRUD:
GET    /api/v1/admin/products              → Alle Produkte der WebApp
POST   /api/v1/admin/products              → Produkt anlegen
PATCH  /api/v1/admin/products/{id}         → Produkt bearbeiten
DELETE /api/v1/admin/products/{id}         → Produkt löschen

Admin — Analytics:
GET    /api/v1/admin/products/analytics    → Intent-Statistiken (30 Tage)

Agent — Intern:
GET    /api/v1/agent/products-context      → Komprimierter Kontext für System-Prompt
POST   /api/v1/agent/intent/signal         → Intent-Signal melden + Score erhöhen
POST   /api/v1/agent/intent/click          → Click auf Empfehlung tracken
```

---

## 📱 MOBILE

```
Admin-Formular:   Single-Column, Touch-freundliche Toggles
Analytics-Tab:    Swipeable Cards statt Tabelle
Tags-Input:       Chip-Input mit Autocomplete
```

---

## 🚀 UMSETZUNGS-REIHENFOLGE

```
1. DB:          admin_products + member_purchase_intent anlegen
2. Service:     ProductService — CRUD + intentScore-Logik
3. Controller:  ProductController (7 Endpunkte) + AgentController-Erweiterung
4. Routes:      api.php — neue Endpunkte registrieren
5. Frontend:    admin-products.js (Tab-Layout, Modal, Analytics)
6. app.php:     Route /admin/products + Script-Tag mit Cache-Bust
```

---

## 💡 WEITERE AUSBAUSTUFEN

```
A) Produkt-Card im Chat-UI:
   Wenn Agent Produkt empfiehlt → Mini-Card mit Name, Preis, CTA-Button

B) Saison-Steuerung:
   Produkt nur zwischen Start- und Enddatum aktiv
   (z.B. Black-Friday-Angebot 24.11–26.11)

C) Member-Blacklist pro Produkt:
   Wenn Member bereits gekauft (via Webhook-Flag) → nie wieder empfehlen

D) Empfehlungs-Sequenz:
   Admin definiert Reihenfolge: erst Produkt A, dann B, dann C
   Agent folgt Sequenz pro Member-Journey

E) A/B-Test für Pitches:
   Zwei Beschreibungsvarianten → Agent wechselt ab
   Analytics zeigen welche Variante besser konvertiert
```
