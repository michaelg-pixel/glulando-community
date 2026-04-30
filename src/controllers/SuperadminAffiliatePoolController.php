<?php
/**
 * glulando.de — Superadmin Affiliate Pool Controller v1.0 (LITE)
 *
 * REST-CRUD fuer den Plattform-zentralen DS24-Affiliate-Pool.
 * Wird im SuperAdmin-Dashboard (Tab "Affiliate-Pool") genutzt.
 *
 * Endpoints (registriert unter /api/v1/superadmin/affiliate-pool):
 *   GET    /                  → list (optional ?niche=fitness, ?active_only=1)
 *   GET    /stats             → stats
 *   GET    /{id}              → get one
 *   POST   /                  → create
 *   PATCH  /{id}              → update
 *   DELETE /{id}              → delete
 *   POST   /{id}/toggle       → active toggle
 *   POST   /seed-tenant/{wid} → manuelle Re-Seed Aktion fuer einen Tenant
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AffiliatePoolService;

class SuperadminAffiliatePoolController
{
    private AffiliatePoolService $pool;
    private Database $db;

    public function __construct()
    {
        $this->pool = new AffiliatePoolService();
        $this->db = Database::getInstance();
    }

    public function list(array $params): void
    {
        $niche = isset($_GET['niche']) ? trim((string)$_GET['niche']) : null;
        $onlyActive = !empty($_GET['active_only']);
        $rows = $this->pool->listPool($niche, $onlyActive);
        Response::success(['items' => $rows, 'count' => count($rows)]);
    }

    public function stats(array $params): void
    {
        Response::success($this->pool->stats());
    }

    public function get(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        $row = $this->pool->getById($id);
        if (!$row) Response::error('Pool-Eintrag nicht gefunden', 404);
        Response::success(['item' => $row]);
    }

    public function create(array $params): void
    {
        $input = $this->getJsonInput();
        $userId = isset($GLOBALS['auth_user']->sub) ? (int)$GLOBALS['auth_user']->sub : null;
        try {
            $id = $this->pool->create($input, $userId);
        } catch (\InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        } catch (\Throwable $e) {
            // Wahrscheinlich Duplicate-Key
            if (stripos($e->getMessage(), 'Duplicate') !== false) {
                Response::error('Dieses Produkt ist fuer diese Niche bereits im Pool', 409);
            }
            Response::error('Fehler: ' . $e->getMessage(), 500);
        }
        Response::success(['id' => $id, 'item' => $this->pool->getById($id)], 'Pool-Eintrag erstellt', 201);
    }

    public function update(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        $input = $this->getJsonInput();
        if (!$this->pool->getById($id)) Response::error('Pool-Eintrag nicht gefunden', 404);
        try {
            $this->pool->update($id, $input);
        } catch (\Throwable $e) {
            Response::error('Fehler: ' . $e->getMessage(), 500);
        }
        Response::success(['item' => $this->pool->getById($id)], 'Aktualisiert');
    }

    public function delete(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$this->pool->getById($id)) Response::error('Pool-Eintrag nicht gefunden', 404);
        $this->pool->delete($id);
        Response::success(null, 'Geloescht');
    }

    public function toggleActive(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        $row = $this->pool->getById($id);
        if (!$row) Response::error('Pool-Eintrag nicht gefunden', 404);
        $newState = $row->active ? 0 : 1;
        $this->pool->update($id, ['active' => $newState]);
        Response::success(['active' => (bool)$newState], $newState ? 'Aktiviert' : 'Deaktiviert');
    }

    /**
     * Manuelle Aktion: SuperAdmin kann fuer einen bestehenden Tenant
     * den Catalog neu mit Pool-Produkten befuellen.
     */
    public function seedTenant(array $params): void
    {
        $webappId = (int)($params['wid'] ?? 0);
        if ($webappId <= 0) Response::error('webapp_id erforderlich', 422);

        $webapp = $this->db->queryOne('SELECT w.id, w.niche, t.ds24_affiliate_id FROM webapps w JOIN tenants t ON t.id = w.tenant_id WHERE w.id = ?', [$webappId]);
        if (!$webapp) Response::error('Webapp nicht gefunden', 404);
        if (empty($webapp->niche)) Response::error('Webapp hat keine Niche gesetzt', 422);
        if (empty($webapp->ds24_affiliate_id)) Response::error('Tenant hat keine DS24-Affiliate-ID gesetzt', 422);

        $count = $this->pool->seedTenantCatalog((int)$webapp->id, (string)$webapp->niche, (string)$webapp->ds24_affiliate_id);
        Response::success(['inserted' => $count, 'niche' => $webapp->niche], "{$count} Produkte hinzugefuegt");
    }

    /**
     * Niche-Auswahl-Liste (gleiche Slugs wie /signup-Dropdown)
     */
    public function niches(array $params): void
    {
        $niches = [
            ['value'=>'fitness','label'=>'Fitness & Sport'],
            ['value'=>'ernaehrung','label'=>'Ernaehrung & Diaet'],
            ['value'=>'yoga','label'=>'Yoga & Meditation'],
            ['value'=>'mindset','label'=>'Mindset & Persoenlichkeit'],
            ['value'=>'finanzen','label'=>'Finanzen & Investment'],
            ['value'=>'krypto','label'=>'Krypto & Trading'],
            ['value'=>'online_business','label'=>'Online-Business'],
            ['value'=>'marketing','label'=>'Marketing & Werbung'],
            ['value'=>'social_media','label'=>'Social Media'],
            ['value'=>'immobilien','label'=>'Immobilien'],
            ['value'=>'beziehung','label'=>'Beziehung & Dating'],
            ['value'=>'eltern','label'=>'Eltern & Familie'],
            ['value'=>'gesundheit','label'=>'Gesundheit & Heilung'],
            ['value'=>'beauty','label'=>'Beauty & Kosmetik'],
            ['value'=>'reisen','label'=>'Reisen & Lifestyle'],
            ['value'=>'kreativ','label'=>'Kreativ & Kunst'],
            ['value'=>'musik','label'=>'Musik'],
            ['value'=>'sprachen','label'=>'Sprachen lernen'],
            ['value'=>'spiritualitaet','label'=>'Spiritualitaet'],
            ['value'=>'haustiere','label'=>'Haustiere'],
            ['value'=>'garten','label'=>'Garten & DIY'],
            ['value'=>'tech','label'=>'Tech & Programmierung'],
            ['value'=>'ki','label'=>'Kuenstliche Intelligenz'],
            ['value'=>'coaching','label'=>'Coaching & Beratung'],
        ];
        Response::success(['niches' => $niches]);
    }

    private function getJsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
