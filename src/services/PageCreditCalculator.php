<?php
/**
 * glulando.de — Page Builder Credit Calculator v1.0
 * Scannt page_data und berechnet Credit-Kosten pro Element.
 * 
 * Gratismodell: Builder ist kostenlos, Credits nur bei Publish.
 * Re-Publish: Erste 5 kostenlos, danach 1 Credit.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class PageCreditCalculator
{
    /** Element-Typen die Credits kosten */
    private const PREMIUM_ELEMENTS = [
        'email_optin'    => ['credits' => 1, 'key' => 'pb_optin',          'label' => 'E-Mail Opt-in'],
        'order_bump'     => ['credits' => 1, 'key' => 'pb_order_bump',     'label' => 'Order Bump'],
        'pricing_table'  => ['credits' => 1, 'key' => 'pb_pricing_table',  'label' => 'Preistabelle'],
        'popup_button'   => ['credits' => 1, 'key' => 'pb_popup_checkout', 'label' => 'Popup-Button'],
    ];

    /** Scarcity-Elemente: 1 Credit gesamt wenn vorhanden */
    private const SCARCITY_ELEMENTS = ['evergreen_timer', 'seats_counter', 'progress_bar', 'countdown'];

    /** Ab dieser Section-Anzahl kostet es extra */
    private const FREE_SECTIONS = 3;

    /** Maximale kostenlose Re-Publishes */
    public const FREE_REPUBLISH_LIMIT = 5;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Berechnet Credits fuer eine Seite basierend auf page_data.
     *
     * @param array $pageData  Die page_data Struktur mit sections
     * @param int   $pageId    Landing Page ID (fuer Re-Publish Zaehler)
     * @param int   $webappId  WebApp ID
     * @return array{total: int, breakdown: array, is_republish: bool, publish_count: int, free_remaining: int}
     */
    public function calculate(array $pageData, int $pageId = 0, int $webappId = 0): array
    {
        $sections = $pageData['sections'] ?? [];
        $breakdown = [];
        $total = 0;

        // 1. Basis-Publish: 1 Credit
        $breakdown[] = ['label' => 'Veroeffentlichung (Basis)', 'credits' => 1, 'key' => 'pb_publish_base'];
        $total += 1;

        // 2. Extra-Sections ab Section 4
        $sectionCount = count($sections);
        $extraSections = max(0, $sectionCount - self::FREE_SECTIONS);
        if ($extraSections > 0) {
            $extraCost = (int) ceil($extraSections * 0.5);
            $breakdown[] = [
                'label' => $extraSections . ' Extra-Sections (ab Section ' . (self::FREE_SECTIONS + 1) . ')',
                'credits' => $extraCost,
                'key' => 'pb_section_extra',
            ];
            $total += $extraCost;
        }

        // 3. Premium-Elemente scannen
        $allElements = $this->extractElements($sections);
        $premiumCounts = [];

        foreach ($allElements as $el) {
            $type = $el['type'] ?? '';
            if (isset(self::PREMIUM_ELEMENTS[$type])) {
                $key = $type;
                if (!isset($premiumCounts[$key])) {
                    $premiumCounts[$key] = 0;
                }
                $premiumCounts[$key]++;
            }
        }

        foreach ($premiumCounts as $type => $count) {
            $info = self::PREMIUM_ELEMENTS[$type];
            $cost = $info['credits'] * $count;
            $breakdown[] = [
                'label' => $info['label'] . ($count > 1 ? " (x{$count})" : ''),
                'credits' => $cost,
                'key' => $info['key'],
            ];
            $total += $cost;
        }

        // 4. Scarcity-Elemente: 1 Credit gesamt wenn mind. 1 vorhanden
        $hasScarcity = false;
        foreach ($allElements as $el) {
            if (in_array($el['type'] ?? '', self::SCARCITY_ELEMENTS)) {
                $hasScarcity = true;
                break;
            }
        }
        if ($hasScarcity) {
            $breakdown[] = ['label' => 'Scarcity-Elemente', 'credits' => 1, 'key' => 'pb_scarcity'];
            $total += 1;
        }

        // 5. Re-Publish Zaehler
        $publishCount = 0;
        $isRepublish = false;
        $freeRemaining = self::FREE_REPUBLISH_LIMIT;
        $republishCost = 0;

        if ($pageId > 0) {
            $page = $this->db->queryOne(
                "SELECT publish_count FROM landing_pages WHERE id = ? AND webapp_id = ?",
                [$pageId, $webappId]
            );
            $publishCount = (int) ($page->publish_count ?? 0);

            if ($publishCount > 0) {
                $isRepublish = true;
                $freeRemaining = max(0, self::FREE_REPUBLISH_LIMIT - $publishCount);

                if ($publishCount >= self::FREE_REPUBLISH_LIMIT) {
                    $republishCost = 1;
                    $breakdown[] = [
                        'label' => 'Re-Publish (Update #' . ($publishCount + 1) . ')',
                        'credits' => 1,
                        'key' => 'pb_republish',
                    ];
                    $total += 1;
                } else {
                    $breakdown[] = [
                        'label' => 'Re-Publish (kostenlos, ' . $freeRemaining . ' verbleibend)',
                        'credits' => 0,
                        'key' => 'pb_republish_free',
                    ];
                    // Bei kostenlosen Re-Publishes: keine Element-Credits
                    $total = 0;
                    $breakdown = [['label' => 'Kostenloses Update (' . $freeRemaining . '/' . self::FREE_REPUBLISH_LIMIT . ' verbleibend)', 'credits' => 0, 'key' => 'pb_republish_free']];
                }
            }
        }

        return [
            'total'          => $total,
            'breakdown'      => $breakdown,
            'section_count'  => $sectionCount,
            'element_count'  => count($allElements),
            'is_republish'   => $isRepublish,
            'publish_count'  => $publishCount,
            'free_remaining' => $freeRemaining,
        ];
    }

    /**
     * Alle Elemente aus allen Sections/Columns extrahieren.
     */
    private function extractElements(array $sections): array
    {
        $elements = [];
        foreach ($sections as $sec) {
            foreach ($sec['columns'] ?? [] as $col) {
                foreach ($col['elements'] ?? [] as $el) {
                    $elements[] = $el;
                }
            }
        }
        return $elements;
    }

    /**
     * Schnell-Check ob Credits reichen.
     */
    public function canPublish(array $pageData, int $pageId, int $webappId, int $userId): array
    {
        $calc = $this->calculate($pageData, $pageId, $webappId);
        $creditService = new CreditService();
        $balance = $creditService->getBalance($userId, $webappId);

        return [
            'can_publish'  => $balance >= $calc['total'],
            'cost'         => $calc['total'],
            'balance'      => $balance,
            'missing'      => max(0, $calc['total'] - $balance),
            'breakdown'    => $calc['breakdown'],
            'is_republish' => $calc['is_republish'],
            'free_remaining' => $calc['free_remaining'],
        ];
    }
}
