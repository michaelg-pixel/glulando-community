<?php
/**
 * AdminIntelligenceController v1.0
 * GET /api/v1/admin/intelligence
 * Sammelt echte Plattform-Daten und generiert datengetriebene,
 * nie-wiederholende Analyse fuer den Admin beim Login.
 * Kein Credit-Verbrauch — Platform-Feature.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class AdminIntelligenceController
{
    private Database $db;
    private AiService $ai;

    /** Welche Perspektive wird heute eingenommen? Wechselt taeglich. */
    private const FOCUS_POOL = [
        'growth'     => 'Analysiere Wachstums-Potenziale: neue Members, Aktivierungsrate, Conversion.',
        'retention'  => 'Fokus auf Retention: Wer ist inaktiv? Welche Members drohen zu churnen?',
        'revenue'    => 'Umsatz-Perspektive: Credit-Verbrauch, welche Features bringen Wert?',
        'content'    => 'Content-Luecken: Wo fehlen Kurse, Webinare oder Funnels fuer mehr Engagement?',
        'activity'   => 'Community-Health: Posts, Chats, Kurs-Fortschritt — was laeuft gut, was stockt?',
        'funnel'     => 'Funnel-Performance: Leads, Conversion-Schritte, wo springen User ab?',
        'quick_wins' => 'Quick-Wins heute: Was kannst du in 30 Minuten tun, um messbar vorwaerts zu kommen?',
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
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $snapshot = $this->collectSnapshot($wid);
        $focus    = $this->pickFocus();
        $prompt   = $this->buildPrompt($snapshot, $focus);
        $userName = $this->resolveUserName($user->sub);

        try {
            $model  = $this->ai->resolveModel($wid, 'coaching');
            $result = $this->ai->chat(
                $prompt,
                [['role' => 'user', 'content' => 'Erstelle jetzt meine personalisierte Analyse fuer '.$userName.'.']],
                $model,
                $wid,
                0.75,
                600
            );
            Response::success([
                'message'  => $result['content'],
                'focus'    => $focus['key'],
                'snapshot' => $snapshot['summary'],
                'model'    => $result['model'],
                'credits'  => ['used' => 0, 'balance' => $this->getCredits($wid)],
            ]);
        } catch (\Throwable $e) {
            error_log('AdminIntelligence error: ' . $e->getMessage());
            Response::error('KI-Analyse fehlgeschlagen.', 502);
        }
    }

    // ─── Daten sammeln ───────────────────────────────────────

    private function collectSnapshot(int $wid): array
    {
        $tid = $this->getTenantId($wid);
        $now = date('Y-m-d H:i:s');

        // Members
        $members = $this->db->queryOne(
            "SELECT COUNT(*) as total,
                    SUM(CASE WHEN created_at >= DATE_SUB(NOW(),INTERVAL 7 DAY) THEN 1 ELSE 0 END) as new_7d,
                    SUM(CASE WHEN created_at >= DATE_SUB(NOW(),INTERVAL 30 DAY) THEN 1 ELSE 0 END) as new_30d,
                    SUM(CASE WHEN last_login_at >= DATE_SUB(NOW(),INTERVAL 7 DAY) THEN 1 ELSE 0 END) as active_7d,
                    SUM(CASE WHEN last_login_at < DATE_SUB(NOW(),INTERVAL 14 DAY) OR last_login_at IS NULL THEN 1 ELSE 0 END) as inactive_14d
             FROM users WHERE tenant_id=? AND role IN ('member','free')",
            [$tid]
        );

        // Content
        $content = $this->db->queryOne(
            "SELECT
                (SELECT COUNT(*) FROM courses WHERE webapp_id=? AND status='published') as courses,
                (SELECT COUNT(*) FROM webinars WHERE webapp_id=?) as webinars,
                (SELECT COUNT(*) FROM vsls WHERE webapp_id=?) as vsls,
                (SELECT COUNT(*) FROM funnels WHERE webapp_id=?) as funnels,
                (SELECT COUNT(*) FROM landing_pages WHERE webapp_id=?) as landing_pages",
            [$wid,$wid,$wid,$wid,$wid]
        );

        // Activity (7 Tage)
        $activity = $this->db->queryOne(
            "SELECT
                (SELECT COUNT(*) FROM posts WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)) as posts_7d,
                (SELECT COUNT(*) FROM chat_messages WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)) as chats_7d,
                (SELECT COUNT(*) FROM course_progress WHERE updated_at>=DATE_SUB(NOW(),INTERVAL 7 DAY) AND course_id IN (SELECT id FROM courses WHERE webapp_id=?)) as course_progress_7d,
                (SELECT COUNT(*) FROM support_tickets WHERE webapp_id=? AND status='open') as open_tickets",
            [$wid,$wid,$wid,$wid]
        );

        // Credits
        $credits = $this->db->queryOne(
            "SELECT wc.balance,
                    COALESCE(SUM(CASE WHEN ct.type='usage' AND ct.created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY) THEN ABS(ct.amount) ELSE 0 END),0) as used_7d,
                    COALESCE(SUM(CASE WHEN ct.type='usage' AND ct.created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY) THEN ABS(ct.amount) ELSE 0 END),0) as used_30d
             FROM webapp_credits wc
             LEFT JOIN credit_transactions ct ON ct.webapp_id=wc.webapp_id
             WHERE wc.webapp_id=?
             GROUP BY wc.balance",
            [$wid]
        );

        // Top-Kurse Enrollment
        $topCourses = $this->db->query(
            "SELECT c.title, COUNT(DISTINCT cp.user_id) as enrolled,
                    AVG(cp.progress_percent) as avg_progress
             FROM courses c
             LEFT JOIN course_progress cp ON cp.course_id=c.id
             WHERE c.webapp_id=? AND c.status='published'
             GROUP BY c.id, c.title ORDER BY enrolled DESC LIMIT 3",
            [$wid]
        );

        // Funnel-Leads
        $funnelLeads = $this->db->queryOne(
            "SELECT COUNT(*) as total_leads,
                    SUM(CASE WHEN created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY) THEN 1 ELSE 0 END) as leads_7d
             FROM funnel_leads WHERE webapp_id=?",
            [$wid]
        );

        // Anomalien erkennen
        $anomalies = [];
        $balance = (int)($credits->balance ?? 0);
        if ($balance < 50)  $anomalies[] = 'Kritisch: Nur '.$balance.' Credits — bald keine KI-Features!';
        if ($balance === 0) $anomalies[] = 'DRINGEND: 0 Credits — KI-Features gesperrt.';
        if ((int)($activity->open_tickets ?? 0) > 0) $anomalies[] = (int)$activity->open_tickets.' offene Support-Tickets warten auf Antwort.';
        if ((int)($content->courses ?? 0) === 0) $anomalies[] = 'Kein veroeffentlichter Kurs — Members haben nichts zu konsumieren.';
        if ((int)($content->funnels ?? 0) === 0) $anomalies[] = 'Kein Funnel aktiv — kein automatischer Lead-Eingang.';
        if ((int)($members->inactive_14d ?? 0) > 0) $anomalies[] = (int)$members->inactive_14d.' Members seit 14+ Tagen inaktiv.';

        $courseLines = [];
        foreach (($topCourses ?: []) as $c) {
            $courseLines[] = $c->title.': '.(int)$c->enrolled.' Teilnehmer, '.round((float)$c->avg_progress).'% Durchschnitt';
        }

        $summary = [
            'members_total'       => (int)($members->total ?? 0),
            'members_new_7d'      => (int)($members->new_7d ?? 0),
            'members_active_7d'   => (int)($members->active_7d ?? 0),
            'members_inactive_14d'=> (int)($members->inactive_14d ?? 0),
            'courses'             => (int)($content->courses ?? 0),
            'webinars'            => (int)($content->webinars ?? 0),
            'funnels'             => (int)($content->funnels ?? 0),
            'posts_7d'            => (int)($activity->posts_7d ?? 0),
            'chats_7d'            => (int)($activity->chats_7d ?? 0),
            'open_tickets'        => (int)($activity->open_tickets ?? 0),
            'credits_balance'     => $balance,
            'credits_used_7d'     => (int)($credits->used_7d ?? 0),
            'leads_7d'            => (int)($funnelLeads->leads_7d ?? 0),
            'top_courses'         => $courseLines,
            'anomalies'           => $anomalies,
        ];

        return ['summary' => $summary, 'raw_courses' => $topCourses];
    }

    // ─── Fokus waehlen (taeglich rotierend) ─────────────────

    private function pickFocus(): array
    {
        $keys = array_keys(self::FOCUS_POOL);
        $idx  = (int)date('N') % count($keys); // Mo-So rotiert
        // Modifikator: Stunde fuegt Variation hinzu
        $idx  = ($idx + (int)floor(date('G') / 6)) % count($keys);
        $key  = $keys[$idx];
        return ['key' => $key, 'instruction' => self::FOCUS_POOL[$key]];
    }

    // ─── Prompt bauen ────────────────────────────────────────

    private function buildPrompt(array $snapshot, array $focus): string
    {
        $s   = $snapshot['summary'];
        $now = new \DateTime('now', new \DateTimeZone('Europe/Berlin'));
        $days = ['Sonntag','Montag','Dienstag','Mittwoch','Donnerstag','Freitag','Samstag'];
        $timeLabel = $days[(int)$now->format('w')].', '.$now->format('d.m.Y H:i');

        $dataBlock = implode("\n", [
            "=== LIVE PLATTFORM-DATEN ({$timeLabel}) ===",
            "Members: {$s['members_total']} gesamt | {$s['members_new_7d']} neu (7d) | {$s['members_active_7d']} aktiv (7d) | {$s['members_inactive_14d']} inaktiv (14d+)",
            "Content: {$s['courses']} Kurse | {$s['webinars']} Webinare | {$s['funnels']} Funnels",
            "Aktivitaet (7d): {$s['posts_7d']} Posts | {$s['chats_7d']} KI-Chats | {$s['leads_7d']} Funnel-Leads",
            "Support: {$s['open_tickets']} offene Tickets",
            "Credits: {$s['credits_balance']} Guthaben | {$s['credits_used_7d']} verbraucht (7d)",
            !empty($s['top_courses']) ? "Top-Kurse:\n- ".implode("\n- ", $s['top_courses']) : 'Keine veroeffentlichten Kurse.',
            !empty($s['anomalies']) ? "!!! PRIORITAETEN !!!\n- ".implode("\n- ", $s['anomalies']) : '',
        ]);

        $focusInstruction = $focus['instruction'];

        return <<<PROMPT
Du bist ein Business-Intelligence-Assistent fuer einen Online-Coach/Creator.
Deine Aufgabe: Eine kurze, personalisierte Analyse beim Admin-Login generieren.

REGELN:
- Antworte auf Deutsch, du-Form.
- KEINE generischen Floskeln wie "Willkommen zurueck!" oder immer dieselben Phrasen.
- Beziehe dich KONKRET auf die Zahlen — nenne echte Werte aus den Daten.
- Wenn Anomalien vorliegen, diese ZUERST nennen (direkt, ohne Drama).
- Danach: {$focusInstruction}
- Schluss: 2-3 Aktions-Vorschlaege als ##ACTIONS##[{"label":"...","action":"navigate","target":"ROUTE"}]##ACTIONS##
- Erlaubte Routen: /admin/members, /admin/courses, /admin/funnels, /admin/credits, /admin/analytics, /admin/support, /admin/webinars, /admin/push, /admin/rag, /admin/integrations, /admin/behavioral, /admin/contentflow
- Wenn action="followup" statt navigate: target ist ein Folgeprompt-Text.
- Laenge: max 4 kurze Absaetze + die Aktions-Zeile. Kein Markdown-Ueberschriften-Spam.

{$dataBlock}
PROMPT;
    }

    // ─── Helpers ─────────────────────────────────────────────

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
        $row = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
        return (int)($row->balance ?? 0);
    }
}
