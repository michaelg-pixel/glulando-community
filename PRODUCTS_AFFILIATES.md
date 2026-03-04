# 🛒 PRODUCTS & AFFILIATES — Admin Produkt-Katalog

*KI-Agent greift automatisch auf diesen Katalog zu wenn Purchase-Intent erkannt wird*

---

## 🎯 KONZEPT

```
Admin pflegt seinen Produkt-Katalog (eigene Produkte + Affiliate-Empfehlungen)
KI-Agent analysiert Member-Gespräch laufend auf Purchase-Intent-Signale
Ab Score >= 3 → Agent empfiehlt das passende Produkt kontextuell
Cooldown verhindert wiederholte Empfehlungen desselben Produkts
Bereits gekaufte Produkte werden NIE wieder empfohlen (Kauf-Blacklist)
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
    converted_at    TIMESTAMP NULL,     -- Kaufzeitpunkt (gesetzt via Webhook)
    converted_source VARCHAR(50) NULL,  -- 'stripe','digistore24','manual'
    -- converted_at gesetzt = Produkt wird NIE mehr empfohlen
    created_at      TIMESTAMP DEFAULT NOW(),
    updated_at      TIMESTAMP DEFAULT NOW() ON UPDATE NOW(),
    UNIQUE KEY uq_intent (user_id, product_id),
    INDEX idx_webapp_user (webapp_id, user_id),
    INDEX idx_converted   (converted_at)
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
  UND converted_at IS NULL           ← Pflicht: noch nicht gekauft
  UND recommended_at > cooldown_days Tage alt (oder NULL)
  UND Produkt-Tags matchen mit Kontext der letzten 5 Nachrichten
```

---

## 🚫 KAUF-BLACKLIST (Pflichtfeature)

```
Wenn Member ein Produkt kauft → converted_at wird gesetzt → Empfehlungen stoppen.

Drei Wege wie converted_at gesetzt wird:

1. STRIPE WEBHOOK (eigene Produkte):
   checkout.session.completed → metadata.product_id vorhanden
   → UPDATE member_purchase_intent SET converted_at = NOW(), converted_source = 'stripe'
     WHERE user_id = ? AND product_id = ?

2. DIGISTORE24 IPN WEBHOOK (eigene Produkte + Affiliates):
   event = 'order_completed' → buyer_email matchen → user_id ermitteln
   → UPDATE member_purchase_intent SET converted_at = NOW(), converted_source = 'digistore24'

3. MANUELLE MARKIERUNG (Admin):
   Admin kann im Intent-Analytics Tab einen Member manuell als "Käufer" markieren
   (z.B. wenn Kauf außerhalb der Plattform erfolgte)
   → UPDATE ... SET converted_at = NOW(), converted_source = 'manual'
```

### Logik im AgentController

```php
// Vor jeder Empfehlung prüfen ob bereits gekauft
private function isAlreadyPurchased(int $userId, int $productId): bool
{
    $row = $this->db->queryOne(
        'SELECT converted_at FROM member_purchase_intent
         WHERE user_id = ? AND product_id = ? AND converted_at IS NOT NULL',
        [$userId, $productId]
    );
    return $row !== null;
}

// Nur empfehlen wenn NICHT bereits gekauft
if (!$this->isAlreadyPurchased($userId, $product['id'])) {
    // Empfehlung generieren
}
```

### Webhook-Handler Erweiterung

```php
// WebhookController::handleStripe() — Erweiterung
case 'checkout.session.completed':
    $productId = $session->metadata->admin_product_id ?? null;
    $userId    = $session->metadata->user_id ?? null;

    if ($productId && $userId) {
        $this->db->execute(
            'INSERT INTO member_purchase_intent
             (user_id, webapp_id, product_id, converted_at, converted_source)
             VALUES (?, ?, ?, NOW(), "stripe")
             ON DUPLICATE KEY UPDATE
             converted_at = NOW(), converted_source = "stripe"',
            [$userId, $webappId, $productId]
        );
    }
    break;
```

---

## 🤖 KI-AGENT INTEGRATION

### System-Prompt Erweiterung (wird automatisch geladen)

```
Der Agent erhält beim Chat-Start automatisch den Produkt-Katalog
des Admins als Kontext — formatiert und komprimiert.

API-Endpunkt: GET /api/v1/agent/products-context
→ gibt komprimiertes JSON zurück: id, name, description, tags, pitch_mode, buy_url
→ bereits gekaufte Produkte (converted_at IS NOT NULL) werden HERAUSGEFILTERT
→ wird in den Agent-System-Prompt als Sektion "VERFÜGBARE PRODUKTE" eingefügt
→ max. 2000 Tokens — bei vielen Produkten: nur aktive + nach sort_order
```

### Intent-Detection im AgentController

```php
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

### Produkt-Formular (Modal — 2 Spalten Desktop, 1 Spalte Mobile)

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
Produkt           Empfohlen  Geklickt  Käufer   Conv.%
------------------------------------------------------
Kurs: E-Mail      47x        23x       8        17%
Coaching 1:1      12x         7x       2        17%
Builderall        31x        14x       5        16%

[Member als Käufer markieren] ← manuelle Blacklist-Markierung
```

---

## 🔌 API-ENDPUNKTE

```
Admin — CRUD:
GET    /api/v1/admin/products                      → Alle Produkte der WebApp
POST   /api/v1/admin/products                      → Produkt anlegen
PATCH  /api/v1/admin/products/{id}                 → Produkt bearbeiten
DELETE /api/v1/admin/products/{id}                 → Produkt löschen

Admin — Analytics + Blacklist:
GET    /api/v1/admin/products/analytics            → Intent-Statistiken (30 Tage)
POST   /api/v1/admin/products/{id}/mark-purchased  → Member manuell als Käufer markieren

Agent — Intern:
GET    /api/v1/agent/products-context              → Kontext für System-Prompt (ohne gekaufte)
POST   /api/v1/agent/intent/signal                 → Intent-Signal melden + Score erhöhen
POST   /api/v1/agent/intent/click                  → Click auf Empfehlung tracken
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
2. Service:     ProductService — CRUD + intentScore + isAlreadyPurchased-Logik
3. Webhooks:    StripeWebhookController + Digistore24Controller erweitern
                → converted_at setzen bei Kauf
4. Controller:  ProductController (8 Endpunkte) + AgentController-Erweiterung
5. Routes:      api.php — neue Endpunkte registrieren
6. Frontend:    admin-products.js (Tab-Layout, Modal, Analytics + manuelle Markierung)
7. app.php:     Route /admin/products + Script-Tag mit Cache-Bust
```

---

## 💡 WEITERE AUSBAUSTUFEN

```
A) Produkt-Card im Chat-UI:
   Wenn Agent Produkt empfiehlt → Mini-Card mit Name, Preis, CTA-Button

B) Saison-Steuerung:
   Produkt nur zwischen Start- und Enddatum aktiv
   (z.B. Black-Friday-Angebot 24.11–26.11)

C) Empfehlungs-Sequenz:
   Admin definiert Reihenfolge: erst Produkt A, dann B, dann C
   Agent folgt Sequenz pro Member-Journey

D) A/B-Test für Pitches:
   Zwei Beschreibungsvarianten → Agent wechselt ab
   Analytics zeigen welche Variante besser konvertiert
```
