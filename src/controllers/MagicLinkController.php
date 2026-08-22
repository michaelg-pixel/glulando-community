<?php
/**
 * glulando.de — Magic Link Controller v1.5
 * v1.5 22.08.2026: + ZIEL-SPACE. Ein Besucher, der ueber einen externen
 *       Kanal (YouTube-Video, Newsletter) mit einem konkreten Versprechen
 *       kommt ("die Aufloesung liegt im Space X"), landete nach der
 *       Anmeldung pauschal im Feed. Der bestehende Weg
 *       /dashboard?openSpace={id} traegt das Ziel im localStorage
 *       (member-open-space-login-restore-patch.js) und geht deshalb
 *       verloren, sobald der Mail-Link in einem anderen Browser-Kontext
 *       geoeffnet wird (Gmail-/Instagram-Webview) — dieselbe Ursache wie
 *       beim Referral-Bug in v1.1.
 *       Jetzt wird die Absicht serverseitig am User vermerkt
 *       (SignupSpaceRedirectService -> users.signup_open_space) und beim
 *       Einloesen EINMALIG verbraucht.
 *       Bewusst eng gefasst:
 *         - nur eine Ganzzahl, nie ein Pfad aus der URL -> kein
 *           Open-Redirect,
 *         - nur wenn der Space in DIESER webapp existiert und aktiv ist,
 *         - nur wenn das Rollenziel ohnehin /dashboard waere; Admin und
 *           Superadmin behalten ihre Verwaltungsebene,
 *         - fail-silent: die Anmeldung darf hieran nie scheitern.
 *       Ohne den Parameter aendert sich das Verhalten in keinem Punkt.
 * v1.4.1 18.08.2026: FIX zu v1.4. mailFailReason() erzeugte eine FRISCHE
 *       MailService-Instanz und fragte deren getLastError() ab — die kennt
 *       den Fehler des vorangegangenen Versands aber nicht (Fehler wird pro
 *       Instanz gehalten). Im Log waere damit immer nur "unbekannt" gelandet,
 *       also genau die Blindstelle, die v1.4 beseitigen sollte. Jetzt kommt
 *       der Grund aus der Instanz, die tatsaechlich gesendet hat
 *       (DoubleOptinService::lastMailError, v1.8). Fall B nutzt zusaetzlich
 *       das neue 'detail'-Feld aus resend().
 * v1.4 18.08.2026: SENDE-ERGEBNIS AUSWERTEN. Fall C (Neuanlage) verwarf den
 *       Rueckgabewert von DoubleOptinService::sendVerificationEmail() — der
 *       Nutzer bekam IMMER "dein Link ist unterwegs", selbst wenn Mailjet die
 *       Nachricht abgelehnt hat. Im Log stand nichts, in der DB nur ein
 *       audit_log-Eintrag 'email_verification_sent', der einen Versand
 *       behauptete, den es womoeglich nie gab. Genau diese Blindstelle hat am
 *       18.08. die Suche nach dem ausgebliebenen Empfehlungs-Opt-in unnoetig
 *       verlaengert (User 319/320 ueber /ref/{code} angelegt).
 *       Jetzt:
 *         - Ergebnis wird geprueft; bei false landet der Klartext-Grund aus
 *           MailService v3.1 im Log, inkl. User-ID und Adresse.
 *         - audit_log schreibt bei Fehlschlag 'email_verification_failed'
 *           statt '...sent'. Sonst luegt die Historie.
 *         - Ein Eintrag in mail_rate_limits (action 'magic_signup') schliesst
 *           die Luecke, dass dieser Pfad — anders als AuthController::register
 *           — bisher GAR NICHTS protokolliert hat. Damit greift der
 *           Missbrauchs-Zaehler auch hier und die Herkunft eines Kontos
 *           bleibt nachvollziehbar.
 *       Bewusst NICHT geaendert: die Antwort an den Client bleibt generisch
 *       (Account-Enumeration), nur das interne Feld mail_sent kommt dazu.
 *       Es wird NICHT blockierend geprueft (checkRegister) — das waere eine
 *       Verhaltensaenderung am Live-Funnel und gehoert in einen eigenen Schritt.
 * v1.3 08.08.2026: SUPERADMIN-REDIRECT. v1.2 schickte admin UND superadmin
 *       pauschal nach /admin/home — der Superadmin landete also im
 *       Community-Admin-Dashboard einer einzelnen Community statt in der
 *       Plattform-Verwaltung. Jetzt getrennt:
 *         superadmin -> /superadmin  (Plattform-Ebene)
 *         admin      -> /admin/home  (Community-Ebene)
 *         sonst      -> /dashboard
 * v1.2 07.08.2026: ROLLEN-REDIRECT. Der Endpoint lieferte kein redirect_to,
 *       also fiel das Frontend auf den Member-Default /dashboard zurueck —
 *       ein per Magic Link eingeloggter Admin landete im Community-Feed
 *       statt im Admin-Dashboard. Auf Mobile gibt es von dort keinen Weg
 *       zurueck (kein Zurueck-Button im Member-Layout), der Admin sass fest.
 *       Bewusst ein In-App-Pfad auf derselben Domain, kein Sprung nach
 *       app.glulando.de: der Access-Token liegt im localStorage der Domain,
 *       auf der eingeloggt wurde.
 *       Ausserdem: Membership-Rolle analog AuthController::login v6.5 —
 *       Tenant-Owner bekommen 'moderator', alle anderen 'member'. Vorher
 *       vergab der Magic-Login pauschal 'member', ein Coach haette in seiner
 *       eigenen Community also keine Moderationsrechte gehabt.
 * v1.1 07.08.2026: REFERRAL-FIX. Die Werber-Zuordnung hing bisher allein am
 *       gl_ref-Cookie. Beim Magic Link klickt der Eingeladene den Bestaetigungs-
 *       link aber oft in einem ANDEREN Browser-Kontext (Gmail/Instagram oeffnen
 *       Links im eigenen Webview) -> Cookie weg -> der Werber bekam KEINE
 *       Punkte, obwohl die Einladung funktioniert hat. Jetzt zweigleisig:
 *         a) ref_code wird beim Anlegen direkt an users.referred_by_affiliate_id
 *            geschrieben (ueberlebt jeden Browser-Wechsel),
 *         b) beim Einloesen wird gl_ref aus diesem Feld rekonstruiert, falls das
 *            Cookie fehlt -> die bestehende Punkte-/Fraud-Logik im
 *            EmailVerifyController greift unveraendert.
 *       Zusaetzlich laeuft PartnerReferralService::applyOnSignup() wie im
 *       klassischen register() mit (DS24-Partner-Zuordnung).
 * v1.0 07.08.2026: Passwortloser Zugang. Ein Formularfeld (E-Mail), keine
 *       Checkboxen. Zustimmung zu AGB/Datenschutz erfolgt per Inline-Hinweis
 *       ueber dem Button; der Nachweis wird serverseitig mit IP + User-Agent
 *       ins consent_log geschrieben (bei Neuanlage ueber den bestehenden
 *       DoubleOptinService::confirmToken()).
 *
 * WICHTIG: Der Passwort-Login (AuthController::login) bleibt UNVERAENDERT
 * bestehen. Magic Link kommt additiv dazu, ist kein Ersatz. Admins und
 * signupAdmin() sind nicht betroffen.
 *
 * Endpoints:
 *   POST /api/v1/auth/magic         -> Link anfordern (Signup UND Login)
 *   POST /api/v1/auth/magic/verify  -> Token oder 6-stelligen Code einloesen
 *
 * Die Anforderung antwortet IMMER generisch ("Postfach pruefen"), damit
 * nicht ueber die Antwort herausgefunden werden kann, welche E-Mail-Adresse
 * ein Konto hat (Account-Enumeration).
 */

