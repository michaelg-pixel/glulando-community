<?php
/**
 * glulando.de — MemberMagicLoginController v1.1 (10.08.2026)
 *
 * Magic-Link-Login fuer den tenant-losen Mitgliederbereich (/mitglied).
 *   GET /kurs/danke/zugang?token=...   (Route: routes-magic-link.php v1.2)
 *
 * Hintergrund: Nach einem DS24-Kurskauf verschickte CoursePaymentService ein
 * temporaeres Klartext-Passwort. Der Kaeufer musste es abtippen — schlechte
 * UX, schlechter Datenschutz, haeufigster Support-Fall. Der Kauf erzeugt
 * ohnehin ein course_access_token (7 Tage); dieser Controller loest es ein.
 *
 * Bewusst KEIN used_at-Setzen: Der Link soll die vollen 7 Tage funktionieren
 * (Kaeufer oeffnen die Kauf-Mail mehrfach). Danach fuehrt /mitglied ueber
 * "Passwort vergessen" weiter. Gleiches Verhalten wie
 * CourseThankYouController v2.8, der verbrauchte Tokens ebenfalls aufloest.
 *
 * Das Consent-Gate wird NICHT umgangen: der Login setzt nur die Sitzung,
 * die Kurs-Seiten pruefen weiterhin ueber requireConsent() und leiten bei
 * fehlender Einwilligung auf /mitglied/consent (mit Rueckkehr zum Kurs).
 *
 * v1.1: nutzt Glulando\Helpers\MemberAreaSession (kein Cookie-Duplikat mehr).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Helpers\MemberAreaSession as S;

class MemberMagicLoginController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function login(array $params = []): void
    {
        $token = trim((string)($_GET['token'] ?? ''));
        if ($token === '' || !preg_match('/^[a-f0-9]{32,128}$/i', $token)) {
            S::redirect('/mitglied?magic=invalid');
            return;
        }

        $row = $this->db->queryOne(
            "SELECT t.user_id, t.course_id, t.expires_at, c.slug, c.audience
               FROM course_access_tokens t
               LEFT JOIN courses c ON c.id = t.course_id
              WHERE t.token = ? LIMIT 1",
            [$token]
        );
        if (!$row) { S::redirect('/mitglied?magic=invalid'); return; }
        if (strtotime((string)$row->expires_at) < time()) { S::redirect('/mitglied?magic=expired'); return; }

        $user = $this->db->queryOne("SELECT * FROM users WHERE id = ? LIMIT 1", [(int)$row->user_id]);
        if (!$user || (string)($user->status ?? '') !== 'active') {
            S::redirect('/mitglied?magic=invalid');
            return;
        }

        // Ein bezahlter Kauf belegt die echte E-Mail -> Verify nachziehen,
        // sonst sperrt der spaetere Passwort-Login den Kaeufer aus.
        try {
            $this->db->execute(
                "UPDATE users SET last_login_at = NOW(),
                        email_verified_at = COALESCE(email_verified_at, NOW())
                  WHERE id = ?",
                [(int)$user->id]
            );
        } catch (\Throwable $e) {
            error_log('[MemberMagic] last_login/verify: ' . $e->getMessage());
        }

        try {
            S::login($user);
        } catch (\Throwable $e) {
            error_log('[MemberMagic] Login fehlgeschlagen u#' . $user->id . ': ' . $e->getMessage());
            S::redirect('/mitglied?magic=error');
            return;
        }

        $slug     = trim((string)($row->slug ?? ''));
        $isMember = (string)($row->audience ?? '') === S::AUDIENCE;
        $target   = ($slug !== '' && $isMember)
            ? '/mitglied/kurs/' . rawurlencode($slug)
            : '/mitglied/kurse';

        error_log("[MemberMagic] Login u#{$user->id} -> {$target}");
        S::redirect($target);
    }
}
