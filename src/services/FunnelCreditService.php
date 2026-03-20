<?php
/**
 * FunnelCreditService v1.0
 * Zentrale Credit-Logik fuer alle Funnel-Operationen.
 *
 * KOSTET CREDITS:
 *   - Seiten-Step hinzufuegen (optin, vsl, salespage, checkout, upsell, downsell, thankyou) → 2 Cr
 *   - Funnel aktivieren → 1 Credit
 *   - Funnel duplizieren → 1 Credit pro kopiertem Step
 *   - Template anwenden → wird von FunnelTemplateService berechnet
 *
 * KOSTENLOS:
 *   - Leeren Funnel erstellen, Nodes verschieben, verbinden, loeschen
 *   - Nicht-Seiten-Nodes (email_sequence, push, split_test, condition, note, tag, wait, phone_call, etc.)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class FunnelCreditService
{
    private Database $db;
    private CreditService $credits;

    /** Step-Typen die eine Landing Page erzeugen = kosten Credits */
    private const PAGE_STEPS = [
        'optin', 'vsl', 'salespage', 'thankyou', 'downsell', 'checkout', 'upsell',
    ];

    /** Credit-Kosten pro Aktion */
    private const COSTS = [
        'funnel_add_page_step' => 2,
        'funnel_activate'      => 1,
        'funnel_duplicate_step'=> 1,
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->credits = new CreditService();
    }

    /**
     * Kostet ein Step-Typ Credits?
     */
    public function stepCostsCredits(string $stepType): bool
    {
        return in_array($stepType, self::PAGE_STEPS);
    }

    /**
     * Credit-Kosten fuer einen Step-Typ.
     */
    public function getStepCost(string $stepType, int $webappId): int
    {
        if (!$this->stepCostsCredits($stepType)) return 0;
        $cost = $this->credits->getCostDetails('funnel_add_page_step', $webappId);
        return $cost['credits'] ?? self::COSTS['funnel_add_page_step'];
    }

    /**
     * Credit-Kosten fuer Aktivierung.
     */
    public function getActivateCost(int $webappId): int
    {
        $cost = $this->credits->getCostDetails('funnel_activate', $webappId);
        return $cost['credits'] ?? self::COSTS['funnel_activate'];
    }

    /**
     * Credit-Kosten fuer Duplizierung.
     */
    public function getDuplicateCost(int $funnelId, int $webappId): int
    {
        $steps = $this->db->query(
            "SELECT step_type FROM funnel_steps WHERE funnel_id = ?", [$funnelId]
        );
        $pageSteps = 0;
        foreach ($steps as $s) {
            if (in_array($s->step_type, self::PAGE_STEPS)) $pageSteps++;
        }
        $perStep = $this->credits->getCostDetails('funnel_duplicate_step', $webappId);
        return $pageSteps * ($perStep['credits'] ?? self::COSTS['funnel_duplicate_step']);
    }

    /**
     * Pruefen ob genug WebApp-Credits vorhanden.
     * Gibt ['ok' => bool, 'cost' => int, 'balance' => int, 'missing' => int]
     */
    public function check(int $webappId, int $cost): array
    {
        $balance = $this->credits->getWebappBalance($webappId);
        return [
            'ok'      => $balance >= $cost,
            'cost'    => $cost,
            'balance' => $balance,
            'missing' => max(0, $cost - $balance),
        ];
    }

    /**
     * Credits abziehen fuer Funnel-Aktion.
     * Wirft Exception wenn nicht genug Credits.
     */
    public function charge(int $webappId, int $userId, string $featureKey, string $desc, int $amount = 0): void
    {
        if ($amount <= 0) {
            $costDetails = $this->credits->getCostDetails($featureKey, $webappId);
            $amount = $costDetails['credits'] ?? 1;
        }
        if ($amount <= 0) return;

        $balance = $this->credits->getWebappBalance($webappId);
        if ($balance < $amount) {
            throw new \RuntimeException(
                "Nicht genug Credits. Benoetigt: {$amount}, Vorhanden: {$balance}"
            );
        }

        $this->db->execute(
            "UPDATE webapp_credits SET balance = GREATEST(0, balance - ?), total_used = total_used + ? WHERE webapp_id = ?",
            [$amount, $amount, $webappId]
        );

        $this->db->insert(
            "INSERT INTO credit_transactions (webapp_id, user_id, amount, type, feature_key, description, created_at)
             VALUES (?, ?, ?, 'debit', ?, ?, NOW())",
            [$webappId, $userId, -$amount, $featureKey, $desc]
        );
    }

    /**
     * Vollstaendige Kostenvorschau fuer das Frontend.
     * Wird von GET /funnels/:id/credit-preview aufgerufen.
     */
    public function preview(int $funnelId, int $webappId): array
    {
        $balance = $this->credits->getWebappBalance($webappId);
        $steps = $this->db->query("SELECT step_type FROM funnel_steps WHERE funnel_id = ?", [$funnelId]);

        $pageCount = 0;
        $freeCount = 0;
        foreach ($steps as $s) {
            if (in_array($s->step_type, self::PAGE_STEPS)) $pageCount++;
            else $freeCount++;
        }

        $activateCost = $this->getActivateCost($webappId);
        $dupCost = $this->getDuplicateCost($funnelId, $webappId);

        return [
            'balance'         => $balance,
            'page_steps'      => $pageCount,
            'free_steps'      => $freeCount,
            'activate_cost'   => $activateCost,
            'duplicate_cost'  => $dupCost,
            'cost_per_page'   => self::COSTS['funnel_add_page_step'],
            'step_types'      => [
                'paid' => self::PAGE_STEPS,
                'free' => ['email_sequence','push','wait','condition','split_test','phone_call',
                           'call_booking','sms','note','tag','exit_popup','countdown',
                           'utm_routing','whatsapp','booking','webinar','course'],
            ],
        ];
    }
}
