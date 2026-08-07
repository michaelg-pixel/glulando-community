# Signup- & Einstiegs-Flows — Aktueller Stand

**Stand:** 07.08.2026
**Branch:** `glulando-lite`

Es gibt **zwei** getrennte Wege in die Plattform. Sie werden regelmaessig
verwechselt — deshalb hier sauber getrennt.

| Weg | Wer kommt rein | Ergebnis |
|---|---|---|
| **A — Kaeufer-Signup** | jemand kauft einen Plan/Lifetime auf DS24 | eigener Tenant, Rolle `admin` |
| **B — Workshop-Funnel** | jemand meldet sich zu einem Webinar an | Member in einer bestehenden Community, Rolle `free` |

---

## Weg A — Kaeufer-Signup (`app.glulando.de/signup`)

### Single Source of Truth
- View: `public/views/admin-signup.php` (mobil, Nischen-Dropdown, DS24-Affiliate-ID-Feld)
- Backend: `POST /api/v1/auth/signup-admin` → `AuthController::signupAdmin()`
- Alle anderen Hosts → 301 → `app.glulando.de/signup`
  (`public/index.php` v3.13, geprueft via `$host !== 'app.glulando.de'`)

### Ablauf
1. Kunde kauft auf DS24
2. IPN → `BillingController::digistore24Webhook()`
3. `handleDigistorePayment()` routet Plan-Kaeufe an `PendingPlanPurchaseHelper::logPending()`
4. Eintrag in `feature_purchases`:
   ```sql
   INSERT INTO feature_purchases
     (webapp_id=0, tenant_id=0, feature_key='plan_<plan>_<billing>',
      digistore_order_id, digistore_product_id, amount_eur,
      status='pending_signup', pending_email=<email>,
      raw_ipn_payload=<json>, purchased_at=NOW())
   ```
5. §356-BGB-Setup-Mail via `PlatformPurchaseMailService::sendPendingActivation()`
6. Kaeufer klickt Link → `/signup` mit vorausgefuellter Email
7. `signupAdmin()` prueft:
   ```sql
   SELECT id FROM feature_purchases
   WHERE pending_email = ? AND status = 'pending_signup' LIMIT 1
   ```
   Ohne Treffer → **HTTP 403**
8. `PendingFeaturePurchaseResolver` loest den Kauf ein und upgradet den frischen Tenant

### Offene Punkte Weg A
- **Kein Auto-Provisioning.** Nach dem Signup ist die Community leer: kein
  AI-Branding, keine 10 KI-Experten, kein Affiliate-Pool, keine 30 Tage
  Auto-Posts. Das Lite-Versprechen ("60 Sekunden bis zur fertigen Community")
  ist damit nicht eingeloest. Bausteine existieren teilweise
  (`BrandingAutoGenService`, `KiExpertSeedingService`, `ContentCalendarSeedingService`),
  sind aber nicht an `signupAdmin()` verdrahtet.
- **Kein Email-Match-Check.** Wer die Kaeufer-Email kennt, kann den Account
  uebernehmen. DS24-Buyer-Email steht in `feature_purchases.raw_ipn_payload`.
- **Kein Wave-Seat-Limit.** `lite_max_active_tenants` liegt ungenutzt in
  `ProvisioningService`.
- **Form ist oeffentlich erreichbar.** Backend schuetzt via Pending-Check,
  aber ohne sichtbare Huerde → viele 403-Versuche moeglich. Spaeter:
  Token-Link aus der DS24-Mail erzwingen.

### Toter Code
`src/services/ProvisioningService.php` prueft `pending_purchases` (mit
`setup_token`). Diese Tabelle wird vom DS24-IPN **nicht** befuellt. Unbenutzt
seit `setup.php` entfernt wurde. Vor dem Loeschen die nuetzliche Logik
migrieren (Email-Match, Seat-Limit, `community_ai_config`-Defaults).

---

## Weg B — Workshop-Funnel (seit 06.08.2026)

**Kernpunkt: Die Webinar-Anmeldung IST der Community-Beitritt.**
Kein zweites Formular, kein Passwort, kein Double-Opt-in vorgeschaltet.

