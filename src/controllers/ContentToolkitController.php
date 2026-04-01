<?php
/**
 * glulando.de — Content Toolkit Controller v1.0
 * API fuer Carousel, QuoteCards, Thumbnails, Batch, Repurposing, Hooks
 *
 * POST /generate/carousel      — Instagram Carousel PNGs (2-3 Cr)
 * POST /generate/quote-card    — Zitat-Bild (1 Cr)
 * POST /generate/thumbnail     — YouTube/Kurs Thumbnail (1 Cr)
 * POST /generate/batch-week    — 7-Tage Reel-Plan (2 Cr)
 * POST /generate/repurpose     — Text → Reel+Story+Carousel Skripte (2 Cr)
 * POST /generate/trending-hooks — 10 virale Hooks (1 Cr)
 * POST /generate/hook-variants  — 3 A/B Hook-Varianten (1 Cr)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ContentToolkitService;

class ContentToolkitController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    public function carousel(): void
    {
        [$user, $webapp] = $this->setup(2);
        $svc = new ContentToolkitService($webapp->id, (int)$user->sub);
        $r = $svc->generateCarousel($this->input());
        if (!$r['success']) { Response::error($r['error'], 500); return; }
        $cr = !empty($r['has_ai_images']) ? 3 : 2;
        $this->deduct($webapp->id, $cr, 'carousel');
        Response::success(array_merge($r, ['credits_used' => $cr]), 'Carousel generiert!');
    }

    public function quoteCard(): void
    {
        [$user, $webapp] = $this->setup(1);
        $svc = new ContentToolkitService($webapp->id, (int)$user->sub);
        $r = $svc->generateQuoteCard($this->input());
        if (!$r['success']) { Response::error($r['error'], 500); return; }
        $this->deduct($webapp->id, 1, 'quote_card');
        Response::success(array_merge($r, ['credits_used' => 1]), 'Quote Card generiert!');
    }

    public function thumbnail(): void
    {
        [$user, $webapp] = $this->setup(1);
        $svc = new ContentToolkitService($webapp->id, (int)$user->sub);
        $r = $svc->generateThumbnail($this->input());
        if (!$r['success']) { Response::error($r['error'], 500); return; }
        $this->deduct($webapp->id, 1, 'thumbnail');
        Response::success(array_merge($r, ['credits_used' => 1]), 'Thumbnail generiert!');
    }

    public function batchWeek(): void
    {
        [$user, $webapp] = $this->setup(2);
        $svc = new ContentToolkitService($webapp->id, (int)$user->sub);
        $r = $svc->generateBatchWeek($this->input());
        if (!$r['success']) { Response::error($r['error'], 500); return; }
        $this->deduct($webapp->id, 2, 'batch_week');
        Response::success(array_merge($r, ['credits_used' => 2]), '7-Tage Plan generiert!');
    }

    public function repurpose(): void
    {
        [$user, $webapp] = $this->setup(2);
        $svc = new ContentToolkitService($webapp->id, (int)$user->sub);
        $r = $svc->repurpose($this->input());
        if (!$r['success']) { Response::error($r['error'], 500); return; }
        $this->deduct($webapp->id, 2, 'repurpose');
        Response::success(array_merge($r, ['credits_used' => 2]), 'Content repurposed!');
    }

    public function trendingHooks(): void
    {
        [$user, $webapp] = $this->setup(1);
        $svc = new ContentToolkitService($webapp->id, (int)$user->sub);
        $r = $svc->trendingHooks($this->input());
        if (!$r['success']) { Response::error($r['error'], 500); return; }
        $this->deduct($webapp->id, 1, 'trending_hooks');
        Response::success(array_merge($r, ['credits_used' => 1]), 'Hooks generiert!');
    }

    public function hookVariants(): void
    {
        [$user, $webapp] = $this->setup(1);
        $svc = new ContentToolkitService($webapp->id, (int)$user->sub);
        $r = $svc->hookVariants($this->input());
        if (!$r['success']) { Response::error($r['error'], 500); return; }
        $this->deduct($webapp->id, 1, 'hook_variants');
        Response::success(array_merge($r, ['credits_used' => 1]), 'Hook-Varianten generiert!');
    }

    // ═══════════════════════════════════════════════════

    private function setup(int $minCredits): array
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$u->sub]);
        if (!$w) { Response::error('Keine WebApp.', 404); exit; }
        $bal = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$w->id]);
        if (!$bal || (int)$bal->balance < $minCredits) { Response::error("Nicht genug Credits ({$minCredits}).", 402); exit; }
        return [$u, $w];
    }

    private function deduct(int $wid, int $amount, string $key): void
    {
        try {
            $bal = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
            if ($bal && (int)$bal->balance >= $amount) {
                $this->db->execute("UPDATE webapp_credits SET balance = balance - ? WHERE webapp_id = ?", [$amount, $wid]);
                $this->db->insert("INSERT INTO credit_transactions (webapp_id, amount, type, feature_key, balance_after, created_at) VALUES (?, ?, 'debit', ?, ?, NOW())", [$wid, -$amount, $key, (int)$bal->balance - $amount]);
            }
        } catch (\Exception $e) {}
    }

    private function input(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
