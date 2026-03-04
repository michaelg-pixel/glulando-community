# 🛒 PRODUCTS & AFFILIATES — Admin Produkt-Katalog

*KI-Agent greift automatisch auf diesen Katalog zu wenn Purchase-Intent erkannt wird*

---

## 🎯 KONZEPT

```
Admin pflegt seinen Produkt-Katalog (eigene Produkte + Affiliate-Empfehlungen)
KI-Agent analysiert Member-Gespräch laufend auf Purchase-Intent-Signale
Agent berücksichtigt Preis-Tier + Member-Reife bevor er empfiehlt
Ab Score >= 3 + passendem Preis-Tier → Agent empfiehlt kontextuell
Bereits gekaufte Produkte werden NIE wieder empfohlen (Kauf-Blacklist)
Kauf-Tracking: Stripe Webhook + Digistore24 IPN
```

---

## 🗄️ DATENBANK

```sql
CREATE TABLE admin_products (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id       BIGINT NOT NULL,
    type            ENUM('own','affiliate') NOT NULL,
    name            VARCHAR(255) NOT NULL,
    description     TEXT,
    price_eur       DECIMAL(10,2) NULL,
    currency        VARCHAR(10) DEFAULT 'EUR',
    buy_url         VARCHAR(500) NOT NULL,
    commission_pct  DECIMAL(5,2) NULL,
    tags            JSON,
    -- Tags für Agent-Matching, z.B. ["kurs","email-liste","ads"]
    price_tier      ENUM('low','mid','high','premium') NOT NULL DEFAULT 'low',
    -- low     = bis €49   (Impulskauf, jederzeit empfehlen)
    -- mid     = €50-€299  (nach 2+ Gesprächen + klarem Ziel)
    -- high    = €300-€999 (nach Fortschritt + konkretem Bedarf)
    -- premium = €1000+    (nur bei nachgewiesenem Commitment)
    min_sessions    INT DEFAULT 0,
    -- Mindest-Anzahl Chat-Sessions bevor Empfehlung möglich
    min_progress    INT DEFAULT 0,
    -- Mindest-Kursfortschritt in % (0 = kein Kurs nötig)
    pitch_mode      ENUM('soft','hard') DEFAULT 'soft',
    cooldown_days   INT DEFAULT 3,
    active          BOOLEAN DEFAULT TRUE,
    sort_order      INT DEFAULT 0,
    created_at      TIMESTAMP DEFAULT NOW(),
    updated_at      TIMESTAMP DEFAULT NOW() ON UPDATE NOW(),
    INDEX idx_webapp (webapp_id)
);

CREATE TABLE member_purchase_intent (
    id               BIGINT PRIMARY KEY AUTO_INCREMENT,
    user_id          BIGINT NOT NULL,
    webapp_id        BIGINT NOT NULL,
    product_id       BIGINT NOT NULL,
    intent_score     INT DEFAULT 0,
    last_signal_at   TIMESTAMP NULL,
    recommended_at   TIMESTAMP NULL,
    clicked_at       TIMESTAMP NULL,
    converted_at     TIMESTAMP NULL,
    converted_source ENUM('stripe','digistore24') NULL,
    created_at       TIMESTAMP DEFAULT NOW(),
    updated_at       TIMESTAMP DEFAULT NOW() ON UPDATE NOW(),
    UNIQUE KEY uq_intent (user_id, product_id),
    INDEX idx_webapp_user (webapp_id, user_id)
);
```

---

## 💰 PREIS-TIER INTELLIGENZ

```
Der Agent prüft vor jeder Empfehlung ob der Member "bereit" ist:

LOW (bis €49):
  → immer empfehlbar wenn Intent-Score >= 3
  → kein Fortschritt oder Sessions nötig
  → Impulskauf: direkt und selbstbewusst empfehlen

MID (€50–€299):
  → min. 2 Chat-Sessions stattgefunden
  → Member hat konkretes Ziel genannt
  → Intent-Score >= 4
  → Empfehlung mit kurzem Kontext-Satz warum es passt

HIGH (€300–€999):
  → min. 5 Chat-Sessions
  → Member zeigt Fortschritt (Kurs > 30% ODER aktive Nutzung)
  → Intent-Score >= 6
  → Agent baut Empfehlung in längere Antwort ein (nie isoliert)

PREMIUM (€1000+):
  → min. 10 Chat-Sessions
  → nachgewiesenes Commitment (Kursabschluss ODER viele Aktionen)
  → Intent-Score >= 8
  → Agent fragt erst "Darf ich dir etwas zeigen das gut zu dir passt?"
  → Empfehlung nur wenn Member aktiv zustimmt
```

### Preis-Tier Check im AgentController

```php
private function isMemberReadyForTier(int $userId, int $webappId, string $tier): bool
{
    $profile = $this->db->queryOne(
        'SELECT session_count, course_progress_avg FROM member_activity_summary
         WHERE user_id = ? AND webapp_id = ?',
        [$userId, $webappId]
    );

    $sessions  = $profile['session_count'] ?? 0;
    $progress  = $profile['course_progress_avg'] ?? 0;

    return match($tier) {
        'low'     => true,
        'mid'     => $sessions >= 2,
        'high'    => $sessions >= 5 && $progress >= 30,
        'premium' => $sessions >= 10 && $progress >= 60,
        default   => false,
    };
}
```

