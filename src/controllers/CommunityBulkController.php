<?php
/**
 * glulando — Community Bulk Controller v1.0
 * v1.0: bulkGenerate() per KI + bulkCreate() — nur SuperAdmin
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class CommunityBulkController
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    private function auth(): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user || ($user->role ?? '') !== 'superadmin') {
            Response::error('Nur SuperAdmin', 403);
            exit;
        }
    }

    private function getUserId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if ($user) {
            if (!empty($user->id))  return (int)$user->id;
            if (!empty($user->sub)) return (int)$user->sub;
        }
        return 0;
    }

    // POST /admin/communities/bulk-generate
    public function bulkGenerate(array $params = []): void
    {
        $this->auth();
        $wid = (int)($GLOBALS['webapp_id'] ?? 1);
        $d   = json_decode(file_get_contents('php://input'), true) ?: [];

        $niche = trim($d['niche'] ?? '');
        $count = max(3, min(100, (int)($d['count'] ?? 10)));
        $lang  = in_array($d['language'] ?? '', ['de','en']) ? $d['language'] : 'de';

        if (empty($niche)) { Response::error('Nische erforderlich', 422); return; }

        $langLabel = $lang === 'en' ? 'English' : 'Deutsch';

        $system = 'Du bist ein SEO-Experte fuer Online-Communities. Antworte NUR mit einem JSON-Array, kein Markdown, kein Text drumherum.';

        $prompt = "Erstelle {$count} unterschiedliche Community-Konzepte fuer die Nische \"{$niche}\".
Jede Community soll eine andere Sub-Nische oder Zielgruppe ansprechen.
Sprache der Namen und Beschreibungen: {$langLabel}

Ausgabe: NUR dieses JSON-Array (kein Markdown):
[{{\"name\":\"Community Name\",\"subdomain\":\"seo-slug\",\"emoji\":\"\uD83C\uDFCB\uFE0F\",\"niche_tag\":\"Sub-Nischen-Tag\",\"primary_color\":\"#0d9488\",\"description\":\"Kurzbeschreibung\"}}]

Regeln:
- subdomain: lowercase, nur a-z 0-9 und Bindestrich, 3-35 Zeichen, SEO-relevant und keyword-reich
- name: 2-5 Woerter, klar und einpraegbar
- primary_color: thematisch passende Hex-Farbe (kein Schwarz/Weiss)
- description: 1 Satz, max 80 Zeichen
- Jede subdomain muss einzigartig und unterschiedlich sein";

        try {
            $r   = $this->ai->chat($system, [['role' => 'user', 'content' => $prompt]], '', $wid, 0.85, 3000);
            $raw = trim($r['content'] ?? '');
            $raw = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```\s*$/m', '', $raw));
            if (preg_match('/\[[\s\S]*\]/m', $raw, $m)) $raw = $m[0];
            $list = json_decode($raw, true);

            if (!is_array($list) || empty($list)) {
                Response::error('KI-Antwort konnte nicht verarbeitet werden', 500);
                return;
            }

            // Subdomains bereinigen + Duplikate pruefen
            $usedSlugs = [];
            foreach ($list as &$item) {
                $slug = strtolower(preg_replace('/[^a-z0-9\-]/', '', str_replace(' ', '-', $item['subdomain'] ?? '')));
                if (strlen($slug) < 3) {
                    $slug = strtolower(preg_replace('/[^a-z0-9]/', '-', substr($item['name'] ?? 'community', 0, 30)));
                    $slug = preg_replace('/-+/', '-', trim($slug, '-'));
                }
                // Eindeutigkeit in dieser Batch-Antwort
                $base = substr($slug, 0, 33);
                $final = $base;
                $n = 2;
                while (in_array($final, $usedSlugs)) { $final = $base . '-' . $n++; }
                $usedSlugs[] = $final;
                $item['subdomain']    = $final;
                // DB-Check: schon vergeben?
                $exists = $this->db->queryOne("SELECT id FROM webapps WHERE subdomain = ?", [$final]);
                $item['taken']     = (bool)$exists;
                $item['available'] = !(bool)$exists;
            }
            unset($item);

            Response::success(['communities' => $list, 'count' => count($list)]);
        } catch (\Throwable $e) {
            Response::error('KI-Fehler: ' . $e->getMessage(), 500);
        }
    }

    // POST /admin/communities/bulk-create
    public function bulkCreate(array $params = []): void
    {
        $this->auth();
        $userId = $this->getUserId();
        if (!$userId) { Response::error('Auth-Problem', 401); return; }

        $d = json_decode(file_get_contents('php://input'), true) ?: [];
        $communities = $d['communities'] ?? [];
        if (empty($communities) || !is_array($communities)) {
            Response::error('communities-Array erforderlich', 422);
            return;
        }
        $communities = array_slice($communities, 0, 100);

        $created = [];
        $failed  = [];

        foreach ($communities as $c) {
            $name = trim($c['name'] ?? '');
            $slug = strtolower(preg_replace('/[^a-z0-9\-]/', '', $c['subdomain'] ?? ''));

            if (empty($name) || strlen($slug) < 3) {
                $failed[] = ['name' => $name, 'reason' => 'Name/Subdomain ung\u00fcltig'];
                continue;
            }

            $exists = $this->db->queryOne("SELECT id FROM webapps WHERE subdomain = ?", [$slug]);
            if ($exists) {
                $failed[] = ['name' => $name, 'subdomain' => $slug, 'reason' => 'Subdomain bereits vergeben'];
                continue;
            }

            try {
                $tenantId = $this->db->insert(
                    "INSERT INTO tenants (owner_user_id, name, subdomain, status, plan, created_at) VALUES (?, ?, ?, 'active', 'starter', NOW())",
                    [$userId, $name, $slug]
                );
                $webappId = $this->db->insert(
                    "INSERT INTO webapps (tenant_id, name, emoji, subdomain, niche, description, primary_color, secondary_color, accent_color, visibility, is_discoverable, join_type, status, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, '#64748b', '#f59e0b', 'public', 1, 'free', 'active', NOW())",
                    [
                        $tenantId, $name, $c['emoji'] ?? null, $slug,
                        $c['niche_tag'] ?? null, $c['description'] ?? null,
                        $c['primary_color'] ?? '#0d9488',
                    ]
                );
                $this->db->insert(
                    "INSERT INTO user_community_memberships (user_id, webapp_id, role, joined_at) VALUES (?, ?, 'moderator', NOW())",
                    [$userId, $webappId]
                );
                $this->db->execute("INSERT IGNORE INTO webapp_credits (webapp_id, balance) VALUES (?, 0)", [$webappId]);
                $created[] = ['name' => $name, 'subdomain' => $slug, 'webapp_id' => $webappId];
            } catch (\Throwable $e) {
                $failed[] = ['name' => $name, 'subdomain' => $slug, 'reason' => $e->getMessage()];
            }
        }

        Response::success([
            'created' => count($created),
            'failed'  => count($failed),
            'results' => $created,
            'errors'  => $failed,
        ]);
    }
}
