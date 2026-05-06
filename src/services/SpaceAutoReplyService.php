<?php
/**
 * glulando.de — Space Auto-Reply Service v2.8
 * v2.8 (2026-05-06): getAdminUser() + persona-name-Fallback nutzen jetzt tenants.owner_user_id
 *       wenn kein Admin in users mit u.tenant_id = w.tenant_id existiert. Fix fuer
 *       Tenants deren owner_user_id einem User aus einem ANDEREN Tenant gehoert
 *       (z.B. Test-Tenants 47/48 mit owner=18 der zu tenant 1 gehoert) — ohne
 *       Fallback returnt getAdminUser() null und kein Auto-Reply wird erstellt.
 * v2.7 (2026-05-05): handleNewPost akzeptiert jetzt auch Posts ohne space_id.
 *       Fallback auf community_ai_config wenn kein Space gesetzt.
 *       Fix: KI-Experten reagieren jetzt auch im Community-Haupt-Feed.
 * v2.6.1: Doppelte ProductRecommendationService-Instanziierung weg.
 * v2.6: + ProductRecommendationService Integration. Wenn
 *       community_ai_config.recommend_products=1 und ein passendes
 *       Affiliate-Produkt aus product_catalog gefunden wird, haengt der
 *       Service den Empfehlungs-Block an den System-Prompt. Rate-Limit
 *       (max 1 Empfehlung/Member/Tag) liegt im Recommendation-Service.
 *       Tracking nur wenn Produktname oder URL im finalen Reply auftaucht.
 * v2.5: + Globaler Glulando-Guard-Block (korrekte Preis-/URL-Info in allen Tenants)
 * v2.4: + Anti-Halluzination: keine erfundenen Kurse/Ressourcen/Links
 * v2.3: Kollisions-Check mit SalesSignalDetector
 * v2.2: Bump last_activity_at bei Kommentar
 * v2.1: @mention Stil + Autorenname an generateReply uebergeben
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SpaceAutoReplyService
{
    private Database $db;
    private AiService $ai;

    private const MAX_REPLY_CHARS = 280;

    private const REPLY_STYLES = [
        'zustimmung'        => 'Stimme kurz zu oder teile eine aehnliche Erfahrung. 1 Satz reicht.',
        'gegenfrage'        => 'Stelle eine kurze Gegenfrage die zum Nachdenken anregt. Nur die Frage.',
        'tipp'              => 'Gib genau EINEN konkreten Tipp. Kein Aufzaehlen.',
        'persoenlich'       => 'Teile eine kurze persoenliche Anekdote. 1-2 Saetze.',
        'emoji_react'       => 'Reagiere sehr kurz (5-15 Woerter). Wie WhatsApp.',
        'inhaltlich'        => 'Geh auf einen Punkt ein und ergaenze etwas Neues. Max 2 Saetze.',
        'direkte_ansprache' => 'Sprich den Autor direkt mit @AUTHOR_NAME an und bezieh dich konkret auf seinen Kommentar. Wie "@max guter Punkt, das seh ich auch so!" oder "@lisa probier mal X dafuer". Immer mit @ anfangen.',
    ];

    public function __construct() { $this->db = Database::getInstance(); $this->ai = new AiService(); }

    /**
     * v2.7: Akzeptiert auch Posts ohne space_id. Fallback auf community_ai_config.
     */
    public function handleNewPost(int $postId, int $webappId, int $authorId): bool
    {
        try {
            $post = $this->db->queryOne("SELECT id, space_id, content FROM posts WHERE id = ? AND webapp_id = ?", [$postId, $webappId]);
            if (!$post || empty($post->content)) return false;
            $author = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$authorId]);
            if (in_array($author->role ?? '', ['admin', 'superadmin'])) return false;

            // v2.7: Config je nach Kontext (Space oder Haupt-Community)
            if ($post->space_id) {
                $config = SpaceAiConfigService::getConfig($webappId, $postId);
                $delayMin = max(1, (int)($config->auto_reply_delay_minutes ?? 2));
            } else {
                $cfg = $this->db->queryOne("SELECT enabled, auto_reply_mode FROM community_ai_config WHERE webapp_id = ?", [$webappId]);
                if (!$cfg) return false;
                $config = (object)[
                    'enabled' => (bool)$cfg->enabled,
                    'auto_reply_mode' => $cfg->auto_reply_mode ?? 'questions',
                ];
                $delayMin = 2;
            }

            if (!$config->enabled || $config->auto_reply_mode === 'off') return false;
            $reason = $this->checkTrigger($config->auto_reply_mode, $post->content);
            if (!$reason) return false;

            $this->db->insert(
                "INSERT INTO comment_auto_reply_queue (webapp_id, comment_id, post_id, user_id, trigger_reason, source_type, status, process_after, created_at) VALUES (?, 0, ?, ?, ?, 'post', 'pending', DATE_ADD(NOW(), INTERVAL ? MINUTE), NOW())",
                [$webappId, $postId, $authorId, $reason, $delayMin]
            );
            return true;
        } catch (\Throwable $e) {
            error_log("SpaceAutoReply::handleNewPost: " . $e->getMessage());
            return false;
        }
    }

    public function processQueue(int $limit = 5): int
    {
        $pending = $this->db->query(
            "SELECT * FROM comment_auto_reply_queue WHERE status = 'pending' AND source_type = 'post' AND (process_after IS NULL OR process_after <= NOW()) ORDER BY created_at ASC LIMIT ?",
            [$limit]
        );
        $processed = 0;
        foreach ($pending as $item) {
            $affected = $this->db->execute("UPDATE comment_auto_reply_queue SET status = 'processing' WHERE id = ? AND status = 'pending'", [$item->id]);
            if (!$affected) continue;

            // v2.3: Kollisions-Check — SalesSignalDetector hat Vorrang
            if (SalesSignalDetector::isHandled((int)$item->webapp_id, (int)$item->post_id, $item->comment_id ? (int)$item->comment_id : null)) {
                $this->db->execute("UPDATE comment_auto_reply_queue SET status = 'skipped', processed_at = NOW() WHERE id = ?", [$item->id]);
                continue;
            }

            try {
                $result = $this->executeReply($item);
                $status = $result ? 'done' : 'skipped';
            } catch (\Throwable $e) {
                error_log("SpaceAutoReply queue #{$item->id}: " . $e->getMessage());
                $status = 'failed';
            }
            $this->db->execute("UPDATE comment_auto_reply_queue SET status = ?, processed_at = NOW() WHERE id = ?", [$status, $item->id]);
            if ($status === 'done') $processed++;
        }
        return $processed;
    }

    private function executeReply(object $item): bool
    {
        $post = $this->db->queryOne("SELECT id, space_id, content FROM posts WHERE id = ? AND webapp_id = ?", [$item->post_id, $item->webapp_id]);
        if (!$post) return false;
        $content = $post->content;
        $authorName = '';
        $authorUser = $this->db->queryOne("SELECT first_name, name FROM users WHERE id = ?", [$item->user_id]);
        if ($authorUser) $authorName = $authorUser->first_name ?: $authorUser->name ?: '';

        if ($item->source_type === 'comment' && $item->comment_id) {
            $comment = $this->db->queryOne("SELECT content, display_name_override, fake_member_id FROM comments WHERE id = ?", [$item->comment_id]);
            if (!$comment) return false;
            $content = $comment->content ?: $post->content;
            if (!empty($comment->display_name_override)) $authorName = $comment->display_name_override;
        }
        if (empty($content)) return false;
        $adminUser = $this->getAdminUser($item->webapp_id);
        if (!$adminUser) {
            error_log("[SpaceAutoReply] No admin user found for wid={$item->webapp_id}");
            return false;
        }

        if ($post->space_id) {
            $config = SpaceAiConfigService::getConfig($item->webapp_id, $item->post_id);
            $space = $this->db->queryOne("SELECT name, description FROM community_spaces WHERE id = ?", [$post->space_id]);
        } else {
            $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$item->webapp_id]);
            if (!$cfg || !$cfg->enabled) return false;
            $config = (object)[
                'enabled' => (bool)$cfg->enabled, 'auto_reply_mode' => $cfg->auto_reply_mode ?? 'all',
                'comment_style' => $cfg->comment_style ?? 'freundlich, hilfsbereit',
                'comment_prompt' => $cfg->comment_prompt ?? '', 'use_rag' => (bool)($cfg->use_rag ?? true),
                'rag_collection' => null, 'ai_persona_name' => null, 'recommend_products' => (bool)($cfg->recommend_products ?? true),
            ];
            $space = null;
        }

        $genResult = $this->generateReply($content, $config, $space, $item->webapp_id, $item->user_id, $authorName);
        if (!$genResult || empty($genResult['reply'])) return false;
        $reply   = $genResult['reply'];
        $product = $genResult['product'] ?? null;

        $commentId = 0;
        if ($item->source_type === 'comment' && $item->comment_id) {
            $commentId = $this->db->insert(
                "INSERT INTO comments (post_id, user_id, parent_id, content, is_ai_reply, created_at) VALUES (?, ?, ?, ?, 1, NOW())",
                [$item->post_id, $adminUser->id, $item->comment_id, $reply]
            );
        } else {
            $commentId = $this->db->insert(
                "INSERT INTO comments (post_id, user_id, content, is_ai_reply, created_at) VALUES (?, ?, ?, 1, NOW())",
                [$item->post_id, $adminUser->id, $reply]
            );
        }
        $this->db->execute("UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?", [$item->post_id]);

        // v2.6: Empfehlung nur tracken wenn KI sie wirklich eingebaut hat
        if ($product && $this->replyContainsProduct($reply, $product)) {
            try {
                (new ProductRecommendationService())->trackRecommendationShown(
                    (int)$item->webapp_id, (int)$item->user_id, (int)$product['id'], (float)($product['relevance'] ?? 0)
                );
            } catch (\Throwable $e) { error_log('[SpaceAutoReply] Product-Tracking: ' . $e->getMessage()); }
        }

        if ($commentId) {
            $coachName = $adminUser->name ?? 'Coach';
            try { (new CommentNotificationService())->notify($item->post_id, $commentId, $coachName, (int)$adminUser->id); } catch (\Throwable $e) {}
        }
        return true;
    }

    private function checkTrigger(string $mode, string $content): ?string
    {
        if ($mode === 'questions') {
            if (str_contains($content, '?') || preg_match('/@(coach|ki|agent|bot)\b/i', $content)
                || preg_match('/\b(wie|was|wer|warum|wann|wo|kann|soll|hat|ist|gibt)\b/i', $content))
                return 'question';
        } elseif ($mode === 'tagged') {
            if (preg_match('/@(coach|ki|agent|bot)\b/i', $content)) return 'tagged';
        } elseif ($mode === 'all') return 'all';
        return null;
    }

    /**
     * @return array{reply:string,product:?array}|null
     */
    private function generateReply(string $content, object $config, ?object $space, int $webappId, int $authorId = 0, string $authorName = ''): ?array
    {
        $spaceName = $space->name ?? 'Community';
        $spaceDesc = $space->description ?? '';
        $personaName = $config->ai_persona_name ?? null;
        if (!$personaName) {
            // v2.8: Selbe Fallback-Logik wie getAdminUser — sonst leerer Persona-Name bei verwaisten Tenants
            $personaUser = $this->getAdminUser($webappId);
            $personaName = $personaUser ? ($personaUser->first_name ?? $personaUser->name ?? 'Coach') : 'Coach';
        }

        $style = $config->comment_style ?? 'freundlich, hilfsbereit, motivierend';
        $customPrompt = $config->comment_prompt ?? '';
        $modeInstruction = match ($config->auto_reply_mode) {
            'questions' => 'Antworte NUR bei echten Fragen. Bei reinen Aussagen: [NO_REPLY]',
            'all'       => 'Antworte auf jeden Beitrag.',
            'tagged'    => 'Antworte NUR wenn @ki/@bot enthalten. Sonst: [NO_REPLY]',
            default     => '[NO_REPLY]',
        };

        $styleKeys = array_keys(self::REPLY_STYLES);
        $chosenKey = $styleKeys[array_rand($styleKeys)];
        $styleInstruction = self::REPLY_STYLES[$chosenKey];
        if ($authorName) {
            $firstName = explode(' ', trim($authorName))[0];
            $styleInstruction = str_replace('AUTHOR_NAME', $firstName, $styleInstruction);
        } else {
            if ($chosenKey === 'direkte_ansprache') $styleInstruction = self::REPLY_STYLES['inhaltlich'];
        }

        $sys = "Du bist '{$personaName}' in der Community '{$spaceName}'. Stil: {$style}";
        if ($spaceDesc) $sys .= " | Thema: {$spaceDesc}";
        if ($customPrompt) $sys .= "\nAdmin-Vorgabe: {$customPrompt}";
        $sys .= "\n\n{$modeInstruction}\n\nDEINE AUFGABE: {$styleInstruction}";
        $sys .= "\n\nSTRIKTE REGELN:\n- MAX " . self::MAX_REPLY_CHARS . " Zeichen.\n- Keine Aufzaehlungen.\n- Max 1 Emoji. Wie WhatsApp.";
        // v2.4: Anti-Halluzination — keine erfundenen Ressourcen
        $sys .= "\n- NIEMALS konkrete Kurse, Videos, Produkte, Links, PDFs oder Ressourcen empfehlen oder benennen, die nicht WORTWOERTLICH in 'Admin-Vorgabe', 'Wissen' oder 'PRODUKT-EMPFEHLUNG' unten stehen. Keine erfundenen Kursnamen wie 'Kurs fuer Einsteiger' o.ae.";
        $sys .= "\n- Wenn jemand nach einem Kurs/Video/Tool fragt und nichts Passendes im Wissen steht: allgemein bleiben, einen Tipp geben ODER nachfragen. Nie etwas erfinden.";
        $sys .= "\n\nBEISPIELE:\n- \"Guter Punkt! Bei mir hats geholfen, erstmal klein anzufangen.\"";
        $sys .= "\n- \"Spannend \xF0\x9F\x91\x80 Welche Nische hast du dir ausgeguckt?\"";
        if ($authorName) {
            $fn = explode(' ', trim($authorName))[0];
            $sys .= "\n- \"@{$fn} das kenn ich, die ersten Monate waren bei mir auch wild.\"";
        }

        $sys .= $this->buildReferralHint($webappId, $authorId);

        // v2.5: Globaler Glulando-Guard — korrekte Preis-/URL-Info in allen Tenants
        $sys .= GlulandoKnowledgeBase::getGlobalGuardBlock();

        if ($config->use_rag ?? false) {
            try {
                $rag = new RagService();
                $collection = $config->rag_collection ?? null;
                $chunks = $collection ? $rag->retrieve($webappId, $content, $collection) : $rag->retrieve($webappId, $content);
                if (!empty($chunks)) $sys .= "\n\n---\nWissen (nur wenn relevant):\n" . $rag->buildContextBlock($chunks);
            } catch (\Throwable $e) {}
        }

        // v2.6.1: Produkt-Empfehlung — nur wenn Tenant es aktiviert hat und Member es noch nicht heute bekam.
        // ProductRecommendationService einmal instanziieren und fuer beide Calls wiederverwenden.
        $product = null;
        if ($authorId > 0 && !empty($config->recommend_products)) {
            try {
                $rec = new ProductRecommendationService();
                $product = $rec->getBestMatch($webappId, $authorId, $content);
                if ($product) {
                    $sys .= "\n\n---\n" . $rec->getRecommendationPromptBlock($product);
                }
            } catch (\Throwable $e) { error_log('[SpaceAutoReply] Product-Match: ' . $e->getMessage()); }
        }

        $model = $this->ai->resolveModel($webappId, 'coaching');
        $result = $this->ai->chat($sys, [['role' => 'user', 'content' => $content]], $model, $webappId, 0.9, 160);
        $reply = trim($result['content'] ?? '');
        if (empty($reply) || str_contains($reply, '[NO_REPLY]')) return null;
        return ['reply' => $this->enforceCharLimit($reply), 'product' => $product];
    }

    /**
     * v2.6: Pruefe ob die KI das Produkt wirklich erwaehnt hat (Name- oder URL-Treffer).
     */
    private function replyContainsProduct(string $reply, array $product): bool
    {
        $hay = mb_strtolower($reply);
        $name = mb_strtolower($product['name'] ?? '');
        if ($name && mb_strlen($name) >= 4 && mb_strpos($hay, $name) !== false) return true;
        $url = $product['url'] ?? '';
        if ($url) {
            $host = parse_url($url, PHP_URL_HOST) ?: '';
            if ($host && mb_strpos($hay, mb_strtolower($host)) !== false) return true;
        }
        return false;
    }

    private function enforceCharLimit(string $text): string
    {
        if (mb_strlen($text) <= self::MAX_REPLY_CHARS) return $text;
        $cut = mb_substr($text, 0, self::MAX_REPLY_CHARS);
        $lastDot = max((int)mb_strrpos($cut, '.'), (int)mb_strrpos($cut, '!'), (int)mb_strrpos($cut, '?'));
        return $lastDot > 50 ? mb_substr($cut, 0, $lastDot + 1) : $cut;
    }

    private function buildReferralHint(int $webappId, int $authorId): string
    {
        if (!$authorId) return '';
        $rs = $this->db->query("SELECT reward_credits, reward_xp FROM referral_settings WHERE webapp_id = ? AND enabled = 1", [$webappId]);
        if (empty($rs)) return '';
        $isAffiliate = $this->db->query("SELECT 1 FROM affiliates WHERE user_id = ? AND webapp_id = ? AND status = 'active'", [$authorId, $webappId]);
        $credits = (int)$rs[0]->reward_credits; $xp = (int)$rs[0]->reward_xp;
        if (!empty($isAffiliate)) return "\n\nEMPFEHLUNGSPROGRAMM: Member nimmt teil.";
        return "\n\nEMPFEHLUNGSPROGRAMM: Vorhanden ({$credits} Credits + {$xp} XP). Bei positiven Posts dezent erwaehnen.";
    }

    /**
     * v2.8: Mit Fallback auf tenants.owner_user_id.
     * Wichtig fuer Tenants deren owner_user_id zu einem User aus einem anderen Tenant gehoert
     * (z.B. wenn ein Admin mehrere Tenants betreut). Ohne Fallback returnt die Methode null
     * und der ganze Auto-Reply wird verworfen.
     */
    private function getAdminUser(int $webappId): ?object
    {
        $admin = $this->db->queryOne(
            "SELECT u.id, u.name, u.first_name, u.avatar_url
             FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1",
            [$webappId]
        );
        if ($admin) return $admin;

        // Fallback: Owner-User aus tenants.owner_user_id
        return $this->db->queryOne(
            "SELECT u.id, u.name, u.first_name, u.avatar_url
             FROM users u JOIN tenants t ON t.owner_user_id = u.id
             JOIN webapps w ON w.tenant_id = t.id
             WHERE w.id = ? LIMIT 1",
            [$webappId]
        );
    }
}
