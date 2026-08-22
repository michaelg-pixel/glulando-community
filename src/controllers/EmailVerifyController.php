<?php
/**
 * glulando.de — Email Verify Controller v2.2
 * v2.2 22.08.2026: + ZIEL-SPACE. Wer ueber einen externen Kanal
 *        (YouTube-Video, Newsletter) mit einem konkreten Versprechen kommt
 *        — "die Aufloesung liegt im Space X" — landete nach der
 *        Bestaetigung im allgemeinen Feed. Der Weg /dashboard?openSpace={id}
 *        traegt das Ziel im localStorage und geht verloren, sobald der
 *        Mail-Link in einem anderen Browser-Kontext geoeffnet wird
 *        (Gmail-/Instagram-Webview). Deshalb wird die Absicht jetzt beim
 *        Anfordern serverseitig vermerkt (MagicLinkController v1.5,
 *        users.signup_open_space) und hier EINMALIG verbraucht.
 *        Reihenfolge bewusst zuletzt: gekaufter Plugin-Kurs, Geschenk und
 *        die Verwaltungsebene von Admin/Superadmin haben allesamt Vorrang —
 *        der Ziel-Space greift nur dort, wo sonst das Mitglieder-Dashboard
 *        stuende. Fail-silent, ohne Vormerkung bleibt alles wie bisher.
 * v2.1.1 18.08.2026: FIX zu v2.1. Der Geschenk-Typ "preview" wurde auf
 *        /courses/{slug}/learn geleitet — den Player fuer VOLLZUGANG. Ein
 *        Enrollment mit scope='preview' besteht dessen Zugriffspruefung
 *        nicht, die SPA warf den Gast sofort wieder ins Dashboard ("Kurs
 *        blitzt auf, dann Feed", belegt an User #362).
 *        Die Vorschau-Erfahrung liegt auf der KURSSEITE /courses/{slug}:
 *        member-course-preview-lessons-patch.js rendert dort das komplette
 *        Curriculum, macht die als "Kostenlose Vorschau" markierten
 *        Lektionen abspielbar und laesst den Rest mit Schloss stehen —
 *        inklusive Kauf-CTA. Genau dorthin gehoert der Geworbene.
 *        Vollzugang (Typ "course") bleibt unveraendert beim Player.
 * v2.1 18.08.2026: + GESCHENK-REDIRECT. Der Geworbene klickt auf ein
 *        konkretes Versprechen ("Einblick in den Kurs X"), bestaetigt seine
 *        Mail — und landete im Community-Feed, wo von diesem Kurs nichts zu
 *        sehen ist. Grund: redirect_to entstand ausschliesslich aus
 *        resolvePluginCourseRedirect() (WP-Plugin-Lizenzen, v1.3). Das
 *        Willkommensgeschenk kam erst in v2.0 dazu und war beim Redirect
 *        nie beruecksichtigt. Der staerkste Moment des Referral-Funnels
 *        verpuffte damit genau an der Stelle, an der das Versprechen
 *        eingeloest wird.
 *        Reihenfolge bewusst: gekaufter Plugin-Kurs schlaegt Geschenk,
 *        Geschenk schlaegt Rollen-Ziel. Aufloesung ueber
 *        ReferralGiftService::resolve() — also gegen den Admin-Pool UND die
 *        webapp geprueft, kein Vertrauen in gespeicherte Refs.
 *        Fail-silent: der Login darf nie scheitern, weil das Ziel hakt.
 * v2.0 15.08.2026: + Willkommensgeschenk. Direkt NACH trackReferral() (dort
 *        wird referred_by_affiliate_id gesetzt) vergibt
 *        ReferralGiftGrantService::grantOnVerify() das vom Admin freigegebene
 *        Geschenk an den Geworbenen — Kurs-Enrollment + In-App-Benachrichtigung.
 *        Bewusst hier und nicht bei der Registrierung: ein Kurs-Zugang hat
 *        echten Wert, vor bestaetigter E-Mail waere das ein Wegwerf-Account-
 *        Vektor. Idempotent (users.welcome_gift_granted_at) und fail-silent —
 *        der Login darf nie scheitern, weil das Geschenk hakt.
 * v1.9 08.08.2026: SUPERADMIN-REDIRECT (analog MagicLinkController v1.3).
 *        v1.8 schickte admin UND superadmin pauschal nach /admin/home. Der
 *        Superadmin gehoert aber auf die Plattform-Ebene (/superadmin), nicht
 *        ins Admin-Dashboard einer einzelnen Community.
 * v1.8 08.08.2026: + Rollen-Redirect (analog MagicLinkController v1.2).
 *        Bisher lieferte dieser Pfad fuer JEDEN frisch verifizierten Account
 *        redirect_to = null -> Member-Dashboard. Ein Admin/Coach, dessen
 *        Account noch nie double-opt-in-bestaetigt war, landete damit nach
 *        dem Klick auf den Bestaetigungslink im Community-Feed statt im
 *        Admin-Dashboard — auf Mobile gibt es von dort keinen Weg zurueck.
 *        Der Plugin-Kurs-Redirect (v1.3) behaelt Vorrang: den Kurs hat der
 *        Nutzer konkret gekauft, das schlaegt das Dashboard.
 * v1.7 26.06.2026: + last_login_at wird beim DOI-Auto-Login gesetzt. Bisher
 *        schrieb WEDER confirmToken() NOCH dieser Controller last_login_at,
 *        wodurch alle per DOI eingeloggten Member faelschlich als "nie
 *        eingeloggt" in der Statistik erschienen (last_login_at = NULL trotz
 *        aktivem Login). Verfaelschte die Aktivitaets-Auswertung massiv.
 *        Additiv + fail-silent.
 * v1.6 13.06.2026: Welcome-DM-Trigger ENTFERNT. Der erste Gruss laeuft jetzt
 *        ueber das Member-Welcome-Popup (MemberWelcomePopupController +
 *        member-welcome-popup.js), das beim ersten Login ein Begruessungsvideo
 *        zeigt und per CTA in den Feed leitet. Die DM war im Lite-UI nicht
 *        erreichbar. Onboarding-Mails (Tag 1/3/7/14) + 48h-Reaktivierung
 *        (Push/Mail) bleiben UNVERAENDERT — die laufen im Cron, nicht hier.
 *        Autoresponder-Lead-Push laeuft zentral in DoubleOptinService::
 *        confirmToken() (nur mit marketing_email-Consent), NICHT hier — sonst
 *        Doppel-Push.
 * v1.5 13.06.2026: + Welcome-DM. (entfernt in v1.6)
 * v1.4 12.06.2026: + Auto-Enrollment beim Verify. Bevor redirect_to ermittelt
 *        wird, legt der Controller fuer JEDE aktive WP-Plugin-Lizenz des
 *        frisch verifizierten Users (Plugin mit linked_course_id) ein
 *        course_enrollment an — ueber die geteilte, idempotente Methode
 *        WpPluginLicenseService::enrollLinkedCourse(). Behebt den Bug, dass
 *        der DOI-Kaeufer zwar in den Player geleitet wurde, dort aber 403
 *        bekam (kein Enrollment). Fail-silent.
 * v1.3 12.06.2026: + redirect_to. Wenn der frisch verifizierte Member eine
 *        aktive WP-Plugin-Lizenz mit einem verknuepften, publizierten Kurs
 *        besitzt, liefert verify-email ein redirect_to = /courses/{slug}/learn
 *        zurueck. Die standalone Verify-Seite leitet dann direkt in den
 *        Video-Player statt aufs Dashboard. Matching ueber user_id ODER
 *        customer_email (DOI-Flow: Account entsteht erst nach Kauf).
 *        Fail-silent: ohne Treffer bleibt redirect_to null -> Dashboard.
 * v1.2 23.05.2026: + SEO-Lead Conversion-Tracking. Wenn die verifizierte
 *        E-Mail einem offenen seo_leads-Eintrag entspricht, wird
 *        converted_to_user_id gesetzt (rein statistisch, fail-silent,
 *        keine rechtliche Funktion). Schliesst die Funnel-Bruecke
 *        Ratgeber-Lead -> bewusster /register-Consent -> Member.
 * v1.1: + Mailjet Contact-List Sync nach erfolgreichem Double-Opt-in
 *        (Member landet automatisch in Liste "Glulando" / ID 10583213)
 *
 * Endpoints:
 *  - POST /api/v1/auth/verify-email         -> Token einloesen + Login
 *  - POST /api/v1/auth/resend-verification  -> Neuen Token senden (rate-limited)
 *  - GET  /api/v1/auth/verify-status        -> Token-Status (gueltig/abgelaufen/schon eingeloest)
 *
 * HTML-Render der Verify-Seite laeuft ueber die Haupt-app.php (SPA-Route),
 * dieser Controller liefert nur JSON fuer den Fetch-Call von der Seite.
 */

