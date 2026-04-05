<?php
/**
 * glulando.de — Affiliate Recruiter Service v1.0
 * Identifiziert automatisch die aktivsten Members und laedt sie
 * zum Affiliate-Programm ein.
 *
 * Scoring: Posts, Kommentare, Kurs-Abschluesse, Logins, Einladungen
 * Top 20% → Persoenliche Einladung zum Affiliate-Programm
 *
 * Cron: weekly
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AffiliateRecruiterService
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    public function run(): array
    {
        $stats = ['scored' => 0, 'invited' => 0, 'skipped' => 0];

        $webapps = $this->db->query(
            "SELECT w.id, w.name, w.bubble_coach_name FROM webapps w
             WHERE w.status = 'active'
               AND EXISTS (SELECT 1 FROM affiliate_config ac WHERE ac.webapp_id = w.id AND ac.enabled = 1)"
        );

        foreach ($webapps ?: [] as $wa) {
            $wid = (int)$wa->id;
            $coach = $wa->bubble_coach_name ?: $wa->name ?: 'Coach';
            $result = $this->processWebapp($wid, $coach);
            $stats['scored'] += $result['scored'];
            $stats['invited'] += $result['invited'];
            $stats['skipped'] += $result['skipped'];
        }

        return $stats;
    }

    private function processWebapp(int $wid, string $coach): array
    {
        $stats = ['scored' => 0, 'invited' => 0, 'skipped' => 0];

        // Members scoren (letzte 30 Tage Aktivitaet)
        $members = $this->db->query(
            "SELECT u.id, u.first_name, u.name, u.email,
                    (SELECT COUNT(*) FROM posts p WHERE p.user_id = u.id AND p.created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)) AS posts_30d,
                    (SELECT COUNT(*) FROM comments c WHERE c.user_id = u.id AND c.created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)) AS comments_30d,
                    (SELECT COUNT(*) FROM course_progress cp JOIN courses co ON co.id = cp.course_id WHERE cp.user_id = u.id AND cp.completed = 1 AND co.webapp_id = ?) AS courses_done,
                    DATEDIFF(NOW(), u.created_at) AS member_days,
                    (SELECT COUNT(*) FROM referral_tracking rt WHERE rt.referrer_user_id = u.id) AS referrals
             FROM users u
             JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role = 'member' AND u.created_at < DATE_SUB(NOW(), INTERVAL 14 DAY)",
            [$wid, $wid]
        );
        if (empty($members)) return $stats;

        $scored = [];
        foreach ($members as $m) {
            $score = 0;
            $score += min(30, (int)$m->posts_30d * 5);        // Max 30 Punkte fuer Posts
            $score += min(20, (int)$m->comments_30d * 2);      // Max 20 fuer Kommentare
            $score += (int)$m->courses_done * 15;               // 15 pro abgeschlossenem Kurs
            $score += min(10, (int)$m->referrals * 10);         // 10 pro Referral
            $score += min(10, (int)floor($m->member_days / 30) * 3); // Loyalitaet
            $scored[] = ['user' => $m, 'score' => $score];
            $stats['scored']++;
        }

        // Top 20% identifizieren (Minimum Score: 25)
        usort($scored, fn($a, $b) => $b['score'] - $a['score']);
        $topCount = max(1, (int)ceil(count($scored) * 0.2));
        $topMembers = array_slice($scored, 0, $topCount);

        foreach ($topMembers as $entry) {
            if ($entry['score'] < 25) { $stats['skipped']++; continue; }

            $uid = (int)$entry['user']->id;

            // Schon Affiliate?
            $isAffiliate = $this->db->queryOne("SELECT id FROM affiliate_partners WHERE user_id = ? AND webapp_id = ?", [$uid, $wid]);
            if ($isAffiliate) { $stats['skipped']++; continue; }

            // Schon eingeladen?
            $exists = $this->db->queryOne("SELECT id FROM affiliate_auto_invites WHERE webapp_id = ? AND user_id = ?", [$wid, $uid]);
            if ($exists) { $stats['skipped']++; continue; }

            // Einladung speichern + senden
            $reason = $this->buildReason($entry);
            $this->db->insert(
                "INSERT INTO affiliate_auto_invites (webapp_id, user_id, score, reason, invite_sent) VALUES (?, ?, ?, ?, 1)",
                [$wid, $uid, $entry['score'], $reason]
            );

            $firstName = $entry['user']->first_name ?: explode(' ', $entry['user']->name ?? '')[0] ?: '';
            $this->sendInvitation($wid, $uid, $firstName, $coach, $reason, $entry['score']);
            $stats['invited']++;
        }

        return $stats;
    }

    private function sendInvitation(int $wid, int $uid, string $name, string $coach, string $reason, int $score): void
    {
        // Notification
        $this->db->insert(
            "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at) VALUES (?, ?, 'affiliate_invite', ?, ?, '/affiliate', 0, NOW())",
            [$uid, $wid,
             "\xF0\x9F\x8C\x9F Exklusive Einladung von {$coach}",
             "{$name}, du gehoerst zu unseren aktivsten Mitgliedern! {$reason} Werde Affiliate-Partner und verdiene an jeder Empfehlung."]
        );

        // Email (wenn Mailservice verfuegbar)
        try {
            $user = $this->db->queryOne("SELECT email FROM users WHERE id = ?", [$uid]);
            if ($user && $user->email) {
                $mail = new MailService();
                $subject = "{$name}, du wurdest ausgewaehlt!";
                $body = "<p>Hey {$name},</p>"
                    . "<p>{$coach} hat dich als eines der aktivsten Community-Mitglieder erkannt.</p>"
                    . "<p><strong>{$reason}</strong></p>"
                    . "<p>Wir moechten dich einladen, Affiliate-Partner zu werden. Verdiene an jeder Empfehlung!</p>"
                    . "<p><a href='/affiliate'>Jetzt Affiliate werden</a></p>";
                $mail->sendRaw($user->email, $name, $subject, $body, $wid);
            }
        } catch (\Throwable $e) {}
    }

    private function buildReason(array $entry): string
    {
        $parts = [];
        $m = $entry['user'];
        if ((int)$m->posts_30d > 3) $parts[] = (int)$m->posts_30d . " Posts im letzten Monat";
        if ((int)$m->courses_done > 0) $parts[] = (int)$m->courses_done . " Kurse abgeschlossen";
        if ((int)$m->referrals > 0) $parts[] = "schon " . (int)$m->referrals . " Freunde eingeladen";
        if ((int)$m->comments_30d > 5) $parts[] = "super aktiv in der Community";
        return implode(', ', $parts) ?: "Top-Engagement Score: {$entry['score']}";
    }
}
