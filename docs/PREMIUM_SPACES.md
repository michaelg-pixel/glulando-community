# Premium Spaces — Kostenpflichtige Community-Raeume

> Stand: 05. April 2026

## Konzept

Paid Spaces sind exklusive Content-Kanaele in denen **nur der KI-Coach automatisch postet**.
Members koennen Beitraege lesen und kommentieren — aber nicht selbst posten.
Zugang via Stripe Checkout (Abo oder Einmalzahlung).

## Architektur

```
AutonomousSpaceCreator (daily Cron)
    ↓ erkennt Themen-Chancen, erstellt Space autonom
PremiumSpaceContentEngine (hourly Cron)
    ↓ generiert KI-Text-Posts + KI-Videos
SpaceRecommendationContext (BubbleAgent)
    ↓ empfiehlt Spaces im Chat dynamisch
SpaceCheckoutController (Member klickt CTA)
    ↓ erstellt Stripe Checkout Session
SpacePaymentService (Stripe Webhook)
    ↓ gewaehrt / sperrt Zugang
PremiumContentGuard (bei jedem Post)
    ↓ blockiert Member-Posts, nur Coach postet
CommunityPushService (minutely Cron)
    ↓ Push an Members + Teaser an Nicht-Mitglieder
```

## Dateien

### PHP Backend

| Datei | Version | Beschreibung |
|-------|---------|-------------|
| `SpacesController.php` | v3.2 | Quality Gate, Moderation, Pre-Check, memberFeed Filter |
| `SpaceCheckoutController.php` | v1.0 | Stripe Checkout Session fuer Space-Kauf |
| `SpacePaymentService.php` | v1.1 | Webhook-Handler (Checkout, Abo, Invoice) |
| `PremiumContentGuard.php` | v1.2 | 3-Stufen Quality Gate + Member-Block in Paid Spaces |
| `PremiumSpaceContentEngine.php` | v1.1 | Auto KI-Posts (Text 70% / Video 30%) + Push |
| `AutonomousSpaceCreator.php` | v1.0 | KI erstellt Paid Spaces autonom (Signal → Analyse → Create) |
| `SpaceNotificationService.php` | v1.1 | Push: Members + Teaser-Upsell an Nicht-Mitglieder |
| `CommunityPushService.php` | v1.1 | Zentraler Push: Coach-Posts, Punkte, Reactions, Spaces |
| `SpaceRecommendationContext.php` | v1.0 | Injiziert Space-Infos in Agent-System-Prompt |
| `PostController.php` | v3.9 | PremiumContentGuard auch in POST /posts |
| `BillingController.php` | v2.2 | SpacePaymentService::dispatch im Webhook |

### JS Frontend

| Datei | Version | Beschreibung |
|-------|---------|-------------|
| `member-spaces-premium.js` | v1.1 | Teaser-Seite, Blurred Posts, Stripe Checkout |
| `member-spaces-paid-guard.js` | v1.0 | Composer hidden + Info-Banner fuer Paid Spaces |
| `admin-spaces.js` | v1.3 | Quality Settings im Admin-Modal |

### Cron Runner

| Datei | Frequenz | Was |
|-------|----------|-----|
| `premium-space-content-runner.php` | hourly | KI-Posts + Videos |
| `auto-space-creator-runner.php` | daily | Autonome Space-Erstellung |
| `community-push-runner.php` | minutely | Alle Push-Trigger |

### Routes

| Datei | Neue Endpoints |
|-------|---------------|
| `routes-member-spaces.php` v1.5 | POST /spaces/{id}/quality-check, POST /spaces/{id}/checkout |
| `routes-admin-engagement.php` v2.9 | POST /spaces/{id}/moderate/{postId} |

## DB-Schema

### community_spaces (neue Spalten)
```
teaser_text        TEXT NULL
teaser_benefits    JSON NULL
quality_min_chars  INT DEFAULT 0
quality_ai_check   TINYINT DEFAULT 0
quality_admin_approval TINYINT DEFAULT 0
```

### community_space_members (neue Spalten)
```
stripe_subscription_id VARCHAR(255) NULL
stripe_customer_id     VARCHAR(255) NULL
payment_status         ENUM('active','cancelled','past_due','expired') DEFAULT 'active'
payment_type           ENUM('free','once','subscription') DEFAULT 'free'
```

### posts (neue Spalten)
```
moderation_status  ENUM('approved','pending','rejected') DEFAULT 'approved'
quality_score      TINYINT UNSIGNED NULL
```

### space_auto_proposals (neue Tabelle)
```
id, webapp_id, status, proposed_name, proposed_description,
proposed_price, proposed_interval, signals (JSON),
reasoning, created_space_id, initial_posts_count, created_at
```

### community_push_log (auto-created)
```
id, webapp_id, user_id, event_type, ref_id, created_at
```

## Autonomer Space-Creator — Entscheidungspipeline

1. **Signal-Erkennung**: Posts, Kommentare, Coach-Memory, Engagement-Hotspots
2. **KI-Analyse**: Confidence >= 60%, klares Themen-Cluster, nicht abgedeckt
3. **Safeguards**: Min 10 Members, Max 5 Paid Spaces, 7-Tage Cooldown, Min 3 Free Spaces
4. **Erstellung**: Space + Slug + Preis (KI bestimmt 4.99-29.99 EUR)
5. **Erst-Befuellung**: 4 Premium-Posts (Willkommen gepinnt, Anleitung, Fallstudie, These)
6. **Ankuendigung**: Post im Haupt-Feed mit Link zur Preview-Seite

## Quality Gate (3 Stufen)

1. **Regel-Check**: Mindestlaenge, Substanz, Spam-Patterns
2. **KI-Bewertung**: Score 1-10 (unter 5 = abgelehnt mit Feedback)
3. **Admin-Freigabe**: Optional — Posts landen in Moderation-Queue

In Paid Spaces: Members komplett blockiert — nur Admin/Coach darf posten.

## Deploy-Checkliste

```bash
cd /home/glulando/htdocs/glulando.de
git pull origin main
composer dump-autoload
sudo systemctl restart php8.5-fpm
```

- Stripe-Keys muessen in `.env` oder `platform_settings` konfiguriert sein
- `community_push_log` Tabelle wird automatisch beim ersten Cron-Lauf erstellt
