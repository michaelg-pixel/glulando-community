<?php
/**
 * glulando.de — CommunityInsightsService v1.1 (22.08.2026)
 * Bedarfsanalyse: "Was wollen meine Member — welche Themen, welche Kurse,
 * was koennte ich verkaufen?" Sammelt echte Member-Aeusserungen der letzten
 * 30 Tage (Posts, Kommentare, KI-Chat, Support-Betreffs), 1 KI-Call,
 * Ergebnis in `community_insights` (1 Datensatz je Woche).
 * DSGVO: nur Inhalte, KEINE Namen/Mails/IDs an die KI. KI-eigene Inhalte
 * (Experten/Fake-Member) werden ausgeschlossen.
 *
 * v1.1 (22.08.2026): + UMFRAGE-ERGEBNISSE als Signalquelle.
 *       Umfragen sind das haerteste Bedarfs-Signal einer Community: ein Klick
 *       ist eine bewusste Entscheidung, waehrend Posts/Kommentare nur die
 *       lautesten Mitglieder abbilden. Bisher wurden Poll-Votes ueberhaupt
 *       nicht ausgewertet. Jetzt: aktive + abgelaufene Umfragen der letzten
 *       POLL_WINDOW_DAYS (90) Tage inkl. Stimmenverteilung je Option gehen
 *       als eigener Block in den KI-Prompt, mit Hinweis auf hoehere
 *       Gewichtung. Nur Umfragen mit mindestens einer Stimme.
 *       Rein additiv — bestehende Quellen, Speicherung und Schema unveraendert.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CommunityInsightsService
{
    private Database $db;

    private const WINDOW_DAYS = 30;  // Analysefenster
    private const MAX_ITEMS   = 50;  // Schnipsel je Quelle (Token-Limit)
    private const MAX_LEN     = 240; // Zeichen je Schnipsel
    private const MIN_SAMPLE  = 5;   // darunter keine Analyse

    /** v1.1: Umfragen laufen laenger als der 30-Tage-Textzyklus. */
    private const POLL_WINDOW_DAYS = 90;
    private const MAX_POLLS        = 10;

    public function __construct() { $this->db = Database::getInstance(); }

    /** @return array|null null = uebersprungen (schon vorhanden / Webapp weg) */
    public function generate(int $wid, bool $force = false): ?array
    {
        $period = date('Y-m-d', strtotime('monday this week'));

        if (!$force) {
            $exists = $this->db->queryOne(
                "SELECT id FROM community_insights WHERE webapp_id = ? AND period_start = ?",
                [$wid, $period]
            );
            if ($exists) return null;
        }

        $app = $this->db->queryOne(
            "SELECT id, tenant_id, name, niche FROM webapps WHERE id = ?", [$wid]
        );
        if (!$app) return null;

        $stats  = $this->collectStats($wid, (int)($app->tenant_id ?? 0));
        $sample = $this->collectSample($wid);

        $count = count($sample['posts']) + count($sample['comments'])
               + count($sample['chats']) + count($sample['tickets'])
               + count($sample['polls']); // v1.1

        if ($count < self::MIN_SAMPLE) {
            return $this->store($wid, $period, $stats, $sample, null,
                'Zu wenig Member-Aktivitaet fuer eine Analyse ('
                . $count . ' Beitraege in ' . self::WINDOW_DAYS . ' Tagen). '
                . 'Sobald mehr echte Member posten oder fragen, entsteht hier eine Auswertung.',
                'insufficient');
        }

        $result = $this->askAi($wid, $app, $stats, $sample);
        if (!$result) {
            return $this->store($wid, $period, $stats, $sample, null,
                'KI-Analyse fehlgeschlagen. Bitte spaeter erneut versuchen.', 'failed');
        }

        return $this->store($wid, $period, $stats, $sample, $result,
            (string)($result['zusammenfassung'] ?? ''), 'ok');
    }

    private function collectStats(int $wid, int $tid): array
    {
        $s = ['members_total' => 0, 'members_new_30d' => 0, 'members_active_7d' => 0,
              'posts_30d' => 0, 'comments_30d' => 0, 'member_posts_30d' => 0];

        try {
            $s['members_total'] = (int)($this->db->queryOne(
                "SELECT COUNT(*) c FROM users WHERE tenant_id = ? AND role IN ('member','free')",
                [$tid])->c ?? 0);
            $s['members_new_30d'] = (int)($this->db->queryOne(
                "SELECT COUNT(*) c FROM users WHERE tenant_id = ? AND role IN ('member','free')
                   AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", [$tid])->c ?? 0);
            $s['members_active_7d'] = (int)($this->db->queryOne(
                "SELECT COUNT(*) c FROM users WHERE tenant_id = ? AND role IN ('member','free')
                   AND last_login_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$tid])->c ?? 0);
        } catch (\Throwable $e) { error_log('[Insights] stats users: ' . $e->getMessage()); }

        try {
            $s['posts_30d'] = (int)($this->db->queryOne(
                "SELECT COUNT(*) c FROM posts WHERE webapp_id = ?
                   AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", [$wid])->c ?? 0);
            $s['member_posts_30d'] = (int)($this->db->queryOne(
                "SELECT COUNT(*) c FROM posts WHERE webapp_id = ?
                   AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                   AND fake_member_id IS NULL AND is_ai_generated = 0", [$wid])->c ?? 0);
            $s['comments_30d'] = (int)($this->db->queryOne(
                "SELECT COUNT(*) c FROM comments c JOIN posts p ON p.id = c.post_id
                  WHERE p.webapp_id = ? AND c.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
                [$wid])->c ?? 0);
        } catch (\Throwable $e) { error_log('[Insights] stats posts: ' . $e->getMessage()); }

        return $s;
    }

    private function collectSample(int $wid): array
    {
        $d = self::WINDOW_DAYS; $lim = self::MAX_ITEMS;
        $out = ['posts' => [], 'comments' => [], 'chats' => [], 'tickets' => [],
                'courses' => [], 'polls' => []];

        $out['posts'] = $this->pluck(
            "SELECT content FROM posts
              WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL {$d} DAY)
                AND fake_member_id IS NULL AND is_ai_generated = 0 AND archived_at IS NULL
                AND content IS NOT NULL AND CHAR_LENGTH(content) > 15
              ORDER BY created_at DESC LIMIT {$lim}", [$wid]);

        $out['comments'] = $this->pluck(
            "SELECT c.content FROM comments c JOIN posts p ON p.id = c.post_id
              WHERE p.webapp_id = ? AND c.created_at >= DATE_SUB(NOW(), INTERVAL {$d} DAY)
                AND c.fake_member_id IS NULL AND c.is_ai_reply = 0
                AND CHAR_LENGTH(c.content) > 15
              ORDER BY c.created_at DESC LIMIT {$lim}", [$wid]);

        $out['chats'] = $this->pluck(
            "SELECT content FROM chat_messages
              WHERE webapp_id = ? AND role = 'user'
                AND created_at >= DATE_SUB(NOW(), INTERVAL {$d} DAY)
                AND CHAR_LENGTH(content) > 10
              ORDER BY created_at DESC LIMIT {$lim}", [$wid]);

        $out['tickets'] = $this->pluck(
            "SELECT subject AS content FROM support_tickets
              WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL {$d} DAY)
              ORDER BY created_at DESC LIMIT 30", [$wid]);

        $out['courses'] = $this->pluck(
            "SELECT title AS content FROM courses
              WHERE webapp_id = ? AND status = 'published' ORDER BY id DESC LIMIT 30", [$wid]);

        $out['polls'] = $this->collectPolls($wid); // v1.1

        return $out;
    }

    /**
     * v1.1: Umfragen + Stimmenverteilung als lesbare Zeilen.
     * Format: "Frage? | Option A: 7 (58%), Option B: 5 (42%) | 12 Stimmen"
     * Nur Umfragen mit mindestens einer Stimme — leere Umfragen sind kein Signal.
     */
    private function collectPolls(int $wid): array
    {
        $d = self::POLL_WINDOW_DAYS; $lim = self::MAX_POLLS;
        try {
            $rows = $this->db->query(
                "SELECT id, metadata FROM posts
                  WHERE webapp_id = ? AND archived_at IS NULL
                    AND metadata IS NOT NULL
                    AND JSON_EXTRACT(metadata, '$.poll') IS NOT NULL
                    AND created_at >= DATE_SUB(NOW(), INTERVAL {$d} DAY)
                  ORDER BY created_at DESC LIMIT {$lim}", [$wid]) ?: [];
        } catch (\Throwable $e) {
            error_log('[Insights] polls: ' . $e->getMessage());
            return [];
        }

        $out = [];
        foreach ($rows as $r) {
            $meta = json_decode((string)($r->metadata ?? ''), true);
            $poll = is_array($meta) ? ($meta['poll'] ?? null) : null;
            if (!$poll || empty($poll['options']) || !is_array($poll['options'])) continue;

            $opts = array_values($poll['options']);
            $counts = array_fill(0, count($opts), 0);

            try {
                $vr = $this->db->query(
                    "SELECT option_idx, COUNT(*) AS c FROM post_poll_votes
                      WHERE post_id = ? GROUP BY option_idx", [(int)$r->id]) ?: [];
            } catch (\Throwable $e) { continue; }

            foreach ($vr as $v) {
                $i = (int)$v->option_idx;
                if ($i >= 0 && $i < count($counts)) $counts[$i] = (int)$v->c;
            }

            $total = array_sum($counts);
            if ($total < 1) continue;

            $parts = [];
            foreach ($opts as $i => $o) {
                $c = $counts[$i];
                $p = (int)round(($c / $total) * 100);
                $parts[] = mb_substr(trim(strip_tags((string)$o)), 0, 80) . ": {$c} ({$p}%)";
            }

            $q = trim(strip_tags((string)($poll['question'] ?? 'Umfrage')));
            $out[] = mb_substr($q, 0, 200) . ' | ' . implode(', ', $parts)
                   . ' | ' . $total . ' Stimmen';
        }
        return $out;
    }

    /** @return string[] bereinigte, gekuerzte Textschnipsel */
    private function pluck(string $sql, array $params): array
    {
        try { $rows = $this->db->query($sql, $params) ?: []; }
        catch (\Throwable $e) { error_log('[Insights] pluck: ' . $e->getMessage()); return []; }

        $out = [];
        foreach ($rows as $r) {
            $t = trim(strip_tags((string)($r->content ?? '')));
            $t = preg_replace('/\s+/u', ' ', $t);
            $t = preg_replace('#https?://\S+#i', '[link]', $t);
            if ($t === '') continue;
            $out[] = mb_substr($t, 0, self::MAX_LEN);
        }
        return $out;
    }

    private function askAi(int $wid, object $app, array $stats, array $sample): ?array
    {
        $system = "Du bist Community-Analyst fuer eine deutschsprachige Online-Community. "
            . "Analysiere ausschliesslich die gelieferten Original-Aeusserungen der Mitglieder. "
            . "Erfinde nichts, interpretiere nicht ueber die Datenlage hinaus. "
            . "Verboten: Gesundheits-/Heilversprechen (HWG), Einkommensversprechen, "
            . "erfundene Zahlen oder erfundene Zitate (UWG Paragraf 5). "
            . "Antworte AUSSCHLIESSLICH mit gueltigem JSON, ohne Markdown, ohne Vorwort.";

        $schema = '{"top_themen":[{"thema":"","warum":"","haeufigkeit":"hoch|mittel|niedrig"}],'
            . '"offene_fragen":[""],"kaufsignale":[""],'
            . '"kurs_ideen":[{"titel":"","zielgruppe":"","begruendung":""}],'
            . '"produkt_ideen":[{"titel":"","typ":"","begruendung":""}],'
            . '"naechste_schritte":[""],"zusammenfassung":""}';

        $user = "COMMUNITY: " . ($app->name ?? '-') . "\n"
            . "NISCHE: " . ($app->niche ?: 'unbekannt') . "\n"
            . "ZAHLEN (30 Tage): " . json_encode($stats, JSON_UNESCAPED_UNICODE) . "\n\n"
            . $this->block('UMFRAGE-ERGEBNISSE (echte Abstimmungen — staerkstes Bedarfssignal, hoeher gewichten als Einzelaeusserungen; bei unter 5 Stimmen nur als Tendenz behandeln)', $sample['polls'])
            . $this->block('MEMBER-POSTS', $sample['posts'])
            . $this->block('MEMBER-KOMMENTARE', $sample['comments'])
            . $this->block('FRAGEN AN DEN KI-COACH', $sample['chats'])
            . $this->block('SUPPORT-BETREFFS', $sample['tickets'])
            . $this->block('BEREITS VORHANDENE KURSE (nicht doppelt vorschlagen)', $sample['courses'])
            . "\nAUFGABE:\n"
            . "1. top_themen: max. 5 Themen, die die Mitglieder wirklich beschaeftigen.\n"
            . "2. offene_fragen: max. 5 Fragen, die haeufig auftauchen.\n"
            . "3. kaufsignale: max. 5 konkrete Hinweise auf Zahlungsbereitschaft (nur wenn belegt, sonst leeres Array).\n"
            . "4. kurs_ideen: max. 3 Kurse, die auf der Datenlage basieren und noch nicht existieren. "
            . "Wenn eine Umfrage eine klare Mehrheitsoption zeigt, muss mindestens eine Kursidee genau dieses Problem loesen.\n"
            . "5. produkt_ideen: max. 3 weitere Angebote (typ z.B. Vorlage, Tool, Gruppen-Coaching, Affiliate-Produkt).\n"
            . "6. naechste_schritte: max. 3 konkrete Handlungen fuer diese Woche. "
            . "Beziehe dich, wo moeglich, auf die Umfrage-Ergebnisse (z.B. Folge-Post, Freebie oder Kursmodul zur meistgewaehlten Option).\n"
            . "7. zusammenfassung: max. 3 Saetze Klartext fuer den Admin. "
            . "Nenne darin das Ergebnis der wichtigsten Umfrage, falls vorhanden.\n"
            . "Wenn ein Punkt nicht belegbar ist: leeres Array. Lieber weniger als erfunden.\n\n"
            . "JSON-Schema (exakt diese Schluessel):\n" . $schema;

        try {
            $parsed = AiServiceHelper::callJson($wid, $system, $user, 0.4);
        } catch (\Throwable $e) {
            error_log('[Insights] ai: ' . $e->getMessage());
            return null;
        }
        if (!is_array($parsed) || empty($parsed)) return null;

        foreach (['top_themen','offene_fragen','kaufsignale','kurs_ideen','produkt_ideen','naechste_schritte'] as $k) {
            if (!isset($parsed[$k]) || !is_array($parsed[$k])) $parsed[$k] = [];
        }
        $parsed['zusammenfassung'] = (string)($parsed['zusammenfassung'] ?? '');
        return $parsed;
    }

    private function block(string $title, array $items): string
    {
        if (empty($items)) return '';
        return "--- {$title} (" . count($items) . ") ---\n- " . implode("\n- ", $items) . "\n\n";
    }

    private function store(int $wid, string $period, array $stats, array $sample,
                           ?array $result, string $summary, string $status): array
    {
        $questions = 0;
        foreach (array_merge($sample['posts'], $sample['comments'], $sample['chats']) as $t) {
            if (str_contains($t, '?')) $questions++;
        }

        /* v1.1: Umfragen-Anzahl in stats_json mitschreiben, damit im Admin
           sichtbar ist, worauf die Analyse beruht. */
        $stats['polls_analyzed'] = count($sample['polls'] ?? []);

        $this->db->execute(
            "INSERT INTO community_insights
               (webapp_id, period_start, sample_posts, sample_comments, sample_questions,
                stats_json, result_json, summary_text, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE
               sample_posts = VALUES(sample_posts), sample_comments = VALUES(sample_comments),
               sample_questions = VALUES(sample_questions), stats_json = VALUES(stats_json),
               result_json = VALUES(result_json), summary_text = VALUES(summary_text),
               status = VALUES(status), is_read = 0, updated_at = NOW()",
            [$wid, $period, count($sample['posts']), count($sample['comments']), $questions,
             json_encode($stats, JSON_UNESCAPED_UNICODE),
             $result ? json_encode($result, JSON_UNESCAPED_UNICODE) : null,
             $summary, $status]
        );

        return ['period_start' => $period, 'status' => $status,
                'stats' => $stats, 'result' => $result, 'summary' => $summary];
    }

    public function getLatest(int $wid): ?array
    {
        $row = $this->db->queryOne(
            "SELECT * FROM community_insights WHERE webapp_id = ?
              ORDER BY period_start DESC LIMIT 1", [$wid]);
        return $row ? $this->hydrate($row) : null;
    }

    public function getList(int $wid, int $limit = 12): array
    {
        $limit = max(1, min(52, $limit));
        $rows = $this->db->query(
            "SELECT id, period_start, summary_text, status, is_read, created_at
               FROM community_insights WHERE webapp_id = ?
              ORDER BY period_start DESC LIMIT {$limit}", [$wid]) ?: [];
        return array_map(fn($r) => [
            'id' => (int)$r->id, 'period_start' => $r->period_start,
            'summary' => (string)($r->summary_text ?? ''), 'status' => $r->status,
            'is_read' => (int)$r->is_read, 'created_at' => $r->created_at,
        ], $rows);
    }

    public function getById(int $id, int $wid): ?array
    {
        $row = $this->db->queryOne(
            "SELECT * FROM community_insights WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        return $row ? $this->hydrate($row) : null;
    }

    public function markRead(int $id, int $wid): void
    {
        $this->db->execute(
            "UPDATE community_insights SET is_read = 1 WHERE id = ? AND webapp_id = ?", [$id, $wid]);
    }

    private function hydrate(object $r): array
    {
        return [
            'id' => (int)$r->id,
            'period_start' => $r->period_start,
            'status' => $r->status,
            'is_read' => (int)$r->is_read,
            'created_at' => $r->created_at,
            'summary' => (string)($r->summary_text ?? ''),
            'sample' => ['posts' => (int)$r->sample_posts, 'comments' => (int)$r->sample_comments,
                         'questions' => (int)$r->sample_questions],
            'stats' => json_decode((string)($r->stats_json ?? '{}'), true) ?: [],
            'result' => json_decode((string)($r->result_json ?? 'null'), true) ?: null,
        ];
    }

    /** Fuer den Cron: alle aktiven Tenants */
    public static function activeWebappIds(): array
    {
        $rows = Database::getInstance()->query(
            "SELECT id FROM webapps WHERE status = 'active'") ?: [];
        return array_map(fn($r) => (int)$r->id, $rows);
    }
}
