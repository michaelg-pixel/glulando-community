<?php
/**
 * glulando.de — WpPluginMemberController v1.0 (21.05.2026)
 *
 * Member-Endpoint: GET /api/v1/my/wp-plugins
 * Listet die WP-Plugin-Lizenzen des eingeloggten Kaeufers mit Lizenz-Key
 * und (bei aktiver Lizenz + hinterlegter .zip) einem Direkt-Download-Link.
 *
 * Matching: user_id ODER customer_email — wichtig, weil im DOI-Flow der
 * Account oft ERST NACH dem Kauf entsteht (Lizenz hat dann nur die Email).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class WpPluginMemberController
{
    private const COMMUNITY_BASE_URL = 'https://community.glulando.de';

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function myPlugins(): void
    {
        $u = $GLOBALS['auth_user'] ?? null;
        $userId = 0; $email = '';
        if (is_object($u)) {
            $userId = (int)($u->id ?? $u->sub ?? 0);
            $email  = strtolower(trim((string)($u->email ?? '')));
        } elseif (is_array($u)) {
            $userId = (int)($u['id'] ?? $u['sub'] ?? 0);
            $email  = strtolower(trim((string)($u['email'] ?? '')));
        }

        // Email aus DB nachladen (Token enthaelt sie nicht zwingend)
        if ($email === '' && $userId > 0) {
            $row = $this->db->queryOne("SELECT email FROM users WHERE id = ? LIMIT 1", [$userId]);
            if ($row) $email = strtolower(trim((string)$row->email));
        }

        if ($userId <= 0 && $email === '') { Response::error('Nicht autorisiert', 401); return; }

        $rows = $this->db->query(
            "SELECT l.id, l.license_key, l.plan, l.status, l.expires_at, l.purchased_at,
                    p.id AS plugin_id, p.slug, p.name, p.description, p.current_version,
                    p.cover_url, p.zip_path, p.zip_uploaded_at, p.support_space_id
               FROM wp_plugin_licenses l
               JOIN wp_plugins p ON p.id = l.plugin_id
              WHERE (l.user_id = ? OR (? <> '' AND l.customer_email = ?))
                AND l.status IN ('active','expired','suspended')
           ORDER BY l.id DESC",
            [$userId, $email, $email]
        );

        $plugins = array_map(function ($r) {
            $active = ((string)$r->status === 'active')
                && (empty($r->expires_at) || strtotime((string)$r->expires_at) >= time());
            $hasZip = !empty($r->zip_path);
            $downloadUrl = ($active && $hasZip)
                ? self::COMMUNITY_BASE_URL . '/api/v1/wp-plugin/download/' . (int)$r->plugin_id
                  . '?k=' . urlencode((string)$r->license_key)
                : null;

            return [
                'plugin_id'    => (int)$r->plugin_id,
                'name'         => $r->name,
                'slug'         => $r->slug,
                'description'  => $r->description,
                'version'      => $r->current_version,
                'cover_url'    => $r->cover_url,
                'license_key'  => $r->license_key,
                'plan'         => $r->plan,
                'status'       => $r->status,
                'expires_at'   => $r->expires_at,
                'purchased_at' => $r->purchased_at,
                'has_zip'      => $hasZip,
                'download_url' => $downloadUrl,
                'support_url'  => !empty($r->support_space_id)
                    ? self::COMMUNITY_BASE_URL . '/spaces/' . (int)$r->support_space_id : null,
            ];
        }, $rows);

        Response::success(['plugins' => $plugins]);
    }
}
