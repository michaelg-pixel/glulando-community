<?php
/**
 * glulando.de — Billing Controller v3.18
 * v3.18 23.07.2026: + Zyklus-Erkennung fuer "Glulando ABO" (DS24 693090).
 *       Unter DERSELBEN Produkt-ID kann der Kunde im DS24-Checkout zwischen
 *       Monats- (97€ netto) und Jahreszahlung (599€ netto) waehlen. Der IPN
 *       enthaelt KEIN Zyklus-Feld (kein billing_type / pay_sequence_no /
 *       next_payment_at) — einziger Unterschied ist der Betrag. Bisher wurde
 *       daher jeder Kauf als 'monthly' behandelt und next_billing_date pauschal
 *       auf +30 Tage gesetzt, auch bei Jahreszahlern.
 *       Jetzt: neue Map $subscriptionCycleByAmount (Netto-Betrag -> Zyklus) +
 *       Helper detectBillingCycle(). resolveProductPlan() nimmt optional den
 *       IPN-Payload entgegen und ueberschreibt damit den billing_type aus
 *       digistore_product_mappings. activatePlan() setzt next_billing_date
 *       entsprechend (+30 Tage monthly / +365 Tage yearly).
 *       Der Betrag wird gegen amount_netto geprueft (NICHT brutto — das
 *       schwankt laendersabhaengig: 115,43 / 116,40 / 712,81 ...).
 *       Toleranz +/- 1,00 € gegen Rundungsdifferenzen.
 *       167€ ist ein Alt-/Testpreis und wird bewusst NICHT gemappt -> faellt
 *       auf den DB-Default (monthly) zurueck.
 *       ACHTUNG: Aendert sich ein Preis in DS24, muss diese Map angepasst
 *       werden — sonst wird der Zyklus still falsch erkannt.
 * v3.17 23.07.2026: + Monatsabo "Glulando ABO" (DS24 693090).
 *       KORREKTUR zu v3.16: 693090 ist KEINE Ratenzahlung auf ein Lifetime-
 *       Produkt, sondern ein echtes Abo — Zugang nur solange bezahlt wird.
 *       v3.16 hatte die ID faelschlich in founders_deal_digistore_product_id
 *       aufgenommen (haette Lifetime-Zugang ab erster Rate gegeben).
 *       Zurueckgenommen: isFoundersDealProduct() vergleicht wieder EINEN Wert.
 *       Das Abo laeuft ueber den regulaeren Plan-Pfad (Schritt 6):
 *       digistore_product_mappings (693090 -> plan=pro) -> activatePlan()
 *       bzw. PendingPlanPurchaseHelper bei Neukunden.
 *
 *       Zahlungsausfall-Kette (Abo-Ende sperrt den Zugang):
 *       - Event 'last_paid_day' wird im Switch behandelt (fehlte komplett)
 *         -> handlePlanSubscriptionEnded(): setzt webapps.status='suspended'
 *         fuer ALLE Webapps des Tenants + tenants.status='suspended'.
 *         Wirkt sofort, weil Auth::resolveTenant() nur Webapps mit
 *         status='active' aufloest -> Subdomain ist tot, Login unmoeglich.
 *         (tenants.status allein wird beim Login NICHT geprueft und wuerde
 *         daher nichts sperren — deshalb der Webapp-Status als Hebel.)
 *       - 'payment_missed' sperrt NICHT (nur Log). Der Kunde behaelt Zugang
 *         bis zum Ende des bezahlten Zeitraums; erst 'last_paid_day' sperrt.
 *         Slot-Abo-Verhalten (Banner-Flag) bleibt unveraendert erhalten.
 *       - Reaktivierung: activatePlan() setzt webapps.status='active' zurueck,
 *         d.h. eine erfolgreiche Folgezahlung (subscription_payment) hebt die
 *         Sperre automatisch wieder auf.
 * v3.16 23.07.2026: (ZURUECKGENOMMEN in v3.17) hatte 693090 als Komma-Wert in
 *       founders_deal_digistore_product_id zugelassen — falsche Produktannahme.
 * v3.15 12.06.2026: FIX Dedup blockierte Folge-Produkte derselben Order.
 *       Die IPN-Deduplizierung in digistore24Webhook() pruefte nur
 *       order_id + event. Bei einem Funnel mit mehreren Produkten in EINER
 *       Bestellung (z.B. kostenloses Plugin + Order-Bump 27€ + Upsell-Kurs
 *       67€) schickt DS24 ggf. mehrere IPNs mit identischer order_id UND
 *       event='payment' — nur die product_id unterscheidet sie. Der zweite/
 *       dritte IPN wurde faelschlich als "Already processed" verworfen, das
 *       jeweilige Produkt also NIE freigeschaltet. Jetzt: Dedup zusaetzlich
 *       ueber new_value.product_id. Echter DS24-Retry (gleiche product_id)
 *       wird weiterhin korrekt dedupliziert. order_id/event-Logik sonst
 *       UNVERAENDERT.
 * v3.14 08.06.2026: FIX SuperAdmin/Finance zeigte bei vielen Transaktionen
 *       0,00 € als Betrag. Ursache: DS24 liefert im IPN haeufig
 *       amount_brutto="0.00" (v.a. Test-/Gutschein-Kaeufe) und
 *       billing_amount/amount sind null -> revenue() rechnete 0. Jetzt:
 *       neue Preis-Map $productPrices (Brutto-€ je DS24-Product-ID) +
 *       Helper priceForProduct(). In revenue() greift der Map-Preis als
 *       Fallback, wenn der IPN-Betrag <= 0 ist — fuer Einzel-Transaktionen
 *       UND fuer die Lifetime-Revenue-Summe. IPN-Verarbeitung selbst
 *       UNVERAENDERT (nur Anzeige-Berechnung).
 * v3.13 04.06.2026: FIX DS24-IPN-Verzoegerung/Retry-Schuebe. Der Webhook
 *       quittierte erst NACH der kompletten Service-Kette (Community/Space/
 *       Course/WpPlugin/Founders) + Mailversand + Audit-Insert mit 200 OK.
 *       Dauerte das laenger als das DS24-Timeout, wertete DS24 den IPN als
 *       Fehlschlag und stellte ihn in die Retry-Queue -> mehrere Orders
 *       kamen Minuten spaeter gleichzeitig an (oder gar nicht, bis ein
 *       spaeterer IPN die Queue triggerte). Jetzt: nach Signatur- + Dedup-
 *       Pruefung sofort 200 OK via fastcgi_finish_request(), danach laeuft
 *       die Verarbeitung im selben FPM-Worker UNVERAENDERT weiter. Reihen-
 *       folge/Logik identisch — nur die HTTP-Antwort wird vorgezogen. Faellt
 *       sauber auf normales Verhalten zurueck, wenn fastcgi_finish_request
 *       nicht verfuegbar ist (CLI/Nicht-FPM).
 * v3.12 03.06.2026: FIX Founders-Kauf (Produkt 693089) blockierte /signup.
 *       handleFoundersLifetimePurchase() legte bei UNBEKANNTER Email sofort
 *       einen vollstaendigen Admin-Account an (createFoundersCustomer) — mit
 *       Platzhalter-Subdomain 'founder<time>', Plan pro, OHNE Nische / Subdomain /
 *       DS24-Affiliate-ID. Danach scheiterte die Selbst-Registrierung unter
 *       /signup mit "Diese E-Mail ist bereits als Admin registriert".
 *       Jetzt: bekannter Admin-Owner -> direktes Lifetime-Upgrade (wie bisher);
 *       unbekannte Email -> KEIN Account, sondern pending_signup-Eintrag mit
 *       feature_key='plan_pro_lifetime' (PendingPlanPurchaseHelper). Der Kaeufer
 *       registriert sich selbst unter /signup; PendingFeaturePurchaseResolver
 *       loest den Kauf ein und upgradet den frischen Tenant auf Pro + Lifetime.
 *       createFoundersCustomer() wird nicht mehr aufgerufen (Dead Code, bleibt
 *       fuer Referenz/Notfall erhalten).
 * v3.11 01.06.2026: + Slot-Abo Zahlungsausfall-Banner.
 *       - DS24-Event 'on_payment_missed'/'payment_missed' fuer Slot-Produkte
 *         (lite_addon_community_slots_map) setzt tenants.slot_payment_missed=1
 *         + slot_payment_missed_at + slot_payment_order_id. Banner im Admin-
 *         Dashboard liest dieses Flag (kein Zugang wird gesperrt — nur Hinweis).
 *       - Erfolgreiche Slot-Zahlung (handleAddonCommunityPurchase) loescht das
 *         Flag wieder (slot_payment_missed=0). Damit verschwindet das Banner
 *         automatisch nach Nachzahlung.
 * v3.10 30.05.2026: + RefundAlertService-Hook als ERSTE Zeile in
 *       handleDigistoreRefund() — Sofort-Warnmail an platform_admin_emails
 *       mit Login-Nachweis des Kaeufers (DS24-Dispute-Hilfe). Fehlertolerant.
 * v3.9 21.05.2026: FIX doppelte IPN-Verarbeitung (doppelte Reaktivierungs-/
 *       Welcome-Mails). Die Dedup-Pruefung in digistore24Webhook() verglich
 *       die JSON-Spalte audit_log.old_value per gebundenem STRING
 *       (old_value = ?). MySQL wertet den Parameter als JSON-Skalar statt als
 *       Objekt -> der Vergleich matchte NIE -> jeder DS24-Retry lief erneut
 *       durch. Jetzt Dedup ueber JSON_EXTRACT(order_id) + JSON_EXTRACT(event).
 * v3.8 20.05.2026: + WpPluginPaymentService-Hook (WP-Plugin-Verkauf via DS24)
 *       in handleDigistorePayment (zwischen Kurs/Bundle und Founders) und
 *       handleDigistoreRefund (zwischen Course-Refund und Plan-Refund).
 *       Erstellt Lizenz in wp_plugin_licenses + sendet Lizenz-Mail.
 * v3.7 20.05.2026: + CommunityAccessPaymentHandler-Hook in
 *       handleDigistoreSubscriptionCancelled (Pay-First-Community-Abo).
 *       Bei Monatsabo-Kündigung wird Zugang NICHT sofort gesperrt,
 *       sondern users.paid_access_until = next_payment_at gesetzt.
 *       Cron sperrt nach Periodenende.
 * v3.6 16.05.2026: + CommunityAccessPaymentHandler-Hook als ERSTER Step
 *       in handleDigistorePayment + handleDigistoreRefund.
 * v3.5: + CoursePaymentService-Hook im handleDigistorePayment +
 *       handleDigistoreRefund.
 * v3.4: 685858 (Founders Lifetime / Launch-Angebot) setzt jetzt
 *       tenants.lifetime_upgrades=1.
 * v3.3: Addon-Community-Upsell jetzt staffelbar (3/5/10 Slots).
 * v3.2: + CommunityAffiliateConversionTracker-Hook im digistore24Webhook.
 * v3.1: + Addon-Community-Upsell-Hook im handleDigistorePayment.
 * v3.0: + AffiliateSalesRecorder-Hook im digistore24Webhook (Lite Sales-Tracking)
 * v2.9: DS24-IPN routet Space-Kaeufe an SpacePaymentService.
 * v2.8: handleDigistorePayment — Plan-Kaeufe gehen ueber Pending-Flow.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MailService;

class BillingController
{
    private Database $db;

    private array $b2bPlans = [
        'starter'    => ['price' => 69,  'yearly' => 690,  'limit' => 250,  'credits' => 500],
        'pro'        => ['price' => 99,  'yearly' => 990,  'limit' => 500,  'credits' => 1500],
        'business'   => ['price' => 149, 'yearly' => 1490, 'limit' => 750,  'credits' => 3000],
        'enterprise' => ['price' => 199, 'yearly' => 1990, 'limit' => 9999, 'credits' => 10000],
    ];

    /**
     * v3.14: Bekannte DS24-Brutto-Preise je Product-ID. Greift NUR als
     * Anzeige-Fallback in revenue(), wenn der IPN keinen Betrag liefert
     * (amount_brutto="0.00"/leer). Hier ergaenzen, sobald weitere Produkte
     * verkauft werden. Wert = Brutto-€.
     */
    private array $productPrices = [
        '693089' => 599.00, // Glulando - Haupt (Lifetime, wird nicht mehr verkauft)
        '693090' => 116.40, // Glulando ABO (Brutto/Monat) — v3.17
        '696629' => 297.00, // Glulando JZ (Haupt-Variante)
        '696630' => 599.00, // Glulando JZ plus 3 Communitys
        '696631' => 749.00, // Glulando JZ plus 5 Communitys
        '487892' => 199.00, // Glulando Kurs Member System
    ];

    /**
     * v3.18: Zyklus-Erkennung ueber den NETTO-Betrag, je DS24-Product-ID.
     *
     * Hintergrund: Bei 693090 ("Glulando ABO") waehlt der Kunde im DS24-
     * Checkout zwischen Monats- und Jahreszahlung — beides unter DERSELBEN
     * Product-ID. Der IPN liefert kein Zyklus-Feld, nur den Betrag.
     *
     * Netto (nicht brutto!), weil brutto laenderabhaengig schwankt
     * (z.B. 97 netto -> 115,43 DE / 116,40 AT).
     *
     * Nicht gelistete Betraege (z.B. der Alt-/Testpreis 167€) fallen auf den
     * billing_type aus digistore_product_mappings zurueck.
     *
     * WICHTIG: Preisaenderungen in DS24 muessen hier nachgezogen werden.
     */
    private array $subscriptionCycleByAmount = [
        '693090' => [
            ['net' => 97.00,  'cycle' => 'monthly'],
            ['net' => 599.00, 'cycle' => 'yearly'],
        ],
    ];

    /** v3.18: Toleranz beim Betragsvergleich (Rundung / kleine Abweichungen). */
    private const AMOUNT_MATCH_TOLERANCE = 1.00;

    private array $planFeatures = [
        'starter' => [
            'community_feed' => true, 'video_courses' => true, 'webinars' => true,
            'ki_coach' => true, 'onboarding_flow' => true, 'vsl' => true,
            'smart_booking' => true, 'contentflow' => false, 'smart_crm' => false,
            'voice_clone' => false, 'auto_pilot' => false, 'custom_domain' => false,
        ],
        'pro' => [
            'community_feed' => true, 'video_courses' => true, 'webinars' => true,
            'ki_coach' => true, 'onboarding_flow' => true, 'vsl' => true,
            'smart_booking' => true, 'contentflow' => true, 'smart_crm' => true,
            'voice_clone' => false, 'auto_pilot' => false, 'custom_domain' => true,
        ],
        'business' => [
            'community_feed' => true, 'video_courses' => true, 'webinars' => true,
            'ki_coach' => true, 'onboarding_flow' => true, 'vsl' => true,
            'smart_booking' => true, 'contentflow' => true, 'smart_crm' => true,
            'voice_clone' => true, 'auto_pilot' => true, 'custom_domain' => true,
        ],
        'enterprise' => [
            'community_feed' => true, 'video_courses' => true, 'webinars' => true,
            'ki_coach' => true, 'onboarding_flow' => true, 'vsl' => true,
            'smart_booking' => true, 'contentflow' => true, 'smart_crm' => true,
            'voice_clone' => true, 'auto_pilot' => true, 'custom_domain' => true,
        ],
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * v3.14: Ermittelt den anzuzeigenden Betrag einer Transaktion.
     * Bevorzugt den vom IPN gelieferten Betrag; ist dieser <= 0 (z.B.
     * DS24 schickt amount_brutto="0.00"), greift der hinterlegte
     * Produkt-Preis aus $productPrices. Liefert 0.0, wenn beides fehlt.
     */
    private function priceForProduct(array $v): float
    {
        $ipnAmount = (float)($v['amount_brutto'] ?? $v['billing_amount'] ?? $v['amount'] ?? 0);
        if ($ipnAmount > 0) return $ipnAmount;
        $pid = (string)($v['product_id'] ?? '');
        if ($pid !== '' && isset($this->productPrices[$pid])) {
            return (float)$this->productPrices[$pid];
        }
        return 0.0;
    }

    /**
     * v3.18: Liest den NETTO-Betrag aus dem IPN-Payload.
     * DS24 sendet 'amount_netto'; Fallback-Kette fuer abweichende Payloads.
     * Liefert 0.0, wenn kein positiver Betrag ermittelbar ist (z.B. bei
     * last_paid_day / payment_missed — dort ist der Betrag stets 0.00).
     */
    private function extractNetAmount(array $data): float
    {
        foreach (['amount_netto', 'billing_amount', 'amount'] as $key) {
            if (isset($data[$key]) && $data[$key] !== '' && $data[$key] !== null) {
                $val = (float)$data[$key];
                if ($val > 0) return $val;
            }
        }
        return 0.0;
    }

    /**
     * v3.18: Ermittelt den Abrechnungszyklus aus dem IPN-Betrag.
     * Gibt 'monthly' / 'yearly' zurueck — oder null, wenn fuer diese
     * Product-ID keine Betrags-Map existiert bzw. kein Betrag passt.
     * Der Aufrufer faellt dann auf den DB-billing_type zurueck.
     */
    private function detectBillingCycle(string $productId, array $data): ?string
    {
        if ($productId === '' || !isset($this->subscriptionCycleByAmount[$productId])) return null;

        $net = $this->extractNetAmount($data);
        if ($net <= 0) return null;

        foreach ($this->subscriptionCycleByAmount[$productId] as $entry) {
            if (abs($net - (float)$entry['net']) <= self::AMOUNT_MATCH_TOLERANCE) {
                return (string)$entry['cycle'];
            }
        }

        error_log("[Billing] Zyklus-Erkennung: Betrag {$net} EUR netto passt zu keinem Tarif von Produkt {$productId} — Fallback auf DB-billing_type");
        return null;
    }

    public function createCheckout(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $plan = $data['plan'] ?? ''; $billing = $data['billing'] ?? 'monthly';
        if (!isset($this->b2bPlans[$plan]) || $plan === 'enterprise') { Response::error('Ungültiger Plan.', 422); return; }
        if (!in_array($billing, ['monthly', 'yearly'])) { Response::error('Ungültiges Billing-Intervall.', 422); return; }
        $stripeKey = getenv('STRIPE_SECRET_KEY');
        if (empty($stripeKey)) { $this->createDigistoreCheckout($plan, $billing, $data); return; }
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert.', 401); return; }
        $user = $this->db->queryOne("SELECT * FROM users WHERE id = ?", [$authUser->sub]);
        $tenant = $this->db->queryOne("SELECT * FROM tenants WHERE owner_user_id = ?", [$user->id]);
        $priceColumn = $billing === 'yearly' ? 'stripe_price_id_yearly' : 'stripe_price_id_monthly';
        $subPlan = $this->db->queryOne("SELECT * FROM subscription_plans WHERE plan_key = ? AND active = 1", ["b2b_{$plan}"]);
        if (!$subPlan || empty($subPlan->$priceColumn)) { Response::error('Stripe-Preise nicht konfiguriert.', 422); return; }
        $customerId = $tenant->stripe_customer_id ?? null;
        if (!$customerId) {
            $customer = $this->stripePost('/customers', ['email'=>$user->email,'name'=>trim(($user->first_name??'').' '.($user->last_name??''))?:$user->name,'metadata[tenant_id]'=>$tenant->id,'metadata[user_id]'=>$user->id], $stripeKey);
            if (!isset($customer['id'])) { Response::error('Stripe-Customer Fehler.', 500); return; }
            $customerId = $customer['id'];
            $this->db->execute("UPDATE tenants SET stripe_customer_id = ? WHERE id = ?", [$customerId, $tenant->id]);
        }
        $host = $_SERVER['HTTP_HOST'] ?? 'glulando.de'; $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http'; $baseUrl = "{$protocol}://{$host}";
        $session = $this->stripePost('/checkout/sessions', ['customer'=>$customerId,'mode'=>'subscription','line_items[0][price]'=>$subPlan->$priceColumn,'line_items[0][quantity]'=>1,'success_url'=>"{$baseUrl}/admin?checkout=success&plan={$plan}",'cancel_url'=>"{$baseUrl}/admin?checkout=cancelled",'metadata[tenant_id]'=>$tenant->id,'metadata[plan]'=>$plan,'metadata[billing]'=>$billing,'subscription_data[metadata][tenant_id]'=>$tenant->id,'subscription_data[metadata][plan]'=>$plan,'allow_promotion_codes'=>'true'], $stripeKey);
        if (!isset($session['url'])) { error_log("[Billing] Stripe Checkout Error: ".($session['error']['message']??'')); Response::error('Checkout Fehler.', 500); return; }
        Response::success(['provider'=>'stripe','checkout_url'=>$session['url'],'session_id'=>$session['id'],'plan'=>$plan,'billing'=>$billing]);
    }

    public function customerPortal(): void
    {
        $stripeKey = getenv('STRIPE_SECRET_KEY');
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert.', 401); return; }
        $user = $this->db->queryOne("SELECT * FROM users WHERE id = ?", [$authUser->sub]);
        $tenant = $this->db->queryOne("SELECT * FROM tenants WHERE owner_user_id = ?", [$user->id]);
        if (empty($tenant->stripe_customer_id)) { Response::error('Kein Stripe-Abo.', 404); return; }
        $host=$_SERVER['HTTP_HOST']??'glulando.de';$protocol=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http';
        $portal = $this->stripePost('/billing_portal/sessions', ['customer'=>$tenant->stripe_customer_id,'return_url'=>"{$protocol}://{$host}/admin/settings"], $stripeKey);
        if (!isset($portal['url'])) { Response::error('Portal Fehler.', 500); return; }
        Response::success(['portal_url' => $portal['url']]);
    }

    public function stripeWebhook(): void
    {
        $payload = file_get_contents('php://input');
        $sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';
        $webhookSecret = getenv('STRIPE_WEBHOOK_SECRET');
        if (!empty($webhookSecret) && !$this->verifyStripeSignature($payload, $sigHeader, $webhookSecret)) {
            error_log('[Billing] Stripe Webhook: Ungültige Signatur'); Response::error('Ungültige Signatur.', 400); return;
        }
        $event = json_decode($payload, true);
        $type = $event['type'] ?? '';
        $object = $event['data']['object'] ?? [];
        error_log("[Billing] Stripe Webhook: {$type}");

        switch ($type) {
            case 'checkout.session.completed': $this->handleStripeCheckoutCompleted($object); break;
            case 'customer.subscription.updated': $this->handleStripeSubscriptionUpdated($object); break;
            case 'customer.subscription.deleted': $this->handleStripeSubscriptionDeleted($object); break;
            case 'invoice.payment_succeeded': $this->handleStripeInvoicePaid($object); break;
            case 'invoice.payment_failed': $this->handleStripeInvoiceFailed($object); break;
            case 'payout.paid': case 'payout.failed': PayoutController::handlePayoutWebhook($event); break;
            default: error_log("[Billing] Unbehandelter Event '{$type}'");
        }

        \Glulando\Services\SpacePaymentService::dispatch($type, $object);

        $this->db->insert("INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, new_value, ip_address) VALUES (0, ?, 'stripe_event', 0, ?, ?)", ["stripe_{$type}", json_encode(['id'=>$object['id']??'','type'=>$type]), $_SERVER['REMOTE_ADDR']??'']);
        Response::success(['received' => true]);
    }

    private function handleStripeCheckoutCompleted(array $session): void
    {
        if (($session['mode'] ?? '') !== 'subscription') return;
        $tenantId = $session['metadata']['tenant_id'] ?? null;
        $plan = $session['metadata']['plan'] ?? 'starter';
        $billing = $session['metadata']['billing'] ?? 'monthly';
        $subscriptionId = $session['subscription'] ?? ''; $customerId = $session['customer'] ?? '';
        if (!$tenantId) { error_log('[Billing] tenant_id fehlt'); return; }
        $planConfig = $this->b2bPlans[$plan] ?? $this->b2bPlans['starter'];
        $this->db->execute("UPDATE tenants SET plan=?,plan_billing=?,member_limit=?,monthly_price_eur=?,stripe_customer_id=?,stripe_subscription_id=?,subscription_status='active',status='active',next_billing_date=DATE_ADD(NOW(),INTERVAL ? DAY) WHERE id=?",
            [$plan,$billing,$planConfig['limit'],$planConfig['price'],$customerId,$subscriptionId,$billing==='yearly'?365:30,$tenantId]);
        $webapps = $this->db->query("SELECT id FROM webapps WHERE tenant_id = ?", [$tenantId]);
        foreach ($webapps as $wa) { $this->syncFeatureFlags($wa->id, $plan); $this->db->execute("UPDATE webapps SET billing_plan=?,billing_type=?,billing_price=? WHERE id=?", [$plan,$billing,$planConfig['price'],$wa->id]); }
        $this->creditMonthlyAllowance($tenantId, $planConfig['credits']);
        error_log("[Billing] Checkout OK: Tenant {$tenantId} → {$plan}/{$billing}");
    }

    private function handleStripeSubscriptionUpdated(array $sub): void
    {
        $tenantId = $sub['metadata']['tenant_id'] ?? null; if (!$tenantId) return;
        $status = $sub['status'] ?? '';
        $statusMap = ['active'=>'active','past_due'=>'past_due','canceled'=>'cancelled','trialing'=>'trialing','unpaid'=>'past_due'];
        $glStatus = $statusMap[$status] ?? 'active';
        $this->db->execute("UPDATE tenants SET subscription_status=?,stripe_subscription_id=? WHERE id=?", [$glStatus,$sub['id'],$tenantId]);
        if ($status==='canceled') { $pe=$sub['current_period_end']??null; if ($pe) $this->db->execute("UPDATE tenants SET next_billing_date=? WHERE id=?", [date('Y-m-d',$pe),$tenantId]); }
    }

    private function handleStripeSubscriptionDeleted(array $sub): void
    {
        $tenantId = $sub['metadata']['tenant_id'] ?? null; if (!$tenantId) return;
        $this->db->execute("UPDATE tenants SET subscription_status='cancelled',status='suspended',stripe_subscription_id=NULL WHERE id=?", [$tenantId]);
    }

    private function handleStripeInvoicePaid(array $invoice): void
    {
        $subscriptionId = $invoice['subscription'] ?? ''; if (!$subscriptionId) return;
        $tenant = $this->db->queryOne("SELECT * FROM tenants WHERE stripe_subscription_id = ?", [$subscriptionId]); if (!$tenant) return;
        $planConfig = $this->b2bPlans[$tenant->plan] ?? $this->b2bPlans['starter'];
        $this->db->execute("UPDATE tenants SET subscription_status='active',status='active',next_billing_date=DATE_ADD(NOW(),INTERVAL 30 DAY) WHERE id=?", [$tenant->id]);
        $this->creditMonthlyAllowance($tenant->id, $planConfig['credits']);
    }

    private function handleStripeInvoiceFailed(array $invoice): void
    {
        $subscriptionId = $invoice['subscription'] ?? ''; if (!$subscriptionId) return;
        $tenant = $this->db->queryOne("SELECT * FROM tenants WHERE stripe_subscription_id = ?", [$subscriptionId]); if (!$tenant) return;
        $this->db->execute("UPDATE tenants SET subscription_status='past_due' WHERE id=?", [$tenant->id]);
    }

    private function creditMonthlyAllowance(int $tenantId, int $credits): void
    {
        $webapps = $this->db->query("SELECT id FROM webapps WHERE tenant_id = ?", [$tenantId]);
        foreach ($webapps as $wa) {
            $admin = $this->db->queryOne("SELECT id FROM users WHERE tenant_id=? AND role='admin' ORDER BY id LIMIT 1", [$tenantId]); if (!$admin) continue;
            $this->db->execute("INSERT INTO user_credits (user_id,webapp_id,balance,total_purchased,total_used) VALUES (?,?,?,0,0) ON DUPLICATE KEY UPDATE balance=balance+?", [$admin->id,$wa->id,$credits,$credits]);
            $bal = $this->db->queryOne("SELECT balance FROM user_credits WHERE user_id=? AND webapp_id=?", [$admin->id,$wa->id]);
            $this->db->insert("INSERT INTO credit_transactions (user_id,webapp_id,amount,type,description,balance_after,created_at) VALUES (?,?,?,'plan_credits',?,?,NOW())", [$admin->id,$wa->id,$credits,"Monatliche Plan-Credits ({$credits})",$bal->balance??$credits]);
        }
    }

    /**
     * v3.13: Sendet die HTTP-Antwort sofort an den Client (DS24) und
     * schliesst den Request ab, sodass die nachfolgende Verarbeitung im
     * Hintergrund weiterlaeuft. Nutzt fastcgi_finish_request() unter
     * PHP-FPM; faellt sauber zurueck, wenn nicht verfuegbar (dann normales
     * Verhalten — Antwort kommt am Ende). Bricht NICHT ab und wirft nie.
     */
    private function flushResponseToClient(array $payload): void
    {
        try {
            if (!headers_sent()) {
                http_response_code(200);
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode(['success' => true] + $payload);

            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } else {
                // Kein FPM: Output-Buffer leeren, damit der Client die
                // Antwort erhaelt. Verarbeitung laeuft danach weiter.
                if (function_exists('ob_get_level')) { while (ob_get_level() > 0) { @ob_end_flush(); } }
                @flush();
            }
            // Verarbeitung soll auch laufen, wenn der Client die Verbindung trennt.
            if (function_exists('ignore_user_abort')) { ignore_user_abort(true); }
        } catch (\Throwable $e) {
            error_log('[Billing] flushResponseToClient Fehler: ' . $e->getMessage());
        }
    }

    public function digistore24Webhook(): void
    {
        $data = $_POST; $ipnPassword = getenv('DIGISTORE_IPN_PASSWORD') ?: '';
        if (!$this->verifyDigistoreSignature($data, $ipnPassword)) { Response::error('Ungültige Signatur.', 403); return; }
        $event = $data['event'] ?? ''; $orderId = $data['order_id'] ?? '';
        $productId = (string)($data['product_id'] ?? '');
        // v3.9: Dedup ueber JSON_EXTRACT (audit_log.old_value ist JSON-Spalte —
        //       String-Vergleich old_value=? matchte nie, DS24-Retries liefen doppelt).
        // v3.15: + product_id-Bedingung. Funnel mit mehreren Produkten in EINER
        //       Order (Plugin 0€ + Bump 27€ + Upsell-Kurs 67€) sendet IPNs mit
        //       identischer order_id UND event='payment' — nur product_id trennt
        //       sie. Ohne diese Bedingung wurde das 2./3. Produkt faelschlich als
        //       "Already processed" verworfen. Echter Retry (gleiche product_id)
        //       bleibt korrekt dedupliziert. Produkte OHNE product_id (sollte bei
        //       payment nicht vorkommen) fallen auf das alte order_id+event-Dedup
        //       zurueck.
        if (!empty($orderId)) {
            if ($productId !== '') {
                $existing = $this->db->query(
                    "SELECT id FROM audit_log
                      WHERE action='digistore24_ipn'
                        AND JSON_UNQUOTE(JSON_EXTRACT(old_value,'$.order_id'))=?
                        AND JSON_UNQUOTE(JSON_EXTRACT(old_value,'$.event'))=?
                        AND JSON_UNQUOTE(JSON_EXTRACT(new_value,'$.product_id'))=?
                      LIMIT 1",
                    [(string)$orderId, (string)$event, $productId]
                );
            } else {
                $existing = $this->db->query(
                    "SELECT id FROM audit_log
                      WHERE action='digistore24_ipn'
                        AND JSON_UNQUOTE(JSON_EXTRACT(old_value,'$.order_id'))=?
                        AND JSON_UNQUOTE(JSON_EXTRACT(old_value,'$.event'))=?
                      LIMIT 1",
                    [(string)$orderId, (string)$event]
                );
            }
            if (!empty($existing)) { Response::success(['message'=>'Already processed.']); return; }
        }

        // v3.13: Sofort 200 OK an DS24 senden, BEVOR die (teils langsame)
        // Service-Kette + Mailversand laeuft. DS24 wertet IPNs, die nicht
        // binnen weniger Sekunden mit 200 quittiert werden, als Fehlschlag
        // und stellt sie in die Retry-Queue -> verzoegerte Zustellung in
        // Schueben. fastcgi_finish_request() schliesst die HTTP-Antwort ab;
        // der PHP-FPM Worker verarbeitet danach im selben Request UNVERAENDERT
        // weiter. Reihenfolge/Logik bleiben identisch.
        $this->flushResponseToClient(['message' => 'OK']);

        switch ($event) {
            case 'payment': case 'subscription_payment': $this->handleDigistorePayment($data); break;
            case 'subscription_created': case 'subscription.created': $this->handleDigistoreSubscriptionCreated($data); break;
            case 'subscription_cancelled': case 'subscription.cancelled': $this->handleDigistoreSubscriptionCancelled($data); break;
            // v3.11: Zahlungsausfall bei wiederkehrender Zahlung (Slot-Abo) -> Banner-Flag
            case 'on_payment_missed': case 'payment_missed': $this->handleSlotPaymentMissed($data); break;
            // v3.17: Ende des bezahlten Zeitraums -> Abo-Zugang sperren.
            // DS24 sendet 'last_paid_day' am letzten Tag, fuer den bezahlt wurde.
            // Erst hier wird gesperrt (nicht schon bei payment_missed) — der
            // Kunde behaelt Zugang bis zum Ende der bezahlten Periode.
            case 'last_paid_day': case 'on_last_paid_day': $this->handlePlanSubscriptionEnded($data); break;
            case 'refund': case 'chargeback': $this->handleDigistoreRefund($data); break;
        }

        \Glulando\Services\AffiliateSalesRecorder::dispatch($event, $data);
        \Glulando\Services\CommunityAffiliateConversionTracker::dispatch($event, $data);

        $this->db->insert("INSERT INTO audit_log (admin_user_id,action,entity_type,entity_id,old_value,new_value,ip_address) VALUES (0,'digistore24_ipn','order',0,?,?,?)", [json_encode(['order_id'=>$orderId,'event'=>$event]),json_encode($data),$_SERVER['REMOTE_ADDR']??'']);
        // v3.13: Antwort wurde bereits via flushResponseToClient() gesendet.
        // Falls fastcgi_finish_request nicht verfuegbar war, ist die Ausgabe
        // bereits geflusht — ein erneutes Response::success() wuerde nur
        // "headers already sent" provozieren, daher hier bewusst KEIN Aufruf.
    }

    /**
     * v3.17: Abo-Ende (DS24 'last_paid_day') -> Zugang sperren.
     *
     * Sperrt ALLE Webapps des Tenants (status='suspended') sowie den Tenant
     * selbst. Der Webapp-Status ist der wirksame Hebel: Auth::resolveTenant()
     * loest ausschliesslich Webapps mit status='active' auf — eine
     * suspendierte Webapp macht die Subdomain tot, Login ist damit unmoeglich.
     * (tenants.status wird beim Login NICHT geprueft und wuerde allein nichts
     * bewirken; er wird trotzdem mitgesetzt, damit SuperAdmin-Listen und
     * bestehende Refund-Logik konsistent bleiben.)
     *
     * Greift NUR fuer Plan-/Abo-Produkte (digistore_product_mappings bzw.
     * platform_settings-Mapping). Space-/Kurs-/Slot-/Feature-Produkte haben
     * ihre eigenen Handler und werden hier bewusst ignoriert.
     *
     * Reaktivierung erfolgt automatisch bei der naechsten erfolgreichen
     * Zahlung ueber activatePlan() (setzt webapps.status wieder auf 'active').
     */
    private function handlePlanSubscriptionEnded(array $data): void
    {
        $email     = strtolower(trim($data['email'] ?? ''));
        $productId = (string)($data['product_id'] ?? '');
        $orderId   = (string)($data['order_id']   ?? '');
        if ($email === '' || $productId === '') return;

        // Nur Plan-/Abo-Produkte. Andere Produkttypen ignorieren.
        if (!$this->resolveProductPlan($productId)) {
            error_log("[Billing] last_paid_day: Produkt {$productId} ist kein Plan-Abo — ignoriert (Order {$orderId})");
            return;
        }

        $row = $this->db->queryOne(
            "SELECT t.id AS tenant_id, t.name AS tenant_name
             FROM users u
             JOIN tenants t ON t.owner_user_id = u.id
             WHERE u.email = ? AND u.role IN ('admin','superadmin')
             LIMIT 1",
            [$email]
        );
        if (!$row) {
            error_log("[Billing] last_paid_day: Kein Tenant-Owner fuer {$email} (Order {$orderId})");
            return;
        }

        $tenantId = (int)$row->tenant_id;

        $this->db->execute("UPDATE webapps SET status = 'suspended' WHERE tenant_id = ?", [$tenantId]);
        $this->db->execute(
            "UPDATE tenants SET status = 'suspended', subscription_status = 'cancelled' WHERE id = ?",
            [$tenantId]
        );

        error_log("[Billing] Abo beendet: Tenant {$tenantId} ({$row->tenant_name}) gesperrt — Order {$orderId}, Product {$productId}");

        $this->db->insert(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, new_value, ip_address, created_at)
             VALUES (0, 'plan_subscription_ended', 'tenant', ?, ?, ?, NOW())",
            [$tenantId, json_encode([
                'email' => $email, 'order_id' => $orderId, 'product_id' => $productId, 'action' => 'suspended',
            ]), $_SERVER['REMOTE_ADDR'] ?? '']
        );
    }

    /**
     * v3.8: Routing-Reihenfolge:
     *   0. Pay-First-Community-Access
     *   1. Space-Kauf
     *   2. Kurs/Bundle-Kauf
     *   2b. WP-Plugin-Kauf (NEU v3.8) — Lizenz + Mail
     *   3. Founders Lifetime
     *   4. Platform-Feature
     *   5. Addon-Community-Upsell
     *   6. Plan-Kauf (Pending oder direkt)
     */
    private function handleDigistorePayment(array $data): void
    {
        $email     = strtolower(trim($data['email'] ?? ''));
        $productId = (string)($data['product_id'] ?? '');
        $orderId   = (string)($data['order_id']   ?? '');
        $amount    = (float)($data['billing_amount'] ?? 0);
        if ($email === '' || $productId === '') return;

        // 0. Pay-First-Community-Access (v3.6)
        try {
            $caSvc = new \Glulando\Services\CommunityAccessPaymentHandler();
            if ($caSvc->activateFromDs24($data)) {
                error_log("[Billing] DS24 → Pay-First-Community aktiviert (Order {$orderId})");
                if (!empty($data['affiliate'])) { $this->trackAffiliateConversion($data['affiliate'], $orderId, $productId, $amount); }
                return;
            }
        } catch (\Throwable $e) { error_log("[Billing] Community-Access Fehler: " . $e->getMessage()); }

        // 1. Space-Kauf
        try {
            $spaceSvc = new \Glulando\Services\SpacePaymentService();
            if ($spaceSvc->activateFromDs24($data)) {
                error_log("[Billing] DS24 → Space-Kauf aktiviert (Order {$orderId})");
                if (!empty($data['affiliate'])) { $this->trackAffiliateConversion($data['affiliate'], $orderId, $productId, $amount); }
                return;
            }
        } catch (\Throwable $e) { error_log("[Billing] Space-Aktivierung Fehler: " . $e->getMessage()); }

        // 2. Kurs / Bundle-Kauf
        try {
            $courseSvc = new \Glulando\Services\CoursePaymentService();
            if ($courseSvc->activateFromDs24($data)) {
                error_log("[Billing] DS24 → Kurs/Bundle-Kauf aktiviert (Order {$orderId})");
                if (!empty($data['affiliate'])) { $this->trackAffiliateConversion($data['affiliate'], $orderId, $productId, $amount); }
                return;
            }
        } catch (\Throwable $e) { error_log("[Billing] Course-Aktivierung Fehler: " . $e->getMessage()); }

        // 2b. WP-Plugin-Kauf (v3.8) — WordPress-Plugin-Verkauf via DS24
        try {
            $wpPluginSvc = new \Glulando\Services\WpPluginPaymentService();
            if ($wpPluginSvc->activateFromDs24($data)) {
                error_log("[Billing] DS24 → WP-Plugin-Kauf aktiviert (Order {$orderId})");
                if (!empty($data['affiliate'])) { $this->trackAffiliateConversion($data['affiliate'], $orderId, $productId, $amount); }
                return;
            }
        } catch (\Throwable $e) { error_log("[Billing] WpPlugin-Aktivierung Fehler: " . $e->getMessage()); }

        // 3. Founders Lifetime Deal
        if ($this->isFoundersDealProduct($productId)) {
            $this->handleFoundersLifetimePurchase($data);
            return;
        }

        // 4. Platform-Feature-Kauf
        try {
            $pfCtrl = new PlatformDigistoreController();
            if ($pfCtrl->isPlatformFeatureProduct($productId)) {
                error_log("[Billing] Delegiere Feature-Kauf (Product {$productId}) an PlatformDigistoreController");
                $pfCtrl->handleDelegated($data);
                return;
            }
        } catch (\Throwable $e) { error_log("[Billing] Feature-Delegation Fehler: " . $e->getMessage()); }

        // 5. Addon-Community-Upsell (staffelbar 3/5/10)
        if ($this->isAddonCommunityProduct($productId)) {
            $this->handleAddonCommunityPurchase($data);
            if (!empty($data['affiliate'])) { $this->trackAffiliateConversion($data['affiliate'], $orderId, $productId, $amount); }
            return;
        }

        // 6. Plan-Kauf
        // v3.18: $data mitgeben -> Zyklus (monthly/yearly) wird aus dem
        // Netto-Betrag erkannt, da DS24 bei 693090 beide Varianten unter
        // derselben Product-ID fuehrt und kein Zyklus-Feld sendet.
        $planInfo = $this->resolveProductPlan($productId, $data);
        if (!$planInfo) {
            error_log("[Billing] Digistore: Unbekannte Product-ID '{$productId}'");
            return;
        }

        $ownerRow = $this->db->queryOne(
            "SELECT u.id AS user_id, t.id AS tenant_id
             FROM users u
             JOIN tenants t ON t.owner_user_id = u.id
             WHERE u.email = ? AND u.role IN ('admin','superadmin')
             LIMIT 1",
            [$email]
        );

        if ($ownerRow) {
            $this->activatePlan((int)$ownerRow->tenant_id, $planInfo, $orderId, $productId);
            error_log("[Billing] Plan-Upgrade fuer Tenant {$ownerRow->tenant_id}: {$planInfo['plan']}/{$planInfo['billing']}");
        } else {
            \Glulando\Services\PendingPlanPurchaseHelper::logPending(
                $email, $productId, $orderId, $amount, $data,
                $planInfo['plan'], $planInfo['billing'] ?? 'monthly'
            );
        }

        if (!empty($data['affiliate'])) {
            $this->trackAffiliateConversion($data['affiliate'], $orderId, $productId, $amount);
        }
    }

    private function getAddonCommunitySlots(string $productId): int
    {
        if ($productId === '') return 0;

        $row = $this->db->queryOne(
            "SELECT `value` FROM platform_settings WHERE `key` = 'lite_addon_community_slots_map' LIMIT 1"
        );
        if ($row && !empty($row->value)) {
            $map = json_decode((string)$row->value, true);
            if (is_array($map) && isset($map[$productId])) {
                return max(0, (int)$map[$productId]);
            }
        }

        $row = $this->db->queryOne(
            "SELECT `value` FROM platform_settings WHERE `key` = 'lite_addon_community_product_ids' LIMIT 1"
        );
        if ($row && !empty($row->value)) {
            $ids = array_filter(array_map('trim', explode(',', (string)$row->value)));
            if (in_array($productId, $ids, true)) return 1;
        }

        return 0;
    }

    private function isAddonCommunityProduct(string $productId): bool
    {
        return $this->getAddonCommunitySlots($productId) > 0;
    }

    private function handleAddonCommunityPurchase(array $data): void
    {
        $email     = strtolower(trim($data['email'] ?? ''));
        $orderId   = (string)($data['order_id']   ?? '');
        $productId = (string)($data['product_id'] ?? '');
        $amount    = (float)($data['billing_amount'] ?? 0);
        $slots     = $this->getAddonCommunitySlots($productId);
        if ($slots <= 0) return;

        $row = $this->db->queryOne(
            "SELECT t.id AS tenant_id, t.subdomain, u.id AS user_id, u.first_name, u.email
             FROM users u
             JOIN tenants t ON t.owner_user_id = u.id AND t.tenant_type = 'primary'
             WHERE u.email = ? AND u.role IN ('admin','superadmin')
             LIMIT 1",
            [$email]
        );

        if (!$row) {
            error_log("[Billing] Addon-Upsell: Owner mit Email {$email} nicht gefunden (Order {$orderId}). Pending.");
            $this->logAddonPending($email, $orderId, $productId, $amount, $slots, $data);
            return;
        }

        // v3.11: Bei der ersten Zahlung Slots gutschreiben. Bei wiederkehrender
        // Jahres-Zahlung (subscription_payment) NICHT erneut gutschreiben — die
        // Slots bleiben bestehen, es wird nur das Zahlungsausfall-Flag geloescht.
        $event = (string)($data['event'] ?? '');
        $isRebill = ($event === 'subscription_payment');

        if (!$isRebill) {
            $this->db->execute(
                "UPDATE tenants
                 SET addon_communities_available = addon_communities_available + ?,
                     addon_communities_purchased = addon_communities_purchased + ?,
                     slot_payment_missed = 0, slot_payment_missed_at = NULL, slot_payment_order_id = NULL
                 WHERE id = ?",
                [$slots, $slots, (int)$row->tenant_id]
            );
            $this->sendAddonCreditMail($email, (string)($row->first_name ?? ''), (string)$row->subdomain, $slots);
            error_log("[Billing] Addon-Upsell OK: Tenant {$row->tenant_id} (+{$slots} slots) Order {$orderId}");
        } else {
            // Wiederkehrende Zahlung: nur Banner-Flag zuruecksetzen (Reaktivierung).
            $this->db->execute(
                "UPDATE tenants
                 SET slot_payment_missed = 0, slot_payment_missed_at = NULL, slot_payment_order_id = NULL
                 WHERE id = ?",
                [(int)$row->tenant_id]
            );
            error_log("[Billing] Addon-Rebill OK: Tenant {$row->tenant_id} Zahlung wieder aktiv (Order {$orderId})");
        }

        $this->db->insert(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, new_value, ip_address, created_at)
             VALUES (0, 'addon_community_credited', 'tenant', ?, ?, ?, NOW())",
            [(int)$row->tenant_id, json_encode([
                'email'=>$email,'order_id'=>$orderId,'product_id'=>$productId,'amount'=>$amount,'slots'=>$slots,'rebill'=>$isRebill,
            ]), $_SERVER['REMOTE_ADDR'] ?? '']
        );
    }

    /**
     * v3.11: DS24 'on_payment_missed' fuer ein Slot-Abo. Setzt nur das Banner-
     * Flag auf dem Primary-Tenant des Kaeufers — KEIN Zugang wird gesperrt.
     * Greift ausschliesslich fuer Slot-Produkte (lite_addon_community_slots_map);
     * andere Produkte (Plan/Space/Kurs) ignorieren wir hier bewusst.
     *
     * v3.17: Fuer Plan-Abos (693090) wird hier BEWUSST nicht gesperrt — der
     * Kunde behaelt Zugang bis zum Ende des bezahlten Zeitraums. Die Sperre
     * erfolgt erst beim Event 'last_paid_day' (handlePlanSubscriptionEnded).
     */
    private function handleSlotPaymentMissed(array $data): void
    {
        $email     = strtolower(trim($data['email'] ?? ''));
        $productId = (string)($data['product_id'] ?? '');
        $orderId   = (string)($data['order_id']   ?? '');
        if ($email === '' || $productId === '') return;
        if (!$this->isAddonCommunityProduct($productId)) {
            // v3.17: Plan-Abo-Zahlungsausfall nur protokollieren, nicht sperren.
            if ($this->resolveProductPlan($productId)) {
                error_log("[Billing] payment_missed (Plan-Abo): {$email}, Product {$productId}, Order {$orderId} — Zugang laeuft bis last_paid_day weiter");
            }
            return;
        }

        $row = $this->db->queryOne(
            "SELECT t.id AS tenant_id
             FROM users u
             JOIN tenants t ON t.owner_user_id = u.id AND t.tenant_type = 'primary'
             WHERE u.email = ? AND u.role IN ('admin','superadmin')
             LIMIT 1",
            [$email]
        );
        if (!$row) {
            error_log("[Billing] Slot-PaymentMissed: Owner {$email} nicht gefunden (Order {$orderId})");
            return;
        }

        $this->db->execute(
            "UPDATE tenants
             SET slot_payment_missed = 1, slot_payment_missed_at = NOW(), slot_payment_order_id = ?
             WHERE id = ?",
            [$orderId !== '' ? $orderId : null, (int)$row->tenant_id]
        );
        error_log("[Billing] Slot-PaymentMissed: Banner-Flag gesetzt fuer Tenant {$row->tenant_id} (Order {$orderId})");
    }

    private function logAddonPending(string $email, string $orderId, string $productId, float $amount, int $slots, array $data): void
    {
        try {
            $this->db->insert(
                "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, new_value, ip_address, created_at)
                 VALUES (0, 'addon_community_pending', 'order', 0, ?, ?, NOW())",
                [json_encode(['email'=>$email,'order_id'=>$orderId,'product_id'=>$productId,'amount'=>$amount,'slots'=>$slots,'raw'=>$data]), $_SERVER['REMOTE_ADDR'] ?? '']
            );
        } catch (\Throwable $e) { error_log("[Billing] Addon-Pending Log Fehler: " . $e->getMessage()); }
    }

    private function sendAddonCreditMail(string $email, string $firstName, string $primarySubdomain, int $slots): void
    {
        try {
            $ms = new MailService();
            if (!$ms->isConfigured()) { error_log("[Billing] Addon-Mail: Mailjet nicht konfiguriert"); return; }
            $url  = "https://{$primarySubdomain}.glulando.de/admin?addon=ready";
            $name = trim($firstName) ?: 'Hallo';
            $word = $slots === 1 ? 'eine weitere Community' : "{$slots} weitere Communities";
            $html = "<!DOCTYPE html><html><head><meta charset='utf-8'></head><body style='margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,sans-serif;'>"
                . "<table width='100%' cellspacing='0' cellpadding='0' style='background:#f4f4f5;padding:32px 16px;'><tr><td align='center'>"
                . "<table width='560' cellspacing='0' cellpadding='0' style='background:#fff;border-radius:8px;overflow:hidden;'>"
                . "<tr><td style='background:#1E40AF;padding:20px 24px;'><span style='color:#fff;font-size:20px;font-weight:700;'>glulando</span></td></tr>"
                . "<tr><td style='padding:32px 24px;'><h1 style='margin:0 0 16px;font-size:22px;color:#1e293b;'>\u{2795} {$slots} neue Community-Slots freigeschaltet</h1>"
                . "<div style='font-size:15px;line-height:1.6;color:#475569;'>"
                . "<p>Hallo {$name},</p>"
                . "<p>vielen Dank f\u{00fc}r deinen Upsell-Kauf! Wir haben {$word} in deinem Account hinterlegt.</p>"
                . "<table cellspacing='0' cellpadding='0' style='margin:24px auto;'><tr><td style='background:#1E40AF;border-radius:6px;padding:14px 28px;'>"
                . "<a href='{$url}' style='color:#fff;text-decoration:none;font-weight:600;font-size:16px;'>Zum Dashboard \u{2192}</a></td></tr></table>"
                . "</div></td></tr>"
                . "<tr><td style='padding:16px 24px;background:#f8fafc;font-size:12px;color:#94a3b8;text-align:center;'>glulando.de</td></tr>"
                . "</table></td></tr></table></body></html>";
            $ms->send($email, $name, "\u{2795} {$slots} neue Community-Slots freigeschaltet", $html);
        } catch (\Throwable $e) { error_log("[Billing] Addon-Mail Fehler: " . $e->getMessage()); }
    }

    private function handleDigistoreSubscriptionCreated(array $data): void
    {
        try {
            $svc = new \Glulando\Services\SpacePaymentService();
            if ($svc->activateFromDs24($data)) return;
        } catch (\Throwable $e) { error_log("[Billing] Space-Sub-Created Fehler: " . $e->getMessage()); }

        $email=$data['email']??''; $user=$this->db->queryOne("SELECT * FROM users WHERE email=?",[$email]); if(!$user)return;
        $tenant=$this->db->queryOne("SELECT * FROM tenants WHERE owner_user_id=?",[$user->id]); if(!$tenant)return;
        $this->db->execute("UPDATE tenants SET subscription_status='active',next_billing_date=DATE_ADD(NOW(),INTERVAL 30 DAY) WHERE id=?",[$tenant->id]);
    }

    /**
     * v3.7: Reihenfolge bei subscription_cancelled-IPN:
     *   0. Pay-First-Community-Access (NEU) — setzt users.paid_access_until = next_payment_at
     *   1. Space-Subscription
     *   2. Plan-Subscription (Tenant)
     *
     * v3.17 Hinweis: Eine Kuendigung sperrt den Zugang NICHT sofort. Der Kunde
     * behaelt ihn bis zum Ende des bezahlten Zeitraums; DS24 sendet dann
     * 'last_paid_day' -> handlePlanSubscriptionEnded() sperrt.
     */
    private function handleDigistoreSubscriptionCancelled(array $data): void
    {
        // 0. Pay-First-Community-Access (v3.7)
        try {
            $caSvc = new \Glulando\Services\CommunityAccessPaymentHandler();
            if ($caSvc->cancelFromDs24Subscription($data)) {
                error_log("[Billing] DS24 Sub-Cancel → Pay-First-Community: Zugang bis Periodenende");
                return;
            }
        } catch (\Throwable $e) { error_log("[Billing] Community-Access Sub-Cancel Fehler: " . $e->getMessage()); }

        // 1. Space-Subscription
        try {
            $svc = new \Glulando\Services\SpacePaymentService();
            if ($svc->cancelFromDs24Subscription($data)) return;
        } catch (\Throwable $e) { error_log("[Billing] Space-Sub-Cancel Fehler: " . $e->getMessage()); }

        // 2. Plan-Subscription (Tenant-Abo)
        $email=$data['email']??''; $user=$this->db->queryOne("SELECT * FROM users WHERE email=?",[$email]); if(!$user)return;
        $tenant=$this->db->queryOne("SELECT * FROM tenants WHERE owner_user_id=?",[$user->id]); if(!$tenant)return;
        $this->db->execute("UPDATE tenants SET subscription_status='cancelled' WHERE id=?",[$tenant->id]);
    }

    /**
     * v3.10: Refund-Reihenfolge:
     *   *. RefundAlertService — Warnmail an Admin (immer zuerst, NEU v3.10)
     *   0. Pay-First-Community-Access
     *   1. Space-Refund
     *   2. Kurs/Bundle-Refund
     *   2b. WP-Plugin-Refund
     *   3. Addon-Refund
     *   4. Founders / Plan
     */
    private function handleDigistoreRefund(array $data): void
    {
        // v3.10: Sofort-Warnmail an Admin (platform_admin_emails) mit
        // Login-Nachweis des Kaeufers — fehlertolerant, blockiert nie.
        try { \Glulando\Services\RefundAlertService::notify($data); }
        catch (\Throwable $e) { error_log('[Billing] RefundAlert Fehler: ' . $e->getMessage()); }

        // 0. Pay-First-Community-Access (v3.6)
        try {
            $caSvc = new \Glulando\Services\CommunityAccessPaymentHandler();
            if ($caSvc->cancelFromDs24Refund($data)) {
                error_log("[Billing] DS24 Refund → Pay-First-Community suspended");
                return;
            }
        } catch (\Throwable $e) { error_log("[Billing] Community-Access Refund Fehler: " . $e->getMessage()); }

        try {
            $svc = new \Glulando\Services\SpacePaymentService();
            if ($svc->cancelFromDs24Refund($data)) return;
        } catch (\Throwable $e) { error_log("[Billing] Space-Refund Fehler: " . $e->getMessage()); }

        try {
            $courseSvc = new \Glulando\Services\CoursePaymentService();
            if ($courseSvc->cancelFromDs24Refund($data)) return;
        } catch (\Throwable $e) { error_log("[Billing] Course-Refund Fehler: " . $e->getMessage()); }

        // 2b. WP-Plugin-Refund (v3.8)
        try {
            $wpPluginSvc = new \Glulando\Services\WpPluginPaymentService();
            if ($wpPluginSvc->cancelFromDs24Refund($data)) {
                error_log("[Billing] DS24 Refund → WP-Plugin-Lizenz refunded");
                return;
            }
        } catch (\Throwable $e) { error_log("[Billing] WpPlugin-Refund Fehler: " . $e->getMessage()); }

        $email=$data['email']??''; $productId=$data['product_id']??'';
        $user=$this->db->queryOne("SELECT * FROM users WHERE email=?",[$email]); if(!$user)return;
        $tenant=$this->db->queryOne("SELECT * FROM tenants WHERE owner_user_id=?",[$user->id]); if(!$tenant)return;

        if ($this->isAddonCommunityProduct($productId)) {
            $slots = $this->getAddonCommunitySlots($productId);
            $this->db->execute(
                "UPDATE tenants SET addon_communities_available = GREATEST(0, addon_communities_available - ?) WHERE id = ?",
                [$slots, $tenant->id]
            );
            error_log("[Billing] Addon-Refund: -{$slots} slot(s) fuer Tenant {$tenant->id}");
            return;
        }

        // v3.17: Refund eines Plan-Abos sperrt auch die Webapps (sonst bliebe
        // die Subdomain trotz Rueckerstattung erreichbar).
        $this->db->execute("UPDATE tenants SET status='suspended' WHERE id=?",[$tenant->id]);
        if ($this->resolveProductPlan((string)$productId)) {
            $this->db->execute("UPDATE webapps SET status='suspended' WHERE tenant_id=?", [$tenant->id]);
            error_log("[Billing] Plan-Refund: Webapps von Tenant {$tenant->id} gesperrt");
        }

        if ($this->isFoundersDealProduct($productId)) {
            $this->db->execute("UPDATE tenants SET lifetime_upgrades=0 WHERE id=?", [$tenant->id]);

            $current = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'launch_slots_sold' LIMIT 1");
            $newSold = max(0, (int)($current->value ?? 0) - 1);
            $this->db->execute(
                "INSERT INTO platform_settings (`key`, `value`) VALUES ('launch_slots_sold', ?) ON DUPLICATE KEY UPDATE `value` = ?",
                [(string)$newSold, (string)$newSold]
            );
            error_log("[Founders] Refund — Slot freigegeben + lifetime_upgrades=0. Neuer Stand: {$newSold}");
        }
    }

    /**
     * v3.17: Exakter Einzelwert-Vergleich (Rollback der v3.16-Komma-Liste).
     * 693090 ist ein Abo und darf NICHT ueber den Founders-Lifetime-Pfad
     * laufen. Ueber 693089 wird nichts mehr verkauft; die Methode bleibt
     * aktiv, damit Refunds von Altkaeufen korrekt greifen.
     */
    private function isFoundersDealProduct(string $productId): bool
    {
        if (empty($productId)) return false;
        $configured = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'founders_deal_digistore_product_id' LIMIT 1");
        if (!$configured || empty($configured->value)) return false;
        if ((string)$configured->value !== (string)$productId) return false;
        $enabled = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'founders_deal_enabled' LIMIT 1");
        if (!$enabled) return false;
        return ($enabled->value === 'true' || $enabled->value === '1');
    }

    private function handleFoundersLifetimePurchase(array $data): void
    {
        $email     = strtolower(trim($data['email'] ?? ''));
        $firstName = trim($data['address_first_name'] ?? '');
        $lastName  = trim($data['address_last_name'] ?? '');
        $productId = $data['product_id'] ?? '';
        $orderId   = $data['order_id'] ?? '';
        $amount    = (float)($data['billing_amount'] ?? 0);
        if (empty($email)) { error_log('[Founders] Webhook ohne Email — abgebrochen.'); return; }

        $current = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'launch_slots_sold' LIMIT 1");
        $newSold = (int)($current->value ?? 0) + 1;
        $this->db->execute(
            "INSERT INTO platform_settings (`key`, `value`) VALUES ('launch_slots_sold', ?) ON DUPLICATE KEY UPDATE `value` = ?",
            [(string)$newSold, (string)$newSold]
        );
        error_log("[Founders] Verkauf #{$newSold} — Order {$orderId}, Email {$email}");

        $planConfig = $this->b2bPlans['pro'];
        // v3.12: Nur EXISTIERENDE Admin-Owner direkt upgraden. Unbekannte
        // Kaeufer legen wir NICHT mehr als Account an (erzeugte "Founder"-
        // Platzhalter-Tenants ohne Nische/Subdomain/DS24-ID und blockierte
        // danach die /signup-Registrierung mit "bereits als Admin registriert").
        // Stattdessen pending_signup -> Kaeufer registriert sich selbst unter
        // /signup; PendingFeaturePurchaseResolver loest 'plan_pro_lifetime' ein
        // und upgradet den frischen Tenant auf Pro + Lifetime.
        $owner = $this->db->queryOne(
            "SELECT t.* FROM users u
             JOIN tenants t ON t.owner_user_id = u.id
             WHERE u.email = ? AND u.role IN ('admin','superadmin')
             LIMIT 1",
            [$email]
        );

        if ($owner) {
            $this->db->execute(
                "UPDATE tenants SET plan='pro', plan_billing='monthly', member_limit=?, monthly_price_eur=0,
                 subscription_status='active', status='active', lifetime_granted_at=NOW(), lifetime_upgrades=1,
                 digistore_order_id=?, digistore_product_id=?, lifetime_order_id=?, next_billing_date=NULL WHERE id=?",
                [$planConfig['limit'], $orderId, $productId, $orderId, $owner->id]
            );
            $webapps = $this->db->query("SELECT id FROM webapps WHERE tenant_id = ?", [$owner->id]);
            foreach ($webapps as $wa) {
                $this->syncFeatureFlags($wa->id, 'pro');
                $this->db->execute("UPDATE webapps SET billing_plan='pro', billing_type='monthly', billing_price=0 WHERE id=?", [$wa->id]);
            }
            error_log("[Founders] Existing admin {$email} → Tenant #{$owner->id} upgraded to Pro + Lifetime");
        } else {
            // pending_signup: feature_key='plan_pro_lifetime' (kein Account-Insert!)
            \Glulando\Services\PendingPlanPurchaseHelper::logPending(
                $email, $productId, $orderId, $amount, $data, 'pro', 'lifetime'
            );
            error_log("[Founders] Unbekannte Email {$email} → pending_signup (plan_pro_lifetime), Order {$orderId}");
        }

        $this->db->insert(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, new_value, ip_address)
             VALUES (0, 'founders_purchase', 'tenant', 0, ?, ?)",
            [json_encode(['email' => $email, 'order_id' => $orderId, 'product_id' => $productId, 'amount' => $amount, 'slot_number' => $newSold]),
             $_SERVER['REMOTE_ADDR'] ?? '']
        );

        if (!empty($data['affiliate'])) {
            $this->trackAffiliateConversion($data['affiliate'], $orderId, $productId, $amount);
        }
    }

    /**
     * v3.12: NICHT MEHR AUFGERUFEN (Dead Code). Legte frueher bei unbekannter
     * Email einen "Founder"-Platzhalter-Account an, was die /signup-
     * Registrierung blockierte. Bleibt fuer Referenz/Notfall erhalten.
     */
    private function createFoundersCustomer(string $email, string $firstName, string $lastName, string $orderId, string $productId): void
    {
        $fullName = trim("{$firstName} {$lastName}") ?: 'Founder';
        $slug = strtolower(preg_replace('/[^a-z0-9]/', '', ($firstName . $lastName)));
        if (strlen($slug) < 3) $slug = 'founder' . time();
        $planConfig = $this->b2bPlans['pro'];

        $tenantId = $this->db->insert(
            "INSERT INTO tenants (name, subdomain, plan, plan_billing, member_limit, monthly_price_eur,
             status, subscription_status, digistore_order_id, digistore_product_id, lifetime_granted_at,
             lifetime_upgrades, lifetime_order_id)
             VALUES (?, ?, 'pro', 'monthly', ?, 0, 'active', 'active', ?, ?, NOW(), 1, ?)",
            [$fullName, $slug, $planConfig['limit'], $orderId, $productId, $orderId]
        );

        $tempPassword = bin2hex(random_bytes(8));
        $userId = $this->db->insert(
            "INSERT INTO users (tenant_id, email, password, name, first_name, last_name, role, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 'admin', 'active', NOW())",
            [$tenantId, $email, password_hash($tempPassword, PASSWORD_ARGON2ID), $fullName, $firstName, $lastName]
        );

        $this->db->execute("UPDATE tenants SET owner_user_id = ? WHERE id = ?", [$userId, $tenantId]);

        $webappId = $this->db->insert(
            "INSERT INTO webapps (tenant_id, name, subdomain, billing_plan, billing_type, billing_price, status)
             VALUES (?, ?, ?, 'pro', 'monthly', 0, 'active')",
            [$tenantId, ($firstName ?: 'My') . "'s Community", $slug]
        );

        $this->syncFeatureFlags($webappId, 'pro');
        $this->creditMonthlyAllowance($tenantId, $planConfig['credits']);
        $this->db->execute("INSERT IGNORE INTO webapp_ai_settings (webapp_id) VALUES (?)", [$webappId]);

        error_log("[Founders] Neuer Account angelegt: {$email} → Tenant #{$tenantId}, WebApp #{$webappId}, Subdomain {$slug}");
    }

    public function currentPlan(): void
    {
        $webappId=$GLOBALS['webapp_id']??null; if (!$webappId) { Response::error('WebApp-Kontext fehlt.',400); return; }
        $webapp=$this->db->queryOne("SELECT w.*,t.plan,t.plan_billing,t.member_limit,t.monthly_price_eur,t.subscription_status,t.status AS tenant_status,t.next_billing_date,t.stripe_subscription_id,t.contract_signed_at FROM webapps w JOIN tenants t ON t.id=w.tenant_id WHERE w.id=?",[$webappId]);
        if (!$webapp) { Response::error('WebApp nicht gefunden.',404); return; }
        $features=$this->db->query("SELECT feature,enabled FROM feature_flags WHERE webapp_id=?",[$webappId]); $featureMap=[];foreach($features as $f){$featureMap[$f->feature]=(bool)$f->enabled;}
        $memberCount=$this->db->queryOne("SELECT COUNT(*) as cnt FROM users WHERE tenant_id=(SELECT tenant_id FROM webapps WHERE id=?) AND role='member'",[$webappId]);
        Response::success(['plan'=>$webapp->plan,'billing'=>$webapp->plan_billing,'member_limit'=>(int)$webapp->member_limit,'member_count'=>(int)($memberCount->cnt??0),'monthly_price'=>(float)$webapp->monthly_price_eur,'subscription_status'=>$webapp->subscription_status??'active','next_billing_date'=>$webapp->next_billing_date,'has_stripe'=>!empty($webapp->stripe_subscription_id),'contract_signed'=>!empty($webapp->contract_signed_at),'features'=>$featureMap]);
    }

    public function availablePlans(): void
    {
        $plans=$this->db->query("SELECT * FROM subscription_plans WHERE target_audience='b2b' AND active=1 ORDER BY sort_order");
        $result=[];foreach($plans as $p){$features=json_decode($p->features??'{}',true);$result[]=['key'=>$p->plan_key,'name'=>$p->name,'monthly'=>(float)$p->price_monthly_eur,'yearly'=>(float)($p->price_yearly_eur??0),'member_limit'=>(int)$p->member_limit,'credits'=>(int)$p->credits_included_monthly,'features'=>$features,'badge'=>$p->badge_text,'is_custom'=>(bool)$p->is_custom_pricing];}
        Response::success(['plans' => $result]);
    }

    public function revenue(): void
    {
        $mrrRow = $this->db->queryOne("SELECT COALESCE(SUM(monthly_price_eur),0) AS s, COUNT(*) AS c FROM tenants WHERE subscription_status='active' AND monthly_price_eur>0");
        $mrr = (float)($mrrRow->s ?? 0);
        $payingCustomers = (int)($mrrRow->c ?? 0);

        $planStats = $this->db->query("SELECT plan,plan_billing,subscription_status,COUNT(*) AS count,COALESCE(SUM(monthly_price_eur),0) AS plan_mrr FROM tenants WHERE status='active' GROUP BY plan,plan_billing,subscription_status");

        $newTenants30d = (int)($this->db->queryOne("SELECT COUNT(*) AS cnt FROM tenants WHERE created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY)")->cnt ?? 0);
        $churn30d      = (int)($this->db->queryOne("SELECT COUNT(*) AS cnt FROM tenants WHERE subscription_status='cancelled' AND created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY)")->cnt ?? 0);

        $paymentRows = $this->db->query("SELECT created_at, new_value FROM audit_log WHERE action='digistore24_ipn' AND JSON_UNQUOTE(JSON_EXTRACT(new_value,'$.event')) IN ('payment','subscription_payment') ORDER BY created_at DESC LIMIT 2000");
        $lifetime = 0.0; $uniqueCustomers = [];
        foreach ($paymentRows as $r) {
            $v = $this->decodeJson($r->new_value);
            // v3.14: Map-Preis-Fallback, wenn IPN keinen Betrag liefert.
            $lifetime += $this->priceForProduct($v);
            $email = strtolower(trim((string)($v['email'] ?? '')));
            if ($email !== '') $uniqueCustomers[$email] = true;
        }

        $txRows = $this->db->query("SELECT id, created_at, action, new_value FROM audit_log WHERE action='digistore24_ipn' OR action='stripe_invoice.payment_succeeded' OR action='stripe_checkout.session.completed' ORDER BY created_at DESC LIMIT 20");
        $transactions = [];
        foreach ($txRows as $r) {
            $v = $this->decodeJson($r->new_value);
            if (empty($v)) continue;
            $event = (string)($v['event'] ?? '');
            $name  = trim(($v['first_name'] ?? '').' '.($v['last_name'] ?? ''));
            if ($name === '') $name = $v['email'] ?? '—';
            $status = 'completed';
            if ($event === 'refund') $status = 'refunded';
            elseif ($event === 'subscription_cancelled' || $event === 'subscription.cancelled') $status = 'cancelled';
            elseif (empty($event) && $r->action !== 'digistore24_ipn') $status = 'pending';
            $transactions[] = [
                'id'          => (int)$r->id,
                'created_at'  => $r->created_at,
                'tenant_name' => $name,
                'email'       => $v['email'] ?? '',
                'plan'        => $v['product_name'] ?? $v['product_name_intern'] ?? $event ?: '—',
                'product_id'  => $v['product_id'] ?? '',
                // v3.14: Map-Preis-Fallback, wenn IPN keinen Betrag liefert.
                'amount'      => $this->priceForProduct($v),
                'currency'    => $v['currency'] ?? 'EUR',
                'status'      => $status,
                'order_id'    => $v['order_id'] ?? '',
            ];
        }

        $chartRows = $this->db->query("SELECT DATE(created_at) AS d, new_value FROM audit_log WHERE action='digistore24_ipn' AND created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY)");
        $byDay = [];
        foreach ($chartRows as $r) {
            $v = $this->decodeJson($r->new_value);
            $ev = (string)($v['event'] ?? '');
            if ($ev !== 'payment' && $ev !== 'subscription_payment') continue;
            $d = (string)$r->d;
            // v3.14: Map-Preis-Fallback auch im 30-Tage-Chart.
            $byDay[$d] = ($byDay[$d] ?? 0) + $this->priceForProduct($v);
        }
        $chart = [];
        for ($i = 29; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} day"));
            $chart[] = ['date' => $d, 'amount' => (float)($byDay[$d] ?? 0)];
        }

        Response::success([
            'mrr'                 => $mrr,
            'arr'                 => $mrr * 12,
            'total'               => $lifetime,
            'lifetime_revenue'    => $lifetime,
            'paying_customers'    => $payingCustomers,
            'total_customers'     => count($uniqueCustomers),
            'plan_breakdown'      => $planStats,
            'new_tenants_30d'     => $newTenants30d,
            'churn_30d'           => $churn30d,
            'recent_transactions' => $transactions,
            'transactions'        => $transactions,
            'chart_30d'           => $chart,
        ]);
    }

    public function deleteTransaction(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        if ($id <= 0) { Response::error('Ungueltige ID.', 422); return; }
        $row = $this->db->queryOne("SELECT id, action FROM audit_log WHERE id=? AND (action='digistore24_ipn' OR action LIKE 'stripe_%')", [$id]);
        if (!$row) { Response::error('Transaktion nicht gefunden.', 404); return; }
        $this->db->execute("DELETE FROM audit_log WHERE id=?", [$id]);
        $adminId = $GLOBALS['auth_user']->sub ?? 0;
        $this->db->insert("INSERT INTO audit_log (admin_user_id,action,entity_type,entity_id,new_value,ip_address) VALUES (?,?,?,?,?,?)",
            [$adminId, 'revenue_tx_deleted', 'audit_log', $id, json_encode(['deleted_action'=>$row->action]), $_SERVER['REMOTE_ADDR'] ?? '']);
        Response::success(['deleted' => true, 'id' => $id]);
    }

    private function decodeJson($raw): array
    {
        if (is_array($raw)) return $raw;
        if (is_object($raw)) return (array)$raw;
        if (is_string($raw) && $raw !== '') { $d = json_decode($raw, true); return is_array($d) ? $d : []; }
        return [];
    }

    public function manualActivate(): void
    {
        $data=json_decode(file_get_contents('php://input'),true);$tenantId=(int)($data['tenant_id']??0);$plan=$data['plan']??'';
        if(!$tenantId||!isset($this->b2bPlans[$plan])){Response::error('tenant_id und gültiger Plan erforderlich.',422);return;}
        $this->activatePlan($tenantId,['plan'=>$plan,'billing'=>'monthly']);
        Response::success(['message'=>"Tenant {$tenantId} auf {$plan} aktiviert."]);
    }

    /**
     * v3.17: + Reaktivierung. Setzt webapps.status wieder auf 'active', damit
     * eine erfolgreiche (Folge-)Zahlung eine zuvor per last_paid_day gesetzte
     * Sperre automatisch aufhebt. Fuer nie gesperrte Tenants ist das ein No-Op.
     *
     * v3.18: next_billing_date richtet sich nach dem Zyklus — +365 Tage bei
     * 'yearly', sonst +30 Tage. Vorher wurde pauschal +30 gesetzt, was bei
     * Jahreszahlern ein falsches Faelligkeitsdatum ergab.
     */
    private function activatePlan(int $tenantId,array $planInfo,string $orderId='',string $productId=''): void
    {
        $plan=$planInfo['plan'];$billing=$planInfo['billing']??'monthly';$planConfig=$this->b2bPlans[$plan]??$this->b2bPlans['starter'];
        // v3.18: Zyklus-abhaengige Faelligkeit.
        $intervalDays = ($billing === 'yearly') ? 365 : 30;
        $sets=['plan=?','plan_billing=?','member_limit=?','monthly_price_eur=?','subscription_status=?','status=?','next_billing_date=DATE_ADD(NOW(),INTERVAL ? DAY)'];$params=[$plan,$billing,$planConfig['limit'],$planConfig['price'],'active','active',$intervalDays];
        if($orderId){$sets[]='digistore_order_id=?';$params[]=$orderId;}if($productId){$sets[]='digistore_product_id=?';$params[]=$productId;}
        $params[]=$tenantId;$this->db->execute("UPDATE tenants SET ".implode(',',$sets)." WHERE id=?",$params);
        // v3.17: Sperre aufheben (falls vorher last_paid_day/Refund gegriffen hat).
        $this->db->execute("UPDATE webapps SET status='active' WHERE tenant_id=? AND status='suspended'",[$tenantId]);
        $webapps=$this->db->query("SELECT id FROM webapps WHERE tenant_id=?",[$tenantId]);foreach($webapps as $wa){$this->syncFeatureFlags($wa->id,$plan);$this->db->execute("UPDATE webapps SET billing_plan=?,billing_type=?,billing_price=? WHERE id=?",[$plan,$billing,$planConfig['price'],$wa->id]);}
    }

    private function syncFeatureFlags(int $webappId,string $plan): void
    { $features=$this->planFeatures[$plan]??$this->planFeatures['starter']; foreach($features as $feature=>$enabled){$this->db->execute("INSERT INTO feature_flags (webapp_id,feature,enabled) VALUES (?,?,?) ON DUPLICATE KEY UPDATE enabled=?",[$webappId,$feature,(int)$enabled,(int)$enabled]);} }

    /**
     * v3.18: + optionaler $ipnData-Parameter. Ist er gesetzt und liefert
     * detectBillingCycle() einen Treffer, ueberschreibt der erkannte Zyklus
     * den billing_type aus der DB. Ohne den Parameter verhaelt sich die
     * Methode exakt wie vorher (alle Bestandsaufrufe bleiben gueltig).
     */
    private function resolveProductPlan(string $productId, array $ipnData = []): ?array
    {
        $result = null;
        $mapping=$this->db->queryOne("SELECT * FROM digistore_product_mappings WHERE digistore_product_id=? AND active=1",[$productId]);
        if($mapping) {
            $result = ['plan'=>$mapping->plan,'billing'=>$mapping->billing_type??'monthly'];
        } else {
            $settings=$this->db->query("SELECT `key`,value FROM platform_settings WHERE `key` LIKE 'digistore_product_%'");
            foreach($settings as $s){if($s->value===$productId){$parts=explode('_',str_replace('digistore_product_','',$s->key));if(count($parts)>=2){$result=['plan'=>$parts[0],'billing'=>$parts[1]];break;}}}
        }
        if ($result === null) return null;

        // v3.18: Zyklus aus dem IPN-Betrag ableiten (693090: 97€ monthly / 599€ yearly).
        if (!empty($ipnData)) {
            $cycle = $this->detectBillingCycle($productId, $ipnData);
            if ($cycle !== null && $cycle !== $result['billing']) {
                error_log("[Billing] Zyklus aus Betrag erkannt: Produkt {$productId} -> {$cycle} (DB-Default war {$result['billing']})");
                $result['billing'] = $cycle;
            }
        }
        return $result;
    }

    private function createDigistoreCheckout(string $plan,string $billing,array $data): void
    { $setting=$this->db->queryOne("SELECT value FROM platform_settings WHERE `key`=?",["digistore_product_{$plan}_{$billing}"]); if($setting){$url="https://www.digistore24.com/product/{$setting->value}";if(!empty($data['ref']))$url.="?voucher={$data['ref']}";Response::success(['provider'=>'digistore24','checkout_url'=>$url,'plan'=>$plan,'billing'=>$billing]);}else{Response::error('Kein Checkout konfiguriert.',422);} }

    private function trackAffiliateConversion(string $affiliateId,string $orderId,string $productId,float $amount): void
    { $affiliate=$this->db->queryOne("SELECT * FROM affiliates WHERE (digistore_vendor_id=? OR affiliate_code=?) AND status='active'",[$affiliateId,$affiliateId]);if(!$affiliate)return;$commission=$amount*($affiliate->commission_rate/100);$this->db->insert("INSERT INTO affiliate_conversions (affiliate_id,digistore_order_id,product_id,sale_amount,commission_amount,status) VALUES (?,?,?,?,?,'pending')",[$affiliate->id,$orderId,$productId,$amount,$commission]);$this->db->execute("UPDATE affiliates SET total_sales=total_sales+1,total_earnings=total_earnings+? WHERE id=?",[$commission,$affiliate->id]); }

    private function stripePost(string $endpoint,array $data,string $key): array
    { $ch=curl_init("https://api.stripe.com/v1{$endpoint}");curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($data),CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>["Authorization: Bearer {$key}"],CURLOPT_TIMEOUT=>30]);$body=curl_exec($ch);curl_close($ch);return json_decode($body,true)??[]; }

    private function verifyStripeSignature(string $payload,string $sigHeader,string $secret): bool
    { $elements=explode(',',$sigHeader);$timestamp=null;$signatures=[];foreach($elements as $el){$parts=explode('=',$el,2);if(count($parts)!==2)continue;if(trim($parts[0])==='t')$timestamp=trim($parts[1]);if(trim($parts[0])==='v1')$signatures[]=trim($parts[1]);}if(!$timestamp||empty($signatures))return false;if(abs(time()-(int)$timestamp)>300)return false;$expected=hash_hmac('sha256',"{$timestamp}.{$payload}",$secret);foreach($signatures as $sig){if(hash_equals($expected,$sig))return true;}return false; }

    private function verifyDigistoreSignature(array $data,string $ipnPassword): bool
    { if(empty($ipnPassword))return true;$shaSign=$data['sha_sign']??'';unset($data['sha_sign']);ksort($data);$signString='';foreach($data as $key=>$value){if($value!=='')$signString.=strtoupper($key).'='.$value.$ipnPassword;}return hash_equals(strtoupper(sha1($signString)),strtoupper($shaSign)); }
}