namespace Glulando\Controllers;

use Glulando\Core\Auth;
use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\DoubleOptinService;
use Glulando\Services\MailjetContactService;
use Glulando\Services\ReferralFraudService;
use Glulando\Services\ReferralGiftGrantService;
use Glulando\Services\ReferralGiftService;
use Glulando\Services\SignupSpaceRedirectService;
use Glulando\Services\WpPluginLicenseService;
use Glulando\Helpers\AuthCookieHelper;

class EmailVerifyController
{
    private Auth $auth;
    private Database $db;
    private DoubleOptinService $optin;

    public function __construct()
    {
        $this->auth = new Auth();
        $this->db = Database::getInstance();
        $this->optin = new DoubleOptinService();
    }

    /**
     * POST /api/v1/auth/verify-email
     * Body: { "token": "..." }
     * Bei Erfolg: User wird aktiviert + direkt eingeloggt (access+refresh token).
     */
    public function verify(array $params = []): void
    {
        $input = $this->getJsonInput();
        $token = trim($input['token'] ?? '');
        if (strlen($token) < 32) {
            Response::error('Ung&#xFC;ltiger Best&#xE4;tigungslink.', 400);
        }

        $user = $this->optin->confirmToken($token);
        if (!$user) {
            Response::error('Dieser Best&#xE4;tigungslink ist ung&#xFC;ltig oder abgelaufen. Bitte fordere einen neuen an.', 410);
        }

        // Referral-Tracking nachholen (erst nach Verifikation, damit kein Fraud)
        $this->trackReferral((int)$user->id, (int)($user->signup_webapp_id ?? 0));

        // v2.0: Willkommensgeschenk des Werbers einloesen. MUSS nach
        // trackReferral() laufen — dort wird referred_by_affiliate_id gesetzt.
        // Idempotent + fail-silent.
        try {
            ReferralGiftGrantService::grantOnVerify((int)$user->id);
        } catch (\Throwable $e) {
            error_log('[EmailVerify] welcome gift failed u#' . (int)$user->id . ': ' . $e->getMessage());
        }

        // Auto-Login: Access + Refresh Token
        $fullUser = $this->auth->getUserById((int)$user->id);
        if (!$fullUser) {
            Response::success(['verified' => true, 'auto_login' => false], 'Email best&#xE4;tigt. Bitte logge dich ein.');
        }

        // v1.1: Mailjet Contact-List Sync — nach erfolgreicher Verifikation (DSGVO-konform).
        // Fail-silent: Login geht durch, auch wenn Mailjet-Call fehlschlaegt.
        try {
            $mjc = new MailjetContactService();
            if ($mjc->isConfigured()) {
                $mjc->addToList(
                    (string)$fullUser->email,
                    (string)($fullUser->first_name ?? ''),
                    (string)($fullUser->last_name ?? '')
                );
            }
        } catch (\Throwable $e) {
            error_log('[EmailVerify] Mailjet contact-list sync failed u#' . $fullUser->id . ': ' . $e->getMessage());
        }

        // Hinweis: Der externe Autoresponder-Push (Quentn/KlickTipp/Brevo/...)
        // laeuft zentral in DoubleOptinService::confirmToken() und nur mit
        // dokumentierter marketing_email-Einwilligung. Hier NICHT erneut
        // ausloesen -> sonst Doppel-Eintrag im Autoresponder.

        // v1.2: SEO-Lead Conversion-Tracking — rein statistisch, fail-silent.
        // Verknuepft einen offenen Ratgeber-Lead mit dem jetzt verifizierten
        // Member. Keine rechtliche Funktion (Consent kam ueber /register).
        $this->trackSeoLeadConversion((string)$fullUser->email, (int)$fullUser->id);

        // v1.4: Auto-Enrollment fuer alle aktiven Plugin-Lizenzen dieses Users,
        // deren Plugin auf einen publizierten Kurs verweist. MUSS vor dem
        // Redirect-Lookup laufen, damit der Player-Zugriff nicht 403 gibt.
        $this->enrollPluginCourses((int)$fullUser->id, (string)$fullUser->email);

        // Hinweis (v1.6): Der erste Gruss an den Kaeufer laeuft NICHT mehr hier
        // (Welcome-DM entfernt), sondern ueber das Member-Welcome-Popup beim
        // ersten Login. Onboarding-Mails + 48h-Reaktivierung laufen im Cron.

        $accessToken = $this->auth->createAccessToken($fullUser);
        $refreshToken = $this->auth->createRefreshToken((int)$fullUser->id);
        AuthCookieHelper::setRefreshCookie($refreshToken);

        // v1.7: last_login_at beim DOI-Auto-Login setzen. Wurde bisher NIE
        // geschrieben -> DOI-Member erschienen faelschlich als "nie eingeloggt".
        // Additiv + fail-silent: der Login darf hieran nie scheitern.
        try {
            $this->db->execute("UPDATE users SET last_login_at = NOW() WHERE id = ?", [(int)$fullUser->id]);
        } catch (\Throwable $e) {
            error_log('[EmailVerify] last_login_at update failed u#' . $fullUser->id . ': ' . $e->getMessage());
        }

        $credits = $this->db->queryOne(
            "SELECT balance FROM user_credits WHERE user_id = ? AND webapp_id = ?",
            [$fullUser->id, $user->signup_webapp_id ?? 0]
        );

        // v1.3: Auto-Weiterleitung in den verknuepften Plugin-Kurs (Player).
        $redirectTo = $this->resolvePluginCourseRedirect(
            (int)$fullUser->id,
            (string)$fullUser->email
        );

        // v2.1: Kein gekaufter Plugin-Kurs -> Willkommensgeschenk als Ziel.
        // Der Geworbene ist genau wegen dieses Versprechens hier.
        if ($redirectTo === null) {
            $redirectTo = $this->resolveGiftRedirect(
                (int)$fullUser->id,
                (int)($user->signup_webapp_id ?? 0)
            );
        }

        // v1.8/v1.9: Kein Kurs-Ziel + Admin-Rolle -> passende Verwaltungsebene
        // statt Member-Feed. Reihenfolge ist Absicht: ein konkret gekaufter
        // Plugin-Kurs schlaegt das Dashboard.
        $roleTarget = match ((string)($fullUser->role ?? '')) {
            'superadmin' => '/superadmin',
            'admin'      => '/admin/home',
            default      => null,
        };
        if ($redirectTo === null && $roleTarget !== null) {
            $redirectTo = $roleTarget;
        }

        // v2.2: Zuletzt der beim Anfordern vorgemerkte Ziel-Space. Greift nur
        // dort, wo sonst das Mitglieder-Dashboard stuende — Kurs, Geschenk und
        // Verwaltungsebene behalten Vorrang. Fail-silent im Service.
        if ($redirectTo === null) {
            $redirectTo = SignupSpaceRedirectService::consume((int)$fullUser->id);
        }

        Response::success([
            'verified'      => true,
            'auto_login'    => true,
            'user'          => $this->sanitizeUser($fullUser),
            'access_token'  => $accessToken,
            'refresh_token' => $refreshToken,
            'credits'       => (int)($credits->balance ?? 10),
            'redirect_to'   => $redirectTo, // null => Dashboard (Standard)
            // v1.8: Das Push-Gate ist ein Member-Onboarding-Schritt und hat in
            // den Verwaltungsansichten nichts zu suchen.
            'show_push_gate' => $roleTarget === null,
        ], 'Email best&#xE4;tigt. Willkommen!');
    }