namespace Glulando\Controllers;

use Glulando\Core\Auth;
use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MagicLinkService;
use Glulando\Services\DoubleOptinService;
use Glulando\Services\MailRateLimiter;
use Glulando\Services\PaidCommunityCheckService;
use Glulando\Services\PartnerReferralService;
use Glulando\Services\SignupSpaceRedirectService;
use Glulando\Services\TurnstileVerifier;
use Glulando\Helpers\AuthCookieHelper;

class MagicLinkController
{
    private Auth $auth;
    private Database $db;
    private MagicLinkService $magic;

    private const GENERIC_MSG = 'Wenn die E-Mail-Adresse stimmt, ist dein Link unterwegs. Bitte pr&#xFC;fe dein Postfach (auch den Spam-Ordner).';

    public function __construct()
    {
        $this->auth  = new Auth();
        $this->db    = Database::getInstance();
        $this->magic = new MagicLinkService();
    }

    /**
     * POST /api/v1/auth/magic
     * Body: { email, _hp?, turnstile_token?, ref_code?, open_space?, utm_source?, ... }
     */
    public function request(array $params = []): void
    {
        $input = $this->getJsonInput();
        $email = strtolower(trim((string)($input['email'] ?? '')));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::error('Bitte gib eine g&#xFC;ltige E-Mail-Adresse ein.', 422);
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? null;

        // Honeypot: Bots fuellen das versteckte Feld -> generische Antwort,
        // damit der Bot keinen Unterschied merkt. Kein Versand.
        if (!empty($input['_hp'])) {
            error_log("[MagicLink] honeypot from {$ip} for {$email}");
            Response::success(['status' => 'sent'], self::GENERIC_MSG);
        }

        if (TurnstileVerifier::isEnabled()) {
            $t = $input['turnstile_token'] ?? ($input['cf-turnstile-response'] ?? null);
            $v = TurnstileVerifier::verify($t, $ip);
            if (!$v['ok']) {
                Response::error('Sicherheitspr&#xFC;fung fehlgeschlagen. Bitte lade die Seite neu.', 403);
            }
        }

        $host   = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        $webapp = $this->auth->resolveTenant($host);
        if (!$webapp) Response::error('Community nicht gefunden', 404);

        // v1.5: Ziel-Space aus dem Formular. Wird weiter unten je Fall am
        // User vermerkt — der Wert selbst wird im Service validiert.
        $openSpaceRaw = $input['open_space'] ?? ($input['openSpace'] ?? null);

        $user = $this->auth->getUserByEmail($email, $webapp->tenant_id);

        // v1.5: Auch bestehende Konten (Fall A und B) bekommen das Ziel
        // vorgemerkt — ein Mitglied, das auf denselben Video-Link klickt,
        // erwartet dieselbe Seite wie ein Neuzugang.
        if ($user) {
            SignupSpaceRedirectService::store((int)$user->id, $openSpaceRaw, (int)$webapp->id);
        }

        // ── Fall A: Konto existiert und ist verifiziert -> Login-Link
        if ($user && !empty($user->email_verified_at)) {
            $res = $this->magic->sendLoginLink($user, (int)$webapp->id);
            if (($res['reason'] ?? '') === 'rate_limit') {
                Response::error(
                    'Du hast gerade schon mehrere Links angefordert. Bitte warte ein paar Minuten.',
                    429,
                    ['retry_after' => MagicLinkService::RATE_MINUTES * 60]
                );
            }
            // v1.4: Ein fehlgeschlagener Login-Link ist genauso unsichtbar wie
            // eine fehlgeschlagene DOI-Mail — deshalb hier ebenfalls ins Log.
            if (empty($res['ok'])) {
                error_log('[MagicLink] Login-Link NICHT versendet u#' . (int)$user->id
                    . ' wid=' . (int)$webapp->id . ' email=' . $email
                    . ' grund=' . (string)($res['reason'] ?? 'unbekannt'));
            }
            Response::success([
                'status'    => 'sent',
                'mode'      => 'login',
                'mail_sent' => !empty($res['ok']),
            ], self::GENERIC_MSG);
        }

        // ── Fall B: Konto existiert, aber noch nicht bestaetigt -> DOI erneut
        if ($user) {
            $resent = false;
            try {
                $r = (new DoubleOptinService())->resend($email, (int)$webapp->tenant_id, (int)$webapp->id);
                $resent = !empty($r['ok']);
                if (!$resent) {
                    // v1.4.1: 'detail' kommt aus DoubleOptinService v1.8 und
                    // traegt den Mailjet-Klartext.
                    $detail = trim((string)($r['detail'] ?? ''));
                    error_log('[MagicLink] DOI-Resend NICHT versendet u#' . (int)$user->id
                        . ' wid=' . (int)$webapp->id . ' email=' . $email
                        . ' grund=' . (string)($r['reason'] ?? 'unbekannt')
                        . ($detail !== '' ? ' detail=' . $detail : ''));
                }
            } catch (\Throwable $e) {
                error_log('[MagicLink] resend failed: ' . $e->getMessage());
            }
            Response::success([
                'status'    => 'sent',
                'mode'      => 'resend',
                'mail_sent' => $resent,
            ], self::GENERIC_MSG);
        }

        // ── Fall C: Neu. Bezahl-Communities duerfen NICHT frei beitreten.
        $paid = PaidCommunityCheckService::check((int)$webapp->id);
        if (!empty($paid['paid'])) {
            $payload = PaidCommunityCheckService::buildPaidErrorPayload($paid, 'de');
            $buyUrl  = !empty($paid['digistore_product_id'])
                ? 'https://www.digistore24.com/product/' . urlencode((string)$paid['digistore_product_id'])
                : ($paid['buy_url'] ?? null);
            Response::error($payload['message'], 403, [
                'paid_community' => true,
                'price_eur'      => $payload['price_eur'] ?? null,
                'payment_type'   => $payload['payment_type'] ?? null,
                'buy_url'        => $buyUrl,
            ]);
        }

        $userId = $this->magic->createMinimalUser($email, $webapp, [
            'source'   => $this->clip($input['utm_source']   ?? null),
            'medium'   => $this->clip($input['utm_medium']   ?? null),
            'campaign' => $this->clip($input['utm_campaign'] ?? null),
        ]);

        // v1.5: Ziel-Space am frisch angelegten Konto vermerken. Muss VOR
        // dem Mailversand stehen — der Klick auf den Link kann in einem
        // anderen Browser passieren, dort ist nichts mehr bekannt.
        SignupSpaceRedirectService::store($userId, $openSpaceRaw, (int)$webapp->id);

        // v1.1: Werber-Zuordnung SOFORT festschreiben — nicht erst beim Klick
        // auf den Mail-Link. Das Cookie allein reicht nicht, weil der Link oft
        // in einem anderen Browser geoeffnet wird.
        $refCode = trim((string)($input['ref_code'] ?? $input['ref'] ?? ''));
        $this->linkReferral($userId, $refCode);

        if ($refCode !== '' && empty($_COOKIE['gl_ref'])) {
            setcookie('gl_ref', $refCode, time() + 2592000, '/', '.glulando.de', true, true);
        }

        // Bestehender Double-Opt-in-Flow: Beim Klick auf den Link laufen
        // Consent-Log, Membership, Welcome-Post und Autoresponder unveraendert.
        $optin = new DoubleOptinService();
        $optin->createToken($userId);

        // v1.4: Ergebnis auswerten statt verwerfen.
        $sent = false;
        try {
            $sent = $optin->sendVerificationEmail($userId, (int)$webapp->id);
        } catch (\Throwable $e) {
            error_log('[MagicLink] DOI-Mail Exception u#' . $userId . ': ' . $e->getMessage());
        }
        if (!$sent) {
            // v1.4.1: Grund aus DER Instanz, die gesendet hat.
            $reason = trim($optin->lastMailError());
            error_log('[MagicLink] DOI-Mail NICHT versendet u#' . $userId
                . ' wid=' . (int)$webapp->id . ' email=' . $email
                . ' grund=' . ($reason !== '' ? $reason : 'unbekannt (siehe MailService-Log)'));
        }

        // v1.4: Die Historie darf keinen Versand behaupten, den es nie gab.
        try {
            $this->db->insert(
                "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, ip_address, created_at)
                 VALUES (?, ?, 'user', ?, ?, NOW())",
                [
                    $userId,
                    $sent ? 'email_verification_sent' : 'email_verification_failed',
                    $userId,
                    $ip,
                ]
            );
        } catch (\Throwable $e) {
            error_log('[MagicLink] audit_log failed u#' . $userId . ': ' . $e->getMessage());
        }

        // v1.4: Dieser Pfad hat bisher NICHTS in mail_rate_limits geschrieben —
        // anders als AuthController::register. Damit lief der Missbrauchs-
        // Zaehler leer und im Nachhinein liess sich nicht mehr rekonstruieren,
        // ueber welchen Weg ein Konto entstanden ist. Nur protokollieren,
        // nicht blockieren.
        try {
            (new MailRateLimiter())->record(
                $ip,
                (int)$webapp->id,
                $email,
                $sent ? 'magic_signup' : 'magic_signup_fail'
            );
        } catch (\Throwable $e) {
            error_log('[MagicLink] rate log failed u#' . $userId . ': ' . $e->getMessage());
        }

        Response::success([
            'status'    => 'sent',
            'mode'      => 'signup',
            'mail_sent' => $sent,
        ], self::GENERIC_MSG);
    }

