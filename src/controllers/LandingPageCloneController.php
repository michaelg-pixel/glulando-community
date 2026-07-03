<?php
/**
 * glulando.de — Landing Page Clone Controller v1.0
 * POST /api/admin/lp-builder/ki-clone
 *
 * Input (JSON): { "image": "data:image/jpeg;base64,..." }
 * Output: { "pageData": {...}, "sections": n, "model": "...", "segments": n }
 *
 * Der Controller schreibt NICHT in landing_pages — das Frontend übernimmt das
 * Ergebnis via LPBuilder.setData() (Autosave/Save wie gewohnt). Dadurch kann
 * der Admin das Ergebnis vor dem Speichern verwerfen (Undo/Ctrl+Z funktioniert).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CreditService;
use Glulando\Services\ScreenshotCloneService;

class LandingPageCloneController
{
    private const MAX_BYTES = 18 * 1024 * 1024; // dekodiert

    private Database $db;
    private CreditService $credits;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->credits = new CreditService();
    }

    public function cloneScreenshot(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }
        $wid = $GLOBALS['webapp_id'] ?? 0;

        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $image = (string)($in['image'] ?? '');
        if ($image === '') { Response::error('Kein Bild übergeben', 422); return; }

        // Data-URL → Binärdaten
        if (preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,/i', $image)) {
            $image = substr($image, strpos($image, ',') + 1);
        }
        $binary = base64_decode($image, true);
        if (!$binary) { Response::error('Bild konnte nicht dekodiert werden', 422); return; }
        if (strlen($binary) > self::MAX_BYTES) { Response::error('Bild zu groß (max. 18 MB)', 422); return; }
        if (!@getimagesizefromstring($binary)) { Response::error('Keine gültige Bilddatei', 422); return; }

        // Credits prüfen + abziehen
        $cost = $this->credits->getCost('lp_ki_clone', $wid);
        if (!$this->credits->webappHasCredits($wid, $cost)) {
            $bal = $this->credits->getWebappBalance($wid);
            Response::error("Nicht genug Credits. Benötigt: {$cost}, Vorhanden: {$bal}. Bitte Credits aufladen.", 402);
            return;
        }

        // Temp-Datei
        $dir = __DIR__ . '/../../storage/lp-clone';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $tmp = $dir . '/clone_' . $wid . '_' . uniqid() . '.img';
        file_put_contents($tmp, $binary);

        @set_time_limit(300);

        try {
            $svc = new ScreenshotCloneService();
            $pageData = $svc->clone($wid, $tmp);
            $meta = $svc->getMeta();

            // Erst NACH erfolgreicher Analyse abrechnen — kein Credit-Verlust bei Fehlern
            $this->credits->deductWebapp($wid, 'lp_ki_clone', 'KI 1:1 Screenshot-Klon (Page Builder)');

            Response::success([
                'pageData' => $pageData,
                'sections' => count($pageData['sections'] ?? []),
                'segments' => $meta['segments'] ?? 1,
                'model'    => $meta['model'] ?? '',
                'credits_used' => $cost,
                'balance_after' => $this->credits->getWebappBalance($wid),
            ]);
        } catch (\Throwable $e) {
            error_log('[LpClone] ' . $e->getMessage());
            Response::error('Klon fehlgeschlagen: ' . $e->getMessage(), 500);
        } finally {
            @unlink($tmp);
        }
    }
}