---

## 📊 INTENT-SCORE SIGNALE

```
+1 = Frage nach Preis/Kosten
+1 = Frage nach Empfehlung
+1 = Frustration mit aktuellem Tool / Setup
+2 = Direkte Kaufabsicht ("ich will kaufen", "wie bekomme ich")
+2 = Vergleich von Optionen ("was ist besser: X oder Y?")
+3 = Explizite Nachfrage nach dem Produkt selbst

Empfehlung feuert wenn:
  intent_score >= Schwellwert des Tiers
  UND isMemberReadyForTier() = true
  UND converted_at IS NULL
  UND recommended_at > cooldown_days Tage (oder NULL)
  UND Tags matchen mit letzten 5 Nachrichten
```

---

## 🚫 KAUF-BLACKLIST

```
Stripe Webhook — checkout.session.completed:
  metadata.admin_product_id + metadata.user_id
  → converted_at = NOW(), converted_source = 'stripe'

Digistore24 IPN — event = 'order_completed':
  buyer_email → user_id ermitteln → product_id via digistore_product_id
  → converted_at = NOW(), converted_source = 'digistore24'

Beide per INSERT ... ON DUPLICATE KEY UPDATE — idempotent
```

```php
// Gemeinsame Methode für beide Webhooks
public function markAsPurchased(int $userId, int $webappId, int $productId, string $source): void
{
    $this->db->execute(
        'INSERT INTO member_purchase_intent
         (user_id, webapp_id, product_id, converted_at, converted_source)
         VALUES (?, ?, ?, NOW(), ?)
         ON DUPLICATE KEY UPDATE converted_at = NOW(), converted_source = ?',
        [$userId, $webappId, $productId, $source, $source]
    );
}
```

---

## 🤖 KI-AGENT SYSTEM-PROMPT KONTEXT

```
GET /api/v1/agent/products-context

Response-Format (komprimiert, max. 2000 Tokens):
{
  "products": [
    {
      "id": 1,
      "name": "E-Mail Kurs",
      "description": "...",
      "price_eur": 197,
      "price_tier": "mid",
      "min_sessions": 2,
      "tags": ["email-liste","traffic"],
      "pitch_mode": "soft",
      "buy_url": "https://..."
    }
  ],
  "member_readiness": {
    "sessions": 4,
    "progress_avg": 45,
    "eligible_tiers": ["low","mid"]
  }
}

→ Agent bekommt eligible_tiers fertig berechnet
→ Produkte deren tier NICHT in eligible_tiers ist → Agent ignoriert sie komplett
→ Bereits gekaufte Produkte werden serverseitig herausgefiltert
```

---

## 🖥️ ADMIN FRONTEND — /admin/products

Produkt-Formular (Modal) — neu: Preis-Tier + Mindest-Sessions/Fortschritt

```
Name:           [_______________________________]
Beschreibung:   [_______________________________]
Typ:            ( ) Eigenes Produkt  ( ) Affiliate
Preis (€):      [_______]
Preis-Tier:     ( ) Low ≤€49  ( ) Mid €50-299  ( ) High €300-999  ( ) Premium €1000+
                    ↑ Wird automatisch vorgeschlagen basierend auf Preis-Eingabe
Provision (%):  [_______]  nur bei Affiliate
Kauflink:       [_______________________________]
Tags:           [kurs, email-liste, traffic ...]
Mindest-Sessions:   [0]   Chat-Gespräche bevor Empfehlung möglich
Mindest-Fortschritt:[0] % Kursfortschritt (0 = kein Kurs nötig)
Pitch-Modus:    ( ) Soft   (•) Hard
Cooldown-Tage:  [3]
[Speichern]  [Abbrechen]
```

---

## 🔌 API-ENDPUNKTE

```
GET    /api/v1/admin/products
POST   /api/v1/admin/products
PATCH  /api/v1/admin/products/{id}
DELETE /api/v1/admin/products/{id}
GET    /api/v1/admin/products/analytics

GET    /api/v1/agent/products-context
POST   /api/v1/agent/intent/signal
POST   /api/v1/agent/intent/click
```

---

## 🚀 UMSETZUNGS-REIHENFOLGE

```
1. DB:       admin_products + member_purchase_intent anlegen
2. Service:  ProductService — CRUD + intentScore + isMemberReadyForTier
3. Webhooks: Stripe (checkout.session.completed) + Digistore24 (order_completed)
             → markAsPurchased() aufrufen
4. Controller: ProductController + AgentController-Erweiterung
5. Routes:   api.php — Endpunkte registrieren
6. Frontend: admin-products.js (Tabs: Produkte | Affiliates | Analytics)
7. app.php:  Route /admin/products + Cache-Bust
```

---

## 💡 WEITERE AUSBAUSTUFEN

```
A) Produkt-Card im Chat-UI: Mini-Card mit Name, Preis, CTA-Button

B) Saison-Steuerung: Produkt nur zwischen Start- und Enddatum aktiv

C) Empfehlungs-Sequenz: Admin definiert A → B → C Reihenfolge pro Journey

D) A/B-Test: Zwei Pitch-Varianten, Analytics zeigen welche besser konvertiert
```
