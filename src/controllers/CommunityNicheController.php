<?php
/**
 * glulando — CommunityNicheController v1.1
 * v1.1: Fix — Auth erlaubt admin + superadmin (nicht nur superadmin)
 * Endpoints: Nischen-Recherche + Fake-Member-Seed f\u{00fc}r Bulk-Generator
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\BulkNicheResearchService;

class CommunityNicheController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private function authAdmin(): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user || !in_array($user->role ?? '', ['admin', 'superadmin'])) {
            Response::error('Nur Admin/SuperAdmin', 403);
            exit;
        }
    }

    /**
     * POST /admin/communities/niche-research
     * KI recherchiert lukrative Nischen
     */
    public function researchNiches(array $params = []): void
    {
        $this->authAdmin();
        $wid = (int)($GLOBALS['webapp_id'] ?? 1);
        $d = json_decode(file_get_contents('php://input'), true) ?: [];

        $count = max(3, min(20, (int)($d['count'] ?? 8)));
        $lang = in_array($d['language'] ?? '', ['de', 'en']) ? $d['language'] : 'de';

        try {
            $svc = new BulkNicheResearchService();
            $niches = $svc->researchNiches($count, $lang, $wid);
            Response::success([
                'niches' => $niches,
                'count' => count($niches),
                'language' => $lang,
            ]);
        } catch (\Throwable $e) {
            Response::error('Nischen-Recherche fehlgeschlagen: ' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /admin/communities/seed-fake-members
     * Erstellt Fake Members f\u{00fc}r mehrere Communities gleichzeitig
     */
    public function seedFakeMembers(array $params = []): void
    {
        $this->authAdmin();
        $d = json_decode(file_get_contents('php://input'), true) ?: [];

        $webappIds = $d['webapp_ids'] ?? [];
        $niche = trim($d['niche'] ?? 'General');
        $lang = in_array($d['language'] ?? '', ['de', 'en']) ? $d['language'] : 'de';
        $countPer = max(3, min(15, (int)($d['count_per_community'] ?? 5)));

        if (empty($webappIds) || !is_array($webappIds)) {
            Response::error('webapp_ids erforderlich', 422);
            return;
        }

        $webappIds = array_slice(array_map('intval', $webappIds), 0, 100);
        $svc = new BulkNicheResearchService();
        $results = [];

        foreach ($webappIds as $wid) {
            $webapp = $this->db->queryOne("SELECT niche, name FROM webapps WHERE id = ?", [$wid]);
            $communityNiche = $webapp->niche ?? $webapp->name ?? $niche;

            $created = $svc->seedFakeMembers($wid, $communityNiche, $lang, $countPer);
            $results[] = [
                'webapp_id' => $wid,
                'name' => $webapp->name ?? '',
                'fake_members_created' => count($created),
            ];
        }

        $total = array_sum(array_column($results, 'fake_members_created'));
        Response::success([
            'communities_processed' => count($results),
            'total_fake_members' => $total,
            'results' => $results,
        ]);
    }
}
