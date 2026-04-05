<?php
/**
 * glulando.de — Coach Profile Controller v1.2
 * v1.2: Avatar + Name sync zu users-Tabelle (Community-Posts zeigen Coach-Avatar)
 * v1.1: Bugfix — array $params in Methoden, json_decode Fallback
 * v1.0: Initial
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CoachProfileController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /api/v1/coach-profile — Oeffentlich (Member sehen das)
     */
    public function showPublic(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) {
            Response::error('Keine Community gefunden.', 404);
            return;
        }

        $w = $this->db->queryOne(
            "SELECT w.name, w.niche, w.logo_url, w.cover_image_url,
                    w.coach_display_name, w.coach_avatar_url, w.coach_headline,
                    w.coach_bio, w.coach_credentials, w.coach_social_links,
                    w.coach_profile_visible,
                    u.first_name, u.last_name, u.bio AS user_bio, u.avatar_url AS user_avatar
             FROM webapps w
             LEFT JOIN users u ON u.tenant_id = w.tenant_id AND u.role = 'admin'
             WHERE w.id = ? AND w.status = 'active'
             LIMIT 1",
            [$webappId]
        );

        if (!$w || !$w->coach_profile_visible) {
            Response::error('Coach-Profil nicht verfuegbar.', 404);
            return;
        }

        $displayName = $w->coach_display_name ?: trim(($w->first_name ?? '') . ' ' . ($w->last_name ?? '')) ?: 'Coach';
        $avatar = $w->coach_avatar_url ?: $w->user_avatar ?: null;
        $bio = $w->coach_bio ?: $w->user_bio ?: null;

        Response::success([
            'coach' => [
                'display_name'  => $displayName,
                'avatar_url'    => $avatar,
                'headline'      => $w->coach_headline,
                'bio'           => $bio,
                'credentials'   => json_decode($w->coach_credentials ?: '[]', true) ?? [],
                'social_links'  => json_decode($w->coach_social_links ?: '{}', true) ?? [],
            ],
            'community' => [
                'name'           => $w->name,
                'niche'          => $w->niche,
                'logo_url'       => $w->logo_url,
                'cover_image_url'=> $w->cover_image_url,
            ],
        ]);
    }

    /**
     * GET /api/v1/admin/coach-profile
     */
    public function get(array $params = []): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); return; }

        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) { Response::error('Keine WebApp.', 404); return; }

        $w = $this->db->queryOne(
            "SELECT coach_display_name, coach_avatar_url, coach_headline,
                    coach_bio, coach_credentials, coach_social_links,
                    coach_profile_visible
             FROM webapps WHERE id = ?",
            [$webappId]
        );

        if (!$w) { Response::error('WebApp nicht gefunden.', 404); return; }

        Response::success([
            'coach_display_name'    => $w->coach_display_name,
            'coach_avatar_url'      => $w->coach_avatar_url,
            'coach_headline'        => $w->coach_headline,
            'coach_bio'             => $w->coach_bio,
            'coach_credentials'     => json_decode($w->coach_credentials ?: '[]', true) ?? [],
            'coach_social_links'    => json_decode($w->coach_social_links ?: '{}', true) ?? [],
            'coach_profile_visible' => (bool) $w->coach_profile_visible,
        ]);
    }

    /**
     * PATCH /api/v1/admin/coach-profile
     * Speichert Coach-Profil UND synct Avatar + Name zum User-Account
     */
    public function update(array $params = []): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); return; }

        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) { Response::error('Keine WebApp.', 404); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $allowed = [
            'coach_display_name'    => 'string',
            'coach_avatar_url'      => 'string',
            'coach_headline'        => 'string',
            'coach_bio'             => 'string',
            'coach_credentials'     => 'json',
            'coach_social_links'    => 'json',
            'coach_profile_visible' => 'bool',
        ];

        $fields = [];
        $values = [];
        foreach ($allowed as $field => $type) {
            if (!array_key_exists($field, $input)) continue;
            $val = $input[$field];
            if ($type === 'json' && is_array($val)) $val = json_encode($val, JSON_UNESCAPED_UNICODE);
            if ($type === 'bool') $val = $val ? 1 : 0;
            $fields[] = "{$field} = ?";
            $values[] = $val;
        }

        if (empty($fields)) {
            Response::error('Keine Aenderungen.', 422);
            return;
        }

        $values[] = $webappId;
        $this->db->execute(
            "UPDATE webapps SET " . implode(', ', $fields) . " WHERE id = ?",
            $values
        );

        // ── Avatar + Name zum User-Account synchronisieren ──
        // Damit das Coach-Bild auch in Community-Posts/Feed erscheint
        $userId = $authUser->id ?? $authUser['id'] ?? null;
        if ($userId) {
            $userUpdates = [];
            $userValues = [];

            // Avatar sync
            if (isset($input['coach_avatar_url']) && $input['coach_avatar_url']) {
                $userUpdates[] = 'avatar_url = ?';
                $userValues[] = $input['coach_avatar_url'];
            }

            // Name sync (coach_display_name → first_name)
            if (isset($input['coach_display_name']) && $input['coach_display_name']) {
                $nameParts = explode(' ', trim($input['coach_display_name']), 2);
                $userUpdates[] = 'first_name = ?';
                $userValues[] = $nameParts[0];
                if (isset($nameParts[1])) {
                    $userUpdates[] = 'last_name = ?';
                    $userValues[] = $nameParts[1];
                }
            }

            if (!empty($userUpdates)) {
                $userValues[] = $userId;
                $this->db->execute(
                    "UPDATE users SET " . implode(', ', $userUpdates) . " WHERE id = ?",
                    $userValues
                );
            }
        }

        Response::success(null, 'Coach-Profil aktualisiert.');
    }
}
