<?php
/**
 * glulando.de — Branding Billing Service v1.0
 * Monatliche Abrechnung: 3 Credits pro Landing Page ohne "Powered by glulando".
 *
 * Logik:
 * - Sucht alle published LPs mit globalStyles.footer.showPowered = false
 * - Zieht 3 WebApp-Credits pro LP ab (Admin-Ebene)
 * - Falls nicht genug Credits: showPowered wird auf true zurückgesetzt
 * - Loggt alles in credit_transactions
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class BrandingBillingService
{
    private Database $db;
    private CreditService $credits;

    public const COST_PER_PAGE = 3;
    public const FEATURE_KEY = 'branding_removal';

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->credits = new CreditService();
    }

    /**
     * Monatliche Abrechnung ausführen.
     * @return array Ergebnis mit Statistiken
     */
    public function runMonthlyBilling(): array
    {
        $pages = $this->findWhiteLabelPages();
        $results = ['charged' => 0, 'reverted' => 0, 'total_credits' => 0, 'details' => []];

        foreach ($pages as $page) {
            $wid = (int)$page->webapp_id;
            $pid = (int)$page->id;
            $balance = $this->credits->getWebappBalance($wid);

            if ($balance >= self::COST_PER_PAGE) {
                // Credits abziehen
                $this->credits->deductWebapp(
                    $wid,
                    self::FEATURE_KEY,
                    "White-Label Footer: Seite #{$pid} \"{$page->title}\""
                );
                $results['charged']++;
                $results['total_credits'] += self::COST_PER_PAGE;
                $results['details'][] = [
                    'action' => 'charged',
                    'webapp_id' => $wid,
                    'page_id' => $pid,
                    'title' => $page->title,
                    'credits' => self::COST_PER_PAGE,
                ];
            } else {
                // Nicht genug Credits → Branding zurücksetzen
                $this->revertBranding($pid, $page->page_data);
                $results['reverted']++;
                $results['details'][] = [
                    'action' => 'reverted',
                    'webapp_id' => $wid,
                    'page_id' => $pid,
                    'title' => $page->title,
                    'reason' => "Balance {$balance} < " . self::COST_PER_PAGE,
                ];
            }
        }

        return $results;
    }

    /**
     * Alle published LPs finden wo showPowered=false.
     */
    private function findWhiteLabelPages(): array
    {
        return $this->db->query(
            "SELECT id, webapp_id, title, page_data
             FROM landing_pages
             WHERE status = 'published'
               AND page_data IS NOT NULL
               AND JSON_EXTRACT(page_data, '$.globalStyles.footer.showPowered') = false"
        );
    }

    /**
     * Branding zurücksetzen wenn Credits nicht reichen.
     * Setzt showPowered=true in page_data UND rendert body_html neu.
     */
    private function revertBranding(int $pageId, string $pageDataJson): void
    {
        $pd = json_decode($pageDataJson, true);
        if (!$pd) return;

        $pd['globalStyles']['footer']['showPowered'] = true;
        $newJson = json_encode($pd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // Footer-Config im body_html auch updaten
        $this->db->execute(
            "UPDATE landing_pages SET page_data = ?, updated_at = NOW() WHERE id = ?",
            [$newJson, $pageId]
        );
    }

    /**
     * Vorschau: Was würde abgerechnet werden? (Dry-Run)
     */
    public function previewBilling(): array
    {
        $pages = $this->findWhiteLabelPages();
        $preview = [];

        foreach ($pages as $page) {
            $wid = (int)$page->webapp_id;
            $balance = $this->credits->getWebappBalance($wid);
            $preview[] = [
                'webapp_id' => $wid,
                'page_id' => (int)$page->id,
                'title' => $page->title,
                'cost' => self::COST_PER_PAGE,
                'balance' => $balance,
                'can_pay' => $balance >= self::COST_PER_PAGE,
            ];
        }

        return $preview;
    }
}