### Ablauf
1. Anmeldeformular (`webinar-embed.js`) → `POST /api/v1/webinar-embed/{slug}/register`
2. `WebinarEmbedController::register()` (v1.4) schreibt `webinar_registrations`
3. **synchron** `WsfLeadOnboardService::onboard()`:
   - `users` anlegen: `role='free'`, `status='active'`, `signup_utm_source='webinar'`,
     Passwort = unerratbarer Zufalls-Hash (passwortlos), `email_verified_at = NULL`
   - `user_community_memberships` → Mitgliedschaft
   - `webinar_registrations.user_id` verknuepfen
   - `consent_log` Datenschutz **mit** `user_id` + `tenant_id` (Art. 7 Abs. 1)
   - Tags via `TagService`: `workshop-angemeldet` + `workshop-{slug}`
   - `WsfRunService::enroll()` → Funnel-Lauf
4. Antwort-URL: `https://{host}/zugang?t={token}&to=room`
   → `WsfJoinController::start()` loggt ein (Refresh-Cookie) **und** leitet in den Raum
5. Mails laufen **nach** der Response (`jsonFlush` + `fastcgi_finish_request`)

### Zeitachse
`webinars.evergreen_schedule` → gewaehlter Termin = **T0**.
`WsfRunService::startAtUtc()` konvertiert Berlin → UTC. Beim Enrollment werden
alle `wsf_run_steps.due_at` **einmalig** festgeschrieben; der Runner prueft
danach nur noch "faellig ja/nein".

> Zeitzonen sind hier die Hauptfehlerquelle: MySQL laeuft UTC, PHP-Web
> Europe/Berlin. Ausschliesslich `UTC_TIMESTAMP()` / `gmdate()` verwenden.

### Runner
- `WsfRunnerService::processDue()` — Claim auf `processing`, max. 3 Versuche,
  stale nach 12 h, Watch-Gate ueber `min_watch_pct`/`max_watch_pct`
- Trigger: CLI-Cron, Fallback `GET /api/v1/cron/wsf-runner` (CRON_SECRET,
  `hash_equals` im Controller)
- `POST /api/v1/wsf/watch` per `navigator.sendBeacon` aus dem Raum →
  `watch_pct` (nur nach oben)

### Ausstiege aus dem Lauf
| Methode | Wann |
|---|---|
| `cancelPurchasedRuns()` | Kauf erkannt → `cancelForPurchase()` |
| `cancelInactiveRuns()` | Account nicht mehr `active` **oder** Mitgliedschaft weg |
| `{{stop_url}}` (Executor v1.2) | Teilnehmer klickt Ausstiegs-Link |

**Kauf-Stopp raeumt auf:** offene Schritte → `skipped`, und aus den bereits
stehenden Funnel-Posts werden `$.cta`, `$.scarcity`, `$.countdown_*` aus
`posts.metadata` entfernt, ersetzt durch `countdown_expired_text`. Der vom
Admin geschriebene Beitragstext bleibt unveraendert. Tag `workshop-gekauft`.

### Kauf-Erkennung — Konfigurations-Falle
`cancelPurchasedRuns()` erkennt den Kauf ueber `course_enrollments` mit
`source='digistore24'`, in dieser Reihenfolge:

1. `wsf_sequences.course_id` gesetzt → nur GENAU dieser Kurs zaehlt (Sollfall,
   weil der Checkout-Link aus derselben Quelle gebaut wird)
2. sonst `wsf_sequences.digistore_product_id` gegen `courses.digistore_product_id`
3. sonst **jeder** DS24-Kurskauf in dieser Community

> **Achtung:** Ist das Funnel-Angebot KEIN Kurs (z. B. ein Plan-/Abo-Produkt
> wie 693090 oder 696629), entsteht kein `course_enrollments`-Eintrag und der
> Kauf-Stopp greift **nicht** — der Kaeufer bekommt weiter Last-Call und
> Countdown. Fuer Nicht-Kurs-Angebote muss die Erkennung erweitert werden.
>
> Fall 3 ist ausserdem grob: eine Sequenz ohne `course_id` **und** ohne
> `digistore_product_id` wird von jedem beliebigen Kurskauf gestoppt. Immer
> mindestens eines der beiden Felder setzen.