    /**
     * POST /api/v1/auth/magic/verify
     * Body: { token } ODER { code, email }
     *
     * Reihenfolge: erst magic_links (Login bestehender Member). Kein Treffer
     * und ein Token liegt vor -> an EmailVerifyController delegieren, denn
     * dann ist es ein Double-Opt-in-Token (Erstbestaetigung). Dort haengen
     * Mailjet-Sync, SEO-Lead-Tracking, Plugin-Enrollment und redirect_to
     * bereits dran; keine Duplizierung dieser Logik hier.
     */
    public function verify(array $params = []): void
    {
        $input = $this->getJsonInput();
        $token = isset($input['token']) ? trim((string)$input['token']) : null;
        $code  = isset($input['code'])  ? trim((string)$input['code'])  : null;
        $email = isset($input['email']) ? trim((string)$input['email']) : null;

        if (($token === null || $token === '') && ($code === null || $code === '')) {
            Response::error('Kein Link und kein Code &#xFC;bermittelt.', 422);
        }

        $reason = null;
        $user = $this->magic->consume($token, $code, $email, $reason);

        if (!$user) {
            if ($token !== null && strlen($token) >= 32 && $reason === 'invalid') {
                // v1.1: Fehlt das gl_ref-Cookie (anderer Browser beim Mail-Klick),
                // aus users.referred_by_affiliate_id rekonstruieren. Danach greift
                // die bestehende Punkte-/Fraud-Logik im EmailVerifyController
                // unveraendert — sonst ginge die Werber-Gutschrift verloren.
                $this->restoreRefCookie($token);
                // Double-Opt-in-Token -> bestehender Verify-Pfad uebernimmt.
                (new EmailVerifyController())->verify([]);
                return;
            }
            $msg = match ($reason) {
                'expired' => 'Dieser Link ist abgelaufen. Fordere einfach einen neuen an.',
                'used'    => 'Dieser Link wurde bereits verwendet. Fordere einen neuen an.',
                'blocked' => 'Dieses Konto ist gesperrt. Bitte wende dich an den Support.',
                default   => 'Dieser Link ist ung&#xFC;ltig. Fordere einen neuen an.',
            };
            Response::error($msg, 410, ['reason' => $reason]);
        }

        $host   = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        $webapp = $this->auth->resolveTenant($host);

        if ($webapp) {
            // v1.2: moderator NUR fuer den Tenant-Owner (identisch zu
            // AuthController::login v6.5) — nicht fuer jeden Admin-Account.
            $role = 'member';
            if (in_array($user->role ?? '', ['admin', 'superadmin'], true)) {
                $isOwner = $this->db->queryOne(
                    "SELECT id FROM tenants WHERE id = ? AND owner_user_id = ?",
                    [$webapp->tenant_id, $user->id]
                );
                if ($isOwner) $role = 'moderator';
            }
            $this->db->execute(
                "INSERT INTO user_community_memberships (user_id, webapp_id, role, joined_at)
                 VALUES (?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE role = IF(role='moderator', 'moderator', VALUES(role))",
                [(int)$user->id, (int)$webapp->id, $role]
            );
        }

        try {
            $this->db->execute("UPDATE users SET last_login_at = NOW() WHERE id = ?", [(int)$user->id]);
        } catch (\Throwable $e) {
            error_log('[MagicLink] last_login_at failed u#' . $user->id . ': ' . $e->getMessage());
        }

        // 90 Tage eingeloggt bleiben — ueber das Refresh-Cookie, nicht ueber
        // die Token-Laufzeit (der Mail-Link selbst gilt nur 30 Minuten).
        $ttl = MagicLinkService::SESSION_DAYS * 86400;
        $accessToken  = $this->auth->createAccessToken($user);
        $refreshToken = $this->auth->createRefreshTokenWithTtl((int)$user->id, $ttl);
        AuthCookieHelper::setRefreshCookie($refreshToken, $ttl);

        // v1.5: Ziel-Space nur dann, wenn das Rollenziel ohnehin das
        // Mitglieder-Dashboard waere. Admin/Superadmin behalten ihre
        // Verwaltungsebene — sonst saessen sie auf Mobile wieder fest.
        $redirect = self::redirectForRole((string)($user->role ?? ''));
        if ($redirect === '/dashboard') {
            $space = SignupSpaceRedirectService::consume((int)$user->id);
            if ($space !== null) $redirect = $space;
        }

        Response::success([
            'user'          => $this->sanitizeUser($user),
            'access_token'  => $accessToken,
            'refresh_token' => $refreshToken,
            'remember_days' => MagicLinkService::SESSION_DAYS,
            'redirect_to'   => $redirect,
        ], 'Willkommen zur&#xFC;ck!');
    }

    // ═══ PRIVATE ═══

    /**
     * v1.3: Zielseite nach dem Login je Rolle. Ein In-App-Pfad auf derselben
     * Domain (der Access-Token liegt im localStorage genau dieser Domain).
     * Der Superadmin verwaltet die Plattform, nicht eine einzelne Community —
     * /admin/home waere fuer ihn die falsche Ebene.
     */
    public static function redirectForRole(string $role): string
    {
        return match ($role) {
            'superadmin' => '/superadmin',
            'admin'      => '/admin/home',
            default      => '/dashboard',
        };
    }

    /**
     * v1.1: Schreibt die Werber-Zuordnung direkt an den frisch angelegten User.
     * Quelle: ref_code aus dem Formular, sonst ein bereits gesetztes gl_ref-
     * Cookie. Punkte werden hier NICHT vergeben — das passiert erst nach der
     * E-Mail-Bestaetigung (sonst waere das Programm mit Wegwerf-Adressen
     * missbrauchbar). Fail-silent: die Anmeldung darf hieran nie scheitern.
     */
    private function linkReferral(int $userId, string $refCode): void
    {
        $code = $refCode !== '' ? $refCode : trim((string)($_COOKIE['gl_ref'] ?? ''));
        if ($code === '' || $userId <= 0) return;

        try {
            $aff = $this->db->queryOne(
                "SELECT id FROM affiliates WHERE promo_code = ? AND status = 'active' LIMIT 1",
                [$code]
            );
            if ($aff) {
                $this->db->execute(
                    "UPDATE users SET referred_by_affiliate_id = ? WHERE id = ? AND referred_by_affiliate_id IS NULL",
                    [(int)$aff->id, $userId]
                );
            }
        } catch (\Throwable $e) {
            error_log('[MagicLink] referral link failed u#' . $userId . ': ' . $e->getMessage());
        }

        // DS24-Partner-Zuordnung (wie im klassischen register()).
        try {
            (new PartnerReferralService())->applyOnSignup($userId, $code);
        } catch (\Throwable $e) {
            error_log('[MagicLink] partner referral failed u#' . $userId . ': ' . $e->getMessage());
        }
    }

    /**
     * v1.1: Stellt gl_ref aus der DB wieder her, wenn das Cookie beim Einloesen
     * fehlt. $_COOKIE wird nur prozess-intern gesetzt — das genuegt, weil
     * EmailVerifyController::trackReferral() im selben Request darauf zugreift.
     */
    private function restoreRefCookie(string $token): void
    {
        if (!empty($_COOKIE['gl_ref'])) return;

        try {
            $row = $this->db->queryOne(
                "SELECT a.promo_code
                   FROM users u
                   JOIN affiliates a ON a.id = u.referred_by_affiliate_id
                  WHERE u.email_verification_token = ?
                    AND u.email_verified_at IS NULL
                  LIMIT 1",
                [$token]
            );
            if ($row && !empty($row->promo_code)) {
                $_COOKIE['gl_ref'] = (string)$row->promo_code;
            }
        } catch (\Throwable $e) {
            error_log('[MagicLink] ref cookie restore failed: ' . $e->getMessage());
        }
    }

    private function clip($v): ?string
    {
        if ($v === null || $v === '') return null;
        return mb_substr(trim((string)$v), 0, 100);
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
