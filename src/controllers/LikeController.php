<?php
/**
 * glulando.de — Like/Reaction Controller v2.2
 * v2.2 (2026-08-06): + Sichtbarkeits-Guard (posts.visible_user_id). Der
 *      Endpunkt nimmt eine Post-ID aus der URL entgegen — ohne Pruefung
 *      koennte ein Member durch Durchprobieren von IDs auf einen fremden,
 *      userbezogenen Workshop-Funnel-Post reagieren. Der Inhalt waere zwar
 *      nicht lesbar, aber der Teilnehmer saehe eine fremde Reaktion an einem
 *      Post, den nur er sehen darf. Antwort ist bewusst 404 (nicht 403),
 *      damit die Existenz des Posts nicht bestaetigt wird.
 * v2.1 (2026-06-12): + MemberActivityHooks::checkPostTraction nach neuer/
 *      gewechselter Reaktion → Post-Autor kann Traction-Bonus erhalten.
 *      Schwellen-/Idempotenz-Logik liegt im Hook. Bei Entfernen kein Trigger.
 * v2.0: Multi-Reactions: like, fire, lightbulb, clap, target
 *
 * Endpunkte:
 * - POST /posts/{id}/like         → Toggle Like (Compat)
 * - POST /posts/{id}/react        → Set/Toggle Reaction
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MemberActivityHooks;
use Glulando\Services\PostVisibility;

class LikeController
{
    private Database $db;
    private const VALID_TYPES = ['like', 'fire', 'lightbulb', 'clap', 'target'];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * POST /api/v1/posts/{id}/like — Compat: toggle "like"
     */
    public function toggle(array $params): void
    {
        $params['_reaction_type'] = 'like';
        $this->react($params);
    }

    /**
     * POST /api/v1/posts/{id}/react
     * Body: { "type": "fire" }
     * Gleicher Typ nochmal = entfernen. Anderer Typ = wechseln.
     */
    public function react(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $postId = (int) ($params['id'] ?? 0);

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $type = $params['_reaction_type'] ?? ($input['type'] ?? 'like');
        if (!in_array($type, self::VALID_TYPES)) { $type = 'like'; }

        // v2.2: visible_user_id mitladen und pruefen (siehe Kopf).
        $post = $this->db->queryOne(
            "SELECT id, visible_user_id FROM posts WHERE id = ? AND webapp_id = ?",
            [$postId, $webapp->id]
        );
        if (!$post) { Response::error('Post nicht gefunden.', 404); }
        if (!PostVisibility::canSee($post, (int)$user->sub)) { Response::error('Post nicht gefunden.', 404); }

        $existing = $this->db->queryOne(
            "SELECT id, reaction_type FROM likes WHERE post_id = ? AND user_id = ?",
            [$postId, $user->sub]
        );

        if ($existing) {
            if ($existing->reaction_type === $type) {
                // Gleicher Typ = entfernen
                $this->db->execute("DELETE FROM likes WHERE id = ?", [$existing->id]);
                $this->db->execute(
                    "UPDATE posts SET likes_count = GREATEST(likes_count - 1, 0) WHERE id = ?",
                    [$postId]
                );
                $counts = $this->getReactionCounts($postId);
                Response::success(['reacted' => false, 'type' => null, 'counts' => $counts]);
            } else {
                // Anderer Typ = wechseln
                $this->db->execute(
                    "UPDATE likes SET reaction_type = ? WHERE id = ?",
                    [$type, $existing->id]
                );
                // v2.1: Reaktion bleibt bestehen -> Traction ggf. pruefen
                try { MemberActivityHooks::checkPostTraction($postId); } catch (\Throwable $e) {}
                $counts = $this->getReactionCounts($postId);
                Response::success(['reacted' => true, 'type' => $type, 'counts' => $counts]);
            }
        } else {
            // Neu
            $this->db->insert(
                "INSERT INTO likes (post_id, user_id, reaction_type, created_at) VALUES (?, ?, ?, NOW())",
                [$postId, $user->sub, $type]
            );
            $this->db->execute("UPDATE posts SET likes_count = likes_count + 1 WHERE id = ?", [$postId]);
            // v2.1: Neue Reaktion -> Traction-Bonus pruefen (schwellenbasiert, idempotent)
            try { MemberActivityHooks::checkPostTraction($postId); } catch (\Throwable $e) {}
            $counts = $this->getReactionCounts($postId);
            Response::success(['reacted' => true, 'type' => $type, 'counts' => $counts]);
        }
    }

    private function getReactionCounts(int $postId): array
    {
        $rows = $this->db->query(
            "SELECT reaction_type, COUNT(*) as cnt FROM likes WHERE post_id = ? GROUP BY reaction_type",
            [$postId]
        );
        $counts = [];
        foreach ($rows as $r) { $counts[$r->reaction_type] = (int) $r->cnt; }
        return $counts;
    }

    private function getAuthUser(): object
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); exit; }
        return $authUser;
    }

    private function getWebApp(object $user): object
    {
        $webapp = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) { Response::error('Keine aktive WebApp gefunden.', 404); exit; }
        return $webapp;
    }
}