### Segmentierung
`workshop-angemeldet` ohne `workshop-gekauft` = **gesehen, nicht gekauft**.
Genau dieses Segment traegt die Nachfass-Kampagnen. Nicht-Kaeufer bleiben
bewusst Member — der Community-Zugang wird nicht zurueckgenommen.

---

## Code-Pfade

### Weg A
| Pfad | Zweck |
|---|---|
| `public/views/admin-signup.php` | Signup-Form |
| `public/assets/js/admin-signup-page.js` | Form-Logik |
| `public/index.php` | Routing + 301-Redirects |
| `AuthController::signupAdmin()` | Backend-Endpoint |
| `BillingController::digistore24Webhook()` | DS24-IPN |
| `PendingPlanPurchaseHelper` | schreibt `feature_purchases` |
| `PlatformPurchaseMailService` | §356-BGB-Setup-Mail |
| `PendingFeaturePurchaseResolver` | loest Pending nach Signup ein |
| `ProvisioningService` | **TOT** |

### Weg B
| Pfad | Zweck |
|---|---|
| `WebinarEmbedController` | Anmelde-API (config / register / wa-click) |
| `WsfLeadOnboardService` | User + Mitgliedschaft + Tags + Enrollment |
| `WsfJoinController` | `/zugang` Magic-Link-Login |
| `WsfRunService` | Enrollment, Zeitachse, Kauf-/Abbruch-Steuerung |
| `WsfRunnerService` | faellige Schritte abarbeiten |
| `WsfStepExecutor` | Kanal-Ausfuehrung (Post, Kommentar, Push, …) |
| `WsfRunnerController` | Cron- + Watch-Endpunkte |
| `src/routes/routes-wsf.php` | `/api/v1/cron/wsf-runner`, `/api/v1/wsf/watch`, `/zugang` |

### Tabellen Weg B
`wsf_sequences`, `wsf_steps`, `wsf_runs`, `wsf_run_steps`,
`webinar_registrations` (`user_id`, `wsf_run_id`), `user_tags`

---

## Test-Befehle

```bash
# 301-Redirect (Weg A)
curl -I https://community.glulando.de/signup
# Erwartet: 301 Location: https://app.glulando.de/signup
```

```sql
-- Pending-Kaeufe (Weg A)
SELECT id, pending_email, feature_key, digistore_order_id, status, purchased_at
FROM feature_purchases WHERE status = 'pending_signup'
ORDER BY purchased_at DESC LIMIT 10;

-- Aktive Sequenzen + Schrittzahl (Weg B)
SELECT s.id, s.webapp_id, s.webinar_id, s.name, s.course_id,
       s.digistore_product_id, w.slug,
       (SELECT COUNT(*) FROM wsf_steps st
        WHERE st.sequence_id = s.id AND st.is_active = 1) AS steps
FROM wsf_sequences s
LEFT JOIN webinars w ON w.id = s.webinar_id
WHERE s.is_active = 1;

-- Laufende Funnel
SELECT status, COUNT(*) FROM wsf_runs GROUP BY status;

-- Haengende Schritte
SELECT rs.id, rs.run_id, rs.due_at, rs.status, rs.attempts, rs.error_msg
FROM wsf_run_steps rs
WHERE rs.status IN ('pending','processing') AND rs.due_at <= UTC_TIMESTAMP()
ORDER BY rs.due_at ASC LIMIT 20;
```

---

## Bekannte Risiken (beide Wege)

1. **Weg A: leere Community nach dem Kauf.** Groesster Bruch zwischen
   Verkaufsversprechen und Produkt.
2. **Weg A: kein Email-Match-Check** → Account-Hijack moeglich.
3. **Weg B: Kauf-Stopp nur fuer Kurs-Produkte.** Bei Plan-/Abo-Angeboten
   laeuft der Countdown vor dem Kaeufer weiter.
4. **Weg B: Runner haengt am Cron.** Laeuft er nicht, passiert nach der
   Anmeldung gar nichts — der Teilnehmer kommt zwar in Raum und Community,
   bekommt aber keinen einzigen Funnel-Schritt. Nach jedem Deploy pruefen.
5. **Weg B: `wsf_sequences` ist pro Webinar.** Ein neu angelegtes Webinar hat
   keine Sequenz und damit keinen Funnel — ohne jede Fehlermeldung
   (`enrollFunnel()` steigt still aus).
