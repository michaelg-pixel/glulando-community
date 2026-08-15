<?php
/**
 * glulando — ReferralGiftGrantService v1.1
 *
 * v1.1 15.08.2026: + Typ "preview" (Anfuettern). Der Geworbene bekommt ein
 *      Enrollment mit scope='preview': Kurs-Player offen, komplettes
 *      Curriculum sichtbar, abspielbar sind aber nur die als "Kostenlose
 *      Vorschau" markierten Lektionen. Der Rest bleibt mit Schloss sichtbar —
 *      das erzeugt den Kaufimpuls. Durchgesetzt wird das in
 *      MemberCourseController::getPlayer() (v2.9), NICHT hier.
 * v1.0: Einloesung beim Double-Opt-in (Kurs / PDF).
 *
 * WARUM ERST BEIM VERIFY (nicht bei der Registrierung):
 * Ein Kurs-Zugang hat echten Wert. Wuerde er schon beim Absenden des
 * Registrierungsformulars vergeben, koennte jemand mit dem eigenen Link
 * beliebig viele Wegwerf-Accounts anlegen und Kurse abgreifen. Nach
 * bestaetigter E-Mail ist die Huerde deutlich hoeher — und der Moment
 * ist psychologisch der richtige (erster Login = Belohnungserlebnis).
 *
 * SICHERHEIT: Die gewaehlte Geschenk-Kennung wird NIE direkt uebernommen,
 * sondern immer durch ReferralGiftService::sanitizeChoice() gegen den vom
 * Admin freigegebenen Pool geprueft.
 *
 * IDEMPOTENT: users.welcome_gift_granted_at wird gesetzt; ein zweiter
 * Aufruf tut nichts. Zusaetzlich wird ein bestehendes Enrollment erkannt.
 *
 * FAIL-SILENT: Der Verify-Login darf nie scheitern, weil das Geschenk hakt.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ReferralGiftGrantService
{
    /**
     * Vergibt das Willkommensgeschenk an einen frisch verifizierten User.
     * Erwartet, dass users.referred_by_affiliate_id bereits gesetzt ist.
     *
     * @return array{granted:bool, reason:string, gift?:array}
     */
    public static function grantOnVerify(int $userId): array
    {
        if ($userId <= 0) return ['granted' => false, 'reason' => 'no_user'];
        $db = Database::getInstance();

        try {
            $u = $db->queryOne(
                "SELECT id, referred_by_affiliate_id, welcome_gift_ref, welcome_gift_granted_at,
                        signup_webapp_id
                 FROM users WHERE id = ?",
                [$userId]
            );
        } catch (\Throwable $e) {
            error_log('[GiftGrant] user read failed u#' . $userId . ': ' . $e->getMessage());
            return ['granted' => false, 'reason' => 'db_error'];
        }

        if (!$u) return ['granted' => false, 'reason' => 'no_user'];
        if (!empty($u->welcome_gift_granted_at)) return ['granted' => false, 'reason' => 'already_granted'];
        if (empty($u->referred_by_affiliate_id)) return ['granted' => false, 'reason' => 'not_referred'];

        // Werber + dessen Community ermitteln
        $aff = $db->queryOne(
            "SELECT id, user_id, webapp_id, welcome_gift_ref
             FROM affiliates WHERE id = ? AND status = 'active'",
            [(int)$u->referred_by_affiliate_id]
        );
        if (!$aff) return ['granted' => false, 'reason' => 'affiliate_inactive'];

        $wid = (int)($aff->webapp_id ?: ($u->signup_webapp_id ?? 0));
        if ($wid <= 0) return ['granted' => false, 'reason' => 'no_webapp'];

        // Vorrang: was am User haengt (Link-spezifische Wahl),
        // sonst die Standard-Wahl des Werbers. Beides wird geprueft.
        $wanted = $u->welcome_gift_ref ?: $aff->welcome_gift_ref;
        $gift = ReferralGiftService::sanitizeChoice($wid, is_string($wanted) ? $wanted : null);
        if (!$gift) return ['granted' => false, 'reason' => 'gift_disabled'];

        $ok = true;
        if ($gift['type'] === 'course') {
            $ok = self::grantCourse($userId, $wid, (int)$gift['id'], 'full');
        } elseif ($gift['type'] === 'preview') {
            $ok = self::grantCourse($userId, $wid, (int)$gift['id'], 'preview');
        }
        // PDF: Zugriff laeuft ueber die Resource-Seite, nichts zu buchen.

        if (!$ok) return ['granted' => false, 'reason' => 'grant_failed'];

        try {
            $db->execute(
                "UPDATE users SET welcome_gift_ref = ?, welcome_gift_granted_at = NOW() WHERE id = ?",
                [$gift['ref'], $userId]
            );
        } catch (\Throwable $e) {
            error_log('[GiftGrant] mark failed u#' . $userId . ': ' . $e->getMessage());
        }

        self::notify($userId, $wid, $gift, (int)$aff->user_id);

        return ['granted' => true, 'reason' => 'ok', 'gift' => $gift];
    }

    /**
     * Kurs freischalten — idempotent, kein Doppel-Enrollment.
     * $scope: 'full' = kompletter Kurs, 'preview' = nur Vorschau-Lektionen.
     *
     * Ein bestehendes Enrollment wird NIE herabgestuft: wer den Kurs bereits
     * voll hat, behaelt ihn. Ein vorhandenes preview-Enrollment wird dagegen
     * auf full angehoben, wenn spaeter ein Vollzugang dazukommt.
     */
    private static function grantCourse(int $userId, int $webappId, int $courseId, string $scope): bool
    {
        $db = Database::getInstance();
        $scope = ($scope === 'preview') ? 'preview' : 'full';

        try {
            $exists = $db->queryOne(
                "SELECT id, scope FROM course_enrollments
                 WHERE user_id = ? AND course_id = ? AND status = 'active' LIMIT 1",
                [$userId, $courseId]
            );
            if ($exists) {
                if ($scope === 'full' && (string)$exists->scope === 'preview') {
                    $db->execute("UPDATE course_enrollments SET scope = 'full' WHERE id = ?", [(int)$exists->id]);
                }
                return true;
            }

            $db->execute(
                "INSERT INTO course_enrollments (user_id, course_id, webapp_id, source, scope, status, enrolled_at)
                 VALUES (?, ?, ?, 'free', ?, 'active', NOW())",
                [$userId, $courseId, $webappId, $scope]
            );
            return true;
        } catch (\Throwable $e) {
            error_log('[GiftGrant] enrollment failed u#' . $userId . ' c#' . $courseId . ': ' . $e->getMessage());
            return false;
        }
    }

    /** In-App-Benachrichtigung — nennt den Werber beim Vornamen. */
    private static function notify(int $userId, int $webappId, array $gift, int $referrerUserId): void
    {
        $db = Database::getInstance();
        try {
            $name = '';
            if ($referrerUserId > 0) {
                $r = $db->queryOne("SELECT first_name, name FROM users WHERE id = ?", [$referrerUserId]);
                if ($r) {
                    $name = trim((string)($r->first_name ?: explode(' ', (string)($r->name ?? ''))[0]));
                }
            }

            $label = ReferralGiftService::label($gift) ?: 'dein Willkommensgeschenk';
            $msg = ($name !== '')
                ? $name . ' hat dir ' . $label . ' geschenkt. Viel Spass damit!'
                : 'Du hast ' . $label . ' als Willkommensgeschenk erhalten. Viel Spass damit!';

            $link = ($gift['type'] === 'pdf')
                ? '/resources/' . (int)$gift['id']
                : '/courses/' . (int)$gift['id'];

            $db->execute(
                "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at)
                 VALUES (?, ?, 'welcome_gift', ?, ?, ?, 0, NOW())",
                [$userId, $webappId, "\u{1F381} Dein Willkommensgeschenk", $msg, $link]
            );
        } catch (\Throwable $e) {
            error_log('[GiftGrant] notification failed u#' . $userId . ': ' . $e->getMessage());
        }
    }
}
