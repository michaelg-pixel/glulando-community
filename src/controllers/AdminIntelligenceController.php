<?php
/**
 * AdminIntelligenceController v3.2
 * v3.2: BUG-FIXES aus ADMIN_HOME_BUGAUDIT_20260327:
 *       KI-9:  Credit-Tracking bei Live-Analyse
 *       KI-10: Smart Focus basierend auf Anomalien statt deterministisch
 *       KI-11: Gestern-Hinweis bei altem Briefing
 *       KI-12: COALESCE fuer NULL Credits bei LEFT JOIN
 * v3.1: Akzeptiert ?webapp_id= Query-Parameter fuer Community-Switch
 * v3.0: Multi-Briefing (morning/midday/evening) + Zeitfenster-Erkennung
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class AdminIntelligenceController
{
    private Database $db;
    private AiService $ai;

    private const FOCUS_POOL = [
        'growth'     => 'Analysiere Wachstums-Potenziale: neue Members, Aktivierungsrate, Conversion.',
        'retention'  => 'Fokus auf Retention: Wer ist inaktiv? Welche Members drohen zu churnen?',
        'revenue'    => 'Umsatz-Perspektive: Credit-Verbrauch, welche Features bringen Wert?',
        'content'    => 'Content-Luecken: Wo fehlen Kurse, Webinare oder Funnels?',
        'activity'   => 'Community-Health: Posts, Chats, Kurs-Fortschritt.',
        'funnel'     => 'Funnel-Performance: Leads, Conversion, Drop-offs.',
        'quick_wins' => 'Quick-Wins: Was kann in 30 Minuten messbar vorwaerts bringen?',
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    public function analyze(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }

        $wid = !empty($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : ($GLOBALS['webapp_id'] ?? null);
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $webapp = $this->db->queryOne("SELECT name, emoji FROM webapps WHERE id = ?", [$wid]);
        $communityName = $webapp ? (($webapp->emoji ?? '') . ' ' . $webapp->name) : '';

        $briefing = $this->getStoredBriefing($wid);
        if ($briefing) {
            $snapshot = json_decode($briefing->snapshot_json, true) ?: [];
            $typeLabels = ['morning' => 'Morgen-Briefing', 'midday' => 'Mittags-Update', 'evening' => 'Abend-Zusammenfassung'];
            $label = $typeLabels[$briefing->briefing_type] ?? 'Briefing';
            if ($communityName) $label .= ' — ' . trim($communityName);

            // KI-11 FIX: Gestern-Hinweis wenn Briefing von gestern
            if (!empty($briefing->is_yesterday)) {
                $label .= ' (Gestern)';
            }

            Response::success([
                'message'        => $briefing->briefing_text,
                'focus'          => 'daily_briefing',
                'briefing_type'  => $briefing->briefing_type,
                'briefing_label' => $label,
                'snapshot'       => $snapshot,
                'model'          => $briefing->model_used,
                'source'         => $briefing->is_yesterday ? 'stored_yesterday' : 'stored',
                'community_name' => trim($communityName),
                'credits'        => ['used' => 0, 'balance' => $this->getCredits($wid)],
            ]);
            return;
        }

        $this->liveAnalyze($user, $wid, $communityName);
    }

    /**
     * KI-11 FIX: Markiert gestern-Briefings mit is_yesterday Flag
     */
    private function getStoredBriefing(int $wid): ?object
    {
        $currentType = $this->detectCurrentType();

        $exact = $this->db->queryOne(
            "SELECT briefing_text, snapshot_json, model_used, briefing_type
             FROM admin_daily_briefings
             WHERE webapp_id = ? AND briefing_date = CURDATE() AND briefing_type = ?",
            [$wid, $currentType]
        );
        if ($exact) { $exact->is_yesterday = false; return $exact; }

        $todayAny = $this->db->queryOne(
            "SELECT briefing_text, snapshot_json, model_used, briefing_type
             FROM admin_daily_briefings
             WHERE webapp_id = ? AND briefing_date = CURDATE()
             ORDER BY FIELD(briefing_type, 'evening', 'midday', 'morning') LIMIT 1",
            [$wid]
        );
        if ($todayAny) { $todayAny->is_yesterday = false; return $todayAny; }

        $yesterday = $this->db->queryOne(
            "SELECT briefing_text, snapshot_json, model_used, briefing_type
             FROM admin_daily_briefings
             WHERE webapp_id = ? AND briefing_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY)
             ORDER BY FIELD(briefing_type, 'evening', 'midday', 'morning') LIMIT 1",
            [$wid]
        );
        if ($yesterday) { $yesterday->is_yesterday = true; return $yesterday; }

        return null;
    }

    private function detectCurrentType(): string
    {
        $hour = (int) (new \DateTime('now', new \DateTimeZone('Europe/Berlin')))->format('G');
        if ($hour >= 17) return 'evening';
        if ($hour >= 11) return 'midday';
        return 'morning';
    }

    /**
     * KI-9 FIX: Credit-Verbrauch aus AiService::chat() Response durchreichen
     */
    private function liveAnalyze(object $user, int $wid, string $communityName = ''): void
    {
        $snapshot = $this->collectSnapshot($wid);
        $focus    = $this->pickFocus($snapshot['summary']);
        $prompt   = $this->buildPrompt($snapshot, $focus, $communityName);
        $userName = $this->resolveUserName($user->sub ?? ($user->id ?? 0));

        try {
            $model  = $this->ai->resolveModel($wid, 'coaching');
            $result = $this->ai->chat(
                $prompt,
                [['role' => 'user', 'content' => 'Erstelle jetzt meine personalisierte Analyse fuer ' . $userName . ($communityName ? ' (Community: ' . $communityName . ')' : '') . '.']],
                $model, $wid, 0.75, 600
            );

            // KI-9 FIX: Credits aus AiService-Response extrahieren
            $creditsUsed = (int)($result['credits_used'] ?? $result['usage']['credits'] ?? 0);

            $label = 'Live-Analyse';
            if ($communityName) $label .= ' — ' . trim($communityName);

            Response::success([
                'message'        => $result['content'],
                'focus'          => $focus['key'],
                'briefing_type'  => $this->detectCurrentType(),
                'briefing_label' => $label,
                'snapshot'       => $snapshot['summary'],
                'model'          => $result['model'],
                'source'         => 'live',
                'community_name' => trim($communityName),
                'credits'        => ['used' => $creditsUsed, 'balance' => $this->getCredits($wid)],
            ]);
        } catch (\Throwable $e) {
            error_log('AdminIntelligence error: ' . $e->getMessage());
            $s = $snapshot['summary'];
            $msg = ($communityName ? trim($communityName) . ': ' : '') .
                   "{$s['members_total']} Members ({$s['members_active_7d']} aktiv), {$s['credits_balance']} Credits, {$s['courses']} Kurse.";
            if (!empty($s['anomalies'])) $msg .= " Prioritaeten: " . implode(', ', $s['anomalies']);
            $label = 'Status';
            if ($communityName) $label .= ' — ' . trim($communityName);
            Response::success([
                'message'        => $msg,
                'focus'          => 'fallback',
                'briefing_type'  => $this->detectCurrentType(),
                'briefing_label' => $label,
                'snapshot'       => $s,
                'model'          => 'none',
                'source'         => 'fallback',
                'community_name' => trim($communityName),
                'credits'        => ['used' => 0, 'balance' => $this->getCredits($wid)],
            ]);
        }
    }

    /**
     * KI-12 FIX: COALESCE fuer NULL-sichere Credits-Abfrage
     */
    private function collectSnapshot(int $wid): array
    {
        $tid = $this->getTenantId($wid);
        $members = $this->db->queryOne(
            "SELECT COUNT(*) as total,
                    SUM(CASE WHEN created_at >= DATE_SUB(NOW(),INTERVAL 7 DAY) THEN 1 ELSE 0 END) as new_7d,
                    SUM(CASE WHEN last_login_at >= DATE_SUB(NOW(),INTERVAL 7 DAY) THEN 1 ELSE 0 END) as active_7d,
                    SUM(CASE WHEN last_login_at < DATE_SUB(NOW(),INTERVAL 14 DAY) OR last_login_at IS NULL THEN 1 ELSE 0 END) as inactive_14d
             FROM users WHERE tenant_id=? AND role IN ('member','free')", [$tid]
        );
        $content = $this->db->queryOne(
            "SELECT (SELECT COUNT(*) FROM courses WHERE webapp_id=? AND status='published') as courses,
                    (SELECT COUNT(*) FROM webinars WHERE webapp_id=?) as webinars,
                    (SELECT COUNT(*) FROM funnels WHERE webapp_id=?) as funnels",
            [$wid, $wid, $wid]
        );
        $activity = $this->db->queryOne(
            "SELECT (SELECT COUNT(*) FROM posts WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)) as posts_7d,
                    (SELECT COUNT(*) FROM chat_messages WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)) as chats_7d,
                    (SELECT COUNT(*) FROM support_tickets WHERE webapp_id=? AND status='open') as open_tickets",
            [$wid, $wid, $wid]
        );

        // KI-12 FIX: Separate Queries statt fragiler LEFT JOIN
        $creditRow = $this->db->queryOne(
            "SELECT COALESCE(balance, 0) as balance FROM webapp_credits WHERE webapp_id = ?",
            [$wid]
        );
        $creditUsage = $this->db->queryOne(
            "SELECT COALESCE(SUM(ABS(amount)), 0) as used_7d
             FROM credit_transactions
             WHERE webapp_id = ? AND type = 'usage' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            [$wid]
        );

        $balance = (int)($creditRow->balance ?? 0);
        $used7d  = (int)($creditUsage->used_7d ?? 0);

        $anomalies = [];
        if ($balance > 0 && $balance < 50) $anomalies[] = 'Nur ' . $balance . ' Credits!';
        if ($balance === 0) $anomalies[] = '0 Credits.';
        if ((int)($activity->open_tickets ?? 0) > 0) $anomalies[] = (int)$activity->open_tickets . ' offene Tickets.';
        $inactive = (int)($members->inactive_14d ?? 0);
        if ($inactive > 0) $anomalies[] = $inactive . ' Members 14d+ inaktiv.';

        return ['summary' => [
            'members_total'        => (int)($members->total ?? 0),
            'members_new_7d'       => (int)($members->new_7d ?? 0),
            'members_active_7d'    => (int)($members->active_7d ?? 0),
            'members_inactive_14d' => $inactive,
            'courses'              => (int)($content->courses ?? 0),
            'webinars'             => (int)($content->webinars ?? 0),
            'funnels'              => (int)($content->funnels ?? 0),
            'posts_7d'             => (int)($activity->posts_7d ?? 0),
            'chats_7d'             => (int)($activity->chats_7d ?? 0),
            'open_tickets'         => (int)($activity->open_tickets ?? 0),
            'credits_balance'      => $balance,
            'credits_used_7d'      => $used7d,
            'anomalies'            => $anomalies,
        ]];
    }

    /**
     * KI-10 FIX: Smart Focus basierend auf echten Anomalien
     * Prioritaet: Credits kritisch → Retention → Revenue → Content → Fallback rotierend
     */
    private function pickFocus(array $summary = []): array
    {
        // Datenbasierte Priorisierung
        if (!empty($summary)) {
            $balance  = $summary['credits_balance'] ?? 999;
            $inactive = $summary['members_inactive_14d'] ?? 0;
            $total    = $summary['members_total'] ?? 0;
            $courses  = $summary['courses'] ?? 0;
            $funnels  = $summary['funnels'] ?? 0;
            $posts    = $summary['posts_7d'] ?? 0;

            // Credits kritisch → Revenue-Fokus
            if ($balance < 20) {
                return ['key' => 'revenue', 'instruction' => self::FOCUS_POOL['revenue']];
            }

            // Viele Inaktive (>30%) → Retention
            if ($total > 0 && $inactive / $total > 0.3) {
                return ['key' => 'retention', 'instruction' => self::FOCUS_POOL['retention']];
            }

            // Keine Kurse und keine Funnels → Content
            if ($courses === 0 && $funnels === 0) {
                return ['key' => 'content', 'instruction' => self::FOCUS_POOL['content']];
            }

            // Wenig Community-Aktivitaet → Activity
            if ($total > 5 && $posts < 3) {
                return ['key' => 'activity', 'instruction' => self::FOCUS_POOL['activity']];
            }

            // Keine Funnels → Funnel-Fokus
            if ($funnels === 0 && $courses > 0) {
                return ['key' => 'funnel', 'instruction' => self::FOCUS_POOL['funnel']];
            }
        }

        // Fallback: Rotation (altes Verhalten)
        $keys = array_keys(self::FOCUS_POOL);
        $idx  = ((int)date('N') + (int)floor((int)date('G') / 6)) % count($keys);
        $key  = $keys[$idx];
        return ['key' => $key, 'instruction' => self::FOCUS_POOL[$key]];
    }

    private function buildPrompt(array $snapshot, array $focus, string $communityName = ''): string
    {
        $s   = $snapshot['summary'];
        $now = new \DateTime('now', new \DateTimeZone('Europe/Berlin'));
        $days = ['Sonntag','Montag','Dienstag','Mittwoch','Donnerstag','Freitag','Samstag'];
        $timeLabel = $days[(int)$now->format('w')] . ', ' . $now->format('d.m.Y H:i');

        $lines = [
            "=== LIVE DATEN ({$timeLabel})" . ($communityName ? " — {$communityName}" : '') . " ===",
            "Members: {$s['members_total']} gesamt | {$s['members_new_7d']} neu (7d) | {$s['members_active_7d']} aktiv (7d) | {$s['members_inactive_14d']} inaktiv (14d+)",
            "Content: {$s['courses']} Kurse | {$s['webinars']} Webinare | {$s['funnels']} Funnels",
            "Aktivitaet (7d): {$s['posts_7d']} Posts | {$s['chats_7d']} KI-Chats",
            "Credits: {$s['credits_balance']} Guthaben | {$s['credits_used_7d']} verbraucht (7d)",
            !empty($s['anomalies']) ? "PRIORITAETEN: " . implode(' | ', $s['anomalies']) : '',
        ];

        $dataBlock = implode("\n", array_filter($lines));
        $communityCtx = $communityName ? " Du analysierst die Community '{$communityName}'." : '';

        return "Du bist ein Business-Intelligence-Assistent.{$communityCtx} Kurze, personalisierte Analyse.\n"
            . "Deutsch, du-Form. Konkrete Zahlen. Anomalien zuerst. {$focus['instruction']}\n"
            . "Max 4 kurze Abschnitte. Abschluss: 2-3 ##ACTIONS##-Chips.\n"
            . "Erlaubte Routen: /admin/members, /admin/courses, /admin/funnels, /admin/credits, /admin/analytics, /admin/support\n\n"
            . $dataBlock;
    }

    private function getTenantId(int $wid): ?int
    {
        $row = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = ?", [$wid]);
        return $row ? (int)$row->tenant_id : null;
    }

    private function resolveUserName(int $userId): string
    {
        $u = $this->db->queryOne("SELECT name, first_name FROM users WHERE id = ?", [$userId]);
        return $u->first_name ?? ($u->name ?? 'Admin');
    }

    private function getCredits(int $wid): int
    {
        $row = $this->db->queryOne("SELECT COALESCE(balance, 0) as balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
        return (int)($row->balance ?? 0);
    }
}
