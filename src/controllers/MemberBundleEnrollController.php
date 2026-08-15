<?php
/**
 * glulando.de — Member Bundle Enroll Controller v1.3
 *
 * Bundle mit Gamification-Punkten freischalten. Ein Punkte-Abzug schaltet
 * ALLE im Bundle enthaltenen Kurse frei (course_enrollments, source='points').
 *
 * Routes:
 *   GET  /api/v1/bundles/{slug}/points-info     (Kosten + Punktestand, Member)
 *   POST /api/v1/bundles/{slug}/redeem-points   (Einloesen, Member)
 *   GET  /api/v1/admin/bundle-points/{id}       (Admin: aktuelle Kosten lesen)
 *   POST /api/v1/admin/bundle-points/{id}       (Admin: Kosten setzen)
 *
 * v1.3 15.08.2026 FIX: PREVIEW-SCOPE (Anfuettern). ownedCount() zaehlte JEDES
 *      aktive Enrollment — also auch eines mit scope='preview', das nur die
 *      Vorschau-Lektionen freigibt (Willkommensgeschenk "Einblick"). Folgen:
 *        - has_all/can_redeem meldeten faelschlich Vollbesitz
 *        - redeemPoints() brach mit 409 ab: der Geworbene konnte das Bundle
 *          nicht mit Punkten vervollstaendigen
 *      Jetzt zaehlt ownedCount() nur scope='full'. Zusaetzlich setzt der
 *      Enrollment-Upsert scope='full' — sonst bliebe ein preview-Eintrag
 *      trotz Punkte-Zahlung gesperrt. Fuer bisherige Enrollments aendert sich
 *      nichts (DB-Default ist 'full').
 * v1.2: + adminGetPoints (Vorbelegung des Feldes im Bundle-Modal).
 * v1.1: Umlaute direkt als UTF-8.
 * v1.0: Analog zu MemberCourseEnrollController (gleiche Punkte-Logik).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\GamificationService;

class MemberBundleEnrollController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    // ───────────────────────────────────────────────────────────────
    // GET /bundles/{slug}/points-info
    // ───────────────────────────────────────────────────────────────
    public function pointsInfo(array $params): void
    {
        $uid  = $this->uid();
        $slug = trim((string)($params['slug'] ?? ''));
        if ($slug === '') { Response::error('Slug fehlt', 400); return; }

        $wid    = $this->resolveBundleWid($slug, $uid);
        $bundle = $this->findBundle($wid, $slug);
        if (!$bundle) { Response::error('Bundle nicht gefunden', 404); return; }

        $cost      = (int)($bundle->points_unlock_cost ?? 0);
        $courseIds = $this->courseIds($bundle);
        $owned     = $this->ownedCount($uid, $wid, $courseIds);
        $balance   = $cost > 0 ? $this->balance($wid, $uid) : 0;

        Response::success([
            'points_unlock_cost' => $cost,
            'balance'            => $balance,
            'course_count'       => count($courseIds),
            'owned_count'        => $owned,
            'has_all'            => $courseIds && $owned >= count($courseIds),
            'can_redeem'         => $cost > 0 && $balance >= $cost
                                    && $courseIds && $owned < count($courseIds),
        ]);
    }

    // ───────────────────────────────────────────────────────────────
    // POST /bundles/{slug}/redeem-points
    // ───────────────────────────────────────────────────────────────
    public function redeemPoints(array $params): void
    {
        $uid  = $this->uid();
        $slug = trim((string)($params['slug'] ?? ''));
        if ($slug === '') { Response::error('Slug fehlt', 400); return; }

        $wid    = $this->resolveBundleWid($slug, $uid);
        $bundle = $this->findBundle($wid, $slug);
        if (!$bundle) { Response::error('Bundle nicht gefunden', 404); return; }

        $cost = (int)($bundle->points_unlock_cost ?? 0);
        if ($cost <= 0) {
            Response::error('Dieses Bundle ist nicht über Punkte freischaltbar.', 422);
            return;
        }

        $courseIds = $this->courseIds($bundle);
        if (!$courseIds) { Response::error('Bundle enthält keine Kurse.', 422); return; }

        // v1.3: zaehlt nur Vollzugaenge — ein reiner Einblick blockiert nicht.
        if ($this->ownedCount($uid, $wid, $courseIds) >= count($courseIds)) {
            Response::error('Du hast bereits alle Kurse dieses Bundles.', 409);
            return;
        }

        $gam     = new GamificationService();
        $profile = $gam->getProfile($wid, $uid);
        $balance = (int)($profile['balance'] ?? 0);
        if ($balance < $cost) {
            Response::error(
                "Nicht genug Punkte. Du hast {$balance}, benötigt werden {$cost}.",
                402,
                ['balance' => $balance, 'required' => $cost]
            );
            return;
        }

        // 1x Punkte abziehen
        $this->db->insert(
            "INSERT INTO gamification_points
                (webapp_id, user_id, points, type, reason, reference_type, reference_id)
             VALUES (?, ?, ?, 'spend', ?, 'bundle_unlock', ?)",
            [$wid, $uid, $cost, "Bundle freigeschaltet: {$bundle->name}", (int)$bundle->id]
        );
        $gam->updateLevel($wid, $uid);

        // Alle enthaltenen Kurse freischalten.
        // v1.3: scope='full' — ein vorhandenes preview-Enrollment MUSS durch
        // die Punkte-Zahlung zum Vollzugang werden.
        $enrolled = 0;
        foreach ($courseIds as $cid) {
            try {
                $this->db->execute(
                    "INSERT INTO course_enrollments
                        (user_id, course_id, webapp_id, source, scope, status, enrolled_at, created_at)
                     VALUES (?, ?, ?, 'points', 'full', 'active', NOW(), NOW())
                     ON DUPLICATE KEY UPDATE
                        status = 'active', source = 'points', scope = 'full', enrolled_at = NOW()",
                    [$uid, (int)$cid, $wid]
                );
                $enrolled++;
            } catch (\Throwable $e) {
                error_log('[BundleEnroll] Enroll-Fehler Kurs#' . $cid . ': ' . $e->getMessage());
            }
        }

        error_log("[BundleEnroll] Punkte-Eintausch: User {$uid} -> Bundle {$bundle->id} ({$enrolled} Kurse, -{$cost} Pkt)");

        Response::success([
            'enrolled'         => true,
            'courses_unlocked' => $enrolled,
            'points_spent'     => $cost,
            'remaining'        => $balance - $cost,
        ], "{$enrolled} Kurse freigeschaltet");
    }

    // ───────────────────────────────────────────────────────────────
    // Admin: Punkte-Kosten lesen / setzen (Rollen-Check hier im Controller)
    // ───────────────────────────────────────────────────────────────
    public function adminGetPoints(array $params): void
    {
        $this->uid();
        if (!$this->isAdmin()) { Response::error('Kein Zugriff', 403); return; }

        $id  = (int)($params['id'] ?? 0);
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        $row = $this->db->queryOne(
            "SELECT points_unlock_cost FROM course_bundles WHERE id = ? AND webapp_id = ?",
            [$id, $wid]
        );
        if (!$row) { Response::error('Bundle nicht gefunden', 404); return; }

        Response::success(['points_unlock_cost' => (int)($row->points_unlock_cost ?? 0)]);
    }

    public function adminSetPoints(array $params): void
    {
        $this->uid();
        if (!$this->isAdmin()) { Response::error('Kein Zugriff', 403); return; }

        $id = (int)($params['id'] ?? 0);
        if ($id <= 0) { Response::error('ID fehlt', 400); return; }

        $body = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $cost = max(0, (int)($body['points_unlock_cost'] ?? 0));

        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        $row = $this->db->queryOne(
            "SELECT id FROM course_bundles WHERE id = ? AND webapp_id = ?",
            [$id, $wid]
        );
        if (!$row) { Response::error('Bundle nicht gefunden', 404); return; }

        $this->db->execute(
            "UPDATE course_bundles SET points_unlock_cost = ? WHERE id = ?",
            [$cost, $id]
        );
        Response::success(['points_unlock_cost' => $cost], 'Gespeichert');
    }

    // ───────────────────────────────────────────────────────────────
    // Helpers
    // ───────────────────────────────────────────────────────────────

    private function findBundle(int $wid, string $slug): ?object
    {
        return $this->db->queryOne(
            "SELECT id, name, slug, courses, points_unlock_cost
             FROM course_bundles
             WHERE webapp_id = ? AND slug = ? AND active = 1
             LIMIT 1",
            [$wid, $slug]
        );
    }

    /** @return int[] */
    private function courseIds(object $bundle): array
    {
        $raw = $bundle->courses ?? '[]';
        $arr = is_string($raw) ? (json_decode($raw, true) ?: []) : (is_array($raw) ? $raw : []);
        $ids = [];
        foreach ($arr as $v) {
            $i = (int)$v;
            if ($i > 0) $ids[] = $i;
        }
        return array_values(array_unique($ids));
    }

    /**
     * v1.3: Nur VOLLZUGAENGE zaehlen. Ein Enrollment mit scope='preview' ist
     * ein Einblick (Willkommensgeschenk), kein Besitz — sonst gilt das Bundle
     * faelschlich als komplett und die Einloesung wird blockiert.
     */
    private function ownedCount(int $uid, int $wid, array $courseIds): int
    {
        if (!$courseIds) return 0;
        try {
            $in  = implode(',', array_map('intval', $courseIds));
            $row = $this->db->queryOne(
                "SELECT COUNT(*) AS n FROM course_enrollments
                  WHERE user_id = ? AND webapp_id = ? AND status = 'active'
                    AND scope = 'full'
                    AND course_id IN ({$in})",
                [$uid, $wid]
            );
            return (int)($row->n ?? 0);
        } catch (\Throwable $e) {
            error_log('[BundleEnroll] ownedCount-Fehler: ' . $e->getMessage());
            return 0;
        }
    }

    private function balance(int $wid, int $uid): int
    {
        try {
            $gam = new GamificationService();
            $p   = $gam->getProfile($wid, $uid);
            return (int)($p['balance'] ?? 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * webapp_id fuer einen Bundle-Slug aufloesen. Aktive Webapp zuerst,
     * sonst andere eigene Communities (membership-gated). Fail-safe.
     */
    private function resolveBundleWid(string $slug, int $uid): int
    {
        $active = $this->wid();
        if ($slug === '' || $uid <= 0) return $active;

        try {
            $here = $this->db->queryOne(
                "SELECT 1 AS ok FROM course_bundles
                  WHERE webapp_id = ? AND slug = ? AND active = 1 LIMIT 1",
                [$active, $slug]
            );
            if ($here) return $active;

            if ($this->isAdmin()) {
                $row = $this->db->queryOne(
                    "SELECT webapp_id FROM course_bundles
                      WHERE slug = ? AND active = 1
                      ORDER BY (webapp_id = ?) DESC, id DESC LIMIT 1",
                    [$slug, $active]
                );
                return $row ? (int)$row->webapp_id : $active;
            }

            $row = $this->db->queryOne(
                "SELECT b.webapp_id
                   FROM course_bundles b
                   JOIN user_community_memberships ucm
                     ON ucm.webapp_id = b.webapp_id AND ucm.user_id = ?
                  WHERE b.slug = ? AND b.active = 1
                  ORDER BY ucm.joined_at DESC, b.id DESC
                  LIMIT 1",
                [$uid, $slug]
            );
            return $row ? (int)$row->webapp_id : $active;
        } catch (\Throwable $e) {
            error_log('[BundleEnroll] resolveBundleWid-Fehler "' . $slug . '": ' . $e->getMessage());
            return $active;
        }
    }

    private function wid(): int
    {
        $default = (int)($GLOBALS['webapp_id'] ?? 0);

        $requested = (int)($_GET['webapp_id'] ?? 0);
        if ($requested > 0 && $requested !== $default && $this->userMayAccessWebapp($requested)) {
            return $requested;
        }

        if ($default <= 0) { Response::error('Webapp-Kontext fehlt', 400); exit; }
        return $default;
    }

    private function userMayAccessWebapp(int $webappId): bool
    {
        if ($webappId <= 0) return false;
        if ($this->isAdmin()) return true;
        try {
            $u = $GLOBALS['auth_user'] ?? null;
            $uid = (int)($u->id ?? $u->sub ?? (is_array($u) ? ($u['id'] ?? $u['sub'] ?? 0) : 0));
            if ($uid <= 0) return false;
            $row = $this->db->queryOne(
                "SELECT 1 AS ok FROM user_community_memberships
                  WHERE user_id = ? AND webapp_id = ? LIMIT 1",
                [$uid, $webappId]
            );
            return $row !== null;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function isAdmin(): bool
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) return false;
        $role = $u->role ?? (is_array($u) ? ($u['role'] ?? '') : '');
        return in_array((string)$role, ['admin', 'superadmin'], true);
    }

    private function uid(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        $id = $u->id ?? $u->sub ?? (is_array($u) ? ($u['id'] ?? $u['sub'] ?? 0) : 0);
        $id = (int)$id;
        if ($id <= 0) { Response::error('Auth fehlt', 401); exit; }
        return $id;
    }
}
