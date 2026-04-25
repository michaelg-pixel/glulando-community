<?php
/**
 * glulando.de — Launch Mail Engine v1.3
 * v1.3: + fresh_join Segment fuer User, die <14 Tage vor/waehrend Launch beitreten.
 *        KI bekommt Tag-seit-Beitritt mit + andere Tonalitaet (kein Druck, ruhig
 *        erklaeren, kein "wie versprochen"). Hot-Leads (2+ Salespage-Besuche)
 *        bleiben hot, auch wenn frisch beigetreten.
 * v1.2: + Globale Cross-Launch-Bremse: max 3 Mails/User in 14 Tagen.
 * v1.1: wrapBody() liefert volles Glulando-Email-Design.
 * v1.0: Initial release.
 *
 * Cron: stuendlich via cli/cron-hourly.php -> runLaunchMailEngine()
 *
 * Anti-Spam (3-stufig): 36h pro Launch + max 5 pro Launch + max 3 / 14d global.
 * Quiet Hours 22-08.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class LaunchMailEngine
{
    private const MAX_MAILS_PER_USER = 5;
    private const COOLDOWN_HOURS = 36;
    private const GLOBAL_MAX_PER_14D = 3;
    private const FRESH_JOIN_DAYS = 14;  // v1.3: Schwelle fuer Aufhol-Tonalitaet
    private const QUIET_START = 22;
    private const QUIET_END = 8;
    private const BATCH_SIZE = 30;

    private Database $db;
    private AiService $ai;
    private MailService $mail;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
        $this->mail = new MailService();
    }

    public function runForActiveLaunches(): array
    {
        $hour = (int)date('G');
        if ($hour < self::QUIET_END || $hour >= self::QUIET_START) {
            return ['skipped' => 'quiet_hours'];
        }

        $launches = $this->db->query(
            "SELECT * FROM launches
             WHERE status IN ('prelaunch','active','sold_out')
               AND prelaunch_starts_at <= NOW()
               AND ends_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)"
        );

        $totals = ['launches' => 0, 'sent' => 0, 'skipped' => 0, 'errors' => 0];
        foreach ($launches as $l) {
            $stats = $this->processLaunch($l);
            $totals['launches']++;
            $totals['sent']   += $stats['sent'];
            $totals['skipped']+= $stats['skipped'];
            $totals['errors'] += $stats['errors'];
        }
        return $totals;
    }

    private function processLaunch(object $l): array
    {
        $stats = ['sent' => 0, 'skipped' => 0, 'errors' => 0];

        $l = $this->refreshLaunchStatus($l);
        if (in_array($l->status, ['draft','closed'])) return $stats;

        $candidates = $this->db->query(
            "SELECT u.id, u.email, u.name, u.created_at AS joined_at
             FROM users u
             JOIN user_community_memberships ucm ON ucm.user_id = u.id
             WHERE ucm.webapp_id = ?
               AND u.email IS NOT NULL AND u.email != ''
               AND (ucm.muted = 0 OR ucm.muted IS NULL)
               AND u.id NOT IN (SELECT user_id FROM launch_purchases WHERE launch_id = ? AND user_id IS NOT NULL)
             ORDER BY u.created_at DESC
             LIMIT 500",
            [$l->webapp_id, $l->id]
        );
        if (empty($candidates)) return $stats;

        $remaining = max(0, (int)$l->seats_total - (int)$l->seats_sold);
        $sentThisTick = 0;

        foreach ($candidates as $u) {
            if ($sentThisTick >= self::BATCH_SIZE) break;

            $decision = $this->shouldSendNow((int)$l->id, (int)$u->id);
            if (!$decision['ok']) { $stats['skipped']++; continue; }

            $segment = $this->classifySegment($l, $u);

            // v1.3: Phase-Gate — fresh_join darf in BEIDEN Phasen senden (eigene Tonalitaet)
            if ($l->status === 'prelaunch' && !in_array($segment, ['warmup','engaged','fresh_join'])) {
                $stats['skipped']++;
                continue;
            }

            try {
                $mail = $this->generateMailWithAi($l, $u, $segment, $remaining);
                if (empty($mail['subject']) || empty($mail['body'])) {
                    $stats['skipped']++;
                    continue;
                }

                $headline = mb_substr(strip_tags($mail['subject']), 0, 80);
                $html = $this->wrapBody($headline, $mail['body'], $l->product_url ?? '');

                $ok = $this->mail->send(
                    $u->email,
                    $u->name ?: 'Mitglied',
                    $mail['subject'],
                    $html
                );

                if ($ok) {
                    $this->db->insert(
                        "INSERT INTO launch_mail_log (launch_id, user_id, segment, subject, body, sent_at)
                         VALUES (?, ?, ?, ?, ?, NOW())",
                        [$l->id, $u->id, $segment, mb_substr($mail['subject'], 0, 300), $mail['body']]
                    );
                    $stats['sent']++;
                    $sentThisTick++;
                } else {
                    $stats['errors']++;
                }
            } catch (\Throwable $e) {
                error_log("[LaunchMailEngine] launch={$l->id} user={$u->id}: " . $e->getMessage());
                $stats['errors']++;
            }
        }
        return $stats;
    }

    private function refreshLaunchStatus(object $l): object
    {
        $now = time();
        $status = $l->status;

        if ($status === 'draft') return $l;
        if ($now > strtotime($l->ends_at)) {
            $this->db->execute("UPDATE launches SET status='closed' WHERE id=?", [$l->id]);
            $l->status = 'closed';
            return $l;
        }
        if ((int)$l->seats_sold >= (int)$l->seats_total) {
            if ($status !== 'sold_out') {
                $this->db->execute("UPDATE launches SET status='sold_out' WHERE id=?", [$l->id]);
                $l->status = 'sold_out';
            }
            return $l;
        }
        if ($status === 'prelaunch' && $now >= strtotime($l->starts_at)) {
            $this->db->execute("UPDATE launches SET status='active' WHERE id=?", [$l->id]);
            $l->status = 'active';
        } elseif ($status === 'sold_out' && (int)$l->seats_sold < (int)$l->seats_total) {
            $this->db->execute("UPDATE launches SET status='active' WHERE id=?", [$l->id]);
            $l->status = 'active';
        }
        return $l;
    }

    private function shouldSendNow(int $launchId, int $userId): array
    {
        $row = $this->db->queryOne(
            "SELECT COUNT(*) AS total, MAX(sent_at) AS last_at
             FROM launch_mail_log WHERE launch_id=? AND user_id=?",
            [$launchId, $userId]
        );
        $total = (int)($row->total ?? 0);
        if ($total >= self::MAX_MAILS_PER_USER) return ['ok' => false, 'reason' => 'launch_max_reached'];
        if ($row->last_at && (time() - strtotime($row->last_at)) < self::COOLDOWN_HOURS * 3600) {
            return ['ok' => false, 'reason' => 'launch_cooldown'];
        }

        $globalRow = $this->db->queryOne(
            "SELECT COUNT(*) AS cnt FROM launch_mail_log
             WHERE user_id = ? AND sent_at > DATE_SUB(NOW(), INTERVAL 14 DAY)",
            [$userId]
        );
        if ((int)($globalRow->cnt ?? 0) >= self::GLOBAL_MAX_PER_14D) {
            return ['ok' => false, 'reason' => 'global_14d_max'];
        }

        return ['ok' => true];
    }

    /**
     * v1.3: fresh_join hat Vorrang fuer alle, die <14 Tage dabei sind —
     * AUSSER bei klaren Hot-Lead-Signalen (2+ Salespage-Besuche). Ein Mitglied,
     * das 2 Tage nach Beitritt schon 3x auf der Salespage war, ist nachweislich
     * heiss; den nicht zu erkennen waere ein Bug.
     */
    private function classifySegment(object $l, object $u): string
    {
        $visits = 0;
        if (!empty($l->product_url)) {
            $r = $this->db->queryOne(
                "SELECT COUNT(*) AS c FROM funnel_step_views WHERE webapp_id=? AND user_id=? AND visited_at > ?",
                [$l->webapp_id, $u->id, $l->prelaunch_starts_at]
            );
            $visits = (int)($r->c ?? 0);
        }

        // v1.3: fresh_join-Check VOR allen anderen Klassifikationen (ausser hot_lead)
        $daysSinceJoin = $this->daysSinceJoin($u);
        if ($visits >= 2) return 'hot_lead';
        if ($daysSinceJoin < self::FRESH_JOIN_DAYS) return 'fresh_join';

        $r = $this->db->queryOne(
            "SELECT (SELECT COUNT(*) FROM posts WHERE user_id=? AND webapp_id=? AND created_at > ?) AS p,
                    (SELECT COUNT(*) FROM comments WHERE user_id=? AND webapp_id=? AND created_at > ?) AS c",
            [$u->id, $l->webapp_id, $l->prelaunch_starts_at, $u->id, $l->webapp_id, $l->prelaunch_starts_at]
        );
        $engagement = (int)($r->p ?? 0) + (int)($r->c ?? 0);

        $r = $this->db->queryOne(
            "SELECT COUNT(*) AS sent, SUM(opened_at IS NOT NULL) AS opened
             FROM launch_mail_log WHERE launch_id=? AND user_id=?",
            [$l->id, $u->id]
        );
        $prevSent = (int)($r->sent ?? 0);
        $prevOpened = (int)($r->opened ?? 0);

        if ($visits >= 1) return 'warm_lead';
        if ($prevSent >= 2 && $prevOpened === 0) return 'silent';
        if ($engagement >= 2) return 'engaged';
        if ($prevSent === 0) return 'warmup';
        return 'standard';
    }

    private function daysSinceJoin(object $u): int
    {
        if (empty($u->joined_at)) return 999;
        $ts = strtotime($u->joined_at);
        if (!$ts) return 999;
        return (int)floor((time() - $ts) / 86400);
    }

    private function generateMailWithAi(object $l, object $u, string $segment, int $remaining): array
    {
        $tone = trim($l->tone ?? '');
        $product = trim($l->product_description ?? $l->name);
        $name = $u->name ?: 'Mitglied';
        $hoursLeft = max(0, (int)((strtotime($l->ends_at) - time()) / 3600));
        $daysSinceJoin = $this->daysSinceJoin($u);

        $phaseHint = match($l->status) {
            'prelaunch' => "Pre-Launch — kein Verkauf, nur Vorfreude/Klarheit. Launch beginnt am " . date('d.m.Y H:i', strtotime($l->starts_at)) . ".",
            'active'    => "Launch ist offen. {$remaining} von {$l->seats_total} Plaetzen frei. Endet in {$hoursLeft}h.",
            'sold_out'  => "Aktuelle Welle ausverkauft. KEIN Druck — Wartelisten-Hinweis.",
            default     => "",
        };

        // v1.3: fresh_join hat eigene, ruhige Tonalitaet
        $segmentHint = match($segment) {
            'hot_lead'  => "User hat Salespage mehrfach besucht aber nicht gekauft. Direkt aufs Zoegern eingehen, eine konkrete Frage stellen.",
            'warm_lead' => "User hat Salespage einmal besucht. Sanfter Reminder, Mehrwert vor Verkauf.",
            'silent'    => "User oeffnet nichts. Anderer Hook noetig — Subject muss neugierig machen, kurzer Body.",
            'engaged'   => "User ist aktiv in der Community. Wertschaetzung, persoenlicher Ton.",
            'warmup'    => "Erste Mail. Kein Verkauf — Vorfreude und Klarheit was kommt.",
            'fresh_join' => "Person ist erst seit {$daysSinceJoin} Tag(en) in der Community. KEIN Vorwissen voraussetzen. KEIN 'wie versprochen', KEIN 'du kennst mich ja', KEINE Insider-Sprache. Ruhig und einladend erklaeren, was am " . date('d.m.', strtotime($l->starts_at)) . " passiert. KEINE Knappheits-Sprache, KEIN Countdown-Druck. Subject: einladend statt draengend. Erwaehne kurz, dass die Person gerade erst dazugekommen ist.",
            default     => "Standard-Member.",
        };

        $system = "Du schreibst Launch-Mails fuer eine Community auf glulando.de.\n"
                . "Stil: persoenlich, ehrlich, kein Marketing-Geschwurbel, KEINE Emojis im Subject.\n"
                . "Sprache: Deutsch, du-Form.\n"
                . ($tone ? "Tonalitaet: {$tone}\n" : "")
                . "Antwort-Format: NUR ein JSON-Objekt, keine Erklaerung drumherum.\n"
                . "Format: {\"subject\":\"...\",\"body\":\"<p>...</p>\"}\n"
                . "Body als HTML mit <p>-Tags. Maximal 5 kurze Absaetze. Kein eigener CTA-Button — der wird automatisch angehaengt.";

        $user = "Empfaenger: {$name} (seit {$daysSinceJoin} Tag(en) in der Community)\n"
              . "Produkt/Angebot: {$product}\n"
              . "Phase: {$phaseHint}\n"
              . "Segment: {$segment} — {$segmentHint}\n"
              . "Plaetze frei: {$remaining}\n\n"
              . "Schreibe Subject + Body. NUR JSON.";

        $model = $this->ai->resolveModel((int)$l->webapp_id, 'coaching');
        $resp = $this->ai->chat($system, [['role'=>'user','content'=>$user]], $model, (int)$l->webapp_id, 0.8, 700);
        $content = $resp['content'] ?? '';

        if (preg_match('/\{.*\}/s', $content, $m)) $content = $m[0];
        $parsed = json_decode($content, true);
        if (!is_array($parsed)) return ['subject' => '', 'body' => ''];

        return [
            'subject' => trim($parsed['subject'] ?? ''),
            'body'    => trim($parsed['body'] ?? ''),
        ];
    }

    private function wrapBody(string $headline, string $body, string $ctaUrl): string
    {
        $ctaBlock = '';
        if (!empty($ctaUrl)) {
            $url = htmlspecialchars($ctaUrl);
            $ctaBlock = "<table role='presentation' cellspacing='0' cellpadding='0' style='margin:24px auto;'>"
                      . "<tr><td style='background-color:#4f46e5;border-radius:8px;padding:14px 28px;'>"
                      . "<a href='{$url}' style='color:#fff;text-decoration:none;font-weight:600;font-size:16px;'>Jetzt ansehen</a>"
                      . "</td></tr></table>";
        }

        $headlineSafe = htmlspecialchars($headline, ENT_QUOTES, 'UTF-8');

        return "<!DOCTYPE html><html><head><meta charset='utf-8'></head>
<body style='margin:0;padding:0;background-color:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,sans-serif;'>
<table role='presentation' width='100%' cellspacing='0' cellpadding='0' style='background-color:#f4f4f5;padding:32px 16px;'>
<tr><td align='center'>
    <table role='presentation' width='560' cellspacing='0' cellpadding='0' style='background-color:#fff;border-radius:8px;overflow:hidden;'>
        <tr><td style='background-color:#0f0f0f;padding:20px 24px;'>
            <span style='color:#e8c97a;font-size:20px;font-weight:700;'>glulando</span>
        </td></tr>
        <tr><td style='padding:32px 24px;'>
            <h1 style='margin:0 0 16px;font-size:22px;color:#1e293b;line-height:1.3;'>{$headlineSafe}</h1>
            <div style='font-size:15px;line-height:1.6;color:#475569;'>{$body}</div>
            {$ctaBlock}
        </td></tr>
    </table>
</td></tr>
</table>
</body></html>";
    }

    public static function recordPurchase(int $launchId, ?int $userId, string $email, int $amountCents, string $source, string $externalId = ''): bool
    {
        $db = Database::getInstance();
        try {
            $db->insert(
                "INSERT INTO launch_purchases (launch_id, user_id, email, amount_cents, source, external_id, purchased_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW())",
                [$launchId, $userId, $email, $amountCents, $source, $externalId ?: null]
            );
            $db->execute("UPDATE launches SET seats_sold = seats_sold + 1 WHERE id = ?", [$launchId]);
            return true;
        } catch (\Throwable $e) {
            error_log("[LaunchMailEngine] recordPurchase: " . $e->getMessage());
            return false;
        }
    }
}
