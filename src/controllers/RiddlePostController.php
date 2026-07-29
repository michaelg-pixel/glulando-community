<?php
/**
 * Riddle Post Controller v1.2 (29.07.2026)
 * v1.2: KI-KOMMENTARE AN DER QUELLE ABGESCHALTET. Die drei KI-Pfade greifen
 *       zwar ohnehin nicht auf Admin-Posts zu (FakeMemberExpertReplyService
 *       filtert u.role IN ('member','free'), SpaceAutoReplyService::handleNewPost
 *       bricht bei Admin-Autoren ab, autoreply-queue reagiert nur auf
 *       Member-Kommentare — und die sind waehrend des Raetsels gesperrt).
 *       EIN Restfall blieb: haengt man ein Raetsel an einen AELTEREN Post, unter
 *       dem Member bereits kommentiert haben, koennen noch Queue-Eintraege
 *       pending sein und nach ihrem Delay feuern. Deshalb beim Setzen:
 *         1) posts.ai_commented = 1  -> projektweiter KI-Kommentar-Lock
 *         2) offene comment_auto_reply_queue-Eintraege des Posts -> 'skipped'
 *       Zwei Zeilen an der Quelle statt Guards in drei grossen Cron-Dateien.
 * v1.1: Ablaufdatum ist Pflicht (die Kommentar-Freigabe haengt daran) +
 *       'comments_locked' im get()-Response fuer das Frontend.
 * v1.0: Grundfunktion.
 *
 * Raetsel-Posts: Admin haengt an einen Post ein Raetsel mit Loesungswort +
 * Punktwert. Member tragen die Loesung direkt im Post ein; bei Treffer gibt
 * es einmalig Punkte. Pro Post + Tag ist genau EIN Versuch erlaubt.
 *
 * Speicherung analog PollPostController: Konfiguration in posts.metadata.riddle,
 * Versuche in post_riddle_attempts (UNIQUE post_id+user_id+attempt_day).
 * Das Loesungswort wird NUR als SHA-256-Hash gespeichert und NIE ausgeliefert.
 *
 * Guards:
 *  - Zugriff post-basiert (assertPostAccess) -> Tenant-Isolation bleibt
 *  - Brute-Force: 1 Versuch/Post/Tag + max. 10 Versuche/Tag global
 *  - Punkte einmalig pro Post (reference_type='riddle_solved')
 *  - Autor bekommt keine Punkte fuer das eigene Raetsel
 *  - Kommentare bis Ablauf gesperrt (RiddleCommentGuard) -> Spoiler-Schutz
 *  - KI kommentiert Raetsel-Posts nicht (ai_commented-Lock + Queue-Cancel)
 *
 * Endpoints:
 *  GET    /api/v1/community/riddles/{id}        Daten (ohne Loesung)
 *  POST   /api/v1/community/riddles/{id}/solve  Loesung pruefen
 *  POST   /api/v1/community/riddles/{id}/set    Raetsel setzen (Admin)
 *  DELETE /api/v1/community/riddles/{id}        Raetsel entfernen (Admin)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\GamificationService;

class RiddlePostController
{
    private Database $db;

    private const MAX_POINTS        = 500;   // Obergrenze pro Raetsel
    private const MAX_TRIES_PER_DAY = 10;    // globales Tageslimit je User
    private const FAST_SOLVER_SLOTS = 3;     // erste N Loeser bekommen Bonus
    private const FAST_BONUS_PCT    = 25;    // Bonus in Prozent

    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /api/v1/community/riddles/{id} */
    public function get(array $params = []): void
    {
        $user   = $this->getAuthUser();
        $postId = (int)($params['id'] ?? 0);
        $post   = $this->loadPost($postId);
        if (!$post) { Response::success(['has_riddle' => false]); return; }
        $this->assertPostAccess($user, $post);

        $r = $this->riddleOf($post);
        if (!$r) { Response::success(['has_riddle' => false]); return; }

        $uid     = (int)$user->sub;
        $today   = date('Y-m-d');
        $expired = !empty($r['expires_at']) && strtotime($r['expires_at']) < time();

        $solvedRow = $this->db->queryOne(
            "SELECT points_awarded FROM post_riddle_attempts
              WHERE post_id = ? AND user_id = ? AND is_correct = 1 LIMIT 1",
            [$postId, $uid]
        );
        $todayRow = $this->db->queryOne(
            "SELECT is_correct FROM post_riddle_attempts
              WHERE post_id = ? AND user_id = ? AND attempt_day = ? LIMIT 1",
            [$postId, $uid, $today]
        );
        $cnt = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM post_riddle_attempts WHERE post_id = ? AND is_correct = 1",
            [$postId]
        );

        Response::success([
            'has_riddle'      => true,
            'question'        => (string)($r['question'] ?? ''),
            'hint'            => (string)($r['hint'] ?? ''),
            'points'          => (int)($r['points'] ?? 0),
            'expires_at'      => $r['expires_at'] ?? null,
            'expired'         => $expired,
            'comments_locked' => !$expired,   // v1.1: Spoiler-Schutz bis Ablauf
            'solved_count'    => (int)($cnt->c ?? 0),
            'solved'          => (bool)$solvedRow,
            'my_points'       => $solvedRow ? (int)$solvedRow->points_awarded : 0,
            'tried_today'     => (bool)$todayRow,
            'is_owner'        => ((int)$post->user_id === $uid),
        ]);
    }

    /** POST /api/v1/community/riddles/{id}/solve  Body: { answer } */
    public function solve(array $params = []): void
    {
        $user   = $this->getAuthUser();
        $postId = (int)($params['id'] ?? 0);
        $post   = $this->loadPost($postId);
        if (!$post) { Response::error('Post nicht gefunden.', 404); return; }
        $this->assertPostAccess($user, $post);

        $r = $this->riddleOf($post);
        if (!$r) { Response::error('Kein R' . "\u{00E4}" . 'tsel.', 404); return; }

        $uid   = (int)$user->sub;
        $today = date('Y-m-d');

        if ((int)$post->user_id === $uid) {
            Response::error('Eigenes R' . "\u{00E4}" . 'tsel.', 403); return;
        }
        if (!empty($r['expires_at']) && strtotime($r['expires_at']) < time()) {
            Response::error('R' . "\u{00E4}" . 'tsel abgelaufen.', 410); return;
        }

        $already = $this->db->queryOne(
            "SELECT id FROM post_riddle_attempts WHERE post_id = ? AND user_id = ? AND is_correct = 1 LIMIT 1",
            [$postId, $uid]
        );
        if ($already) { Response::error('Bereits gel' . "\u{00F6}" . 'st.', 409); return; }

        $todayRow = $this->db->queryOne(
            "SELECT id FROM post_riddle_attempts WHERE post_id = ? AND user_id = ? AND attempt_day = ? LIMIT 1",
            [$postId, $uid, $today]
        );
        if ($todayRow) {
            Response::error('Heute schon versucht - morgen wieder!', 429); return;
        }

        $globalCnt = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM post_riddle_attempts WHERE user_id = ? AND attempt_day = ?",
            [$uid, $today]
        );
        if ((int)($globalCnt->c ?? 0) >= self::MAX_TRIES_PER_DAY) {
            Response::error('Tageslimit erreicht.', 429); return;
        }

        $input  = json_decode(file_get_contents('php://input'), true) ?: [];
        $answer = trim((string)($input['answer'] ?? ''));
        if ($answer === '' || mb_strlen($answer) > 100) {
            Response::error('Ung' . "\u{00FC}" . 'ltige Eingabe.', 422); return;
        }

        $correct = hash('sha256', $this->normalize($answer)) === (string)($r['hash'] ?? '');
        $webappId = (int)$post->webapp_id;
        $points   = 0;
        $fast     = false;

        if ($correct) {
            $solvedBefore = $this->db->queryOne(
                "SELECT COUNT(*) AS c FROM post_riddle_attempts WHERE post_id = ? AND is_correct = 1",
                [$postId]
            );
            $base = (int)($r['points'] ?? 0);
            if ((int)($solvedBefore->c ?? 0) < self::FAST_SOLVER_SLOTS) {
                $fast   = true;
                $points = (int)round($base * (100 + self::FAST_BONUS_PCT) / 100);
            } else {
                $points = $base;
            }
        }

        // Versuch protokollieren (UNIQUE-Index = zweiter Schutz gegen Parallel-Requests)
        try {
            $this->db->execute(
                "INSERT INTO post_riddle_attempts (post_id, user_id, webapp_id, attempt_day, is_correct, points_awarded)
                 VALUES (?, ?, ?, ?, ?, ?)",
                [$postId, $uid, $webappId, $today, $correct ? 1 : 0, $points]
            );
        } catch (\Throwable $e) {
            Response::error('Heute schon versucht - morgen wieder!', 429); return;
        }

        if ($correct && $points > 0) {
            $this->awardPoints($webappId, $uid, $postId, $points);
        }

        $cnt = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM post_riddle_attempts WHERE post_id = ? AND is_correct = 1",
            [$postId]
        );

        Response::success([
            'correct'      => $correct,
            'points'       => $points,
            'fast_bonus'   => $fast,
            'solved_count' => (int)($cnt->c ?? 0),
        ], $correct ? 'Richtig!' : 'Leider falsch.');
    }

    /** POST /api/v1/community/riddles/{id}/set (Admin) */
    public function set(array $params = []): void
    {
        $user = $this->getAuthUser();
        $this->requireAdmin($user);
        $postId = (int)($params['id'] ?? 0);
        $post   = $this->loadPost($postId);
        if (!$post) { Response::error('Post nicht gefunden.', 404); return; }
        $this->assertPostAccess($user, $post);

        $input     = json_decode(file_get_contents('php://input'), true) ?: [];
        $question  = trim((string)($input['question'] ?? ''));
        $solution  = trim((string)($input['solution'] ?? ''));
        $hint      = trim((string)($input['hint'] ?? ''));
        $points    = (int)($input['points'] ?? 0);
        $expiresAt = trim((string)($input['expires_at'] ?? ''));

        if ($question === '') { Response::error('Frage fehlt.', 422); return; }
        if ($this->normalize($solution) === '') { Response::error('L' . "\u{00F6}" . 'sungswort fehlt.', 422); return; }
        if ($points < 1 || $points > self::MAX_POINTS) {
            Response::error('Punkte: 1 bis ' . self::MAX_POINTS . '.', 422); return;
        }

        // v1.1: Ablauf ist Pflicht — daran haengt die Kommentar-Freigabe.
        if ($expiresAt === '') { Response::error('Ablaufdatum ist Pflicht.', 422); return; }
        $expTs = strtotime($expiresAt);
        if ($expTs === false) { Response::error('Ung' . "\u{00FC}" . 'ltiges Ablaufdatum.', 422); return; }
        if ($expTs <= time()) { Response::error('Ablauf muss in der Zukunft liegen.', 422); return; }

        $meta = $post->metadata ? json_decode($post->metadata, true) : [];
        if (!is_array($meta)) $meta = [];
        $meta['riddle'] = [
            'question'   => mb_substr($question, 0, 300),
            'hint'       => mb_substr($hint, 0, 200),
            'hash'       => hash('sha256', $this->normalize($solution)),
            'points'     => $points,
            'expires_at' => date('c', $expTs),
        ];

        // v1.2: ai_commented = 1 setzen -> projektweiter KI-Kommentar-Lock.
        $this->db->execute(
            "UPDATE posts SET metadata = ?, ai_commented = 1 WHERE id = ?",
            [json_encode($meta, JSON_UNESCAPED_UNICODE), $postId]
        );

        // v1.2: Bereits eingereihte KI-Antworten fuer diesen Post abbrechen
        // (Fall: Raetsel wird an einen aelteren Post mit Member-Kommentaren
        // gehaengt und ein Queue-Eintrag wartet noch auf sein Delay).
        try {
            $this->db->execute(
                "UPDATE comment_auto_reply_queue
                    SET status = 'skipped', processed_at = NOW()
                  WHERE post_id = ? AND status = 'pending'",
                [$postId]
            );
        } catch (\Throwable $e) {
            error_log('[Riddle set] Queue-Cancel: ' . $e->getMessage());
        }

        $out = $meta['riddle'];
        unset($out['hash']);
        Response::success($out, 'R' . "\u{00E4}" . 'tsel gesetzt.');
    }

    /** DELETE /api/v1/community/riddles/{id} (Admin) */
    public function remove(array $params = []): void
    {
        $user = $this->getAuthUser();
        $this->requireAdmin($user);
        $postId = (int)($params['id'] ?? 0);
        $post   = $this->loadPost($postId);
        if (!$post) { Response::error('Post nicht gefunden.', 404); return; }
        $this->assertPostAccess($user, $post);

        $meta = $post->metadata ? json_decode($post->metadata, true) : [];
        if (!is_array($meta)) $meta = [];
        unset($meta['riddle']);
        $metaJson = empty($meta) ? null : json_encode($meta, JSON_UNESCAPED_UNICODE);
        // ai_commented bleibt bewusst auf 1: der Post war bereits fuer die KI
        // gesperrt, ein nachtraeglicher KI-Kommentar waere hier ueberraschend.
        $this->db->execute("UPDATE posts SET metadata = ? WHERE id = ?", [$metaJson, $postId]);

        Response::success(null, 'R' . "\u{00E4}" . 'tsel entfernt.');
    }

    // ─── intern ──────────────────────────────────────────────────

    /**
     * Loesungs-Normalisierung: Gross/Kleinschreibung, Umlaute und
     * Sonderzeichen duerfen kein Grund fuer eine falsche Antwort sein.
     */
    private function normalize(string $s): string
    {
        $s = mb_strtolower(trim($s), 'UTF-8');
        $map = [
            "\u{00E4}" => 'ae', "\u{00F6}" => 'oe', "\u{00FC}" => 'ue',
            "\u{00DF}" => 'ss', "\u{00E9}" => 'e',  "\u{00E8}" => 'e',
        ];
        $s = strtr($s, $map);
        return preg_replace('/[^a-z0-9]/', '', $s) ?? '';
    }

    private function riddleOf(object $post): ?array
    {
        $meta = $post->metadata ? json_decode($post->metadata, true) : [];
        if (!is_array($meta) || empty($meta['riddle']) || !is_array($meta['riddle'])) return null;
        return $meta['riddle'];
    }

    private function loadPost(int $postId): ?object
    {
        if ($postId <= 0) return null;
        return $this->db->queryOne(
            "SELECT id, webapp_id, user_id, metadata FROM posts WHERE id = ?", [$postId]
        );
    }

    /** Punkte einmalig gutschreiben + Level/Streak/Notification aktualisieren. */
    private function awardPoints(int $webappId, int $userId, int $postId, int $points): void
    {
        try {
            $dup = $this->db->queryOne(
                "SELECT id FROM gamification_points
                  WHERE user_id = ? AND webapp_id = ? AND reference_type = 'riddle_solved' AND reference_id = ?",
                [$userId, $webappId, $postId]
            );
            if ($dup) return;

            $label = "\u{1F9E9} R\u{00E4}tsel gel\u{00F6}st";
            $this->db->insert(
                "INSERT INTO gamification_points (webapp_id, user_id, points, type, reason, reference_type, reference_id)
                 VALUES (?, ?, ?, 'earn', ?, 'riddle_solved', ?)",
                [$webappId, $userId, $points, $label, $postId]
            );
            $this->db->insert(
                "INSERT INTO notifications (user_id, webapp_id, type, title, message, link)
                 VALUES (?, ?, 'gamification_points', ?, ?, '/rewards')",
                [$userId, $webappId, "\u{1F9E9} +{$points} Punkte", "R\u{00E4}tsel gel\u{00F6}st: +{$points} Punkte"]
            );

            $gam = new GamificationService();
            $gam->updateStreak($webappId, $userId);
            $gam->updateLevel($webappId, $userId);
        } catch (\Throwable $e) {
            error_log('[Riddle awardPoints] ' . $e->getMessage());
        }
    }

    private function getAuthUser(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    /** Post-basierte Zugriffspruefung (identisch zu PollPostController v1.5). */
    private function assertPostAccess(object $user, object $post): void
    {
        $uid = (int)$user->sub;
        $roleRow = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$uid]);
        if (($roleRow->role ?? '') === 'superadmin') return;

        $wid = (int)$post->webapp_id;
        $ok = $this->db->queryOne(
            "SELECT 1 AS ok FROM webapps w
             WHERE w.id = ? AND w.status = 'active' AND (
                EXISTS (SELECT 1 FROM users u WHERE u.id = ? AND u.tenant_id = w.tenant_id)
                OR EXISTS (SELECT 1 FROM user_community_memberships m WHERE m.user_id = ? AND m.webapp_id = w.id)
             ) LIMIT 1",
            [$wid, $uid, $uid]
        );
        if (!$ok) { Response::error('Kein Zugang.', 403); exit; }
    }

    private function requireAdmin(object $user): void
    {
        $u = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        if (!in_array($u->role ?? '', ['admin', 'superadmin'], true)) {
            Response::error('Nur Admins.', 403); exit;
        }
    }
}
