<?php
/**
 * glulando.de — Member Digistore24 Webhook Controller v5.2
 * v5.2 22.07.2026: + BUNDLE-Kauf schaltet ALLE enthaltenen Kurse frei. Bisher
 *       kannte handlePayment() nur Credits, Tier-Kurse, Einzelkurse (per
 *       courses.digistore_product_id), Mappings und Community-Access — ein Kauf
 *       ueber die DS24-Produkt-ID eines BUNDLES (course_bundles) matchte nirgends
 *       und endete bei "Unbekanntes Produkt": kein User, kein Enrollment, keine
 *       Zugangsmail. Neu: nach dem Einzelkurs-/Mapping-Miss wird course_bundles
 *       (webapp_id + digistore_product_id + active=1) geprueft; Treffer ->
 *       enrollBundle(): Account anlegen/finden, JEDEN Kurs des Bundles per
 *       ProductDeliveryService::enrollCourse (idempotent) freischalten,
 *       Community-Membership + Join-Consents, EINE Zugangs-Mail (Auto-Login-
 *       Token auf den ersten Kurs). handleRefund() widerruft bei Bundle-Order
 *       jetzt ALLE Kurse derselben order_id (Schleife statt Einzel-Query).
 * v5.1 21.07.2026: + Jeder erfolgreiche Kauf (payment/subscription_payment)
 *       wird zusaetzlich in die feste Mailjet-Kontaktliste 10642913 eingepflegt
 *       (addToList, Action=addnoforce -> legt an ODER aktualisiert, ueberschreibt
 *       kein bestehendes Abo). Laeuft NACH der Kern-Verarbeitung, komplett
 *       fail-silent (try/catch + isConfigured-Guard im Service) -> ein Mailjet-
 *       Problem bricht den IPN-Flow niemals ab. Name via extractBuyerName().
 *       Kein Schema-Eingriff. Nutzt bestehenden MailjetContactService.
 * v5.0 21.07.2026: FIX Passwort-Setzen-Link aus der Zugangs-Mail war bei
 *       MEHRFACHKAEUFEN tot. createLoginLink() invalidierte per
 *       "UPDATE password_resets SET used_at=NOW() WHERE user_id=? AND used_at IS NULL"
 *       ALLE offenen Tokens des Users, BEVOR es das neue anlegte. Kauft ein
 *       Kunde mehrere Kurse (jede Mail = eigener 7-Tage-Link), entwertete jede
 *       neue Mail den Link der vorherigen -> nur der Link aus der LETZTEN Mail
 *       funktionierte, alle frueheren Mails zeigten "Link ungueltig". Belegt an
 *       User 241 (4 Kaeufe: Token 18/19/20 used_at gesetzt, nur 21 offen).
 *       Fix: invalidierende Zeile entfernt. Reset-Tokens sind einzeln
 *       zeitbegrenzt (7 Tage) und werden beim tatsaechlichen Passwort-Reset
 *       ohnehin auf used_at gesetzt. Ein Kurs-Grant darf keine anderen
 *       Grant-Links killen. Jetzt bleibt jeder Kurs-Mail-Link 7 Tage gueltig.
 *       Kein Schema-Eingriff.
 * v4.9 21.07.2026: FIX Zugangs-Mail kam nie an. sendAccessEmail() und
 *       handleCreditPurchase() riefen MailService::send() mit nur 3 Argumenten
 *       auf, die Methode erwartet aber mind. 4 (toEmail, toName, subject,
 *       htmlBody[, textBody]). Folge: "Too few arguments" -> Exception ->
 *       im try/catch geschluckt -> User+Enrollment ok, aber KEINE Mail.
 *       Beide Aufrufe korrigiert: Plaintext-Body wird via
 *       nl2br(htmlspecialchars()) zu HTMLPart, Plaintext als textBody. Damit
 *       verschickt Mailjet die Zugangsmail wieder (Neu- UND Bestandskunden).
 * v4.8 21.07.2026: FIX KRITISCH — Neukunden-Kauf crashte den kompletten IPN.
 *       Alle drei User-INSERTs schrieben die DS24-String-Order-ID (z.B.
 *       'HQ4MXTQY') in users.signup_source_id, das aber ein BIGINT ist ->
 *       SQLSTATE[HY000] 1366 "Incorrect integer value" -> PDO-Exception ->
 *       Handler bricht ab BEVOR User/Enrollment/Mail geschrieben werden.
 *       Symptom: IPN kam an (Log 'Event: payment'), aber kein User, kein
 *       Enrollment, keine Zugangsmail, kein audit_log-Eintrag. Bestandskunden
 *       (kein INSERT) waren nie betroffen -> fiel lange nicht auf.
 *       Fix: signup_source_id aus allen drei INSERTs entfernt (enrollMember,
 *       enrollCommunityMember, handleCreditPurchase). Die Order-ID wird
 *       weiterhin sauber in course_enrollments.order_id gespeichert.
 *       signup_source_type='digistore24' bleibt. Kein Schema-Eingriff.
 * v4.7 21.07.2026: + Zugangs-Mail fuer BESTANDSKUNDEN enthaelt jetzt einen
 *       Login-/Passwort-Setzen-Link. Bisher bekam ein bereits existierender
 *       User bei einem Kurskauf nur den Auto-Login-Direktlink (Token, 7 Tage) —
 *       lief der ab oder wurde er vom Mail-Client zerschnitten, hatte der Kunde
 *       keinen Weg mehr in seinen Account (kein Passwort in der Mail, da er
 *       ja schon eins hat). sendAccessEmail() erzeugt fuer !$isNew jetzt einen
 *       password_reset-Token (7 Tage) und haengt den Link "Zugang aktivieren /
 *       Passwort setzen" an. Kein Klartext-Passwort fuer bestehende Accounts.
 *       Neuer Helper createLoginLink(). Fehlertolerant — ein Token-Problem
 *       bricht den Enroll-/IPN-Flow nie ab. Kein Schema-Eingriff.
 * v4.6 26.06.2026: + Mitglieder-Kurse (courses.audience='mitglied') werden in
 *       den TENANT-LOSEN /mitglied-Bereich (glulando.de/mitglied) ausgeliefert
 *       statt in die Community. Konkret:
 *       - handlePayment(): Kurs-Queries selektieren jetzt 'audience' mit.
 *       - enrollMember(): bei audience='mitglied' -> KEIN ensureCommunityMembership()
 *         und KEIN logJoinConsents() (Mitglied-Kurs ist kein Community-Beitritt);
 *         Danke-URL + Login-Mail zeigen auf glulando.de/mitglied.
 *       - buildCourseThankYouUrl(): $isMember -> https://glulando.de/kurs/danke/{slug}
 *         (CourseThankYouController v2.9 leitet Mitglied-Kurse korrekt in den
 *         /mitglied-Player). sendAccessEmail(): $isMember -> Login glulando.de/mitglied.
 *       Community-Kurse (audience='community') bleiben unveraendert (v4.3-Verhalten).
 * v4.5 04.06.2026: + Join-Consent-Logging. Bei kostenpflichtigem Community-
 *       Beitritt (Pay-First-Flow) wurden die 4 Pflicht-Einwilligungen vom
 *       /join-Consent-Gate (AGB, Datenschutz, EU-AI-Act-Disclosure, Widerruf-
 *       Verzicht §356 BGB) bisher NICHT protokolliert. logJoinConsents()
 *       schreibt sie jetzt beim erfolgreichen IPN ins consent_log (mit IP +
 *       User-Agent + Zeitstempel) — fuer enrollCommunityMember() (Neu-/
 *       Bestands-Account) UND linkExistingMemberToCommunity() (cjoin).
 *       Der Kauf belegt das Durchlaufen des Consent-Gates (Buy-Button war
 *       sonst gesperrt). Kein Schema-Eingriff, fehlertolerant.
 * v4.4 02.06.2026: FIX Vor-/Nachname kamen leer im Admin-Dashboard an.
 *       - extractBuyerName(): robuste Fallback-Kette ueber ALLE gaengigen
 *         DS24-Kaeuferfeld-Namen (address_first_name, first_name,
 *         buyer_first_name, customer_first_name, ...). Vorher wurde NUR
 *         address_first_name/_last_name gelesen -> bei abweichender DS24-
 *         Feldbenennung leer -> name='Kursteilnehmer', first/last leer.
 *       - Debug-Log der kaeufer-relevanten Felder pro Payment-IPN, damit die
 *         echten DS24-Feldnamen im Server-Log sichtbar sind, falls die Kette
 *         doch mal nicht greift.
 *       - handlePayment + handleCreditPurchase nutzen extractBuyerName().
 * v4.3 02.06.2026: FIX Kaeufer landeten auf /mitglied statt in der Community.
 *       - buildCourseThankYouUrl(): MASTER-Sonderfall entfernt. Die Danke-/
 *         Player-Seite zeigt jetzt fuer ALLE Tenants auf die Tenant-Subdomain
 *         ({subdomain}.glulando.de) — bei eigenen Kursen also community.glulando.de,
 *         bei Admin-Kursen deren Subdomain. Der tenant-lose /mitglied-Bereich
 *         wird hier nicht mehr verlinkt. (v4.6: gilt nur noch fuer
 *         audience='community'; Mitglied-Kurse gehen wieder nach /mitglied.)
 *       - sendAccessEmail(): loginUrl fuer ALLE Tenants = {subdomain}/login
 *         (kein glulando.de/mitglied mehr). (v4.6: Mitglied-Kurse -> /mitglied.)
 *       - enrollMember(): ruft jetzt ensureCommunityMembership() auf, damit der
 *         Kurs-Kaeufer auch als Community-Mitglied gefuehrt wird (erscheint im
 *         Feed/Dashboard) und nicht nur ein Enrollment hat. (v4.6: nur fuer
 *         audience='community'.)
 * v4.2 01.06.2026: + Direkt-zum-Kurs nach Kauf. Bei Kurs-Kauf wird jetzt ein
 *       course_access_token (7 Tage) erzeugt und die Zugangs-Mail zeigt auf die
 *       Danke-/Auto-Login-Seite /kurs/danke/{slug}?token=... (statt nur /login).
 *       Mail-Link = Backup; der primaere Weg ist die DS24-Thank-You-URL mit
 *       order_id-Fallback (CourseThankYouController). Kein neues Schema.
 * v4.1 30.05.2026: + Mitgliederbereich-Login-URL fuer Master-Webapp-Kurse.
 *       (in v4.3 rueckgaengig gemacht — Kaeufer sollen in der Community landen.)
 * v4.0 27.05.2026: FIX Doppel-Accounts bei Community-Paid-Join ohne cjoin.
 *       enrollCommunityMember() suchte den User per Email NUR im Community-
 *       Tenant. Der zentrale Member-Account liegt aber im Plattform-Tenant
 *       (webapp_id=1) -> nicht gefunden -> tenant-lokale Dublette (#84/#86/#88).
 *       Fix: Account per Email im Plattform-Tenant (bevorzugt) + Community-
 *       Tenant suchen; Neuanlage im Plattform-Tenant (zentraler Hub-Account,
 *       Cross-Tenant-Membership). Zugangsdaten-Mail nur bei NEU-Anlage.
 *       Bestehender zentraler Account -> nur Membership, keine Mail.
 *       Sauberer Pfad bleibt cjoin (linkExistingMemberToCommunity, v3.8).
 *       Keine Schema-Aenderung, keine Migration noetig.
 * v3.9 27.05.2026: FIX HTTP 500 bei JEDER Member-IPN (auch DS24-Connection-Test):
 *       audit_log.old_value ist eine JSON-Spalte. Der unbedingte Dedup-INSERT
 *       am Ende schrieb den rohen Dedup-Key (z.B. "payment:123:688674") hinein
 *       — kein gueltiges JSON -> MySQL-Error 3140 "Invalid JSON text" ->
 *       uncaught Exception -> HTTP 500. DS24 brach jede IPN ab.
 *       Fix: old_value = json_encode($dedupKey) beim INSERT,
 *            Dedup-Vergleich via old_value->>'$' = ? (entquoteter Skalar).
 *       Keine Schema-Aenderung, keine Migration noetig.
 * v3.8 21.05.2026: Cross-Community Paid-Join fuer BESTEHENDE Member:
 *       - custom=cjoin_{userId} -> linkExistingMemberToCommunity(): ordnet
 *         den Kauf dem vorhandenen Account zu, setzt user_community_memberships,
 *         versendet KEINE Zugangsdaten-Mail (kein Doppel-Account).
 *       - enrollCommunityMember() legt jetzt ebenfalls den fehlenden
 *         user_community_memberships-Eintrag an (ensureCommunityMembership),
 *         damit die gekaufte Community auch im Pay-First-Flow im Dashboard
 *         erscheint. Siehe JoinController v1.8 + CrossCommunityFunnelController v1.3.
 * v3.7 17.05.2026: + Recurring-Subscription-Tracking via CourseSubscriptionService.
 * v3.6 16.05.2026: Fix sendCommunityWelcomeMail + sendCommunityRefundMail.
 * v3.5 05.05.2026: handleRefund sendet Refund-Mail via sendCommunityRefundMail().
 * v3.4: + Community-Access-Match (Lite Pay-First-Flow)
 * v3.3: handleRefund triggert RefundDisputeService::disputeAdminProductRefund
 * v3.2: + Affiliate-Attribution-Log
 * v3.1: + Option A Delegation-Weiche (Platform-Feature-Produkte)
 * v3.0: Dedup-Key um product_id erweitert
 * v2.9: FIX IPN-Passphrase aus webapp_api_configs.digistore_ipn_password
 *
 * POST /api/v1/webhooks/digistore24/member
 * POST /webhooks/digistore24  (alias)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CreditService;
use Glulando\Services\MailService;
use Glulando\Services\MailjetContactService;
use Glulando\Services\ProductDeliveryService;
use Glulando\Services\DigistoreTrackingService;
use Glulando\Services\LearningPathPaymentHandler;
use Glulando\Services\EncryptionService;
use Glulando\Services\RefundDisputeService;
use Glulando\Services\CourseSubscriptionService;
use Glulando\Helpers\DigistoreCheckoutHelper;

class MemberDigistoreController
{
    private Database $db;
    private const MASTER_WEBAPP_ID = 1;

    // v5.1: Feste Mailjet-Kontaktliste, in die JEDER Kauf eingepflegt wird.
    private const MAILJET_BUYER_LIST_ID = 10642913;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function memberWebhook(array $params = []): void
    {
        $data = $_POST;
        $webappId = $GLOBALS['webapp_id'] ?? 0;
        if (!$webappId) { error_log('[MemberDS24] Kein webapp_id'); Response::error('Tenant nicht erkannt.', 400); return; }
        if (!$this->verifyIpn($data, $webappId)) { error_log("[MemberDS24] Ungueltige IPN-Signatur"); Response::error('Ungueltige Signatur.', 403); return; }

        $productIdEarly = (string)($data['product_id'] ?? '');
        if ($productIdEarly) {
            $platformCtrl = new PlatformDigistoreController();
            if ($platformCtrl->isPlatformFeatureProduct($productIdEarly)) {
                $result = $platformCtrl->handleDelegated($data);
                error_log("[MemberDS24] \u{2192} PlatformDS24 delegated: " . json_encode($result));
                Response::success($result + ['message' => 'OK (delegated to platform)']);
                return;
            }
        }

        $event = $data['event'] ?? '';
        $email = trim($data['email'] ?? '');
        $productId = $data['product_id'] ?? '';
        $orderId = $data['order_id'] ?? '';
        $isUpgrade = !empty($data['is_upgrade']) || !empty($data['upsell']);

        error_log("[MemberDS24] Event: {$event}, Product: {$productId}, Email: {$email}, Webapp: {$webappId}" . ($isUpgrade ? ' [UPSELL]' : ''));

        $dedupKey = "{$event}:{$orderId}:{$productId}";
        if ($orderId) {
            // v3.9: old_value ist JSON -> entquoteter Skalar-Vergleich
            $dup = $this->db->queryOne("SELECT id FROM audit_log WHERE action = 'member_ds24_ipn' AND entity_id = ? AND old_value->>'$' = ?", [$webappId, $dedupKey]);
            if ($dup) { Response::success(['message' => 'Already processed']); return; }
        }

        match ($event) {
            'payment', 'subscription_payment' => $this->handlePayment($data, $webappId),
            'rebilling_cancelled', 'subscription_cancelled' => $this->handleSubscriptionCancel($data, $webappId),
            'payment_missed' => $this->handlePaymentMissed($data, $webappId),
            'refund' => $this->handleRefund($data, $webappId),
            default => error_log("[MemberDS24] Unbehandelter Event: {$event}"),
        };

        // v3.7: Recurring-Subscription-Tracking nach erfolgreichem Payment
        if (in_array($event, ['payment', 'subscription_payment'], true) && !empty($orderId) && !empty($productId)) {
            try {
                $subSvc = new CourseSubscriptionService();
                $billingType = $subSvc->resolveBillingType($webappId, 0, (string)$productId);
                $subSvc->recordPayment($webappId, (string)$orderId, $billingType);
            } catch (\Throwable $e) {
                error_log("[MemberDS24] Subscription-Tracking Fehler: " . $e->getMessage());
            }
        }

        // v5.1: Jeden erfolgreichen Kauf zusaetzlich in die feste Mailjet-Liste
        // 10642913 einpflegen. Vollstaendig fail-silent -> bricht IPN nie ab.
        if (in_array($event, ['payment', 'subscription_payment'], true) && $email !== '') {
            $this->syncBuyerToMailjet($email, $data);
        }

        if (in_array($event, ['payment', 'subscription_payment'], true)) {
            $urlAffiliate  = trim((string)($data['affiliate'] ?? ''));
            $emailFallback = DigistoreCheckoutHelper::matchByEmail($email);
            if ($urlAffiliate || $emailFallback) {
                $mismatch = ($urlAffiliate && $emailFallback && strcasecmp($urlAffiliate, $emailFallback) !== 0) ? ' MISMATCH' : '';
                error_log(sprintf('[MemberDS24] Affiliate-Attribution Order=%s Product=%s URL=%s Fallback=%s%s', $orderId, $productId, $urlAffiliate ?: '-', $emailFallback ?: '-', $mismatch));
            }
        }

        // v3.9: old_value ist JSON-Spalte -> Dedup-Key JSON-kodieren (sonst MySQL 3140 -> 500)
        $this->db->insert(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, old_value, new_value, ip_address) VALUES (0, 'member_ds24_ipn', 'order', ?, ?, ?, ?)",
            [$webappId, json_encode($dedupKey), json_encode(['event'=>$event,'product_id'=>$productId,'email'=>$email,'upsell'=>$isUpgrade]), $_SERVER['REMOTE_ADDR'] ?? '']
        );
        Response::success(['message' => 'OK']);
    }

    /**
     * v5.1: Traegt den Kaeufer in die feste Mailjet-Kontaktliste
     * self::MAILJET_BUYER_LIST_ID ein (Action=addnoforce: legt an oder
     * aktualisiert, ueberschreibt kein bestehendes Abo). Name robust via
     * extractBuyerName(). Komplett fehlertolerant — ein Mailjet-Fehler darf
     * den IPN-Flow niemals abbrechen; der Service ist ohnehin fail-silent.
     */
    private function syncBuyerToMailjet(string $email, array $data): void
    {
        try {
            [$firstName, $lastName] = $this->extractBuyerName($data);
            (new MailjetContactService())->addToList(
                $email,
                $firstName,
                $lastName,
                self::MAILJET_BUYER_LIST_ID
            );
            error_log("[MemberDS24] Mailjet-Sync: {$email} -> Liste " . self::MAILJET_BUYER_LIST_ID);
        } catch (\Throwable $e) {
            error_log("[MemberDS24] Mailjet-Sync Fehler: " . $e->getMessage());
        }
    }

    /**
     * v4.4: Liest Vor-/Nachname robust aus den moeglichen DS24-IPN-Feldern.
     * DS24 benennt die Kaeuferfelder je nach Produkt-/IPN-Konfiguration
     * unterschiedlich (address_*, buyer_*, customer_* oder schlicht first_name).
     * Wir probieren die gaengigen Varianten in Prioritaets-Reihenfolge durch.
     * Zusaetzlich Aufsplittung von 'address_name'/'buyer_name'/'name', falls nur
     * ein vollstaendiger Name geliefert wird. Rueckgabe: [firstName, lastName].
     */
    private function extractBuyerName(array $data): array
    {
        $firstKeys = ['address_first_name', 'buyer_first_name', 'customer_first_name', 'first_name', 'firstname', 'vorname'];
        $lastKeys  = ['address_last_name', 'buyer_last_name', 'customer_last_name', 'last_name', 'lastname', 'nachname'];

        $first = '';
        foreach ($firstKeys as $k) {
            if (!empty($data[$k])) { $first = trim((string)$data[$k]); break; }
        }
        $last = '';
        foreach ($lastKeys as $k) {
            if (!empty($data[$k])) { $last = trim((string)$data[$k]); break; }
        }

        // Fallback: nur ein voller Name geliefert -> aufsplitten.
        if ($first === '' && $last === '') {
            foreach (['address_name', 'buyer_name', 'customer_name', 'name'] as $k) {
                if (!empty($data[$k])) {
                    $parts = preg_split('/\s+/', trim((string)$data[$k]), 2);
                    $first = $parts[0] ?? '';
                    $last  = $parts[1] ?? '';
                    break;
                }
            }
        }

        return [$first, $last];
    }

    private function handlePayment(array $data, int $webappId): void
    {
        $email = trim($data['email'] ?? '');
        $productId = $data['product_id'] ?? '';
        // v4.4: Namen robust aus allen moeglichen DS24-Feldern lesen.
        [$firstName, $lastName] = $this->extractBuyerName($data);
        $orderId = $data['order_id'] ?? '';
        if (empty($email) || empty($productId)) return;

        // v4.4: Diagnose-Log — zeigt die tatsaechlich gelieferten Kaeufer-Felder
        // im Server-Log, falls die Extraktion mal leer bleibt.
        if ($firstName === '' && $lastName === '') {
            $nameFields = [];
            foreach ($data as $k => $v) {
                if (preg_match('/(name|first|last|vorname|nachname|buyer|customer|address)/i', $k)) {
                    $nameFields[$k] = is_scalar($v) ? (string)$v : '[non-scalar]';
                }
            }
            error_log('[MemberDS24] Name leer — gelieferte Namensfelder: ' . json_encode($nameFields, JSON_UNESCAPED_UNICODE));
        }

        $custom = $data['custom'] ?? '';

        // v3.8: Cross-Community Paid-Join eines BESTEHENDEN Members.
        // custom=cjoin_{userId} -> Kauf dem vorhandenen Account zuordnen,
        // Membership setzen, KEINE neuen Zugangsdaten versenden.
        if (str_starts_with($custom, 'cjoin_')) {
            $cjoinUid = (int)substr($custom, 6);
            if ($cjoinUid > 0 && $this->linkExistingMemberToCommunity($cjoinUid, $webappId, $orderId)) {
                return;
            }
            // Fallback (User nicht gefunden) -> normaler Community-Enroll-Pfad unten
        }

        if (str_starts_with($custom, 'lp_')) {
            if (LearningPathPaymentHandler::handleDigistorePayment($data, $webappId)) return;
        }

        if (str_starts_with($custom, 'booking_')) {
            $bookingId = (int)substr($custom, 8);
            if ($bookingId > 0) {
                BookingCheckoutController::confirmPaidBooking($bookingId);
                error_log("[MemberDS24] Booking #{$bookingId} confirmed via Digistore24");
                return;
            }
        }

        $creditPkg = $this->db->queryOne(
            "SELECT id, credits, name FROM credit_packages WHERE digistore_product_id = ? AND active = 1 AND (webapp_id = ? OR webapp_id IS NULL) ORDER BY webapp_id DESC LIMIT 1",
            [$productId, $webappId]
        );
        if ($creditPkg) { $this->handleCreditPurchase($creditPkg, $email, $webappId, $orderId, $firstName, $lastName); return; }

        $tier = $this->db->queryOne(
            "SELECT id, name, price_eur FROM course_price_tiers WHERE digistore_product_id = ? AND webapp_id = ? AND active = 1",
            [$productId, $webappId]
        );
        if ($tier && str_starts_with($custom, 'course_')) {
            $courseId = (int)substr($custom, 7);
            // v4.6: + audience (Mitglied-Kurs vs. Community-Kurs)
            $course = $this->db->queryOne(
                "SELECT id, title, slug, access_level, audience FROM courses WHERE id = ? AND webapp_id = ? AND status = 'published'",
                [$courseId, $webappId]
            );
            if ($course) {
                error_log("[MemberDS24] Tier-Kauf: Tier '{$tier->name}' ({$tier->price_eur} EUR), Kurs #{$courseId}");
                $this->enrollMember($email, $firstName, $lastName, $orderId, $course, $webappId);
                return;
            }
            error_log("[MemberDS24] Tier-Kauf: Kurs #{$courseId} nicht gefunden fuer Webapp {$webappId}");
        }

        // v4.6: + audience (Mitglied-Kurs vs. Community-Kurs)
        $course = $this->db->queryOne("SELECT id, title, slug, access_level, audience FROM courses WHERE webapp_id = ? AND digistore_product_id = ? AND status = 'published'", [$webappId, $productId]);
        $mapping = null;
        if (!$course) { $mapping = $this->db->queryOne("SELECT * FROM digistore_product_mappings WHERE webapp_id = ? AND digistore_product_id = ? AND active = 1", [$webappId, $productId]); }

        // v5.2: BUNDLE-Kauf. Kein Einzelkurs/Mapping gematcht -> pruefen, ob das
        // DS24-Produkt einem veroeffentlichten Bundle entspricht. Wenn ja, ALLE
        // im Bundle enthaltenen Kurse freischalten (idempotent).
        if (!$course && !$mapping) {
            $bundle = $this->db->queryOne(
                "SELECT id, name, slug, courses FROM course_bundles
                 WHERE webapp_id = ? AND digistore_product_id = ? AND active = 1",
                [$webappId, $productId]
            );
            if ($bundle) {
                $this->enrollBundle($email, $firstName, $lastName, $orderId, $bundle, $webappId);
                return;
            }
        }

        // v3.4: Community-Access-Match (Lite Pay-First-Flow)
        if (!$course && !$mapping) {
            $accessSettings = $this->db->queryOne(
                "SELECT id FROM webapp_access_settings
                 WHERE webapp_id = ? AND member_paid_enabled = 1 AND member_digistore_product_id = ?",
                [$webappId, $productId]
            );
            if ($accessSettings) {
                $this->enrollCommunityMember($email, $firstName, $lastName, $orderId, $webappId);
                return;
            }
            error_log("[MemberDS24] Unbekanntes Produkt {$productId}");
            return;
        }

        $this->enrollMember($email, $firstName, $lastName, $orderId, $course, $webappId, $mapping);
    }

    /**
     * v3.7: Subscription wurde gekuendigt (rebilling_cancelled / subscription_cancelled).
     * Zugang bleibt bis next_billing_at aktiv, dann revoked Cron.
     */
    private function handleSubscriptionCancel(array $data, int $webappId): void
    {
        $orderId = (string)($data['order_id'] ?? '');
        if (empty($orderId)) return;
        try {
            (new CourseSubscriptionService())->cancelSubscription($webappId, $orderId);
        } catch (\Throwable $e) {
            error_log("[MemberDS24] handleSubscriptionCancel Fehler: " . $e->getMessage());
        }
    }

    /**
     * v3.7: Wiederkehrende Zahlung fehlgeschlagen (payment_missed).
     * Markiert Subscription als past_due (Grace-Period 3 Tage).
     */
    private function handlePaymentMissed(array $data, int $webappId): void
    {
        $orderId = (string)($data['order_id'] ?? '');
        if (empty($orderId)) return;
        try {
            (new CourseSubscriptionService())->markPastDue($webappId, $orderId);
        } catch (\Throwable $e) {
            error_log("[MemberDS24] handlePaymentMissed Fehler: " . $e->getMessage());
        }
    }

    private function enrollMember(string $email, string $firstName, string $lastName, string $orderId, ?object $course, int $webappId, ?object $mapping = null): void
    {
        $webapp = $this->db->queryOne("SELECT tenant_id, subdomain, name FROM webapps WHERE id = ?", [$webappId]);
        if (!$webapp) return;
        $tenantId = (int)$webapp->tenant_id;

        // v4.6: Mitglieder-Kurs? (audience='mitglied') -> Auslieferung in den
        // tenant-losen /mitglied-Bereich, KEIN Community-Beitritt.
        $isMember = $course && (($course->audience ?? 'community') === 'mitglied');

        $user = $this->db->queryOne("SELECT * FROM users WHERE email = ? AND tenant_id = ?", [$email, $tenantId]);
        $tempPassword = null;
        $isNewUser = false;

        if (!$user) {
            $isNewUser = true;
            $tempPassword = $this->generatePassword();
            $fullName = trim("{$firstName} {$lastName}") ?: 'Neues Mitglied';
            $accessLevel = $course ? $course->access_level : ($mapping->access_level ?? 'member');

            // v4.8: signup_source_id ist bigint -> darf NICHT die String-Order-ID
            // (z.B. 'HQ4MXTQY') enthalten (SQLSTATE 1366 -> Insert-Crash -> kein
            // User/Enrollment/Mail). Order-ID wird ohnehin in
            // course_enrollments.order_id gespeichert. Spalte entfernt.
            $userId = $this->db->insert(
                "INSERT INTO users (tenant_id, email, password, name, first_name, last_name, role, access_level, status, signup_source_type, email_verified_at, created_at) VALUES (?, ?, ?, ?, ?, ?, 'member', ?, 'active', 'digistore24', NOW(), NOW())",
                [$tenantId, $email, password_hash($tempPassword, PASSWORD_ARGON2ID), $fullName, $firstName, $lastName, $accessLevel]
            );
            $user = (object)['id' => $userId, 'email' => $email, 'name' => $fullName, 'access_level' => $accessLevel, 'tenant_id' => $tenantId];

            try { DigistoreTrackingService::confirmDelivery($orderId, $webappId); } catch (\Throwable $e) { error_log("[MemberDS24] Delivery-Confirm Fehler: " . $e->getMessage()); }
        } else {
            // v4.4: Vorhandenen Account ggf. mit Namen nachfuellen, falls beim
            // ersten Anlegen leer geblieben (z.B. Alt-Account ohne Namensfelder).
            if (($firstName !== '' || $lastName !== '') && empty($user->first_name) && empty($user->last_name)) {
                $fullName = trim("{$firstName} {$lastName}");
                $this->db->execute(
                    "UPDATE users SET first_name = ?, last_name = ?, name = COALESCE(NULLIF(name, ''), ?) WHERE id = ?",
                    [$firstName, $lastName, $fullName ?: null, $user->id]
                );
            }
            $targetLevel = $course ? $course->access_level : ($mapping->access_level ?? 'member');
            $levelOrder = ['free' => 0, 'member' => 1, 'premium' => 2];
            if (($levelOrder[$targetLevel] ?? 1) > ($levelOrder[$user->access_level ?? 'free'] ?? 0)) {
                $this->db->execute("UPDATE users SET access_level = ? WHERE id = ?", [$targetLevel, $user->id]);
            }
        }

        if ($course) { (new ProductDeliveryService())->enrollCourse((int)$user->id, (int)$course->id, $webappId, 'digistore24', $orderId); }

        // v4.3/v4.6: Community-Mitgliedschaft + Join-Consents NUR fuer
        // Community-Kurse. Ein Mitglieder-Kurs (audience='mitglied') ist KEIN
        // Community-Beitritt -> Kaeufer bleibt reiner /mitglied-Kunde.
        if (!$isMember) {
            $this->ensureCommunityMembership((int)$user->id, $webappId);
            $this->logJoinConsents((int)$user->id, $webappId);
        }

        // v4.2: Bei Kurs-Kauf Auto-Login-Token erzeugen -> Mail-Link fuehrt direkt
        // auf die Danke-/Player-Seite (Backup zur DS24-Thank-You-URL).
        $thankYouUrl = null;
        if ($course && !empty($course->slug)) {
            $token = $this->createCourseAccessToken((int)$user->id, (int)$course->id);
            if ($token !== null) {
                $thankYouUrl = $this->buildCourseThankYouUrl($webapp, (string)$course->slug, $token, $webappId, $isMember);
            }
        }

        $this->sendAccessEmail($user, $webapp, $course, $tempPassword, $isNewUser, $webappId, $thankYouUrl, $isMember);
        error_log("[MemberDS24] Zugang: User {$user->id}, Kurs " . ($course->id ?? 'mapping') . ", Webapp {$webappId}" . ($isMember ? ' [MITGLIED]' : ''));
    }

    /**
     * v5.2: Bundle-Kauf ausliefern. Legt (wie enrollMember) den Account an bzw.
     * findet ihn, schaltet dann JEDEN im Bundle enthaltenen Kurs frei
     * (ProductDeliveryService::enrollCourse, idempotent), setzt Community-
     * Membership + Join-Consents und versendet EINE Zugangs-Mail. Der Auto-
     * Login-Token zeigt auf den ERSTEN Kurs des Bundles; die Danke-Seite leitet
     * Bundles ohnehin in die Kursliste ("Meine Kurse"). Fehlertolerant.
     */
    private function enrollBundle(string $email, string $firstName, string $lastName, string $orderId, object $bundle, int $webappId): void
    {
        $webapp = $this->db->queryOne("SELECT tenant_id, subdomain, name FROM webapps WHERE id = ?", [$webappId]);
        if (!$webapp) return;
        $tenantId = (int)$webapp->tenant_id;

        // Kurs-IDs aus dem JSON lesen.
        $courseIds = json_decode((string)($bundle->courses ?? '[]'), true);
        if (!is_array($courseIds)) $courseIds = [];
        $courseIds = array_values(array_filter(array_map('intval', $courseIds), fn($x) => $x > 0));
        if (!$courseIds) { error_log("[MemberDS24] Bundle #{$bundle->id} ohne Kurse — nichts freizuschalten"); return; }

        // Account finden/anlegen (analog enrollMember, Community-Kurs-Verhalten).
        $user = $this->db->queryOne("SELECT * FROM users WHERE email = ? AND tenant_id = ?", [$email, $tenantId]);
        $tempPassword = null;
        $isNewUser = false;

        if (!$user) {
            $isNewUser = true;
            $tempPassword = $this->generatePassword();
            $fullName = trim("{$firstName} {$lastName}") ?: 'Neues Mitglied';
            $userId = $this->db->insert(
                "INSERT INTO users (tenant_id, email, password, name, first_name, last_name, role, access_level, status, signup_source_type, email_verified_at, created_at) VALUES (?, ?, ?, ?, ?, ?, 'member', 'member', 'active', 'digistore24', NOW(), NOW())",
                [$tenantId, $email, password_hash($tempPassword, PASSWORD_ARGON2ID), $fullName, $firstName, $lastName]
            );
            $user = (object)['id' => $userId, 'email' => $email, 'name' => $fullName, 'access_level' => 'member', 'tenant_id' => $tenantId];
            try { DigistoreTrackingService::confirmDelivery($orderId, $webappId); } catch (\Throwable $e) { error_log("[MemberDS24] Delivery-Confirm Fehler: " . $e->getMessage()); }
        } else {
            if (($firstName !== '' || $lastName !== '') && empty($user->first_name) && empty($user->last_name)) {
                $fullName = trim("{$firstName} {$lastName}");
                $this->db->execute(
                    "UPDATE users SET first_name = ?, last_name = ?, name = COALESCE(NULLIF(name, ''), ?) WHERE id = ?",
                    [$firstName, $lastName, $fullName ?: null, $user->id]
                );
            }
        }

        // JEDEN Kurs des Bundles freischalten (idempotent, inkl. Access-Upgrade + Launch-Sequenz).
        $delivery = new ProductDeliveryService();
        foreach ($courseIds as $cid) {
            $delivery->enrollCourse((int)$user->id, (int)$cid, $webappId, 'digistore24', $orderId);
        }

        // Community-Mitgliedschaft + Join-Consents (Bundle = Community-Kurse).
        $this->ensureCommunityMembership((int)$user->id, $webappId);
        $this->logJoinConsents((int)$user->id, $webappId);

        // Auto-Login-Token auf den ERSTEN Kurs (Danke-Seite leitet Bundles in
        // die Kursliste). Fuer die Mail bauen wir einen Kurs-Pseudo-Objekt-Kontext.
        $firstCourse = $this->db->queryOne(
            "SELECT id, title, slug FROM courses WHERE id = ? AND webapp_id = ?",
            [(int)$courseIds[0], $webappId]
        );
        $thankYouUrl = null;
        if ($firstCourse && !empty($firstCourse->slug)) {
            $token = $this->createCourseAccessToken((int)$user->id, (int)$firstCourse->id);
            if ($token !== null) {
                $thankYouUrl = $this->buildCourseThankYouUrl($webapp, (string)$firstCourse->slug, $token, $webappId, false);
            }
        }

        // EINE Zugangs-Mail. courseName = Bundle-Name.
        $mailCourse = (object)['title' => (string)$bundle->name, 'slug' => (string)($bundle->slug ?? '')];
        $this->sendAccessEmail($user, $webapp, $mailCourse, $tempPassword, $isNewUser, $webappId, $thankYouUrl, false);
        error_log("[MemberDS24] Bundle-Zugang: User {$user->id}, Bundle #{$bundle->id} (" . count($courseIds) . " Kurse), Webapp {$webappId}");
    }

    /**
     * v4.2: Erzeugt einen einmaligen Auto-Login-Token (7 Tage) fuer den
     * Kurs-Direkteinstieg ueber CourseThankYouController. Fehlertolerant —
     * ein Token-Problem darf den Enroll-/IPN-Flow niemals abbrechen.
     */
    private function createCourseAccessToken(int $userId, int $courseId): ?string
    {
        if ($userId <= 0 || $courseId <= 0) return null;
        try {
            $token = bin2hex(random_bytes(32));
            $this->db->insert(
                "INSERT INTO course_access_tokens (token, user_id, course_id, expires_at, created_at)
                 VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 7 DAY), NOW())",
                [$token, $userId, $courseId]
            );
            return $token;
        } catch (\Throwable $e) {
            error_log('[MemberDS24] course_access_token Fehler: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * v4.7: Erzeugt einen Passwort-Setzen-/Login-Link (7 Tage) fuer BESTANDS-
     * kunden. Nutzt denselben password_resets-Mechanismus wie
     * AuthController::forgotPassword (Token roh in der URL, sha256-Hash in der
     * DB). So bekommt ein bereits existierender Kaeufer immer einen Weg in
     * seinen Account, auch wenn der Auto-Login-Token abgelaufen/zerschnitten
     * ist — ohne dass ein Klartext-Passwort verschickt wird.
     * Fehlertolerant: gibt bei Problemen null zurueck (Mail nutzt dann Fallback).
     *
     * v5.0: Die frueher hier stehende Zeile
     *   "UPDATE password_resets SET used_at=NOW() WHERE user_id=? AND used_at IS NULL"
     * wurde ENTFERNT. Sie invalidierte bei Mehrfachkaeufen alle vorherigen
     * offenen Token dieses Users -> nur der Link der LETZTEN Zugangs-Mail
     * funktionierte, alle frueheren Mails zeigten "Link ungueltig". Jeder
     * Kurs-Grant erzeugt jetzt sein eigenes, 7 Tage gueltiges Token, ohne die
     * Links anderer Kurs-Mails zu entwerten. Das Token wird beim tatsaechlichen
     * Passwort-Reset ohnehin einzeln auf used_at gesetzt.
     */
    private function createLoginLink(int $userId, int $tenantId, string $host): ?string
    {
        if ($userId <= 0 || $tenantId <= 0 || $host === '') return null;
        try {
            $token = bin2hex(random_bytes(32));
            $hashedToken = hash('sha256', $token);
            // v5.0: KEIN Invalidieren frueherer offener Tokens mehr (siehe Docblock).
            $this->db->insert(
                "INSERT INTO password_resets (user_id, tenant_id, token, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 7 DAY))",
                [$userId, $tenantId, $hashedToken]
            );
            return 'https://' . $host . '/reset-password?token=' . $token;
        } catch (\Throwable $e) {
            error_log('[MemberDS24] createLoginLink Fehler: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * v4.5: Protokolliert die 4 Pflicht-Einwilligungen aus dem /join-Consent-Gate
     * ins consent_log (AGB->tos, Datenschutz->datenschutz, KI->ai_disclosure,
     * Widerruf-Verzicht->withdrawal_waiver). Der erfolgreiche Kauf belegt, dass
     * der Member das Consent-Gate durchlaufen hat (Buy-Button war sonst gesperrt).
     * Idempotent: schreibt pro (user, type, version) nur einen 'accepted'-Eintrag.
     * Vollstaendig fehlertolerant — darf den IPN-Flow nie abbrechen.
     */
    private function logJoinConsents(int $userId, int $webappId): void
    {
        if ($userId <= 0) return;
        $webapp = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = ?", [$webappId]);
        $tenantId = $webapp ? (int)$webapp->tenant_id : null;
        $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null;
        $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? 'DS24-IPN'), 0, 500);

        // [consent_type, version] — Versionen gem. aktueller Rechtsdokumente.
        $consents = [
            ['tos', '3.0'],
            ['datenschutz', '3.0'],
            ['ai_disclosure', '1.0'],
            ['withdrawal_waiver', '2.0'],
        ];

        foreach ($consents as [$type, $version]) {
            try {
                $exists = $this->db->queryOne(
                    "SELECT id FROM consent_log WHERE user_id = ? AND consent_type = ? AND version = ? AND action = 'accepted' LIMIT 1",
                    [$userId, $type, $version]
                );
                if ($exists) continue;
                $this->db->insert(
                    "INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent, created_at) VALUES (?, ?, ?, ?, 'accepted', ?, ?, NOW())",
                    [$userId, $tenantId, $type, $version, $ip, $ua]
                );
            } catch (\Throwable $e) {
                error_log("[MemberDS24] Consent-Log Fehler ({$type}): " . $e->getMessage());
            }
        }
        error_log("[MemberDS24] Join-Consents protokolliert: User {$userId}, Webapp {$webappId}");
    }

    /**
     * v4.3: Baut die Danke-/Auto-Login-URL auf die Tenant-Subdomain
     * (community.glulando.de bzw. Admin-Subdomain) fuer Community-Kurse.
     * v4.6: + $isMember — Mitglieder-Kurse (audience='mitglied') zeigen auf
     *       https://glulando.de/kurs/danke/{slug}?token=... . Der
     *       CourseThankYouController (v2.9) loggt den Kaeufer ein und leitet
     *       Mitglied-Kurse in den /mitglied-Player (statt Community).
     */
    private function buildCourseThankYouUrl(object $webapp, string $slug, string $token, int $webappId, bool $isMember = false): string
    {
        $host = $isMember ? 'glulando.de' : (($webapp->subdomain ?? 'app') . '.glulando.de');
        return "https://{$host}/kurs/danke/" . rawurlencode($slug) . '?token=' . urlencode($token);
    }

    /**
     * v3.4: Community-Member-Anlage nach DS24-Kauf (Lite Pay-First-Flow).
     * v3.8: + ensureCommunityMembership() — Membership-Eintrag wird jetzt
     *       angelegt, damit die Community im Dashboard erscheint.
     * v4.0: Zentrale Member leben im Plattform-Tenant und treten Communities per
     *       Cross-Tenant-Membership bei. Bestehenden Account per Email finden
     *       (Plattform-Tenant bevorzugt, dann Community-Tenant), statt eine
     *       tenant-lokale Dublette anzulegen. Neuanlage im Plattform-Tenant.
     *       Zugangsdaten-Mail nur bei NEU-Anlage; bestehender Account -> nur
     *       Membership (kein Doppel-Account, keine Mail).
     */
    private function enrollCommunityMember(string $email, string $firstName, string $lastName, string $orderId, int $webappId): void
    {
        $webapp = $this->db->queryOne("SELECT tenant_id, subdomain, name FROM webapps WHERE id = ?", [$webappId]);
        if (!$webapp) return;
        $communityTenantId = (int)$webapp->tenant_id;
        $platformTenantId = $this->platformTenantId();

        // v4.0: Account per Email finden — Plattform-Tenant (zentraler Hub) zuerst,
        // sonst Community-Tenant (Alt-/Standalone-Faelle). Verhindert Dubletten.
        $user = $this->db->queryOne(
            "SELECT * FROM users WHERE email = ? AND tenant_id IN (?, ?) ORDER BY (tenant_id = ?) DESC, id ASC LIMIT 1",
            [$email, $platformTenantId, $communityTenantId, $platformTenantId]
        );
        $tempPassword = null;
        $isNewUser = false;

        if (!$user) {
            $isNewUser = true;
            $tempPassword = $this->generatePassword();
            $fullName = trim("{$firstName} {$lastName}") ?: 'Neues Mitglied';

            // v4.0: Neuanlage im Plattform-Tenant -> zentraler Account, erscheint im Hub.
            // v4.8: signup_source_id (bigint) entfernt -> nahm sonst die String-
            // Order-ID auf -> SQLSTATE 1366 -> Insert-Crash.
            $userId = $this->db->insert(
                "INSERT INTO users (tenant_id, email, password, name, first_name, last_name, role, access_level, status, signup_source_type, email_verified_at, created_at) VALUES (?, ?, ?, ?, ?, ?, 'member', 'member', 'active', 'digistore24', NOW(), NOW())",
                [$platformTenantId, $email, password_hash($tempPassword, PASSWORD_ARGON2ID), $fullName, $firstName, $lastName]
            );
            $user = (object)['id' => $userId, 'email' => $email, 'name' => $fullName];

            try { DigistoreTrackingService::confirmDelivery($orderId, $webappId); } catch (\Throwable $e) { error_log("[MemberDS24] Delivery-Confirm Fehler: " . $e->getMessage()); }
        } else {
            // v4.4: Namen nachfuellen falls leer.
            if (($firstName !== '' || $lastName !== '') && empty($user->first_name) && empty($user->last_name)) {
                $fullName = trim("{$firstName} {$lastName}");
                $this->db->execute(
                    "UPDATE users SET first_name = ?, last_name = ?, name = COALESCE(NULLIF(name, ''), ?) WHERE id = ?",
                    [$firstName, $lastName, $fullName ?: null, $user->id]
                );
            }
            $this->db->execute("UPDATE users SET status = 'active' WHERE id = ? AND status != 'active'", [$user->id]);
        }

        $this->ensureCommunityMembership((int)$user->id, $webappId); // v3.8

        // v4.5: Pflicht-Einwilligungen aus dem /join-Consent-Gate protokollieren.
        $this->logJoinConsents((int)$user->id, $webappId);

        // v4.0: Zugangsdaten-Mail nur bei NEU angelegtem Account; bestehender
        // zentraler Account hat bereits Login -> keine Mail, kein Doppel-Account.
        if ($isNewUser) {
            $central = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = 1");
            $loginWebapp = (object)['subdomain' => ($central->subdomain ?? 'community'), 'name' => $webapp->name];
            $this->sendCommunityWelcomeMail($user, $loginWebapp, $tempPassword, true);
        }
        error_log("[MemberDS24] Community-Access: User {$user->id}, Webapp {$webappId}, Order {$orderId}" . ($isNewUser ? ' [NEW@platform]' : ' [LINKED-existing]'));
    }

    /**
     * v3.8: Verknuepft einen BESTEHENDEN, eingeloggten Member mit einer
     * gekauften Community (Cross-Community Paid-Join via custom=cjoin_{uid}).
     * Setzt nur die Membership + reaktiviert ggf. den Account-Status.
     * Versendet bewusst KEINE Zugangsdaten-Mail (User hat bereits ein Konto).
     */
    private function linkExistingMemberToCommunity(int $userId, int $webappId, string $orderId): bool
    {
        $user = $this->db->queryOne("SELECT id FROM users WHERE id = ?", [$userId]);
        if (!$user) return false;

        $this->ensureCommunityMembership((int)$user->id, $webappId);
        // v4.5: Auch beim cjoin-Pfad die Join-Consents protokollieren.
        $this->logJoinConsents((int)$user->id, $webappId);
        $this->db->execute("UPDATE users SET status = 'active' WHERE id = ? AND status != 'active'", [$user->id]);

        try { DigistoreTrackingService::confirmDelivery($orderId, $webappId); } catch (\Throwable $e) {}
        error_log("[MemberDS24] cjoin: User {$userId} mit Webapp {$webappId} verknuepft (Order {$orderId}) — keine Zugangsdaten-Mail");
        return true;
    }

    /**
     * v3.8: Stellt sicher, dass ein user_community_memberships-Eintrag fuer
     * (user, webapp) existiert. Inkrementiert members_count beim Neuanlegen.
     */
    private function ensureCommunityMembership(int $userId, int $webappId): void
    {
        if ($userId <= 0 || $webappId <= 0) return;
        $ex = $this->db->queryOne("SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?", [$userId, $webappId]);
        if ($ex) return;
        $this->db->insert("INSERT INTO user_community_memberships (user_id, webapp_id, role, joined_at) VALUES (?, ?, 'member', NOW())", [$userId, $webappId]);
        $this->db->execute("UPDATE webapps SET members_count = members_count + 1 WHERE id = ?", [$webappId]);
    }

    /**
     * v4.0: Plattform-/Hub-Tenant (zentrale Member-Accounts). Standard = Tenant
     * der Plattform-Community (webapp_id=1). Fallback 1.
     */
    private function platformTenantId(): int
    {
        $row = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = 1");
        return $row ? (int)$row->tenant_id : 1;
    }

    private function handleCreditPurchase(object $pkg, string $email, int $webappId, string $orderId, string $firstName, string $lastName): void
    {
        $webapp = $this->db->queryOne("SELECT tenant_id, subdomain, name FROM webapps WHERE id = ?", [$webappId]);
        if (!$webapp) return;
        $user = $this->db->queryOne("SELECT id, name FROM users WHERE email = ? AND tenant_id = ?", [$email, $webapp->tenant_id]);
        if (!$user) {
            $tempPassword = $this->generatePassword();
            $fullName = trim("{$firstName} {$lastName}") ?: 'Neues Mitglied';
            // v4.8: signup_source_id (bigint) entfernt -> String-Order-ID crashte.
            $userId = $this->db->insert(
                "INSERT INTO users (tenant_id, email, password, name, first_name, last_name, role, access_level, status, signup_source_type, email_verified_at, created_at) VALUES (?, ?, ?, ?, ?, ?, 'member', 'member', 'active', 'digistore24', NOW(), NOW())",
                [$webapp->tenant_id, $email, password_hash($tempPassword, PASSWORD_ARGON2ID), $fullName, $firstName, $lastName]
            );
            try { DigistoreTrackingService::confirmDelivery($orderId, $webappId); } catch (\Throwable $e) {}
            $host = ($webapp->subdomain ?? 'app') . '.glulando.de';
            // v4.9: send() braucht (email, name, subject, html, text) — vorher 3 Args -> Crash.
            $credTxt = "Hallo {$fullName},\n\nwillkommen! Dein Zugang + {$pkg->credits} Credits wurden freigeschaltet.\n\nLogin: https://{$host}/login\nE-Mail: {$email}\nPasswort: {$tempPassword}\n\nBitte aendere dein Passwort nach dem ersten Login.\n\n{$webapp->name}";
            $credHtml = nl2br(htmlspecialchars($credTxt, ENT_QUOTES, 'UTF-8'));
            try { (new MailService())->send((string)$email, $fullName, "Dein Zugang zu {$webapp->name}", $credHtml, $credTxt);
            } catch (\Throwable $e) { error_log("[MemberDS24] Mail-Fehler: " . $e->getMessage()); }
        } else { $userId = $user->id; }
        (new CreditService())->add($userId, $webappId, (int) $pkg->credits, 'purchase', "Digistore24: {$pkg->credits} Credits ({$pkg->name}, Order: {$orderId})");
        error_log("[MemberDS24] Credits: +{$pkg->credits} fuer User {$userId}, Webapp {$webappId}");
    }

    private function handleRefund(array $data, int $webappId): void
    {
        $email = trim($data['email'] ?? ''); $productId = $data['product_id'] ?? '';
        $orderId = $data['order_id'] ?? '';
        $custom = $data['custom'] ?? '';
        if (empty($email)) return;

        if (!empty($orderId)) {
            try {
                (new RefundDisputeService())->disputeAdminProductRefund($orderId, $webappId, $email, $custom, $productId);
            } catch (\Throwable $e) {
                error_log('[MemberDS24] Auto-Dispute Fehler: ' . $e->getMessage());
            }
        }

        if (str_starts_with($custom, 'lp_')) {
            if (LearningPathPaymentHandler::handleDigistorePayment($data, $webappId)) return;
        }

        $creditPkg = $this->db->queryOne("SELECT id, credits, name FROM credit_packages WHERE digistore_product_id = ? AND active = 1 AND (webapp_id = ? OR webapp_id IS NULL) ORDER BY webapp_id DESC LIMIT 1", [$productId, $webappId]);
        $webapp = $this->db->queryOne("SELECT tenant_id, subdomain, name FROM webapps WHERE id = ?", [$webappId]);
        if (!$webapp) return;
        $user = $this->db->queryOne("SELECT id, name, email FROM users WHERE email = ? AND tenant_id = ?", [$email, $webapp->tenant_id]);
        if (!$user) return;
        if ($creditPkg) { (new CreditService())->deduct($user->id, $webappId, (int) $creditPkg->credits, 'refund', "Digistore24 Refund: -{$creditPkg->credits} Credits ({$creditPkg->name})"); return; }

        $accessSettings = $this->db->queryOne(
            "SELECT id FROM webapp_access_settings
             WHERE webapp_id = ? AND member_paid_enabled = 1 AND member_digistore_product_id = ?",
            [$webappId, $productId]
        );
        if ($accessSettings) {
            $this->db->execute("UPDATE users SET status = 'suspended' WHERE id = ?", [$user->id]);
            $this->sendCommunityRefundMail($user, $webapp);
            error_log("[MemberDS24] Community-Access REFUND: User {$user->id} suspended (Webapp {$webappId}, Product {$productId})");
            return;
        }

        if (str_starts_with($custom, 'course_')) {
            $courseId = (int)substr($custom, 7);
            if ($courseId) {
                (new ProductDeliveryService())->revokeCourse((int)$user->id, $courseId, $webappId);
                error_log("[MemberDS24] Refund via custom: Kurs #{$courseId}, User {$user->id}");
                return;
            }
        }

        // v5.2: Refund via order_id widerruft ALLE Kurse dieser Order (ein Bundle
        // erzeugt mehrere course_enrollments mit derselben order_id). Vorher wurde
        // nur der erste Kurs (queryOne) revoked -> bei Bundle-Refund blieben die
        // uebrigen Kurse faelschlich freigeschaltet.
        if (!empty($orderId)) {
            $enrollments = $this->db->query(
                "SELECT course_id FROM course_enrollments WHERE order_id = ? AND user_id = ? AND webapp_id = ? AND source = 'digistore24'",
                [$orderId, $user->id, $webappId]
            );
            if ($enrollments) {
                foreach ($enrollments as $enr) {
                    (new ProductDeliveryService())->revokeCourse((int)$user->id, (int)$enr->course_id, $webappId);
                    error_log("[MemberDS24] Refund via order_id: Kurs #{$enr->course_id}, User {$user->id}");
                }
                return;
            }
        }

        $course = $this->db->queryOne("SELECT id FROM courses WHERE webapp_id = ? AND digistore_product_id = ?", [$webappId, $productId]);
        if ($course) {
            (new ProductDeliveryService())->revokeCourse((int)$user->id, (int)$course->id, $webappId);
            error_log("[MemberDS24] Refund via product_id: Kurs #{$course->id}, User {$user->id}");
            return;
        }

        // v5.2: Refund eines BUNDLE-Produkts (falls order_id-Enrollments schon weg
        // sind / nie geschrieben wurden) -> alle im Bundle gelisteten Kurse widerrufen.
        $bundle = $this->db->queryOne("SELECT courses FROM course_bundles WHERE webapp_id = ? AND digistore_product_id = ?", [$webappId, $productId]);
        if ($bundle) {
            $ids = json_decode((string)($bundle->courses ?? '[]'), true);
            if (is_array($ids)) {
                foreach ($ids as $cid) {
                    $cid = (int)$cid;
                    if ($cid > 0) {
                        (new ProductDeliveryService())->revokeCourse((int)$user->id, $cid, $webappId);
                    }
                }
                error_log("[MemberDS24] Bundle-Refund via product_id: " . count($ids) . " Kurse, User {$user->id}");
            }
        }
    }

    /**
     * v4.3: Login-URL fuer Community-Kurse = {subdomain}.glulando.de/login.
     * v4.6: + $isMember — Mitglieder-Kurse (audience='mitglied') nutzen den
     *       tenant-losen Login glulando.de/mitglied (kein Community-Login).
     * v4.2: $thankYouUrl (Auto-Login-Token) bleibt der primaere CTA-Link;
     *       Login-Daten als Fallback in der Mail.
     * v4.7: BESTANDSKUNDEN (!$isNew) bekommen jetzt zusaetzlich einen
     *       Passwort-Setzen-/Login-Link (7 Tage, password_resets). Damit hat
     *       der Kaeufer immer einen Weg in den Account, auch wenn der
     *       Auto-Login-Token abgelaufen/zerschnitten ist. Kein Klartext-
     *       Passwort fuer bestehende Accounts.
     */
    private function sendAccessEmail(object $user, object $webapp, ?object $course, ?string $tempPassword, bool $isNew, int $webappId = 0, ?string $thankYouUrl = null, bool $isMember = false): void
    {
        $host = ($webapp->subdomain ?? 'app') . '.glulando.de';
        // v4.6: Mitglieder-Kurs -> tenant-loser Login glulando.de/mitglied.
        $loginUrl = $isMember ? 'https://glulando.de/mitglied' : "https://{$host}/login";
        // v4.2: Direkt-Link bevorzugt (Auto-Login in den Kurs).
        $primaryUrl = $thankYouUrl ?: $loginUrl;
        $brandName = $isMember ? 'glulando' : ($webapp->name ?? 'glulando');
        $courseName = $course->title ?? ($webapp->name ?? 'Mitgliederbereich');
        $subject = $isNew ? "Dein Zugang zu: {$courseName}" : "Neuer Kurs freigeschaltet: {$courseName}";

        if ($isNew && $tempPassword) {
            $body = "Hallo {$user->name},\n\nwillkommen! Dein Zugang wurde freigeschaltet.\n\n"
                  . "\u{2192} Direkt zum Kurs: {$primaryUrl}\n\n"
                  . "Falls du dich sp\u{00e4}ter erneut anmelden m\u{00f6}chtest:\n"
                  . "Login: {$loginUrl}\nE-Mail: {$user->email}\nPasswort: {$tempPassword}\n\n"
                  . "Bitte aendere dein Passwort nach dem ersten Login.\n\n{$brandName}";
        } else {
            // v4.7: Bestandskunde -> Passwort-Setzen-/Login-Link erzeugen (7 Tage),
            // damit er auch ohne gueltiges Auto-Login-Token in den Account kommt.
            // Mitglied-Kurse nutzen den zentralen /mitglied-Login als Loginhinweis;
            // der Reset-Link (Community-Host) setzt trotzdem sein Passwort.
            $loginLine = "Login: {$loginUrl}";
            $tenantId = (int)($user->tenant_id ?? 0);
            if ($tenantId <= 0) {
                $tenantId = (int)($webapp->tenant_id ?? 0);
            }
            $resetLink = $this->createLoginLink((int)$user->id, $tenantId, $host);
            if ($resetLink !== null) {
                $loginLine = "Zugang aktivieren / Passwort setzen (7 Tage g\u{00fc}ltig):\n{$resetLink}\n\n"
                           . "Oder direkt anmelden: {$loginUrl}";
            }
            $body = "Hallo {$user->name},\n\ndein Zugang zum Kurs \"{$courseName}\" wurde freigeschaltet!\n\n"
                  . "\u{2192} Direkt zum Kurs: {$primaryUrl}\n\n"
                  . "{$loginLine}\n"
                  . "E-Mail: {$user->email}\n\n{$brandName}";
        }
        // v4.9: send() erwartet (toEmail, toName, subject, htmlBody, textBody).
        // Vorher nur 3 Args -> "Too few arguments" -> Exception -> keine Mail.
        // $body ist Plaintext -> HTML via nl2br(htmlspecialchars), Plaintext als textBody.
        $bodyHtml = nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8'));
        $toName = (string)($user->name ?? '');
        try { (new MailService())->send((string)$user->email, $toName, $subject, $bodyHtml, $body); } catch (\Throwable $e) { error_log("[MemberDS24] Mail-Fehler: " . $e->getMessage()); }
    }

    /**
     * v3.4: Welcome-Mail fuer Community-Member-Access (Lite Pay-First-Flow).
     * v3.6: Fix Parameter-Anzahl (toEmail, toName, subject, htmlBody, textBody).
     */
    private function sendCommunityWelcomeMail(object $user, object $webapp, ?string $tempPassword, bool $isNew): void
    {
        $host = ($webapp->subdomain ?? 'app') . '.glulando.de';
        $name = $webapp->name ?: 'Community';
        $userName = (string)($user->name ?? '');
        $subject = $isNew ? "Willkommen bei {$name}!" : "Dein Zugang zu {$name} wurde reaktiviert";
        $bodyTxt = $isNew && $tempPassword
            ? "Hallo {$userName},\n\nwillkommen in der Community \"{$name}\"!\n\nDein Zugang ist ab sofort aktiv.\n\nLogin: https://{$host}/login\nE-Mail: {$user->email}\nPasswort: {$tempPassword}\n\nBitte aendere dein Passwort nach dem ersten Login.\n\n{$name}"
            : "Hallo {$userName},\n\ndein Zugang zur Community \"{$name}\" wurde reaktiviert.\n\nLogin: https://{$host}/login\n\n{$name}";
        $bodyHtml = nl2br(htmlspecialchars($bodyTxt, ENT_QUOTES, 'UTF-8'));
        try {
            (new MailService())->send((string)$user->email, $userName, $subject, $bodyHtml, $bodyTxt);
        } catch (\Throwable $e) {
            error_log("[MemberDS24] Welcome-Mail-Fehler: " . $e->getMessage());
        }
    }

    /**
     * v3.5: Refund-Bestaetigungsmail an Member.
     * v3.6: Fix Parameter-Anzahl.
     */
    private function sendCommunityRefundMail(object $user, object $webapp): void
    {
        $host = ($webapp->subdomain ?? 'app') . '.glulando.de';
        $name = $webapp->name ?: 'Community';
        $userName = (string)($user->name ?? '');
        $subject = "Dein Zugang zu {$name} wurde beendet";
        $bodyTxt = "Hallo {$userName},\n\n"
              . "wir haben deine R\u{00fc}ckerstattungs-Anfrage zu deiner Mitgliedschaft \"{$name}\" verarbeitet.\n\n"
              . "Dein Zugang wurde entsprechend deaktiviert. Schade, dass es nicht gepasst hat.\n\n"
              . "Falls du dich sp\u{00e4}ter nochmal anders entscheidest, kannst du jederzeit erneut beitreten:\n"
              . "https://{$host}/join\n\n"
              . "Dein Konto bleibt erhalten — bei einem erneuten Kauf wird der Zugang automatisch wieder aktiviert.\n\n"
              . "Bei Fragen melde dich gerne.\n\n"
              . "Viele Gr\u{00fc}sse,\n"
              . "{$name}";
        $bodyHtml = nl2br(htmlspecialchars($bodyTxt, ENT_QUOTES, 'UTF-8'));
        try {
            (new MailService())->send((string)$user->email, $userName, $subject, $bodyHtml, $bodyTxt);
        } catch (\Throwable $e) {
            error_log("[MemberDS24] Refund-Mail-Fehler: " . $e->getMessage());
        }
    }

    private function verifyIpn(array $data, int $webappId): bool
    {
        $ipnPassword = '';
        try {
            $row = $this->db->queryOne("SELECT digistore_ipn_password FROM webapp_api_configs WHERE webapp_id = ?", [$webappId]);
            if ($row && !empty($row->digistore_ipn_password)) {
                $decrypted = EncryptionService::getInstance()->decryptSafe($row->digistore_ipn_password);
                if (!empty($decrypted)) $ipnPassword = $decrypted;
            }
        } catch (\Throwable $e) { error_log("[MemberDS24] IPN-Lookup Fehler: " . $e->getMessage()); }

        if (empty($ipnPassword)) $ipnPassword = getenv('DIGISTORE_IPN_PASSWORD') ?: '';

        if (empty($ipnPassword)) {
            error_log("[MemberDS24] WARN: Keine IPN-Passphrase konfiguriert (webapp_id={$webappId}).");
            return true;
        }

        $shaSign = $data['sha_sign'] ?? '';
        unset($data['sha_sign']);
        ksort($data);
        $signString = '';
        foreach ($data as $key => $value) {
            if ($value !== '') $signString .= strtoupper($key) . '=' . $value . $ipnPassword;
        }
        return hash_equals(strtoupper(sha1($signString)), strtoupper($shaSign));
    }

    private function generatePassword(): string { $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789'; $pw = ''; for ($i = 0; $i < 10; $i++) $pw .= $chars[random_int(0, strlen($chars) - 1)]; return $pw; }
}
