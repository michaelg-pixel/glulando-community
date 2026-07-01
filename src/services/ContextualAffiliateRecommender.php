<?php
/**
 * glulando.de — ContextualAffiliateRecommender v1.3 (LITE Phase 3.6)
 *
 * v1.3: + featured_until ("Gepusht") wird jetzt beruecksichtigt — analog
 *       CommunityAutoPostController::buildAffiliateBlock v7.5. Vorher wurde
 *       nur valid_until (Aktion) ausgewertet; gepushte Produkte hatten im
 *       Reply-Pfad keinerlei Vorrang. Jetzt: Sortierung (featured DESC,
 *       aktion DESC, priority DESC, RAND()) + Prompt-Hinweis (STARK BEVORZUGEN).
 *       KI entscheidet weiterhin final per Relevanz-Score >= 80 (kein Zwang).
 * v1.2: + Amazon. loadActiveProducts() beruecksichtigt jetzt source IN
 *       ('digistore24','amazon') — KI-Experten koennen damit nach einem
 *       Reply auch ein Amazon-Partnerprodukt kontextbezogen empfehlen.
 * v1.1: + AiSellingComplianceGuard.
 *       Bestehender Check `sales_replies_enabled` bleibt — Guard ist die
 *       zweite Verteidigungslinie und prueft zusaetzlich `autopost_allow_affiliate`,
 *       weil hier Affiliate-Produkte in einen KI-Reply injiziert werden.
 *
 * Prueft nach einem KI-Experten-Reply, ob ein Affiliate-Produkt PERFEKT
 * zur Member-Frage + Reply passt — und legt ggf. einen Eintrag in
 * contextual_affiliate_log an. Frontend rendert dann unter dem Comment
 * einen farbigen CTA-Button.
 *
 * 5 Schutzregeln (alle MUESSEN passen, sonst null):
 *   0. AiSellingComplianceGuard::canEnrichWithAffiliate
 *   1. sales_replies_enabled = 1
 *   2. KI-Experte ist KEIN Coach
 *   3. Cooldown: keine Empfehlung in N Tagen
 *   4. Post hat noch KEINE Empfehlung (1x-pro-Post-Regel)
 *
 * Plus: KI muss RELEVANCE >= 80 zurueckmelden, sonst kein Button.
 *
 * Keine Modifikation am bestehenden Reply-Pfad — additive Schicht.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ContextualAffiliateRecommender
{
    private Database $db;
    private const RELEVANCE_THRESHOLD = 80;
    private const DEFAULT_COOLDOWN_DAYS = 7;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Hauptfunktion. Wird nach jedem KI-Reply aus FakeMemberExpertReplyService aufgerufen.
     * Returns ['product_id'=>..., 'button_label'=>..., 'relevance'=>...] bei Match, sonst null.
     */
    public function attemptRecommendation(
        int $wid,
        object $agent,
        object $question,
        int $commentId,
        string $replyText
    ): ?array {
        // === Regel 0 (v1.1): Compliance-Guard ===
        if (!AiSellingComplianceGuard::canEnrichWithAffiliate($wid)) return null;

        // === Regel 1: Toggle aktiv? ===
        $cfg = $this->db->queryOne(
            "SELECT sales_replies_enabled, sales_user_rate_limit_7d
             FROM community_ai_config WHERE webapp_id = ?", [$wid]
        );
        if (!$cfg || !(int)$cfg->sales_replies_enabled) return null;

        // === Regel 2: Coach-Check ===
        if ($this->isCoach($agent)) return null;

        $targetUserId = (int)($question->user_id ?? 0);
        $postId       = (int)($question->post_id ?? 0);
        if ($targetUserId <= 0 || $postId <= 0) return null;

        // === Regel 3: 7-Tage-Cooldown pro Member ===
        $cooldownDays = max(1, (int)($cfg->sales_user_rate_limit_7d ?? self::DEFAULT_COOLDOWN_DAYS));
        $recent = $this->db->queryOne(
            "SELECT id FROM contextual_affiliate_log
             WHERE webapp_id = ? AND target_user_id = ?
                   AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY) LIMIT 1",
            [$wid, $targetUserId, $cooldownDays]
        );
        if ($recent) return null;

        // === Regel 4: Post hat schon eine Empfehlung? ===
        $postRec = $this->db->queryOne(
            "SELECT id FROM contextual_affiliate_log
             WHERE webapp_id = ? AND post_id = ? LIMIT 1",
            [$wid, $postId]
        );
        if ($postRec) return null;

        // === Produkte laden ===
        $products = $this->loadActiveProducts($wid);
        if (empty($products)) return null;

        // === KI-Auswahl mit Relevance-Score ===
        $pick = $this->aiSelectProduct($wid, $products, $question, $replyText);
        if (!$pick || empty($pick['product_id'])) return null;
        if ((int)$pick['relevance'] < self::RELEVANCE_THRESHOLD) return null;

        // Sicherheits-Check: gewähltes Produkt existiert wirklich
        $product = null;
        foreach ($products as $p) { if ((int)$p->id === (int)$pick['product_id']) { $product = $p; break; } }
        if (!$product) return null;

        // === Log-Eintrag ===
        $this->db->insert(
            "INSERT INTO contextual_affiliate_log
             (webapp_id, target_user_id, post_id, comment_id, expert_id, product_id, relevance_score)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$wid, $targetUserId, $postId, $commentId, (int)$agent->id, (int)$product->id, (int)$pick['relevance']]
        );

        return [
            'product_id'   => (int)$product->id,
            'button_label' => $pick['button_label'] ?: $product->name,
            'relevance'    => (int)$pick['relevance'],
        ];
    }

    private function isCoach(object $agent): bool
    {
        $role  = mb_strtolower((string)($agent->agent_role ?? ''));
        $spec  = mb_strtolower((string)($agent->specialty ?? ''));
        if ($role === 'coach' || $role === 'main_coach') return true;
        if (str_contains($spec, 'hauptcoach') || $spec === 'coach') return true;
        return false;
    }

    private function loadActiveProducts(int $wid): array
    {
        // v1.3: featured_until ("Gepusht") mitladen + Sortierung analog
        // CommunityAutoPostController::buildAffiliateBlock. Gepushte Produkte
        // zuerst, dann laufende Aktionen, dann priority, dann Zufall.
        return $this->db->query(
            "SELECT id, name, ai_pitch_hint, price_eur, valid_until, featured_until
             FROM product_catalog
             WHERE webapp_id = ? AND category = 'affiliate' AND source IN ('digistore24','amazon')
                   AND active = 1
             ORDER BY
               (featured_until IS NOT NULL AND featured_until > NOW()) DESC,
               (valid_until    IS NOT NULL AND valid_until    > NOW()) DESC,
               priority DESC,
               RAND()
             LIMIT 10",
            [$wid]
        );
    }

    /**
     * Einziger AI-Call: KI bekommt Frage + Reply + Produktliste, gibt nur JSON zurueck.
     * Format: {"product_id": 123, "relevance": 85, "button_label": "Tool ansehen"}
     * oder    {"product_id": 0, "relevance": 0, "button_label": ""}
     */
    private function aiSelectProduct(int $wid, array $products, object $question, string $replyText): ?array
    {
        $now = time();
        $list = [];
        foreach ($products as $p) {
            $line = "[ID:{$p->id}] \"{$p->name}\"";
            if (!empty($p->ai_pitch_hint)) $line .= " — " . mb_substr($p->ai_pitch_hint, 0, 180);
            // v1.3: Gepusht-Marker (STARK bevorzugen) — analog Auto-Post-Pfad.
            if (!empty($p->featured_until) && strtotime($p->featured_until) > $now) {
                $line .= " (\xE2\xAD\x90 GEPUSHT — bei passendem Thema STARK bevorzugen)";
            }
            if (!empty($p->valid_until) && strtotime($p->valid_until) > $now) {
                $line .= " (\xF0\x9F\x94\xA5 AKTION laeuft)";
            }
            $list[] = $line;
        }
        $productsBlock = implode("\n", $list);

        $sys  = "Du bist ein Empfehlungs-Filter. Pruefe, ob eines der folgenden Affiliate-Produkte ";
        $sys .= "PERFEKT zur Frage des Members und zur Antwort des Experten passt.\n\n";
        $sys .= "PRODUKTE:\n{$productsBlock}\n\n";
        $sys .= "STRENGE REGELN:\n";
        $sys .= "- Empfiehl NUR wenn das Produkt die konkrete Frage direkt loest.\n";
        $sys .= "- Sei ehrlich. Kein Produkt gefunden? RELEVANCE:0\n";
        $sys .= "- Bei \xE2\xAD\x90 GEPUSHT STARK bevorzugen (nur bei passendem Match).\n";
        $sys .= "- Bei \xF0\x9F\x94\xA5 AKTION leicht bevorzugen (nur bei perfektem Match).\n";
        $sys .= "- RELEVANCE skala 0-100. Unter 80 wird automatisch verworfen.\n";
        $sys .= "- BUTTON_LABEL max. 22 Zeichen, klar und konkret.\n\n";
        $sys .= "ANTWORTE NUR mit JSON (KEIN Markdown-Block, kein Text drumherum):\n";
        $sys .= "{\"product_id\": <id>, \"relevance\": <0-100>, \"button_label\": \"<label>\"}\n";
        $sys .= "Bei keinem Match: {\"product_id\": 0, \"relevance\": 0, \"button_label\": \"\"}";

        $userMsg = "MEMBER-FRAGE:\n\"" . mb_substr($question->content ?? '', 0, 1000) . "\"\n\n"
                 . "EXPERTEN-ANTWORT:\n\"" . mb_substr($replyText, 0, 800) . "\"\n\n"
                 . "Welches Produkt passt? Antworte NUR mit JSON.";

        try {
            $ai = new AiService();
            $model = $ai->resolveModel($wid, 'fast');
            $r = $ai->chat($sys, [['role' => 'user', 'content' => $userMsg]], $model, $wid, 0.3, 200);
            $raw = trim($r['content'] ?? '');
            if ($raw === '') return null;

            // JSON extrahieren (auch wenn KI Markdown-Fences einbaut)
            $raw = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $raw);
            $data = json_decode($raw, true);
            if (!is_array($data)) return null;

            $pid       = (int)($data['product_id'] ?? 0);
            $relevance = max(0, min(100, (int)($data['relevance'] ?? 0)));
            $label     = mb_substr(trim((string)($data['button_label'] ?? '')), 0, 30);

            if ($pid <= 0) return null;
            return ['product_id' => $pid, 'relevance' => $relevance, 'button_label' => $label];
        } catch (\Throwable $e) {
            error_log("[ContextualAffiliateRec] AI Error wid={$wid}: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Liefert die Affiliate-Empfehlung fuer einen Comment (fuer Frontend-Renderer).
     * Wird vom Comment-Endpoint mit ausgeliefert (Backend-Join).
     */
    public function getRecommendationForComment(int $commentId): ?array
    {
        $row = $this->db->queryOne(
            "SELECT l.product_id, p.name, p.image_url, p.price_eur, p.valid_until
             FROM contextual_affiliate_log l
             JOIN product_catalog p ON p.id = l.product_id
             WHERE l.comment_id = ? AND p.active = 1 LIMIT 1",
            [$commentId]
        );
        if (!$row) return null;
        return [
            'product_id' => (int)$row->product_id,
            'name'       => $row->name,
            'image_url'  => $row->image_url,
            'price_eur'  => (float)$row->price_eur,
            'valid_until'=> $row->valid_until,
        ];
    }
}