    /**
     * POST /api/v1/auth/resend-verification
     * Body: { "email": "..." }
     * Idempotent: gibt immer generische Success-Message zurueck (Email-Enumeration vermeiden).
     */
    public function resend(array $params = []): void
    {
        $input = $this->getJsonInput();
        $email = strtolower(trim($input['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::error('Bitte gib eine g&#xFC;ltige Email-Adresse an.', 422);
        }

        $host = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        $webapp = $this->auth->resolveTenant($host);
        if (!$webapp) {
            // Generische Antwort statt 404 — schuetzt vor Subdomain-Enumeration
            Response::success(null, 'Falls ein Konto existiert, wurde eine neue Best&#xE4;tigung gesendet.');
        }

        $result = $this->optin->resend($email, (int)$webapp->tenant_id, (int)$webapp->id);

        if (($result['reason'] ?? '') === 'rate_limit') {
            Response::error(
                'Zu viele Anfragen. Bitte versuche es in einer Stunde erneut.',
                429,
                ['retry_after' => $result['retry_after'] ?? 3600]
            );
        }

        // Bei not_found / already_verified: generische Success (Email-Enumeration-Schutz)
        Response::success(
            null,
            'Falls ein Konto mit dieser Email existiert und noch nicht best&#xE4;tigt ist, haben wir eine neue Best&#xE4;tigungs-Email gesendet.'
        );
    }

    /**
     * GET /api/v1/auth/verify-status?token=...
     * Fuer das Verify-Page UI — zeigt vorab ob Token noch gueltig ist,
     * ohne ihn einzuloesen (User muss Button klicken).
     */
    public function status(array $params = []): void
    {
        $token = trim($_GET['token'] ?? '');
        if (strlen($token) < 32) {
            Response::success(['state' => 'invalid']);
        }

        $user = $this->db->queryOne(
            "SELECT id, email, email_verified_at, email_verification_sent_at
             FROM users WHERE email_verification_token = ?",
            [$token]
        );

        if (!$user) {
            // Token nicht gefunden — koennte schon eingeloest sein, Token wird nach confirm() auf NULL gesetzt.
            Response::success(['state' => 'invalid']);
        }

        if ($user->email_verified_at) {
            Response::success(['state' => 'already_verified']);
        }

        if ($user->email_verification_sent_at) {
            $sentAt = strtotime($user->email_verification_sent_at);
            $ageHours = $sentAt ? (time() - $sentAt) / 3600 : 999;
            if ($ageHours > DoubleOptinService::TOKEN_TTL_HOURS) {
                Response::success([
                    'state' => 'expired',
                    'email' => $user->email,
                ]);
            }
        }

        Response::success([
            'state' => 'valid',
            'email' => $user->email,
        ]);
    }

    // ═══ PRIVATE ═══

    /**
     * v2.1 / v2.1.1: Zielpfad des Willkommensgeschenks.
     *
     * Der Ref wird NICHT blind aus users.welcome_gift_ref uebernommen, sondern
     * ueber ReferralGiftService::resolve() gegen webapp UND Veroeffentlichungs-
     * status geprueft — ein zwischenzeitlich depublizierter Kurs fuehrte sonst
     * in eine 404 statt ins Dashboard.
     *
     * Voraussetzung ist ein tatsaechlich vergebenes Geschenk
     * (welcome_gift_granted_at gesetzt).
     *
     * ZIEL JE TYP (v2.1.1):
     *   preview -> /courses/{slug}      Kursseite mit Curriculum: Gratis-
     *                                   Lektionen abspielbar, Rest gesperrt,
     *                                   Kauf-CTA sichtbar. Der Player wuerde
     *                                   ein preview-Enrollment abweisen.
     *   course  -> /courses/{slug}/learn  Vollzugang, direkt in den Player.
     *   pdf     -> /resources/{id}
     *
     * Rueckgabe ist immer ein relativer In-App-Pfad, nie eine externe URL.
     */
    private function resolveGiftRedirect(int $userId, int $webappId): ?string
    {
        if ($userId <= 0) return null;

        try {
            $row = $this->db->queryOne(
                "SELECT welcome_gift_ref, welcome_gift_granted_at, signup_webapp_id
                   FROM users WHERE id = ? LIMIT 1",
                [$userId]
            );
            if (!$row || empty($row->welcome_gift_ref) || empty($row->welcome_gift_granted_at)) {
                return null;
            }

            $wid = $webappId > 0 ? $webappId : (int)($row->signup_webapp_id ?? 0);
            if ($wid <= 0) return null;

            $gift = ReferralGiftService::resolve($wid, (string)$row->welcome_gift_ref);
            if (!$gift || empty($gift['id'])) return null;

            $type = (string)($gift['type'] ?? '');

            // PDF-Geschenk: oeffentliche Ressourcen-Seite.
            if ($type === 'pdf') {
                return '/resources/' . (int)$gift['id'];
            }

            $c = $this->db->queryOne(
                "SELECT slug FROM courses
                  WHERE id = ? AND webapp_id = ? AND status = 'published'
                  LIMIT 1",
                [(int)$gift['id'], $wid]
            );
            $slug = (string)($c->slug ?? '');
            if ($slug === '' || !preg_match('/^[a-z0-9][a-z0-9\-]{0,199}$/i', $slug)) {
                return null;
            }

            // v2.1.1: preview endet auf der Kursseite, nicht im Player.
            return ($type === 'preview')
                ? '/courses/' . rawurlencode($slug)
                : '/courses/' . rawurlencode($slug) . '/learn';

        } catch (\Throwable $e) {
            error_log('[EmailVerify] gift redirect failed u#' . $userId . ': ' . $e->getMessage());
            return null;
        }
    }

    /**
     * v1.4: Holt fuer alle aktiven WP-Plugin-Lizenzen des Users (Matching ueber
     * user_id ODER customer_email) ein course_enrollment des verknuepften
     * Kurses nach. Nutzt die geteilte, idempotente Methode aus
     * WpPluginLicenseService. Fail-silent: Verify-Login darf nie scheitern,
     * nur weil das Enrollment hakt.
     *
     * Im DOI-Flow traegt die Lizenz oft nur die customer_email (User-Account
     * entsteht erst jetzt). Daher wird die Lizenz hier zugleich an die user_id
     * gebunden, damit kuenftige Checks (Kursliste, Player) sauber matchen.
     */
    private function enrollPluginCourses(int $userId, string $email): void
    {
        $email = strtolower(trim($email));
        if ($userId <= 0) return;

        try {
            // Offene Lizenzen ohne user_id an diesen Account binden (DOI-Flow).
            if ($email !== '') {
                $this->db->execute(
                    "UPDATE wp_plugin_licenses
                        SET user_id = ?
                      WHERE customer_email = ? AND user_id IS NULL",
                    [$userId, $email]
                );
            }

            $rows = $this->db->query(
                "SELECT DISTINCT p.id AS plugin_id
                   FROM wp_plugin_licenses l
                   JOIN wp_plugins p ON p.id = l.plugin_id
                  WHERE (l.user_id = ? OR (? <> '' AND l.customer_email = ?))
                    AND l.status = 'active'
                    AND (l.expires_at IS NULL OR l.expires_at >= NOW())
                    AND p.linked_course_id IS NOT NULL",
                [$userId, $email, $email]
            );
            if (empty($rows)) return;

            $svc = new WpPluginLicenseService();
            foreach ($rows as $r) {
                try { $svc->enrollLinkedCourse((int)$r->plugin_id, $userId); }
                catch (\Throwable $e) {
                    error_log('[EmailVerify] enrollLinkedCourse failed plugin#' . (int)$r->plugin_id . ' u#' . $userId . ': ' . $e->getMessage());
                }
            }
        } catch (\Throwable $e) {
            error_log('[EmailVerify] plugin-course auto-enroll failed u#' . $userId . ': ' . $e->getMessage());
        }
    }

    /**
     * v1.3: Liefert den Player-Pfad des verknuepften Plugin-Kurses, wenn der
     * Member eine aktive WP-Plugin-Lizenz hat, deren Plugin auf einen
     * publizierten Kurs verweist. Sonst null (-> Dashboard).
     *
     * Matching: user_id ODER customer_email (DOI: Account entsteht oft erst
     * nach dem Kauf, Lizenz traegt dann nur die Email).
     *
     * Rueckgabe ist ein relativer In-App-Pfad (/courses/{slug}/learn),
     * NIE eine externe URL -> kein Open-Redirect-Risiko.
     */
    private function resolvePluginCourseRedirect(int $userId, string $email): ?string
    {
        $email = strtolower(trim($email));
        if ($userId <= 0 && $email === '') return null;

        try {
            $row = $this->db->queryOne(
                "SELECT c.slug AS course_slug
                   FROM wp_plugin_licenses l
                   JOIN wp_plugins p ON p.id = l.plugin_id
                   JOIN courses c ON c.id = p.linked_course_id
                  WHERE (l.user_id = ? OR (? <> '' AND l.customer_email = ?))
                    AND l.status = 'active'
                    AND (l.expires_at IS NULL OR l.expires_at >= NOW())
                    AND p.linked_course_id IS NOT NULL
                    AND c.status = 'published'
                    AND c.slug IS NOT NULL AND c.slug <> ''
                  ORDER BY l.id DESC
                  LIMIT 1",
                [$userId, $email, $email]
            );
        } catch (\Throwable $e) {
            error_log('[EmailVerify] plugin-course redirect lookup failed u#' . $userId . ': ' . $e->getMessage());
            return null;
        }

        if (!$row || empty($row->course_slug)) return null;

        // Slug defensiv saeubern (nur erlaubte URL-Slug-Zeichen).
        $slug = (string)$row->course_slug;
        if (!preg_match('/^[a-z0-9][a-z0-9\-]{0,199}$/i', $slug)) return null;

        return '/courses/' . rawurlencode($slug) . '/learn';
    }

    /**
     * v1.2: Setzt converted_to_user_id im passenden offenen Lead.
     * Nur statistisch — keine Datenverarbeitung ueber das hinaus, was
     * der Member ueber /register bereits bewusst eingewilligt hat.
     */
    private function trackSeoLeadConversion(string $email, int $userId): void
    {
        if ($email === '' || $userId <= 0) return;
        try {
            $this->db->execute(
                "UPDATE seo_leads SET converted_to_user_id = ?
                 WHERE email = ? AND converted_to_user_id IS NULL",
                [$userId, strtolower($email)]
            );
        } catch (\Throwable $e) {
            error_log('[EmailVerify] SEO-Lead conversion tracking failed u#' . $userId . ': ' . $e->getMessage());
        }
    }

    private function trackReferral(int $userId, int $webappId): void
    {
        $promoCode = $_COOKIE['gl_ref'] ?? null;
        if (!$promoCode) return;

        try {
            $affiliate = $this->db->query(
                "SELECT id, webapp_id FROM affiliates WHERE promo_code = ? AND status = 'active'",
                [$promoCode]
            );
            if (empty($affiliate)) return;

            $affiliateId = (int)$affiliate[0]->id;
            $affWebappId = $affiliate[0]->webapp_id ? (int)$affiliate[0]->webapp_id : $webappId;
            $ip = $_SERVER['REMOTE_ADDR'] ?? '';

            $this->db->execute(
                "UPDATE users SET referred_by_affiliate_id = ? WHERE id = ? AND referred_by_affiliate_id IS NULL",
                [$affiliateId, $userId]
            );
            setcookie('gl_ref', '', time() - 3600, '/', '.glulando.de', true, true);

            if ($affWebappId) {
                try {
                    $fraudService = new ReferralFraudService();
                    $fraudService->processJoinReferral($userId, $affiliateId, $affWebappId);
                } catch (\Throwable $e) {
                    error_log('[EmailVerify] Fraud check failed: ' . $e->getMessage());
                }
            }
        } catch (\Throwable $e) {
            error_log("[EmailVerify] Referral tracking failed u#{$userId}: " . $e->getMessage());
        }
    }

    private function getJsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }

    private function sanitizeUser(object $user): array
    {
        return [
            'id'           => $user->id,
            'name'         => $user->name,
            'first_name'   => $user->first_name ?? null,
            'last_name'    => $user->last_name ?? null,
            'email'        => $user->email,
            'role'         => $user->role,
            'access_level' => $user->access_level,
            'status'       => $user->status ?? 'active',
            'avatar_url'   => $user->avatar_url ?? null,
            'dark_mode'    => (bool)($user->dark_mode ?? false),
            'created_at'   => $user->created_at,
        ];
    }
}
