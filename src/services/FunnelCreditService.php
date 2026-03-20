<?php
/**
 * FunnelCreditService v2.0 — Traffic-basiertes Credit-Modell
 *
 * NEUES MODELL:
 *   - Alle Elemente GRATIS hinzufuegen, bearbeiten, loeschen
 *   - Credits werden nur fuer TRAFFIC verbraucht (Besucher auf aktiven Funnels)
 *   - Erste 100 Besucher pro Funnel: KOSTENLOS
 *   - Danach gestaffelt: je mehr Traffic, desto guenstiger pro Besucher
 *
 * TRAFFIC-STAFFELUNG:
 *   Band 1:   1-100 Besucher     → GRATIS
 *   Band 2: 101-500 Besucher     → 1 Credit pro 50 Besucher
 *   Band 3: 501-2000 Besucher    → 1 Credit pro 100 Besucher
 *   Band 4: 2001-10000 Besucher  → 1 Credit pro 200 Besucher
 *   Band 5: 10001+ Besucher      → 1 Credit pro 500 Besucher
 *
 * ABRECHNUNG: Stuendlicher Cronjob zaehlt neue Views und zieht Credits ab.
 *             Bei 0 Credits: Funnel wird pausiert + Push-Nachricht an Admin.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class FunnelCreditService
{
    private Database $db;
    private CreditService $credits;

    /** Erste X Besucher pro Funnel gratis */
    public const FREE_VISITORS = 100;

    /** Traffic-Staffelung: [max_visitors => visitors_per_credit] */
    private const TRAFFIC_BANDS = [
        500   => 50,   // 101-500:    1 Credit pro 50 Besucher
        2000  => 100,  // 501-2000:   1 Credit pro 100 Besucher
        10000 => 200,  // 2001-10000: 1 Credit pro 200 Besucher
        PHP_INT_MAX => 500, // 10001+: 1 Credit pro 500 Besucher
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->credits = new CreditService();
    }

    /**
     * Traffic-Credits berechnen fuer eine bestimmte Anzahl neuer Besucher.
     * Beruecksichtigt bereits gezaehlte Besucher (totalVisitors).
     *
     * @param int $totalVisitors  Bisherige Gesamtbesucher des Funnels
     * @param int $newVisitors    Neue Besucher seit letzter Abrechnung
     * @return int Credits die abgezogen werden muessen
     */
    public function calculateTrafficCredits(int $totalVisitors, int $newVisitors): int
    {
        if ($newVisitors <= 0) return 0;

        $startPos = $totalVisitors - $newVisitors; // Position vor den neuen
        if ($startPos < 0) $startPos = 0;
        $endPos = $totalVisitors;
        $totalCredits = 0;

        // Gratis-Band
        if ($startPos < self::FREE_VISITORS) {
            $freeConsumed = min($newVisitors, self::FREE_VISITORS - $startPos);
            $startPos += $freeConsumed;
            $newVisitors -= $freeConsumed;
        }

        if ($newVisitors <= 0) return 0;

        // Bezahl-Baender durchlaufen
        $pos = $startPos;
        $remaining = $newVisitors;
        $prevMax = self::FREE_VISITORS;

        foreach (self::TRAFFIC_BANDS as $maxVisitors => $visitorsPerCredit) {
            if ($remaining <= 0) break;
            if ($pos >= $maxVisitors) { $prevMax = $maxVisitors; continue; }

            $bandStart = max($pos, $prevMax);
            $bandEnd = min($pos + $remaining, $maxVisitors);
            $bandVisitors = $bandEnd - $bandStart;

            if ($bandVisitors > 0) {
                $totalCredits += (int)ceil($bandVisitors / $visitorsPerCredit);
                $remaining -= $bandVisitors;
                $pos += $bandVisitors;
            }
            $prevMax = $maxVisitors;
        }

        return $totalCredits;
    }

    /**
     * Stuendlicher Cronjob: Neue Views zaehlen und Credits abziehen.
     * Wird von src/cron/funnel-traffic-billing.php aufgerufen.
     */
    public function billTraffic(): array
    {
        $results = [];

        // Alle aktiven Funnels mit neuen Views seit letzter Abrechnung
        $funnels = $this->db->query(
            "SELECT f.id, f.webapp_id, f.title, f.total_views,
                    COALESCE(f.billed_views, 0) AS billed_views
             FROM funnels f
             WHERE f.status = 'active'
             AND f.total_views > COALESCE(f.billed_views, 0)"
        );

        foreach ($funnels as $f) {
            $newViews = (int)$f->total_views - (int)$f->billed_views;
            if ($newViews <= 0) continue;

            $cost = $this->calculateTrafficCredits((int)$f->total_views, $newViews);

            if ($cost > 0) {
                $balance = $this->credits->getWebappBalance((int)$f->webapp_id);

                if ($balance < $cost) {
                    // Nicht genug Credits → Funnel pausieren
                    $this->db->execute("UPDATE funnels SET status = 'paused' WHERE id = ?", [$f->id]);
                    $this->sendCreditWarning((int)$f->webapp_id, $f->title, $cost, $balance);
                    $results[] = ['funnel' => $f->title, 'action' => 'paused', 'cost' => $cost, 'balance' => $balance];
                    continue;
                }

                // Credits abziehen
                try {
                    $this->db->execute(
                        "UPDATE webapp_credits SET balance = balance - ?, total_used = total_used + ? WHERE webapp_id = ?",
                        [$cost, $cost, $f->webapp_id]
                    );
                    $this->db->insert(
                        "INSERT INTO credit_transactions (webapp_id, user_id, amount, type, feature_key, description, created_at)
                         VALUES (?, NULL, ?, 'debit', 'funnel_traffic', ?, NOW())",
                        [$f->webapp_id, -$cost,
                         "Traffic: {$newViews} Besucher auf \"{$f->title}\" ({$cost} Credits)"]
                    );
                } catch (\Throwable $e) {
                    error_log("FunnelTrafficBilling: " . $e->getMessage());
                }
            }

            // Billed views aktualisieren
            $this->db->execute("UPDATE funnels SET billed_views = ? WHERE id = ?", [$f->total_views, $f->id]);
            $results[] = ['funnel' => $f->title, 'action' => 'billed', 'new_views' => $newViews, 'cost' => $cost];
        }

        return $results;
    }

    /**
     * Push-Nachricht an Admin: Credits leer, Funnel pausiert.
     */
    private function sendCreditWarning(int $webappId, string $funnelTitle, int $cost, int $balance): void
    {
        try {
            $admin = $this->db->queryOne(
                "SELECT u.id FROM users u JOIN webapps w ON u.tenant_id = w.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1",
                [$webappId]
            );
            if (!$admin) return;

            $this->db->insert(
                "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, created_at)
                 VALUES (?, ?, 'warning', ?, ?, '/admin/credits', NOW())",
                [
                    $admin->id, $webappId,
                    'Funnel pausiert — Credits aufbraucht',
                    "Dein Funnel \"{$funnelTitle}\" wurde pausiert weil nicht genug Credits vorhanden sind. "
                    . "Benoetigt: {$cost} Credits, Vorhanden: {$balance}. Lade Credits nach um den Funnel wieder zu aktivieren."
                ]
            );

            // Push senden wenn PushService verfuegbar
            if (class_exists('\\Glulando\\Services\\PushService')) {
                $push = new \Glulando\Services\PushService();
                $push->sendToUser($admin->id, $webappId,
                    'Funnel pausiert',
                    "Nicht genug Credits fuer \"{$funnelTitle}\". Jetzt aufladen!",
                    '/admin/credits'
                );
            }
        } catch (\Throwable $e) {
            error_log("FunnelCreditWarning: " . $e->getMessage());
        }
    }

    /**
     * Kostenvorschau fuer das Frontend.
     */
    public function preview(int $funnelId, int $webappId): array
    {
        $balance = $this->credits->getWebappBalance($webappId);
        $funnel = $this->db->queryOne("SELECT total_views, billed_views, status FROM funnels WHERE id = ?", [$funnelId]);
        $totalViews = (int)($funnel->total_views ?? 0);
        $billedViews = (int)($funnel->billed_views ?? 0);
        $unbilled = max(0, $totalViews - $billedViews);
        $freeRemaining = max(0, self::FREE_VISITORS - $totalViews);

        // Kosten fuer naechste 1000 Besucher simulieren
        $nextCost = $this->calculateTrafficCredits($totalViews + 1000, 1000);

        return [
            'balance'          => $balance,
            'total_views'      => $totalViews,
            'billed_views'     => $billedViews,
            'unbilled_views'   => $unbilled,
            'free_remaining'   => $freeRemaining,
            'free_limit'       => self::FREE_VISITORS,
            'next_1000_cost'   => $nextCost,
            'model'            => 'traffic',
            'bands'            => [
                ['label' => '1-' . self::FREE_VISITORS, 'cost' => 'Gratis'],
                ['label' => (self::FREE_VISITORS + 1) . '-500', 'cost' => '1 Cr / 50 Besucher'],
                ['label' => '501-2.000', 'cost' => '1 Cr / 100 Besucher'],
                ['label' => '2.001-10.000', 'cost' => '1 Cr / 200 Besucher'],
                ['label' => '10.001+', 'cost' => '1 Cr / 500 Besucher'],
            ],
        ];
    }

    /**
     * Pruefen ob WebApp genug Credits hat.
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
}
